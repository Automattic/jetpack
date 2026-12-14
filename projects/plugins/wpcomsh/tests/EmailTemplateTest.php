<?php
/**
 * WordPress.com email template tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers ::wpcomsh_email_template_render
 * @covers ::wpcomsh_email_template_text_to_html
 * @covers ::wpcomsh_core_email_expect
 * @covers ::wpcomsh_core_email_pending
 * @covers ::wpcomsh_core_email_wrap
 * @covers ::wpcomsh_email_template_key_link
 * @covers ::wpcomsh_email_template_detail_line
 * @covers ::wpcomsh_email_template_emphasize
 * @covers ::wpcomsh_email_template_html_headers
 * @covers ::wpcomsh_fatal_build_email_message
 */
#[CoversFunction( 'wpcomsh_email_template_render' )]
#[CoversFunction( 'wpcomsh_email_template_text_to_html' )]
#[CoversFunction( 'wpcomsh_core_email_expect' )]
#[CoversFunction( 'wpcomsh_core_email_pending' )]
#[CoversFunction( 'wpcomsh_core_email_wrap' )]
#[CoversFunction( 'wpcomsh_email_template_key_link' )]
#[CoversFunction( 'wpcomsh_email_template_detail_line' )]
#[CoversFunction( 'wpcomsh_email_template_emphasize' )]
#[CoversFunction( 'wpcomsh_email_template_html_headers' )]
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
	 * A long "Label: URL" line keeps its sentence as text, and the button gets the short mapped label.
	 */
	public function test_long_key_link_label_stays_text() {
		$html = wpcomsh_email_template_text_to_html(
			'To manage plugins on your site, visit the Plugins page: https://example.com/wp-admin/plugins.php',
			array( '#/plugins\.php#' => 'Go to Plugins' )
		);

		$this->assertMatchesRegularExpression( '#class="button_block".*Go to Plugins</span>#s', $html );
		$this->assertMatchesRegularExpression( '#<p[^>]*>To manage plugins on your site, visit the Plugins page:?</p>#', $html );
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
	 * The opt-out filter leaves a core email as plain text.
	 */
	public function test_opt_out_filter_keeps_plain_text() {
		$user = self::factory()->user->create_and_get();
		add_filter( 'wpcomsh_core_email_template', '__return_false' );

		retrieve_password( $user->user_login );

		remove_filter( 'wpcomsh_core_email_template', '__return_false' );
		$this->assertStringNotContainsString( 'text/html', tests_retrieve_phpmailer_instance()->get_sent( 0 )->header );
	}

	/**
	 * A comment held for moderation is wrapped for every recipient, not only the first.
	 */
	public function test_moderation_email_is_wrapped_for_each_recipient() {
		$author  = self::factory()->user->create( array( 'role' => 'editor' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $author ) );
		$comment = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_approved' => '0',
			)
		);
		update_option( 'moderation_notify', 1 );

		wp_notify_moderator( $comment );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertNotFalse( $mailer->get_sent( 1 ) );
		foreach ( array( 0, 1 ) as $i ) {
			$this->assertStringContainsString( 'text/html', $mailer->get_sent( $i )->header );
		}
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
	 * The critical error email leads with Fix my site, with copy for the kind of extension and recovery mode only when there's a link.
	 *
	 * @param string $kind         `plugins` or `themes`.
	 * @param string $recovery_url Recovery mode URL, or ''.
	 * @param string $intro        Expected start of the intro.
	 *
	 * @dataProvider provide_critical_error_cases
	 */
	#[DataProvider( 'provide_critical_error_cases' )]
	public function test_critical_error_email( $kind, $recovery_url, $intro ) {
		$html = wpcomsh_fatal_build_email_message(
			home_url( '/' ),
			$recovery_url,
			array(
				'name'    => 'Broken Extension',
				'version' => '2.0',
				'kind'    => $kind,
			),
			array(
				'message' => 'Uncaught Error: boom',
				'file'    => '/srv/htdocs/wp-content/' . $kind . '/broken/broken.php',
				'line'    => 6,
			)
		);

		$this->assertMatchesRegularExpression( '#href="https://my\.wordpress\.com/sites/[^"]+/critical-error"[^>]*>.*Fix my site#s', $html );
		$this->assertStringContainsString( $intro, $html );
		$this->assertStringContainsString( 'Broken Extension', $html );
		$this->assertStringContainsString( 'Uncaught Error: boom', $html );
		if ( '' === $recovery_url ) {
			$this->assertStringNotContainsString( 'recovery mode', $html );
		} else {
			$this->assertStringContainsString( 'enter_recovery_mode', $html );
		}
	}

	/**
	 * Cases for test_critical_error_email.
	 *
	 * @return array
	 */
	public static function provide_critical_error_cases() {
		return array(
			'plugin, with recovery mode' => array( 'plugins', 'https://example.com/wp-login.php?action=enter_recovery_mode', 'A plugin on' ),
			'theme, no recovery link'    => array( 'themes', '', 'A theme on' ),
		);
	}
}
