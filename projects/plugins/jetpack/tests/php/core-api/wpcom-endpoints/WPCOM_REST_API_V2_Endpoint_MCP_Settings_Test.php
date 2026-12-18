<?php
/**
 * Tests for the Jetpack AI MCP settings endpoint.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once dirname( __DIR__, 2 ) . '/lib/Jetpack_REST_TestCase.php';

/**
 * Tests how the MCP settings endpoint reports upstream responses.
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_MCP_Settings
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_MCP_Settings::class )]
class WPCOM_REST_API_V2_Endpoint_MCP_Settings_Test extends Jetpack_REST_TestCase {

	const ROUTE   = '/wpcom/v2/jetpack-ai/mcp-settings';
	const SITE_ID = 1234;

	/**
	 * Remove the site and token fixtures.
	 */
	public function tear_down() {
		Jetpack_Options::delete_option( array( 'id', 'user_tokens' ) );
		parent::tear_down();
	}

	/**
	 * Dispatch the real REST route with a fixture in place of the outbound HTTP request.
	 *
	 * @dataProvider upstream_response_provider
	 * @param int   $upstream_status WordPress.com response status.
	 * @param array $upstream_body   WordPress.com response body.
	 * @param int   $expected_status Local REST response status.
	 * @param array $expected_data   Fields identifying the local REST result.
	 */
	#[DataProvider( 'upstream_response_provider' )]
	public function test_upstream_response( $upstream_status, $upstream_body, $expected_status, $expected_data ) {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		Jetpack_Options::update_option( 'id', self::SITE_ID );
		Jetpack_Options::update_option( 'user_tokens', array( $user_id => 'fixture.secret.' . $user_id ) );

		$fixture = static function ( $preempt, $args, $url ) use ( $upstream_status, $upstream_body ) {
			if ( false !== $preempt ) {
				return $preempt;
			}

			$path = wp_parse_url( $url, PHP_URL_PATH );
			if ( 'GET' !== $args['method'] || '/wpcom/v2/sites/' . self::SITE_ID . '/mcp-abilities' !== $path ) {
				return new WP_Error( 'unexpected_http_request' );
			}

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( $upstream_body, JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => $upstream_status,
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		add_filter( 'pre_http_request', $fixture, 1, 3 );
		try {
			$response = $this->server->dispatch( new WP_REST_Request( 'GET', self::ROUTE ) );

			$this->assertSame( $expected_status, $response->get_status() );
			$this->assertSame( $expected_data, array_intersect_key( $response->get_data(), $expected_data ) );
		} finally {
			remove_filter( 'pre_http_request', $fixture, 1 );
		}
	}

	/**
	 * Provide permission, plan, service-error, and eligible responses.
	 *
	 * @return array
	 */
	public static function upstream_response_provider() {
		return array(
			'upstream authentication failure uses local permission status' => array(
				401,
				array( 'code' => 'authorization_required' ),
				403,
				array( 'code' => 'rest_forbidden' ),
			),
			'upstream permission denial'  => array(
				403,
				array( 'code' => 'authorization_required' ),
				403,
				array( 'code' => 'rest_forbidden' ),
			),
			'legacy payment required'     => array(
				402,
				array(),
				200,
				array( 'has_mcp_access' => false ),
			),
			'legacy explicit plan denial' => array(
				403,
				array( 'has_mcp_plan' => false ),
				200,
				array( 'has_mcp_access' => false ),
			),
			'explicit plan denial'        => array(
				200,
				array( 'has_mcp_plan' => false ),
				200,
				array( 'has_mcp_access' => false ),
			),
			'upstream outage'             => array(
				503,
				array( 'code' => 'service_unavailable' ),
				502,
				array( 'code' => 'mcp_settings_unavailable' ),
			),
			'eligible response'           => array(
				200,
				array(
					'has_mcp_plan' => true,
					'abilities'    => array(
						array(
							'name'         => 'wpcom/get-site',
							'site_context' => true,
							'readonly'     => true,
						),
					),
				),
				200,
				array( 'has_mcp_access' => true ),
			),
		);
	}
}
