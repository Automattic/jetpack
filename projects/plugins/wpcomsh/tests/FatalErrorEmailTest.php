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
		$_SERVER['REQUEST_URI'] = '/?rest_route=%2Fwpcom%2Fv2%2Fadmin-menu&_for=jetpack&token=abc%3A1%3A2&signature=xyz';

		$message = wpcomsh_fatal_build_email_message( home_url( '/' ), '', null );

		$this->assertStringNotContainsString( 'signature=', $message );
		$this->assertMatchesRegularExpression( '#https://my\.wordpress\.com/sites/[^/"\s]+/critical-error#', $message );
	}

	/**
	 * The email names the wp-admin screen that crashed, and nothing else from the request.
	 *
	 * @dataProvider provide_requests
	 *
	 * @param string $request_uri Request that crashed.
	 * @param string $expected    Screen named in the email, or '' for none.
	 * @param string $role        Role of the logged-in user, or '' for a logged-out request.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_requests' )]
	public function test_email_names_the_admin_screen_that_crashed( $request_uri, $expected, $role = 'administrator' ) {
		if ( $role ) {
			$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::factory()->user->create( array( 'role' => $role ) ), time() + HOUR_IN_SECONDS, 'logged_in' );
		}
		$_SERVER['REQUEST_URI'] = $request_uri;
		parse_str( (string) wp_parse_url( $request_uri, PHP_URL_QUERY ), $_GET );

		$message = wpcomsh_fatal_build_email_message( home_url( '/' ), '', null );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );

		preg_match( '#<code>(.*?)</code>#', $message, $matches );
		$this->assertSame( $expected, $matches[1] ?? '' );
		$this->assertStringNotContainsString( 'SECRET', $message );
	}

	/**
	 * A filter that throws while the screen is resolved must not stop the email.
	 */
	public function test_email_is_built_when_a_filter_throws() {
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( self::factory()->user->create( array( 'role' => 'administrator' ) ), time() + HOUR_IN_SECONDS, 'logged_in' );
		$_SERVER['REQUEST_URI']      = '/wp-admin/admin.php?page=wc-settings';
		$_GET                        = array( 'page' => 'wc-settings' );
		add_filter(
			'sanitize_text_field',
			/** @return never */
			function () {
				throw new Error( 'Broken filter' );
			}
		);

		$message = wpcomsh_fatal_build_email_message( home_url( '/' ), '', null );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );

		$this->assertStringNotContainsString( '<code>', $message );
	}

	/**
	 * Requests that crashed, and the screen the email should name.
	 *
	 * @return array
	 */
	public static function provide_requests() {
		return array(
			'core screen'         => array( '/wp-admin/edit.php?post_type=page&_wpnonce=SECRET', '/wp-admin/edit.php' ),
			'plugin screen'       => array( '/wp-admin/admin.php?page=wc-settings&token=SECRET', '/wp-admin/admin.php?page=wc-settings' ),
			'dashboard'           => array( '/wp-admin/', '/wp-admin' ),
			'free text in path'   => array( '/wp-admin/edit.php/Some-text', '' ),
			'encoded dot in path' => array( '/wp-admin/edit%2Ephp/Some-text/wp-admin', '' ),
			'logged out'          => array( '/wp-admin/admin.php?page=example.com', '', '' ),
			'subscriber'          => array( '/wp-admin/admin.php?page=example.com', '', 'subscriber' ),
			'free text in page'   => array( '/wp-admin/admin.php?page=Call%20us%20now', '/wp-admin/admin.php' ),
			'file path in page'   => array( '/wp-admin/admin.php?page=my-plugin/admin_page.php', '/wp-admin/admin.php?page=my-plugin/admin_page.php' ),
			'admin-post.php'      => array( '/wp-admin/admin-post.php?page=x&token=SECRET', '' ),
			'admin-ajax.php'      => array( '/wp-admin/admin-ajax.php?page=x&token=SECRET', '' ),
			'signed REST request' => array( '/?rest_route=%2Fwpcom%2Fv2%2Fadmin-menu&page=x&signature=SECRET', '' ),
		);
	}
}
