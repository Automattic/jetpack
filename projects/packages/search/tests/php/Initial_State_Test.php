<?php
/**
 * Tests for the dashboard Initial_State class.
 *
 * @package automattic/jetpack-search
 */

namespace Automattic\Jetpack\Search;

use Automattic\Jetpack\Search\TestCase as Search_TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers \Automattic\Jetpack\Search\Initial_State
 */
#[CoversClass( Initial_State::class )]
class Initial_State_Test extends Search_TestCase {

	/**
	 * Setting up the test.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->unregister_guidelines_page();
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		remove_all_filters( 'jetpack_search_blocks_enabled' );
		remove_all_filters( 'jetpack_my_jetpack_should_enable_add_license_screen' );
		remove_all_filters( 'pre_http_request' );
		delete_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY );
		$this->unregister_guidelines_page();
		parent::tearDown();
	}

	/**
	 * The flag defaults to true so the Experience Selector is visible on
	 * stock sites, mirroring the server-side filter default flipped in
	 * SEARCH-222.
	 */
	public function test_search_blocks_enabled_defaults_true() {
		$state = ( new Initial_State() )->get_initial_state();
		$this->assertArrayHasKey( 'searchBlocksEnabled', $state['siteData'] );
		$this->assertTrue( $state['siteData']['searchBlocksEnabled'] );
	}

	/**
	 * The filter still works as a kill-switch — returning false hides the
	 * Experience Selector and falls back to the legacy module control.
	 */
	public function test_search_blocks_enabled_kill_switch() {
		add_filter( 'jetpack_search_blocks_enabled', '__return_false' );
		$state = ( new Initial_State() )->get_initial_state();
		$this->assertFalse( $state['siteData']['searchBlocksEnabled'] );
	}

	/**
	 * Test that the license link follows My Jetpack's add-license screen, which offline mode turns off.
	 */
	public function test_add_license_follows_the_add_license_screen() {
		add_filter( 'jetpack_my_jetpack_should_enable_add_license_screen', '__return_false' );
		$state = ( new Initial_State() )->get_initial_state();
		$this->assertFalse( $state['siteData']['addLicense'] );
	}

	/**
	 * The stored plan seeds the page, so it can pick its view before the plan request returns.
	 *
	 * @dataProvider provide_stored_plans
	 * @param array|false $stored   The stored plan option.
	 * @param array|null  $expected The expected `sitePlan`, or null when the key is left out.
	 */
	#[DataProvider( 'provide_stored_plans' )]
	public function test_site_plan_comes_from_the_stored_plan( $stored, $expected ) {
		if ( false !== $stored ) {
			update_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY, $stored );
		}
		add_filter(
			'pre_http_request',
			function () {
				return new \WP_Error( 'offline' );
			}
		);

		$state = ( new Initial_State() )->get_initial_state();

		$this->assertSame( $expected, $state['sitePlan'] ?? null );
	}

	/**
	 * Stored plans and the `sitePlan` each should produce.
	 *
	 * @return array
	 */
	public static function provide_stored_plans() {
		$plan = array(
			'supports_instant_search' => true,
			'supports_search'         => true,
		);
		return array(
			'stored plan'                            => array( $plan, $plan ),
			'no plan, and WordPress.com unreachable' => array( false, null ),
			'malformed stored plan'                  => array( 'x', null ),
		);
	}

	/**
	 * Test that the Reader Chat guidelines URL is empty when the page is unavailable.
	 */
	public function test_reader_chat_guidelines_url_is_empty_when_page_is_unavailable() {
		$state = ( new Initial_State() )->get_initial_state();

		$this->assertSame( '', $state['siteData']['readerChatGuidelinesUrl'] );
	}

	/**
	 * Test that the Reader Chat guidelines URL is included when the page is available.
	 */
	public function test_reader_chat_guidelines_url_is_included_when_page_is_available() {
		$this->assert_guidelines_url_is_included( 'readerChatGuidelinesUrl' );
	}

	/**
	 * The admin shell loads the page over admin-ajax, which never builds the menu; the link follows Gutenberg's registrar.
	 */
	public function test_reader_chat_guidelines_url_without_a_built_menu() {
		require_once __DIR__ . '/fixtures/gutenberg-guidelines.php';
		wp_set_current_user( $this->admin_id );
		add_filter( 'wp_doing_ajax', '__return_true' );

		$without = ( new Initial_State() )->get_initial_state();
		add_action( 'admin_menu', 'gutenberg_register_guidelines_settings_submenu' );
		$with = ( new Initial_State() )->get_initial_state();

		remove_action( 'admin_menu', 'gutenberg_register_guidelines_settings_submenu' );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertSame( '', $without['siteData']['readerChatGuidelinesUrl'] );
		$this->assertSame( admin_url( 'options-general.php?page=guidelines-wp-admin' ), $with['siteData']['readerChatGuidelinesUrl'] );
	}

	/**
	 * Assert that a guidelines URL is included when the page is available.
	 *
	 * @param string $state_key Site data key to assert.
	 */
	private function assert_guidelines_url_is_included( $state_key ) {
		wp_set_current_user( $this->admin_id );
		add_options_page(
			'Guidelines',
			'Guidelines',
			'manage_options',
			'guidelines-wp-admin',
			'__return_null'
		);

		$state = ( new Initial_State() )->get_initial_state();

		$this->assertSame(
			admin_url( 'options-general.php?page=guidelines-wp-admin' ),
			$state['siteData'][ $state_key ]
		);
	}

	/**
	 * Unregister the Guidelines admin page from the menu globals.
	 */
	private function unregister_guidelines_page() {
		global $_parent_pages, $_registered_pages, $submenu;

		if ( isset( $_parent_pages['guidelines-wp-admin'] ) ) {
			unset( $_parent_pages['guidelines-wp-admin'] );
		}

		$hookname = get_plugin_page_hookname( 'guidelines-wp-admin', 'options-general.php' );
		if ( isset( $_registered_pages[ $hookname ] ) ) {
			unset( $_registered_pages[ $hookname ] );
		}

		if ( ! isset( $submenu['options-general.php'] ) || ! is_array( $submenu['options-general.php'] ) ) {
			return;
		}

		foreach ( $submenu['options-general.php'] as $index => $submenu_item ) {
			if ( isset( $submenu_item[2] ) && 'guidelines-wp-admin' === $submenu_item[2] ) {
				unset( $submenu['options-general.php'][ $index ] );
			}
		}
	}

	public function test_site_title_is_decoded() {
		update_option( 'blogname', "Cain's Cuts & Co" );
		$this->assertSame( 'Cain&#039;s Cuts &amp; Co', get_option( 'blogname' ) );

		$state = ( new Initial_State() )->get_initial_state();

		$this->assertSame( "Cain's Cuts & Co", $state['siteData']['title'] );
	}
}
