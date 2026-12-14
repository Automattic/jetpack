<?php
/**
 * WordPress.com email template tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * @covers ::wpcomsh_email_template_render
 * @covers ::wpcomsh_email_template_text_to_html
 * @covers ::wpcomsh_core_email_expect
 * @covers ::wpcomsh_core_email_pending
 * @covers ::wpcomsh_core_email_wrap
 * @covers ::wpcomsh_fatal_build_email_message
 */
#[CoversFunction( 'wpcomsh_email_template_render' )]
#[CoversFunction( 'wpcomsh_email_template_text_to_html' )]
#[CoversFunction( 'wpcomsh_core_email_expect' )]
#[CoversFunction( 'wpcomsh_core_email_pending' )]
#[CoversFunction( 'wpcomsh_core_email_wrap' )]
#[CoversFunction( 'wpcomsh_fatal_build_email_message' )]
class EmailTemplateTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Reset the mock mailer.
	 */
	public function setUp(): void {
		parent::setUp();
		reset_phpmailer_instance();
	}

	/**
	 * The heading drops the "[Site]" prefix and the optional button follows the body.
	 */
	public function test_render_uses_subject_as_heading_and_adds_button() {
		$html = wpcomsh_email_template_render(
			array(
				'subject' => '[My Site] Password Reset',
				'body'    => wpcomsh_email_template_paragraph( 'Body text' ),
				'button'  => array(
					'label' => 'Do it',
					'url'   => 'https://example.com/go',
				),
			)
		);

		$this->assertMatchesRegularExpression( '#<h1[^>]*>Password Reset</h1>#', $html );
		$this->assertLessThan( strpos( $html, 'https://example.com/go' ), strpos( $html, 'Body text' ) );
		$this->assertStringContainsString( 'Support Center', $html );
	}

	/**
	 * Text is escaped, URLs become links, "Label: value" values are bold, and only the key link becomes the button.
	 */
	public function test_text_to_html_escapes_text_and_makes_key_link_a_button() {
		$html = wpcomsh_email_template_text_to_html(
			"Comment: <script>alert(1)</script>\nSee https://example.com/a.\n\nApprove it: https://example.com/?action=approve&c=1\nTrash it: https://example.com/?action=trash&c=1",
			array( '#action=approve#' => 'Approve comment' )
		);

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertMatchesRegularExpression( '#Comment: <strong[^>]*>&lt;script&gt;#', $html );
		$this->assertStringContainsString( '<a href="https://example.com/a"', $html );
		$this->assertMatchesRegularExpression( '#class="button_block".*Approve it</span>#s', $html );
		$this->assertSame( 1, substr_count( $html, 'button_block' ) );
		$this->assertStringContainsString( '>https://example.com/?action=trash&amp;c=1</a>', $html );
	}

	/**
	 * Core's password reset email goes out as HTML with its own headline, the username in bold and a Reset password button.
	 */
	public function test_password_reset_email_is_wrapped() {
		$user = self::factory()->user->create_and_get( array( 'user_email' => 'reset@example.com' ) );

		retrieve_password( $user->user_login );

		$sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );
		$this->assertStringContainsString( 'Content-Type: text/html', $sent->header );
		$body = quoted_printable_decode( $sent->body );
		$this->assertMatchesRegularExpression( '#<h1[^>]*>Reset your password</h1>#', $body );
		$this->assertMatchesRegularExpression( '#<strong[^>]*>' . preg_quote( $user->user_login, '#' ) . '</strong>#', $body );
		$this->assertMatchesRegularExpression( '#href="[^"]*action=rp[^"]*"[^>]*>.*Reset password#s', $body );
	}

	/**
	 * Placeholders that core fills in after its filter still match, and the username they hold is bold.
	 */
	public function test_new_admin_email_with_placeholders_is_wrapped() {
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin->ID );

		update_option_new_admin_email( get_option( 'admin_email' ), 'new-admin@example.com' );

		$body = quoted_printable_decode( tests_retrieve_phpmailer_instance()->get_sent( 0 )->body );
		$this->assertStringContainsString( 'Confirm new admin email', $body );
		$this->assertStringNotContainsString( '###', $body );
		$this->assertMatchesRegularExpression( '#<strong[^>]*>' . preg_quote( $admin->user_login, '#' ) . '</strong>#', $body );
	}

	/**
	 * Emails that don't come through a core email filter are left alone.
	 */
	public function test_other_emails_are_not_wrapped() {
		wp_mail( 'someone@example.com', 'Order received', 'Thanks! https://example.com/order/1' );

		$sent = tests_retrieve_phpmailer_instance()->get_sent( 0 );
		$this->assertStringNotContainsString( '<html', $sent->body );
		$this->assertStringNotContainsString( 'text/html', $sent->header );
	}

	/**
	 * The critical error email leads with Fix my site and keeps the recovery link as the fallback.
	 */
	public function test_critical_error_email_links_dashboard_and_recovery_mode() {
		$html = wpcomsh_fatal_build_email_message(
			home_url( '/' ),
			'https://example.com/wp-login.php?action=enter_recovery_mode',
			array(
				'name'    => 'Broken Plugin',
				'version' => '2.0',
				'kind'    => 'plugins',
			),
			array(
				'message' => 'Uncaught Error: boom',
				'file'    => '/srv/htdocs/wp-content/plugins/broken/broken.php',
				'line'    => 6,
			)
		);

		$this->assertMatchesRegularExpression( '#href="https://my\.wordpress\.com/sites/[^"]+/critical-error"[^>]*>.*Fix my site#s', $html );
		$this->assertStringContainsString( 'enter_recovery_mode', $html );
		$this->assertStringContainsString( 'Broken Plugin', $html );
		$this->assertStringContainsString( 'Uncaught Error: boom', $html );
	}
}
