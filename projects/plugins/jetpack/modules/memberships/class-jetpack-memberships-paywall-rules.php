<?php
/**
 * Site-wide paywall rules that lock posts by category or tag.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Status\Host;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_ACCESS_SET_BY_HAND;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_TIER_ID_SETTINGS;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Stores paywall rules in one site option and finds the strictest rule covering a post.
 */
class Jetpack_Memberships_Paywall_Rules {
	const OPTION          = 'jetpack_paywall_rules';
	const PLAN_FEATURE    = 'paywall-rules';
	const FLAG            = 'newsletter-paywall-rules';
	const NAME_MAX_LENGTH = 200;
	const LISTS           = array(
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
	 * Expanded term sets before plan lookups, keyed by blog ID.
	 *
	 * @var array
	 */
	private static $expanded = array();

	/**
	 * Category parents before an edit, by site and term.
	 *
	 * @var int[][]
	 */
	private static $parents = array();

	/**
	 * Register the feature flag and watch for changes to post access.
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
		add_filter( 'pre_option_' . self::OPTION, array( __CLASS__, 'read_persistent_rules' ), 10, 3 );
		add_action( 'add_option_' . self::OPTION, static fn( $option, $rules ) => self::rules_changed( (bool) $rules ), 10, 2 );
		add_action( 'update_option_' . self::OPTION, static fn( $old, $new ) => self::rules_changed( $old || $new ), 10, 2 );
		add_action( 'delete_option_' . self::OPTION, static fn() => self::rules_changed( true ) );

		add_action(
			'clean_taxonomy_cache',
			static function ( $taxonomy ) {
				if ( 'category' === $taxonomy && isset( self::$expanded[ get_current_blog_id() ] ) ) {
					self::flush();
				}
			}
		);
		add_action( 'edit_terms', array( __CLASS__, 'remember_parent' ), 10, 2 );
		add_action( 'edited_category', array( __CLASS__, 'on_category_edit' ) );

		add_action( 'added_term_relationship', static fn( $post_id, $tt_id, $taxonomy ) => self::post_changed( $post_id, $taxonomy, array( $tt_id ), true ), 10, 3 );
		add_action( 'deleted_term_relationships', static fn( $post_id, $tt_ids, $taxonomy = null ) => self::post_changed( $post_id, $taxonomy, $tt_ids ), 10, 3 );

		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_access_meta_change' ), 10, 3 );
		}
	}

	/**
	 * A delayed cache fill can restore old rules or mark them missing after a save.
	 * Read the row for both resolution and update_option()'s comparison, except on WordPress.com Simple.
	 *
	 * @param mixed  $pre     Previously filtered option value.
	 * @param string $option  Option name.
	 * @param mixed  $default Default if absent.
	 * @return mixed
	 */
	public static function read_persistent_rules( $pre, $option, $default ) {
		if ( false !== $pre || ! wp_using_ext_object_cache() || ( new Host() )->is_wpcom_simple() || ! self::is_enabled() ) {
			return $pre;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The resolver caches prepared rules per request.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", $option ) );
		return null === $value ? $default : maybe_unserialize( $value );
	}

	/**
	 * Discard cached rules after a successful option write.
	 *
	 * @param bool $changed Whether either list contained rules.
	 */
	private static function rules_changed( $changed ) {
		// A slower writer can populate the option cache after a later database write.
		wp_cache_delete( self::OPTION, 'options' );
		self::flush();
		if ( $changed && self::is_enabled() ) {
			self::purge();
		}
	}

	/**
	 * Remember the previous parent so renames do not purge the site.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy slug.
	 */
	public static function remember_parent( $term_id, $taxonomy ) {
		if ( 'category' === $taxonomy && self::is_enabled() && self::uses_terms( 'categories' ) ) {
			self::$parents[ get_current_blog_id() ][ $term_id ] = get_term( $term_id, 'category' )->parent ?? -1;
		}
	}

	/**
	 * Purge inherited restrictions after WordPress rebuilds the hierarchy.
	 *
	 * @param int $term_id Edited category.
	 */
	public static function on_category_edit( $term_id ) {
		$blog_id = get_current_blog_id();
		if ( ! isset( self::$parents[ $blog_id ][ $term_id ] ) ) {
			return;
		}
		$parent  = self::$parents[ $blog_id ][ $term_id ];
		$current = get_term( $term_id, 'category' )->parent ?? null;
		unset( self::$parents[ $blog_id ][ $term_id ] );
		if ( $parent === $current ) {
			return;
		}
		if ( -1 === $parent || null === $current || self::uses_terms( 'categories', array( $parent, $current ) ) ) {
			self::purge();
		}
	}

	/**
	 * Handle changes to the override and its saved audience and tier.
	 *
	 * @param int|int[] $meta_id Meta ID or deleted IDs.
	 * @param int       $post_id Post ID, or zero for a bulk delete.
	 * @param string    $key     Meta key.
	 */
	public static function on_access_meta_change( $meta_id, $post_id, $key ) {
		if ( ! str_starts_with( $key, '_jetpack_newsletter_' ) ) {
			return;
		}

		require_once __DIR__ . '/../../extensions/blocks/subscriptions/constants.php';

		if ( ! in_array( $key, array( META_NAME_FOR_POST_ACCESS_SET_BY_HAND, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, META_NAME_FOR_POST_TIER_ID_SETTINGS ), true ) ) {
			return;
		}
		self::post_changed( $post_id );
	}

	/**
	 * Check include and exclude lists, including descendants.
	 *
	 * @param string     $key Rule list name.
	 * @param int[]|null $ids Term IDs, or null for any term in the list.
	 * @return bool
	 */
	private static function uses_terms( $key, $ids = null ) {
		$changed = null === $ids ? null : array_flip( $ids );
		foreach ( self::expanded() as $rule ) {
			$set = $rule['sets'][ $key ] ?? array();
			if ( $set && ( null === $changed || array_intersect_key( $changed, $set ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Clear local decisions immediately, including for unpublished posts.
	 *
	 * @param int         $post_id  Post ID or zero for all posts.
	 * @param string|null $taxonomy Sync can omit the taxonomy on removal.
	 * @param int[]       $tt_ids   Changed term taxonomy IDs.
	 * @param bool        $added    Whether WordPress just inserted a relationship.
	 */
	private static function post_changed( $post_id, $taxonomy = null, $tt_ids = array(), $added = false ) {
		$key = array_search( $taxonomy, self::LISTS, true );
		if ( null !== $taxonomy && false === $key ) {
			return;
		}

		if ( ! $post_id ) {
			self::flush();
		} elseif ( class_exists( 'Jetpack_Memberships', false ) ) {
			Jetpack_Memberships::clear_post_access_cache( $post_id );
		}

		if ( ! self::is_enabled() || ! self::expanded() ) {
			return;
		}
		$check_terms = false !== $key && $tt_ids;
		if ( $check_terms && ! self::uses_terms( $key ) ) {
			return;
		}
		// A later term can fail before wp_set_object_terms() clears these caches.
		if ( $check_terms && $added ) {
			wp_cache_delete( $post_id, $taxonomy . '_relationships' );
			wp_cache_set_terms_last_changed();
		}

		if ( $post_id && ( 'post' !== get_post_type( $post_id ) || 'publish' !== get_post_status( $post_id ) ) ) {
			return;
		}
		if ( $check_terms ) {
			$ids = get_terms(
				array(
					'taxonomy'               => $taxonomy,
					'term_taxonomy_id'       => $tt_ids,
					'fields'                 => 'ids',
					'hide_empty'             => false,
					'update_term_meta_cache' => false,
					'suppress_filter'        => true,
				)
			);
			if ( is_array( $ids ) && count( $ids ) === count( $tt_ids ) && ! self::uses_terms( $key, $ids ) ) {
				return;
			}
		}
		self::purge( $post_id );
	}

	/**
	 * Notify caches that store reader-facing copies.
	 *
	 * @param int $post_id Post ID or zero for all posts.
	 */
	private static function purge( $post_id = 0 ) {
		/**
		 * Invalidate copies of posts whose effective paywall access may have changed.
		 *
		 * @since $$next-version$$
		 * @param int $blog_id Site ID.
		 * @param int $post_id Post ID or zero for the entire site.
		 */
		do_action( 'jetpack_paywall_access_changed', get_current_blog_id(), (int) $post_id );

		// Archives and feeds can also contain the post. The host combines purges at shutdown.
		do_action( 'edge_cache_purge_domain' );
	}

	/**
	 * Forget prepared rules and resolved post access for this request.
	 */
	public static function flush() {
		self::$expanded = array();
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
	 * Fingerprint of the stored rules, so a client can tell that they changed since it read them.
	 *
	 * @param array[]|null $rules Rules to fingerprint. Defaults to the current stored rules.
	 * @return string
	 */
	public static function revision( $rules = null ) {
		return md5( maybe_serialize( $rules ?? self::get() ) );
	}

	/**
	 * Whether the site's plan allows adding and changing rules.
	 *
	 * @return bool
	 */
	public static function plan_allows_editing() {
		return Current_Plan::supports( self::PLAN_FEATURE );
	}

	/**
	 * The strictest rule covering a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null The rule, or null when none covers the post. Its `conflict` is true when another covering rule names a plan in a different currency.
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

		$match = null;
		foreach ( $rules as $rule ) {
			if ( ! self::covers( $rule, $post_terms ) ) {
				continue;
			}
			$match ??= $rule + array( 'conflict' => false );
			if ( '' === $rule['currency'] ) {
				break;
			}
			if ( $rule['currency'] !== $match['currency'] ) {
				$match['conflict'] = true;
				break;
			}
		}
		unset( $match['sets'], $match['currency'] );
		return $match;
	}

	/**
	 * Validate rules sent by a client and normalize them for storage.
	 *
	 * A rule identical to its stored version is kept even if its plan is gone, so it can't block unrelated changes.
	 *
	 * @param mixed $rules Rules to validate.
	 * @return array|WP_Error
	 */
	public static function sanitize( $rules ) {
		if ( ! is_array( $rules ) || ! array_is_list( $rules ) ) {
			return self::invalid( 0, __( 'rules must be a list.', 'jetpack' ) );
		}

		$stored   = array_column( self::get(), null, 'id' );
		$plan_ids = null;
		$tier_ids = null;
		$seen_ids = array();
		$clean    = array();
		foreach ( $rules as $index => $rule ) {
			if ( ! is_array( $rule ) ) {
				return self::invalid( $index, __( 'must be an object.', 'jetpack' ) );
			}

			$id = $rule['id'] ?? '';
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9-]{1,36}$/', $id ) || isset( $seen_ids[ $id ] ) ) {
				$id = wp_generate_uuid4();
			}
			$seen_ids[ $id ] = true;

			$name = is_string( $rule['name'] ?? null ) ? sanitize_text_field( $rule['name'] ) : '';
			if ( '' === $name || mb_strlen( $name ) > self::NAME_MAX_LENGTH ) {
				/* translators: %d: maximum number of characters. */
				return self::invalid( $index, sprintf( __( 'name is required, with at most %d characters.', 'jetpack' ), self::NAME_MAX_LENGTH ) );
			}

			if ( 'post' !== ( $rule['post_type'] ?? 'post' ) ) {
				return self::invalid( $index, __( 'post_type must be "post".', 'jetpack' ) );
			}

			$access = $rule['access'] ?? '';
			if ( ! in_array( $access, array( Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS, Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS ), true ) ) {
				return self::invalid( $index, __( 'access must be "subscribers" or "paid_subscribers".', 'jetpack' ) );
			}

			$tier_id = $rule['tier_id'] ?? 0;
			if ( ! self::is_integer_id( $tier_id ) || $tier_id < 0 ) {
				return self::invalid( $index, __( 'tier_id must be a newsletter plan ID or 0.', 'jetpack' ) );
			}
			$tier_id = (int) $tier_id;
			$is_paid = Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS === $access;
			if ( $tier_id && ! $is_paid ) {
				return self::invalid( $index, __( 'tier_id needs access "paid_subscribers".', 'jetpack' ) );
			}

			$out = array(
				'id'         => $id,
				'name'       => $name,
				'post_type'  => 'post',
				'categories' => null,
				'tags'       => null,
				'access'     => $access,
				'tier_id'    => $tier_id,
			);
			foreach ( self::LISTS as $key => $taxonomy ) {
				if ( ! isset( $rule[ $key ] ) ) {
					continue;
				}
				$list = $rule[ $key ];
				if ( ! is_array( $list ) || ! in_array( $list['mode'] ?? '', array( 'include', 'exclude' ), true ) ) {
					/* translators: %s: "categories" or "tags", in English. */
					return self::invalid( $index, sprintf( __( '%s.mode must be "include" or "exclude".', 'jetpack' ), $key ) );
				}
				$terms = $list['terms'] ?? null;
				if ( ! is_array( $terms ) || ! $terms || ! array_is_list( $terms )
					|| ! array_all( $terms, fn( $term ) => self::is_integer_id( $term ) && $term > 0 ) ) {
					/* translators: %s: "categories" or "tags", in English. */
					return self::invalid( $index, sprintf( __( '%s.terms must list at least one term ID.', 'jetpack' ), $key ) );
				}
				$out[ $key ] = array(
					'mode'  => $list['mode'],
					'terms' => array_values( array_unique( array_map( 'intval', $terms ) ) ),
				);
			}

			$clean[] = $out;
			if ( ( $stored[ $id ] ?? null ) === $out ) {
				continue;
			}

			if ( $is_paid ) {
				$plan_ids ??= Jetpack_Memberships::get_all_newsletter_plan_ids( false );
				if ( ! $plan_ids ) {
					return self::invalid( $index, __( 'access "paid_subscribers" needs a newsletter plan, and none was found on this site.', 'jetpack' ) );
				}
			}
			if ( $tier_id ) {
				$tier_ids ??= self::monthly_tier_ids();
				if ( ! in_array( $tier_id, $tier_ids, true ) ) {
					return self::invalid( $index, __( 'tier_id is not a monthly newsletter plan on this site.', 'jetpack' ) );
				}
			}
			foreach ( self::LISTS as $key => $taxonomy ) {
				if ( ! $out[ $key ] ) {
					continue;
				}
				$found = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'include'    => $out[ $key ]['terms'],
						'fields'     => 'ids',
						'hide_empty' => false,
					)
				);
				if ( is_wp_error( $found ) || count( $found ) !== count( $out[ $key ]['terms'] ) ) {
					/* translators: %s: "categories" or "tags", in English. */
					return self::invalid( $index, sprintf( __( '%s.terms lists a term that does not exist.', 'jetpack' ), $key ) );
				}
			}
		}
		return $clean;
	}

	/**
	 * Check strings before conversion because a float can round a fractional ID to an existing ID or zero.
	 *
	 * @param mixed $value Submitted term or tier ID.
	 * @return bool
	 */
	private static function is_integer_id( $value ) {
		if ( is_string( $value ) ) {
			return preg_match( '/^\s*\+?0*([0-9]+)(?:\.0+)?\s*$/D', $value, $matches )
				&& (string) (int) $value === $matches[1];
		}
		return is_int( $value ) || ( is_float( $value ) && (float) (int) $value === $value );
	}

	/**
	 * Pairs of rules that name plans in different currencies and cover at least one post in common.
	 *
	 * @param array $rules Rules.
	 * @return array[] Pairs of zero-based rule positions.
	 */
	public static function conflicts( $rules ) {
		$plans = self::tier_plans( $rules );
		$pairs = array();
		foreach ( $rules as $a => $rule ) {
			foreach ( array_slice( $rules, $a + 1, null, true ) as $b => $other ) {
				$currency       = $plans[ $rule['tier_id'] ?? 0 ]['currency'] ?? '';
				$other_currency = $plans[ $other['tier_id'] ?? 0 ]['currency'] ?? '';
				if ( '' !== $currency && '' !== $other_currency && $currency !== $other_currency && self::share_a_post( $rule, $other ) ) {
					$pairs[] = array( $a, $b );
				}
			}
		}
		return $pairs;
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
	 * Expand descendants without loading subscription plans on term writes.
	 *
	 * @return array
	 */
	private static function expanded() {
		$blog_id = get_current_blog_id();
		if ( isset( self::$expanded[ $blog_id ] ) ) {
			return self::$expanded[ $blog_id ];
		}

		$rules = self::get();
		if ( ! $rules ) {
			self::$expanded[ $blog_id ] = array();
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

		self::$expanded[ $blog_id ] = $rules;
		return $rules;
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

		$rules = self::expanded();
		$plans = self::tier_plans( $rules );
		$keys  = array();
		foreach ( $rules as $index => $rule ) {
			$plan                        = $plans[ $rule['tier_id'] ] ?? null;
			$rules[ $index ]['currency'] = $plan['currency'] ?? '';
			// match() stops at the first rule without a known currency, so those sort after the ones with one.
			$keys[ $index ] = array( self::level( $rule ), '' !== $rules[ $index ]['currency'], $plan['price'] ?? 0, -$index );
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
			$has_listed_term = (bool) array_intersect_key( $post_terms[ $taxonomy ], $rule['sets'][ $key ] );
			$is_include      = 'include' === $rule[ $key ]['mode'];
			if ( $has_listed_term !== $is_include ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether any post that follows rules is covered by both rules.
	 *
	 * @param array $rule  Rule.
	 * @param array $other Another rule.
	 * @return bool
	 */
	private static function share_a_post( $rule, $other ) {
		$tax_query = array();
		foreach ( array( $rule, $other ) as $one ) {
			foreach ( self::LISTS as $key => $taxonomy ) {
				if ( ! empty( $one[ $key ]['terms'] ) ) {
					$tax_query[] = array(
						'taxonomy' => $taxonomy,
						'terms'    => $one[ $key ]['terms'],
						'operator' => 'include' === $one[ $key ]['mode'] ? 'IN' : 'NOT IN',
					);
				}
			}
		}
		return (bool) get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'orderby'        => 'none',
				'tax_query'      => $tax_query,
				'meta_query'     => array(
					// @phan-suppress-next-line PhanPluginMixedKeyNoKey
					'relation' => 'OR',
					array(
						'key'     => Jetpack_Memberships::$post_access_set_by_hand_meta_name,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => Jetpack_Memberships::$post_access_set_by_hand_meta_name,
						'value'   => '1',
						'compare' => '!=',
					),
				),
			)
		);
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

		$all   = Jetpack_Memberships::get_all_plans();
		$plans = array();
		foreach ( is_array( $all ) ? $all : array() as $plan ) {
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
