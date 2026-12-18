<?php
/**
 * Tests for the Protect dashboard's hosting message.
 *
 * @package automattic/jetpack-protect
 */

namespace Automattic\Jetpack\Protect;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Status\Cache as Status_Cache;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_Error;

/**
 * @covers \Automattic\Jetpack\Protect\Hosting_Message
 */
#[CoversClass( Hosting_Message::class )]
class Hosting_Message_Test extends BaseTestCase {

	/**
	 * What WordPress.com answers.
	 *
	 * @var array|WP_Error
	 */
	private $response;

	/**
	 * Number of requests made to WordPress.com.
	 *
	 * @var int
	 */
	private $requests = 0;

	/**
	 * Start as a connected admin with the flag on and WordPress.com saying to show the message.
	 */
	public function set_up() {
		parent::set_up();

		$user_id = wp_insert_user(
			array(
				'user_login' => 'hosting_admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		Jetpack_Options::update_option( 'id', 123 );
		Jetpack_Options::update_option( 'blog_token', 'blog.token' );
		Jetpack_Options::update_option( 'user_tokens', array( $user_id => "token.secret.$user_id" ) );
		Hosting_Message::register_feature_flag();
		add_filter( 'jetpack_feature_flag_enabled_' . Hosting_Message::FLAG, '__return_true' );

		$this->requests = 0;
		$this->response = self::json_response( array( 'show' => true ) );
		add_filter( 'pre_http_request', array( $this, 'answer_as_wpcom' ), 10, 3 );
	}

	/**
	 * Leave no cache, flags or filters behind.
	 */
	public function tear_down() {
		delete_transient( Hosting_Message::TRANSIENT );
		remove_filter( 'pre_http_request', array( $this, 'answer_as_wpcom' ) );
		remove_all_filters( 'jetpack_feature_flag_enabled_' . Hosting_Message::FLAG );
		remove_all_filters( 'jetpack_protect_hosting_message_available' );
		Feature_Flags::reset();
		Constants::clear_constants();
		Status_Cache::clear();
		parent::tear_down();
	}

	/**
	 * Filter callback: answer the hosting message request.
	 *
	 * @param false|array|WP_Error $preempt Unused.
	 * @param array                $args    Unused.
	 * @param string               $url     The requested URL.
	 * @return array|WP_Error
	 */
	public function answer_as_wpcom( $preempt, $args, $url ) {
		if ( false === strpos( $url, '/wpcom/v2/sites/123/jetpack-hosting-message' ) ) {
			return new WP_Error( 'unexpected_request', $url );
		}
		++$this->requests;
		return $this->response;
	}

	/**
	 * Build an HTTP response.
	 *
	 * @param mixed $body The decoded body.
	 * @param int   $code The status code.
	 * @return array
	 */
	private static function json_response( $body, $code = 200 ) {
		return array(
			'response' => array( 'code' => $code ),
			'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
		);
	}

	/**
	 * Ways the site or user stops qualifying before WordPress.com is asked.
	 *
	 * @return array[]
	 */
	public static function provide_unavailable() {
		return array(
			'flag off'           => array(
				function () {
					add_filter( 'jetpack_feature_flag_enabled_' . Hosting_Message::FLAG, '__return_false', 20 );
				},
			),
			'user dismissed it'  => array(
				function () {
					Hosting_Message::dismiss();
				},
			),
			'user not connected' => array(
				function () {
					Jetpack_Options::delete_option( 'user_tokens' );
				},
			),
			'WoA site'           => array(
				function () {
					Constants::set_constant( 'ATOMIC_SITE_ID', 1 );
					Constants::set_constant( 'ATOMIC_CLIENT_ID', 2 );
					Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', 'wpcomsh.php' );
					Status_Cache::clear();
				},
			),
			'VIP site'           => array(
				function () {
					Constants::set_constant( 'WPCOM_IS_VIP_ENV', true );
				},
			),
			'host opted out'     => array(
				function () {
					add_filter( 'jetpack_protect_hosting_message_available', '__return_false' );
				},
			),
		);
	}

	/**
	 * @dataProvider provide_unavailable
	 *
	 * @param callable $arrange Makes the site or user stop qualifying.
	 */
	#[DataProvider( 'provide_unavailable' )]
	public function test_get_message_hides_it_without_asking_wordpress_com_when_unavailable( $arrange ) {
		$this->assertTrue( Hosting_Message::is_available() );
		$arrange();

		$this->assertFalse( Hosting_Message::is_available() );
		$this->assertSame( array( 'show' => false ), Hosting_Message::get_message() );
		$this->assertSame( 0, $this->requests );
	}

	/**
	 * WordPress.com answers, and whether each shows the message.
	 *
	 * @return array[]
	 */
	public static function provide_answers() {
		return array(
			'show'             => array( self::json_response( array( 'show' => true ) ), true ),
			'hide'             => array( self::json_response( array( 'show' => false ) ), false ),
			'not a boolean'    => array( self::json_response( array( 'show' => 'yes' ) ), false ),
			'endpoint missing' => array( self::json_response( array(), 404 ), false ),
			'request failed'   => array( new WP_Error( 'http_request_failed', 'Timed out' ), false ),
		);
	}

	/**
	 * @dataProvider provide_answers
	 *
	 * @param array|WP_Error $response WordPress.com's answer.
	 * @param bool           $show     Whether the message should show.
	 */
	#[DataProvider( 'provide_answers' )]
	public function test_get_message_follows_and_caches_wordpress_com_for_an_hour( $response, $show ) {
		$this->response = $response;

		$first = Hosting_Message::get_message();
		$this->assertSame( array( 'show' => $show ), $first );
		$this->assertSame( $first, Hosting_Message::get_message() );

		$this->assertSame( 1, $this->requests, 'The second call should be served from the cache.' );
		$ttl = (int) get_option( '_transient_timeout_' . Hosting_Message::TRANSIENT ) - time();
		$this->assertGreaterThan( HOUR_IN_SECONDS - 10, $ttl );
		$this->assertLessThanOrEqual( HOUR_IN_SECONDS, $ttl );
	}
}
