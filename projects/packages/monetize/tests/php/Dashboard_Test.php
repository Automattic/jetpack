<?php
/**
 * Tests for the Monetize dashboard.
 *
 * @package automattic/jetpack-monetize
 */

namespace Automattic\Jetpack\Monetize;

use Automattic\Jetpack\Admin_UI\Admin_Menu;
use Automattic\Jetpack\Admin_UI\Admin_Shell;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache;
use Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Monetize\Dashboard
 */
#[CoversClass( Dashboard::class )]
class Dashboard_Test extends BaseTestCase {

	/**
	 * Start from an empty menu queue.
	 */
	public function set_up() {
		parent::set_up();
		Admin_Menu::reset();
	}

	/**
	 * Leave no queued items or hooks behind.
	 */
	public function tear_down() {
		Admin_Menu::reset();
		$_GET     = array();
		$_REQUEST = array();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_all_actions( 'admin_menu' );
		remove_all_actions( 'admin_enqueue_scripts' );
		remove_all_filters( 'jetpack_admin_shell_members' );
		remove_all_filters( 'jetpack_newsletter_payment_plans_url' );
		unset( $GLOBALS['submenu']['jetpack'] );
		wp_set_current_user( 0 );
		Constants::clear_constants();
		Cache::clear();
		self::reset_sections();
		self::set_build_index( null );
		parent::tear_down();
	}

	/**
	 * Empty the private section registry.
	 */
	private static function reset_sections() {
		$sections = new \ReflectionProperty( Dashboard::class, 'sections' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$sections->setAccessible( true );
		}
		$sections->setValue( null, array() );
	}

	/**
	 * The constants that identify each host, and whether init() should queue the sidebar item and the REST routes.
	 *
	 * @return array[]
	 */
	public static function provide_hosts() {
		return array(
			'self-hosted' => array( array(), true, true ),
			'Simple'      => array( array( 'IS_WPCOM' => true ), false, false ),
			'Atomic'      => array(
				array(
					'ATOMIC_SITE_ID'       => 1,
					'ATOMIC_CLIENT_ID'     => 2,
					'WPCOMSH__PLUGIN_FILE' => 'wpcomsh.php',
				),
				true,
				true,
			),
		);
	}

	/**
	 * @dataProvider provide_hosts
	 *
	 * @param array $constants Host constants to set.
	 * @param bool  $queued    Whether the sidebar item should be queued.
	 * @param bool  $routes    Whether the REST routes and the admin shell member should be registered.
	 */
	#[DataProvider( 'provide_hosts' )]
	public function test_init_queues_the_item_and_routes_off_simple( $constants, $queued, $routes ) {
		foreach ( $constants as $name => $value ) {
			Constants::set_constant( $name, $value );
		}

		Dashboard::init( array( 'module' => 'monetize' ) );
		$priority = has_action( 'admin_menu', array( Dashboard::class, 'add_menu' ) );

		$this->assertSame( $routes, false !== has_action( 'rest_api_init', array( Dashboard::class, 'register_rest_routes' ) ) );
		$this->assertSame( $routes, false !== has_filter( 'jetpack_admin_shell_members', array( Dashboard::class, 'add_admin_shell_member' ) ), 'The admin shell runs only where the page is a Jetpack menu item.' );

		if ( ! $queued ) {
			$this->assertFalse( $priority );
			return;
		}
		$this->assertIsInt( $priority );
		$this->assertLessThan( 1000, $priority, 'Admin_Menu registers its queued items at 1000.' );

		Dashboard::add_menu();

		$item = Admin_Menu::remove_menu( Dashboard::MENU_SLUG );
		$this->assertSame( array( Dashboard::class, 'render' ), $item['function'] );
		$this->assertSame( 'monetize', $item['args']['module'] );
	}

	/**
	 * Whether the Jetpack menu already has the Monetize item.
	 *
	 * @return array[]
	 */
	public static function provide_jetpack_menus() {
		return array(
			'without the item' => array( false ),
			'with the item'    => array( true ),
		);
	}

	/**
	 * @dataProvider provide_jetpack_menus
	 *
	 * @param bool $registered Whether the Jetpack menu already has the item, as Admin_Menu adds it on WoA.
	 */
	#[DataProvider( 'provide_jetpack_menus' )]
	public function test_add_wp_admin_submenu_adds_the_page_under_the_jetpack_menu_once( $registered ) {
		global $submenu;
		$submenu = array( 'jetpack' => array() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$user_id = wp_insert_user(
			array(
				'user_login' => 'monetize-admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		if ( $registered ) {
			Dashboard::add_wp_admin_submenu();
		}

		Dashboard::add_wp_admin_submenu();

		$item = array_values( array_filter( $submenu['jetpack'], fn( $entry ) => Dashboard::MENU_SLUG === $entry[2] ) );
		$this->assertCount( 1, $item );
		$this->assertSame( 'manage_options', $item[0][1] );
		$this->assertNotFalse( has_action( get_plugin_page_hookname( Dashboard::MENU_SLUG, 'jetpack' ), array( Dashboard::class, 'render' ) ) );
	}

	public function test_render_says_so_when_the_build_is_missing() {
		ob_start();
		Dashboard::render();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'could not be loaded because its assets are missing', $output );
	}

	/**
	 * Build indexes that can't render the page.
	 *
	 * @return array[]
	 */
	public static function provide_unusable_builds() {
		return array(
			'no build'    => array( __DIR__ . '/fixtures/missing-build.php' ),
			'stale build' => array( __DIR__ . '/fixtures/stale-build.php' ),
		);
	}

	/**
	 * @dataProvider provide_unusable_builds
	 *
	 * @param string $build_index Path to the build index.
	 */
	#[DataProvider( 'provide_unusable_builds' )]
	public function test_load_wp_build_leaves_core_scripts_alone_without_a_usable_build( $build_index ) {
		$this->assertFalse( Dashboard::load_wp_build( $build_index ) );
		$this->assertFalse( has_action( 'admin_enqueue_scripts', array( Dashboard::class, 'enqueue_i18n_loader' ) ) );
		$this->assertNotContains( 'jetpack-monetize', array_merge( array(), ...array_values( WP_Build_Polyfills::get_consumers() ) ) );
	}

	/**
	 * Runs alone because the fixture defines the render function for the rest of the process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_load_wp_build_wires_a_usable_build_inside_the_screen_alias() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'jetpack_page_jetpack-monetize' );

		$this->assertTrue( Dashboard::load_wp_build( __DIR__ . '/fixtures/usable-build.php' ) );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( Dashboard::class, 'enqueue_i18n_loader' ) ) );
		$this->assertContains( 'jetpack-monetize', array_merge( array(), ...array_values( WP_Build_Polyfills::get_consumers() ) ) );

		do_action( 'admin_enqueue_scripts' );

		$this->assertSame( Dashboard::WP_BUILD_PAGE_ID, $GLOBALS['jetpack_monetize_test_enqueue_screen_id'] );
		$this->assertSame( 'jetpack_page_jetpack-monetize', get_current_screen()->id );
	}

	public function test_admin_shell_skips_monetize_without_a_build() {
		self::set_build_index( __DIR__ . '/fixtures/missing-build.php' );

		$this->assertSame( array(), Dashboard::add_admin_shell_member( array() ) );
	}

	/**
	 * Runs alone because the fixture defines the render function for the rest of the process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_shell_member_loads_the_build_on_another_dashboards_screen() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'jetpack_page_my-jetpack' );
		self::set_build_index( __DIR__ . '/fixtures/usable-build.php' );
		add_filter( 'jetpack_admin_shell_members', array( Dashboard::class, 'add_admin_shell_member' ) );

		$members = Admin_Shell::get_members();
		$this->assertArrayHasKey( Dashboard::MENU_SLUG, $members );

		$members[ Dashboard::MENU_SLUG ]['load']();
		$this->assertContains( 'jetpack-monetize', array_merge( array(), ...array_values( WP_Build_Polyfills::get_consumers() ) ) );

		do_action( 'admin_enqueue_scripts' );
		$this->assertSame( 'jetpack_page_my-jetpack', $GLOBALS['jetpack_monetize_test_enqueue_screen_id'] );
	}

	/**
	 * Point the dashboard at a build index, or back at the package build with null.
	 *
	 * @param string|null $path Build index path.
	 */
	private static function set_build_index( $path ) {
		$property = new \ReflectionProperty( Dashboard::class, 'wp_build_index' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, $path );
	}

	/**
	 * Requested `page` values and whether each is the dashboard's.
	 *
	 * @return array[]
	 */
	public static function provide_page_requests() {
		return array(
			'the Monetize page' => array( Dashboard::MENU_SLUG, true ),
			'another page'      => array( 'jetpack', false ),
			'no page'           => array( null, false ),
		);
	}

	/**
	 * @dataProvider provide_page_requests
	 *
	 * @param string|null $page     The requested `page`, or null for none.
	 * @param bool        $expected Whether the request is for the dashboard.
	 */
	#[DataProvider( 'provide_page_requests' )]
	public function test_is_dashboard_request_matches_only_the_monetize_page( $page, $expected ) {
		if ( null !== $page ) {
			$_GET['page'] = $page;
		}

		$this->assertSame( $expected, Dashboard::is_dashboard_request() );
	}

	/**
	 * Tabs and the admin path that opens each; wp-build's router reads the search from `p`, never `&tab=`.
	 *
	 * @return array[]
	 */
	public static function provide_tab_urls() {
		return array(
			'Overview, the bare page' => array( 'overview', 'admin.php?page=jetpack-monetize' ),
			'another tab'             => array( 'settings', 'admin.php?page=jetpack-monetize&p=%2F%3Ftab%3Dsettings' ),
		);
	}

	/**
	 * @dataProvider provide_tab_urls
	 *
	 * @param string $tab  The tab's `?tab=` value.
	 * @param string $path The admin path that opens it.
	 */
	#[DataProvider( 'provide_tab_urls' )]
	public function test_get_tab_url_opens_the_tab( $tab, $path ) {
		$this->assertSame( admin_url( $path ), Dashboard::get_tab_url( $tab ) );
	}

	public function test_init_points_newsletter_plans_at_the_payments_tab() {
		Dashboard::init();

		$this->assertSame( Dashboard::get_tab_url( 'payments' ), apply_filters( 'jetpack_newsletter_payment_plans_url', 'https://wordpress.com/earn/payments/example.com' ) );
	}

	public function test_init_registers_each_section_once() {
		$doing_it_wrong = new \ArrayObject();
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		add_action(
			'doing_it_wrong_run',
			function ( $function_name ) use ( $doing_it_wrong ) {
				$doing_it_wrong[] = $function_name;
			}
		);

		Dashboard::init();
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- Running twice is the behavior under test.
		Dashboard::init();

		$this->assertSame( array( 'overview', 'payments', 'subscribers', 'ads' ), array_keys( Dashboard::get_initial_state() ) );
		$this->assertCount( 0, $doing_it_wrong );
	}

	public function test_register_section_refuses_a_taken_key() {
		$doing_it_wrong = new \ArrayObject();
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		add_action(
			'doing_it_wrong_run',
			function ( $function_name ) use ( $doing_it_wrong ) {
				$doing_it_wrong[] = $function_name;
			}
		);

		Dashboard::register_section( $this->section( 'example', array( 'first' => true ) ) );
		Dashboard::register_section( $this->section( 'example', array( 'second' => true ) ) );

		$this->assertEquals( array( 'example' => (object) array( 'first' => true ) ), Dashboard::get_initial_state() );
		$this->assertSame( array( Dashboard::class . '::register_section' ), $doing_it_wrong->getArrayCopy() );
	}

	/**
	 * The request's query args, and the `monetize` script data keys each should end up with.
	 *
	 * @return array[]
	 */
	public static function provide_script_data_pages() {
		$page_data = array( 'other', 'sections', 'upgradeUrl', 'tracks' );
		return array(
			'the Monetize page'                => array( array( 'page' => 'jetpack-monetize' ), $page_data ),
			'another page'                     => array( array( 'page' => 'jetpack' ), array( 'other' ) ),
			'the admin shell loading Monetize' => array(
				array(
					'action' => Admin_Shell::GUEST_ACTION,
					'member' => 'jetpack-monetize',
				),
				$page_data,
			),
			'the admin shell loading another'  => array(
				array(
					'action' => Admin_Shell::GUEST_ACTION,
					'member' => 'my-jetpack',
				),
				array( 'other' ),
			),
		);
	}

	/**
	 * @dataProvider provide_script_data_pages
	 *
	 * @param array    $query    The request's query args.
	 * @param string[] $expected The `monetize` script data keys.
	 */
	#[DataProvider( 'provide_script_data_pages' )]
	public function test_add_script_data_adds_the_page_data_only_where_the_page_loads( $query, $expected ) {
		$_GET     = $query;
		$_REQUEST = $query;
		add_filter( 'wp_doing_ajax', '__return_true' );
		Dashboard::register_section( $this->section( 'example', array( 'title' => 'Ads' ) ) );
		Dashboard::register_section( $this->section( 'empty', array() ) );

		$data = Dashboard::add_script_data( array( 'monetize' => array( 'other' => 1 ) ) );

		$this->assertSame( $expected, array_keys( $data['monetize'] ) );
		if ( isset( $data['monetize']['sections'] ) ) {
			$this->assertSame( '{"example":{"title":"Ads"},"empty":{}}', wp_json_encode( $data['monetize']['sections'], JSON_UNESCAPED_SLASHES ) );
		}
	}

	public function test_upgrade_url_defaults_to_jetpack_pro() {
		$this->assertStringContainsString( 'source=jetpack-monetize-pro-cta', Dashboard::get_upgrade_url() );
	}

	/**
	 * A connection state, and whether the upgrade link should say the user is unlinked and carry a purchase token. Every link returns to the dashboard.
	 *
	 * @return array[]
	 */
	public static function provide_connections() {
		return array(
			'not connected'   => array( 'none', true, false ),
			'site connection' => array( 'site', true, true ),
			'connected user'  => array( 'user', false, false ),
		);
	}

	/**
	 * @dataProvider provide_connections
	 *
	 * @param string $connection     'none', 'site' or 'user'.
	 * @param bool   $unlinked       Whether the link should say the user is unlinked.
	 * @param bool   $purchase_token Whether the link should carry a purchase token.
	 */
	#[DataProvider( 'provide_connections' )]
	public function test_upgrade_url_carries_the_checkout_arguments_for_the_connection( $connection, $unlinked, $purchase_token ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'admin',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		if ( 'none' !== $connection ) {
			\Jetpack_Options::update_option( 'id', 1234 );
			\Jetpack_Options::update_option( 'blog_token', 'blog.secret' );
		}
		if ( 'user' === $connection ) {
			\Jetpack_Options::update_option( 'user_tokens', array( $user_id => 'token.secret.' . $user_id ) );
			\Jetpack_Options::update_option( 'master_user', $user_id );
		}
		( new \Automattic\Jetpack\Connection\Manager() )->reset_connection_status();

		$query = array();
		wp_parse_str( (string) wp_parse_url( Dashboard::get_upgrade_url(), PHP_URL_QUERY ), $query );
		wp_parse_str( $query['query'] ?? '', $checkout );

		$this->assertSame( $unlinked, isset( $checkout['unlinked'] ) );
		$this->assertSame( admin_url( 'admin.php?page=jetpack-monetize' ), $checkout['redirect_to'] );
		$this->assertSame( $purchase_token, ! empty( $checkout['purchasetoken'] ) );
		if ( $purchase_token ) {
			$this->assertSame( \Jetpack_Options::get_option( 'purchase_token' ), $checkout['purchasetoken'] );
		}
	}

	/**
	 * @dataProvider provide_host_upgrade_urls
	 *
	 * @param string $host_url The `url` the host's filter returns.
	 */
	#[DataProvider( 'provide_host_upgrade_urls' )]
	public function test_upgrade_url_follows_the_host( $host_url ) {
		add_filter(
			'jetpack_feature_upgrade',
			function ( $upgrade, $slug ) use ( $host_url ) {
				return Dashboard::UPGRADE_SLUG === $slug ? array( 'url' => $host_url ) : $upgrade;
			},
			10,
			2
		);

		$this->assertSame( $host_url, Dashboard::get_upgrade_url() );
	}

	/**
	 * A host's own plans, and a host that offers the site no upgrade.
	 *
	 * @return array[]
	 */
	public static function provide_host_upgrade_urls() {
		return array(
			'own plans'  => array( 'https://example.com/plans' ),
			'no upgrade' => array( '' ),
		);
	}

	/**
	 * A section with a fixed key and state, and no routes.
	 *
	 * @param string $key   Section key.
	 * @param array  $state Section state.
	 * @return Dashboard_Section
	 */
	private function section( $key, array $state ) {
		return new class( $key, $state ) implements Dashboard_Section {
			/**
			 * Section key.
			 *
			 * @var string
			 */
			private $key;

			/**
			 * Section state.
			 *
			 * @var array
			 */
			private $state;

			/**
			 * @param string $key   Section key.
			 * @param array  $state Section state.
			 */
			public function __construct( $key, array $state ) {
				$this->key   = $key;
				$this->state = $state;
			}

			/** @return string */
			public function get_key() {
				return $this->key;
			}

			/** @return array */
			public function get_state() {
				return $this->state;
			}

			/** @return void */
			public function register_routes() {}
		};
	}
}
