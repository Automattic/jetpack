<?php

namespace Automattic\Jetpack\Account_Protection;

use WorDBless\BaseTestCase;

/**
 * Tests for logging in again through wp_signon() after a correct verification code.
 */
class Password_Detection_Verified_Login_Test extends BaseTestCase {
	/**
	 * The object whose hooks are registered.
	 *
	 * @var Password_Detection
	 */
	private $sut;

	/**
	 * How many codes were emailed.
	 *
	 * @var int
	 */
	private $emails = 0;

	/**
	 * The value and expiry of each verified login cookie set.
	 *
	 * @var array
	 */
	private $cookies = array();

	/**
	 * The users passed to wp_login.
	 *
	 * @var string[]
	 */
	private $logins = array();

	/**
	 * The user whose password is leaked.
	 *
	 * @var int
	 */
	private $user_id;

	public function setUp(): void {
		parent::setUp();

		$this->user_id = $this->create_user( 'first' );
		add_filter( 'send_auth_cookies', '__return_false' );
		add_action(
			'wp_login',
			function ( $user_login ) {
				$this->logins[] = $user_login;
			}
		);

		$email = $this->createStub( Email_Service::class );
		$email->method( 'generate_auth_code' )->willReturn( '123456' );
		$email->method( 'api_send_auth_email' )->willReturnCallback(
			function () {
				++$this->emails;
				return true;
			}
		);
		$validation = $this->createStub( Validation_Service::class );
		$validation->method( 'is_leaked_password' )->willReturn( true );
		$cookies =& $this->cookies;

		$this->sut = new class( $email, $validation, $cookies ) extends Password_Detection {
			/** @var array */
			private $cookies;

			public function __construct( Email_Service $email, Validation_Service $validation, array &$cookies ) {
				parent::__construct( $email, $validation );
				$this->cookies =& $cookies;
			}

			protected function set_verified_login_cookie( string $value, int $expires ): void {
				$this->cookies[] = array( $value, $expires );
			}

			protected function acquire_attempt_lock( int $user_id ): bool { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return true;
			}

			protected function release_attempt_lock( int $user_id ): void {} // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable

			/**
			 * End the request, as the real method does.
			 *
			 * @param string $redirect_location The redirect location.
			 * @return never
			 * @throws \LengthException Always.
			 */
			protected function redirect_and_exit( string $redirect_location ) {
				throw new \LengthException( $redirect_location );
			}

			public function render_content( \WP_User $user, string $token ): void {} // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		};
		( new Account_Protection( null, $this->sut ) )->register_password_detection_hooks();
	}

	public function tearDown(): void {
		unset( $_COOKIE[ Config::PASSWORD_DETECTION_VERIFIED_LOGIN_COOKIE ], $_REQUEST['redirect_to'], $_REQUEST['interim-login'], $_GET['token'], $_GET['account-protection'], $_POST['verify'], $_POST['user_input'], $_POST['_wpnonce_verify'] );
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	private function create_user( string $login ): int {
		return (int) wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => 'pw',
				'user_email' => $login . '@example.org',
				'role'       => 'editor',
			)
		);
	}

	/**
	 * Log in through wp_signon().
	 *
	 * @param string $login    The login name.
	 * @param string $password The password.
	 * @return \WP_User|\WP_Error|string The result, or where the login was redirected.
	 */
	private function log_in( string $login, string $password = 'pw' ) {
		try {
			return wp_signon(
				array(
					'user_login'    => $login,
					'user_password' => $password,
				)
			);
		} catch ( \LengthException $e ) {
			return $e->getMessage();
		}
	}

	/**
	 * Log in, enter the emailed code, and keep the cookie it sets, as the browser would.
	 *
	 * @param string  $login    The login name.
	 * @param ?string $expected Where the correct code should send the user.
	 */
	private function verify( string $login, ?string $expected = null ): void {
		$code_page = $this->log_in( $login );
		$this->assertIsString( $code_page );
		parse_str( (string) wp_parse_url( $code_page, PHP_URL_QUERY ), $query );

		$_GET['token']            = $query['token'];
		$_POST['verify']          = '1';
		$_POST['user_input']      = '123456';
		$_POST['_wpnonce_verify'] = wp_create_nonce( 'verify_action' );
		try {
			$this->sut->render_page();
			$this->fail( 'A correct code should redirect.' );
		} catch ( \LengthException $e ) {
			$this->assertSame( $expected ?? add_query_arg( 'account-protection', 'verified', wp_login_url() ), $e->getMessage() );
		}
		unset( $_GET['token'], $_POST['verify'], $_POST['user_input'], $_POST['_wpnonce_verify'] );

		$_COOKIE[ Config::PASSWORD_DETECTION_VERIFIED_LOGIN_COOKIE ] = $this->cookies[ count( $this->cookies ) - 1 ][0];
	}

	public function test_logging_in_again_after_a_correct_code_runs_the_whole_login(): void {
		set_site_transient( Config::PREFIX . "_failed_attempts_user_{$this->user_id}", 3 );
		set_site_transient( Email_Service::get_user_email_count_key( $this->user_id ), 2 );
		$this->verify( 'first' );

		$this->assertSame( array(), $this->logins, 'The code alone should not log the user in.' );

		$user = $this->log_in( 'first' );

		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertSame( array( 'first' ), $this->logins );
		$this->assertSame( 1, $this->emails, 'The leaked password should not start another code step.' );
		$this->assertFalse( get_transient( Config::PREFIX . "_verified_login_{$this->user_id}" ), 'The verified code should be used up.' );
		$this->assertSame( array( '', true ), array( end( $this->cookies )[0], end( $this->cookies )[1] < time() ), 'The cookie should be cleared.' );
		$this->assertFalse( get_site_transient( Config::PREFIX . "_failed_attempts_user_{$this->user_id}" ) );
		$this->assertFalse( get_site_transient( Email_Service::get_user_email_count_key( $this->user_id ) ) );

		wp_set_current_user( 0 );
		$this->assertIsString( $this->log_in( 'first' ), 'The next login should ask for a new code.' );
		$this->assertSame( 2, $this->emails );
	}

	public function test_a_later_authenticate_check_can_refuse_without_using_up_the_code(): void {
		$this->verify( 'first' );
		$refuse = static function () {
			return new \WP_Error( 'second_factor', 'Enter your second factor.' );
		};
		add_filter( 'authenticate', $refuse, 25 );

		$result = $this->log_in( 'first' );
		remove_filter( 'authenticate', $refuse, 25 );

		$this->assertSame( 'second_factor', $result->get_error_code() );
		$this->assertSame( array(), $this->logins );
		$this->assertInstanceOf( \WP_User::class, $this->log_in( 'first' ), 'A retry with the second factor should not need another code.' );
		$this->assertSame( 1, $this->emails );
	}

	public function test_a_wrong_password_does_not_use_up_the_code(): void {
		$this->verify( 'first' );

		$this->assertSame( 'incorrect_password', $this->log_in( 'first', 'wrong' )->get_error_code() );
		$this->assertInstanceOf( \WP_User::class, $this->log_in( 'first' ) );
		$this->assertSame( 1, $this->emails );
	}

	/**
	 * @dataProvider provide_unusable_codes
	 *
	 * @param string $case Why the verified code can't be used.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_unusable_codes' )]
	public function test_login_asks_for_a_code_when_the_verified_one_cannot_be_used( string $case ): void {
		$login = 'first';
		$this->verify( 'first' );
		switch ( $case ) {
			case 'another user':
				$this->create_user( 'second' );
				$login = 'second';
				break;
			case 'expired':
				$key               = Config::PREFIX . "_verified_login_{$this->user_id}";
				$marker            = get_transient( $key );
				$marker['expires'] = time() - 1;
				set_transient( $key, $marker );
				break;
			case 'another browser':
				unset( $_COOKIE[ Config::PASSWORD_DETECTION_VERIFIED_LOGIN_COOKIE ] );
				break;
			case 'wrong cookie':
				$_COOKIE[ Config::PASSWORD_DETECTION_VERIFIED_LOGIN_COOKIE ] = 'not the token';
				break;
		}

		$this->assertIsString( $this->log_in( $login ) );
		$this->assertSame( 2, $this->emails );
		$this->assertSame( array(), $this->logins );
	}

	public static function provide_unusable_codes(): array {
		return array(
			'another user'    => array( 'another user' ),
			'expired'         => array( 'expired' ),
			'another browser' => array( 'another browser' ),
			'wrong cookie'    => array( 'wrong cookie' ),
		);
	}

	public function test_verified_login_cookie_name_is_one_page_caches_pass_through(): void {
		$this->assertMatchesRegularExpression( '/^wordpress_[A-Za-z0-9_]*$/', Config::PASSWORD_DETECTION_VERIFIED_LOGIN_COOKIE );
	}

	public function test_correct_code_returns_to_where_the_first_login_was_going(): void {
		$_REQUEST['redirect_to']   = 'http://example.org/wp-admin/post.php?post=1';
		$_REQUEST['interim-login'] = '1';
		$this->log_in( 'first' );
		// A later login for the same user, perhaps from another browser, must not change where this one goes.
		$_REQUEST['redirect_to'] = 'http://example.org/wp-admin/users.php';
		unset( $_REQUEST['interim-login'] );

		$this->verify( 'first', 'http://example.org/wp-login.php?redirect_to=http%3A%2F%2Fexample.org%2Fwp-admin%2Fpost.php%3Fpost%3D1&account-protection=verified&interim-login=1' );
	}

	public function test_external_redirect_is_not_carried_through_the_code(): void {
		$_REQUEST['redirect_to'] = 'https://elsewhere.example/';

		$this->verify( 'first' );
	}

	public function test_login_page_asks_to_log_in_again_only_after_a_code(): void {
		$this->assertSame( array(), apply_filters( 'wp_login_errors', new \WP_Error() )->get_error_codes() );

		$_GET['account-protection'] = 'verified';
		$errors                     = apply_filters( 'wp_login_errors', new \WP_Error( 'expired', 'Your session has expired.', 'message' ) );

		$this->assertSame( array( 'jetpack_account_protection_verified' ), $errors->get_error_codes() );
		$this->assertSame( 'message', $errors->get_error_data( 'jetpack_account_protection_verified' ) );
	}
}
