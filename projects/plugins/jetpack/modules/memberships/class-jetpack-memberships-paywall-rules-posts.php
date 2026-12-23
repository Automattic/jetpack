<?php
/**
 * Finds the posts a paywall rule covers and the ones a rule change opens to more people.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service;
use Jetpack_Memberships_Paywall_Rules as Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

require_once __DIR__ . '/class-jetpack-memberships-paywall-rules.php';

/**
 * Connects paywall rules to the posts they affect.
 *
 * @since $$next-version$$
 */
class Jetpack_Memberships_Paywall_Rules_Posts {
	const LIST_LIMIT       = 1000;
	const TRANSIENT_PREFIX = 'jetpack_paywall_opened_';

	/**
	 * Published and scheduled posts that more people could read if the new rules replaced the old ones.
	 *
	 * @since $$next-version$$
	 * @param array[] $old Stored rules.
	 * @param array[] $new Valid rules that would replace them.
	 * @return string[]|WP_Error Who gains access, by post ID, newest post first.
	 */
	public static function opened( $old, $new ) {
		global $wpdb;
		$ids = array();
		foreach ( self::changed_rules( $old, $new ) as $rule ) {
			$found = get_posts(
				array(
					'post_type'      => $rule['post_type'],
					'post_status'    => array( 'publish', 'future' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'orderby'        => 'none',
					'tax_query'      => Rules::tax_query( $rule ),
					'cache_results'  => false,
				)
			);
			// A failed query looks like a rule without posts, which would save without a confirmation.
			if ( $wpdb->last_error ) {
				return new WP_Error( 'paywall_rules_unavailable', __( 'Could not check which posts this change affects. Try again.', 'jetpack' ), array( 'status' => 503 ) );
			}
			$ids += array_flip( $found );
		}
		krsort( $ids );

		$before    = Rules::prepare( $old );
		$after     = Rules::prepare( $new );
		$audiences = array();
		$audience  = static function ( $post_id, $rule ) use ( &$audiences ) {
			$access                     = Jetpack_Memberships::access_under_rule( $post_id, $rule );
			$key                        = wp_json_encode( $access, JSON_UNESCAPED_SLASHES );
			return $audiences[ $key ] ??= self::audience( $access );
		};

		$opened = array();
		foreach ( array_chunk( array_keys( $ids ), 200 ) as $chunk ) {
			_prime_post_caches( $chunk );
			foreach ( $chunk as $post_id ) {
				// Checked here because the equivalent meta query is very slow on a large archive.
				if ( get_post_meta( $post_id, Jetpack_Memberships::$post_access_set_by_hand_meta_name, true ) ) {
					continue;
				}
				$old_rule = Rules::strictest( $post_id, $before );
				$new_rule = Rules::strictest( $post_id, $after );
				if ( $old_rule === $new_rule ) {
					continue;
				}
				$gained = array_diff( $audience( $post_id, $new_rule ), $audience( $post_id, $old_rule ) );
				if ( $gained ) {
					$opened[ $post_id ] = implode( ',', $gained );
				}
			}
			// A rule can cover the whole archive, which may not fit in memory.
			if ( wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}
		return $opened;
	}

	/**
	 * Rules that were added, removed or edited. A new order can change which rule wins a price tie, so it affects them all.
	 *
	 * @param array[] $old Stored rules.
	 * @param array[] $new Valid rules that would replace them.
	 * @return array[]
	 */
	private static function changed_rules( $old, $new ) {
		$effect = static fn( $rule ) => array_diff_key(
			$rule,
			array(
				'id'   => true,
				'name' => true,
			)
		);
		$old    = array_map( $effect, $old );
		$new    = array_map( $effect, $new );
		$kept   = static function ( $rules, $others ) {
			return array_values( array_filter( $rules, static fn( $rule ) => in_array( $rule, $others, true ) ) );
		};

		$all = array_merge( $old, $new );
		if ( $kept( $old, $new ) !== $kept( $new, $old ) ) {
			return $all;
		}
		return array_filter( $all, static fn( $rule ) => ! in_array( $rule, $old, true ) || ! in_array( $rule, $new, true ) );
	}

	/**
	 * Who can read a post, as a set that can be compared with another one. Empty when only its editors can.
	 *
	 * Plan IDs stand for newsletter subscribers who also hold that plan.
	 *
	 * @since $$next-version$$
	 * @param array $access Access returned by Jetpack_Memberships::get_post_access().
	 * @return array
	 */
	public static function audience( $access ) {
		if ( $access['conflict'] ) {
			return array();
		}

		$newsletter  = array_map( 'intval', Jetpack_Memberships::get_all_newsletter_plan_ids() );
		$plans       = Jetpack_Memberships::get_all_plans();
		$plans       = array_column( is_array( $plans ) ? $plans : array(), null, 'ID' );
		$paid        = array_values( array_unique( array_merge( $newsletter, array_map( 'intval', array_keys( $plans ) ) ) ) );
		$subscribers = array_merge( array( 'subscribers' ), $paid );

		switch ( $access['access_level'] ) {
			case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS:
				return $subscribers;
			case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS:
			case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS_ALL_TIERS:
				break;
			default:
				return array_merge( array( 'everybody' ), $subscribers );
		}

		// Without its plan, a rule lets nobody in, while a saved setting falls back to a wider audience.
		$from_rule = null !== $access['rule_id'];
		if ( ! $newsletter ) {
			return $from_rule ? array() : $subscribers;
		}
		$tier_id = $access['tier_id'];
		if ( ! $tier_id || Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS_ALL_TIERS === $access['access_level'] ) {
			return $paid;
		}
		$valid = in_array( $tier_id, $newsletter, true )
			? Abstract_Token_Subscription_Service::get_valid_plan_ids_for_tier( $tier_id )
			: null;
		if ( $from_rule && ( ! is_array( $valid ) || ! self::is_complete( $plans[ $tier_id ] ) ) ) {
			return array();
		}
		if ( ! is_array( $valid ) || ! array_diff( $newsletter, $valid ) ) {
			return $paid;
		}
		// Only a saved setting accepts the price of a plan sold outside the newsletter.
		return $from_rule ? array_intersect( $valid, $newsletter ) : $valid;
	}

	/**
	 * Whether a plan has the data needed to compare it with a reader's subscriptions.
	 *
	 * @param WP_Post|object $plan Plan.
	 * @return bool
	 */
	private static function is_complete( $plan ) {
		return is_numeric( Rules::plan_meta( $plan, 'jetpack_memberships_price' ) )
			&& Rules::plan_meta( $plan, 'jetpack_memberships_currency' )
			&& (int) Rules::plan_meta( $plan, 'jetpack_memberships_product_id' );
	}

	/**
	 * Keep the affected posts long enough for the administrator to review them before confirming.
	 *
	 * @since $$next-version$$
	 * @param string $key Confirmation value that identifies the change.
	 * @param int[]  $ids Post IDs, newest first.
	 */
	public static function remember( $key, $ids ) {
		set_transient(
			self::TRANSIENT_PREFIX . $key,
			array(
				'ids'   => array_slice( $ids, 0, self::LIST_LIMIT ),
				'count' => count( $ids ),
			),
			HOUR_IN_SECONDS
		);
	}

	/**
	 * Limit the Posts screen to a rule's posts, or to the posts a rule change opens.
	 *
	 * @since $$next-version$$
	 */
	public static function filter_posts_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		if ( isset( $_GET['paywall_rule'] ) ) {
			list( $query_vars, $notice ) = self::rule_list( sanitize_key( $_GET['paywall_rule'] ) );
		} elseif ( isset( $_GET['paywall_opened'] ) ) {
			list( $query_vars, $notice ) = self::opened_list( sanitize_key( $_GET['paywall_opened'] ) );
		} else {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		add_action(
			'pre_get_posts',
			static function ( $query ) use ( $query_vars ) {
				if ( $query->is_main_query() ) {
					foreach ( $query_vars as $name => $value ) {
						$query->set( $name, $value );
					}
				}
			}
		);
		add_action(
			'admin_notices',
			static function () use ( $notice ) {
				wp_admin_notice( esc_html( $notice ), array( 'type' => 'info' ) );
			}
		);
	}

	/**
	 * Query and notice for the posts a rule covers.
	 *
	 * @param string $rule_id Rule ID.
	 * @return array{0: array, 1: string}
	 */
	private static function rule_list( $rule_id ) {
		$rules = Rules::get();
		$rule  = is_array( $rules ) ? array_column( $rules, null, 'id' )[ $rule_id ] ?? null : null;
		if ( ! $rule ) {
			return array( array( 'post__in' => array( 0 ) ), __( 'This paywall rule could not be found. It may have been removed.', 'jetpack' ) );
		}
		return array(
			array( 'tax_query' => Rules::tax_query( $rule ) ),
			sprintf(
				/* translators: %s: name of a paywall rule. */
				__( 'These posts match the paywall rule “%s”. A stricter rule or a setting chosen for a post can still decide who reads it. The Newsletter column shows who can read each post.', 'jetpack' ),
				html_entity_decode( $rule['name'], ENT_QUOTES, 'UTF-8' )
			),
		);
	}

	/**
	 * Query and notice for the posts a rule change opens.
	 *
	 * @param string $key Confirmation value that identifies the change.
	 * @return array{0: array, 1: string}
	 */
	private static function opened_list( $key ) {
		$list = get_transient( self::TRANSIENT_PREFIX . $key );
		if ( ! is_array( $list ) ) {
			return array( array( 'post__in' => array( 0 ) ), __( 'This list has expired. Change the paywall rule again to see the posts it affects.', 'jetpack' ) );
		}

		$notice = __( 'Your paywall rule change opens these posts to more people. Until you confirm it, the Newsletter column shows who can read them now.', 'jetpack' );
		if ( $list['count'] > count( $list['ids'] ) ) {
			$notice .= ' ' . sprintf(
				/* translators: 1: number of posts listed. 2: total number of posts. */
				__( 'Showing the %1$s most recently created of %2$s posts.', 'jetpack' ),
				number_format_i18n( count( $list['ids'] ) ),
				number_format_i18n( $list['count'] )
			);
		}
		return array( array( 'post__in' => $list['ids'] ), $notice );
	}
}
