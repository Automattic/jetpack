<?php
/**
 * Crash breaker.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

/**
 * Turns off the part of the plugin that crashes the site, without any remote help.
 */
class Crash_Breaker {

	const PROBE_ARG = 'jetpack-crash-probe';

	/**
	 * Modules that protect the site. Only a crash of a plain page view may turn these off.
	 */
	const SECURITY_MODULES = array( 'account-protection', 'protect', 'sso', 'waf' );

	/**
	 * Which module owns each shared package that has exactly one owner.
	 */
	const PACKAGE_MODULES = array(
		'account-protection'    => 'account-protection',
		'activity-log'          => 'activity-log',
		'blaze'                 => 'blaze',
		'classic-theme-helper'  => 'theme-tools',
		'comments'              => 'comments',
		'forms'                 => 'contact-form',
		'monetize'              => 'monetize',
		'monitor'               => 'monitor',
		'newsletter'            => 'subscriptions',
		'paypal-payments'       => 'simple-payments',
		'podcast'               => 'podcast',
		'post-list'             => 'post-list',
		'publicize'             => 'publicize',
		'search'                => 'search',
		'seo'                   => 'seo-tools',
		'stats'                 => 'stats',
		'stats-admin'           => 'stats',
		'videopress'            => 'videopress',
		'waf'                   => 'waf',
		'woocommerce-analytics' => 'woocommerce-analytics',
	);

	/**
	 * Memory given back when a request dies for lack of it.
	 *
	 * @var string|null
	 */
	private static $reserve;

	/**
	 * Hook up, and start afresh when the plugin version changed.
	 *
	 * @return void
	 */
	public static function init() {
		self::$reserve = str_repeat( 'x', 512 * 1024 );
		// WordPress closes the object cache right after this action, and Memcached then keeps serving the old state.
		add_action( 'shutdown', array( __CLASS__, 'handle' ), PHP_INT_MIN );

		$running = State::get( 'running' );
		$version = Release_Control::plugin( 'version' );
		if ( $running !== $version ) {
			State::set(
				array(
					'running'    => $version,
					'previous'   => $running,
					'changed_at' => time(),
					'tripped'    => null,
					'paused'     => null,
					'strike'     => null,
				)
			);
		}
		if ( State::get( 'tripped' ) || State::get( 'paused' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	/**
	 * Modules that are off because they crashed.
	 *
	 * @return array Expiry time by module.
	 */
	public static function tripped_modules() {
		$now = time();
		return array_filter(
			(array) State::get( 'tripped', array() ),
			function ( $until ) use ( $now ) {
				return $until > $now;
			}
		);
	}

	/**
	 * Whether the whole plugin is paused, for this kind of request.
	 *
	 * @return bool
	 */
	public static function is_paused() {
		$paused = State::get( 'paused' );
		return is_array( $paused ) && $paused['until'] > time() && ( empty( $paused['admin_only'] ) || is_admin() );
	}

	/**
	 * Look at how the request ended, and act when this plugin crashed it.
	 *
	 * @return void
	 */
	public static function handle() {
		self::$reserve = null;
		$error         = error_get_last();
		if ( ! $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_RECOVERABLE_ERROR ), true )
			|| 0 === strpos( $error['message'], 'Maximum execution time' )
			|| ( defined( 'WP_SANDBOX_SCRAPING' ) && WP_SANDBOX_SCRAPING ) || wp_is_maintenance_mode() || wp_installing() ) {
			return;
		}
		$component = self::component( $error );
		if ( null === $component ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Compared with a stored random token.
		$token = isset( $_GET[ self::PROBE_ARG ] ) ? (string) $_GET[ self::PROBE_ARG ] : null;
		if ( null !== $token ) {
			$probe = get_option( 'jetpack_crash_probe' );
			if ( is_array( $probe ) && hash_equals( $probe['token'], $token ) ) {
				update_option(
					'jetpack_crash_probe',
					array(
						'token' => $token,
						'saw'   => $component,
					),
					false
				);
			}
			return;
		}

		if ( self::confirmed_by_probe( $component ) ) {
			self::trip( $component, $error, false );
		} elseif ( self::confirmed_by_admin( $component ) ) {
			self::trip( $component, $error, true );
		}
	}

	/**
	 * Decide which part of the plugin crashed.
	 *
	 * @param array $error Result of error_get_last().
	 * @return string|null Module slug, 'plugin' when no module can be blamed, or null when the crash is not ours.
	 */
	public static function component( array $error ) {
		$dir   = Release_Control::plugin( 'dir' );
		$files = array( $error['file'] );
		if ( preg_match_all( '/^#\d+ (.+?)\(\d+\): /m', $error['message'], $m ) ) {
			$files = array_merge( $files, $m[1] );
		}
		$files = array_map( 'wp_normalize_path', $files );

		// WordPress itself can be where our mistake surfaces, so judge by the first file outside it.
		$core = array( wp_normalize_path( ABSPATH . WPINC ) . '/', wp_normalize_path( ABSPATH ) . 'wp-admin/' );
		foreach ( $files as $file ) {
			if ( 0 === strpos( $file, $core[0] ) || 0 === strpos( $file, $core[1] ) ) {
				continue;
			}
			if ( 0 !== strpos( $file, $dir ) ) {
				return null;
			}
			break;
		}

		$ours = false;
		foreach ( $files as $file ) {
			if ( 0 !== strpos( $file, $dir ) ) {
				continue;
			}
			$ours     = true;
			$relative = substr( $file, strlen( $dir ) );
			if ( preg_match( '#^modules/([a-z0-9-]+)(?:\.php$|/)#', $relative, $m ) && is_file( $dir . 'modules/' . $m[1] . '.php' ) ) {
				return $m[1];
			}
			if ( preg_match( '#^jetpack_vendor/automattic/(?:jetpack-)?([a-z0-9-]+)/#', $relative, $m ) && isset( self::PACKAGE_MODULES[ $m[1] ] ) ) {
				return self::PACKAGE_MODULES[ $m[1] ];
			}
		}
		return $ours ? 'plugin' : null;
	}

	/**
	 * Whether a plain visit to the front page crashes in the same place. A crafted request cannot fake this.
	 *
	 * @param string $component Component that crashed.
	 * @return bool
	 */
	private static function confirmed_by_probe( $component ) {
		if ( time() < (int) State::get( 'probe_at', 0 ) ) {
			return false;
		}
		State::set( array( 'probe_at' => time() + 30 ) );
		$token = bin2hex( random_bytes( 16 ) );
		update_option( 'jetpack_crash_probe', array( 'token' => $token ), false );
		wp_remote_get(
			add_query_arg( self::PROBE_ARG, $token, home_url( '/' ) ),
			array(
				'timeout'   => 5,
				'sslverify' => false,
			)
		);
		// Another process wrote the answer, so skip what this one has cached.
		wp_cache_delete( 'jetpack_crash_probe', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$probe = get_option( 'jetpack_crash_probe' );
		delete_option( 'jetpack_crash_probe' );
		return is_array( $probe ) && hash_equals( $token, $probe['token'] ) && ( $probe['saw'] ?? null ) === $component;
	}

	/**
	 * Whether an administrator met the same crash twice in ten minutes. Covers crashes that only happen in wp-admin.
	 *
	 * @param string $component Component that crashed.
	 * @return bool
	 */
	private static function confirmed_by_admin( $component ) {
		if ( ! is_admin() || in_array( $component, self::SECURITY_MODULES, true ) || ! self::is_admin_user() ) {
			return false;
		}
		$strike = State::get( 'strike' );
		State::set( array( 'strike' => array( $component, time() ) ) );
		return is_array( $strike ) && $strike[0] === $component && time() - $strike[1] < 600;
	}

	/**
	 * Whether an administrator made this request, even when it died before WordPress worked that out.
	 *
	 * @return bool
	 */
	private static function is_admin_user() {
		if ( ! function_exists( 'wp_validate_auth_cookie' ) ) {
			if ( ! defined( 'LOGGED_IN_COOKIE' ) ) {
				wp_cookie_constants();
			}
			require_once ABSPATH . WPINC . '/pluggable.php';
		}
		$user = wp_validate_auth_cookie( '', 'logged_in' );
		return $user && user_can( $user, 'manage_options' );
	}

	/**
	 * Turn a module off for a day, or pause the plugin for an hour when no module can be blamed.
	 *
	 * @param string $component Component that crashed.
	 * @param array  $error     Result of error_get_last().
	 * @param bool   $admin_only Whether only an administrator met it. Someone may have lured them to a crafted link, so visitors keep Jetpack's protection.
	 * @return void
	 */
	private static function trip( $component, array $error, $admin_only ) {
		$changes = array(
			'strike' => null,
			'reason' => substr( strtok( $error['message'], "\n" ), 0, 300 ),
		);
		$tripped = self::tripped_modules();
		if ( 'plugin' !== $component && ! isset( $tripped[ $component ] ) ) {
			$tripped[ $component ] = time() + DAY_IN_SECONDS;
			$changes['tripped']    = $tripped;
		} else {
			$paused            = State::get( 'paused' );
			$count             = is_array( $paused ) ? $paused['count'] + 1 : 1;
			$changes['paused'] = array(
				'until' => time() + min( DAY_IN_SECONDS, HOUR_IN_SECONDS * 2 ** ( $count - 1 ) ),
				'count' => $count,
			);
			if ( $admin_only ) {
				$changes['paused']['admin_only'] = true;
			}
			if ( ! $admin_only && State::get( 'previous' ) && time() - (int) State::get( 'changed_at', 0 ) < WEEK_IN_SECONDS ) {
				$changes['local_block'] = array(
					'version' => Release_Control::plugin( 'version' ),
					'to'      => State::get( 'previous' ),
					'until'   => time() + 2 * WEEK_IN_SECONDS,
					// One subsite may not change the version of a whole network. Its crash only makes the offer.
					'auto'    => ! is_multisite() || is_main_site() || ! empty( Updates::blocked( Release_Control::plugin( 'version' ) )['auto'] ),
				);
			}
		}
		State::set( $changes );
		if ( isset( $changes['local_block'] ) ) {
			Updates::schedule();
		}
	}

	/**
	 * Tell administrators what was turned off and why.
	 *
	 * @return void
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$modules = array_keys( self::tripped_modules() );
		if ( self::is_paused() ) {
			$text = __( 'Jetpack caused a critical error on this site and is paused. It will try again by itself.', 'jetpack-release-control' );
		} elseif ( $modules ) {
			/* translators: %s: list of Jetpack features. */
			$text = sprintf( __( 'These Jetpack features caused a critical error and are off for now: %s.', 'jetpack-release-control' ), implode( ', ', $modules ) );
		} else {
			return;
		}
		printf( '<div class="notice notice-warning"><p>%s</p><p><code>%s</code></p></div>', esc_html( $text ), esc_html( State::get( 'reason', '' ) ) );
	}
}
