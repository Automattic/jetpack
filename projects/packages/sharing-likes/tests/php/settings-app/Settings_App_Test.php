<?php
/**
 * Tests for loading the React version of Settings > Sharing.
 *
 * @package automattic/jetpack-sharing-likes
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Sharing_Likes\Settings_App;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Sharing_Likes\Settings\Section_Environment;
use Automattic\Jetpack\Sharing_Likes\Settings\Settings_Page;
use Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/../lib/class-sharing-service.php';
require_once __DIR__ . '/../lib/trait-section-environment.php';

/**
 * @covers \Automattic\Jetpack\Sharing_Likes\Settings_App\Settings_App
 */
#[CoversClass( Settings_App::class )]
class Settings_App_Test extends BaseTestCase {

	use Section_Environment;

	private const FIXTURE_BUILD = __DIR__ . '/../fixtures/wp-build/build.php';

	private const RENDER_FUNCTION = 'jetpack_sharing_likes_jetpack_sharing_settings_wp_admin_render_page';

	/**
	 * Start from a connected site with an administrator on the Sharing page.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_up_site();
		$this->given_connection( true );
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'sharing_app_admin',
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);
		set_current_screen( 'settings_page_sharing' );
		$_GET['page'] = Settings_Page::SLUG;

		// wp-admin/includes/menu.php sets this before `admin_menu`; without it the page hooks `admin_page_sharing`.
		$GLOBALS['admin_page_hooks'] = array( 'options-general.php' => 'settings' );
	}

	/**
	 * Undo the request, the hooks and the statics `load()` sets.
	 */
	public function tear_down() {
		global $submenu, $_registered_pages, $admin_page_hooks;

		$_GET = array();
		unset( $GLOBALS['current_screen'] );
		wp_set_current_user( 0 );

		$this->tear_down_site();
		Constants::clear_constants();
		Jetpack_Options::delete_option( 'active_modules' );
		delete_option( 'default_comment_status' );

		remove_all_filters( Settings_App::FILTER );
		remove_all_filters( 'jetpack_admin_js_script_data' );
		remove_all_filters( 'jetpack_is_private_site' );
		\Automattic\Jetpack\Status\Cache::clear();
		remove_all_filters( 'jetpack_disable_twitter_cards' );
		remove_all_actions( 'admin_enqueue_scripts' );
		remove_all_actions( 'admin_init' );
		remove_all_actions( 'settings_page_sharing' );
		remove_all_actions( 'rest_api_init' );
		$GLOBALS['wp_rest_server'] = null;
		unset( $GLOBALS['wp_scripts'] );

		$this->set_static( Settings_App::class, 'loaded', false );
		$this->set_static( Settings_App::class, 'original_screen_id', null );
		$this->set_static( Settings_App::class, 'original_pagenow', null );
		foreach ( array(
			'requested'            => array(),
			'hooked'               => false,
			'wp_version_threshold' => '7.0',
		) as $name => $value ) {
			$this->set_static( WP_Build_Polyfills::class, $name, $value );
		}

		$submenu           = array();
		$_registered_pages = array();
		$admin_page_hooks  = array();

		parent::tear_down();
	}

	/**
	 * The polyfills force-replace core script handles, so loading anywhere else breaks other screens.
	 *
	 * @param bool|null   $filter What the filter returns, or null to leave it unhooked.
	 * @param string|null $page   The `page` query argument.
	 * @param bool        $admin  Whether this is a wp-admin request.
	 * @param bool        $loads  Expected result.
	 * @dataProvider provide_requests
	 */
	#[DataProvider( 'provide_requests' )]
	public function test_should_load_only_on_the_sharing_page_unless_filtered_off( ?bool $filter, ?string $page, bool $admin, bool $loads ): void {
		if ( null !== $filter ) {
			add_filter( Settings_App::FILTER, $filter ? '__return_true' : '__return_false' );
		}
		$_GET = null === $page ? array() : array( 'page' => $page );
		if ( ! $admin ) {
			unset( $GLOBALS['current_screen'] );
		}

		$this->assertSame( $loads, Settings_App::should_load() );
	}

	/**
	 * Requests and whether they load the app.
	 *
	 * @return array<string, array{?bool, ?string, bool, bool}>
	 */
	public static function provide_requests(): array {
		return array(
			'default, Sharing page'     => array( null, 'sharing', true, true ),
			'filter off'                => array( false, 'sharing', true, false ),
			'another settings page'     => array( null, 'jetpack', true, false ),
			'no page argument'          => array( null, null, true, false ),
			'not wp-admin (admin-menu)' => array( null, 'sharing', false, false ),
		);
	}

	/**
	 * Until the build loads, the menu keeps the PHP screen.
	 */
	public function test_menu_keeps_the_php_screen_until_the_build_loads(): void {
		Settings_Page::register_menu();

		$this->assertNotFalse( has_action( 'settings_page_sharing', array( Settings_Page::class, 'render' ) ) );
	}

	/**
	 * Once the build loads, the same slug renders the app.
	 */
	public function test_menu_renders_the_app_once_the_build_loads(): void {
		Settings_App::load( self::FIXTURE_BUILD );
		Settings_Page::register_menu();

		$this->assertNotFalse( has_action( 'settings_page_sharing', self::RENDER_FUNCTION ) );
		$this->assertFalse( has_action( 'settings_page_sharing', array( Settings_Page::class, 'render' ) ) );
	}

	/**
	 * An unbuilt checkout gets the PHP screen, not a blank page, and nothing else changes.
	 */
	public function test_a_missing_build_changes_nothing(): void {
		Settings_App::load( __DIR__ . '/does-not-exist/build.php' );

		$this->assertNull( Settings_App::render_callback() );
		$this->assertSame( array(), WP_Build_Polyfills::get_consumers() );
		$this->assertFalse( has_filter( 'jetpack_admin_js_script_data', array( Settings_App::class, 'add_script_data' ) ) );
	}

	/**
	 * A build that lacks the page's render function keeps the PHP screen and leaves core's scripts alone.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_partial_build_changes_nothing(): void {
		$this->assertFalse( function_exists( self::RENDER_FUNCTION ), 'Another test already loaded the full fixture.' );

		Settings_App::load( __DIR__ . '/../fixtures/wp-build-partial/build.php' );

		$this->assertNull( Settings_App::render_callback() );
		$this->assertSame( array(), WP_Build_Polyfills::get_consumers() );
		$this->assertFalse( has_action( 'admin_enqueue_scripts', array( Settings_App::class, 'alias_screen_id' ) ) );
		$this->assertFalse( has_filter( 'jetpack_admin_js_script_data', array( Settings_App::class, 'add_script_data' ) ) );
	}

	/**
	 * Another settings page loads nothing: no polyfills, no build, no script data.
	 */
	public function test_maybe_load_does_nothing_on_another_page(): void {
		$_GET['page'] = 'general';

		Settings_App::maybe_load();

		$this->assertNull( Settings_App::render_callback() );
		$this->assertSame( array(), WP_Build_Polyfills::get_consumers() );
		$this->assertFalse( has_filter( 'jetpack_admin_js_script_data', array( Settings_App::class, 'add_script_data' ) ) );
	}

	/**
	 * Loading registers the polyfills, the i18n loader, the route preload and the script data.
	 */
	public function test_load_registers_polyfills_i18n_preload_and_script_data(): void {
		Settings_App::load( self::FIXTURE_BUILD );

		$this->assertContains( 'jetpack-sharing-likes', array_merge( ...array_values( WP_Build_Polyfills::get_consumers() ) ) );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( Settings_App::class, 'enqueue_i18n_loader' ) ) );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( Settings_App::class, 'preload_routes' ) ) );
		$this->assertNotFalse( has_filter( 'jetpack_admin_js_script_data', array( Settings_App::class, 'add_script_data' ) ) );
	}

	/**
	 * The generated standalone renderer would take over its page ID outside wp-admin chrome.
	 */
	public function test_load_removes_the_standalone_renderer(): void {
		add_action( 'admin_init', 'jetpack_sharing_likes_jetpack_sharing_settings_intercept_render' );

		Settings_App::load( self::FIXTURE_BUILD );

		$this->assertFalse( has_action( 'admin_init', 'jetpack_sharing_likes_jetpack_sharing_settings_intercept_render' ) );
	}

	/**
	 * Only wp-build's own check may see the aliased ID; JITMs and everything after read the real one.
	 */
	public function test_screen_id_alias_round_trips(): void {
		Settings_App::alias_screen_id();
		$this->assertSame( Settings_App::WP_BUILD_PAGE, get_current_screen()->id );

		Settings_App::restore_screen_id();
		$this->assertSame( 'settings_page_sharing', get_current_screen()->id );
	}

	/**
	 * Settings > Sharing is options-general.php, which wp-build's generated check alone would turn away.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_generated_enqueue_check_passes_on_options_general(): void {
		$GLOBALS['pagenow'] = 'options-general.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		Settings_App::load( self::FIXTURE_BUILD );
		do_action( 'admin_enqueue_scripts', 'settings_page_sharing' );

		$this->assertTrue( $GLOBALS['jetpack_sharing_likes_fixture_enqueued'] ?? false, 'The generated check turned the page away.' );
		$this->assertSame( 'options-general.php', $GLOBALS['pagenow'] );
		$this->assertSame( 'settings_page_sharing', get_current_screen()->id );
	}

	/**
	 * The placement checkboxes need every choice and its label, which `settings.show` does not carry.
	 */
	public function test_script_data_lists_placement_choices_with_labels(): void {
		$choices = Settings_App::add_script_data( array() )['sharing_likes']['placement_choices'];

		$this->assertSame(
			array(
				'value' => 'index',
				'label' => 'Front Page, Archive Pages, and Search Results',
			),
			$choices[0]
		);
		$this->assertContains(
			array(
				'value' => 'post',
				'label' => 'Posts',
			),
			$choices
		);
	}

	/**
	 * A preload keyed by a path the client never requests leaves the first paint waiting on the network.
	 */
	public function test_preload_answers_the_paths_the_client_requests(): void {
		$preload = $this->preloaded_bodies();

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		$api = (string) file_get_contents( dirname( __DIR__, 3 ) . '/src/settings-app/data/api.ts' );
		$this->assertSame( 1, preg_match( "/const BASE = '([^']+)';/", $api, $base ) );
		$this->assertSame( 1, preg_match( '/fetchStatus = \(\) => apiFetch< Status >\( \{ path: `\$\{ BASE \}([^`]+)` \}/', $api, $status ) );
		$this->assertSame( 1, preg_match( '/fetchSettings = \(\) => apiFetch< Settings >\( \{ path: `\$\{ BASE \}([^`]+)` \}/', $api, $settings ) );

		$this->assertSame( array( $base[1] . $status[1], $base[1] . $settings[1] ), array_keys( $preload ) );
	}

	/**
	 * `[]` would reach the client as an array, and `'key' in settings` would stop meaning what it says.
	 */
	public function test_preload_encodes_empty_settings_as_an_object(): void {
		$this->given_connection( false );
		add_filter( 'jetpack_offline_mode', '__return_true' );
		add_filter( 'jetpack_disable_twitter_cards', '__return_true' );

		$preload = $this->preloaded_bodies();

		$this->assertSame( '{}', $preload[ Settings_App::SETTINGS_ROUTE ] );
	}

	/**
	 * Run `preload_routes()` and decode the middleware it adds, keyed by path, with each body as JSON.
	 *
	 * @return array<string, string>
	 */
	private function preloaded_bodies(): array {
		$GLOBALS['wp_rest_server'] = new \WP_REST_Server();
		\Automattic\Jetpack\Sharing_Likes\REST\Endpoints::init();
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );
		wp_register_script( 'wp-api-fetch', 'api-fetch.js', array(), '1', true );

		Settings_App::preload_routes();

		$inline = implode( '', wp_scripts()->get_data( 'wp-api-fetch', 'after' ) );
		$this->assertSame( 1, preg_match( '/createPreloadingMiddleware\( (.*) \) \);$/s', $inline, $json ) );

		$bodies = array();
		foreach ( json_decode( $json[1] ) as $path => $entry ) {
			$bodies[ $path ] = (string) wp_json_encode( $entry->body, JSON_UNESCAPED_SLASHES );
		}
		return $bodies;
	}

	/**
	 * The services list notes the restriction on private sites, as the PHP screen does.
	 */
	public function test_script_data_says_whether_the_site_is_private(): void {
		add_filter( 'jetpack_is_private_site', '__return_true' );
		\Automattic\Jetpack\Status\Cache::clear();

		$this->assertTrue( Settings_App::add_script_data( array() )['sharing_likes']['private_site'] );
	}

	/**
	 * Comment Likes note when new posts start with comments closed, and link to where that is set.
	 *
	 * @dataProvider provide_default_comment_status
	 *
	 * @param string|null $status Value saved to `default_comment_status`.
	 * @param bool        $closed Whether the screen should say comments are closed.
	 */
	#[DataProvider( 'provide_default_comment_status' )]
	public function test_script_data_says_whether_new_posts_close_comments( ?string $status, bool $closed ): void {
		update_option( 'default_comment_status', $status );

		$data = Settings_App::add_script_data( array() )['sharing_likes'];

		$this->assertSame( $closed, $data['comments_closed_by_default'] );
		$this->assertSame( admin_url( 'options-discussion.php' ), $data['discussion_settings_url'] );
	}

	/**
	 * Values saved to `default_comment_status`.
	 *
	 * @return array
	 */
	public static function provide_default_comment_status(): array {
		return array(
			'open'                 => array( 'open', false ),
			'closed'               => array( 'closed', true ),
			// Settings > Discussion passes null for an unticked box, stored as ''. '' itself would be sanitized to 'closed'.
			'unticked in wp-admin' => array( null, true ),
		);
	}

	/**
	 * The data is for the screen's own users only.
	 */
	public function test_script_data_is_not_added_for_users_who_cannot_manage_options(): void {
		wp_set_current_user( 0 );

		$this->assertSame( array(), Settings_App::add_script_data( array() ) );
	}

	/**
	 * Set a private static property.
	 *
	 * @param string $class_name Class.
	 * @param string $name       Property.
	 * @param mixed  $value      Value.
	 */
	private function set_static( string $class_name, string $name, $value ): void {
		$property = new \ReflectionProperty( $class_name, $name );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, $value );
	}
}
