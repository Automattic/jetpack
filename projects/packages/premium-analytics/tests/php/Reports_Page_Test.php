<?php
/**
 * Tests for the reports page registry, its records, script data and REST route.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use WorDBless\BaseTestCase;
use WP_REST_Request;
use WP_REST_Server;

require_once __DIR__ . '/../../src/reports-pages.php';
require_once __DIR__ . '/traits/trait-analytics-capabilities.php';

/**
 * @covers \Automattic\Jetpack\PremiumAnalytics\Report_Page
 * @covers \Automattic\Jetpack\PremiumAnalytics\Reports_Page
 * @covers \Automattic\Jetpack\PremiumAnalytics\Reports_Page_Registry
 * @covers ::Automattic\Jetpack\PremiumAnalytics\register_reports_page
 * @covers ::Automattic\Jetpack\PremiumAnalytics\get_available_reports_page_records
 * @covers ::Automattic\Jetpack\PremiumAnalytics\configure_reports_pages_script_data
 * @covers ::Automattic\Jetpack\PremiumAnalytics\inject_reports_pages_script_data
 * @covers ::Automattic\Jetpack\PremiumAnalytics\get_reports_page_schema
 * @covers ::Automattic\Jetpack\PremiumAnalytics\get_reports_pages_response
 * @covers ::Automattic\Jetpack\PremiumAnalytics\register_reports_pages_rest_routes
 */
#[CoversClass( Report_Page::class )]
#[CoversClass( Reports_Page::class )]
#[CoversClass( Reports_Page_Registry::class )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\register_reports_page' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\get_available_reports_page_records' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\configure_reports_pages_script_data' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\inject_reports_pages_script_data' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\get_reports_page_schema' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\get_reports_pages_response' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\register_reports_pages_rest_routes' )]
class Reports_Page_Test extends BaseTestCase {
	use Analytics_Capabilities_Trait;

	/**
	 * _doing_it_wrong() method names captured during a test.
	 *
	 * @var string[]
	 */
	private $doing_it_wrong = array();

	/**
	 * Callbacks hooked by the test, removed on tear down so the package's own hooks survive.
	 *
	 * @var array<int, array{0: string, 1: callable, 2: int}>
	 */
	private $hooked = array();

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		register_reports_pages_rest_routes();
		Capabilities::register();

		// The package's own page would join the listings these tests read.
		remove_action( Reports_Page_Registry::REGISTER_ACTION, __NAMESPACE__ . '\\register_default_reports_pages' );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		$instance = new \ReflectionProperty( Reports_Page_Registry::class, 'instance' );
		if ( PHP_VERSION_ID < 80100 ) {
			$instance->setAccessible( true );
		}
		$instance->setValue( null, null );

		foreach ( $this->hooked as list( $hook, $callback, $priority ) ) {
			remove_filter( $hook, $callback, $priority );
		}
		$this->hooked = array();

		remove_all_filters( 'doing_it_wrong_trigger_error' );
		remove_all_actions( 'doing_it_wrong_run' );
		remove_all_filters( 'jetpack_admin_js_script_data' );
		unset( $_GET['page'], $GLOBALS['current_screen'] );
		wp_set_current_user( 0 );
		$this->reset_analytics_capabilities();

		if ( function_exists( __NAMESPACE__ . '\\register_default_reports_pages' ) ) {
			add_action( Reports_Page_Registry::REGISTER_ACTION, __NAMESPACE__ . '\\register_default_reports_pages' );
		}

		parent::tear_down();
	}

	public function test_register_derives_the_path_from_the_id_and_fills_the_defaults() {
		$page = register_reports_page( DASHBOARD_NAME, 'example/products', array( 'label' => 'Products' ) );

		$this->assertInstanceOf( Reports_Page::class, $page );
		$this->assertSame(
			array(
				'id'                => 'example/products',
				'path'              => 'products',
				'label'             => 'Products',
				'dashboard_section' => null,
				'feature'           => null,
				'icon'              => null,
				'controls'          => null,
				'preferences_scope' => 'jetpack-premium-analytics/products-report',
				'default_layout'    => array(),
				'sections'          => array(),
			),
			$page->to_array()
		);
	}

	public function test_a_reports_page_takes_nothing_from_the_entity_scope() {
		$page = register_reports_page(
			DASHBOARD_NAME,
			'example/products',
			array(
				'entity'       => array(
					'kind' => 'postType',
					'name' => 'page',
				),
				'scope_param'  => 'product_id',
				'id_pattern'   => '^[a-z]+$',
				'reports_page' => 'posts',
			)
		);

		$record = $page->to_array();

		$this->assertSame( 'products', $record['path'] );
		$this->assertSame( 'example/products', $record['label'] );
		$this->assertSame( array(), array_intersect( array( 'entity', 'scope_param', 'id_pattern', 'reports_page' ), array_keys( $record ) ) );
	}

	public function test_register_refuses_a_bad_dashboard_an_unnamespaced_id_a_duplicate_id_and_a_duplicate_path() {
		$this->capture_doing_it_wrong();

		$this->assertFalse( register_reports_page( 'Bad Dashboard', 'example/products' ) );
		$this->assertFalse( register_reports_page( DASHBOARD_NAME, 'products' ) );
		$this->assertInstanceOf( Reports_Page::class, register_reports_page( DASHBOARD_NAME, 'example/products' ) );
		$this->assertFalse( register_reports_page( DASHBOARD_NAME, 'example/products' ) );
		$this->assertFalse( register_reports_page( DASHBOARD_NAME, 'other/items', array( 'path' => 'products' ) ) );

		$this->assertCount( 4, $this->doing_it_wrong );
		$this->assertCount( 1, Reports_Page_Registry::get_instance()->get_all_registered( DASHBOARD_NAME ) );
	}

	public function test_a_read_before_init_does_not_hydrate_the_registry() {
		global $wp_actions;
		$init_runs = $wp_actions['init'] ?? null;
		unset( $wp_actions['init'] );

		try {
			$this->capture_doing_it_wrong();
			$calls = 0;
			$this->hook(
				Reports_Page_Registry::REGISTER_ACTION,
				static function () use ( &$calls ) {
					++$calls;
				}
			);

			$this->assertSame( array(), Reports_Page_Registry::get_instance()->get_all_registered( DASHBOARD_NAME ) );
			$this->assertSame( 0, $calls );
			$this->assertNotEmpty( $this->doing_it_wrong );
		} finally {
			if ( null !== $init_runs ) {
				$wp_actions['init'] = $init_runs;
			}
		}
	}

	public function test_the_first_read_after_init_fires_the_action_once_with_the_registry() {
		$calls = array();
		$this->hook(
			Reports_Page_Registry::REGISTER_ACTION,
			static function ( $registry ) use ( &$calls ) {
				$calls[] = $registry;
				$registry->register( DASHBOARD_NAME, 'example/products', array( 'label' => 'Products' ) );
			}
		);

		$registry = Reports_Page_Registry::get_instance();
		$first    = $registry->get_all_registered( DASHBOARD_NAME );
		$second   = $registry->get_all_registered( DASHBOARD_NAME );

		$this->assertSame( array( $registry ), $calls );
		$this->assertSame( array( 'example/products' ), array_keys( $first ) );
		$this->assertSame( $first, $second );
	}

	public function test_sections_carry_their_own_layouts_through_the_reports_page_filter() {
		$seen = array();
		$this->hook(
			REPORTS_PAGE_DEFAULT_LAYOUT_FILTER,
			static function ( $layout, $page_id, $section_slug, $page ) use ( &$seen ) {
				$seen[] = array( $page_id, $section_slug, $page instanceof Reports_Page );
				if ( 'stock' === $section_slug ) {
					$layout[] = get_dashboard_default_widget_instance( 'added', 'example/added', 2 );
				}
				return $layout;
			},
			10,
			4
		);

		$page = register_reports_page(
			DASHBOARD_NAME,
			'example/products',
			array(
				'sections' => array(
					array(
						'slug'           => 'sales',
						'label'          => 'Sales',
						'default_layout' => array( get_dashboard_default_widget_instance( 'a', 'example/a', 1 ) ),
					),
					array(
						'slug'           => 'stock',
						'default_layout' => array( get_dashboard_default_widget_instance( 'b', 'example/b', 1 ) ),
						'controls'       => false,
					),
				),
			)
		);

		$record = $page->to_array();

		$this->assertSame( array(), $record['default_layout'] );
		$this->assertSame( array( 'sales', 'stock' ), array_column( $record['sections'], 'slug' ) );
		$this->assertSame( array( null, array() ), array_column( $record['sections'], 'controls' ) );
		$this->assertSame( array( 'a' ), array_column( $record['sections'][0]['default_layout'], 'uuid' ) );
		$this->assertSame( array( 'b', 'added' ), array_column( $record['sections'][1]['default_layout'], 'uuid' ) );
		$this->assertContains( array( 'example/products', 'stock', true ), $seen );
	}

	public function test_the_rest_schema_names_every_record_and_section_field() {
		$record = register_reports_page( DASHBOARD_NAME, 'example/products', array( 'sections' => array( array( 'slug' => 'sales' ) ) ) )->to_array();
		$schema = get_reports_page_schema();

		$this->assertSame( array_keys( $record ), array_keys( $schema['properties'] ) );
		$this->assertSame( array_keys( $record['sections'][0] ), array_keys( $schema['properties']['sections']['items']['properties'] ) );
	}

	public function test_script_data_lists_the_available_pages_on_the_dashboard_once_one_is_registered() {
		$this->login_as( 'administrator' );
		configure_reports_pages_script_data();
		$_GET['page'] = Analytics::MENU_PAGE_SLUG;
		set_current_screen( 'toplevel_page_' . Analytics::MENU_PAGE_SLUG );

		$before = apply_filters( 'jetpack_admin_js_script_data', array() );
		$this->assertArrayNotHasKey( 'reports_pages', $before['premium_analytics'] ?? array() );

		register_reports_page( DASHBOARD_NAME, 'example/products', array( 'label' => 'Products' ) );
		register_reports_page( DASHBOARD_NAME, 'example/closed', array( 'is_available' => '__return_false' ) );

		$after = apply_filters( 'jetpack_admin_js_script_data', array() );
		$this->assertSame( array( 'example/products' ), array_column( $after['premium_analytics']['reports_pages'], 'id' ) );

		// Every other admin screen loads the same script data, without the pages.
		$_GET['page'] = 'jetpack';
		set_current_screen( 'toplevel_page_jetpack' );
		$this->assertArrayNotHasKey( 'premium_analytics', apply_filters( 'jetpack_admin_js_script_data', array() ) );
	}

	public function test_rest_route_lists_the_available_pages_for_a_dashboard_reader() {
		register_reports_page( DASHBOARD_NAME, 'example/products', array( 'label' => 'Products' ) );

		$anonymous = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/' . DASHBOARD_NAME . '/reports-pages' )
		);
		$this->assertSame( 401, $anonymous->get_status() );

		$this->login_as( 'administrator' );
		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/' . DASHBOARD_NAME . '/reports-pages' )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'example/products' ), array_column( $response->get_data(), 'id' ) );
		$this->assertSame( 'products', $response->get_data()[0]['path'] );
	}

	/**
	 * Hook a callback for the duration of the test.
	 *
	 * @param string   $hook     Hook name.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 * @param int      $args     Accepted arguments.
	 */
	private function hook( $hook, $callback, $priority = 10, $args = 1 ) {
		add_filter( $hook, $callback, $priority, $args );
		$this->hooked[] = array( $hook, $callback, $priority );
	}

	/**
	 * Capture _doing_it_wrong() calls without tripping the suite's failOnWarning gate.
	 */
	private function capture_doing_it_wrong() {
		$this->doing_it_wrong = array();
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		add_action(
			'doing_it_wrong_run',
			function ( $function_name ) {
				$this->doing_it_wrong[] = $function_name;
			}
		);
	}
}
