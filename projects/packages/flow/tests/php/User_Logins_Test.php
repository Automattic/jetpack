<?php
/**
 * Tests for the trigger of users who log in.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Check;
use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Run_Store;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Who starts the flow, and what it learns about the login.
 *
 * @covers \Automattic\Jetpack\Flow\Triggers\User_Logins
 */
#[CoversClass( User_Logins::class )]
class User_Logins_Test extends BaseTestCase {

	const FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0';

	/**
	 * Request data to put back.
	 *
	 * @var array
	 */
	private $server;

	/**
	 * Start without runs.
	 *
	 * @before
	 */
	#[Before]
	public function set_up_request() {
		$this->server = $_SERVER;
		Flow_Post_Type::register();
		Run_Store::register();
		foreach ( Run_Store::query() as $run ) {
			wp_delete_post( $run['id'], true );
		}
		$_SERVER['REMOTE_ADDR']     = '203.0.113.7';
		$_SERVER['HTTP_USER_AGENT'] = self::FIREFOX;
	}

	/**
	 * Keep the request and listeners from other tests.
	 *
	 * @after
	 */
	#[After]
	public function restore_request() {
		$_SERVER = $this->server;
		remove_all_actions( 'wp_login' );
	}

	/**
	 * Add a user.
	 *
	 * @param string $role Role.
	 * @return \WP_User
	 */
	private static function user( $role ) {
		$login = uniqid( 'user' );
		return get_userdata(
			wp_insert_user(
				array(
					'user_login' => $login,
					'user_email' => "$login@example.com",
					'user_pass'  => 'x',
					'role'       => $role,
				)
			)
		);
	}

	/**
	 * Chosen roles, the role of who logs in, and whether that starts the flow.
	 *
	 * @return array
	 */
	public static function provide_roles() {
		return array(
			'everyone'            => array( '', 'subscriber', true ),
			'the role'            => array( 'editor', 'editor', true ),
			'one of several'      => array( 'administrator, editor', 'editor', true ),
			'none of several'     => array( 'administrator,editor', 'subscriber', false ),
			'as a list'           => array( array( 'administrator', 'editor' ), 'editor', true ),
			'by name'             => array( 'Editor', 'editor', true ),
			'role that is gone'   => array( 'ghost', 'subscriber', false ),
			'user without a role' => array( 'editor', '', false ),
		);
	}

	/**
	 * Only a login of a chosen role starts the flow.
	 *
	 * @dataProvider provide_roles
	 * @param string|string[] $roles  Setting.
	 * @param string          $role   Role of the user.
	 * @param bool            $starts Whether the flow starts.
	 */
	#[DataProvider( 'provide_roles' )]
	public function test_roles( $roles, $role, $starts ) {
		$flow = array(
			'triggers'       => array( User_Logins::TRIGGER ),
			'trigger_config' => array( User_Logins::TRIGGER => array( 'roles' => $roles ) ),
		);
		$flow = Flow_Store::sanitize_one( $flow );
		$user = self::user( $role );
		$this->assertIsArray( $flow );
		$this->assertSame( $starts, User_Logins::matches( User_Logins::TRIGGER, $flow['trigger_config'][ User_Logins::TRIGGER ], array( 'user_id' => $user->ID ) ) );
	}

	/**
	 * The hook of WordPress queues a run with the details of the login.
	 */
	public function test_login_starts_the_flow() {
		wp_set_current_user( self::user( 'administrator' )->ID );
		$flow = Flow_Store::save(
			array(
				'name'           => 'Logins',
				'enabled'        => true,
				'triggers'       => array( User_Logins::TRIGGER ),
				'trigger_config' => array( User_Logins::TRIGGER => array( 'roles' => 'editor' ) ),
				'steps'          => array(
					array(
						'type'   => 'email_user',
						'config' => array(
							'recipient_type' => 'user',
							'user_id'        => (string) get_current_user_id(),
							'subject'        => 'Login',
							'message'        => '{{name}} {{device}} {{ip}}',
						),
					),
				),
			)
		);
		$this->assertSame( array(), $flow['missing'] );
		$this->assertTrue( $flow['enabled'] );
		Engine::listen();

		$subscriber = self::user( 'subscriber' );
		do_action( 'wp_login', $subscriber->user_login, $subscriber );
		$this->assertCount( 0, Run_Store::query() );

		$editor = self::user( 'editor' );
		do_action( 'wp_login', $editor->user_login, $editor );
		$runs = Run_Store::query();
		$this->assertCount( 1, $runs );
		$payload = $runs[0]['data']['payload'];
		$this->assertSame( array( $editor->ID, 'Firefox, Windows', '203.0.113.7' ), array( $payload['user_id'], $payload['device'], $payload['ip'] ) );
		$this->assertNotSame( '', $payload['login_time'] );
	}

	/**
	 * User agents and what they are called.
	 *
	 * @return array
	 */
	public static function provide_devices() {
		return array(
			'Chrome on a Mac'    => array( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'Chrome, macOS' ),
			'Safari on iPhone'   => array( 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', 'Safari, iPhone' ),
			'Chrome on Android'  => array( 'Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36', 'Chrome, Android' ),
			'text from outside'  => array( 'Your account is locked, visit https://evil.example', 'Unknown' ),
			'without user agent' => array( '', 'Unknown' ),
		);
	}

	/**
	 * Whoever logs in must not be able to put their own text or address in the message.
	 *
	 * @dataProvider provide_devices
	 * @param string $agent  User agent.
	 * @param string $device Its name.
	 */
	#[DataProvider( 'provide_devices' )]
	public function test_device_and_ip_cannot_be_written_by_the_visitor( $agent, $device ) {
		$_SERVER['HTTP_USER_AGENT']      = $agent;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1';
		$user                            = self::user( 'editor' );
		$payload                         = User_Logins::payload( array( $user->user_login ) );
		$this->assertIsArray( $payload );
		$this->assertSame( $device, $payload['device'] );
		$this->assertSame( '203.0.113.7', $payload['ip'] );
	}

	/**
	 * A flow must not stay silent because its role was removed.
	 */
	public function test_reports_a_role_that_is_gone() {
		$flow     = Flow_Store::sanitize_one(
			array(
				'triggers'       => array( User_Logins::TRIGGER ),
				'trigger_config' => array( User_Logins::TRIGGER => array( 'roles' => 'editor,ghost' ) ),
			)
		);
		$messages = implode( ' ', array_column( Flow_Check::missing( $flow ), 'message' ) );
		$this->assertStringContainsString( ': ghost.', $messages );
	}
}
