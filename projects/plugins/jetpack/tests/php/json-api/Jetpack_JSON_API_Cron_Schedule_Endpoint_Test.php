<?php
/**
 * Tests for the `/sites/%s/cron/schedule` endpoint.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';

/**
 * Tests for the `/sites/%s/cron/schedule` endpoint.
 *
 * @covers \Jetpack_JSON_API_Cron_Schedule_Endpoint
 */
#[CoversClass( Jetpack_JSON_API_Cron_Schedule_Endpoint::class )]
class Jetpack_JSON_API_Cron_Schedule_Endpoint_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * State of the shared API object and request globals, restored in tear_down().
	 *
	 * @var array
	 */
	private $saved_state;

	/**
	 * User granted super admin by the current test, if any.
	 *
	 * @var int
	 */
	private $super_admin_id = 0;

	/**
	 * Set up the request globals the endpoint needs.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1' );
		}

		$api               = WPCOM_JSON_API::init();
		$this->saved_state = array(
			'server'        => $_SERVER,
			'token_details' => $api->token_details,
			'post_body'     => $api->post_body,
			'content_type'  => $api->content_type,
		);

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_HOST']      = '127.0.0.1';
		$_SERVER['REQUEST_URI']    = '/';
	}

	/**
	 * Restore the blog, super admin list, API object and globals.
	 */
	public function tear_down() {
		if ( $this->super_admin_id ) {
			revoke_super_admin( $this->super_admin_id );
			$this->super_admin_id = 0;
		}
		restore_current_blog();

		$api                = WPCOM_JSON_API::init();
		$api->token_details = $this->saved_state['token_details'];
		$api->post_body     = $this->saved_state['post_body'];
		$api->content_type  = $this->saved_state['content_type'];
		$_SERVER            = $this->saved_state['server'];

		parent::tear_down();

		// Creating a sub-site leaves its permalink structure in the global $wp_rewrite.
		global $wp_rewrite;
		$wp_rewrite->init();
	}

	/**
	 * A sub-site admin may only schedule the allowlisted hooks without arguments; a super admin may schedule any hook.
	 *
	 * @group json-api
	 * @dataProvider data_provider_schedule
	 *
	 * @param bool        $super_admin      Whether the requesting user is a network super admin.
	 * @param string      $hook             The hook to schedule.
	 * @param string|null $arguments        The raw `arguments` request field, or null to omit it.
	 * @param bool        $expect_scheduled Whether the event should be scheduled.
	 */
	#[Group( 'json-api' )]
	#[DataProvider( 'data_provider_schedule' )]
	public function test_schedule( $super_admin, $hook, $arguments, $expect_scheduled ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Sub-site admins only exist on multisite.' );
		}

		$sub_site = self::factory()->blog->create();
		$user_id  = self::factory()->user->create();
		add_user_to_blog( $sub_site, $user_id, 'administrator' );
		if ( $super_admin ) {
			grant_super_admin( $user_id );
			$this->super_admin_id = $user_id;
		}

		switch_to_blog( $sub_site );
		wp_set_current_user( $user_id );

		$body = array(
			'hook'      => $hook,
			'timestamp' => time() + HOUR_IN_SECONDS,
		);
		if ( null !== $arguments ) {
			$body['arguments'] = $arguments;
		}

		$endpoint                     = $this->get_registered_endpoint();
		$endpoint->api->token_details = array( 'blog_id' => $sub_site );
		$endpoint->api->post_body     = wp_json_encode( $body, JSON_UNESCAPED_SLASHES );
		$endpoint->api->content_type  = 'application/json';
		$scheduled_args               = null === $arguments ? array() : (array) json_decode( $arguments );

		$response = $endpoint->callback( 'cron/schedule', $sub_site );

		if ( $expect_scheduled ) {
			$this->assertSame( array( 'success' => true ), $response );
			$this->assertNotFalse( wp_next_scheduled( $hook, $scheduled_args ) );
		} else {
			$this->assertWPError( $response );
			$this->assertSame( 'hook-not-allowed', $response->get_error_code() );
			$this->assertFalse( wp_next_scheduled( $hook, $scheduled_args ) );
		}
	}

	/**
	 * Returns the endpoint as json-api-jetpack-endpoints.php registers it.
	 *
	 * @return Jetpack_JSON_API_Cron_Schedule_Endpoint
	 */
	private function get_registered_endpoint() {
		foreach ( WPCOM_JSON_API::init()->endpoints as $endpoints_by_method ) {
			if ( is_array( $endpoints_by_method ) && isset( $endpoints_by_method['POST'] ) && $endpoints_by_method['POST'] instanceof Jetpack_JSON_API_Cron_Schedule_Endpoint ) {
				return $endpoints_by_method['POST'];
			}
		}
		$this->fail( 'The cron schedule endpoint is not registered.' );
	}

	/**
	 * Data provider for test_schedule.
	 */
	public static function data_provider_schedule() {
		return array(
			'sub-site admin, network action'           => array( false, 'wp_uninitialize_site', '[1]', false ),
			'sub-site admin, unlisted hook'            => array( false, 'delete_option', '[]', false ),
			'sub-site admin, allowed hook with args'   => array( false, 'jetpack_sync_cron', '[1]', false ),
			'sub-site admin, allowed hook with object' => array( false, 'jetpack_sync_cron', '{}', false ),
			'sub-site admin, allowed hook with null'   => array( false, 'jetpack_sync_cron', 'null', false ),
			'sub-site admin, allowed hook, bad JSON'   => array( false, 'jetpack_sync_cron', 'not json', false ),
			'sub-site admin, allowed hook'             => array( false, 'jetpack_sync_cron', '[]', true ),
			'sub-site admin, allowed hook, no args'    => array( false, 'jetpack_sync_full_cron', null, true ),
			'super admin, unlisted hook with args'     => array( true, 'jetpack_test_cron_hook', '["value"]', true ),
		);
	}
}
