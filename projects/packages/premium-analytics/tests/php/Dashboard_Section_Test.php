<?php
/**
 * Tests for Premium Analytics dashboard sections.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Status\Cache;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;
use WP_REST_Request;
use WP_REST_Server;

require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once __DIR__ . '/../../src/dashboard-sections.php';
require_once __DIR__ . '/../../src/default-dashboard-sections.php';
require_once __DIR__ . '/traits/trait-analytics-capabilities.php';

/**
 * Tests for Premium Analytics dashboard sections.
 */
class Dashboard_Section_Test extends BaseTestCase {

	use Analytics_Capabilities_Trait;

	/**
	 * Counter for unique test user logins.
	 *
	 * @var int
	 */
	private static $user_count = 0;

	/**
	 * _doing_it_wrong() method names captured during a test.
	 *
	 * @var string[]
	 */
	private $doing_it_wrong = array();

	/**
	 * Standalone-module filter callback registered by a test.
	 *
	 * @var callable|null
	 */
	private $available_modules_filter = null;

	/**
	 * Default-layout filter callback registered by a test.
	 *
	 * @var callable|null
	 */
	private $layout_filter = null;

	/**
	 * Registration action callback registered by a test.
	 *
	 * @var callable|null
	 */
	private $registration_callback = null;

	/**
	 * Set up a fresh REST server for each test.
	 */
	public function set_up() {
		parent::set_up();

		Cache::clear();
		$GLOBALS['jpa_test_wpcom_features'] = array();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		register_dashboard_sections_rest_routes();

		// Hooked by the package's entry points in production; the routes under test
		// are gated on the capability it maps.
		Capabilities::register();
	}

	/**
	 * Reset shared section registry state between tests.
	 */
	public function tear_down() {
		$instance = new \ReflectionProperty( Dashboard_Section_Registry::class, 'instance' );
		if ( PHP_VERSION_ID < 80100 ) {
			$instance->setAccessible( true );
		}
		$instance->setValue( null, null );

		remove_all_filters( 'doing_it_wrong_trigger_error' );
		remove_all_actions( 'doing_it_wrong_run' );
		remove_all_filters( SUBSCRIBERS_DASHBOARD_SECTION_AVAILABLE_FILTER );
		remove_all_filters( 'jetpack_admin_js_script_data' );
		remove_all_filters( DASHBOARD_INSERTABLE_WIDGET_TYPES_FILTER );
		delete_option( Enablement_Setting::ENABLED_OPTION );
		delete_option( DASHBOARD_FIRST_VISIT_OPTION );
		unset( $_GET['page'], $GLOBALS['current_screen'] );

		if ( null !== $this->available_modules_filter ) {
			remove_filter( 'jetpack_get_available_standalone_modules', $this->available_modules_filter );
			$this->available_modules_filter = null;
		}

		if ( null !== $this->layout_filter ) {
			remove_filter( DASHBOARD_DEFAULT_LAYOUT_FILTER, $this->layout_filter );
			$this->layout_filter = null;
		}

		if ( null !== $this->registration_callback ) {
			remove_action( Dashboard_Section_Registry::REGISTER_ACTION, $this->registration_callback );
			$this->registration_callback = null;
		}

		// A test may unhook the package's own registrant; the file-scope hook is not re-run.
		if ( false === has_action( Dashboard_Section_Registry::REGISTER_ACTION, __NAMESPACE__ . '\\register_default_dashboard_sections' ) ) {
			add_action( Dashboard_Section_Registry::REGISTER_ACTION, __NAMESPACE__ . '\\register_default_dashboard_sections' );
		}

		Jetpack_Options::delete_option( 'active_modules' );
		Constants::clear_constants();
		Cache::clear();
		$GLOBALS['jpa_test_wpcom_features'] = array();

		// Drops the package's mapping along with any per-user view_stats grant a
		// test added; set_up() hooks the mapping again.
		$this->reset_analytics_capabilities();

		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Mark a Jetpack module as both active and available.
	 *
	 * @param string $slug Module slug.
	 * @return void
	 */
	private function activate_module( $slug ) {
		Jetpack_Options::update_option( 'active_modules', array( $slug ) );

		$this->available_modules_filter = static function ( $modules ) use ( $slug ) {
			$modules[] = $slug;

			return $modules;
		};

		add_filter( 'jetpack_get_available_standalone_modules', $this->available_modules_filter );
	}

	/**
	 * Satisfy every built-in section's own availability check.
	 *
	 * @return void
	 */
	private function enable_every_section() {
		$this->set_admin_user();
		add_filter( SUBSCRIBERS_DASHBOARD_SECTION_AVAILABLE_FILTER, '__return_true' );
	}

	/**
	 * Load the Jetpack class mock for a separate-process test.
	 *
	 * @return void
	 */
	private function fake_jetpack_plugin() {
		require_once __DIR__ . '/mocks/jetpack-plugin-mock.php';
	}

	/**
	 * Capture _doing_it_wrong() calls without tripping the suite's failOnWarning gate.
	 *
	 * @return void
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

	/**
	 * Hook a registration action callback for the duration of the test.
	 *
	 * @param callable $callback Callback receiving the registry.
	 * @return void
	 */
	private function on_registry_hydration( callable $callback ) {
		$this->registration_callback = $callback;
		add_action( Dashboard_Section_Registry::REGISTER_ACTION, $callback );
	}

	/**
	 * Sections can be registered and retrieved.
	 */
	public function test_registers_dashboard_section() {
		$registry = new Dashboard_Section_Registry();
		$layout   = array(
			array(
				'uuid' => 'example-widget',
				'type' => 'example/widget',
			),
		);

		$section = $registry->register(
			'example_dashboard',
			'example/traffic',
			array(
				'label'          => 'Traffic',
				'order'          => 15,
				'default_layout' => $layout,
			)
		);

		$this->assertInstanceOf( Dashboard_Section::class, $section );
		$this->assertSame( $section, $registry->get_registered( 'example_dashboard', 'example/traffic' ) );
		$this->assertSame( 'example_dashboard', $section->dashboard_name );
		$this->assertSame( 'example/traffic', $section->id );
		$this->assertSame( 'traffic', $section->slug );
		$this->assertSame( 'Traffic', $section->label );
		$this->assertSame( 15, $section->order );
		$this->assertSame( Dashboard_Section::DATE_FILTER_RANGE, $section->date_filter );
		$this->assertSame( $layout, $section->get_default_layout() );
	}

	/**
	 * A section carries a heading distinct from its tab label.
	 */
	public function test_section_accepts_a_title() {
		$registry = new Dashboard_Section_Registry();

		$section = $registry->register(
			'example_dashboard',
			'example/traffic',
			array(
				'label' => 'Traffic',
				'title' => 'Site traffic',
			)
		);

		$this->assertInstanceOf( Dashboard_Section::class, $section );
		$this->assertSame( 'Traffic', $section->label );
		$this->assertSame( 'Site traffic', $section->title );

		$data = $section->to_array();
		$this->assertSame( 'Site traffic', $data['title'] );
	}

	/**
	 * The title stays null when unregistered, so the dashboard can fall back to the label.
	 */
	public function test_section_title_defaults_to_null() {
		$section = new Dashboard_Section( 'example_dashboard', 'example/traffic', array( 'label' => 'Traffic' ) );

		$this->assertNull( $section->title );

		$data = $section->to_array();
		$this->assertNull( $data['title'] );
	}

	/**
	 * An empty string registers as "no copy" rather than an empty heading.
	 */
	public function test_section_normalises_an_empty_title_to_null() {
		$section = new Dashboard_Section(
			'example_dashboard',
			'example/traffic',
			array(
				'label' => 'Traffic',
				'title' => '',
			)
		);

		$this->assertNull( $section->title );
	}

	/**
	 * A section can opt into the year date filter.
	 */
	public function test_section_accepts_the_year_date_filter() {
		$registry = new Dashboard_Section_Registry();

		$section = $registry->register(
			'example_dashboard',
			'example/insights',
			array( 'date_filter' => Dashboard_Section::DATE_FILTER_YEAR )
		);

		$this->assertInstanceOf( Dashboard_Section::class, $section );
		$this->assertSame( Dashboard_Section::DATE_FILTER_YEAR, $section->date_filter );
		$this->assertSame( Dashboard_Section::DATE_FILTER_YEAR, $section->to_array()['date_filter'] );
	}

	/**
	 * A section can hand the date control to its widgets and keep its surface.
	 */
	public function test_section_can_opt_out_of_the_header_date_control() {
		$registry = new Dashboard_Section_Registry();

		$section = $registry->register(
			'example_dashboard',
			'example/ads',
			array(
				'date_filter'         => Dashboard_Section::DATE_FILTER_RANGE,
				'date_filter_options' => array(
					'with_header_date_control' => false,
					'with_date_comparison'     => false,
				),
			)
		);

		$this->assertInstanceOf( Dashboard_Section::class, $section );

		$this->assertSame( Dashboard_Section::DATE_FILTER_RANGE, $section->date_filter );
		$this->assertSame(
			array(
				'with_date_comparison'         => false,
				'with_header_date_control'     => false,
				'with_header_interval_control' => true,
			),
			$section->to_array()['date_filter_options']
		);
	}

	/**
	 * Placement and comparison are independent: a widget-hosted control can
	 * still offer comparison.
	 */
	public function test_section_can_move_the_date_control_without_dropping_comparison() {
		$section = new Dashboard_Section(
			'example_dashboard',
			'example/ads',
			array( 'date_filter_options' => array( 'with_header_date_control' => false ) )
		);

		$this->assertSame(
			array(
				'with_date_comparison'         => true,
				'with_header_date_control'     => false,
				'with_header_interval_control' => true,
			),
			$section->to_array()['date_filter_options']
		);
	}

	/**
	 * An unrecognized date filter keeps the default instead of reaching the dashboard.
	 */
	public function test_section_ignores_unknown_date_filter() {
		$section = new Dashboard_Section(
			'example_dashboard',
			'example/traffic',
			array( 'date_filter' => 'fortnight' )
		);

		$this->assertSame( Dashboard_Section::DATE_FILTER_RANGE, $section->date_filter );
	}

	/**
	 * Sections default to the date-range filter when the arg is omitted.
	 */
	public function test_section_defaults_to_the_range_date_filter() {
		$section = new Dashboard_Section( 'example_dashboard', 'example/traffic' );

		$this->assertSame( Dashboard_Section::DATE_FILTER_RANGE, $section->date_filter );
		$this->assertSame( 'range', $section->to_array()['date_filter'] );
	}

	/**
	 * The built-in Insights section offers the year date filter; the rest keep the range.
	 */
	public function test_built_in_sections_declare_their_date_filters() {
		$this->enable_every_section();

		register_default_dashboard_sections();

		$this->assertSame(
			array(
				'traffic'     => Dashboard_Section::DATE_FILTER_RANGE,
				'insights'    => Dashboard_Section::DATE_FILTER_YEAR,
				'subscribers' => Dashboard_Section::DATE_FILTER_RANGE,
			),
			array_column(
				array_map(
					static function ( Dashboard_Section $section ) {
						return $section->to_array();
					},
					get_available_dashboard_sections( DASHBOARD_NAME )
				),
				'date_filter',
				'slug'
			)
		);
	}

	/**
	 * A section can turn off an optional date-filter control.
	 */
	public function test_section_accepts_date_filter_options() {
		$section = new Dashboard_Section(
			'example_dashboard',
			'example/insights',
			array(
				'date_filter_options' => array(
					'with_date_comparison'         => false,
					'with_header_interval_control' => false,
				),
			)
		);

		$this->assertSame(
			array(
				'with_date_comparison'         => false,
				'with_header_date_control'     => true,
				'with_header_interval_control' => false,
			),
			$section->date_filter_options
		);
		$this->assertSame(
			array(
				'with_date_comparison'         => false,
				'with_header_date_control'     => true,
				'with_header_interval_control' => false,
			),
			$section->to_array()['date_filter_options']
		);
	}

	/**
	 * Unknown options are dropped and known ones normalised to booleans.
	 */
	public function test_section_normalises_date_filter_options() {
		$section = new Dashboard_Section(
			'example_dashboard',
			'example/traffic',
			array(
				'date_filter_options' => array(
					'with_date_comparison' => 1,
					'with_moon_phase'      => true,
				),
			)
		);

		$this->assertSame(
			array(
				'with_date_comparison'         => true,
				'with_header_date_control'     => true,
				'with_header_interval_control' => true,
			),
			$section->date_filter_options
		);
	}

	/**
	 * Every optional control is offered when the arg is omitted.
	 */
	public function test_section_defaults_to_offering_every_date_filter_option() {
		$section = new Dashboard_Section( 'example_dashboard', 'example/traffic' );

		$this->assertSame(
			array(
				'with_date_comparison'         => true,
				'with_header_date_control'     => true,
				'with_header_interval_control' => true,
			),
			$section->to_array()['date_filter_options']
		);
	}

	/**
	 * Insights and Subscribers move their date control to widgets and disable comparison.
	 */
	public function test_built_in_sections_declare_their_date_filter_options() {
		$this->enable_every_section();

		register_default_dashboard_sections();

		$this->assertSame(
			array(
				'traffic'     => array(
					'with_date_comparison'         => true,
					'with_header_date_control'     => true,
					'with_header_interval_control' => false,
				),
				'insights'    => array(
					'with_date_comparison'         => false,
					'with_header_date_control'     => false,
					'with_header_interval_control' => true,
				),
				'subscribers' => array(
					'with_date_comparison'         => false,
					'with_header_date_control'     => false,
					'with_header_interval_control' => true,
				),
			),
			array_column(
				array_map(
					static function ( Dashboard_Section $section ) {
						return $section->to_array();
					},
					get_available_dashboard_sections( DASHBOARD_NAME )
				),
				'date_filter_options',
				'slug'
			)
		);
	}

	/**
	 * The site sections render at once. Store data waits on the sync from its own package.
	 */
	public function test_built_in_sections_do_not_require_the_sync() {
		$this->enable_every_section();

		register_default_dashboard_sections();

		$this->assertSame(
			array(
				'traffic'     => false,
				'insights'    => false,
				'subscribers' => false,
			),
			array_column(
				array_map(
					static function ( Dashboard_Section $section ) {
						return $section->to_array();
					},
					get_available_dashboard_sections( DASHBOARD_NAME )
				),
				'requires_sync',
				'slug'
			)
		);
	}

	/**
	 * The analytics sections carry their own heading.
	 */
	public function test_built_in_sections_declare_their_headings() {
		$this->enable_every_section();

		register_default_dashboard_sections();

		$sections = array_map(
			static function ( Dashboard_Section $section ) {
				return $section->to_array();
			},
			get_available_dashboard_sections( DASHBOARD_NAME )
		);

		$this->assertSame(
			array(
				'traffic'     => 'Site traffic',
				'insights'    => 'Site insights',
				'subscribers' => 'Subscribers stats',
			),
			array_column( $sections, 'title', 'slug' )
		);
	}

	/**
	 * The sections schema documents the date-filter surfaces and their default.
	 *
	 * `routes/dashboard/config/date-filter.ts` re-declares these and falls back to `range`
	 * silently — widen `DateFilterSurface` there too, or new surfaces won't render.
	 */
	public function test_sections_schema_documents_the_date_filter() {
		$schema = get_dashboard_section_schema();

		$this->assertSame(
			array(
				'id',
				'slug',
				'label',
				'title',
				'order',
				'date_filter',
				'date_filter_options',
				'requires_sync',
				'notice',
				'default_layout',
				'insertable_widget_types',
			),
			array_keys( $schema['properties'] )
		);
		$this->assertSame(
			array( 'range', 'year' ),
			$schema['properties']['date_filter']['enum']
		);
		$this->assertSame( 'array', $schema['properties']['insertable_widget_types']['type'] );
		$this->assertSame( array( 'type' => 'string' ), $schema['properties']['insertable_widget_types']['items'] );
		$this->assertSame( array(), $schema['properties']['insertable_widget_types']['default'] );
		$this->assertSame( 'range', $schema['properties']['date_filter']['default'] );
		$this->assertSame(
			array( 'with_date_comparison', 'with_header_date_control', 'with_header_interval_control' ),
			array_keys( $schema['properties']['date_filter_options']['properties'] )
		);
		$this->assertTrue(
			$schema['properties']['date_filter_options']['properties']['with_date_comparison']['default']
		);
		$this->assertTrue(
			$schema['properties']['date_filter_options']['properties']['with_header_date_control']['default']
		);
		$this->assertTrue(
			$schema['properties']['date_filter_options']['properties']['with_header_interval_control']['default']
		);
	}

	/**
	 * Registration is rejected for dashboard names that break the route grammar.
	 */
	public function test_register_rejects_invalid_dashboard_name() {
		$registry = new Dashboard_Section_Registry();

		$this->capture_doing_it_wrong();

		$this->assertFalse( $registry->register( 'Invalid Name', 'example/traffic' ) );
		$this->assertNotEmpty( $this->doing_it_wrong );
		$this->assertNull( $registry->get_registered( 'Invalid Name', 'example/traffic' ) );
	}

	/**
	 * Registration is rejected for section IDs that lack a namespace prefix.
	 */
	public function test_register_rejects_invalid_section_id() {
		$registry = new Dashboard_Section_Registry();

		$this->capture_doing_it_wrong();

		$this->assertFalse( $registry->register( 'example_dashboard', 'traffic' ) );
		$this->assertNotEmpty( $this->doing_it_wrong );
		$this->assertNull( $registry->get_registered( 'example_dashboard', 'traffic' ) );
	}

	/**
	 * A section that is already registered cannot be registered again.
	 */
	public function test_register_rejects_duplicate_section() {
		$registry = new Dashboard_Section_Registry();

		$first = $registry->register( 'example_dashboard', 'example/traffic', array( 'label' => 'Traffic' ) );
		$this->assertInstanceOf( Dashboard_Section::class, $first );

		$this->capture_doing_it_wrong();

		$this->assertFalse( $registry->register( 'example_dashboard', 'example/traffic', array( 'label' => 'Duplicate' ) ) );
		$this->assertNotEmpty( $this->doing_it_wrong );
		$this->assertSame( $first, $registry->get_registered( 'example_dashboard', 'example/traffic' ) );
	}

	/**
	 * Two ids may not share a slug: the client keys tabs and stored layouts by it.
	 */
	public function test_register_rejects_a_duplicate_slug() {
		$this->capture_doing_it_wrong();

		$first  = register_dashboard_section( 'slug_dashboard', 'wordads/ads', array( 'label' => 'Ads' ) );
		$second = register_dashboard_section( 'slug_dashboard', 'analytics/ads', array( 'label' => 'Ads again' ) );

		$this->assertInstanceOf( Dashboard_Section::class, $first );
		$this->assertFalse( $second );
		$this->assertNull( get_registered_dashboard_section( 'slug_dashboard', 'analytics/ads' ) );
		$this->assertSame( array( Dashboard_Section_Registry::class . '::register' ), $this->doing_it_wrong );
	}

	/**
	 * The dashboard redirects `?section=settings` to the Settings page.
	 */
	public function test_register_rejects_the_settings_slug() {
		$this->capture_doing_it_wrong();

		$section = register_dashboard_section( 'slug_dashboard', 'example/settings', array( 'label' => 'Settings' ) );

		$this->assertFalse( $section );
		$this->assertSame( array( Dashboard_Section_Registry::class . '::register' ), $this->doing_it_wrong );
	}

	/**
	 * Non-array section arguments are ignored and defaults are retained.
	 */
	public function test_section_ignores_non_array_args() {
		// A section without a rule of its own is a Stats reader's.
		$this->set_admin_user();
		// @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal -- Intentionally passing a non-array to exercise the defensive is_array() guard.
		$section = new Dashboard_Section( 'example_dashboard', 'example/traffic', 'not-an-array' );

		$this->assertSame( 'example/traffic', $section->label );
		$this->assertSame( 10, $section->order );
		$this->assertTrue( $section->is_available() );
		$this->assertSame( array(), $section->get_default_layout() );
	}

	/**
	 * Slugs are derived from the section ID segment after the namespace.
	 */
	public function test_section_slug_is_derived_from_id() {
		register_default_dashboard_sections();

		$expected = array(
			'analytics/traffic'     => 'traffic',
			'analytics/insights'    => 'insights',
			'analytics/subscribers' => 'subscribers',
		);

		foreach ( $expected as $id => $slug ) {
			$section = get_registered_dashboard_section( DASHBOARD_NAME, $id );

			$this->assertInstanceOf( Dashboard_Section::class, $section );
			$this->assertSame( $slug, $section->slug );
		}
	}

	/**
	 * A built-in section serves the layout it declared, minus what the site cannot show.
	 *
	 * @dataProvider provide_built_in_section_layouts
	 *
	 * @param string $id       Section identifier.
	 * @param array  $declared The layout the section registers.
	 */
	#[DataProvider( 'provide_built_in_section_layouts' )]
	public function test_built_in_sections_serve_their_declared_layout( $id, $declared ) {
		// Every AI widget is gated on the AI traffic surfaces, so without them the AI section would serve nothing to compare.
		$this->set_admin_user();
		add_filter( 'jetpack_feature_flag_enabled_' . AI_Traffic::FLAG, '__return_true' );
		add_filter( AI_Traffic::AVAILABLE_FILTER, '__return_true' );
		register_default_dashboard_sections();

		$section = get_registered_dashboard_section( DASHBOARD_NAME, $id );

		$this->assertInstanceOf( Dashboard_Section::class, $section );

		$unsupported = get_unsupported_widget_types( get_widget_support_context() );
		$expected    = array_values(
			array_filter(
				$declared,
				static function ( $item ) use ( $unsupported ) {
					return ! in_array( $item['type'], $unsupported, true );
				}
			)
		);

		try {
			$this->assertNotEmpty( $expected );
			$this->assertSame( array_column( $expected, 'uuid' ), array_column( $section->get_default_layout(), 'uuid' ), 'A section serves its declared layout minus what the site cannot show.' );
		} finally {
			remove_all_filters( AI_Traffic::AVAILABLE_FILTER );
			remove_all_filters( 'jetpack_feature_flag_enabled_' . AI_Traffic::FLAG );
		}
	}

	/**
	 * Built-in sections and the layouts they declare.
	 *
	 * @return array[]
	 */
	public static function provide_built_in_section_layouts() {
		return array(
			'traffic'     => array( 'analytics/traffic', get_traffic_section_default_layout() ),
			'insights'    => array( 'analytics/insights', get_insights_section_default_layout() ),
			'subscribers' => array( 'analytics/subscribers', get_subscribers_section_default_layout() ),
			'ai'          => array( 'analytics/ai', get_ai_section_default_layout() ),
		);
	}

	/**
	 * The default-layout filter runs from the section, with its declared layout and id.
	 */
	public function test_default_layout_runs_through_the_filter_with_the_section_id() {
		$section = register_dashboard_section(
			'layout_filter_dashboard',
			'example/section',
			array(
				'default_layout' => array( get_dashboard_default_widget_instance( 'a', 'example/a', 0 ) ),
			)
		);
		$seen    = array();

		$this->layout_filter = static function ( $layout, $section_id, $filtered ) use ( &$seen, $section ) {
			$seen     = array( $section_id, $filtered === $section );
			$layout[] = get_dashboard_default_widget_instance( 'b', 'example/b', 1 );

			return $layout;
		};
		add_filter( DASHBOARD_DEFAULT_LAYOUT_FILTER, $this->layout_filter, 10, 3 );

		$this->assertSame( array( 'example/a', 'example/b' ), array_column( $section->get_default_layout(), 'type' ) );
		$this->assertSame( array( 'example/section', true ), $seen );
	}

	/**
	 * A filter that hands back no array leaves the section with no default.
	 */
	public function test_default_layout_ignores_a_filter_that_returns_no_array() {
		$section = register_dashboard_section(
			'layout_filter_dashboard',
			'example/section',
			array(
				'default_layout' => array( get_dashboard_default_widget_instance( 'a', 'example/a', 0 ) ),
			)
		);

		$this->layout_filter = '__return_null';
		add_filter( DASHBOARD_DEFAULT_LAYOUT_FILTER, $this->layout_filter );

		$this->assertSame( array(), $section->get_default_layout() );
	}

	/**
	 * A section declares the widget types its inserter offers on top of its default layout.
	 */
	public function test_section_accepts_insertable_widget_types() {
		$section = register_dashboard_section(
			'example_dashboard',
			'example/section',
			array(
				'default_layout'          => array( get_dashboard_default_widget_instance( 'a', 'example/a', 0 ) ),
				'insertable_widget_types' => array( 'example/b', 'example/c' ),
			)
		);

		$this->assertSame( array( 'example/b', 'example/c' ), $section->get_insertable_widget_types() );
		$this->assertSame( array( 'example/b', 'example/c' ), $section->to_array()['insertable_widget_types'] );
	}

	/**
	 * The list is narrowed to distinct, non-empty names, so the client only meets values it can
	 * compare with a widget type name; anything but a list declares none.
	 *
	 * @dataProvider provide_insertable_widget_types
	 *
	 * @param mixed    $declared The registered value.
	 * @param string[] $expected The names the section serves.
	 */
	#[DataProvider( 'provide_insertable_widget_types' )]
	public function test_section_normalises_insertable_widget_types( $declared, $expected ) {
		$section = new Dashboard_Section( 'example_dashboard', 'example/section', array( 'insertable_widget_types' => $declared ) );

		$this->assertSame( $expected, $section->get_insertable_widget_types() );
	}

	/**
	 * Declared insertable widget types and the list the section serves.
	 *
	 * @return array[]
	 */
	public static function provide_insertable_widget_types() {
		return array(
			'mixed list' => array( array( 'example/a', '', 'example/a', 3, null, 'example/b' ), array( 'example/a', 'example/b' ) ),
			'keyed list' => array(
				array(
					'x' => 'example/a',
					'y' => 'example/b',
				),
				array( 'example/a', 'example/b' ),
			),
			'not a list' => array( 'example/a', array() ),
		);
	}

	/**
	 * The insertable-types filter runs from the section, with its declared types and id, and what
	 * it hands back is narrowed the same way.
	 */
	public function test_insertable_widget_types_run_through_the_filter_with_the_section_id() {
		$section = register_dashboard_section(
			'layout_filter_dashboard',
			'example/section',
			array( 'insertable_widget_types' => array( 'example/a' ) )
		);
		$seen    = array();

		add_filter(
			DASHBOARD_INSERTABLE_WIDGET_TYPES_FILTER,
			static function ( $types, $section_id, $filtered ) use ( &$seen, $section ) {
				$seen    = array( $section_id, $filtered === $section );
				$types[] = 'example/b';
				$types[] = 'example/a';

				return $types;
			},
			10,
			3
		);

		$this->assertSame( array( 'example/a', 'example/b' ), $section->get_insertable_widget_types() );
		$this->assertSame( array( 'example/section', true ), $seen );
	}

	/**
	 * A filter that hands back no list leaves the section with none.
	 */
	public function test_insertable_widget_types_ignore_a_filter_that_returns_no_array() {
		$section = register_dashboard_section(
			'layout_filter_dashboard',
			'example/section',
			array( 'insertable_widget_types' => array( 'example/a' ) )
		);

		add_filter( DASHBOARD_INSERTABLE_WIDGET_TYPES_FILTER, '__return_null' );

		$this->assertSame( array(), $section->get_insertable_widget_types() );
	}

	/**
	 * A notice may be a string or a callback, resolved per request; anything else is none.
	 *
	 * @dataProvider provide_notices
	 *
	 * @param mixed       $notice   The registered notice.
	 * @param string|null $expected The notice the section serves.
	 */
	#[DataProvider( 'provide_notices' )]
	public function test_section_serves_its_notice( $notice, $expected ) {
		$section = new Dashboard_Section( 'jetpack_premium_analytics', 'analytics/store', array( 'notice' => $notice ) );

		$this->assertSame( $expected, $section->to_array()['notice'] );
	}

	/**
	 * @return array[]
	 */
	public static function provide_notices() {
		return array(
			'a string'                => array( 'No orders yet.', 'No orders yet.' ),
			'a callback'              => array( static fn() => 'No orders yet.', 'No orders yet.' ),
			'a callback with nothing' => array( static fn() => null, null ),
			'an empty string'         => array( '', null ),
			'a non-string'            => array( 42, null ),
		);
	}

	/**
	 * Section to_array() carries its default layout.
	 */
	public function test_to_array_includes_default_layout() {
		register_default_dashboard_sections();

		$traffic = get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/traffic' );
		$data    = $traffic->to_array();

		$this->assertArrayHasKey( 'default_layout', $data );
		$this->assertSame( $traffic->get_default_layout(), $data['default_layout'] );
		$this->assertNotEmpty( $data['default_layout'] );
	}

	/**
	 * Dashboard names can omit underscores when they match the REST route grammar.
	 */
	public function test_accepts_dashboard_names_without_underscores() {
		$section = register_dashboard_section(
			'analytics',
			'analytics/traffic',
			array(
				'label' => 'Traffic',
				'order' => 10,
			)
		);

		$this->assertInstanceOf( Dashboard_Section::class, $section );
		$this->assertSame( $section, get_registered_dashboard_section( 'analytics', 'analytics/traffic' ) );

		$this->set_admin_user();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/analytics/sections' )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'                      => 'analytics/traffic',
					'slug'                    => 'traffic',
					'label'                   => 'Traffic',
					'title'                   => null,
					'order'                   => 10,
					'date_filter'             => 'range',
					'date_filter_options'     => array(
						'with_date_comparison'         => true,
						'with_header_date_control'     => true,
						'with_header_interval_control' => true,
					),
					'requires_sync'           => false,
					'notice'                  => null,
					'default_layout'          => array(),
					'insertable_widget_types' => array(),
				),
			),
			$response->get_data()
		);
	}

	/**
	 * Sections route returns an empty list for syntactically valid unknown dashboards.
	 */
	public function test_sections_route_returns_empty_array_for_unknown_dashboard() {
		$this->set_admin_user();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/unregistered_dashboard/sections' )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data() );
	}

	/**
	 * The admin shell's menu-hover preload never asks for sections, so only the Stats dashboard rendering starts the clock.
	 *
	 * @dataProvider provide_sections_requests
	 *
	 * @param string $dashboard Dashboard name in the route.
	 * @param bool   $records   Whether the request stores the first visit.
	 */
	#[DataProvider( 'provide_sections_requests' )]
	public function test_sections_route_records_the_stats_dashboard_first_visit( $dashboard, $records ) {
		// Its sections would load the widget build, which this doesn't need.
		remove_action( Dashboard_Section_Registry::REGISTER_ACTION, __NAMESPACE__ . '\\register_default_dashboard_sections' );
		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'name', $dashboard );

		get_dashboard_sections_response( $request );

		$this->assertSame( $records, false !== get_option( DASHBOARD_FIRST_VISIT_OPTION ) );
	}

	/**
	 * Sections requests and whether they record a visit.
	 *
	 * @return array[]
	 */
	public static function provide_sections_requests() {
		return array(
			'Stats dashboard'   => array( DASHBOARD_NAME, true ),
			'another dashboard' => array( 'unregistered_dashboard', false ),
		);
	}

	/**
	 * Available sections are ordered and unavailable sections are omitted.
	 */
	public function test_registry_returns_available_sections_sorted_by_order() {
		$this->set_admin_user();
		$registry = new Dashboard_Section_Registry();

		$registry->register(
			'ordered_dashboard',
			'example/later',
			array(
				'label' => 'Later',
				'order' => 20,
			)
		);
		$registry->register(
			'ordered_dashboard',
			'example/unavailable',
			array(
				'label'        => 'Unavailable',
				'order'        => 5,
				'is_available' => '__return_false',
			)
		);
		$registry->register(
			'ordered_dashboard',
			'example/first',
			array(
				'label' => 'First',
				'order' => 10,
			)
		);

		$this->assertSame(
			array( 'example/first', 'example/later' ),
			array_map(
				static function ( Dashboard_Section $section ) {
					return $section->id;
				},
				$registry->get_available_sections( 'ordered_dashboard' )
			)
		);
	}

	/**
	 * Sections sharing an order are tie-broken alphabetically by ID.
	 */
	public function test_registry_tie_breaks_equal_order_sections_by_id() {
		$this->set_admin_user();
		$registry = new Dashboard_Section_Registry();

		$registry->register( 'tie_dashboard', 'example/beta', array( 'order' => 10 ) );
		$registry->register( 'tie_dashboard', 'example/alpha', array( 'order' => 10 ) );

		$this->assertSame(
			array( 'example/alpha', 'example/beta' ),
			array_map(
				static function ( Dashboard_Section $section ) {
					return $section->id;
				},
				$registry->get_available_sections( 'tie_dashboard' )
			)
		);
	}

	/**
	 * The global helper registers sections in the singleton registry.
	 */
	public function test_global_register_dashboard_section_registers_with_singleton() {
		$section = register_dashboard_section(
			'helper_dashboard',
			'analytics/insights',
			array(
				'label' => 'Insights',
				'order' => 10,
			)
		);

		$this->assertSame( $section, get_registered_dashboard_section( 'helper_dashboard', 'analytics/insights' ) );
	}

	/**
	 * Built-in Premium Analytics sections are registered in the expected order.
	 */
	public function test_registers_built_in_dashboard_sections() {
		$this->enable_every_section();

		register_default_dashboard_sections();

		$this->assertSame(
			array(
				array(
					'id'                      => 'analytics/traffic',
					'slug'                    => 'traffic',
					'label'                   => 'Traffic',
					'title'                   => 'Site traffic',
					'order'                   => 10,
					'date_filter'             => 'range',
					'date_filter_options'     => array(
						'with_date_comparison'         => true,
						'with_header_date_control'     => true,
						'with_header_interval_control' => false,
					),
					'requires_sync'           => false,
					'notice'                  => null,
					'insertable_widget_types' => array(),
				),
				array(
					'id'                      => 'analytics/insights',
					'slug'                    => 'insights',
					'label'                   => 'Insights',
					'title'                   => 'Site insights',
					'order'                   => 20,
					'date_filter'             => 'year',
					'date_filter_options'     => array(
						'with_date_comparison'         => false,
						'with_header_date_control'     => false,
						'with_header_interval_control' => true,
					),
					'requires_sync'           => false,
					'notice'                  => null,
					'insertable_widget_types' => array(),
				),
				array(
					'id'                      => 'analytics/subscribers',
					'slug'                    => 'subscribers',
					'label'                   => 'Subscribers',
					'title'                   => 'Subscribers stats',
					'order'                   => 30,
					'date_filter'             => 'range',
					'date_filter_options'     => array(
						'with_date_comparison'         => false,
						'with_header_date_control'     => false,
						'with_header_interval_control' => true,
					),
					'requires_sync'           => false,
					'notice'                  => null,
					'insertable_widget_types' => array(),
				),
			),
			array_map(
				static function ( Dashboard_Section $section ) {
					// Assert on the metadata shape here; the default layout is
					// covered by test_to_array_includes_default_layout().
					$data = $section->to_array();
					unset( $data['default_layout'] );

					return $data;
				},
				get_available_dashboard_sections( DASHBOARD_NAME )
			)
		);
	}

	/**
	 * The WooCommerce section registers from the WooCommerce stats package, not from here.
	 */
	public function test_does_not_register_the_woocommerce_section() {
		$this->set_admin_user();

		register_default_dashboard_sections();

		$this->assertNull( get_registered_dashboard_section( DASHBOARD_NAME, 'woocommerce-analytics/woocommerce' ) );
	}

	/**
	 * Section IDs the registry currently offers.
	 *
	 * @return string[]
	 */
	private function available_section_ids() {
		return array_map(
			static function ( Dashboard_Section $section ) {
				return $section->id;
			},
			get_available_dashboard_sections( DASHBOARD_NAME )
		);
	}

	/**
	 * Section slugs the sections route currently serves.
	 *
	 * @return string[]
	 */
	private function request_section_slugs() {
		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/' . DASHBOARD_NAME . '/sections' )
		);

		$this->assertSame( 200, $response->get_status() );

		return array_column( $response->get_data(), 'slug' );
	}

	/**
	 * A site without the Jetpack plugin, such as one running only Jetpack Stats, hides the tab.
	 */
	public function test_omits_subscribers_dashboard_section_without_jetpack() {
		$this->set_admin_user();
		$this->activate_module( 'subscriptions' );
		register_default_dashboard_sections();

		$subscribers = get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/subscribers' );

		$this->assertInstanceOf( Dashboard_Section::class, $subscribers );
		$this->assertFalse( $subscribers->is_available() );
		$this->assertNotContains( 'analytics/subscribers', $this->available_section_ids() );
	}

	/**
	 * A Jetpack site with the module inactive hides the tab.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_omits_subscribers_dashboard_section_when_module_is_inactive() {
		$this->set_admin_user();
		$this->fake_jetpack_plugin();

		register_default_dashboard_sections();

		$subscribers = get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/subscribers' );

		$this->assertInstanceOf( Dashboard_Section::class, $subscribers );
		$this->assertFalse( $subscribers->is_available() );

		$ids = $this->available_section_ids();

		$this->assertNotContains( 'analytics/subscribers', $ids );
		$this->assertContains( 'analytics/traffic', $ids );
	}

	/**
	 * A Jetpack site with the module active offers the tab.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_registers_subscribers_dashboard_section_when_module_is_active() {
		$this->set_admin_user();
		$this->fake_jetpack_plugin();
		$this->activate_module( 'subscriptions' );

		register_default_dashboard_sections();

		$subscribers = get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/subscribers' );

		$this->assertInstanceOf( Dashboard_Section::class, $subscribers );
		$this->assertTrue( $subscribers->is_available() );
		$this->assertContains( 'analytics/subscribers', $this->available_section_ids() );
	}

	/**
	 * WPCOM Simple offers the tab without the module.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_wpcom_simple_offers_subscribers_dashboard_section_without_the_module() {
		$this->set_admin_user();
		$this->fake_jetpack_plugin();
		if ( ! defined( 'IS_WPCOM' ) ) {
			define( 'IS_WPCOM', true );
		}

		register_default_dashboard_sections();

		$subscribers = get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/subscribers' );

		$this->assertInstanceOf( Dashboard_Section::class, $subscribers );
		$this->assertTrue( $subscribers->is_available() );
	}

	/**
	 * Consumers can offer the section without Jetpack through its availability filter.
	 */
	public function test_subscribers_availability_filter_overrides_the_module_state() {
		$this->set_admin_user();
		add_filter( SUBSCRIBERS_DASHBOARD_SECTION_AVAILABLE_FILTER, '__return_true' );

		register_default_dashboard_sections();

		$subscribers = get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/subscribers' );

		$this->assertInstanceOf( Dashboard_Section::class, $subscribers );
		$this->assertTrue( $subscribers->is_available() );
		$this->assertContains( 'analytics/subscribers', $this->available_section_ids() );
	}

	/**
	 * The AI tab needs its flag or WordPress.com feature, a site with edge data, and a reader who may see Stats.
	 *
	 * @dataProvider provide_ai_section_availability
	 *
	 * @param bool $flag     Whether the flag is on.
	 * @param bool $vip      Whether the site is a VIP site.
	 * @param bool $is_admin Whether the reader is an administrator.
	 * @param bool $expected Whether the tab is offered.
	 * @param bool $feature  Whether the site's plan from WordPress.com has the AI tab feature.
	 * @param bool $opt_out  Whether the site's plan from WordPress.com has the opt-out feature.
	 */
	#[DataProvider( 'provide_ai_section_availability' )]
	public function test_ai_section_availability( $flag, $vip, $is_admin, $expected, $feature = false, $opt_out = false ) {
		if ( $flag ) {
			add_filter( 'jetpack_feature_flag_enabled_' . AI_Traffic::FLAG, '__return_true' );
		}
		$this->set_ai_plan_features( $feature, $opt_out );
		Constants::set_constant( 'WPCOM_IS_VIP_ENV', $vip );
		if ( $is_admin ) {
			$this->set_admin_user();
		}

		register_default_dashboard_sections();

		try {
			$this->assertSame( $expected, in_array( 'analytics/ai', $this->available_section_ids(), true ) );
		} finally {
			remove_all_filters( 'jetpack_feature_flag_enabled_' . AI_Traffic::FLAG );
			// Storing a new plan also drops Current_Plan's per-request cache.
			Current_Plan::update_from_site_record( array( 'plan' => array() ) );
			delete_option( 'jetpack_active_plan' );
		}
	}

	/**
	 * Data provider for test_ai_section_availability.
	 *
	 * @return array
	 */
	public static function provide_ai_section_availability() {
		return array(
			'flag off on a VIP site'           => array( false, true, true, false ),
			'flag on without edge data'        => array( true, false, true, false ),
			'flag on, VIP site, administrator' => array( true, true, true, true ),
			'flag on, VIP site, logged out'    => array( true, true, false, false ),
			'feature on a VIP site'            => array( false, true, true, true, true ),
			'feature without edge data'        => array( false, false, true, false, true ),
			'flag on, opted out'               => array( true, true, true, false, false, true ),
			'feature on, opted out'            => array( false, true, true, false, true, true ),
		);
	}

	/**
	 * The AI availability filter answers only for the site's data: it cannot override the flag or the capability.
	 *
	 * @dataProvider provide_ai_availability_filter_limits
	 *
	 * @param bool $flag     Whether the flag is on.
	 * @param bool $is_admin Whether the reader is an administrator.
	 * @param bool $expected Whether the surfaces are available with the filter returning true.
	 * @param bool $opt_out  Whether the site's plan from WordPress.com has the opt-out feature.
	 */
	#[DataProvider( 'provide_ai_availability_filter_limits' )]
	public function test_ai_availability_filter_limits( $flag, $is_admin, $expected, $opt_out = false ) {
		if ( $flag ) {
			add_filter( 'jetpack_feature_flag_enabled_' . AI_Traffic::FLAG, '__return_true' );
		}
		$this->set_ai_plan_features( false, $opt_out );
		if ( $is_admin ) {
			$this->set_admin_user();
		}
		add_filter( AI_Traffic::AVAILABLE_FILTER, '__return_true' );

		try {
			$this->assertSame( $expected, AI_Traffic::is_available() );
		} finally {
			remove_all_filters( AI_Traffic::AVAILABLE_FILTER );
			remove_all_filters( 'jetpack_feature_flag_enabled_' . AI_Traffic::FLAG );
			Current_Plan::update_from_site_record( array( 'plan' => array() ) );
			delete_option( 'jetpack_active_plan' );
		}
	}

	/**
	 * Data provider for test_ai_availability_filter_limits.
	 *
	 * @return array
	 */
	public static function provide_ai_availability_filter_limits() {
		return array(
			'flag on, logged out'                      => array( true, false, false ),
			'flag off, administrator'                  => array( false, true, false ),
			'flag on, administrator, no edge data yet' => array( true, true, true ),
			'flag on, administrator, opted out'        => array( true, true, false, true ),
		);
	}

	/**
	 * Store a plan from WordPress.com with the AI tab's features.
	 *
	 * @param bool $feature Whether the plan has the AI tab feature.
	 * @param bool $opt_out Whether the plan has the opt-out feature.
	 */
	private function set_ai_plan_features( $feature, $opt_out ) {
		$active = array_keys(
			array_filter(
				array(
					AI_Traffic::FEATURE         => $feature,
					AI_Traffic::OPT_OUT_FEATURE => $opt_out,
				)
			)
		);
		if ( $active ) {
			Current_Plan::update_from_site_record( array( 'plan' => array( 'features' => array( 'active' => $active ) ) ) );
		}
	}

	/**
	 * The site's own opt-in no longer limits the dashboard to a fixed list of tabs.
	 */
	public function test_site_opt_in_exposes_every_available_section() {
		$this->enable_every_section();
		update_option( Enablement_Setting::ENABLED_OPTION, 1 );

		register_default_dashboard_sections();
		register_dashboard_section(
			DASHBOARD_NAME,
			'other/extra',
			array(
				'label' => 'Extra',
				'order' => 50,
			)
		);

		$this->assertSame(
			array( 'traffic', 'insights', 'subscribers', 'extra' ),
			inject_dashboard_sections_script_data( array() )['premium_analytics']['sections']
		);
	}

	public function test_available_section_slugs_list_every_available_tab() {
		$this->enable_every_section();

		register_default_dashboard_sections();

		$this->assertSame(
			array( 'traffic', 'insights', 'subscribers' ),
			inject_dashboard_sections_script_data( array() )['premium_analytics']['sections']
		);
	}

	/**
	 * A registry nothing registered into publishes nothing rather than an empty list.
	 */
	public function test_available_section_slugs_are_absent_while_nothing_is_registered() {
		remove_action( Dashboard_Section_Registry::REGISTER_ACTION, __NAMESPACE__ . '\\register_default_dashboard_sections' );

		$this->assertArrayNotHasKey( 'sections', inject_dashboard_sections_script_data( array() )['premium_analytics'] );
	}

	/**
	 * A tab the site cannot show is not a tab its reports may sit behind.
	 */
	public function test_available_section_slugs_drop_an_unavailable_tab() {
		$this->enable_every_section();
		add_filter( SUBSCRIBERS_DASHBOARD_SECTION_AVAILABLE_FILTER, '__return_false' );

		register_default_dashboard_sections();

		$this->assertNotContains( 'subscribers', inject_dashboard_sections_script_data( array() )['premium_analytics']['sections'] );
	}

	/**
	 * Only an available section that opts in follows the plan's date limits.
	 */
	public function test_plan_date_limited_section_slugs_list_available_opted_in_tabs() {
		$this->enable_every_section();

		register_default_dashboard_sections();
		register_dashboard_section(
			DASHBOARD_NAME,
			'other/closed',
			array(
				'label'                    => 'Closed',
				'is_available'             => false,
				'follows_plan_date_limits' => true,
			)
		);

		$this->assertSame(
			array( 'traffic' ),
			inject_dashboard_sections_script_data( array() )['premium_analytics']['plan_date_limited_sections']
		);
	}

	/**
	 * The dashboard gets the policy of each section that declares one, and no other screen resolves it.
	 */
	public function test_section_data_policies_reach_the_dashboard_for_the_sections_that_declare_one() {
		$this->enable_every_section();

		$handed  = null;
		$section = register_dashboard_section(
			DASHBOARD_NAME,
			'other/store',
			array(
				'data_policy'    => static function ( $section ) use ( &$handed ) {
					$handed = $section;

					return array( 'period' => 'P30D' );
				},
				'policy_message' => array(
					'period' => array( 'description' => 'See more.' ),
				),
			)
		);
		register_dashboard_section( DASHBOARD_NAME, 'other/open', array( 'policy_message' => array( 'period' => array( 'description' => 'See more.' ) ) ) );

		$this->assertArrayNotHasKey( 'section_data_policies', inject_dashboard_sections_script_data( array() )['premium_analytics'] );
		$this->assertNull( $handed );

		$_GET['page'] = Analytics::MENU_PAGE_SLUG;
		set_current_screen( 'toplevel_page_' . Analytics::MENU_PAGE_SLUG );

		$this->assertSame(
			'{"store":{"data_policy":{"period":[{"last":{"days":30}}]},"policy_message":{"period":{"description":"See more.","link_url":"","action":null}}}}',
			wp_json_encode( inject_dashboard_sections_script_data( array() )['premium_analytics']['section_data_policies'], JSON_UNESCAPED_SLASHES )
		);
		$this->assertSame( $section, $handed );
	}

	/**
	 * Only an available section that drops the connection opens on a disconnected site.
	 */
	public function test_connectionless_section_slugs_list_available_opted_out_tabs() {
		$this->enable_every_section();

		register_default_dashboard_sections();
		register_dashboard_section(
			DASHBOARD_NAME,
			'other/local',
			array(
				'label'               => 'Local',
				'requires_connection' => false,
			)
		);
		register_dashboard_section(
			DASHBOARD_NAME,
			'other/closed',
			array(
				'label'               => 'Closed',
				'is_available'        => false,
				'requires_connection' => false,
			)
		);

		$this->assertSame(
			array( 'local' ),
			inject_dashboard_sections_script_data( array() )['premium_analytics']['connectionless_sections']
		);
	}

	/**
	 * A registry whose every section is unavailable publishes an empty list, not an absent one.
	 */
	public function test_available_section_slugs_are_empty_when_every_tab_is_unavailable() {
		remove_action( Dashboard_Section_Registry::REGISTER_ACTION, __NAMESPACE__ . '\\register_default_dashboard_sections' );
		register_dashboard_section(
			DASHBOARD_NAME,
			'other/closed',
			array(
				'label'        => 'Closed',
				'is_available' => false,
			)
		);

		$this->assertSame( array(), inject_dashboard_sections_script_data( array() )['premium_analytics']['sections'] );
	}

	/**
	 * The slugs only reach the client if the injector is actually hooked.
	 */
	public function test_configure_hooks_the_section_slugs_into_script_data() {
		$this->enable_every_section();
		update_option( Enablement_Setting::ENABLED_OPTION, 1 );

		register_default_dashboard_sections();
		configure_dashboard_sections_script_data();

		$data = apply_filters( 'jetpack_admin_js_script_data', array() );

		$this->assertSame(
			array( 'traffic', 'insights', 'subscribers' ),
			$data['premium_analytics']['sections']
		);
	}

	public function test_section_script_data_keeps_the_other_premium_analytics_keys() {
		$this->enable_every_section();
		update_option( Enablement_Setting::ENABLED_OPTION, 1 );

		register_default_dashboard_sections();

		$data = inject_dashboard_sections_script_data( array( 'premium_analytics' => array( 'has_videopress' => true ) ) );

		$this->assertSame(
			array(
				'has_videopress'             => true,
				'can_view_stats'             => true,
				'classic_stats_url'          => null,
				'classic_stats_retired'      => false,
				'sections'                   => array( 'traffic', 'insights', 'subscribers' ),
				'plan_date_limited_sections' => array( 'traffic' ),
			),
			$data['premium_analytics']
		);
	}

	/**
	 * Switching the dashboard off lands on classic Stats, so the client is told where that page
	 * is, also when the Jetpack plugin registers it under its own menu rather than top-level.
	 */
	public function test_section_script_data_carries_the_classic_stats_page_url() {
		$this->assertNull( inject_dashboard_sections_script_data( array() )['premium_analytics']['classic_stats_url'] );

		$GLOBALS['_parent_pages']['jetpack'] = false;
		$GLOBALS['_parent_pages']['stats']   = 'jetpack';
		try {
			$this->assertSame(
				admin_url( 'admin.php?page=stats' ),
				inject_dashboard_sections_script_data( array() )['premium_analytics']['classic_stats_url']
			);
		} finally {
			unset( $GLOBALS['_parent_pages']['jetpack'], $GLOBALS['_parent_pages']['stats'] );
		}
	}

	public function test_section_script_data_offers_no_classic_stats_page_once_retired_despite_simples_index_stats_page() {
		add_filter( 'jetpack_feature_flag_enabled_' . Classic_Stats::RETIRED_FLAG, '__return_true' );
		$GLOBALS['_parent_pages']['stats'] = 'index.php';
		try {
			$this->assertNull( inject_dashboard_sections_script_data( array() )['premium_analytics']['classic_stats_url'] );
		} finally {
			unset( $GLOBALS['_parent_pages']['stats'] );
			remove_all_filters( 'jetpack_feature_flag_enabled_' . Classic_Stats::RETIRED_FLAG );
		}
	}

	/**
	 * The sections route drops the Subscribers tab once it is unavailable.
	 */
	public function test_sections_route_reflects_subscribers_availability() {
		$this->enable_every_section();

		register_default_dashboard_sections();

		$this->assertSame(
			array( 'traffic', 'insights', 'subscribers' ),
			$this->request_section_slugs()
		);

		add_filter( SUBSCRIBERS_DASHBOARD_SECTION_AVAILABLE_FILTER, '__return_false' );

		$this->assertSame(
			array( 'traffic', 'insights' ),
			$this->request_section_slugs()
		);
	}

	/**
	 * That reader still gets the section routes: the dashboard itself is theirs.
	 */
	public function test_sections_route_serves_a_view_stats_reader() {
		$user_id = $this->set_editor_user();
		$this->grant_view_stats_to( $user_id );

		register_default_dashboard_sections();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/' . DASHBOARD_NAME . '/sections' )
		);

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * A shop manager's dashboard holds no Stats tab: every widget on one would answer 403.
	 */
	public function test_store_only_reader_gets_no_stats_section() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'jpa_dashboard_sections_shop_manager',
				'user_pass'  => 'password',
				'role'       => 'subscriber',
			)
		);
		// WorDBless has no shop_manager role, so grant the capability the role would carry.
		( new \WP_User( $user_id ) )->add_cap( 'view_woocommerce_reports' );
		wp_set_current_user( $user_id );

		register_default_dashboard_sections();

		$this->assertSame( array(), $this->available_section_ids() );
	}

	/**
	 * A user with neither capability gets nothing.
	 */
	public function test_sections_route_refuses_a_plain_editor() {
		$this->set_editor_user();

		register_default_dashboard_sections();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/' . DASHBOARD_NAME . '/sections' )
		);

		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * The first read hydrates the registry with the package's own sections.
	 */
	public function test_first_read_hydrates_the_registry_with_the_built_in_sections() {
		$this->assertInstanceOf(
			Dashboard_Section::class,
			get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/traffic' )
		);
	}

	/**
	 * The registration action fires once, hands over the registry, and tolerates a
	 * registrant that reads the registry from inside the callback.
	 */
	public function test_registration_action_fires_once_with_the_registry() {
		$this->set_admin_user();
		$calls = array();

		$this->on_registry_hydration(
			static function ( $registry ) use ( &$calls ) {
				$calls[] = $registry;
				$registry->get_all_registered( DASHBOARD_NAME );
				register_dashboard_section( 'plugin_dashboard', 'plugin/section', array( 'label' => 'Plugin' ) );
			}
		);

		$this->assertCount( 1, get_available_dashboard_sections( 'plugin_dashboard' ) );
		$this->assertInstanceOf(
			Dashboard_Section::class,
			get_registered_dashboard_section( 'plugin_dashboard', 'plugin/section' )
		);
		$this->assertSame( array( Dashboard_Section_Registry::get_instance() ), $calls );
	}

	/**
	 * A section registered on the action reaches the sections route like a built-in one.
	 */
	public function test_section_registered_on_the_action_reaches_the_sections_route() {
		$this->on_registry_hydration(
			static function () {
				register_dashboard_section(
					DASHBOARD_NAME,
					'plugin/section',
					array(
						'label' => 'Plugin',
						'order' => 15,
					)
				);
			}
		);
		$this->set_admin_user();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/' . DASHBOARD_NAME . '/sections' )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array( 'analytics/traffic', 'plugin/section', 'analytics/insights' ),
			array_slice( array_column( $response->get_data(), 'id' ), 0, 3 )
		);
	}

	/**
	 * A section registered before the first read survives hydration.
	 */
	public function test_section_registered_before_hydration_survives_it() {
		register_dashboard_section( 'early_dashboard', 'plugin/early', array( 'label' => 'Early' ) );

		$this->assertInstanceOf(
			Dashboard_Section::class,
			get_registered_dashboard_section( 'early_dashboard', 'plugin/early' )
		);
		$this->assertInstanceOf(
			Dashboard_Section::class,
			get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/traffic' )
		);
	}

	/**
	 * The package registers into the registry the action hands over, not only the main instance.
	 */
	public function test_built_in_sections_register_into_the_hydrating_registry() {
		$registry = new Dashboard_Section_Registry();

		$this->assertInstanceOf(
			Dashboard_Section::class,
			$registry->get_registered( DASHBOARD_NAME, 'analytics/traffic' )
		);
		$this->assertFalse(
			Dashboard_Section_Registry::get_instance()->is_registered( DASHBOARD_NAME, 'analytics/traffic' )
		);
	}

	/**
	 * A read before init is a _doing_it_wrong() that skips the action and leaves the latch open.
	 */
	public function test_read_before_init_does_not_hydrate_the_registry() {
		global $wp_actions;
		$init_runs = $wp_actions['init'] ?? null;
		unset( $wp_actions['init'] );
		$this->capture_doing_it_wrong();

		try {
			$early = get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/traffic' );
		} finally {
			if ( null !== $init_runs ) {
				$wp_actions['init'] = $init_runs;
			}
		}

		$this->assertNull( $early );
		$this->assertSame( array( Dashboard_Section_Registry::class . '::ensure_hydrated' ), $this->doing_it_wrong );
		$this->assertInstanceOf(
			Dashboard_Section::class,
			get_registered_dashboard_section( DASHBOARD_NAME, 'analytics/traffic' )
		);
	}

	/**
	 * Sections route returns available sections.
	 */
	public function test_sections_route_returns_available_sections_sorted_by_order() {
		register_dashboard_section(
			'route_sections_dashboard',
			'example/later',
			array(
				'label' => 'Later',
				'order' => 20,
			)
		);
		register_dashboard_section(
			'route_sections_dashboard',
			'example/unavailable',
			array(
				'label'        => 'Unavailable',
				'order'        => 5,
				'is_available' => '__return_false',
			)
		);
		register_dashboard_section(
			'route_sections_dashboard',
			'example/first',
			array(
				'label' => 'First',
				'order' => 10,
			)
		);

		$this->set_admin_user();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/route_sections_dashboard/sections' )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'                      => 'example/first',
					'slug'                    => 'first',
					'label'                   => 'First',
					'title'                   => null,
					'order'                   => 10,
					'date_filter'             => 'range',
					'date_filter_options'     => array(
						'with_date_comparison'         => true,
						'with_header_date_control'     => true,
						'with_header_interval_control' => true,
					),
					'requires_sync'           => false,
					'notice'                  => null,
					'default_layout'          => array(),
					'insertable_widget_types' => array(),
				),
				array(
					'id'                      => 'example/later',
					'slug'                    => 'later',
					'label'                   => 'Later',
					'title'                   => null,
					'order'                   => 20,
					'date_filter'             => 'range',
					'date_filter_options'     => array(
						'with_date_comparison'         => true,
						'with_header_date_control'     => true,
						'with_header_interval_control' => true,
					),
					'requires_sync'           => false,
					'notice'                  => null,
					'default_layout'          => array(),
					'insertable_widget_types' => array(),
				),
			),
			$response->get_data()
		);
	}

	/**
	 * Sections route responses carry the definition fields and the default layout.
	 */
	public function test_sections_route_returns_section_shape() {
		register_dashboard_section(
			'route_sections_dashboard',
			'analytics/traffic',
			array(
				'label'          => 'Traffic',
				'order'          => 10,
				'default_layout' => array(
					array(
						'uuid' => 'default-route-widget',
						'type' => 'example/widget',
					),
				),
			)
		);

		$this->set_admin_user();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/route_sections_dashboard/sections' )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'                      => 'analytics/traffic',
					'slug'                    => 'traffic',
					'label'                   => 'Traffic',
					'title'                   => null,
					'order'                   => 10,
					'date_filter'             => 'range',
					'date_filter_options'     => array(
						'with_date_comparison'         => true,
						'with_header_date_control'     => true,
						'with_header_interval_control' => true,
					),
					'requires_sync'           => false,
					'notice'                  => null,
					'default_layout'          => array(
						array(
							'uuid' => 'default-route-widget',
							'type' => 'example/widget',
						),
					),
					'insertable_widget_types' => array(),
				),
			),
			$response->get_data()
		);
	}

	/**
	 * Sections route requires manage_options.
	 */
	public function test_sections_route_requires_manage_options() {
		wp_set_current_user( 0 );

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/route_sections_dashboard/sections' )
		);

		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * Default-layout route returns a section default.
	 */
	public function test_default_layout_route_returns_section_default_layout() {
		$layout = array(
			array(
				'uuid' => 'default-route-widget',
				'type' => 'example/widget',
			),
		);

		register_dashboard_section(
			'route_layout_dashboard',
			'analytics/traffic',
			array(
				'label'          => 'Traffic',
				'order'          => 10,
				'default_layout' => static function () use ( $layout ) {
					return $layout;
				},
			)
		);

		$this->set_admin_user();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/route_layout_dashboard/sections/analytics/traffic/default-layout' )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $layout, $response->get_data() );
	}

	/**
	 * Default-layout route returns 404 for unknown sections.
	 */
	public function test_default_layout_route_returns_404_for_unknown_section() {
		$this->set_admin_user();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/route_layout_dashboard/sections/analytics/missing/default-layout' )
		);

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'dashboard_section_not_found', $response->as_error()->get_error_code() );
	}

	/**
	 * Default-layout route returns 404 for unavailable sections.
	 */
	public function test_default_layout_route_returns_404_for_unavailable_section() {
		register_dashboard_section(
			'route_unavailable_dashboard',
			'analytics/insights',
			array(
				'label'        => 'Insights',
				'order'        => 10,
				'is_available' => '__return_false',
			)
		);

		$this->set_admin_user();

		$response = rest_get_server()->dispatch(
			new WP_REST_Request( 'GET', '/wpcom/v2/dashboards/route_unavailable_dashboard/sections/analytics/insights/default-layout' )
		);

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'dashboard_section_unavailable', $response->as_error()->get_error_code() );
	}

	/**
	 * Retired section-layout write routes are no longer registered.
	 */
	public function test_retired_layout_write_routes_are_not_registered() {
		register_dashboard_section(
			'route_layout_dashboard',
			'analytics/traffic',
			array(
				'label' => 'Traffic',
				'order' => 10,
			)
		);

		$this->set_admin_user();

		$retired_requests = array(
			'PUT section layout'    => array( 'PUT', '/wpcom/v2/dashboards/route_layout_dashboard/sections/analytics/traffic/layout' ),
			'DELETE section layout' => array( 'DELETE', '/wpcom/v2/dashboards/route_layout_dashboard/sections/analytics/traffic/layout' ),
			'DELETE all sections'   => array( 'DELETE', '/wpcom/v2/dashboards/route_layout_dashboard/sections' ),
		);

		foreach ( $retired_requests as $case => $retired_request ) {
			list( $method, $route ) = $retired_request;

			$request = new WP_REST_Request( $method, $route );
			if ( 'PUT' === $method ) {
				$request->set_param( 'layout', array() );
			}

			$response = rest_get_server()->dispatch( $request );

			$this->assertSame( 404, $response->get_status(), $case );
			$this->assertSame( 'rest_no_route', $response->as_error()->get_error_code(), $case );
		}
	}

	/**
	 * Set current user to an administrator.
	 *
	 * @return int User ID.
	 */
	private function set_admin_user() {
		++self::$user_count;

		$admin_id = wp_insert_user(
			array(
				'user_login' => 'jpa_dashboard_sections_admin_' . self::$user_count,
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);

		wp_set_current_user( $admin_id );

		return $admin_id;
	}

	/**
	 * Set current user to an editor: a dashboard reader once granted view_stats,
	 * and never an administrator.
	 *
	 * @return int User ID.
	 */
	private function set_editor_user() {
		++self::$user_count;

		$editor_id = wp_insert_user(
			array(
				'user_login' => 'jpa_dashboard_sections_editor_' . self::$user_count,
				'user_pass'  => 'password',
				'role'       => 'editor',
			)
		);

		wp_set_current_user( $editor_id );

		return $editor_id;
	}
}
