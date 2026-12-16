<?php
/**
 * Rules for the subscribe forms that show by themselves: when they open, on which posts, and how long they stay away once closed.
 *
 * @package automattic/jetpack-subscriptions
 */

namespace Automattic\Jetpack\Modules\Subscriptions;

use Automattic\Jetpack\Comments\Tracks as Comments_Tracks;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Status\Host;
use WP_Error;
use WP_Term;

/**
 * Each form keeps its rules in one array option. The defaults reproduce the form's fixed behaviour.
 *
 * @since $$next-version$$
 */
class Subscribe_Form_Rules {

	/**
	 * WordPress.com feature that unlocks the rules: Business and higher there, every Jetpack site.
	 */
	const FEATURE = 'subscribe-form-rules';

	/**
	 * How long a form stays away once it has opened. `session` lasts until the browser closes.
	 */
	const DISMISS_WAITS = array( 'session', 'day', 'week', 'month', 'forever' );

	const MAX_DELAY = 3600;

	/**
	 * `include` limits a form to posts with one of the chosen terms; `exclude` keeps it off them.
	 */
	const TERM_MODES = array( 'include', 'exclude' );

	/**
	 * The rule groups a form can take, by the fields that make them up. A form has a group when its defaults hold its fields.
	 */
	const GROUPS = array(
		'timing'      => array( 'delay', 'scroll' ),
		'dismiss'     => array( 'dismiss_wait' ),
		'where'       => array( 'terms' ),
		'other_pages' => array( 'show_on_other_pages' ),
	);

	/**
	 * Where a form shows with no term rules: everywhere. `terms` holds at most one rule per taxonomy,
	 * each with `taxonomy`, `mode` and `ids`.
	 */
	const WHERE_DEFAULTS = array(
		'terms' => array(),
	);

	/**
	 * The forms that take rules, with their option and the rules they follow today.
	 */
	const FORMS = array(
		'overlay'         => array(
			'option'   => 'jetpack_subscribe_overlay_rules',
			'defaults' => array(
				'delay'        => 0,
				'scroll'       => null,
				'dismiss_wait' => 'session',
			),
		),
		'modal'           => array(
			'option'   => 'jetpack_subscribe_modal_rules',
			'defaults' => array(
				'delay'        => 60,
				'scroll'       => 50,
				'dismiss_wait' => 'day',
			) + self::WHERE_DEFAULTS,
			// A pop-up every page load of a session would be too much.
			'waits'    => array( 'day', 'week', 'month', 'forever' ),
		),
		'floating_button' => array(
			'option'   => 'jetpack_subscribe_floating_button_rules',
			'defaults' => self::WHERE_DEFAULTS + array( 'show_on_other_pages' => false ),
		),
	);

	/**
	 * The option that stores a form's rules.
	 *
	 * @param string $form Form key, e.g. `overlay`.
	 * @return string
	 */
	public static function get_option_name( $form ) {
		return self::FORMS[ $form ]['option'];
	}

	/**
	 * The waits after closing that a form offers.
	 *
	 * @param string $form Form key.
	 * @return string[]
	 */
	public static function get_dismiss_waits( $form ) {
		return self::FORMS[ $form ]['waits'] ?? self::DISMISS_WAITS;
	}

	/**
	 * The form whose rules an option stores.
	 *
	 * @param string $option Option name.
	 * @return string|null Form key, or null for any other option.
	 */
	public static function get_form_for_option( $option ) {
		foreach ( self::FORMS as $form => $config ) {
			if ( $config['option'] === $option ) {
				return $form;
			}
		}

		return null;
	}

	/**
	 * The rules a form follows on a site that never changed them.
	 *
	 * @param string $form Form key.
	 * @return array
	 */
	public static function get_defaults( $form ) {
		$defaults = self::FORMS[ $form ]['defaults'];

		return 'modal' === $form ? self::apply_modal_filters( $defaults ) : $defaults;
	}

	/**
	 * Let the pop-up's filters from before the rules existed change its defaults. Saved rules override them.
	 *
	 * @param array $defaults The pop-up's defaults.
	 * @return array
	 */
	private static function apply_modal_filters( $defaults ) {
		/**
		 * Filter how many milliseconds until the Subscribe Modal appears.
		 *
		 * @module subscriptions
		 *
		 * @since 13.4
		 *
		 * @param int 60000 Time in milliseconds for the Subscribe Modal to appear.
		 */
		$load_time = absint( apply_filters( 'jetpack_subscribe_modal_load_time', $defaults['delay'] * 1000 ) );

		/**
		 * Filter how many percentage of the page should be scrolled before the Subscribe Modal appears.
		 *
		 * @module subscriptions
		 *
		 * @since 13.6
		 *
		 * @param int Percentage of the page scrolled before the Subscribe Modal appears.
		 */
		$scroll = absint( apply_filters( 'jetpack_subscribe_modal_scroll_threshold', $defaults['scroll'] ) );

		// The rules count whole seconds.
		$defaults['delay']  = min( self::MAX_DELAY, (int) round( $load_time / 1000 ) );
		$defaults['scroll'] = min( 100, $scroll );

		return $defaults;
	}

	/**
	 * How long the pop-up's `day` wait lasts, when the filter from before the rules existed changes it.
	 *
	 * @return int|null Milliseconds, or null to keep a day.
	 */
	private static function get_modal_day_wait_ms() {
		if ( ! has_filter( 'jetpack_subscribe_modal_interval' ) ) {
			return null;
		}

		/**
		 * Filter to control the interval at which the subscribe modal is shown to the same user.  The default interval is 24 hours.
		 *
		 * @since 13.7
		 *
		 * @param int 24 Hours before we show the same user the Subscribe Modal to again.
		 */
		return absint( apply_filters( 'jetpack_subscribe_modal_interval', 24 ) ) * HOUR_IN_SECONDS * 1000;
	}

	/**
	 * The saved rules, whether or not the plan lets the site use them. Unusable values read as the defaults.
	 *
	 * @param string $form Form key.
	 * @return array
	 */
	public static function get_saved( $form ) {
		return self::fill( $form, get_option( self::get_option_name( $form ) ) );
	}

	/**
	 * Fill in the fields a saved value lacks, so every get_option() reader, REST and sync included, gets complete rules.
	 *
	 * @param mixed  $value  Saved value.
	 * @param string $option Option name.
	 * @return mixed
	 */
	public static function filter_saved_option( $value, $option ) {
		$form = self::get_form_for_option( $option );

		return null === $form ? $value : self::fill( $form, $value );
	}

	/**
	 * Tell the Newsletter settings page whether the rules can be edited, so it can show them read-only.
	 *
	 * @param array $data Admin script data.
	 * @return array
	 */
	public static function add_admin_script_data( $data ) {
		if ( is_array( $data ) && isset( $data['newsletter'] ) && is_array( $data['newsletter'] ) ) {
			$data['newsletter']['subscribeFormRulesSupported'] = self::is_supported();
		}
		return $data;
	}

	/**
	 * Hook filter_saved_option() to every form's option, and add the settings page data.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		foreach ( self::FORMS as $config ) {
			add_filter( 'option_' . $config['option'], array( self::class, 'filter_saved_option' ), 10, 2 );
		}
		// After the Newsletter package adds its own data, at the default priority.
		add_filter( 'jetpack_admin_js_script_data', array( self::class, 'add_admin_script_data' ), 20 );
	}

	/**
	 * The rules the form follows on this page load: the saved ones when the plan allows them, else the defaults.
	 *
	 * Saved rules are kept below the plan, so they apply again after an upgrade.
	 *
	 * @param string $form Form key.
	 * @return array
	 */
	public static function get_effective( $form ) {
		return self::is_supported() ? self::get_saved( $form ) : self::get_defaults( $form );
	}

	/**
	 * Whether a form takes a group of rules.
	 *
	 * @param string $form  Form key.
	 * @param string $group Key of GROUPS.
	 * @return bool
	 */
	public static function has_group( $form, $group ) {
		return array_key_exists( self::GROUPS[ $group ][0], self::get_defaults( $form ) );
	}

	/**
	 * Whether the form's category and tag rules let it show on the page being viewed.
	 *
	 * @param string $form Form key.
	 * @return bool
	 */
	public static function shows_on_current_page( $form ) {
		if ( ! self::has_group( $form, 'where' ) ) {
			return true;
		}

		$rules   = self::get_effective( $form );
		$post_id = is_singular( 'post' ) ? (int) get_queried_object_id() : 0;
		if ( ! $post_id && ! empty( $rules['show_on_other_pages'] ) && ! is_search() && ! is_404()
			&& ( is_front_page() || is_home() || is_page() || is_archive() ) ) {
			return true;
		}

		return self::post_matches( $rules, $post_id );
	}

	/**
	 * Whether a post passes the term rules. When several are set, it must pass each.
	 *
	 * @param array $rules   Rules with the `where` fields.
	 * @param int   $post_id Post, or 0 for a page that is not a single post, which no `include` rule matches.
	 * @return bool
	 */
	public static function post_matches( array $rules, $post_id ) {
		foreach ( $rules['terms'] as $rule ) {
			// A rule on a taxonomy that is no longer registered, say after its plugin was switched off, sets no limit.
			if ( ! $rule['ids'] || ! taxonomy_exists( $rule['taxonomy'] ) ) {
				continue;
			}

			// An empty list means "any term" to has_term(), but deleted terms match no post.
			$ids      = self::existing_term_ids( $rule['taxonomy'], $rule['ids'] );
			$has_term = $ids && $post_id && has_term( self::with_children( $rule['taxonomy'], $ids ), $rule['taxonomy'], $post_id );
			if ( ( 'include' === $rule['mode'] ) !== $has_term ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether rules can use a taxonomy: a public one on posts, which the dialog can list over REST.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return bool
	 */
	public static function is_usable_taxonomy( $taxonomy ) {
		$object = get_taxonomy( $taxonomy );

		return $object && $object->public && $object->show_in_rest && is_object_in_taxonomy( 'post', $taxonomy );
	}

	/**
	 * Merge a change into the saved rules and validate the result, ready to save.
	 *
	 * @param string $form  Form key.
	 * @param mixed  $value Changed rules. Missing keys keep their saved value; an empty trigger is switched off.
	 * @return array|WP_Error
	 */
	public static function sanitize( $form, $value ) {
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'invalid_param', esc_html__( 'The form rules must be an object.', 'jetpack' ) );
		}

		$known = array_intersect_key( $value, self::get_defaults( $form ) );
		$saved = self::get_saved( $form );
		$rules = self::normalize( $form, array_merge( $saved, $known ) );

		// Only taxonomies new to the rules are checked, so a saved rule on a taxonomy that has since gone never blocks saving.
		if ( ! is_wp_error( $rules ) && isset( $known['terms'] ) ) {
			$saved_taxonomies = is_array( $saved['terms'] ?? null ) ? array_column( $saved['terms'], 'taxonomy' ) : array();
			foreach ( $rules['terms'] as $i => $rule ) {
				if ( ! in_array( $rule['taxonomy'], $saved_taxonomies, true ) && ! self::is_usable_taxonomy( $rule['taxonomy'] ) ) {
					/* translators: %s is a taxonomy name, such as post_tag. */
					return new WP_Error( 'invalid_param', esc_html( sprintf( __( 'The rules cannot use the taxonomy %s: it must be public and used by posts.', 'jetpack' ), $rule['taxonomy'] ) ) );
				}

				if ( taxonomy_exists( $rule['taxonomy'] ) ) {
					$ids = self::existing_term_ids( $rule['taxonomy'], $rule['ids'] );
					// Dropping the last deleted Include ID would turn a restriction into an unrestricted rule.
					if ( $ids || 'exclude' === $rule['mode'] ) {
						$rules['terms'][ $i ]['ids'] = $ids;
					}
				}
			}
		}

		return $rules;
	}

	/**
	 * Whether the site's plan lets it change the rules.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		if ( ! ( new Host() )->is_wpcom_platform() ) {
			// Self-hosted Jetpack sites get the rules free for now.
			$supported = true;
		} else {
			// Fail closed until WordPress.com knows the feature, or supports() falls back to the Jetpack plan's list.
			$supported = function_exists( 'wpcom_feature_exists' )
				&& wpcom_feature_exists( self::FEATURE )
				&& Current_Plan::supports( self::FEATURE );
		}

		/**
		 * Whether the site can change when the subscribe forms open and how long they stay away.
		 *
		 * @since $$next-version$$
		 *
		 * @param bool $supported Whether the site's plan includes the rules.
		 */
		return (bool) apply_filters( 'jetpack_subscribe_form_rules_supported', $supported );
	}

	/**
	 * The properties every reader event carries, behind the gate Verbum comments' reader events use.
	 *
	 * @return array|null Null when the site does not allow Tracks events.
	 */
	public static function get_tracks_properties() {
		if ( ! method_exists( Comments_Tracks::class, 'is_enabled' ) || ! Comments_Tracks::is_enabled() ) {
			return null;
		}

		return array(
			'blog_id'  => (int) Connection_Manager::get_site_id( true ),
			'platform' => Comments_Tracks::platform(),
		);
	}

	/**
	 * Enqueue the browser helpers (triggers, dismissal record, Tracks) and hand a form's script its rules.
	 *
	 * @param string $form   Form key.
	 * @param string $handle Handle of the form's script, which must list `jetpack-subscribe-form-rules` as a dependency.
	 * @param string $global Name of the global the form's script reads.
	 * @return void
	 */
	public static function enqueue_script_data( $form, $handle, $global ) {
		wp_enqueue_script( 'jetpack-subscribe-form-rules', plugins_url( 'subscribe-form-rules.js', __FILE__ ), array(), JETPACK__VERSION, true );

		$data = array(
			'form'   => $form,
			'rules'  => self::get_effective( $form ),
			'tracks' => self::get_tracks_properties(),
		);
		if ( 'modal' === $form && 'day' === $data['rules']['dismiss_wait'] ) {
			$wait_ms = self::get_modal_day_wait_ms();
			if ( null !== $wait_ms ) {
				$data['waitMs'] = $wait_ms;
			}
		}

		wp_add_inline_script( $handle, 'window.' . $global . ' = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
	}

	/**
	 * Merge a saved value over the defaults and validate it.
	 *
	 * @param string $form  Form key.
	 * @param mixed  $saved Saved value.
	 * @return array
	 */
	private static function fill( $form, $saved ) {
		if ( ! is_array( $saved ) ) {
			return self::get_defaults( $form );
		}

		$rules = self::normalize( $form, array_merge( self::get_defaults( $form ), array_intersect_key( $saved, self::get_defaults( $form ) ) ) );

		return is_wp_error( $rules ) ? self::get_defaults( $form ) : $rules;
	}

	/**
	 * Validate a complete set of rules, group by group.
	 *
	 * @param string $form  Form key.
	 * @param array  $rules Every rule of the form, and nothing else.
	 * @return array|WP_Error
	 */
	private static function normalize( $form, array $rules ) {
		if ( array_key_exists( 'delay', $rules ) ) {
			$delay  = self::to_optional_int( $rules['delay'], 0, self::MAX_DELAY );
			$scroll = self::to_optional_int( $rules['scroll'], 0, 100 );

			if ( false === $delay ) {
				/* translators: %d is the longest delay allowed, in seconds. */
				return new WP_Error( 'invalid_param', esc_html( sprintf( __( 'The delay must be a whole number of seconds from 0 to %d.', 'jetpack' ), self::MAX_DELAY ) ) );
			}
			if ( false === $scroll ) {
				return new WP_Error( 'invalid_param', esc_html__( 'The scroll depth must be a whole percentage from 0 to 100.', 'jetpack' ) );
			}
			if ( null === $delay && null === $scroll ) {
				return new WP_Error( 'invalid_param', esc_html__( 'Set a delay, a scroll depth or both, so the form can open.', 'jetpack' ) );
			}
			$rules['delay']  = $delay;
			$rules['scroll'] = $scroll;
		}

		$waits = self::get_dismiss_waits( $form );
		if ( array_key_exists( 'dismiss_wait', $rules ) && ! in_array( $rules['dismiss_wait'], $waits, true ) ) {
			/* translators: %s is a comma-separated list of allowed values, e.g. "day, week, month, forever". */
			return new WP_Error( 'invalid_param', esc_html( sprintf( __( 'The wait after closing must be one of: %s.', 'jetpack' ), implode( ', ', $waits ) ) ) );
		}

		if ( array_key_exists( 'terms', $rules ) ) {
			$terms = self::to_term_rules( $rules['terms'] );
			if ( false === $terms ) {
				return new WP_Error( 'invalid_param', esc_html__( 'Each term rule needs a taxonomy, a mode of include or exclude, and a list of term IDs, with one rule per taxonomy.', 'jetpack' ) );
			}
			$rules['terms'] = $terms;
		}

		if ( array_key_exists( 'show_on_other_pages', $rules ) ) {
			$rules['show_on_other_pages'] = in_array( $rules['show_on_other_pages'], array( true, 1, '1', 'true' ), true );
		}

		return $rules;
	}

	/**
	 * Read the list of term rules.
	 *
	 * @param mixed $value Raw value.
	 * @return array|false The rules, or false when invalid.
	 */
	private static function to_term_rules( $value ) {
		if ( ! is_array( $value ) || array_values( $value ) !== $value ) {
			return false;
		}

		$rules = array();
		foreach ( $value as $rule ) {
			if ( ! is_array( $rule ) || array_diff( array( 'taxonomy', 'mode', 'ids' ), array_keys( $rule ) ) ) {
				return false;
			}
			$taxonomy = $rule['taxonomy'];
			$ids      = self::to_term_ids( $rule['ids'] );
			if ( ! is_string( $taxonomy ) || '' === $taxonomy || sanitize_key( $taxonomy ) !== $taxonomy || isset( $rules[ $taxonomy ] )
				|| ! in_array( $rule['mode'], self::TERM_MODES, true ) || false === $ids ) {
				return false;
			}
			$rules[ $taxonomy ] = array(
				'taxonomy' => $taxonomy,
				'mode'     => $rule['mode'],
				'ids'      => $ids,
			);
		}

		return array_values( $rules );
	}

	/**
	 * Read a list of term IDs. Deleted terms are kept: they match no post, and the dialog shows them for removal.
	 *
	 * @param mixed $value Raw value.
	 * @return int[]|false The unique IDs, or false when invalid.
	 */
	private static function to_term_ids( $value ) {
		if ( ! is_array( $value ) ) {
			return false;
		}

		$ids = array();
		foreach ( $value as $id ) {
			$id = filter_var( $id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			if ( false === $id ) {
				return false;
			}
			$ids[] = $id;
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * The term IDs that still exist in a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int[]  $term_ids Term IDs.
	 * @return int[]
	 */
	private static function existing_term_ids( $taxonomy, array $term_ids ) {
		return array_values(
			array_filter(
				$term_ids,
				function ( $term_id ) use ( $taxonomy ) {
					return get_term( $term_id, $taxonomy ) instanceof WP_Term;
				}
			)
		);
	}

	/**
	 * Add the sub-terms of hierarchical terms, so a rule on a category covers its sub-categories.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int[]  $term_ids Chosen terms.
	 * @return int[]
	 */
	private static function with_children( $taxonomy, array $term_ids ) {
		if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
			return $term_ids;
		}

		foreach ( $term_ids as $term_id ) {
			$children = get_term_children( $term_id, $taxonomy );
			if ( is_array( $children ) ) {
				$term_ids = array_merge( $term_ids, $children );
			}
		}

		return array_map( 'intval', $term_ids );
	}

	/**
	 * Read a trigger value: null and '' switch it off.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $min   Smallest allowed value.
	 * @param int   $max   Largest allowed value.
	 * @return int|null|false The number, null when off, false when invalid.
	 */
	private static function to_optional_int( $value, $min, $max ) {
		if ( null === $value || '' === $value ) {
			return null;
		}

		$int = filter_var(
			$value,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => $min,
					'max_range' => $max,
				),
			)
		);

		return false === $int ? false : (int) $int;
	}
}

// The partial WordPress.com bootstrap can load this file before WordPress.
if ( function_exists( 'add_filter' ) ) {
	Subscribe_Form_Rules::register_hooks();
}
