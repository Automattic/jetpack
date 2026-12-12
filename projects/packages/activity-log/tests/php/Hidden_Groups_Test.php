<?php
/**
 * Tests for hiding backup and scan events from sites whose plan doesn't include backups.
 *
 * @package automattic/jetpack-activity-log
 */

namespace Automattic\Jetpack\Activity_Log;

use Automattic\Jetpack\Connection\Utils as Connection_Utils;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache as Status_Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;
use WP_REST_Request;

/**
 * Covers REST_Controller::get_hidden_groups() and its use by the list and group-count proxies.
 *
 * @covers \Automattic\Jetpack\Activity_Log\REST_Controller
 */
#[CoversClass( REST_Controller::class )]
class Hidden_Groups_Test extends TestCase {

	const BLOG_ID = 999;

	/**
	 * Query strings of the activity requests sent to WordPress.com, decoded.
	 *
	 * @var array[]
	 */
	private $activity_queries = array();

	/**
	 * Whether the mocked features endpoint grants the full activity log.
	 *
	 * @var bool
	 */
	private $full_activity_log = true;

	protected function setUp(): void {
		parent::setUp();
		require_once __DIR__ . '/mocks/wpcom-features-mock.php';

		$admin_id = wp_insert_user(
			array(
				'user_login' => 'admin_user',
				'user_pass'  => 'dummy_pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $admin_id );
		add_filter( 'jetpack_options', array( $this, 'mock_connection_options' ), 10, 2 );
		add_filter( 'pre_http_request', array( $this, 'mock_wpcom' ), 10, 3 );
		Connection_Utils::init_default_constants();
		REST_Controller::clear_access_cache();
	}

	protected function tearDown(): void {
		remove_filter( 'jetpack_options', array( $this, 'mock_connection_options' ) );
		remove_filter( 'pre_http_request', array( $this, 'mock_wpcom' ) );
		REST_Controller::clear_access_cache();
		Constants::clear_constants();
		Status_Cache::clear();
		unset( $GLOBALS['activity_log_test_wpcom_features'] );
		WorDBless_Options::init()->clear_options();
		WorDBless_Users::init()->clear_all_users();
		$this->activity_queries  = array();
		$this->full_activity_log = true;
		parent::tearDown();
	}

	public function test_self_hosted_site_hides_no_groups() {
		$this->assertSame( array(), REST_Controller::get_hidden_groups() );
	}

	public function test_woa_site_without_backups_hides_backup_and_scan_groups() {
		$this->arrange_woa_site( array() );

		$this->assertSame( array( 'rewind', 'scan' ), REST_Controller::get_hidden_groups() );
	}

	public function test_woa_site_with_backups_hides_no_groups() {
		$this->arrange_woa_site( array( 'backups-self-serve' ) );

		$this->assertSame( array(), REST_Controller::get_hidden_groups() );
	}

	public function test_list_excludes_hidden_groups_on_top_of_the_callers_own() {
		$this->arrange_woa_site( array() );

		REST_Controller::get_activity_log( $this->request( array( 'not_group' => array( 'post', 'rewind' ) ) ) );

		$this->assertSame( array( 'post', 'rewind', 'scan' ), $this->activity_queries[0]['not_group'] );
	}

	/**
	 * The free-tier clamp drops every filter, which must not drop the hidden groups with them.
	 */
	public function test_list_excludes_hidden_groups_on_the_free_tier() {
		$this->arrange_woa_site( array() );
		$this->full_activity_log = false;

		REST_Controller::get_activity_log( $this->request( array( 'not_group' => array( 'post' ) ) ) );

		$this->assertSame( array( 'rewind', 'scan' ), $this->activity_queries[0]['not_group'] );
		$this->assertSame( '20', $this->activity_queries[0]['number'] );
	}

	public function test_group_counts_exclude_hidden_groups() {
		$this->arrange_woa_site( array() );

		REST_Controller::get_activity_log_group_counts( $this->request( array(), '/jetpack/v4/activity-log/count/group' ) );

		$this->assertSame( array( 'rewind', 'scan' ), $this->activity_queries[0]['not_group'] );
	}

	public function test_list_is_untouched_on_a_plan_with_backups() {
		$this->arrange_woa_site( array( 'backups-self-serve' ) );

		REST_Controller::get_activity_log( $this->request( array() ) );

		$this->assertArrayNotHasKey( 'not_group', $this->activity_queries[0] );
	}

	/**
	 * A GET request for the proxy, with the given query params.
	 *
	 * @param array  $params Query params.
	 * @param string $route  Route.
	 * @return WP_REST_Request
	 */
	private function request( array $params, $route = '/jetpack/v4/activity-log' ) {
		$request = new WP_REST_Request( 'GET', $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $request;
	}

	/**
	 * Makes the site look like a WoA site with the given WordPress.com features.
	 *
	 * @param string[] $features WordPress.com features of the site's plan.
	 */
	private function arrange_woa_site( array $features ) {
		$GLOBALS['activity_log_test_wpcom_features'] = $features;
		Constants::set_constant( 'ATOMIC_SITE_ID', 1 );
		Constants::set_constant( 'ATOMIC_CLIENT_ID', 2 );
		Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', '/wpcomsh/wpcomsh.php' );
		Status_Cache::clear();
	}

	/**
	 * Answers the features check and records each activity request's query.
	 *
	 * @param false  $preempt Short-circuit value (unused).
	 * @param array  $args    Request args (unused).
	 * @param string $url     The request URL.
	 * @return array
	 */
	public function mock_wpcom( $preempt, $args, $url ) {
		if ( str_contains( (string) $url, '/features' ) ) {
			$body = array( 'active' => $this->full_activity_log ? array( 'full-activity-log' ) : array() );
		} else {
			$query = array();
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			$this->activity_queries[] = $query;
			$body                     = array( 'current' => array( 'orderedItems' => array() ) );
		}

		return array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
		);
	}

	/**
	 * Connection options for a site with a connected admin.
	 *
	 * @param mixed  $value Option value.
	 * @param string $name  Option name.
	 * @return mixed
	 */
	public function mock_connection_options( $value, $name ) {
		switch ( $name ) {
			case 'blog_token':
				return 'test.blogtoken';
			case 'id':
				return (string) self::BLOG_ID;
			case 'user_tokens':
				$user_id = get_current_user_id();
				return $user_id ? array( $user_id => sprintf( 'token%d.secret%d.%d', $user_id, $user_id, $user_id ) ) : $value;
		}
		return $value;
	}
}
