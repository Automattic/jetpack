<?php
/**
 * Trigger for users who log in.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Device_Detection\User_Agent_Info;
use Automattic\Jetpack\IP\Utils as IP_Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Tells who logged in, from where and with what, for everyone or only for some roles.
 */
class User_Logins {

	const TRIGGER = 'user_logged_in';

	const TOKENS = array( 'user_id', 'name', 'email', 'username', 'login_time', 'device', 'ip', 'edit_url' );

	/**
	 * Systems by their name in Device Detection. Both of its lists use "windows".
	 */
	const SYSTEMS = array(
		User_Agent_Info::PLATFORM_IPHONE          => 'iPhone',
		User_Agent_Info::PLATFORM_IPAD            => 'iPad',
		User_Agent_Info::PLATFORM_ANDROID         => 'Android',
		User_Agent_Info::PLATFORM_ANDROID_TABLET  => 'Android',
		User_Agent_Info::PLATFORM_DESKTOP_WINDOWS => 'Windows',
		User_Agent_Info::PLATFORM_DESKTOP_MAC     => 'macOS',
		User_Agent_Info::PLATFORM_DESKTOP_LINUX   => 'Linux',
		User_Agent_Info::PLATFORM_DESKTOP_CHROME  => 'ChromeOS',
	);

	/**
	 * Settings of the trigger.
	 *
	 * @return array[]
	 */
	public static function fields() {
		return array(
			array(
				'name'      => 'roles',
				'label'     => __( 'Roles', 'jetpack-flow-pkg' ),
				'type'      => 'roles',
				'default'   => '',
				'condition' => true,
				'format'    => 'any of ' . implode( '|', array_keys( wp_roles()->get_names() ) ) . ', separated by commas; empty for everyone',
				'help'      => __( 'Choose one or more. With none chosen, the flow starts for everyone who logs in.', 'jetpack-flow-pkg' ),
			),
		);
	}

	/**
	 * Values of a login. They are read now, as the request is gone when the run starts.
	 *
	 * @param array $args Arguments of `wp_login`: the username and the user.
	 * @return array|null
	 */
	public static function payload( $args ) {
		$user = $args[1] ?? null;
		// Some plugins fire the hook with the username only.
		$user = $user instanceof \WP_User ? $user : get_user_by( 'login', (string) ( $args[0] ?? '' ) );
		if ( ! $user || ! $user->exists() ) {
			return null;
		}
		$ip = IP_Utils::get_ip();
		return array(
			'user_id'    => $user->ID,
			'login_time' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T' ),
			'device'     => self::device(),
			'ip'         => $ip ? $ip : __( 'Unknown', 'jetpack-flow-pkg' ),
			'edit_url'   => admin_url( 'user-edit.php?user_id=' . $user->ID ),
		);
	}

	/**
	 * Roles in the form they are stored: their IDs, separated by commas.
	 *
	 * @param mixed $value IDs or names, as a list or separated by commas.
	 * @return string Unknown ones stay, as without them the flow could start for everyone.
	 */
	public static function clean( $value ) {
		$known = array();
		foreach ( wp_roles()->get_names() as $id => $name ) {
			$known[ mb_strtolower( $name ) ]                        = $id;
			$known[ mb_strtolower( translate_user_role( $name ) ) ] = $id;
		}
		$roles = array();
		foreach ( is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' ) as $role ) {
			$role    = is_scalar( $role ) ? sanitize_text_field( (string) $role ) : '';
			$roles[] = wp_roles()->is_role( $role ) ? $role : ( $known[ mb_strtolower( $role ) ] ?? $role );
		}
		return implode( ',', array_unique( array_filter( $roles, 'strlen' ) ) );
	}

	/**
	 * The chosen roles.
	 *
	 * @param array $config Settings of the trigger.
	 * @return string[] Empty for everyone.
	 */
	public static function roles( $config ) {
		return array_values( array_filter( explode( ',', (string) ( $config['roles'] ?? '' ) ), 'strlen' ) );
	}

	/**
	 * Whether a flow waits for the person who logged in.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $config  Its settings.
	 * @param array  $payload Token values.
	 * @return bool
	 */
	public static function matches( $trigger, $config, $payload ) {
		$roles = self::TRIGGER === $trigger ? self::roles( $config ) : array();
		if ( ! $roles ) {
			return true;
		}
		$user = get_userdata( (int) ( $payload['user_id'] ?? 0 ) );
		return $user && (bool) array_intersect( $roles, $user->roles );
	}

	/**
	 * Why the settings of the trigger can never match.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $config  Its settings.
	 * @return string Empty when they can.
	 */
	public static function problem( $trigger, $config ) {
		$gone = self::TRIGGER === $trigger ? array_filter( self::roles( $config ), static fn( $role ) => ! wp_roles()->is_role( $role ) ) : array();
		/* translators: %s: one or more roles, separated by commas. */
		return $gone ? sprintf( __( 'The trigger waits for a role that this site does not have: %s.', 'jetpack-flow-pkg' ), implode( ', ', $gone ) ) : '';
	}

	/**
	 * Browser and system, such as "Firefox, Windows". Only names known here, as whoever logs in can write anything in the user agent.
	 *
	 * @return string
	 */
	private static function device() {
		$agent    = new User_Agent_Info();
		$platform = $agent->get_platform();
		$browser  = User_Agent_Info::OTHER === $agent->get_browser() ? '' : $agent->get_browser_display_name();
		$system   = self::SYSTEMS[ $platform ? $platform : (string) $agent->get_desktop_platform() ] ?? '';
		$known    = array_filter( array( $browser, $system ) );
		return $known ? implode( ', ', $known ) : __( 'Unknown', 'jetpack-flow-pkg' );
	}
}
