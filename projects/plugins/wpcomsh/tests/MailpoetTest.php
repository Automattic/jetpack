<?php
/**
 * MailPoet tweaks Test file.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Class MailpoetTest.
 *
 * @covers ::wpcomsh_suppress_mailpoet_activation_redirect
 */
#[CoversFunction( 'wpcomsh_suppress_mailpoet_activation_redirect' )]
class MailpoetTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Fires admin_init with only our callback, at its registered priority, and a stand-in for MailPoet's priority 10 handler.
	 *
	 * @return mixed The `mailpoet_plugin_activated` value the stand-in saw.
	 */
	private function option_seen_by_mailpoet() {
		$priority = has_action( 'admin_init', 'wpcomsh_suppress_mailpoet_activation_redirect' );
		$this->assertIsInt( $priority );

		// Other admin_init callbacks can redirect or exit; WP_UnitTestCase restores hooks after each test.
		remove_all_actions( 'admin_init' );

		// Registered first so only priority, not registration order, puts our callback ahead.
		$seen = null;
		add_action(
			'admin_init',
			function () use ( &$seen ) {
				$seen = get_option( 'mailpoet_plugin_activated' );
			}
		);
		add_action( 'admin_init', 'wpcomsh_suppress_mailpoet_activation_redirect', $priority );

		do_action( 'admin_init' );
		return $seen;
	}

	/**
	 * Tests that MailPoet's handler no longer sees the activation flag.
	 */
	public function test_clears_activation_flag_before_mailpoet_reads_it() {
		update_option( 'mailpoet_plugin_activated', true );

		$this->assertFalse( $this->option_seen_by_mailpoet() );
	}

	/**
	 * Tests that a site without the flag is left alone.
	 */
	public function test_no_flag_is_a_no_op() {
		delete_option( 'mailpoet_plugin_activated' );

		$this->assertFalse( $this->option_seen_by_mailpoet() );
	}
}
