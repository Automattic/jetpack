<?php
/**
 * Fatal-error recovery email tests.
 *
 * @package wpcomsh
 */

/**
 * Tests for the fatal-error recovery email.
 */
class FatalErrorEmailTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * A fatal inside a signed WordPress.com request must not put that request's URL in the email.
	 */
	public function test_email_links_the_dashboard_instead_of_the_failing_request() {
		add_filter( 'home_url', fn () => 'https://fatal-email.example' );
		$_SERVER['REQUEST_URI'] = '/?rest_route=%2Fwpcom%2Fv2%2Fadmin-menu&_for=jetpack&token=abc%3A1%3A2&signature=xyz';

		$message = wpcomsh_fatal_build_email_message( home_url( '/' ), '', null );

		$this->assertStringNotContainsString( 'signature=', $message );
		$this->assertStringContainsString( 'https://my.wordpress.com/sites/fatal-email.example/critical-error', $message );
	}
}
