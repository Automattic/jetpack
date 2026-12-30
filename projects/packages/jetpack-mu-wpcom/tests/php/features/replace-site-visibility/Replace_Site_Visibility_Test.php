<?php
/**
 * Site visibility settings tests.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/replace-site-visibility/replace-site-visibility.php';

/**
 * Runs in a separate process, so its function stand-ins don't reach other suites.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class Replace_Site_Visibility_Test extends \WorDBless\BaseTestCase {
	public function set_up() {
		parent::set_up();
		\Brain\Monkey\setUp();
		\Brain\Monkey\Functions\when( 'wpcom_get_site_purchases' )->justReturn( array() );
		\Brain\Monkey\Functions\when( 'wpcom_site_has_feature' )->justReturn( false );
	}

	public function tear_down() {
		\Brain\Monkey\tearDown();
		parent::tear_down();
	}

	public function test_site_title_is_decoded(): void {
		update_option( 'blogname', "Cain's Cuts & Co" );
		$this->assertSame( 'Cain&#039;s Cuts &amp; Co', get_option( 'blogname' ) );

		replace_site_visibility_load_assets();

		$script = implode( '', wp_scripts()->get_data( 'jetpack-mu-wpcom-wpcom-replace-site-visibility', 'before' ) );
		$this->assertStringContainsString( '"siteTitle":"Cain\'s Cuts \u0026 Co"', $script );
	}

	/**
	 * Every paid plan has the custom-domain feature, so reading it showed the
	 * pre-launch modal to paid sites still on their WordPress.com address.
	 */
	public function test_a_paid_site_at_a_wpcom_address_has_no_custom_domain(): void {
		update_option( 'home', 'https://example.wordpress.com' );
		\Brain\Monkey\Functions\when( 'wpcom_site_has_feature' )->alias(
			function ( $feature ) {
				return 'custom-domain' === $feature;
			}
		);

		replace_site_visibility_load_assets();

		$script = implode( '', wp_scripts()->get_data( 'jetpack-mu-wpcom-wpcom-replace-site-visibility', 'before' ) );
		$this->assertStringContainsString( '"hasCustomDomain":false', $script );
	}

	/**
	 * Without the trial flag, Settings > Reading shows trials the pre-launch modal.
	 */
	public function test_a_trial_site_is_flagged_as_a_trial(): void {
		\Brain\Monkey\Functions\when( 'wpcom_site_has_feature' )->alias(
			function ( $feature ) {
				return 'trial' === $feature;
			}
		);

		replace_site_visibility_load_assets();

		$script = implode( '', wp_scripts()->get_data( 'jetpack-mu-wpcom-wpcom-replace-site-visibility', 'before' ) );
		$this->assertStringContainsString( '"isTrial":true', $script );
	}
}
