<?php
/**
 * Tests for who gets the Dashboard domain upsell.
 *
 * Runs in separate processes: setting the Dashboard screen fires hooks that other
 * suites' class stand-ins can break.
 *
 * @package automattic/jetpack-mu-wpcom
 */

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-dashboard-widgets/wpcom-dashboard-widgets.php';

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * @covers ::load_wpcom_dashboard_widgets
 * @covers ::wpcom_dashboard_is_domain_upsell_eligible
 * @covers ::enqueue_wpcom_dashboard_widgets
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[CoversFunction( 'load_wpcom_dashboard_widgets' )]
#[CoversFunction( 'wpcom_dashboard_is_domain_upsell_eligible' )]
#[CoversFunction( 'enqueue_wpcom_dashboard_widgets' )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class WPCOM_Dashboard_Widgets_Test extends \WorDBless\BaseTestCase {

	/**
	 * Set up an admin on a launched site at a WordPress.com address.
	 */
	public function set_up() {
		parent::set_up();
		\Brain\Monkey\setUp();
		\Brain\Monkey\Functions\when( 'wpcom_get_site_purchases' )->justReturn( array() );
		\Brain\Monkey\Functions\when( 'wpcom_site_has_feature' )->justReturn( false );

		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'admin',
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);
		update_option( 'home', 'https://example.wordpress.com' );
		update_option( 'launch-status', 'launched' );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		\Brain\Monkey\tearDown();
		parent::tear_down();
	}

	public function test_a_launched_site_without_a_custom_domain_gets_the_upsell_without_any_remote_request() {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				$this->fail( "Unexpected HTTP request to $url" );
			},
			10,
			3
		);

		$this->assertSame( array( 'home-task-domain-upsell' ), $this->tasks() );
	}

	/**
	 * @dataProvider provide_ineligible_sites
	 *
	 * @param string $option Option that makes the site ineligible.
	 * @param mixed  $value  Its value.
	 */
	#[DataProvider( 'provide_ineligible_sites' )]
	public function test_ineligible_sites_get_no_upsell( $option, $value ) {
		update_option( $option, $value );

		$this->assertSame( array(), $this->tasks() );
	}

	/**
	 * Sites that don't get the upsell.
	 *
	 * @return array
	 */
	public static function provide_ineligible_sites() {
		return array(
			'unlaunched'    => array( 'launch-status', 'unlaunched' ),
			'staging'       => array( 'wpcom_is_staging_site', 1 ),
			'custom domain' => array( 'home', 'https://example.com' ),
		);
	}

	/**
	 * Every paid plan has the custom-domain feature, so reading it showed the
	 * pre-launch modal to paid sites still on their WordPress.com address.
	 */
	public function test_a_paid_site_at_a_wpcom_address_has_no_custom_domain() {
		\Brain\Monkey\Functions\when( 'wpcom_site_has_feature' )->alias(
			function ( $feature ) {
				return 'custom-domain' === $feature;
			}
		);

		$this->assertFalse( $this->payload()['hasCustomDomain'] );
	}

	public function test_a_site_at_its_own_domain_has_a_custom_domain() {
		update_option( 'home', 'https://example.com' );

		$this->assertTrue( $this->payload()['hasCustomDomain'] );
	}

	/**
	 * Without the trial flag, the Launchpad widget shows trials the pre-launch modal.
	 */
	public function test_a_trial_site_is_flagged_as_a_trial() {
		\Brain\Monkey\Functions\when( 'wpcom_site_has_feature' )->alias(
			function ( $feature ) {
				return 'trial' === $feature;
			}
		);

		$this->assertTrue( $this->payload()['isTrial'] );
	}

	/**
	 * Runs the Dashboard setup and returns the tasks the widgets script gets.
	 *
	 * @return string[]
	 */
	private function tasks() {
		return $this->payload()['tasks'] ?? array();
	}

	/**
	 * Runs the Dashboard setup and returns the data the widgets script gets.
	 *
	 * @return array
	 */
	private function payload() {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
		set_current_screen( 'dashboard' );

		load_wpcom_dashboard_widgets();

		$script = implode( '', wp_scripts()->get_data( 'jetpack-mu-wpcom-wpcom-dashboard-widgets', 'before' ) );
		preg_match( '/JETPACK_MU_WPCOM_DASHBOARD_WIDGETS = (\{.*?\});/', $script, $matches );
		$data = json_decode( $matches[1], true );
		return is_array( $data ) ? $data : array();
	}
}
