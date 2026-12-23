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
		add_filter(
			'jetpack_admin_js_script_data',
			static function ( $data ) {
				if ( isset( $data['newsletter']['setupPaymentPlansUrl'] ) && self::is_enabled() && current_user_can( 'manage_options' ) && ( new Host() )->is_wpcom_platform() ) {
					require_once __DIR__ . '/class-jetpack-memberships.php';
					$data['newsletter']['paywallRules'] = array(
						'canEdit' => self::plan_allows_editing(),
						'tiers'   => array_map(
							static fn( $id ) => array(
								'id'   => $id,
								'name' => get_the_title( $id ),
							),
							self::monthly_tier_ids()
						),
					);
				}
				return $data;
			},
			20
		);
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_term_delete_warning' ) );
		add_action( 'delete_term', array( __CLASS__, 'on_delete_term' ), 10, 3 );
		add_filter( 'pre_option_' . self::OPTION, array( __CLASS__, 'read_persistent_rules' ), 10, 3 );
		// Returning the old value stops update_option() if its own read failed.
		add_filter( 'pre_update_option_' . self::OPTION, static fn( $new, $old ) => is_wp_error( $old ) ? $old : $new, 10, 2 );
		add_action( 'add_option_' . self::OPTION, static fn( $option, $rules ) => self::rules_changed( (bool) $rules ), 10, 2 );
		add_action( 'update_option_' . self::OPTION, static fn( $old, $new ) => self::rules_changed( $old || $new ), 10, 2 );
		add_action( 'delete_option_' . self::OPTION, static fn() => self::rules_changed( true ) );

		add_action(
			'clean_taxonomy_cache',
			static function ( $taxonomy ) {
				if ( 'category' === $taxonomy && self::rules_may_apply( 'categories' ) ) {
					self::flush();
					self::purge();
				}
			}
		);

		add_action( 'added_term_relationship', static fn( $post_id, $tt_id, $taxonomy ) => self::post_changed( $post_id, $taxonomy, true ), 10, 3 );
		add_action( 'deleted_term_relationships', static fn( $post_id, $tt_ids, $taxonomy = null ) => self::post_changed( $post_id, $taxonomy ), 10, 3 );

		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_access_meta_change' ), 10, 3 );
		}
	}

	/**
	 * Bypass the persistent cache because a late read can restore old rules or mark them missing.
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
		$rows = $wpdb->query( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", $option ) );
		if ( false === $rows ) {
			return new WP_Error( 'paywall_rules_unavailable', __( 'The paywall rules could not be read. Reload to check the current rules before trying again.', 'jetpack' ), array( 'status' => 503 ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the buffered result without running another query.
		return $rows ? maybe_unserialize( $wpdb->get_var() ) : $default;
	}

	/**
	 * Discard cached rules because concurrent writes can update the cache out of order.
	 *
	 * @param bool $changed Whether either list contained rules.
	 */
	private static function rules_changed( $changed ) {
		wp_cache_delete( self::OPTION, 'options' );
		self::flush();
		if ( $changed && self::is_enabled() ) {
			self::purge();
		}
	}

	/**
	 * Watch the manual override, audience and tier.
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
	 * Assume rules may apply if the lookup fails.
	 *
	 * @param string|null $key Rule list name, or null for any rule.
	 * @return bool
	 */
	private static function rules_may_apply( $key = null ) {
		if ( ! self::is_enabled() ) {
			return false;
		}

		$rules = self::get();
		return is_wp_error( $rules ) || array_any(
			$rules,
			static fn( $rule ) => null === $key || ! empty( $rule[ $key ]['terms'] )
		);
	}

	/**
	 * Refresh local access even for drafts, but purge only published posts or bulk changes.
	 *
	 * @param int         $post_id  Post ID or zero for all posts.
	 * @param string|null $taxonomy Sync can omit the taxonomy on removal.
	 * @param bool        $added    Whether WordPress just inserted a relationship.
	 */
	private static function post_changed( $post_id, $taxonomy = null, $added = false ) {
		$key = null === $taxonomy ? null : array_search( $taxonomy, self::LISTS, true );
		if ( false === $key ) {
			return;
		}

		if ( ! $post_id ) {
			self::flush();
		} elseif ( class_exists( 'Jetpack_Memberships', false ) ) {
			Jetpack_Memberships::clear_post_access_cache( $post_id );
		}

		// Another request may have changed the rules since this post was resolved.
		unset( self::$prepared[ get_current_blog_id() ] );
		if ( ! self::rules_may_apply( $key ) ) {
			return;
		}

		// A later term can fail before wp_set_object_terms() clears these caches.
		if ( $added ) {
			wp_cache_delete( $post_id, $taxonomy . '_relationships' );
			wp_cache_set_terms_last_changed();
		}

		if ( $post_id && ( 'post' !== get_post_type( $post_id ) || 'publish' !== get_post_status( $post_id ) ) ) {
			return;
		}
		self::purge( $post_id );
	}

	/**
	 * Purge the domain because archives and feeds can also contain the post.
	 *
	 * @param int $post_id Post ID or zero for all posts.
	 */
	private static function purge( $post_id = 0 ) {
		/**
		 * Invalidate copies of posts whose effective paywall access may have changed.
		 *
		 * @since 16.6
		 * @param int $blog_id Site ID.
		 * @param int $post_id Post ID or zero for the entire site.
		 */
		do_action( 'jetpack_paywall_access_changed', get_current_blog_id(), (int) $post_id );

		do_action( 'edge_cache_purge_domain' );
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
	 * @return array|WP_Error
	 */
	public static function get() {
		$rules = get_option( self::OPTION, array() );
		return is_array( $rules ) || is_wp_error( $rules ) ? $rules : array();
	}

	/**
	 * Fingerprint of the stored rules, so a client can tell that they changed since it read them.
	 *
	 * @param array[]|null $rules Rules to fingerprint. Defaults to the current stored rules.
	 * @return string|WP_Error
	 */
	public static function revision( $rules = null ) {
		$rules ??= self::get();
		return is_wp_error( $rules ) ? $rules : md5( maybe_serialize( $rules ) );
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
	 * @param int        $post_id Post ID.
	 * @param array|null $terms   Unsaved term IDs keyed by taxonomy, for editor previews.
	 * @return array|null A rule or null. Unreadable rules and currency conflicts set `conflict` for editor-only access.
	 */
	public static function match( $post_id, $terms = null ) {
		if ( 'post' !== get_post_type( $post_id ) ) {
			return null;
		}
		$rules = self::prepared();
		if ( ! is_array( $rules ) ) {
			return array(
				'id'       => null,
				'access'   => Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
				'tier_id'  => 0,
				'conflict' => true,
			);
		}
		if ( ! $rules ) {
			return null;
		}

		$post_terms = array();
		$used       = array_merge( ...array_map( 'array_keys', array_column( $rules, 'sets' ) ) );
		if ( $used && null === $terms ) {
			update_object_term_cache( array( $post_id ), 'post' );
		}
		foreach ( array_intersect_key( self::LISTS, array_flip( $used ) ) as $taxonomy ) {
			if ( null !== $terms ) {
				$post_terms[ $taxonomy ] = array_flip( $terms[ $taxonomy ] ?? array() );
				continue;
			}
			$cached                  = get_object_term_cache( $post_id, $taxonomy );
			$post_terms[ $taxonomy ] = is_array( $cached ) ? array_flip( wp_list_pluck( $cached, 'term_id' ) ) : array();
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
	 * @param mixed        $rules  Rules to validate.
	 * @param array[]|null $stored Rules used to check the revision.
	 * @return array|WP_Error
	 */
	public static function sanitize( $rules, $stored = null ) {
		if ( ! is_array( $rules ) || ! array_is_list( $rules ) ) {
			return self::invalid( 0, __( 'rules must be a list.', 'jetpack' ) );
		}

		$stored ??= self::get();
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$stored   = array_column( $stored, null, 'id' );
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
	 * Warn on the Categories and Tags screens before deleting a term that a rule uses.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue_term_delete_warning( $hook ) {
		if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) || ! self::is_enabled() ) {
			return;
		}
		$taxonomy = get_current_screen()->taxonomy;
		if ( ! in_array( $taxonomy, self::LISTS, true ) || ! current_user_can( get_taxonomy( $taxonomy )->cap->delete_terms ) ) {
			return;
		}

		$warnings = self::term_delete_warnings( $taxonomy );
		if ( array() === $warnings ) {
			return;
		}
		$data = array(
			'rules'      => $warnings,
			/* translators: %d: number of paywall rules. */
			'intro'      => __( 'Paywall rules affected: %d', 'jetpack' ),
			'unreadable' => __( 'Your paywall rules could not be read. Deleting this may change who can read your posts.', 'jetpack' ),
			'outro'      => __( 'This action cannot be undone.', 'jetpack' ),
		);

		$handle = 'jetpack-paywall-rules-term-delete';
		wp_enqueue_script( $handle, plugins_url( 'paywall-rules-term-delete.js', __FILE__ ), array( 'admin-tags', 'common', 'jquery' ), JETPACK__VERSION, true );
		wp_add_inline_script( $handle, 'window.jetpackPaywallTermDelete = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
	}

	/**
	 * What deleting terms does to each rule that lists terms in a taxonomy.
	 *
	 * @param string $taxonomy "category" or "post_tag".
	 * @return array[]|null Null if the rules can't be read.
	 */
	private static function term_delete_warnings( $taxonomy ) {
		$rules = self::get();
		if ( is_wp_error( $rules ) ) {
			return null;
		}

		$key    = array_search( $taxonomy, self::LISTS, true );
		$rules  = array_filter( $rules, static fn( $rule ) => ! empty( $rule[ $key ]['terms'] ) );
		$listed = array_merge( array(), ...array_column( array_column( $rules, $key ), 'terms' ) );
		if ( ! $listed ) {
			return array();
		}

		// A rule can still list deleted terms. They match no posts, but on_delete_term() keeps the rule for them.
		$existing = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'include'    => $listed,
				'fields'     => 'ids',
				'hide_empty' => false,
			)
		);
		$children = _get_term_hierarchy( $taxonomy );
		$is_tag   = 'post_tag' === $taxonomy;
		$warnings = array();
		// Browsers can cut off a long dialog, so list rules that may be removed before lost exceptions.
		usort( $rules, static fn( $a, $b ) => strcmp( $b[ $key ]['mode'], $a[ $key ]['mode'] ) );
		foreach ( $rules as $rule ) {
			$terms = array_values( array_intersect( $rule[ $key ]['terms'], $existing ) );
			if ( ! $terms ) {
				continue;
			}

			if ( 'include' === $rule[ $key ]['mode'] ) {
				$emptied = count( $terms ) === count( $rule[ $key ]['terms'] )
					/* translators: %s: name of a paywall rule. */
					? __( 'The entire rule “%s” will be removed. Posts protected only by this rule may become public.', 'jetpack' )
					/* translators: %s: name of a paywall rule. */
					: __( '“%s” will no longer match any posts. Posts protected only by this rule may become public.', 'jetpack' );
				$kept = $is_tag
					/* translators: %s: name of a paywall rule. */
					? __( '“%s” will keep its remaining tags. Posts it covered only through what you delete may become public.', 'jetpack' )
					/* translators: %s: name of a paywall rule. */
					: __( '“%s” will keep its remaining categories. Posts it covered only through what you delete may become public.', 'jetpack' );
			} else {
				$kept = $is_tag
					/* translators: %s: name of a paywall rule. */
					? __( '“%s” will keep its remaining excluded tags. Posts it excluded only through what you delete may become restricted.', 'jetpack' )
					/* translators: %s: name of a paywall rule. */
					: __( '“%s” will keep its remaining excluded categories. Posts it excluded only through what you delete may become restricted.', 'jetpack' );
				if ( empty( $rule[ $is_tag ? 'categories' : 'tags' ]['terms'] ) ) {
					/* translators: %s: name of a paywall rule. */
					$emptied = __( '“%s” will lose its exception and apply to all posts, except posts with their own access setting.', 'jetpack' );
				} elseif ( $is_tag ) {
					/* translators: %s: name of a paywall rule. */
					$emptied = __( '“%s” will lose its tag exception. It will apply to all posts that match its category filter, except posts with their own access setting.', 'jetpack' );
				} else {
					/* translators: %s: name of a paywall rule. */
					$emptied = __( '“%s” will lose its category exception. It will apply to all posts that match its tag filter, except posts with their own access setting.', 'jetpack' );
				}
			}

			$name       = html_entity_decode( $rule['name'], ENT_QUOTES, 'UTF-8' );
			$warnings[] = array(
				'terms'   => array_map(
					static fn( $term ) => array(
						'id'     => $term,
						'covers' => array_keys( self::with_descendants( array( $term ), $children ) ),
					),
					$terms
				),
				'kept'    => sprintf( $kept, $name ),
				'emptied' => sprintf( $emptied, $name ),
			);
		}
		return $warnings;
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
		if ( ! is_array( $rules ) ) {
			self::flush();
			self::purge();
			return;
		}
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
	 * @return array|WP_Error
	 */
	private static function prepared() {
		$blog_id = get_current_blog_id();
		if ( isset( self::$prepared[ $blog_id ] ) ) {
			return self::$prepared[ $blog_id ];
		}

		$rules = self::get();
		if ( ! is_array( $rules ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			if ( function_exists( 'batcache_cancel' ) ) {
				batcache_cancel();
			}
			nocache_headers();
			self::$prepared[ $blog_id ] = $rules;
			return $rules;
		}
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
				$rules[ $index ]['sets'][ $key ] = self::with_descendants( $terms, 'category' === $taxonomy ? $category_children : array() );
			}
		}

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
	 * Widen a term list to its descendants.
	 *
	 * @param int[]   $terms    Listed term IDs.
	 * @param array[] $children Child term IDs by parent ID.
	 * @return array Term IDs as keys.
	 */
	private static function with_descendants( $terms, $children ) {
		$set = array_flip( $terms );
		while ( $terms ) {
			foreach ( $children[ array_pop( $terms ) ] ?? array() as $child ) {
				if ( ! isset( $set[ $child ] ) ) {
					$set[ $child ] = true;
					$terms[]       = $child;
				}
			}
		}
		return $set;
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
