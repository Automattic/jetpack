<?php
/**
 * Test class for WPCOM_REST_API_V2_Verbum_Auth.
 *
 * @package automattic/jetpack-mu-wpcom
 */

if ( ! function_exists( 'wpcom_rest_api_v2_load_plugin' ) ) {
	/**
	 * Test stub for the wpcom endpoint loader.
	 *
	 * @param string $class_name Controller class name.
	 */
	function wpcom_rest_api_v2_load_plugin( $class_name ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames
		new $class_name();
	}
}

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/verbum-comments/class-verbum-comments.php';

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test class for WPCOM_REST_API_V2_Verbum_Auth.
 *
 * @covers \WPCOM_REST_API_V2_Verbum_Auth
 */
#[CoversClass( WPCOM_REST_API_V2_Verbum_Auth::class )]
class WPCOM_REST_API_V2_Verbum_Auth_Test extends \WorDBless\BaseTestCase {
	/**
	 * Tear down.
	 */
	public function tear_down() {
		unset( $_COOKIE['wpc_fbc'] );
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	/**
	 * A logged-out caller with a wpc_fbc cookie must not get a Facebook identity back.
	 */
	public function test_wpc_fbc_cookie_does_not_return_facebook_identity() {
		$_COOKIE['wpc_fbc'] = 'access_token=fake-token';
		add_filter(
			'pre_http_request',
			function () {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'name'    => 'Test Visitor',
							'email'   => 'visitor@example.com',
							'picture' => array( 'data' => array( 'url' => 'https://example.com/p.jpg' ) ),
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			}
		);

		$result = ( new WPCOM_REST_API_V2_Verbum_Auth() )->get_auth();

		$this->assertWPError( $result );
		$this->assertSame( 403, $result->get_error_data()['status'] );
	}
}
