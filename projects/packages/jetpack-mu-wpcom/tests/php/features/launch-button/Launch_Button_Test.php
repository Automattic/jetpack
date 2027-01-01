<?php
/**
 * Launch button tests.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;

require_once ABSPATH . 'wp-includes/class-wp-admin-bar.php';
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/launch-button/index.php';

class Launch_Button_Test extends \WorDBless\BaseTestCase {

	/**
	 * Set up each test.
	 */
	public function set_up() {
		parent::set_up();

		$admin_id = wp_insert_user(
			array(
				'user_login' => 'launch_button_admin',
				'user_pass'  => 'password',
				'user_email' => 'launch_button_admin@example.com',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $admin_id );
		update_option( 'launch-status', 'unlaunched' );
	}

	/**
	 * Tear down each test.
	 */
	public function tear_down() {
		unset( $GLOBALS['wpcom_site_stickers_test_value'] );
		remove_all_filters( 'wpcom_site_launch_publish_copy_override_is_treatment' );
		delete_option( 'launch-status' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * @dataProvider provide_migration_stickers
	 *
	 * @param string[] $stickers    The site's blog stickers.
	 * @param bool     $in_progress Whether a migration counts as in progress.
	 */
	#[DataProvider( 'provide_migration_stickers' )]
	public function test_is_migration_in_progress( array $stickers, bool $in_progress ): void {
		$GLOBALS['wpcom_site_stickers_test_value'] = $stickers;

		$this->assertSame( $in_progress, wpcom_launch_button_is_migration_in_progress() );
	}

	public static function provide_migration_stickers(): array {
		return array(
			'no migration'                => array( array(), false ),
			'DIY pending'                 => array( array( 'migration-pending-diy' ), true ),
			'DIY started'                 => array( array( 'migration-pending-diy', 'migration-started-diy' ), true ),
			'DIY completed'               => array( array( 'migration-started-diy', 'migration-completed-diy' ), false ),
			'DIFM picked up by our team'  => array( array( 'migration-in-progress' ), true ),
			'DIFM completed while picked' => array( array( 'migration-in-progress', 'migration-completed-difm' ), false ),
			'cancelled'                   => array( array( 'migration-started-diy', 'migration-cancelled-diy' ), false ),
			'legacy pending with no flow' => array( array( 'migration-pending' ), false ),
		);
	}

	/**
	 * The button says "Launch site" in the control and "Publish site" in the treatment.
	 */
	public function test_button_label_follows_the_publish_copy_experiment() {
		add_filter( 'wpcom_site_launch_publish_copy_override_is_treatment', '__return_false' );
		$this->assertStringContainsString( '<span class="ab-label">Launch site</span>', $this->get_button_title() );

		remove_all_filters( 'wpcom_site_launch_publish_copy_override_is_treatment' );
		add_filter( 'wpcom_site_launch_publish_copy_override_is_treatment', '__return_true' );
		$this->assertStringContainsString( '<span class="ab-label">Publish site</span>', $this->get_button_title() );
	}

	/**
	 * The launch button node's title.
	 *
	 * @return string
	 */
	private function get_button_title() {
		$admin_bar = new \WP_Admin_Bar();
		wpcom_add_launch_button_to_admin_bar( $admin_bar );

		$node = $admin_bar->get_node( 'launch-site' );
		$this->assertNotNull( $node, 'The launch button was not added.' );

		return $node->title;
	}

	public function test_site_name_is_decoded(): void {
		if ( ! file_exists( Jetpack_Mu_Wpcom::BASE_DIR . 'build/adminbar-launch-button/adminbar-launch-button.asset.php' ) ) {
			$this->markTestSkipped( 'The button is enqueued from its build, which this run does not have.' );
		}

		$user_id = wp_insert_user(
			array(
				'user_login' => 'launch_button_user',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		update_option( 'launch-status', 'unlaunched' );
		update_option( 'blogname', "Cain's Cuts & Co" );
		$this->assertSame( 'Cain&#039;s Cuts &amp; Co', get_option( 'blogname' ) );

		wpcom_enqueue_launch_button_assets();

		$script = implode( '', wp_scripts()->get_data( 'adminbar-launch-button', 'before' ) );
		wp_deregister_script( 'adminbar-launch-button' );
		wp_set_current_user( 0 );
		$this->assertStringContainsString( '"siteName":"Cain\'s Cuts \u0026 Co"', $script );
	}

	/**
	 * The pre-launch modal is for sites that have a domain, not for sites whose plan allows one.
	 */
	public function test_a_site_at_its_own_domain_has_a_custom_domain(): void {
		if ( ! file_exists( Jetpack_Mu_Wpcom::BASE_DIR . 'build/adminbar-launch-button/adminbar-launch-button.asset.php' ) ) {
			$this->markTestSkipped( 'The button is enqueued from its build, which this run does not have.' );
		}

		$user_id = wp_insert_user(
			array(
				'user_login' => 'launch_button_domain_user',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		update_option( 'launch-status', 'unlaunched' );
		update_option( 'home', 'https://example.com' );

		wpcom_enqueue_launch_button_assets();

		$script = implode( '', wp_scripts()->get_data( 'adminbar-launch-button', 'before' ) );
		wp_deregister_script( 'adminbar-launch-button' );
		wp_set_current_user( 0 );
		$this->assertStringContainsString( '"hasCustomDomain":true', $script );
	}
}
