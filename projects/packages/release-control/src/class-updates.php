<?php
/**
 * Staged updates and version rollback.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

/**
 * Decides which version WordPress offers this site, and when it installs one by itself.
 */
class Updates {

	/**
	 * Hours over which background updates start, for a planned release and for a point release.
	 */
	const SPREAD_HOURS       = 48;
	const SPREAD_HOURS_POINT = 6;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'filter_offer' ), 100 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'filter_auto_update' ), 1000, 2 );
		add_action( 'jetpack_release_control_updated', array( __CLASS__, 'on_manifest' ) );
	}

	/**
	 * Hide a blocked version, and offer the older one to a site that already runs it.
	 *
	 * @param mixed $updates Value of the update_plugins transient.
	 * @return mixed
	 */
	public static function filter_offer( $updates ) {
		if ( ! is_object( $updates ) ) {
			return $updates;
		}
		$plugin = Release_Control::plugin( 'basename' );
		$offer  = $updates->response[ $plugin ] ?? null;
		if ( is_object( $offer ) && ( ! empty( $offer->jetpack_rollback ) || self::blocked( $offer->new_version ?? '' ) ) ) {
			unset( $updates->response[ $plugin ] );
		}

		$running = Release_Control::plugin( 'version' );
		$block   = self::blocked( $running );
		$to      = $block['to'] ?? null;
		if ( ! is_string( $to ) || ! preg_match( '/^\d+(\.\d+){1,3}$/', $to ) || version_compare( $to, $running, '>=' ) || self::blocked( $to ) ) {
			return $updates;
		}
		$slug = Release_Control::plugin( 'slug' );
		if ( ! isset( $updates->response ) || ! is_array( $updates->response ) ) {
			$updates->response = array();
		}
		$updates->response[ $plugin ] = (object) array(
			'id'               => 'w.org/plugins/' . $slug,
			'slug'             => $slug,
			'plugin'           => $plugin,
			'new_version'      => $to,
			'url'              => 'https://wordpress.org/plugins/' . $slug . '/',
			'package'          => 'https://downloads.wordpress.org/plugin/' . $slug . '.' . $to . '.zip',
			'jetpack_rollback' => empty( $block['auto'] ) && ! isset( $block['action'] ) ? 'offer' : 'auto',
		);
		unset( $updates->no_update[ $plugin ] );
		return $updates;
	}

	/**
	 * Hold a background update until this site's turn. An update started by a person is never held.
	 *
	 * @param bool|null $update Whether to update. Null when WordPress only asks if a plugin forces an answer.
	 * @param object    $item   Update offer.
	 * @return bool|null
	 */
	public static function filter_auto_update( $update, $item ) {
		if ( ! $update || Release_Control::plugin( 'basename' ) !== ( $item->plugin ?? '' ) ) {
			return $update;
		}
		if ( ! empty( $item->jetpack_rollback ) ) {
			return 'auto' === $item->jetpack_rollback;
		}
		return self::is_our_turn( (string) ( $item->new_version ?? '' ) );
	}

	/**
	 * Whether the staged rollout of a version has reached this site.
	 *
	 * @param string $version Offered version.
	 * @return bool
	 */
	public static function is_our_turn( $version ) {
		$now  = time();
		$seen = State::get( 'seen' );
		if ( ! is_array( $seen ) || $seen[0] !== $version ) {
			$seen = array( $version, $now );
			State::set( array( 'seen' => $seen ) );
		}
		$bucket = Manifest::bucket( Release_Control::site(), $version );

		foreach ( Release_Control::rules( 'rollout' ) as $rule ) {
			if ( Manifest::in_range( $version, $rule['versions'] ?? null ) ) {
				return is_numeric( $rule['reach'] ?? null ) && $bucket < $rule['reach'];
			}
		}
		$hours = substr_count( $version, '.' ) > 1 ? self::SPREAD_HOURS_POINT : self::SPREAD_HOURS;
		return $bucket < ( $now - $seen[1] ) / ( $hours * HOUR_IN_SECONDS ) * 100;
	}

	/**
	 * Find out whether a version is blocked, by the manifest or by a crash on this site.
	 *
	 * @param string $version Version.
	 * @return array|null The block, with an optional 'to' version.
	 */
	public static function blocked( $version ) {
		foreach ( Release_Control::rules( 'block_version' ) as $rule ) {
			if ( Manifest::in_range( $version, $rule['versions'] ?? null ) ) {
				return $rule;
			}
		}
		$local = State::get( 'local_block' );
		return is_array( $local ) && $local['version'] === $version && $local['until'] > time() ? $local : null;
	}

	/**
	 * Act on a new manifest that asks this site to go back a version.
	 *
	 * @return void
	 */
	public static function on_manifest() {
		if ( isset( self::blocked( Release_Control::plugin( 'version' ) )['to'] ) ) {
			self::schedule();
		}
	}

	/**
	 * Run WordPress's own background updater soon. It still skips a plugin whose owner did not turn updates on.
	 *
	 * @return void
	 */
	public static function schedule() {
		// WordPress updates plugins only from the main site of a network.
		$switch = is_multisite() && ! is_main_site();
		if ( $switch ) {
			switch_to_blog( get_main_site_id() );
		}
		// Not wp_rand(): after an early crash, pluggable functions do not exist yet.
		wp_schedule_single_event( time() + random_int( 0, 15 * MINUTE_IN_SECONDS ), 'wp_maybe_auto_update' );
		if ( $switch ) {
			restore_current_blog();
		}
	}
}
