<?php
/**
 * Decides what each site on a network can change.
 *
 * @package automattic/jetpack-waf
 */

namespace Automattic\Jetpack\Waf;

use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Status\Host;
use WP_Error;

/**
 * On multisite, only the main site writes the shared firewall files, and logins use their network's main site's allow list.
 *
 * @since $$next-version$$
 */
class Waf_Multisite {

	const ACTIVE_MODULES_OPTION = 'jetpack_active_modules';

	/**
	 * Allow list settings. Logins use each network's main site's copy, and the shared files use the main network's.
	 */
	const LOGIN_OPTIONS = array( 'jetpack_waf_ip_allow_list', 'jetpack_waf_ip_allow_list_enabled' );

	/**
	 * Network allow lists that logins on every site use.
	 */
	const NETWORK_LOGIN_OPTIONS = array( 'jetpack_protect_global_whitelist', 'jetpack_protect_whitelist' );

	/**
	 * Other settings the shared files are built from.
	 */
	const FIREWALL_OPTIONS = array(
		'jetpack_waf_automatic_rules',
		'jetpack_waf_ip_block_list',
		'jetpack_waf_ip_block_list_enabled',
		'jetpack_waf_share_data',
		'jetpack_waf_share_debug_data',
	);

	/**
	 * Request keys that are saved under other names.
	 */
	const ALIASES = array(
		'jetpack_protect_global_whitelist' => array( 'jetpack_waf_ip_allow_list' ),
		'jetpack_protect_whitelist'        => array( 'jetpack_waf_ip_allow_list' ),
		'jetpack_waf_ip_list'              => array( 'jetpack_waf_ip_allow_list_enabled', 'jetpack_waf_ip_block_list_enabled' ),
	);

	/**
	 * Whether the main site's firewall was saved as on when its module list started being deleted.
	 *
	 * @var bool
	 */
	private static $was_on = false;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function add_hooks() {
		// Unlike `pre_update_option_*`, this also runs when the option is added. Both run last so nothing can undo them.
		add_filter( 'sanitize_option_' . self::ACTIVE_MODULES_OPTION, array( __CLASS__, 'filter_active_modules' ), PHP_INT_MAX );
		add_filter( 'pre_update_option_' . self::ACTIVE_MODULES_OPTION, array( __CLASS__, 'filter_active_modules' ), PHP_INT_MAX );

		foreach ( array_merge( self::LOGIN_OPTIONS, self::FIREWALL_OPTIONS ) as $option ) {
			add_filter( 'pre_update_option_' . $option, array( __CLASS__, 'filter_setting' ), PHP_INT_MAX, 3 );
		}
		foreach ( self::NETWORK_LOGIN_OPTIONS as $option ) {
			add_filter( 'pre_update_site_option_' . $option, array( __CLASS__, 'filter_network_setting' ), PHP_INT_MAX, 2 );
		}

		// A deletion can't be refused, so the firewall's entry is saved again afterward.
		add_action( 'delete_option', array( __CLASS__, 'before_delete_option' ) );
		add_action( 'delete_option_' . self::ACTIVE_MODULES_OPTION, array( __CLASS__, 'after_delete_active_modules' ) );
	}

	/**
	 * Whether sites share their files and logins. WordPress.com Simple sites don't.
	 *
	 * @return bool
	 */
	public static function is_shared() {
		return function_exists( 'is_multisite' ) && is_multisite() && ! ( new Host() )->is_wpcom_simple();
	}

	/**
	 * Whether this request can write the shared files: only one made to the main network's main site, not switched to it.
	 *
	 * @return bool
	 */
	public static function can_write_files() {
		return ! self::is_shared() || ( ! ms_is_switched() && self::is_main_site() );
	}

	/**
	 * Stop before a shared file is written from the wrong site.
	 *
	 * @throws Waf_Exception If this request can't write the files.
	 * @return void
	 */
	public static function check_file_access() {
		if ( ! self::can_write_files() ) {
			throw new Waf_Exception( self::get_site_error()->get_error_message() );
		}
	}

	/**
	 * The error for someone who can't change network settings. A request without a user needs to come from WP-CLI.
	 *
	 * @return WP_Error|null Null if they can.
	 */
	public static function get_permission_error() {
		if ( ! self::is_shared() || self::is_cli() || current_user_can( 'manage_network_options' ) ) {
			return null;
		}

		return new WP_Error(
			'invalid_user_permission_manage_network_options',
			__( 'On multisite, only a network administrator can change these settings.', 'jetpack-waf' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * The error for a change that has no effect on the current site.
	 *
	 * @return WP_Error
	 */
	public static function get_site_error() {
		return new WP_Error(
			'main_site_only',
			__( 'On multisite, change the firewall on the main network’s main site, and the login allow list on your network’s main site.', 'jetpack-waf' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * The error for a request that writes the shared files, if it isn't allowed.
	 *
	 * @return WP_Error|null
	 */
	public static function get_file_error() {
		return self::get_permission_error() ?? ( self::can_write_files() ? null : self::get_site_error() );
	}

	/**
	 * The error for a request that can't turn the current site's firewall on or off.
	 *
	 * @return WP_Error|null
	 */
	public static function get_module_error() {
		return self::can_change_module() ? null : self::get_file_error();
	}

	/**
	 * Check a request's changes before any are saved.
	 *
	 * If someone can't change a setting here but sent its current value, the setting is removed so the rest can be saved.
	 *
	 * @param array $params Requested values by name.
	 * @return array|WP_Error The values to save, or an error if one can't be changed.
	 */
	public static function filter_changes( $params ) {
		if ( ! self::is_shared() ) {
			return $params;
		}

		$permission_error = self::get_permission_error();
		foreach ( $params as $key => $value ) {
			$is_module = Waf_Runner::WAF_MODULE_NAME === $key && self::is_main_site();
			$options   = self::ALIASES[ $key ] ?? ( in_array( $key, array_merge( self::LOGIN_OPTIONS, self::FIREWALL_OPTIONS ), true ) ? array( $key ) : array() );
			if ( ! $is_module && ! $options ) {
				continue;
			}

			$error = $permission_error;
			if ( ! self::can_write_files() && ( array_diff( $options, self::LOGIN_OPTIONS ) || get_current_blog_id() !== (int) get_main_site_id() ) ) {
				$error ??= self::get_site_error();
			}
			if ( ! $error ) {
				continue;
			}

			$is_changed = $is_module && (bool) $value !== self::is_firewall_saved_on();
			foreach ( $options as $option ) {
				$is_changed = $is_changed || self::normalize( $option, $value ) !== self::normalize( $option, get_option( $option ) );
			}
			if ( $is_changed ) {
				return $error;
			}
			unset( $params[ $key ] );
		}

		return $params;
	}

	/**
	 * Run a callback as the current network's main site, then switch back.
	 *
	 * @param callable $callback Callback.
	 * @param mixed    $default  Returned if the network has no main site.
	 * @return mixed
	 */
	public static function on_main_site( $callback, $default ) {
		$site_id = self::is_shared() ? (int) get_main_site_id() : get_current_blog_id();
		if ( ! $site_id ) {
			return $default;
		}
		if ( get_current_blog_id() === $site_id ) {
			return $callback();
		}

		switch_to_blog( $site_id );
		try {
			return $callback();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Whether the main site's firewall is off, from the database, in a request made to that site.
	 *
	 * @throws Waf_Exception If it can't be read.
	 * @return bool False if it's saved as on, even if something else is keeping it from running.
	 */
	public static function is_firewall_off() {
		global $wpdb;

		self::check_file_access();
		$row     = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::ACTIVE_MODULES_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A failed read must not look like a missing option.
		$modules = $row ? maybe_unserialize( $row->option_value ) : array();
		if ( '' !== $wpdb->last_error || ! is_array( $modules ) ) {
			throw new Waf_Exception( 'The active modules could not be read.' );
		}

		return ! in_array( Waf_Runner::WAF_MODULE_NAME, $modules, true ) && ! ( new Modules() )->is_active( Waf_Runner::WAF_MODULE_NAME );
	}

	/**
	 * Keep the main site's firewall on or off in a new module list, unless this request can change it.
	 *
	 * @param mixed $modules The list being saved.
	 * @return mixed
	 */
	public static function filter_active_modules( $modules ) {
		if ( self::can_change_module() ) {
			return $modules;
		}

		$waf   = Waf_Runner::WAF_MODULE_NAME;
		$list  = is_array( $modules ) ? $modules : array();
		$is_on = self::is_firewall_saved_on();
		if ( in_array( $waf, $list, true ) === $is_on ) {
			return $modules;
		}

		// Keep the saved order, so a refused change leaves the list as it was and isn't reported as saved.
		return array_values(
			$is_on
				? array_intersect( array_unique( array_merge( (array) get_option( self::ACTIVE_MODULES_OPTION ), $list ) ), array_merge( $list, array( $waf ) ) )
				: array_diff( $list, array( $waf ) )
		);
	}

	/**
	 * Keep a main site's setting that the shared files or logins use, unless this request can change it.
	 * Writes without a user, like cron, aren't refused here: the routes that take input refuse them.
	 *
	 * @param mixed  $value     The new value.
	 * @param mixed  $old_value The saved value.
	 * @param string $option    Option name.
	 * @return mixed
	 */
	public static function filter_setting( $value, $old_value, $option ) {
		$is_used = in_array( $option, self::LOGIN_OPTIONS, true ) ? get_current_blog_id() === (int) get_main_site_id() : self::is_main_site();
		if ( ! self::is_shared() || ! $is_used || ! get_current_user_id() || ! self::get_permission_error() ) {
			return $value;
		}

		return $old_value;
	}

	/**
	 * Keep a network allow list, unless this request can change it. Writes without a user go through, as above.
	 *
	 * @param mixed $value     The new value.
	 * @param mixed $old_value The saved value.
	 * @return mixed
	 */
	public static function filter_network_setting( $value, $old_value ) {
		return self::is_shared() && get_current_user_id() && self::get_permission_error() ? $old_value : $value;
	}

	/**
	 * The error for a request that can't change a network option, if it's one of the network allow lists.
	 *
	 * @param string $option Option name.
	 * @return WP_Error|null
	 */
	public static function get_network_option_error( $option ) {
		return in_array( $option, self::NETWORK_LOGIN_OPTIONS, true ) ? self::get_permission_error() : null;
	}

	/**
	 * Remember the main site's firewall state before its module list is deleted.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	public static function before_delete_option( $option ) {
		if ( self::ACTIVE_MODULES_OPTION === $option ) {
			self::$was_on = ! self::can_change_module() && self::is_firewall_saved_on();
		}
	}

	/**
	 * Save the main site's firewall as on again after its module list is deleted.
	 *
	 * @return void
	 */
	public static function after_delete_active_modules() {
		if ( self::$was_on ) {
			self::$was_on = false;
			remove_filter( 'sanitize_option_' . self::ACTIVE_MODULES_OPTION, array( __CLASS__, 'filter_active_modules' ), PHP_INT_MAX );
			add_option( self::ACTIVE_MODULES_OPTION, array( Waf_Runner::WAF_MODULE_NAME ) );
			add_filter( 'sanitize_option_' . self::ACTIVE_MODULES_OPTION, array( __CLASS__, 'filter_active_modules' ), PHP_INT_MAX );
		}
	}

	/**
	 * Whether this request can turn the current site's firewall on or off. Other sites only choose whether they use the files.
	 *
	 * @return bool
	 */
	private static function can_change_module() {
		return ! self::is_shared() || ! self::is_main_site() || ! self::get_file_error();
	}

	/**
	 * Whether the current site is the main network's main site.
	 *
	 * @return bool
	 */
	private static function is_main_site() {
		return get_current_blog_id() === (int) get_main_site_id( get_main_network_id() );
	}

	/**
	 * Whether the current site's firewall is saved as on.
	 *
	 * @return bool
	 */
	private static function is_firewall_saved_on() {
		return in_array( Waf_Runner::WAF_MODULE_NAME, (array) get_option( self::ACTIVE_MODULES_OPTION, array() ), true );
	}

	/**
	 * Whether someone with shell access made this request through WP-CLI.
	 *
	 * @return bool
	 */
	private static function is_cli() {
		return defined( 'WP_CLI' ) && \WP_CLI && 'cli' === PHP_SAPI && ! wp_doing_cron();
	}

	/**
	 * A setting's value in a form that doesn't depend on how it was written.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Its value, or a list in any format an API accepts.
	 * @return bool|string[]
	 */
	private static function normalize( $option, $value ) {
		if ( ! in_array( $option, array( 'jetpack_waf_ip_allow_list', 'jetpack_waf_ip_block_list' ), true ) ) {
			return (bool) $value;
		}

		// Compare every entry, so an invalid one counts as a change and gets the route's own error.
		$value   = is_array( $value ) ? ( $value['local'] ?? $value ) : $value;
		$value   = is_array( $value ) ? implode( "\n", array_filter( $value, 'is_string' ) ) : ( is_scalar( $value ) ? (string) $value : '' );
		$entries = preg_split( '/[\s,;]+/', preg_replace( '/\s*-\s*/', '-', $value ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( $entries as $index => $entry ) {
			$entries[ $index ] = preg_replace_callback(
				'/[^\/-]+/',
				static function ( $part ) {
					return filter_var( $part[0], FILTER_VALIDATE_IP ) ? inet_ntop( inet_pton( $part[0] ) ) : $part[0];
				},
				$entry
			);
		}
		$entries = array_unique( $entries );
		sort( $entries );

		return $entries;
	}
}
