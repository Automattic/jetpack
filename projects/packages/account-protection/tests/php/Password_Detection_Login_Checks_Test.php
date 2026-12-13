<?php

namespace Automattic\Jetpack\Account_Protection;

use Automattic\Jetpack\Connection\SSO\Force_2FA;
use Automattic\Jetpack\Connection\SSO\Notices;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Tests for the login checks run after a correct verification code.
 */
class Password_Detection_Login_Checks_Test extends BaseTestCase {
	/**
	 * The arguments of each wp_die() call.
	 *
	 * @var array
	 */
	private $refusals = array();

	/**
	 * The user and value of each login cookie.
	 *
	 * @var array
	 */
	private $cookies = array();

	/**
	 * The user of each attempt to send or clear login cookies, and whether it was allowed.
	 *
	 * @var array
	 */
	private $sending = array();

	/**
	 * Records each attempt to send or clear login cookies.
	 *
	 * @var callable
	 */
	private $record_sending;

	/**
	 * The callbacks on the cookie hooks before the code is entered.
	 *
	 * @var array
	 */
	private $cookie_callbacks = array();

	/**
	 * The object whose page the code is entered on.
	 *
	 * @var Password_Detection
	 */
	private $sut;

	/**
	 * Names of the steps that ran, in order.
	 *
	 * @var string[]
	 */
	private $steps = array();

	/**
	 * The users passed to wp_login.
	 *
	 * @var array
	 */
	private $logins = array();

	/**
	 * The user whose code is entered.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Another user.
	 *
	 * @var int
	 */
	private $other_id;

	public function setUp(): void {
		parent::setUp();
		$_SERVER['REQUEST_METHOD'] = 'POST';

		$this->user_id  = $this->create_user( 'first', 'administrator' );
		$this->other_id = $this->create_user( 'second', 'editor' );
		wp_set_current_user( 0 );

		add_filter( 'auth_cookie', array( $this, 'return_value' ), PHP_INT_MAX );
		$this->record_sending = function ( $send, $expire, $expiration, $user_id ) {
			$this->sending[] = array( $user_id, $send );
			return false;
		};
		$this->record_sending_last();
		add_action(
			'set_auth_cookie',
			function ( $cookie, $expire, $expiration, $user_id ) {
				$this->cookies[] = array( $user_id, $cookie );
			},
			10,
			4
		);
		add_action(
			'set_logged_in_cookie',
			function ( $cookie, $expire, $expiration, $user_id ) {
				$this->cookies[] = array( $user_id, $cookie );
				$this->steps[]   = 'cookie';
			},
			10,
			4
		);
		add_action(
			'clear_auth_cookie',
			function () {
				$this->steps[] = 'clear cookies';
			}
		);
		add_action(
			'wp_login',
			function ( $user_login, $user ) {
				$this->logins[] = array( $user_login, $user );
				$this->steps[]  = 'wp_login as ' . get_current_user_id() . ( $this->success_is_set() ? ', success' : '' );
			},
			10,
			2
		);
		add_filter(
			'wp_die_handler',
			function () {
				return function ( $message, $title, $args ) {
					$this->refusals[] = array( $message, $args );
				};
			}
		);
	}

	public function tearDown(): void {
		unset( $_SERVER['REQUEST_METHOD'], $_GET['token'], $_POST['verify'], $_POST['user_input'], $_POST['_wpnonce_verify'] );
		wp_set_current_user( 0 );
		// An exception thrown by a callback leaves core's record of the running hook behind.
		$GLOBALS['wp_current_filter'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		parent::tearDown();
	}

	private function create_user( string $login, string $role ): int {
		return (int) wp_insert_user(
			array(
				'user_login'          => $login,
				'user_pass'           => 'pw',
				'user_email'          => $login . '@example.org',
				'user_activation_key' => 'a key',
				'role'                => $role,
			)
		);
	}

	private function success_is_set(): bool {
		return false !== get_transient( Config::PREFIX . "_success_{$this->user_id}" );
	}

	/**
	 * Enter the correct code for the first user.
	 *
	 * @param ?callable $run_check Replaces each check that is not a wp_authenticate_user callback.
	 * @param ?callable $load_user Replaces loading the user.
	 */
	private function submit_code( ?callable $run_check = null, ?callable $load_user = null ): void {
		$validation = $this->createStub( Validation_Service::class );
		$validation->method( 'is_leaked_password' )->willReturn( true );
		$steps =& $this->steps;

		$this->sut = new class( $this->createStub( Email_Service::class ), $validation, $steps, $run_check, $load_user ) extends Password_Detection {
			/** @var string[] */
			private $steps;
			/** @var ?callable */
			private $run_check;
			/** @var ?callable */
			private $load_user;

			public function __construct( Email_Service $email, Validation_Service $validation, array &$steps, ?callable $run_check, ?callable $load_user ) {
				parent::__construct( $email, $validation );
				$this->steps     =& $steps;
				$this->run_check = $run_check;
				$this->load_user = $load_user;
			}

			protected function load_user( int $user_id ) {
				return $this->load_user ? ( $this->load_user )( $user_id ) : parent::load_user( $user_id );
			}

			protected function run_login_check( callable $check, \WP_User $user ) {
				return $this->run_check ? ( $this->run_check )( $check, $user ) : parent::run_login_check( $check, $user );
			}

			protected function acquire_attempt_lock( int $user_id ): bool {
				$this->steps[] = 'lock ' . $user_id;
				return true;
			}

			protected function release_attempt_lock( int $user_id ): void {
				$this->steps[] = 'unlock ' . $user_id;
			}

			/**
			 * End the request, as the real method does.
			 *
			 * @param string $redirect_location The redirect location.
			 * @return never
			 * @throws \LengthException Always.
			 */
			protected function redirect_and_exit( string $redirect_location ) {
				$this->steps[] = 'redirect';
				throw new \LengthException( esc_url_raw( $redirect_location ) );
			}

			/**
			 * Record the end of the request. Unlike the real method, this returns.
			 */
			protected function exit() {
				$this->steps[] = 'exit';
			}

			public function render_content( \WP_User $user, string $token ): void { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				$this->steps[] = 'page for ' . $user->user_login;
			}
		};
		( new Account_Protection( null, $this->sut ) )->register_password_detection_hooks();
		$this->cookie_callbacks = $this->get_cookie_callbacks();

		$this->store_code( 'my_cool_token', $this->user_id );
		set_site_transient( Config::PREFIX . "_failed_attempts_user_{$this->user_id}", 3 );
		set_site_transient( Email_Service::get_user_email_count_key( $this->user_id ), 2 );

		$this->enter_code( 'my_cool_token' );
	}

	private function store_code( string $token, int $user_id ): void {
		set_transient(
			Config::PREFIX . '_' . $token,
			array(
				'user_id'   => $user_id,
				'auth_code' => '123456',
				'requests'  => 1,
			)
		);
	}

	private function enter_code( string $token ): void {
		$_GET['token']            = $token;
		$_POST['verify']          = '1';
		$_POST['user_input']      = '123456';
		$_POST['_wpnonce_verify'] = wp_create_nonce( 'verify_action' );

		$this->sut->render_page();
	}

	private function assert_refused( string $message ): void {
		$this->assertCount( 1, $this->refusals );
		list( $page, $args ) = $this->refusals[0];
		$this->assertStringContainsString( $message, $page );
		$this->assertStringContainsString( 'code can’t be used again', $page );
		$this->assertSame( 403, $args['response'] );
		$this->assertSame( wp_login_url(), $args['link_url'] );

		$this->assertSame( array(), $this->logins );
		$this->assertFalse( $this->success_is_set() );
		$this->assertSame( 'exit', $this->steps[ count( $this->steps ) - 1 ], 'Nothing should run after the refusal.' );
		$this->assertContains( 'clear cookies', $this->steps );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertFalse( get_transient( Config::PREFIX . '_my_cool_token' ), 'The code should not work again.' );
		$this->assertSame( 3, get_site_transient( Config::PREFIX . "_failed_attempts_user_{$this->user_id}" ) );
		$this->assertSame( 2, get_site_transient( Email_Service::get_user_email_count_key( $this->user_id ) ) );
		$this->assert_cookie_callbacks_restored();
	}

	private function assert_cookie_callbacks_restored(): void {
		$this->assertSame( $this->cookie_callbacks, $this->get_cookie_callbacks() );
	}

	private function get_cookie_callbacks(): array {
		global $wp_filter;

		$found = array();
		foreach ( array( 'auth_cookie', 'send_auth_cookies' ) as $hook ) {
			$found[ $hook ] = array();
			foreach ( $wp_filter[ $hook ]->callbacks ?? array() as $priority => $callbacks ) {
				foreach ( array_keys( $callbacks ) as $id ) {
					$found[ $hook ][] = "$priority $id";
				}
			}
			sort( $found[ $hook ] );
		}
		return $found;
	}

	/**
	 * Record whether cookies may be sent, after every other callback.
	 */
	private function record_sending_last(): void {
		remove_filter( 'send_auth_cookies', $this->record_sending, PHP_INT_MAX );
		add_filter( 'send_auth_cookies', $this->record_sending, PHP_INT_MAX, 4 );
	}

	/**
	 * Return a filtered value unchanged.
	 *
	 * @param mixed $value The value.
	 * @return mixed
	 */
	public function return_value( $value ) {
		return $value;
	}

	private function add_one_shot( string $hook ): void {
		$one_shot = function ( $value ) use ( $hook, &$one_shot ) {
			remove_filter( $hook, $one_shot, 5 );
			return $value;
		};
		add_filter( $hook, $one_shot, 5 );
	}

	/**
	 * Assert that every cookie set by the checks was empty and blocked.
	 *
	 * @param array $cookies The user and value of each cookie.
	 * @param array $sending The user of each attempt to send cookies, and whether it was allowed.
	 */
	private function assert_hidden_and_blocked( array $cookies, array $sending ): void {
		$this->assertCount( 2 * count( $sending ), $cookies, 'Every attempt to send cookies should be recorded.' );
		$this->assertSame( array( '' ), array_values( array_unique( array_column( $cookies, 1 ) ) ) );
		$this->assertSame( array( false ), array_values( array_unique( array_column( $sending, 1 ), SORT_REGULAR ) ) );
	}

	/**
	 * Assert that the last cookie logs in the first user, and was allowed to be sent.
	 */
	private function assert_final_cookie_works(): void {
		$cookie = $this->cookies[ count( $this->cookies ) - 1 ];
		$this->assertSame( $this->user_id, wp_validate_auth_cookie( $cookie[1], 'logged_in' ) );
		$this->assertSame( array( $this->user_id, true ), $this->sending[ count( $this->sending ) - 1 ] );
		$this->assertCount( 1, $this->logins );
		$this->assertSame( 'first', $this->logins[0][0] );
		$this->assertSame( $this->user_id, get_current_user_id() );
	}

	public function test_force_2fa_refuses_the_login(): void {
		add_filter(
			'jetpack_active_modules',
			function () {
				return array( 'sso' );
			}
		);
		( new Force_2FA() )->plugins_loaded();

		$this->submit_code();

		$this->assertSame( array(), $this->cookies );
		$this->assert_refused( '<p>' );
		$this->assertStringContainsString( 'WordPress.com', $this->refusals[0][0] );
	}

	/**
	 * @dataProvider sso_class_data_provider
	 *
	 * @param string $class_name The class whose rule is registered.
	 */
	#[DataProvider( 'sso_class_data_provider' )]
	public function test_sso_form_rule_refuses_the_login_when_registered( string $class_name ): void {
		if ( ! class_exists( $class_name ) ) {
			class_alias( Notices::class, $class_name );
		}
		add_filter( 'authenticate', array( $class_name, 'disable_default_login_form' ), 30 );

		$this->submit_code();

		$this->assertSame( array(), $this->cookies );
		$this->assert_refused( 'A WordPress.com account is required' );
	}

	public static function sso_class_data_provider(): array {
		return array(
			'current class'                 => array( Notices::class ),
			'class of older Jetpack plugin' => array( 'Jetpack_SSO_Notices' ),
		);
	}

	public function test_only_known_registered_authenticate_callbacks_run_on_their_own_copies(): void {
		$ran = array();
		add_filter( 'authenticate', array( Notices::class, 'disable_default_login_form' ), 30 );
		add_filter(
			'authenticate',
			function ( $user ) use ( &$ran ) {
				$ran[] = 'other';
				return $user;
			}
		);

		$this->submit_code(
			function ( $check, $user ) use ( &$ran ) {
				$ran[]                  = array( $check, $user->user_login );
				$user->data->user_login = 'changed';
				return 'wp_authenticate_spam_check' === $check ? new \WP_Error( 'spam', 'Refused.' ) : $user;
			}
		);

		$this->assertSame(
			array(
				array( array( Notices::class, 'disable_default_login_form' ), 'first' ),
				array( 'wp_authenticate_spam_check', 'first' ),
			),
			$ran
		);
		$this->assert_refused( 'Refused.' );
	}

	public function test_two_factor_plugin_keeps_the_final_cookie_unsent(): void {
		require_once __DIR__ . '/fixtures/class-two-factor-core.php';
		\Two_Factor_Core::$users = array();
		add_filter( 'authenticate', array( \Two_Factor_Core::class, 'filter_authenticate' ), 31 );

		$this->submit_code();
		remove_filter( 'send_auth_cookies', $this->record_sending, PHP_INT_MAX );
		$sends = apply_filters( 'send_auth_cookies', true, 0, 0, $this->user_id, 'logged_in', '' );
		remove_filter( 'send_auth_cookies', '__return_false', PHP_INT_MAX );

		$this->assertSame( array( $this->user_id ), \Two_Factor_Core::$users );
		$this->assertFalse( $sends, 'Two Factor should be able to stop core sending the cookie, as it does in wp_signon().' );
		$this->assertCount( 1, $this->logins );
	}

	public function test_two_factor_user_refused_by_a_later_check_stays_logged_out(): void {
		require_once __DIR__ . '/fixtures/class-two-factor-core.php';
		\Two_Factor_Core::$users = array();
		add_filter( 'authenticate', array( \Two_Factor_Core::class, 'filter_authenticate' ), 31 );

		$this->submit_code(
			function ( $check, $user ) {
				return 'wp_authenticate_spam_check' === $check ? new \WP_Error( 'spam', 'Refused.' ) : call_user_func( $check, $user );
			}
		);
		remove_filter( 'send_auth_cookies', '__return_false', PHP_INT_MAX );

		$this->assertSame( array( $this->user_id ), \Two_Factor_Core::$users );
		$this->assertSame( array(), $this->cookies );
		$this->assert_refused( 'Refused.' );
	}

	public function test_code_replaced_before_the_lock_does_not_log_in(): void {
		$replaced = false;
		add_filter(
			'transient_' . Config::PREFIX . '_my_cool_token',
			function ( $value ) use ( &$replaced ) {
				if ( ! $replaced ) {
					$replaced           = true;
					$value['auth_code'] = '654321';
					set_transient( Config::PREFIX . '_my_cool_token', $value );
					$value['auth_code'] = '123456';
				}
				return $value;
			}
		);

		$this->submit_code();

		$this->assertTrue( $replaced );
		$this->assertSame( array(), $this->cookies );
		$this->assertSame( array(), $this->logins );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( '654321', get_transient( Config::PREFIX . '_my_cool_token' )['auth_code'] );
	}

	/**
	 * @dataProvider provide_codes_gone_before_the_lock
	 *
	 * @param bool $deleted Whether the code is deleted, rather than stored for another user.
	 */
	#[DataProvider( 'provide_codes_gone_before_the_lock' )]
	public function test_code_gone_before_the_lock_does_not_log_in( bool $deleted ): void {
		$other_id = $this->create_user( 'other', 'editor' );
		$changed  = false;
		add_filter(
			'transient_' . Config::PREFIX . '_my_cool_token',
			function ( $value ) use ( &$changed, $deleted, $other_id ) {
				if ( ! $changed && is_array( $value ) ) {
					$changed = true;
					if ( $deleted ) {
						delete_transient( Config::PREFIX . '_my_cool_token' );
					} else {
						set_transient( Config::PREFIX . '_my_cool_token', array( 'user_id' => $other_id ) + $value );
					}
				}
				return $value;
			}
		);

		$this->submit_code();

		$this->assertTrue( $changed );
		$this->assertSame( array(), $this->cookies );
		$this->assertSame( array(), $this->logins );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( 'auth_code_error', get_transient( Config::PREFIX . "_error_{$this->user_id}" )['code'] ?? null );
	}

	public static function provide_codes_gone_before_the_lock(): array {
		return array(
			'deleted'         => array( true ),
			'another user\'s' => array( false ),
		);
	}

	public function test_code_used_by_another_request_does_not_log_in(): void {
		add_action(
			'delete_transient_' . Config::PREFIX . '_my_cool_token',
			function ( $transient ) {
				delete_option( '_transient_' . $transient );
			}
		);

		$this->submit_code();

		$this->assertSame( array(), $this->cookies );
		$this->assertSame( array(), $this->logins );
		$this->assertSame( array(), $this->refusals );
		$this->assertFalse( $this->success_is_set() );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( 3, get_site_transient( Config::PREFIX . "_failed_attempts_user_{$this->user_id}" ) );
	}

	public function test_exception_on_wp_login_clears_the_cookie_and_shows_the_refusal(): void {
		add_action(
			'wp_login',
			/**
			 * @return never
			 * @throws \DomainException Always.
			 */
			function () {
				wp_set_current_user( $this->user_id );
				throw new \DomainException( 'Original.' );
			},
			20
		);

		$reported = array();
		add_filter( 'wp_trigger_error_trigger_error', '__return_false' );
		add_action(
			'wp_trigger_error_always_run',
			function ( $function_name, $message ) use ( &$reported ) {
				$reported[] = $message;
			},
			10,
			2
		);

		$this->submit_code();

		$this->assertSame( array(), \WP_Session_Tokens::get_instance( $this->user_id )->get_all(), 'The new session should end.' );
		$this->assertCount( 1, $reported );
		$this->assertStringContainsString( 'DomainException: Original.', implode( "\n", $reported ) );
		$this->assertCount( 1, $this->refusals );
		$this->assertStringContainsString( 'Your login could not be completed.', $this->refusals[0][0] );
		$this->assertSame( array( 'cookie', 'wp_login as 0', 'clear cookies', 'exit' ), array_slice( $this->steps, -4 ) );
		$this->assertFalse( $this->success_is_set() );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( 3, get_site_transient( Config::PREFIX . "_failed_attempts_user_{$this->user_id}" ) );
		$this->assertSame( 2, get_site_transient( Email_Service::get_user_email_count_key( $this->user_id ) ) );
	}

	public function test_spam_check_does_not_run_when_it_is_not_registered(): void {
		remove_filter( 'authenticate', 'wp_authenticate_spam_check', 99 );

		$this->submit_code(
			function () {
				return new \WP_Error( 'spam', 'Refused.' );
			}
		);

		$this->assertSame( array(), $this->refusals );
		$this->assertCount( 1, $this->logins );
	}

	/**
	 * @dataProvider unexpected_result_data_provider
	 *
	 * @param callable $get_result Gets the result from the user and the other user's ID.
	 */
	#[DataProvider( 'unexpected_result_data_provider' )]
	public function test_unexpected_results_refuse_the_login( callable $get_result ): void {
		add_filter(
			'wp_authenticate_user',
			function ( $user ) use ( $get_result ) {
				return $get_result( $user, $this->other_id );
			},
			9999
		);

		$this->submit_code();

		$this->assertSame( array(), $this->cookies );
		$this->assert_refused( 'Your login could not be completed.' );
	}

	public static function unexpected_result_data_provider(): array {
		return array(
			'null'                    => array( '__return_null' ),
			'false'                   => array( '__return_false' ),
			'true'                    => array( '__return_true' ),
			'error with no message'   => array(
				function () {
					return new \WP_Error();
				},
			),
			'plain object'            => array(
				function ( $user ) {
					return (object) array( 'ID' => $user->ID );
				},
			),
			'another user'            => array(
				function ( $user, $other_id ) {
					return get_userdata( $other_id );
				},
			),
			'ID changed in place'     => array(
				function ( $user, $other_id ) {
					$user->ID = $other_id;
					return $user;
				},
			),
			'ID followed by a letter' => array(
				function ( $user ) {
					$user->ID .= 'a';
					return $user;
				},
			),
		);
	}

	public function test_login_is_refused_when_the_user_is_deleted_during_the_checks(): void {
		$deleted = false;
		add_filter(
			'wp_authenticate_user',
			function ( $user ) use ( &$deleted ) {
				$deleted = true;
				return $user;
			}
		);

		$this->submit_code(
			null,
			function ( $user_id ) use ( &$deleted ) {
				return $deleted ? false : get_userdata( $user_id );
			}
		);

		$this->assertSame( array(), $this->cookies );
		$this->assert_refused( 'Your login could not be completed.' );
	}

	public function test_login_finishes_in_order_as_the_original_user(): void {
		$password = null;
		$remember = null;
		add_filter(
			'wp_authenticate_user',
			function ( $user, $given_password ) use ( &$password ) {
				$password               = $given_password;
				$this->steps[]          = 'check';
				$user->data->user_login = 'changed';
				$user->data->user_email = 'changed@example.org';
				wp_set_current_user( $this->other_id );
				return $user;
			},
			20,
			2
		);
		add_filter(
			'auth_cookie_expiration',
			function ( $length, $user_id, $value ) use ( &$remember ) {
				$remember = $value;
				return $length;
			},
			10,
			3
		);

		$login_data = array();
		add_action(
			'wp_login',
			function ( $user_login, $user ) use ( &$login_data ) {
				$login_data = array( $user->user_login, $user->user_email, $user->user_activation_key );
				// The page shown next should still be for the original user.
				$user->data->user_login = 'changed';
			},
			20,
			2
		);

		$this->submit_code();

		$this->assertSame( '', $password );
		$this->assertTrue( $remember );
		$this->assertSame(
			array( 'lock ' . $this->user_id, 'unlock ' . $this->user_id, 'check', 'cookie', 'wp_login as 0', 'page for first' ),
			$this->steps
		);
		$this->assert_final_cookie_works();
		$this->assertSame( $this->user_id, $this->logins[0][1]->ID );
		$this->assertSame( array( 'first', 'first@example.org', '' ), $login_data );
		clean_user_cache( $this->user_id );
		$this->assertSame( '', get_userdata( $this->user_id )->user_activation_key );
		$this->assertTrue( $this->success_is_set() );
		$this->assertFalse( get_site_transient( Config::PREFIX . "_failed_attempts_user_{$this->user_id}" ) );
		$this->assertFalse( get_site_transient( Email_Service::get_user_email_count_key( $this->user_id ) ) );
		$this->assert_cookie_callbacks_restored();
	}

	public function test_refusal_keeps_the_activation_key_and_shows_every_filtered_message(): void {
		$failed = 0;
		add_action(
			'wp_login_failed',
			function () use ( &$failed ) {
				++$failed;
			}
		);
		add_filter( 'login_errors', '__return_empty_string' );
		add_filter(
			'wp_authenticate_user',
			function () {
				$error = new \WP_Error( 'one', '<strong>First</strong><iframe src="https://example.org/"></iframe>' );
				$error->add( 'one', 'Second' );
				$error->add( 'two', '<a href="https://example.org/" autofocus>Third</a>' );
				// @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal -- Messages from other code may not be text.
				$error->add( 'three', array( 'not text' ) );
				return $error;
			},
			20
		);

		$this->submit_code();

		$this->assert_refused( '<strong>First</strong>' );
		$page = $this->refusals[0][0];
		$this->assertStringContainsString( 'Second', $page );
		$this->assertStringContainsString( '<a href="https://example.org/">Third</a>', $page );
		$this->assertStringNotContainsString( '<iframe', $page );
		$this->assertSame( 0, $failed );
		clean_user_cache( $this->user_id );
		$this->assertSame( 'a key', get_userdata( $this->user_id )->user_activation_key );
	}

	public function test_checks_do_not_start_another_email_step(): void {
		add_filter( 'check_password', '__return_true' );

		$this->submit_code();

		$this->assertNotContains( 'redirect', $this->steps );
		$this->assertCount( 1, $this->logins );
	}

	public function test_empty_password_is_still_checked_outside_the_code_page(): void {
		add_filter( 'check_password', '__return_true' );
		$validation = $this->createMock( Validation_Service::class );
		$validation->expects( $this->once() )->method( 'is_leaked_password' )->with( '' )->willReturn( false );
		$user = get_userdata( $this->user_id );

		$this->assertSame( $user, ( new Password_Detection( null, $validation ) )->login_form_password_detection( $user, '' ) );
	}

	/**
	 * @dataProvider cookie_data_provider
	 *
	 * @param string $cookies How the cookies are set.
	 * @param string $outcome What the check does next.
	 */
	#[DataProvider( 'cookie_data_provider' )]
	public function test_checks_cannot_send_core_login_cookies( string $cookies, string $outcome = 'refuse' ): void {
		$earlier = array();
		foreach ( array( $this->user_id, $this->other_id ) as $user_id ) {
			$earlier[ $user_id ] = \WP_Session_Tokens::get_instance( $user_id )->create( time() + HOUR_IN_SECONDS );
		}
		$during    = array( array(), array() );
		$exception = 'error' === $outcome ? new \Error( 'Original.' ) : new \DomainException( 'Original.' );
		add_filter(
			'wp_authenticate_user',
			function ( $user, $password ) use ( $cookies, $outcome, $earlier, $exception, &$during ) {
				if ( '' !== $password ) {
					return $user;
				}
				$this->record_sending_last();
				$this->set_cookies( $cookies, $earlier[ $this->user_id ] );
				$during = array( $this->cookies, $this->sending );
				wp_set_current_user( $this->other_id );
				if ( 'throw' === $outcome || 'error' === $outcome ) {
					throw $exception;
				}
				return 'approve' === $outcome ? $user : new \WP_Error( 'refused', 'Refused.' );
			},
			20,
			2
		);

		$this->submit_code();

		$this->assert_hidden_and_blocked( $during[0], $during[1] );
		if ( 'approve' === $outcome ) {
			$this->assert_final_cookie_works();
			$this->assertNotContains( 'clear cookies', $this->steps );
		} else {
			$this->assert_refused( 'refuse' === $outcome ? 'Refused.' : 'Your login could not be completed.' );
		}
		if ( 'approve' !== $outcome ) {
			$this->assertSame( array( 0, true ), $this->sending[ count( $this->sending ) - 1 ], 'Clearing the cookies should be allowed.' );
		}
		$this->assert_cookie_callbacks_restored();
		foreach ( $earlier as $user_id => $token ) {
			$this->assertTrue( \WP_Session_Tokens::get_instance( $user_id )->verify( $token ), 'Earlier sessions should remain.' );
		}
	}

	public static function cookie_data_provider(): array {
		return array(
			'two users, then a refusal'        => array( 'two users' ),
			'two users, then an exception'     => array( 'two users', 'throw' ),
			'two users, then an Error'         => array( 'two users', 'error' ),
			'two users, then an approval'      => array( 'two users', 'approve' ),
			'an earlier token'                 => array( 'earlier token' ),
			'another login'                    => array( 'wp_signon' ),
			'callbacks that remove themselves' => array( 'one-shot' ),
		);
	}

	/**
	 * Set login cookies during the checks.
	 *
	 * @param string $type          How to set them.
	 * @param string $earlier_token A token the first user already had.
	 */
	private function set_cookies( string $type, string $earlier_token ): void {
		if ( 'earlier token' === $type ) {
			wp_set_auth_cookie( $this->user_id, false, '', $earlier_token );
			return;
		}
		if ( 'wp_signon' === $type ) {
			add_filter( 'jetpack_account_protection_user_requires_protection', '__return_false' );
			$user = wp_signon(
				array(
					'user_login'    => 'second',
					'user_password' => 'pw',
					'remember'      => true,
				),
				false
			);
			$this->assertInstanceOf( \WP_User::class, $user );
			$this->logins = array();
			return;
		}
		if ( 'one-shot' === $type ) {
			foreach ( array( 'auth_cookie', 'send_auth_cookies' ) as $hook ) {
				add_filter( $hook, array( $this, 'return_value' ), 1 );
				$this->add_one_shot( $hook );
			}
			wp_set_auth_cookie( $this->user_id );
			remove_filter( 'auth_cookie', array( $this, 'return_value' ), 1 );
			remove_filter( 'send_auth_cookies', array( $this, 'return_value' ), 1 );
			return;
		}
		wp_set_auth_cookie( $this->user_id );
		wp_set_auth_cookie( $this->other_id, true );
	}

	public function test_nested_code_entry_keeps_the_outer_checks_protected(): void {
		// Each check would start the email step again if the nested checks turned off the empty password rule.
		add_filter( 'check_password', '__return_true' );
		$during = array( array(), array() );
		$nested = false;
		add_filter(
			'wp_authenticate_user',
			function ( $user ) use ( &$during, &$nested ) {
				if ( ! $nested ) {
					$nested = true;
					$this->record_sending_last();
					$this->store_code( 'nested', $this->other_id );
					$this->enter_code( 'nested' );
					$this->assertContains( 'page for second', $this->steps );
					wp_set_current_user( 0 );
					$this->logins = array();
					wp_set_auth_cookie( $this->user_id );
					$during = array( $this->cookies, $this->sending );
				}
				return $user;
			},
			5
		);

		$this->submit_code();

		$this->assert_hidden_and_blocked( $during[0], $during[1] );
		$this->assertNotContains( 'redirect', $this->steps );
		$this->assert_final_cookie_works();
		$this->assert_cookie_callbacks_restored();
	}

	public function test_cookie_filters_do_not_skip_other_callbacks(): void {
		$ran = array();
		add_filter(
			'wp_authenticate_user',
			function ( $user ) use ( &$ran ) {
				$records = array();
				foreach ( array( 'auth_cookie', 'send_auth_cookies' ) as $hook ) {
					// Core runs the callback after one that removes itself, when that one was first.
					$this->add_one_shot( $hook );
					$records[ $hook ] = function ( $value ) use ( &$ran, $hook ) {
						$ran[] = $hook;
						return $value;
					};
					add_filter( $hook, $records[ $hook ], 20 );
				}
				wp_generate_auth_cookie( $this->user_id, time() + HOUR_IN_SECONDS, 'auth', 'token' );
				wp_clear_auth_cookie();
				foreach ( $records as $hook => $record ) {
					remove_filter( $hook, $record, 20 );
				}
				return $user;
			},
			20
		);

		$this->submit_code();

		$this->assertSame( array( 'auth_cookie', 'send_auth_cookies' ), $ran );
		$this->assert_cookie_callbacks_restored();
	}

	/**
	 * @dataProvider cookie_hook_data_provider
	 *
	 * @param string $hook The hook whose filters can't be added.
	 */
	#[DataProvider( 'cookie_hook_data_provider' )]
	public function test_checks_do_not_run_when_a_cookie_filter_cannot_be_added( string $hook ): void {
		$ran = false;
		add_filter(
			'wp_authenticate_user',
			function ( $user ) use ( &$ran ) {
				$ran = true;
				return $user;
			}
		);
		$this->break_hook( $hook, 'add_filter' );

		$this->submit_code();

		$this->assertFalse( $ran );
		$this->assertSame( array(), $this->cookies );
		$this->assert_refused( 'Your login could not be completed.' );
	}

	/**
	 * @dataProvider cookie_hook_data_provider
	 *
	 * @param string $hook The hook whose filters can't be removed.
	 */
	#[DataProvider( 'cookie_hook_data_provider' )]
	public function test_final_cookie_works_when_a_cookie_filter_cannot_be_removed( string $hook ): void {
		add_filter(
			'wp_authenticate_user',
			function ( $user ) use ( $hook ) {
				$this->record_sending_last();
				$this->break_hook( $hook, 'remove_filter' );
				return $user;
			},
			20
		);

		$this->submit_code();

		$this->assert_final_cookie_works();
		$other = 'auth_cookie' === $hook ? 'send_auth_cookies' : 'auth_cookie';
		$this->assertSame( $this->cookie_callbacks[ $other ], $this->get_cookie_callbacks()[ $other ] );
	}

	public static function cookie_hook_data_provider(): array {
		return array(
			'auth_cookie'       => array( 'auth_cookie' ),
			'send_auth_cookies' => array( 'send_auth_cookies' ),
		);
	}

	/**
	 * Make one method of a hook throw.
	 *
	 * @param string $hook   The hook.
	 * @param string $method The method.
	 */
	private function break_hook( string $hook, string $method ): void {
		// WP_Hook is final, so this passes everything else on to the real one.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_filter'][ $hook ] = new class( $GLOBALS['wp_filter'][ $hook ], $method ) {
			/** @var \WP_Hook */
			private $hook;
			/** @var string */
			private $method;

			public function __construct( \WP_Hook $hook, string $method ) {
				$this->hook   = $hook;
				$this->method = $method;
			}

			public function __call( string $name, array $args ) {
				if ( $name === $this->method ) {
					throw new \RuntimeException( "$name failed" );
				}
				return $this->hook->$name( ...$args );
			}

			public function __get( string $name ) {
				return $this->hook->$name;
			}

			public function __isset( string $name ): bool {
				return isset( $this->hook->$name );
			}
		};
	}

	/**
	 * @dataProvider cleanup_data_provider
	 *
	 * @param bool $throws Whether the check throws, rather than refusing.
	 */
	#[DataProvider( 'cleanup_data_provider' )]
	public function test_cleanup_runs_as_the_previous_user_and_ends_in_a_refusal( bool $throws ): void {
		$exception  = new \DomainException( 'Original.' );
		$cleared_as = array();
		add_filter(
			'wp_authenticate_user',
			function () use ( $throws, $exception ) {
				wp_set_current_user( $this->user_id );
				if ( $throws ) {
					throw $exception;
				}
				return new \WP_Error( 'refused', 'Refused.' );
			},
			20
		);
		add_action(
			'clear_auth_cookie',
			function () use ( &$cleared_as ) {
				$cleared_as[] = get_current_user_id();
				wp_set_current_user( $this->other_id );
				if ( doing_action( 'clear_auth_cookie' ) ) {
					throw new \RuntimeException( 'Cleanup.' );
				}
			},
			20
		);

		$this->submit_code();

		// After an exception, the cookies are cleared again outside the checks.
		$this->assertSame( $throws ? array( 0, 0 ) : array( 0 ), $cleared_as );
		$this->assertSame( 0, get_current_user_id() );
		$this->assert_refused( $throws ? 'Your login could not be completed.' : 'Refused.' );
	}

	public static function cleanup_data_provider(): array {
		return array(
			'refusal'   => array( false ),
			'exception' => array( true ),
		);
	}

	/**
	 * @dataProvider second_entry_data_provider
	 *
	 * @param bool $refuse Whether the check refuses.
	 */
	#[DataProvider( 'second_entry_data_provider' )]
	public function test_code_cannot_be_entered_again( bool $refuse ): void {
		add_filter(
			'wp_authenticate_user',
			function ( $user ) use ( $refuse ) {
				return $refuse ? new \WP_Error( 'refused', 'Refused.' ) : $user;
			},
			20
		);
		$this->submit_code();
		wp_set_current_user( 0 );
		$cookies = $this->cookies;

		$redirect = '';
		try {
			$this->enter_code( 'my_cool_token' );
		} catch ( \LengthException $e ) {
			$redirect = $e->getMessage();
		}

		$this->assertSame( wp_login_url(), $redirect );
		$this->assertSame( $cookies, $this->cookies );
	}

	public static function second_entry_data_provider(): array {
		return array(
			'after a refusal' => array( true ),
			'after a login'   => array( false ),
		);
	}
}
