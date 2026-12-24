<?php
/**
 * Recovery-mode sync test for fatals that happen before Jetpack loads.
 *
 * @package wpcomsh
 */

/**
 * Tests the recovery-mode post when no plugin has defined the WordPress.com API constants.
 */
class RecoveryModeSyncEarlyFatalTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * A plugin that loads before Jetpack can crash the site, so the post must not need Jetpack's constants.
	 */
	public function test_fatal_before_jetpack_loads_is_posted_to_wpcom() {
		if ( defined( 'JETPACK__WPCOM_JSON_API_BASE' ) ) {
			$this->markTestSkipped( 'A loaded plugin already defines the API host.' );
		}

		// Any earlier signed request in this process leaves the default host behind.
		remove_all_filters( 'jetpack_constant_default_value' );
		$class = new ReflectionClass( WPCOMSH_Recovery_Mode_Sync::class );
		$class->setStaticPropertyValue( 'payload', array() );
		$class->setStaticPropertyValue( 'transient_fatal', null );
		update_option( 'jetpack_options', array( 'id' => 1234 ) );
		update_option( 'jetpack_private_options', array( 'blog_token' => 'token.secret' ) );

		$requests = array();
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) use ( &$requests ) {
				$requests[] = array( $args['method'], $url, strtok( $args['headers']['Authorization'] ?? '', '=' ) );
				return array(
					'headers'  => array(),
					'body'     => '{}',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);

		update_option( 'recovery_mode_email_last_sent', time() );

		$this->assertSame(
			array( array( 'POST', 'https://public-api.wordpress.com/wpcom/v2/sites/1234/recovery-mode-status', 'X_JETPACK token' ) ),
			$requests
		);
	}
}
