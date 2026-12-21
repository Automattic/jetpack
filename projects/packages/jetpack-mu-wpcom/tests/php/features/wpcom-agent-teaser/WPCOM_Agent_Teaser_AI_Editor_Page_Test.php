<?php
/**
 * Tests for the AI Editor page of the WordPress Agent teaser.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Agent_Teaser_AI_Editor_Page;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-agent-teaser/class-wpcom-agent-teaser.php';
//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-agent-teaser/class-wpcom-agent-teaser-ai-editor-page.php';
require_once __DIR__ . '/../ai-launchpad/fixtures/trait-uses-block-theme.php';
require_once __DIR__ . '/fixtures/class-test-agent-teaser-ai-editor-page.php';
require_once __DIR__ . '/fixtures/trait-test-helpers.php';

/**
 * Test class for WPCOM_Agent_Teaser_AI_Editor_Page.
 *
 * Each test runs in its own process: Brain Monkey defines big_sky_is_enabled() and
 * ExPlat\assign_current_user(), and other features change behaviour once those exist.
 *
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Agent_Teaser_AI_Editor_Page
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[CoversClass( WPCOM_Agent_Teaser_AI_Editor_Page::class )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class WPCOM_Agent_Teaser_AI_Editor_Page_Test extends \WorDBless\BaseTestCase {

	use AI_Launchpad_Uses_Block_Theme;
	use WPCOM_Agent_Teaser_Test_Helpers;

	/**
	 * A fake build directory, removed after each test, or null when the test made none.
	 *
	 * @var string|null
	 */
	private $build_dir = null;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		\Brain\Monkey\setUp();
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		$this->restore_theme_directories();
		$this->remove_build();
		Constants::clear_constants();
		\Brain\Monkey\tearDown();
		parent::tear_down();
	}

	/**
	 * Points Test_Agent_Teaser_AI_Editor_Page at a fake wp-build output, or at an empty directory.
	 *
	 * @param bool $is_built Whether the directory holds a build.
	 */
	private function use_build( $is_built = true ) {
		$this->build_dir = get_temp_dir() . 'wpcom-agent-teaser-ai-editor-' . wp_generate_password( 8, false );
		mkdir( $this->build_dir );
		if ( $is_built ) {
			file_put_contents( $this->build_dir . '/build.php', '<?php' );
		}

		Test_Agent_Teaser_AI_Editor_Page::$build_dir = $this->build_dir;
	}

	/**
	 * Removes the fake build use_build() made.
	 */
	private function remove_build() {
		if ( null === $this->build_dir ) {
			return;
		}

		wp_delete_file( $this->build_dir . '/build.php' );
		rmdir( $this->build_dir );
		$this->build_dir = null;
	}

	/**
	 * Stubs an administrator of a site the experiment is for: a Free Simple site, not staging and not
	 * agency-managed, that has never had the agent and uses a block theme. ExPlat is left to each test.
	 */
	private function stub_eligible() {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->log_in_as( 'administrator' );
		$GLOBALS['wpcom_get_site_purchases_test_value'] = array();
		Functions\when( 'big_sky_is_enabled' )->justReturn( false );
		$this->use_block_theme();
	}

	/**
	 * Makes the request one to the given wp-admin file.
	 *
	 * The screen is built with WP_Screen::get() rather than set_current_screen(), which would fire
	 * `current_screen` and run other features' callbacks.
	 *
	 * @param string $pagenow The wp-admin file the request is for.
	 */
	private function set_admin_request( $pagenow ) {
		$GLOBALS['pagenow']        = $pagenow;
		$GLOBALS['current_screen'] = \WP_Screen::get( 'dashboard' );

		if ( 'admin-ajax.php' === $pagenow ) {
			add_filter( 'wp_doing_ajax', '__return_true' );
		}
	}

	/**
	 * Makes the request one to the given wp-admin address, as wp-admin reads it.
	 *
	 * @param string $url The address.
	 */
	private function set_admin_request_to( $url ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		$this->set_admin_request( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		$_GET = $query;
	}

	/**
	 * Puts an administrator on an admin menu whose Appearance submenu holds the given entries.
	 *
	 * Appearance is set up as core sets it up, not with add_menu_page(), which would make menu_page_url()
	 * link its items through admin.php.
	 *
	 * @param array $entries The Appearance submenu, keyed as wp-admin/menu.php keys it.
	 */
	private function set_up_appearance_menu( array $entries ) {
		$GLOBALS['menu']              = array( 60 => array( 'Appearance', 'switch_themes', 'themes.php', '', 'menu-top menu-icon-appearance', 'menu-appearance', 'dashicons-admin-appearance' ) );
		$GLOBALS['submenu']           = array( 'themes.php' => $entries );
		$GLOBALS['admin_page_hooks']  = array( 'themes.php' => 'appearance' );
		$GLOBALS['_registered_pages'] = array();
		$GLOBALS['_parent_pages']     = array();
		$GLOBALS['parent_file']       = '';

		if ( ! current_user_can( 'manage_options' ) ) {
			$this->log_in_as( 'administrator' );
		}
	}

	/**
	 * The slugs of the Appearance submenu, in the order the menu shows them, with '' for a row without one.
	 *
	 * @return string[]
	 */
	private static function appearance_slugs() {
		return array_map(
			static function ( $item ) {
				return $item[2] ?? '';
			},
			array_values( $GLOBALS['submenu']['themes.php'] )
		);
	}

	/**
	 * The page registers for a user in the treatment, on wp-admin page loads only. Any other request
	 * never reaches the experiment, so the user is not entered in it.
	 *
	 * @dataProvider requests
	 *
	 * @param string|null $pagenow     The wp-admin file the request is for, or null for a front-end request.
	 * @param string      $variation   The variation ExPlat assigns.
	 * @param bool        $is_assigned Whether the user is entered in the experiment.
	 * @param bool        $registers   Whether the page registers.
	 */
	#[DataProvider( 'requests' )]
	public function test_registers_only_for_the_treatment_in_wp_admin( $pagenow, $variation, $is_assigned, $registers ) {
		$this->stub_eligible();
		$this->use_build();
		$assign = Functions\expect( 'ExPlat\assign_current_user' );
		if ( $is_assigned ) {
			$assign->once()->with( 'calypso_site_agent_discovery_free_202612_v1' )->andReturn( $variation );
		} else {
			$assign->never();
		}

		if ( null !== $pagenow ) {
			$this->set_admin_request( $pagenow );
		}

		$this->assertSame( null !== $pagenow, is_admin() );
		$this->assertSame( $registers, Test_Agent_Teaser_AI_Editor_Page::should_register() );
	}

	/**
	 * Data provider for test_registers_only_for_the_treatment_in_wp_admin.
	 *
	 * @return array
	 */
	public static function requests() {
		return array(
			'treatment in wp-admin'         => array( 'index.php', 'wp_agent_promotion', true, true ),
			'control in wp-admin'           => array( 'index.php', 'control', true, false ),
			'treatment on the front end'    => array( null, 'wp_agent_promotion', false, false ),
			'treatment during admin-ajax'   => array( 'admin-ajax.php', 'wp_agent_promotion', false, false ),
			// A front-end form can post there, for an admin who never opened wp-admin.
			'treatment on admin-post.php'   => array( 'admin-post.php', 'wp_agent_promotion', false, false ),
			// The media uploader's file requests.
			'treatment during async-upload' => array( 'async-upload.php', 'wp_agent_promotion', false, false ),
		);
	}

	/**
	 * Without a build the page would open blank, so it does not register, and the build is checked before
	 * the experiment, so nobody is entered in it.
	 */
	public function test_without_a_build_nobody_enters_the_experiment() {
		$this->stub_eligible();
		$this->use_build( false );
		Functions\expect( 'ExPlat\assign_current_user' )->never();
		$this->set_admin_request( 'index.php' );

		$this->assertFalse( Test_Agent_Teaser_AI_Editor_Page::should_register() );
	}

	/**
	 * The item goes directly above Editor, where paid sites have the real one, and stays there when
	 * another item is added later, which sorts the submenu by key.
	 *
	 * @dataProvider appearance_menus
	 *
	 * @param array    $entries  The Appearance submenu.
	 * @param string[] $expected Its slugs once the item is added.
	 */
	#[DataProvider( 'appearance_menus' )]
	public function test_item_sits_directly_above_editor( $entries, $expected ) {
		$this->set_up_appearance_menu( $entries );

		WPCOM_Agent_Teaser_AI_Editor_Page::register_page();

		$this->assertSame( $expected, self::appearance_slugs() );
		$this->assertSame( 'AI Editor', array_values( $GLOBALS['submenu']['themes.php'] )[ array_search( 'wpcom-ai-editor', $expected, true ) ][0] );

		add_submenu_page( 'themes.php', 'Later', 'Later', 'manage_options', 'later', '__return_null' );

		$this->assertSame( array_merge( $expected, array( 'later' ) ), self::appearance_slugs() );
	}

	/**
	 * Data provider for test_item_sits_directly_above_editor.
	 *
	 * @return array
	 */
	public static function appearance_menus() {
		return array(
			'core\'s entries'                    => array(
				array(
					5 => array( 'Themes', 'switch_themes', 'themes.php' ),
					7 => array( 'Editor', 'edit_theme_options', 'site-editor.php' ),
					8 => array( 'Customize', 'customize', 'customize.php', '', 'hide-if-no-customize' ),
				),
				array( 'themes.php', 'wpcom-ai-editor', 'site-editor.php', 'customize.php' ),
			),
			// add_submenu_page() counts every row when it places an item.
			'a row without a slug before Editor' => array(
				array(
					5 => array( 'Themes', 'switch_themes', 'themes.php' ),
					6 => array( 'Without a slug', 'switch_themes' ),
					7 => array( 'Editor', 'edit_theme_options', 'site-editor.php' ),
					8 => array( 'Customize', 'customize', 'customize.php', '', 'hide-if-no-customize' ),
				),
				array( 'themes.php', '', 'wpcom-ai-editor', 'site-editor.php', 'customize.php' ),
			),
		);
	}

	/**
	 * Without an Editor entry, the item stays where it was added.
	 */
	public function test_item_stays_last_without_an_editor() {
		$this->set_up_appearance_menu(
			array(
				5 => array( 'Themes', 'switch_themes', 'themes.php' ),
				8 => array( 'Customize', 'customize', 'customize.php', '', 'hide-if-no-customize' ),
			)
		);

		WPCOM_Agent_Teaser_AI_Editor_Page::register_page();

		$this->assertSame( array( 'themes.php', 'customize.php', 'wpcom-ai-editor' ), self::appearance_slugs() );
	}

	/**
	 * Core serves the page on themes.php, where its menu item links, and on admin.php, which looks the
	 * slug up in the submenus: both find the hook the page registered, and let an administrator in.
	 *
	 * @dataProvider page_files
	 *
	 * @param string $pagenow The wp-admin file the request is for.
	 */
	#[DataProvider( 'page_files' )]
	public function test_core_serves_the_page_on_both_addresses( $pagenow ) {
		$this->set_up_appearance_menu(
			array(
				5 => array( 'Themes', 'switch_themes', 'themes.php' ),
				7 => array( 'Editor', 'edit_theme_options', 'site-editor.php' ),
			)
		);
		WPCOM_Agent_Teaser_AI_Editor_Page::register_page();
		$GLOBALS['pagenow']     = $pagenow;
		$GLOBALS['plugin_page'] = WPCOM_Agent_Teaser_AI_Editor_Page::MENU_SLUG;

		$this->assertSame( 'appearance_page_wpcom-ai-editor', WPCOM_Agent_Teaser_AI_Editor_Page::get_screen_id() );
		$this->assertSame( WPCOM_Agent_Teaser_AI_Editor_Page::get_screen_id(), get_plugin_page_hook( WPCOM_Agent_Teaser_AI_Editor_Page::MENU_SLUG, $pagenow ) );
		$this->assertTrue( user_can_access_admin_page() );
	}

	/**
	 * Data provider for test_core_serves_the_page_on_both_addresses.
	 *
	 * @return array
	 */
	public static function page_files() {
		return array(
			'its menu link' => array( 'themes.php' ),
			'admin.php'     => array( 'admin.php' ),
		);
	}

	/**
	 * The page loads its build on its own requests only, so the menu item's link, on themes.php, opens it.
	 *
	 * @dataProvider page_requests
	 *
	 * @param string      $pagenow The wp-admin file the request is for.
	 * @param string|null $page    The request's `page` parameter, or null for none.
	 * @param bool        $is_page Whether it is this page's request.
	 */
	#[DataProvider( 'page_requests' )]
	public function test_is_its_own_request_on_its_addresses_only( $pagenow, $page, $is_page ) {
		$this->set_admin_request( $pagenow );
		if ( null !== $page ) {
			$_GET['page'] = $page;
		}

		$this->assertSame( $is_page, WPCOM_Agent_Teaser_AI_Editor_Page::is_page_request() );
	}

	/**
	 * Data provider for test_is_its_own_request_on_its_addresses_only.
	 *
	 * @return array
	 */
	public static function page_requests() {
		return array(
			'its menu link'           => array( 'themes.php', 'wpcom-ai-editor', true ),
			'admin.php'               => array( 'admin.php', 'wpcom-ai-editor', true ),
			'Themes'                  => array( 'themes.php', null, false ),
			'another Appearance page' => array( 'themes.php', 'something-else', false ),
		);
	}

	/**
	 * The menu item's link, as core makes it, loads the page's build, so its render callback is hooked where
	 * core routes the page.
	 */
	public function test_its_menu_link_loads_the_page() {
		$this->stub_eligible();
		Functions\expect( 'ExPlat\assign_current_user' )->once()->andReturn( 'wp_agent_promotion' );
		$this->use_build();
		file_put_contents( $this->build_dir . '/build.php', '<?php function ' . Test_Agent_Teaser_AI_Editor_Page::get_render_callback() . '() {}' );
		$this->set_up_appearance_menu(
			array(
				5 => array( 'Themes', 'switch_themes', 'themes.php' ),
				7 => array( 'Editor', 'edit_theme_options', 'site-editor.php' ),
			)
		);
		$this->set_admin_request_to( Test_Agent_Teaser_AI_Editor_Page::get_page_url() );

		Test_Agent_Teaser_AI_Editor_Page::init();
		Test_Agent_Teaser_AI_Editor_Page::register_page();

		$this->assertSame( menu_page_url( Test_Agent_Teaser_AI_Editor_Page::MENU_SLUG, false ), Test_Agent_Teaser_AI_Editor_Page::get_page_url() );
		$this->assertSame( 10, has_action( Test_Agent_Teaser_AI_Editor_Page::get_screen_id(), Test_Agent_Teaser_AI_Editor_Page::get_render_callback() ) );
	}

	/**
	 * The generated wp-build enqueue, at the default priority, loads a page's script only for a screen ID of the
	 * page's name on admin.php. The menu item's link is on themes.php, so both are aliased for that pass alone.
	 */
	public function test_its_menu_link_passes_wp_builds_enqueue_check() {
		$this->stub_eligible();
		Functions\expect( 'ExPlat\assign_current_user' )->once()->andReturn( 'wp_agent_promotion' );
		$this->use_build();
		file_put_contents( $this->build_dir . '/build.php', '<?php function ' . Test_Agent_Teaser_AI_Editor_Page::get_render_callback() . '() {}' );
		$this->set_up_appearance_menu(
			array(
				5 => array( 'Themes', 'switch_themes', 'themes.php' ),
				7 => array( 'Editor', 'edit_theme_options', 'site-editor.php' ),
			)
		);
		$this->set_admin_request_to( Test_Agent_Teaser_AI_Editor_Page::get_page_url() );
		Test_Agent_Teaser_AI_Editor_Page::init();
		Test_Agent_Teaser_AI_Editor_Page::register_page();

		$seen = array();
		add_action(
			'admin_enqueue_scripts',
			static function () use ( &$seen ) {
				$seen = array( get_current_screen()->id, $GLOBALS['pagenow'] );
			}
		);
		do_action( 'admin_enqueue_scripts', Test_Agent_Teaser_AI_Editor_Page::get_screen_id() );

		$this->assertSame( array( Test_Agent_Teaser_AI_Editor_Page::WP_BUILD_PAGE, 'admin.php' ), $seen );
		$this->assertSame( array( 'dashboard', 'themes.php' ), array( get_current_screen()->id, $GLOBALS['pagenow'] ) );
	}

	/**
	 * A visit the page can no longer serve, such as Back to it right after an upgrade, goes to the Site Editor
	 * instead of core's "not allowed" screen, and does not enter the user in the experiment.
	 *
	 * @dataProvider denials
	 *
	 * @param string $action The action core answers the visit with.
	 */
	#[DataProvider( 'denials' )]
	public function test_a_visit_it_cannot_serve_goes_to_the_site_editor( $action ) {
		$this->stub_eligible();
		$GLOBALS['wpcom_get_site_purchases_test_value'] = array(
			(object) array(
				'product_slug' => 'personal-bundle',
				'product_type' => 'bundle',
			),
		);
		Functions\expect( 'ExPlat\assign_current_user' )->never();
		$this->use_build();
		$this->set_admin_request_to( Test_Agent_Teaser_AI_Editor_Page::get_page_url() );

		Test_Agent_Teaser_AI_Editor_Page::init();

		$this->assertFalse( has_action( 'admin_menu', array( Test_Agent_Teaser_AI_Editor_Page::class, 'register_page' ) ) );

		add_filter(
			'wp_redirect',
			/** @return never */
			static function ( $location ) {
				throw new \RuntimeException( $location );
			}
		);
		$this->expectExceptionMessage( admin_url( 'site-editor.php' ) );

		do_action( $action );
	}

	/**
	 * Data provider for test_a_visit_it_cannot_serve_goes_to_the_site_editor.
	 *
	 * @return array
	 */
	public static function denials() {
		return array(
			'not allowed'                 => array( 'admin_page_access_denied' ),
			'not found, on WordPress 7.2' => array( 'wp_admin_page_not_found' ),
		);
	}

	/**
	 * Other pages keep core's answer, the Site Editor the visit goes to included, so it cannot loop.
	 *
	 * @dataProvider other_pages
	 *
	 * @param string $path The address of the request, relative to wp-admin.
	 */
	#[DataProvider( 'other_pages' )]
	public function test_other_pages_keep_cores_answer( $path ) {
		$this->set_admin_request_to( admin_url( $path ) );

		Test_Agent_Teaser_AI_Editor_Page::init();

		$this->assertFalse( has_action( 'admin_page_access_denied', array( Test_Agent_Teaser_AI_Editor_Page::class, 'redirect_to_site_editor' ) ) );
		$this->assertFalse( has_action( 'wp_admin_page_not_found', array( Test_Agent_Teaser_AI_Editor_Page::class, 'redirect_to_site_editor' ) ) );
	}

	/**
	 * Data provider for test_other_pages_keep_cores_answer.
	 *
	 * @return array
	 */
	public static function other_pages() {
		return array(
			'the Site Editor'         => array( 'site-editor.php' ),
			'another Appearance page' => array( 'themes.php?page=something-else' ),
		);
	}

	/**
	 * The button goes to the plans step, which returns after checkout to the paid plans' AI Editor link (the
	 * Site Editor in easy mode with the agent open, here for a site without a static front page), and to this
	 * page, at its menu item's address, when the upgrade is abandoned.
	 */
	public function test_initial_state_links_to_the_plans_step() {
		$this->assertSame( admin_url( 'themes.php?page=wpcom-ai-editor' ), WPCOM_Agent_Teaser_AI_Editor_Page::get_page_url() );

		$state = WPCOM_Agent_Teaser_AI_Editor_Page::get_initial_state();

		$this->assertSame( array( 'upgradeUrl', 'videoUrl', 'posterUrl', 'tourUrl' ), array_keys( $state ) );
		$this->assertSame( '/setup/plan-upgrade', wp_parse_url( $state['upgradeUrl'], PHP_URL_PATH ) );

		$query = self::query_of( $state['upgradeUrl'] );

		$this->assertSame( 'agent-discovery-ai-editor', $query['source'] );
		$this->assertSame( admin_url( 'site-editor.php?canvas=edit&easy-mode=true&ai-open=true' ), $query['redirect_to'] );
		$this->assertSame( admin_url( 'themes.php?page=wpcom-ai-editor' ), $query['cancel_to'] );
	}

	/**
	 * The page gets the teaser's video, poster and tour links.
	 */
	public function test_initial_state_carries_the_teaser_content() {
		$state   = WPCOM_Agent_Teaser_AI_Editor_Page::get_initial_state();
		$content = WPCOM_Agent_Teaser::get_content();

		$this->assertSame( $content['video_url'], $state['videoUrl'] );
		$this->assertSame( $content['poster_url'], $state['posterUrl'] );
		$this->assertSame( $content['tour_url'], $state['tourUrl'] );
	}

	/**
	 * The page is not a Jetpack dashboard, so it stays out of the admin shell, even on Simple, where
	 * the base class would add it.
	 */
	public function test_stays_out_of_the_jetpack_admin_shell() {
		Constants::set_constant( 'IS_WPCOM', true );

		$this->assertSame( array(), WPCOM_Agent_Teaser_AI_Editor_Page::add_admin_shell_member( array() ) );
	}
}
