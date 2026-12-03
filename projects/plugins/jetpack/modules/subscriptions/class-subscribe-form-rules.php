<?php
/**
 * Rules for the subscribe forms that show by themselves: when they open and how long they stay away once closed.
 *
 * @package automattic/jetpack-subscriptions
 */

namespace Automattic\Jetpack\Modules\Subscriptions;

use Automattic\Jetpack\Comments\Tracks as Comments_Tracks;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Status\Host;
use WP_Error;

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
	 * The forms that take rules, with their option and the rules they follow today.
	 */
	const FORMS = array(
		'overlay' => array(
			'option'   => 'jetpack_subscribe_overlay_rules',
			'defaults' => array(
				'delay'        => 0,
				'scroll'       => null,
				'dismiss_wait' => 'session',
			),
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
	 * The rules a form follows on a site that never changed them.
	 *
	 * @param string $form Form key.
	 * @return array
	 */
	public static function get_defaults( $form ) {
		return self::FORMS[ $form ]['defaults'];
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
		foreach ( self::FORMS as $form => $config ) {
			if ( $config['option'] === $option ) {
				return self::fill( $form, $value );
			}
		}

		return $value;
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

		return self::normalize( array_merge( self::get_saved( $form ), $known ) );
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

		$rules = self::normalize( array_merge( self::get_defaults( $form ), $saved ) );

		return is_wp_error( $rules ) ? self::get_defaults( $form ) : $rules;
	}

	/**
	 * Validate a complete set of rules.
	 *
	 * @param array $rules Every rule of the form.
	 * @return array|WP_Error
	 */
	private static function normalize( array $rules ) {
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
		if ( ! in_array( $rules['dismiss_wait'], self::DISMISS_WAITS, true ) ) {
			return new WP_Error( 'invalid_param', esc_html__( 'The wait after closing must be session, day, week, month or forever.', 'jetpack' ) );
		}

		return array(
			'delay'        => $delay,
			'scroll'       => $scroll,
			'dismiss_wait' => $rules['dismiss_wait'],
		);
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
