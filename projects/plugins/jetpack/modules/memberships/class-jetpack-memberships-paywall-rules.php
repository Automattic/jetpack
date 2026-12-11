<?php
/**
 * Site-wide paywall rules that lock posts by category or tag.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Stores paywall rules in one site option and finds the strictest rule covering a post.
 */
class Jetpack_Memberships_Paywall_Rules {
	const OPTION       = 'jetpack_paywall_rules';
	const PLAN_FEATURE = 'paywall-rules';
	const FLAG         = 'newsletter-paywall-rules';
	const LISTS        = array(
		'categories' => 'category',
		'tags'       => 'post_tag',
	);

	/**
	 * Rules sorted strictest first with term sets ready for lookup, keyed by blog ID.
	 *
	 * @var array
	 */
	private static $prepared = array();

	/**
	 * Register the feature flag, and hook term deletion and the cache flush.
	 */
	public static function init() {
		Feature_Flags::register(
			self::FLAG,
			array(
				'default'     => false,
				'description' => 'Lock posts site-wide by category or tag with paywall rules.',
				'owner'       => 'jetpack-newsletter',
			)
		);
		add_action( 'delete_term', array( __CLASS__, 'on_delete_term' ), 10, 3 );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'delete_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	/**
	 * Forget prepared rules and resolved post access for this request.
	 */
	public static function flush() {
		self::$prepared = array();
		if ( class_exists( 'Jetpack_Memberships', false ) ) {
			Jetpack_Memberships::clear_post_access_level_cache();
			Jetpack_Memberships::clear_cache();
		}
	}

	/**
	 * Whether paywall rules are switched on for this site.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return Feature_Flags::is_enabled( self::FLAG );
	}

	/**
	 * The stored rules.
	 *
	 * @return array
	 */
	public static function get() {
		$rules = get_option( self::OPTION, array() );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Whether the current user may create, change or remove rules.
	 *
	 * @return bool
	 */
	public static function user_can_edit() {
		return current_user_can( 'manage_options' ) && Current_Plan::supports( self::PLAN_FEATURE );
	}

	/**
	 * The strictest rule covering a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null The rule, or null when none covers the post.
	 */
	public static function match( $post_id ) {
		$rules = self::prepared();
		if ( ! $rules || 'post' !== get_post_type( $post_id ) ) {
			return null;
		}

		$post_terms = array();
		$used       = array_merge( ...array_map( 'array_keys', array_column( $rules, 'sets' ) ) );
		if ( $used ) {
			update_object_term_cache( array( $post_id ), 'post' );
		}
		foreach ( array_intersect_key( self::LISTS, array_flip( $used ) ) as $taxonomy ) {
			$terms                   = get_object_term_cache( $post_id, $taxonomy );
			$post_terms[ $taxonomy ] = is_array( $terms ) ? array_flip( wp_list_pluck( $terms, 'term_id' ) ) : array();
		}

		foreach ( $rules as $rule ) {
			if ( self::covers( $rule, $post_terms ) ) {
				unset( $rule['sets'] );
				return $rule;
			}
		}
		return null;
	}

	/**
	 * Validate rules sent by a client and normalize them for storage.
	 *
	 * @param mixed $rules Rules to validate.
	 * @return array|WP_Error
	 */
	public static function sanitize( $rules ) {
		if ( ! is_array( $rules ) ) {
			return self::invalid( 0, __( 'rules must be a list.', 'jetpack' ) );
		}

		$tier_ids = null;
		$seen_ids = array();
		$clean    = array();
		foreach ( array_values( $rules ) as $index => $rule ) {
			if ( ! is_array( $rule ) ) {
				return self::invalid( $index, __( 'must be an object.', 'jetpack' ) );
			}

			$id = $rule['id'] ?? '';
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9-]{1,36}$/', $id ) || isset( $seen_ids[ $id ] ) ) {
				$id = wp_generate_uuid4();
			}
			$seen_ids[ $id ] = true;

			if ( 'post' !== ( $rule['post_type'] ?? 'post' ) ) {
				return self::invalid( $index, __( 'post_type must be "post".', 'jetpack' ) );
			}

			$access = $rule['access'] ?? '';
			if ( ! in_array( $access, array( Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS, Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS ), true ) ) {
				return self::invalid( $index, __( 'access must be "subscribers" or "paid_subscribers".', 'jetpack' ) );
			}

			$tier_id = $rule['tier_id'] ?? 0;
			if ( ! is_numeric( $tier_id ) || (int) $tier_id < 0 ) {
				return self::invalid( $index, __( 'tier_id must be a newsletter plan ID or 0.', 'jetpack' ) );
			}
			$tier_id = (int) $tier_id;
			if ( $tier_id ) {
				if ( Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS !== $access ) {
					return self::invalid( $index, __( 'tier_id needs access "paid_subscribers".', 'jetpack' ) );
				}
				$tier_ids ??= self::monthly_tier_ids();
				if ( ! in_array( $tier_id, $tier_ids, true ) ) {
					return self::invalid( $index, __( 'tier_id is not a monthly newsletter plan on this site.', 'jetpack' ) );
				}
			}

			$out = array(
				'id'         => $id,
				'post_type'  => 'post',
				'categories' => null,
				'tags'       => null,
				'access'     => $access,
				'tier_id'    => $tier_id,
			);
			foreach ( self::LISTS as $key => $taxonomy ) {
				if ( empty( $rule[ $key ] ) ) {
					continue;
				}
				$list = $rule[ $key ];
				if ( ! is_array( $list ) || ! in_array( $list['mode'] ?? '', array( 'include', 'exclude' ), true ) ) {
					/* translators: %s: "categories" or "tags", in English. */
					return self::invalid( $index, sprintf( __( '%s.mode must be "include" or "exclude".', 'jetpack' ), $key ) );
				}
				$terms = $list['terms'] ?? null;
				if ( ! is_array( $terms ) || ! $terms || count( array_filter( $terms, fn( $term ) => is_numeric( $term ) && (int) $term > 0 ) ) !== count( $terms ) ) {
					/* translators: %s: "categories" or "tags", in English. */
					return self::invalid( $index, sprintf( __( '%s.terms must list at least one term ID.', 'jetpack' ), $key ) );
				}
				$terms = array_values( array_unique( array_map( 'intval', $terms ) ) );
				$found = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'include'    => $terms,
						'fields'     => 'ids',
						'hide_empty' => false,
					)
				);
				if ( is_wp_error( $found ) || count( $found ) !== count( $terms ) ) {
					/* translators: %s: "categories" or "tags", in English. */
					return self::invalid( $index, sprintf( __( '%s.terms lists a term that does not exist.', 'jetpack' ), $key ) );
				}
				$out[ $key ] = array(
					'mode'  => $list['mode'],
					'terms' => $terms,
				);
			}
			$clean[] = $out;
		}
		return $clean;
	}

	/**
	 * Drop a deleted term from every rule. An Include list left empty removes its rule; an empty Exclude list goes alone.
	 *
	 * @param int    $term_id  Deleted term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy slug.
	 */
	public static function on_delete_term( $term_id, $tt_id, $taxonomy ) {
		$key = array_search( $taxonomy, self::LISTS, true );
		if ( false === $key ) {
			return;
		}

		$term_id = (int) $term_id;
		$rules   = self::get();
		$changed = false;
		foreach ( $rules as $index => $rule ) {
			$list = $rule[ $key ] ?? null;
			if ( ! is_array( $list ) || empty( $list['terms'] ) || ! in_array( $term_id, $list['terms'], true ) ) {
				continue;
			}
			$changed = true;
			$terms   = array_values( array_diff( $list['terms'], array( $term_id ) ) );
			if ( $terms ) {
				$rules[ $index ][ $key ]['terms'] = $terms;
			} elseif ( 'include' === ( $list['mode'] ?? '' ) ) {
				unset( $rules[ $index ] );
			} else {
				$rules[ $index ][ $key ] = null;
			}
		}

		if ( $changed ) {
			update_option( self::OPTION, array_values( $rules ) );
		}
	}

	/**
	 * Rules sorted strictest first, with category lists widened to their sub-categories.
	 *
	 * @return array
	 */
	private static function prepared() {
		$blog_id = get_current_blog_id();
		if ( isset( self::$prepared[ $blog_id ] ) ) {
			return self::$prepared[ $blog_id ];
		}

		$rules = self::get();
		if ( ! $rules ) {
			self::$prepared[ $blog_id ] = array();
			return array();
		}

		// Read once: get_term_children() re-reads and unserializes this option on every recursive call.
		$category_children = _get_term_hierarchy( 'category' );
		foreach ( $rules as $index => $rule ) {
			$rules[ $index ]['sets'] = array();
			foreach ( self::LISTS as $key => $taxonomy ) {
				$terms = $rule[ $key ]['terms'] ?? null;
				if ( ! is_array( $terms ) || ! $terms ) {
					continue;
				}
				$set = array_flip( $terms );
				if ( 'category' === $taxonomy ) {
					$stack = $terms;
					while ( $stack ) {
						foreach ( $category_children[ array_pop( $stack ) ] ?? array() as $child ) {
							if ( ! isset( $set[ $child ] ) ) {
								$set[ $child ] = true;
								$stack[]       = $child;
							}
						}
					}
				}
				$rules[ $index ]['sets'][ $key ] = $set;
			}
		}

		$plans      = self::tier_plans( $rules );
		$currencies = array();
		$keys       = array();
		foreach ( $rules as $index => $rule ) {
			$plan = $plans[ $rule['tier_id'] ] ?? null;
			if ( $plan ) {
				$currencies[ $plan['currency'] ] ??= $index;
			}
			// Prices only compare within one currency; currencies, then equal rules, keep their stored order.
			$keys[ $index ] = array( self::level( $rule ), $plan ? -$currencies[ $plan['currency'] ] : 0, $plan['price'] ?? 0, -$index );
		}
		uksort(
			$rules,
			function ( $a, $b ) use ( $keys ) {
				return $keys[ $b ] <=> $keys[ $a ];
			}
		);

		self::$prepared[ $blog_id ] = array_values( $rules );
		return self::$prepared[ $blog_id ];
	}

	/**
	 * Whether a rule covers a post with these terms.
	 *
	 * @param array $rule       Prepared rule.
	 * @param array $post_terms Post term IDs as keys, by taxonomy.
	 * @return bool
	 */
	private static function covers( $rule, $post_terms ) {
		foreach ( self::LISTS as $key => $taxonomy ) {
			if ( ! isset( $rule['sets'][ $key ] ) ) {
				continue;
			}
			$has_listed_term = (bool) array_intersect_key( $rule['sets'][ $key ], $post_terms[ $taxonomy ] );
			$is_include      = 'include' === $rule[ $key ]['mode'];
			if ( $has_listed_term !== $is_include ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * How strict a rule's audience is: a named plan beats all paid subscribers, which beats all subscribers.
	 *
	 * @param array $rule Rule.
	 * @return int
	 */
	private static function level( $rule ) {
		if ( Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS !== $rule['access'] ) {
			return 0;
		}
		return empty( $rule['tier_id'] ) ? 1 : 2;
	}

	/**
	 * Currency and price of each plan the rules name, read only when two or more plans need ordering.
	 *
	 * @param array $rules Rules.
	 * @return array Currency and price by plan ID.
	 */
	private static function tier_plans( $rules ) {
		$tier_ids = array_unique( array_filter( array_map( 'intval', array_column( $rules, 'tier_id' ) ) ) );
		if ( count( $tier_ids ) < 2 ) {
			return array();
		}

		$plans = array();
		foreach ( (array) Jetpack_Memberships::get_all_plans() as $plan ) {
			if ( in_array( (int) $plan->ID, $tier_ids, true ) ) {
				$plans[ (int) $plan->ID ] = array(
					'currency' => (string) self::plan_meta( $plan, 'jetpack_memberships_currency' ),
					'price'    => (float) self::plan_meta( $plan, 'jetpack_memberships_price' ),
				);
			}
		}
		return $plans;
	}

	/**
	 * IDs of the site's monthly newsletter plans, the ones a post's tier can name.
	 *
	 * @return int[]
	 */
	private static function monthly_tier_ids() {
		$newsletter = array_map( 'intval', Jetpack_Memberships::get_all_newsletter_plan_ids( false ) );
		$ids        = array();
		foreach ( (array) Jetpack_Memberships::get_all_plans() as $plan ) {
			if ( in_array( (int) $plan->ID, $newsletter, true ) && '1 month' === self::plan_meta( $plan, 'jetpack_memberships_interval' ) ) {
				$ids[] = (int) $plan->ID;
			}
		}
		return $ids;
	}

	/**
	 * A plan's meta value, from a local plan post or a WordPress.com plan object.
	 *
	 * @param WP_Post|object $plan Plan.
	 * @param string         $key  Meta key.
	 * @return mixed
	 */
	private static function plan_meta( $plan, $key ) {
		return $plan instanceof WP_Post ? $plan->$key : ( wp_list_pluck( $plan->metadata, 'value', 'key' )[ $key ] ?? null );
	}

	/**
	 * A 400 error naming the rule at fault.
	 *
	 * @param int    $index   Zero-based rule position.
	 * @param string $message What is wrong.
	 * @return WP_Error
	 */
	private static function invalid( $index, $message ) {
		return new WP_Error(
			'invalid_paywall_rule',
			/* translators: 1: rule position, starting at 1. 2: what is wrong with it. */
			sprintf( __( 'Rule %1$d: %2$s', 'jetpack' ), $index + 1, $message ),
			array( 'status' => 400 )
		);
	}
}

Jetpack_Memberships_Paywall_Rules::init();
