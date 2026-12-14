<?php
namespace Automattic\Jetpack\Stats_Admin;

use Automattic\Jetpack\Admin_UI\Admin_Menu;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Stats\Options as Stats_Options;
use Automattic\Jetpack\Stats_Admin\TestCase as Stats_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * Unit tests for the Dashbaord class.
 *
 * @package automattic/jetpack-stats-admin
 */
class Dashboard_Test extends Stats_TestCase {
	/**
	 * How many site records WordPress.com was asked for.
	 *
	 * @var int
	 */
	private $site_record_requests = 0;

	/**
	 * The plan fetch this test owns, so it can be removed again.
	 *
	 * @var \Closure|null
	 */
	private $site_record_filter;

	/**
	 * The timeout the site record request carried.
	 *
	 * @var int|null
	 */
	private $site_record_timeout;

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		if ( $this->site_record_filter ) {
			remove_filter( 'pre_http_request', $this->site_record_filter, 9 );
			$this->site_record_filter = null;
		}
		remove_filter( 'user_has_cap', array( $this, 'grant_view_stats' ) );
		wp_dequeue_script( 'jp-stats-dashboard' );
		wp_deregister_script( 'jp-stats-dashboard' );
		wp_dequeue_script( 'jp-stats-dashboard-bootstrap' );
		wp_deregister_script( 'jp-stats-dashboard-bootstrap' );
		parent::tearDown();
	}

	/**
	 * Reset the shared menu state Admin_Menu carries between registrations.
	 */
	public function setUp(): void {
		parent::setUp();
		global $menu, $submenu;
		$menu    = array();
		$submenu = array();
		remove_all_filters( 'jetpack_admin_menu_visibility' );
		Admin_Menu::set_visibility_resolver( null );
		// A connected site grants view_stats from the stats package, which this bootstrap
		// does not load, so the menu's own capability would keep every item out.
		add_filter( 'user_has_cap', array( $this, 'grant_view_stats' ) );
		Admin_Menu::reset();
		$this->reset_dashboard();
		wp_dequeue_style( Admin_Menu::HIDE_CORE_NOTICES_HANDLE );
		wp_deregister_style( Admin_Menu::HIDE_CORE_NOTICES_HANDLE );
	}

	/**
	 * Grants view_stats to whoever the test logged in as.
	 *
	 * @param array $caps The current user's capabilities.
	 * @return array
	 */
	public function grant_view_stats( $caps ) {
		$caps['view_stats'] = true;
		return $caps;
	}

	/**
	 * Undoes Dashboard::init(), whose admin_menu hook would otherwise queue Stats again in later tests.
	 */
	private function reset_dashboard() {
		global $wp_filter;

		if ( isset( $wp_filter['admin_menu'] ) ) {
			foreach ( $wp_filter['admin_menu']->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof Dashboard ) {
						remove_action( 'admin_menu', $callback['function'], $priority );
					}
				}
			}
		}

		$initialized = new ReflectionProperty( Dashboard::class, 'initialized' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$initialized->setAccessible( true );
		}
		$initialized->setValue( null, false );
	}

	/**
	 * Fires the two hooks between which the sidebar is built and then trimmed for rendering.
	 */
	private function render_menu() {
		do_action( 'admin_menu' );
		ob_start(); // Core prints head markup on admin_head.
		do_action( 'admin_head' );
		ob_end_clean();
	}

	/**
	 * Returns the slugs currently registered at the sidebar's top level.
	 *
	 * @return array
	 */
	private function get_top_level_slugs() {
		global $menu;

		return array_column( $menu ?? array(), 2 );
	}

	/**
	 * Stats keeps its top level slot, now registered through Admin_Menu.
	 */
	public function test_stats_registers_a_top_level_menu() {
		wp_set_current_user( $this->admin_id );

		( new Dashboard() )->add_wp_admin_menu();
		$this->render_menu();

		$this->assertContains( 'stats', $this->get_top_level_slugs() );
	}

	/**
	 * A host can take Stats out of the sidebar, and the page still loads for links into it.
	 */
	public function test_a_host_can_hide_the_stats_menu() {
		global $_registered_pages, $pagenow, $plugin_page;

		wp_set_current_user( $this->admin_id );
		$_registered_pages = array();
		add_filter(
			'jetpack_admin_menu_visibility',
			function ( $states ) {
				$states['jetpack-stats'] = Admin_Menu::VISIBILITY_HIDDEN;
				return $states;
			}
		);

		( new Dashboard() )->add_wp_admin_menu();
		do_action( 'admin_menu' );

		$pagenow     = 'admin.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$plugin_page = 'stats'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->assertArrayHasKey( 'toplevel_page_stats', $_registered_pages );
		$this->assertTrue( user_can_access_admin_page() );

		ob_start();
		do_action( 'admin_head' );
		ob_end_clean();

		$this->assertNotContains( 'stats', $this->get_top_level_slugs() );

		$pagenow     = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$plugin_page = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * The dashboard renders full bleed, so core notices stacked above it are hidden.
	 */
	public function test_the_stats_page_hides_core_admin_notices() {
		wp_set_current_user( $this->admin_id );

		( new Dashboard() )->add_wp_admin_menu();
		do_action( 'load-toplevel_page_stats' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- core's own hook name.

		$this->assertTrue( wp_style_is( Admin_Menu::HIDE_CORE_NOTICES_HANDLE, 'enqueued' ) );
	}

	/**
	 * The page still does its own set-up when the screen loads.
	 */
	public function test_the_stats_page_runs_admin_init_on_load() {
		wp_set_current_user( $this->admin_id );

		$dashboard = new Dashboard();
		$dashboard->add_wp_admin_menu();

		$this->assertNotFalse( has_action( 'load-toplevel_page_stats', array( $dashboard, 'admin_init' ) ) );
	}

	/**
	 * Test that init sets $initialized.
	 */
	public function test_init_sets_initialized() {
		Dashboard::init();

		$rp = new ReflectionProperty( Dashboard::class, 'initialized' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$rp->setAccessible( true );
		}
		$this->assertTrue( $rp->getValue() );
	}

	/**
	 * Test has root dom.
	 */
	public function test_render() {
		$this->expectOutputRegex( '/<div id="wpcom" class="jp-stats-dashboard".*>/i' );
		( new Dashboard() )->render();
	}

	/**
	 * The view count decides when to ask what the user makes of the dashboard, so a page that
	 * only offered them a plan must not count towards it.
	 */
	public function test_render_does_not_count_views_before_the_site_is_connected() {
		$this->disconnect_site();

		$this->expectOutputRegex( '/<div id="wpcom"/i' );
		( new Dashboard() )->render();

		$this->assertSame( 0, intval( Stats_Options::get_option( 'views' ) ) );
	}

	/**
	 * The app is served from our CDN and cannot bundle the connection package, so it registers the
	 * site through the connection REST API using the state printed alongside it.
	 */
	public function test_load_admin_scripts_prints_the_connection_state() {
		$this->disconnect_site();

		( new Dashboard() )->load_admin_scripts();

		$inline_scripts = implode( '', (array) wp_scripts()->get_data( 'jp-stats-dashboard', 'before' ) );

		$this->assertStringContainsString( 'JP_CONNECTION_INITIAL_STATE', $inline_scripts );
	}

	/**
	 * A connected site reads connection status over REST, so the blob is not printed there.
	 */
	public function test_load_admin_scripts_does_not_print_the_connection_state_when_connected() {
		( new Dashboard() )->load_admin_scripts();

		$inline_scripts = implode( '', (array) wp_scripts()->get_data( 'jp-stats-dashboard', 'before' ) );

		$this->assertStringNotContainsString( 'JP_CONNECTION_INITIAL_STATE', $inline_scripts );
	}

	/**
	 * The bootstrap that loads the icon sprite is no longer part of the page markup, so it has to
	 * reach the page through the script queue.
	 */
	public function test_load_admin_scripts_enqueues_the_bootstrap() {
		( new Dashboard() )->load_admin_scripts();

		$inline_scripts = implode( '', (array) wp_scripts()->get_data( 'jp-stats-dashboard-bootstrap', 'after' ) );

		$this->assertTrue( wp_script_is( 'jp-stats-dashboard-bootstrap', 'enqueued' ) );
		$this->assertStringContainsString( 'gridicons', $inline_scripts );
	}

	/**
	 * The bootstrap runs on jQuery, which the Odyssey bundle does not depend on, so it has to say
	 * so itself rather than rely on another admin feature having loaded it.
	 */
	public function test_bootstrap_declares_its_jquery_dependency() {
		( new Dashboard() )->load_admin_scripts();

		$this->assertContains( 'jquery', wp_scripts()->registered['jp-stats-dashboard-bootstrap']->deps );
	}

	/**
	 * The dashboard markup carries no script tag of its own.
	 */
	public function test_render_prints_no_script_tag() {
		ob_start();
		( new Dashboard() )->render();
		$output = ob_get_clean();

		$this->assertStringNotContainsString( '<script', $output );
	}

	/**
	 * Once connected the dashboard is a reporting page, open to anyone allowed to see stats.
	 */
	public function test_capability_when_connected() {
		$this->assertSame( 'view_stats', $this->get_capability() );
	}

	/**
	 * Before that it offers a plan and connects the site, which only a user who can manage the
	 * connection can act on.
	 */
	public function test_capability_when_not_connected() {
		$this->disconnect_site();

		$this->assertSame( 'jetpack_connect', $this->get_capability() );
	}

	/**
	 * Read the capability the dashboard menu is registered with.
	 *
	 * @return string
	 */
	private function get_capability() {
		$dashboard = new Dashboard();
		$method    = new \ReflectionMethod( $dashboard, 'get_capability' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( $dashboard );
	}

	/**
	 * Answer the site record fetch with a Personal plan, counting the requests it takes.
	 */
	private function serve_a_personal_plan() {
		$this->site_record_filter = function ( $response, $parsed_args, $url ) {
			if ( strpos( $url, '/sites/999?' ) === false ) {
				return $response;
			}

			++$this->site_record_requests;
			$this->site_record_timeout = isset( $parsed_args['timeout'] ) ? (int) $parsed_args['timeout'] : null;

			return array(
				'response' => array(
					'code'    => 200,
					'message' => 'ok',
				),
				'body'     => '{"plan":{"product_slug":"personal-bundle","features":{"active":["stats-paid"]}}}',
			);
		};

		add_filter( 'pre_http_request', $this->site_record_filter, 9, 3 );
	}

	/**
	 * A site that never stored a plan would print the paywalls of a free site, and the app cannot
	 * correct that for itself, so opening the page fetches the plan first. See STATS-475.
	 */
	public function test_opening_the_page_fills_an_empty_plan_cache() {
		$this->serve_a_personal_plan();

		( new Dashboard() )->admin_init();

		$this->assertSame( 1, $this->site_record_requests );
		$this->assertSame( array( 'stats-paid' ), Current_Plan::get()['features']['active'] );

		// The client always sends a timeout of its own, so `http_request_timeout` cannot cap this
		// and the request has to carry the cap itself.
		$this->assertSame( 5, $this->site_record_timeout );
	}

	/**
	 * WordPress.com can keep answering without a plan, so the fetch is throttled rather than
	 * repeated on every load of the page.
	 */
	public function test_the_plan_is_not_fetched_again_within_the_throttle() {
		$this->site_record_filter = function ( $response, $parsed_args, $url ) {
			if ( strpos( $url, '/sites/999?' ) === false ) {
				return $response;
			}

			++$this->site_record_requests;

			return array(
				'response' => array(
					'code'    => 200,
					'message' => 'ok',
				),
				'body'     => '{}',
			);
		};
		add_filter( 'pre_http_request', $this->site_record_filter, 9, 3 );

		( new Dashboard() )->admin_init();
		$this->reset_plan_caches();
		( new Dashboard() )->admin_init();

		$this->assertSame( 1, $this->site_record_requests );
	}

	/**
	 * A stored plan is fetched again only once it may lack features WordPress.com added since.
	 *
	 * @dataProvider populated_plan_caches
	 *
	 * @param bool $fresh    Whether the plan was received from WordPress.com within the last day.
	 * @param int  $requests Plan fetches expected.
	 */
	#[DataProvider( 'populated_plan_caches' )]
	public function test_a_populated_plan_cache_is_refreshed_only_when_stale( $fresh, $requests ) {
		$this->serve_a_personal_plan();
		$plan = array(
			'product_slug' => 'personal-bundle',
			'features'     => array( 'active' => array( 'stats-paid' ) ),
		);
		if ( $fresh ) {
			Current_Plan::update_from_site_record( array( 'plan' => $plan ) );
		} else {
			update_option( Current_Plan::PLAN_OPTION, $plan, true );
		}
		$this->reset_plan_caches();

		( new Dashboard() )->admin_init();

		$this->assertSame( $requests, $this->site_record_requests );
	}

	/**
	 * Whether the stored plan is fresh, and the plan fetches expected.
	 *
	 * @return array
	 */
	public static function populated_plan_caches() {
		return array(
			'fresh' => array( true, 0 ),
			'stale' => array( false, 1 ),
		);
	}

	/**
	 * A site that answers feature checks from its own registry has nothing to gain from the fetch.
	 */
	public function test_a_site_with_a_feature_registry_does_not_fetch_the_plan() {
		$this->serve_a_personal_plan();
		$this->make_site_atomic();

		( new Dashboard() )->admin_init();

		$this->assertSame( 0, $this->site_record_requests );
	}

	/**
	 * A registry holding nothing is a site whose data has not synced as readily as one that bought
	 * nothing, so it is WordPress.com that has to settle it.
	 */
	public function test_a_site_whose_registry_has_no_purchases_fetches_the_plan() {
		$this->serve_a_personal_plan();
		$this->make_site_atomic();
		$GLOBALS['wpcom_test_site_purchases'] = array();

		( new Dashboard() )->admin_init();

		$this->assertSame( 1, $this->site_record_requests );
	}

	/**
	 * An unconnected site cannot sign the request, and the page it gets offers a plan anyway.
	 */
	public function test_an_unconnected_site_does_not_fetch_the_plan() {
		$this->serve_a_personal_plan();
		$this->disconnect_site();

		( new Dashboard() )->admin_init();

		$this->assertSame( 0, $this->site_record_requests );
		// The guard returns before the throttle is written; a signing failure alone would leave the count at 0 either way.
		$this->assertFalse( get_transient( 'jetpack_stats_admin_plan_refresh' ) );
	}
}
