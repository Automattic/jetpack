<?php
/**
 * Reads the posts, comments, form responses and so on that a step looks at.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Flow\Triggers\Payload;

/**
 * Steps choose a `source`, how many `days` back to look, and for `custom` a `post_type` and `meta_fields`.
 */
class Items {

	const TEXT = 'text';

	/**
	 * Most items an AI reads at once, newest first, and how much of them.
	 */
	const MAX_ITEMS       = 100;
	const MAX_ITEM_LENGTH = 1000;
	const MAX_LENGTH      = 60000;

	/**
	 * Post types that hold Flow's own records, or other people's private requests.
	 */
	const HIDDEN = array( Flow_Post_Type::POST_TYPE, Connections\Connection_Store::POST_TYPE, Run_Store::POST_TYPE, 'revision', 'customize_changeset', 'oembed_cache', 'user_request', 'wc_push_token' );

	/**
	 * Post type of each source that is one.
	 */
	const POST_TYPES = array(
		'posts'          => 'post',
		'pages'          => 'page',
		'products'       => 'product',
		'form_responses' => 'feedback',
	);

	/**
	 * What steps can look at on this site.
	 *
	 * @return array<string,string> Labels keyed by source.
	 */
	public static function sources() {
		$sources = array(
			'form_responses' => class_exists( '\Automattic\Jetpack\Forms\ContactForm\Feedback' ) ? __( 'Form responses', 'jetpack-flow-pkg' ) : '',
			'comments'       => __( 'Comments', 'jetpack-flow-pkg' ),
			'posts'          => __( 'Posts', 'jetpack-flow-pkg' ),
			'pages'          => __( 'Pages', 'jetpack-flow-pkg' ),
			'products'       => class_exists( 'WooCommerce' ) ? __( 'Products', 'jetpack-flow-pkg' ) : '',
			'reviews'        => class_exists( 'WooCommerce' ) ? __( 'Product reviews', 'jetpack-flow-pkg' ) : '',
			'subscribers'    => ( new Manager() )->is_connected() ? __( 'Newsletter subscribers', 'jetpack-flow-pkg' ) : '',
			'custom'         => __( 'Another post type', 'jetpack-flow-pkg' ),
		);
		return array_filter( $sources );
	}

	/**
	 * Find the items of a step.
	 *
	 * @param array $config Step config: `source`, `days`, `post_type` and `meta_fields`.
	 * @param int   $limit  Most items to read; 0 to only count them.
	 * @return array{total:int,items:array<int,array{date:string,text:string}>}|\WP_Error
	 */
	public static function find( $config, $limit = self::MAX_ITEMS ) {
		$source = (string) ( $config['source'] ?? '' );
		$days   = trim( (string) ( $config['days'] ?? '' ) );
		if ( '' !== $days && ( ! ctype_digit( $days ) || ! (int) $days ) ) {
			return new \WP_Error( 'invalid_days', __( 'Enter the number of days as a whole number, such as 7.', 'jetpack-flow-pkg' ) );
		}
		$since = '' === $days ? 0 : time() - (int) $days * DAY_IN_SECONDS;

		if ( 'subscribers' === $source ) {
			$found = self::subscribers( $since, $limit );
		} elseif ( in_array( $source, array( 'comments', 'reviews' ), true ) ) {
			$found = self::comments( 'reviews' === $source ? 'review' : 'comment', $since, $limit );
		} else {
			$type = 'custom' === $source ? sanitize_key( $config['post_type'] ?? '' ) : self::POST_TYPES[ $source ] ?? '';
			if ( ! self::can_read( $type ) ) {
				return new \WP_Error( 'no_post_type', __( 'This site does not have that post type.', 'jetpack-flow-pkg' ) );
			}
			$found = self::posts( $type, 'custom' === $source, self::names( $config['meta_fields'] ?? '' ), $since, $limit );
		}
		if ( is_wp_error( $found ) ) {
			return $found;
		}

		$left = self::MAX_LENGTH;
		$kept = array();
		foreach ( $found['items'] as $item ) {
			$text = trim( mb_substr( trim( $item['text'] ), 0, min( self::MAX_ITEM_LENGTH, $left ) ) );
			if ( '' === $text ) {
				continue;
			}
			$left  -= mb_strlen( $text );
			$kept[] = array(
				'date' => $item['date'],
				'text' => $text,
			);
		}
		return array(
			'total' => $found['total'],
			'items' => $kept,
		);
	}

	/**
	 * Posts of one type, newest first.
	 *
	 * @param string   $type   Post type.
	 * @param bool     $custom Whether the owner named the type, which may use statuses of its own.
	 * @param string[] $meta   Meta fields to read too.
	 * @param int      $since  Earliest time, or 0.
	 * @param int      $limit  Most to read, or 0.
	 * @return array{total:int,items:array[]}
	 */
	private static function posts( $type, $custom, $meta, $since, $limit ) {
		$query = new \WP_Query(
			array(
				'post_type'           => $type,
				'post_status'         => $custom ? array_values( array_diff( get_post_stati(), array( 'trash', 'spam', 'draft', 'auto-draft', 'inherit' ) ) ) : 'publish',
				'has_password'        => false,
				'posts_per_page'      => max( 1, $limit ),
				'fields'              => $limit ? '' : 'ids',
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'suppress_filters'    => true,
				'date_query'          => self::since( 'post_date_gmt', $since ),
			)
		);
		$items = array();
		foreach ( $limit ? $query->posts : array() as $post ) {
			$items[] = array(
				'date' => (string) get_the_date( 'Y-m-d', $post ),
				'text' => self::post_text( $post, $meta ),
			);
		}
		return array(
			'total' => (int) $query->found_posts,
			'items' => $items,
		);
	}

	/**
	 * What a post says.
	 *
	 * @param \WP_Post $post Post.
	 * @param string[] $meta Meta fields to read too.
	 * @return string
	 */
	private static function post_text( $post, $meta ) {
		if ( 'feedback' === $post->post_type && class_exists( '\Automattic\Jetpack\Forms\ContactForm\Feedback' ) ) {
			$response = \Automattic\Jetpack\Forms\ContactForm\Feedback::get( $post->ID );
			return $response ? Engine::form_answers( $response->get_compiled_fields( 'csv', 'label|value' ) ) : '';
		}
		$values = array();
		foreach ( $meta as $name ) {
			$values[ $name ] = get_post_meta( $post->ID, $name, true );
		}
		// Flattening leaves out passwords, tokens and other secrets.
		$values = Payload::flatten( $values );
		unset( $values['_labels'] );

		$lines = array( $post->post_title, wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) ) );
		foreach ( $values as $name => $value ) {
			$lines[] = $name . ': ' . wp_strip_all_tags( (string) $value );
		}
		return implode( "\n", array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	/**
	 * Approved comments or reviews, newest first.
	 *
	 * @param string $type  comment or review.
	 * @param int    $since Earliest time, or 0.
	 * @param int    $limit Most to read, or 0.
	 * @return array{total:int,items:array[]}
	 */
	private static function comments( $type, $since, $limit ) {
		$args  = array(
			'type'       => $type,
			'status'     => 'approve',
			'date_query' => self::since( 'comment_date_gmt', $since ),
		);
		$items = array();
		foreach ( $limit ? get_comments( $args + array( 'number' => $limit ) ) : array() as $comment ) {
			$rating  = 'review' === $type ? (int) get_comment_meta( (int) $comment->comment_ID, 'rating', true ) : 0;
			$items[] = array(
				'date' => (string) get_comment_date( 'Y-m-d', $comment ),
				'text' => get_the_title( (int) $comment->comment_post_ID ) . ( $rating ? ' (' . $rating . '/5)' : '' ) . ': ' . wp_strip_all_tags( $comment->comment_content ),
			);
		}
		return array(
			'total' => (int) get_comments( $args + array( 'count' => true ) ),
			'items' => $items,
		);
	}

	/**
	 * Newsletter subscribers, newest first. WordPress.com keeps them.
	 *
	 * @param int $since Earliest time, or 0.
	 * @param int $limit Most to read, or 0.
	 * @return array{total:int,items:array[]}|\WP_Error
	 */
	private static function subscribers( $since, $limit ) {
		$total = 0;
		$items = array();
		$page  = 1;
		do {
			$response = Client::wpcom_json_api_request_as_blog(
				sprintf( '/sites/%d/subscribers?per_page=100&sort=date_subscribed&sort_order=desc&page=%d', Manager::get_site_id( true ), $page ),
				'2',
				array( 'timeout' => 20 ),
				null,
				'wpcom'
			);
			$status   = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
			$body     = 200 === $status ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
			if ( ! is_array( $body['subscribers'] ?? null ) ) {
				return is_wp_error( $response ) ? $response : new \WP_Error( 'subscribers_failed', __( 'WordPress.com did not return your subscribers.', 'jetpack-flow-pkg' ), array( 'remote_status' => $status ) );
			}
			$older = ! $body['subscribers'];
			foreach ( $body['subscribers'] as $row ) {
				$time = (int) strtotime( (string) ( $row['date_subscribed'] ?? '' ) );
				if ( $since && $time < $since ) {
					$older = true;
					break;
				}
				++$total;
				if ( count( $items ) < $limit ) {
					// Names and addresses stay here: an AI needs neither to describe growth.
					$items[] = array(
						'date' => (string) wp_date( 'Y-m-d', $time ),
						'text' => empty( $row['is_email_subscriber'] ) ? 'WordPress.com follower' : 'Email subscriber',
					);
				}
			}
			if ( ! $since ) {
				// Without a start, WordPress.com's own total saves reading every page.
				$total = (int) ( $body['total'] ?? $total );
				break;
			}
		} while ( ! $older && ++$page <= 50 && $page <= (int) ( $body['pages'] ?? 1 ) );

		return array(
			'total' => $total,
			'items' => $items,
		);
	}

	/**
	 * Date query for everything since a time.
	 *
	 * @param string $column Date column, in GMT.
	 * @param int    $since  Time, or 0 for no limit.
	 * @return array
	 */
	private static function since( $column, $since ) {
		return $since ? array(
			array(
				'column'    => $column,
				'after'     => gmdate( 'Y-m-d H:i:s', $since ),
				'inclusive' => true,
			),
		) : array();
	}

	/**
	 * Split a comma-separated list of names.
	 *
	 * @param string $list Names.
	 * @return string[]
	 */
	private static function names( $list ) {
		return array_slice( array_values( array_unique( array_filter( array_map( 'trim', explode( ',', (string) $list ) ), 'strlen' ) ) ), 0, 50 );
	}

	/**
	 * Whether a post type exists and holds what it seems to.
	 *
	 * @param string $type Post type.
	 * @return bool
	 */
	private static function can_read( $type ) {
		if ( in_array( $type, self::HIDDEN, true ) || ! post_type_exists( $type ) ) {
			return false;
		}
		// WooCommerce usually keeps orders in its own tables, where counting posts would wrongly give 0.
		$orders = '\Automattic\WooCommerce\Utilities\OrderUtil';
		return 0 !== strpos( $type, 'shop_order' ) || ! class_exists( $orders ) || ! $orders::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Post types a step can look at.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	public static function post_types() {
		$types = array();
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			// Most of WordPress' own types hold design, such as templates and fonts.
			if ( self::can_read( $type->name ) && ( ! $type->_builtin || in_array( $type->name, array( 'post', 'page', 'attachment' ), true ) ) ) {
				$types[] = array(
					'value' => $type->name,
					'label' => $type->labels->name ? $type->labels->name : $type->name,
				);
			}
		}
		return $types;
	}

	/**
	 * Meta fields that the newest posts of a type use. Names only.
	 *
	 * @param string $type Post type.
	 * @return string[]
	 */
	public static function meta_fields( $type ) {
		if ( ! self::can_read( $type ) ) {
			return array();
		}
		$ids   = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => array_values( get_post_stati() ),
				'posts_per_page'   => 50,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		$names = array();
		foreach ( $ids as $id ) {
			$names += array_flip( array_map( 'strval', array_keys( (array) get_post_meta( $id ) ) ) );
		}
		$names = array_filter(
			array_map( 'strval', array_keys( $names ) ),
			static fn( $name ) => ! preg_match( Payload::SECRET, $name ) && ! preg_match( '/^_(edit_|wp_|encloseme|pingme)/', $name )
		);
		sort( $names );
		return array_slice( $names, 0, 200 );
	}
}
