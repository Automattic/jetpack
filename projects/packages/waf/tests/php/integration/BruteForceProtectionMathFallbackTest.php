<?php
/**
 * Tests for the Brute Force Protection standalone math page.
 *
 * @package automattic/jetpack-waf
 */

use Automattic\Jetpack\Waf\Brute_Force_Protection\Brute_Force_Protection_Math_Authenticate;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Brute Force Protection math fallback test case.
 */
class BruteForceProtectionMathFallbackTest extends WorDBless\BaseTestCase {
	/**
	 * Set up each test.
	 */
	public function setUp(): void {
		parent::setUp();

		add_filter( 'wp_die_handler', array( $this, 'throw_on_wp_die' ) );
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		$_POST    = array();
		$_REQUEST = array();

		parent::tearDown();
	}

	/**
	 * Verify the math page returns the login form's fields, but never the password or core's log field.
	 *
	 * @dataProvider username_source_data_provider
	 *
	 * @param string $username_field Field the username arrives in.
	 */
	#[DataProvider( 'username_source_data_provider' )]
	public function test_math_page_carries_login_fields_but_not_the_password( $username_field ) {
		$_POST[ $username_field ]  = 'devin"wp';
		$_POST['pwd']              = 'correct horse battery';
		$_POST['rememberme']       = 'forever';
		$_REQUEST['redirect_to']   = 'https://example.com/wp-admin/post.php?post=1&action=edit';
		$_REQUEST['interim-login'] = '1';

		$page = $this->math_page( array( Brute_Force_Protection_Math_Authenticate::class, 'generate_math_page' ) );

		$this->assertStringContainsString( 'name="' . Brute_Force_Protection_Math_Authenticate::USER_LOGIN_FIELD . '" value="devin&quot;wp"', $page );
		$this->assertStringContainsString( 'name="redirect_to" value="https://example.com/wp-admin/post.php?post=1&amp;action=edit"', $page );
		$this->assertStringContainsString( 'name="rememberme" value="forever"', $page );
		$this->assertStringContainsString( 'name="interim-login" value="1"', $page );
		$this->assertStringNotContainsString( 'name="log"', $page );
		$this->assertStringNotContainsString( 'correct horse battery', $page );
	}

	/**
	 * Where the username arrives: the original login POST, or a math page answered wrongly.
	 *
	 * @return array
	 */
	public static function username_source_data_provider(): array {
		return array(
			'login form'        => array( 'log' ),
			'wrong math answer' => array( Brute_Force_Protection_Math_Authenticate::USER_LOGIN_FIELD ),
		);
	}

	/**
	 * Accept a correct inline answer after nine minutes.
	 */
	public function test_inline_answer_is_accepted_after_nine_minutes() {
		$_POST['log']                    = 'example-user';
		$_POST['jetpack_protect_num']    = '7';
		$_POST['jetpack_protect_answer'] = $this->signed_answer( 9 );

		$this->assertTrue( Brute_Force_Protection_Math_Authenticate::math_authenticate() );
	}

	/**
	 * Offer another challenge with the username after a late or wrong inline answer.
	 *
	 * @dataProvider inline_retry_data_provider
	 * @param int    $age Age of the challenge in minutes.
	 * @param string $answer Submitted answer.
	 */
	#[DataProvider( 'inline_retry_data_provider' )]
	public function test_inline_retry_keeps_username_without_password( $age, $answer ) {
		$_POST['log']                    = 'example-user';
		$_POST['pwd']                    = 'test-password';
		$_POST['jetpack_protect_num']    = $answer;
		$_POST['jetpack_protect_answer'] = $this->signed_answer( $age );

		$page = $this->math_page( array( Brute_Force_Protection_Math_Authenticate::class, 'math_authenticate' ) );

		$this->assertStringContainsString( 'That answer was incorrect or expired. Please try this new problem.', $page );
		$this->assertStringContainsString( 'name="jetpack_protect_num" value=""', $page );
		$this->assertStringContainsString( 'name="' . Brute_Force_Protection_Math_Authenticate::USER_LOGIN_FIELD . '" value="example-user"', $page );
		$this->assertStringNotContainsString( 'name="pwd"', $page );
		$this->assertStringNotContainsString( 'test-password', $page );
	}

	/**
	 * Inline answers that require a retry.
	 *
	 * @return array
	 */
	public static function inline_retry_data_provider(): array {
		return array(
			'expired correct answer' => array( 12, '7' ),
			'fresh wrong answer'     => array( 0, '8' ),
		);
	}

	/**
	 * Sign the test answer as if the form had been rendered earlier.
	 *
	 * @param int $age Age of the challenge in minutes.
	 * @return string
	 */
	private function signed_answer( $age ) {
		$window = ceil( ( time() - $age * MINUTE_IN_SECONDS ) / ( 2 * MINUTE_IN_SECONDS ) );
		$salt   = get_site_option( 'jetpack_protect_key' ) . '|' . get_site_option( 'admin_email' ) . '|';

		return hash_hmac( 'sha1', '7', $salt . $window );
	}

	/**
	 * Verify only the empty-fields errors after the math page become a prompt, prefilling a carried username.
	 *
	 * @dataProvider login_errors_data_provider
	 *
	 * @param string[]    $codes          Error codes on the login page.
	 * @param string      $carried_login  Username carried by the math page.
	 * @param string|null $expected_text  Expected prompt text, or null to leave the errors alone.
	 */
	#[DataProvider( 'login_errors_data_provider' )]
	public function test_prompt_for_password_after_math_page( $codes, $carried_login, $expected_text ) {
		$_POST[ Brute_Force_Protection_Math_Authenticate::USER_LOGIN_FIELD ] = $carried_login;
		$errors = new WP_Error();
		foreach ( $codes as $code ) {
			$errors->add( $code, $code );
		}

		$result = Brute_Force_Protection_Math_Authenticate::prompt_for_password( $errors );

		if ( null === $expected_text ) {
			$this->assertSame( $errors, $result );
			$this->assertArrayNotHasKey( 'log', $_POST );
			return;
		}
		$this->assertSame( array( 'empty_password' ), $result->get_error_codes() );
		$this->assertSame( 'message', $result->get_error_data( 'empty_password' ) );
		$this->assertStringContainsString( $expected_text, $result->get_error_message() );
		$this->assertSame( '' === $carried_login ? null : $carried_login, $_POST['log'] ?? null );
	}

	/**
	 * Login errors and carried usernames, with the expected prompt.
	 *
	 * @return array
	 */
	public static function login_errors_data_provider(): array {
		return array(
			'username carried' => array( array( 'empty_username', 'empty_password' ), 'devin', 'Enter your password' ),
			'no username'      => array( array( 'empty_username', 'empty_password' ), '', 'Please log in again' ),
			'wrong password'   => array( array( 'incorrect_password' ), 'devin', null ),
		);
	}

	/**
	 * Capture the standalone math page.
	 *
	 * @param callable $render_page Function expected to render the page.
	 * @return string
	 */
	private function math_page( $render_page ) {
		try {
			$render_page();
		} catch ( RuntimeException $page ) {
			return $page->getMessage();
		}

		$this->fail( 'Expected a standalone math page.' );
	}

	/**
	 * Return a wp_die handler that throws the page for assertions.
	 *
	 * @return callable
	 */
	public function throw_on_wp_die() {
		/**
		 * Throw the page instead of terminating the test process.
		 *
		 * @param string $message The page HTML.
		 * @return never
		 */
		return static function ( $message ) {
			throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test-only page capture.
		};
	}
}
