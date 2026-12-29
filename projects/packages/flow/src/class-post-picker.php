<?php
/**
 * Picks a published post for the steps after it.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Custom_Triggers;
use Automattic\Jetpack\Flow\Triggers\Jetpack_Events;
use Automattic\Jetpack\Flow\Triggers\Post_Triggers;
use Automattic\Jetpack\Flow\Triggers\Subjects;

/**
 * Finds a post that has not been shared for a while, for flows that keep sharing older posts.
 */
class Post_Picker {

	const ACTION = 'pick_post';

	/**
	 * Error code for when no post fits, which ends a run without failing it.
	 */
	const NOTHING = 'no_post_to_pick';

	/**
	 * Post meta with the time a flow last picked the post, as the results of its shares arrive later or never.
	 */
	const PICKED_META = '_jetpack_flow_picked';

	const DEFAULT_REST_DAYS = 7;

	/**
	 * How many posts to look up the history of at once.
	 */
	const CHUNK = 500;

	/**
	 * Names of the values a pick gives.
	 *
	 * @return string[]
	 */
	public static function outputs() {
		return array_merge( array( Subjects::IDS['post'] ), Subjects::VALUES['post'] );
	}

	/**
	 * Pick a post and note that it was picked.
	 *
	 * @param array $config Step config.
	 * @return array|\WP_Error Values of the post.
	 */
	public static function pick( $config ) {
		$values = self::find( $config );
		if ( ! is_wp_error( $values ) ) {
			Custom_Triggers::quietly( static fn() => update_post_meta( $values['post_id'], self::PICKED_META, time() ) );
		}
		return $values;
	}

	/**
	 * Find the post that a step would pick now.
	 *
	 * @param array $config Step config.
	 * @return array|\WP_Error Values of the post.
	 */
	public static function find( $config ) {
		// Without its category or tag, a step would pick from posts that nobody chose.
		$problems = self::problems( $config );
		if ( $problems ) {
			return new \WP_Error( 'missing_term', implode( ' ', $problems ) );
		}
		$ids = self::candidates( $config );
		if ( ! $ids ) {
			return new \WP_Error( self::NOTHING, __( 'No published post fits the settings of this step.', 'jetpack-flow-pkg' ) );
		}

		$is_random = 'least_shared' !== ( $config['order'] ?? '' );
		if ( $is_random ) {
			shuffle( $ids );
		}
		$days   = max( 0, (int) ( $config['rest_days'] ?? self::DEFAULT_REST_DAYS ) );
		$latest = $days ? time() - $days * DAY_IN_SECONDS : PHP_INT_MAX;
		$found  = 0;
		$oldest = PHP_INT_MAX;
		foreach ( array_chunk( $ids, self::CHUNK ) as $chunk ) {
			$used = self::last_used( $chunk );
			foreach ( $chunk as $id ) {
				$time = $used[ $id ] ?? 0;
				if ( $time <= $latest && $time < $oldest ) {
					$found  = $id;
					$oldest = $time;
					if ( $is_random || 0 === $time ) {
						break 2;
					}
				}
			}
		}
		if ( ! $found ) {
			return new \WP_Error(
				self::NOTHING,
				/* translators: %s: number of days. */
				sprintf( _n( 'Every post that fits was shared or picked in the last %s day.', 'Every post that fits was shared or picked in the last %s days.', $days, 'jetpack-flow-pkg' ), number_format_i18n( $days ) )
			);
		}
		return array( 'post_id' => $found ) + Subjects::read( 'post', $found );
	}

	/**
	 * Which post was picked, in words.
	 *
	 * @param array $values Values of the post.
	 * @return string
	 */
	public static function describe( $values ) {
		/* translators: %s: title of a post. */
		return sprintf( __( 'Picked “%s”.', 'jetpack-flow-pkg' ), sanitize_text_field( $values['post_title'] ) );
	}

	/**
	 * What keeps a step from picking, such as a category that was deleted.
	 *
	 * @param array $config Step config.
	 * @return array<string,string> Message per field name.
	 */
	public static function problems( $config ) {
		$messages = array(
			/* translators: %s: name of a category. */
			'category' => __( 'The category "%s" does not exist.', 'jetpack-flow-pkg' ),
			/* translators: %s: name of a tag. */
			'tag'      => __( 'The tag "%s" does not exist.', 'jetpack-flow-pkg' ),
		);
		$problems = array();
		foreach ( $messages as $kind => $message ) {
			$name = (string) ( $config[ $kind ] ?? '' );
			if ( '' !== $name && ! Post_Triggers::term_ids( 'post', $kind, $name ) ) {
				$problems[ $kind ] = sprintf( $message, $name );
			}
		}
		return $problems;
	}

	/**
	 * Published posts that fit the settings, oldest first.
	 *
	 * @param array $config Step config.
	 * @return int[]
	 */
	private static function candidates( $config ) {
		$args = array(
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'has_password'  => false,
			'numberposts'   => -1,
			'fields'        => 'ids',
			'orderby'       => array(
				'date' => 'ASC',
				'ID'   => 'ASC',
			),
			'cache_results' => false,
		);
		foreach ( array( 'category', 'tag' ) as $kind ) {
			$name = (string) ( $config[ $kind ] ?? '' );
			if ( '' !== $name ) {
				$args['tax_query'][] = array(
					'field' => 'term_taxonomy_id',
					'terms' => Post_Triggers::term_ids( 'post', $kind, $name ),
				);
			}
		}
		$side = array(
			'newer' => 'after',
			'older' => 'before',
		)[ $config['age'] ?? '' ] ?? '';
		if ( '' !== $side ) {
			$args['date_query'] = array(
				array(
					'column' => 'post_date_gmt',
					$side    => gmdate( 'Y-m-d H:i:s', time() - (int) ( $config['age_days'] ?? 0 ) * DAY_IN_SECONDS ),
				),
			);
		}
		return array_map( 'intval', get_posts( $args ) );
	}

	/**
	 * When posts were last shared to any account, or picked by any flow. Leaves out those that never were.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array<int,int> Timestamps by post ID.
	 */
	private static function last_used( $ids ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders -- Reads two keys of many posts without loading all their meta.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_key, meta_value FROM $wpdb->postmeta WHERE post_id IN ( " . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' ) AND meta_key IN ( %s, %s )',
				array_merge( $ids, array( self::PICKED_META, Jetpack_Events::SHARES_META ) )
			)
		);
		// phpcs:enable
		$used = array();
		foreach ( (array) $rows as $row ) {
			$time = self::PICKED_META === $row->meta_key ? (int) $row->meta_value : Jetpack_Events::last_shared( maybe_unserialize( $row->meta_value ) );
			if ( $time > ( $used[ $row->post_id ] ?? 0 ) ) {
				$used[ (int) $row->post_id ] = $time;
			}
		}
		return $used;
	}
}
