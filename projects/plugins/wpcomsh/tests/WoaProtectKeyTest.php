<?php
/**
 * Tests for provisioning Login Protection keys after Atomic transfers and resets.
 *
 * @package wpcomsh
 */

use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Waf\Brute_Force_Protection\Brute_Force_Protection;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Test the wpcomsh guards and the result of a key request.
 */
class WoaProtectKeyTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Only eligible transfers and resets request a key, even if the request fails.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_provision_login_protection_key() {
		require_once dirname( __DIR__ ) . '/woa.php';

		$callback = 'wpcomsh_woa_post_process_ensure_protect_key';
		$this->assertSame( 5, has_action( 'wpcomsh_woa_post_transfer', $callback ) );
		$this->assertSame( 5, has_action( 'wpcomsh_woa_post_reset', $callback ) );
		$this->assertFalse( has_action( 'wpcomsh_woa_post_clone', $callback ) );

		// @phan-suppress-next-line PhanUndeclaredClassReference -- The Protect plugin can supply the class in integration runs.
		if ( class_exists( Brute_Force_Protection::class, false ) ) {
			$this->markTestSkipped( 'The issuer test double requires the real WAF class to be unloaded.' );
		}

		$http_attempts = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$http_attempts ): never {
				++$http_attempts;
				throw new RuntimeException( 'Unexpected outbound HTTP request' );
			},
			PHP_INT_MIN
		);

		// Replace the issuer so each outcome can be tested without contacting the service.
		$protect = new class() {
			/** @var int Number of calls to the issuer. */
			public static $requests = 0;

			/** @var mixed Result of the next request. */
			public static $result;

			/** @return self A Protect test double. */
			public static function instance() {
				return new self();
			}

			/**
			 * @return string|false The provisioned key, if any.
			 * @throws RuntimeException When issuance throws.
			 */
			public function get_protect_key() {
				++self::$requests;
				if ( self::$result instanceof RuntimeException ) {
					throw self::$result;
				}
				if ( self::$result ) {
					update_site_option( 'jetpack_protect_key', self::$result );
				}
				return self::$result;
			}
		};
		// @phan-suppress-next-line PhanUndeclaredClassReference -- This test supplies the class normally provided by Jetpack.
		class_alias( get_class( $protect ), Brute_Force_Protection::class );

		$cli = new class() {
			/** @var array CLI warnings. */
			public static $warnings = array();

			/**
			 * Record a warning.
			 *
			 * @param string $message The warning.
			 */
			public static function warning( $message ) {
				self::$warnings[] = $message;
			}
		};
		class_alias( get_class( $cli ), 'WP_CLI' );

		$logs   = array();
		$logger = $this->createStub( WPCOMSH_Log::class );
		$logger->method( 'log' )->willReturnCallback(
			static function ( $message, $extra ) use ( &$logs ) {
				$logs[] = array( $message, $extra );
			}
		);
		( new ReflectionProperty( WPCOMSH_Log::class, 'instance' ) )->setValue( null, $logger );

		$jetpack = array( 'jetpack/jetpack.php' );
		$cases   = array(
			// Active plugins, site ID, blog token, active modules, existing key, issuer result, expected calls.
			'Jetpack inactive'    => array( array(), 123, 'test.token', array( 'protect' ), false, 'new-key', 0 ),
			'Blog ID missing'     => array( $jetpack, 0, 'test.token', array( 'protect' ), false, 'new-key', 0 ),
			'Blog token missing'  => array( $jetpack, 123, false, array( 'protect' ), false, 'new-key', 0 ),
			'Protect inactive'    => array( $jetpack, 123, 'test.token', array(), false, 'new-key', 0 ),
			'Key already present' => array( $jetpack, 123, 'test.token', array( 'protect' ), 'existing-key', 'new-key', 0 ),
			'BruteProtect active' => array( array_merge( $jetpack, array( 'bruteprotect/bruteprotect.php' ) ), 123, 'test.token', array( 'protect' ), false, 'new-key', 0 ),
			'Key provisioned'     => array( $jetpack, 123, 'test.token', array( 'protect' ), false, 'new-key', 1 ),
			'Jetpack Beta active' => array( array( 'jetpack-dev/jetpack.php' ), 123, 'test.token', array( 'protect' ), false, 'new-key', 1 ),
			'Issuance failed'     => array( $jetpack, 123, 'test.token', array( 'protect' ), false, false, 1 ),
			'Issuer threw'        => array( $jetpack, 123, 'test.token', array( 'protect' ), false, new RuntimeException( 'Simulated upstream error' ), 1 ),
		);

		$active_plugins = array();
		add_filter(
			'pre_option_active_plugins',
			static function () use ( &$active_plugins ) {
				return $active_plugins;
			}
		);
		foreach ( $cases as $case => list( $active_plugins, $id, $token, $modules, $existing_key, $result, $requests ) ) {
			$protect::$requests = 0;
			$protect::$result   = $result;
			$cli::$warnings     = array();
			update_option( 'jetpack_options', array( 'id' => $id ) );
			update_option( 'jetpack_private_options', array( 'blog_token' => $token ) );
			update_option( 'jetpack_active_modules', $modules );
			delete_site_option( 'jetpack_protect_key' );
			if ( $existing_key ) {
				update_site_option( 'jetpack_protect_key', $existing_key );
			}
			( new Manager() )->reset_connection_status();

			if ( false === $token ) {
				Constants::set_constant( 'JETPACK_BLOG_TOKEN', false );
			}
			try {
				wpcomsh_woa_post_process_ensure_protect_key();
			} finally {
				if ( false === $token ) {
					Constants::clear_single_constant( 'JETPACK_BLOG_TOKEN' );
				}
			}

			$key = $requests && is_string( $result ) ? $result : $existing_key;
			$this->assertSame( $requests, $protect::$requests, $case );
			$this->assertSame( $key, get_site_option( 'jetpack_protect_key' ), $case );
			$this->assertSame( $modules, get_option( 'jetpack_active_modules' ), $case );
			$this->assertFalse( get_site_option( 'jetpack_protect_activating' ), $case );
			$this->assertSame(
				$requests && ! $key ? array( 'Failed to provision a Jetpack Login Protection key after site setup.' ) : array(),
				$cli::$warnings,
				$case
			);
		}
		$this->assertSame( 0, $http_attempts );
		$log_message = 'wp wpcomsh: Failed to provision a Jetpack Login Protection key after site setup.';
		$this->assertSame(
			array(
				array( $log_message, array( 'reason' => 'key-not-stored' ) ),
				array( $log_message, array( 'reason' => 'provisioning-threw' ) ),
			),
			$logs
		);
	}
}
