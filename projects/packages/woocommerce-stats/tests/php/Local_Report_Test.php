<?php
/**
 * Tests for the reports served from core's report routes.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Customer_Stats_Handler;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Customer_Type_Handler;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Products_Handler;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Report_Handler;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Revenue_Stats_Handler;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Default_Reports;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Local_Report_Provider;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Provider_Setting;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Report_Capability;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Report_Definition;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Report_Executor;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Report_Handler;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Report_Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use WorDBless\BaseTestCase;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Each test runs in its own process, since the WooCommerce stubs can't be unloaded.
 *
 * @covers \Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Customer_Stats_Handler
 * @covers \Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Customer_Type_Handler
 * @covers \Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Products_Handler
 * @covers \Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Report_Handler
 * @covers \Automattic\Jetpack\WooCommerceStats\Report_Execution\Core_Revenue_Stats_Handler
 * @covers \Automattic\Jetpack\WooCommerceStats\Report_Execution\Local_Report_Provider
 * @covers \Automattic\Jetpack\WooCommerceStats\Report_Execution\Provider_Setting
 * @covers \Automattic\Jetpack\WooCommerceStats\Report_Execution\Report_Executor
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[CoversClass( Core_Customer_Stats_Handler::class )]
#[CoversClass( Core_Customer_Type_Handler::class )]
#[CoversClass( Core_Products_Handler::class )]
#[CoversClass( Core_Report_Handler::class )]
#[CoversClass( Core_Revenue_Stats_Handler::class )]
#[CoversClass( Local_Report_Provider::class )]
#[CoversClass( Provider_Setting::class )]
#[CoversClass( Report_Executor::class )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class Local_Report_Test extends BaseTestCase {

	/**
	 * The product types of the Bookings widgets.
	 */
	const BOOKINGS_FILTER = array(
		array(
			'key'     => 'product_type',
			'value'   => array( 'booking', 'bookable-event', 'bookable-service' ),
			'compare' => 'IN',
		),
	);

	/**
	 * Fields the local handler serves.
	 */
	const FIELDS = 'orders_no,orders_value_net,orders_value_gross,total_sales,average_order_value,avg_items,coupons,refunds,total_items';

	/**
	 * The product types of the Top performing products widget.
	 */
	const PHYSICAL_FILTER = array(
		array(
			'key'     => 'product_type',
			'value'   => array( 'simple', 'variable', 'variation' ),
			'compare' => 'IN',
		),
	);

	/**
	 * Query params of each request that reached core.
	 *
	 * @var array[]
	 */
	private $core_queries = array();

	/**
	 * Pages core answers with, in order: `totals`, `intervals` and `pages`.
	 *
	 * @var array[]
	 */
	private $core_pages = array();

	/**
	 * What core's products report would run for each request: its query args, clauses and cache checks.
	 *
	 * @var array[]
	 */
	private $core_sql = array();

	/**
	 * Core's joins on the products subquery: the order stats, for the excluded statuses.
	 *
	 * @var string[]
	 */
	private $core_joins = array( 'JOIN wp_wc_order_stats ON wp_wc_order_product_lookup.order_id = wp_wc_order_stats.order_id' );

	/**
	 * Core's period bound on the lookup table, `%1$s` the comparison and `%2$s` the date.
	 *
	 * @var string
	 */
	private $core_bound = 'AND wp_wc_order_product_lookup.`date_created` %1$s \'%2$s\'';

	/**
	 * Comparison of core's lower period bound.
	 *
	 * @var string
	 */
	private $core_after = '>=';

	/**
	 * Whether core's orders stats route throws.
	 *
	 * @var bool
	 */
	private $core_throws = false;

	/**
	 * Requests that reached WordPress.com.
	 *
	 * @var string[]
	 */
	private $wpcom_requests = array();

	/**
	 * A connected site with WooCommerce Analytics, and a store reports reader.
	 */
	public function set_up() {
		parent::set_up();
		require_once __DIR__ . '/mocks/woocommerce-analytics-mock.php';

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		add_action( 'rest_api_init', array( Api_Proxy_Controller::class, 'init' ) );
		add_action( 'rest_api_init', array( $this, 'register_core_route' ) );
		do_action( 'rest_api_init' );
		add_action( Report_Registry::REGISTER_ACTION, array( Default_Reports::class, 'register' ) );
		add_filter( 'jetpack_feature_flag_enabled_' . Analytics_Dashboard::FLAG, '__return_true' );
		add_filter( Analytics_Dashboard::WOOCOMMERCE_AVAILABLE_FILTER, '__return_true' );

		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		\Jetpack_Options::update_option( 'id', 4242 );
		\Jetpack_Options::update_option( 'blog_token', 'blog_token.secret' );
		( new Connection_Manager() )->reset_connection_status();
		add_filter( 'pre_http_request', array( $this, 'answer_as_wordpress_com' ), 10, 3 );

		$this->core_pages = array( $this->core_page( 1 ) );
		wp_set_current_user( $this->create_user( 'administrator', 'view_woocommerce_reports' ) );
	}

	public function test_maps_core_revenue_stats_into_the_wordpress_com_shape() {
		$this->core_pages = array(
			$this->core_page(
				1,
				array(
					array( '2026-10-01 00:00:00', '2026-10-01 23:59:59', $this->core_row( 2 ) ),
					array( '2026-10-02 00:00:00', '2026-10-02 23:59:59', $this->core_row( 0 ) ),
				)
			),
		);

		$response = $this->get_local( array( 'report_fields' => self::FIELDS ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'orders_no'           => '2',
				'orders_value_net'    => '90.5',
				'orders_value_gross'  => '110.25',
				'total_sales'         => '100',
				'average_order_value' => '45.25',
				'avg_items'           => '1.5',
				'coupons'             => '4',
				'refunds'             => '5',
				'total_items'         => '6',
				'date_start'          => '2026-10-01T00:00:00+00:00',
				'date_end'            => '2026-10-02T23:59:59+00:00',
			),
			$data['summary']
		);
		$this->assertSame(
			array(
				'time_interval' => '2026-10-02',
				'date_start'    => '2026-10-02T00:00:00+00:00',
				'date_end'      => '2026-10-02T23:59:59+00:00',
			),
			array_slice( $data['data'][1], 0, 3 )
		);
		$this->assertNull( $data['data'][1]['average_order_value'] );
		$this->assertNull( $data['data'][1]['avg_items'] );
		$this->assertContains( 'total_items_refunded', $data['unsupported_fields'] );
		$this->assertSame( 'local', $response->get_headers()['X-Jetpack-Report-Provider'] );
		$this->assertSame( array(), $this->wpcom_requests );
	}

	/**
	 * @dataProvider data_ranges
	 *
	 * @param array $params     Range params.
	 * @param int   $core_pages Pages core answers with.
	 * @param int   $status     Expected status.
	 * @param int   $requests   Requests expected to reach core.
	 */
	#[DataProvider( 'data_ranges' )]
	public function test_serves_at_most_500_intervals( array $params, $core_pages, $status, $requests ) {
		update_option( 'timezone_string', 'America/New_York' );
		$this->core_pages = array();
		for ( $page = 1; $page <= $core_pages; $page++ ) {
			$this->core_pages[] = $this->core_page( $core_pages );
		}

		$response = $this->get_local( $params );

		$this->assertSame( $status, $response->get_status() );
		if ( 422 === $status ) {
			$this->assertSame( 'too_many_intervals', $response->get_data()['code'] );
			$this->assertSame( 'source', $response->get_data()['data']['refusal'] );
		}
		$this->assertCount( $requests, $this->core_queries );
	}

	/**
	 * @return array<string, array{0: array, 1: int, 2: int, 3: int}>
	 */
	public static function data_ranges() {
		return array(
			'500 days, every page'               => array( self::range( '2025-01-01', '2026-05-15' ), 5, 200, 5 ),
			'501 days, refused before core'      => array( self::range( '2025-01-01', '2026-05-16' ), 6, 422, 0 ),
			'core counts more than the estimate' => array( self::range( '2026-01-01', '2026-01-31' ), 6, 422, 1 ),
			'500 hours across a DST change'      => array(
				array(
					'from'     => '2026-03-01T00:00:00',
					'to'       => '2026-03-21T20:59:59',
					'interval' => 'hour',
				),
				5,
				200,
				5,
			),
		);
	}

	/**
	 * @dataProvider data_dates
	 *
	 * @param string $from   The `from` param.
	 * @param string $to     The `to` param.
	 * @param string $after  Bound core should get.
	 * @param string $before Bound core should get.
	 * @param string $start  Summary `date_start`.
	 */
	#[DataProvider( 'data_dates' )]
	public function test_reads_dates_in_the_store_zone( $from, $to, $after, $before, $start ) {
		update_option( 'timezone_string', 'America/New_York' );

		$response = $this->get_local(
			array(
				'from' => $from,
				'to'   => $to,
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $after, $this->core_queries[0]['after'] );
		$this->assertSame( $before, $this->core_queries[0]['before'] );
		$this->assertSame( $start, $response->get_data()['summary']['date_start'] );
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
	 */
	public static function data_dates() {
		return array(
			'a UTC offset is converted'            => array( '2026-10-01T00:00:00.000Z', '2026-10-31T23:59:59.999Z', '2026-09-30T20:00:00-04:00', '2026-10-31T19:59:59-04:00', '2026-09-30T20:00:00-04:00' ),
			'another offset is converted'          => array( '2026-12-01T00:00:00+09:00', '2026-12-31T23:59:59+09:00', '2026-11-30T10:00:00-05:00', '2026-12-31T09:59:59-05:00', '2026-11-30T10:00:00-05:00' ),
			'a bare date spans its day'            => array( '2026-10-01', '2026-10-31', '2026-10-01T00:00:00-04:00', '2026-10-31T23:59:59-04:00', '2026-10-01T00:00:00-04:00' ),
			'an offset in the repeated hour stays' => array( '2026-11-01T01:15:00-05:00', '2026-11-01T01:45:00-05:00', '2026-11-01T01:15:00-05:00', '2026-11-01T01:45:00-05:00', '2026-11-01T01:15:00-05:00' ),
		);
	}

	/**
	 * @dataProvider data_date_types
	 *
	 * @param string|null $option    Stored `woocommerce_date_type`, null when unset.
	 * @param array       $params    Params of the request.
	 * @param string      $date_type Date type core should get.
	 */
	#[DataProvider( 'data_date_types' )]
	public function test_applies_the_store_date_type_unless_the_request_names_one( $option, array $params, $date_type ) {
		if ( null !== $option ) {
			update_option( 'woocommerce_date_type', $option );
		}

		$this->assertSame( 200, $this->get_local( $params )->get_status() );
		$this->assertSame( $date_type, $this->core_queries[0]['date_type'] );
	}

	/**
	 * @return array<string, array{0: string|null, 1: array, 2: string}>
	 */
	public static function data_date_types() {
		return array(
			'unset option'          => array( null, array(), 'date_paid' ),
			'date created'          => array( 'date_created', array(), 'date_created' ),
			'unknown option'        => array( 'date_modified', array(), 'date_paid' ),
			'the request names one' => array( 'date_created', array( 'date_type' => 'completed' ), 'date_completed' ),
		);
	}

	/**
	 * @dataProvider data_unservable_requests
	 *
	 * @param array  $params Params replacing the defaults.
	 * @param int    $status Expected status.
	 * @param string $code   Expected error code.
	 */
	#[DataProvider( 'data_unservable_requests' )]
	public function test_refuses_what_it_cannot_apply_before_reaching_core( array $params, $status, $code ) {
		$response = $this->get_local( $params );

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
		$this->assertSame( array(), $this->core_queries );
	}

	/**
	 * @return array<string, array{0: array, 1: int, 2: string}>
	 */
	public static function data_unservable_requests() {
		return array(
			'filters'                => array( array( 'filters' => 'status' ), 422, 'unsupported_parameter' ),
			'wpcom fields'           => array( array( 'fields' => 'orders_no' ), 422, 'unsupported_parameter' ),
			'no interval'            => array( array( 'interval' => null ), 400, 'missing_parameter' ),
			'an unknown interval'    => array( array( 'interval' => 'fortnight' ), 400, 'invalid_parameter' ),
			'a date that rolls over' => array( array( 'to' => '2026-02-30' ), 400, 'invalid_parameter' ),
			'a date with a weekday'  => array( array( 'from' => 'Thu, 01 Oct 2026' ), 400, 'invalid_parameter' ),
			'an unknown date type'   => array( array( 'date_type' => 'refunded' ), 400, 'invalid_parameter' ),
			'a date type array'      => array( array( 'date_type' => array( 'paid' ) ), 400, 'invalid_parameter' ),
			'an impossible offset'   => array( array( 'from' => '2026-10-01T00:00:00+00:99' ), 400, 'invalid_parameter' ),
			'a range ending first'   => array( array( 'to' => '2026-09-30' ), 400, 'invalid_parameter' ),
		);
	}

	/**
	 * @dataProvider data_unready_sites
	 *
	 * @param string      $site    What the site lacks.
	 * @param int         $status  Expected status.
	 * @param string      $code    Expected error code.
	 * @param string|null $refusal Expected refusal, null for an error that is not one.
	 */
	#[DataProvider( 'data_unready_sites' )]
	public function test_answers_when_local_data_cannot_be_served( $site, $status, $code, $refusal ) {
		if ( 'analytics off' === $site ) {
			$GLOBALS['woocommerce_stats_mock_analytics_off'] = true;
		} elseif ( 'no core route' === $site ) {
			remove_action( 'rest_api_init', array( $this, 'register_core_route' ) );
			$GLOBALS['wp_rest_server'] = new WP_REST_Server();
			do_action( 'rest_api_init' );
		} elseif ( 'an older WooCommerce' === $site ) {
			add_action(
				Report_Registry::REGISTER_ACTION,
				static function ( Report_Registry $registry ) {
					$registry->register_handler(
						'orders.by_date',
						'local',
						// @phan-suppress-next-line PhanAccessClassInternal -- The test stands in for a WooCommerce without the controller.
						new class() extends Core_Revenue_Stats_Handler {
							/**
							 * A controller this WooCommerce lacks.
							 *
							 * @var string
							 */
							protected $core_controller = 'Missing_Revenue_Stats_Controller';
						}
					);
				}
			);
		} elseif ( 'a reader without the WooCommerce cap' === $site ) {
			wp_set_current_user( $this->create_user( 'subscriber', 'manage_options' ) );
		}

		$response = $this->get_local();

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
		$this->assertSame( $refusal, $response->get_data()['data']['refusal'] ?? null );
		$this->assertSame( array(), $this->core_queries );
	}

	/**
	 * @return array<string, array{0: string, 1: int, 2: string, 3: string|null}>
	 */
	public static function data_unready_sites() {
		return array(
			'analytics off'                        => array( 'analytics off', 503, 'local_unavailable', 'source' ),
			'no core route'                        => array( 'no core route', 503, 'local_unavailable', 'source' ),
			'an older WooCommerce'                 => array( 'an older WooCommerce', 503, 'local_unavailable', 'source' ),
			'a reader without the WooCommerce cap' => array( 'a reader without the WooCommerce cap', 403, 'woocommerce_rest_cannot_view', null ),
		);
	}

	/**
	 * The story mocks read what the store serves from this file, so a change here reaches them.
	 */
	public function test_serves_the_reports_the_story_mocks_serve_locally() {
		$reports  = wp_json_file_decode( dirname( __DIR__ ) . '/fixtures/local-reports.json', array( 'associative' => true ) );
		$registry = new class() extends Report_Registry {
			/**
			 * What each local handler declares, by report id.
			 *
			 * @var array<string, array|null>
			 */
			public $local = array();

			/**
			 * The route of each report, by report id.
			 *
			 * @var array<string, string>
			 */
			public $routes = array();

			/**
			 * Notes the handlers of the `local` provider.
			 *
			 * @param string         $report_id Report id.
			 * @param string         $provider  Provider name.
			 * @param Report_Handler $handler   The handler.
			 */
			public function register_handler( $report_id, $provider, Report_Handler $handler ) {
				if ( 'local' === $provider ) {
					// @phan-suppress-next-line PhanAccessMethodInternal -- The test checks the handler's own declaration.
					$this->local[ $report_id ] = $handler instanceof Report_Capability ? $handler->get_capability() : null;
				}
			}

			/**
			 * Notes the route of a report.
			 *
			 * @param Report_Definition $definition The report.
			 */
			public function register_report( Report_Definition $definition ) {
				$this->routes[ $definition->id ] = $definition->routes[0];
			}
		};
		Default_Reports::register( $registry );

		$served = array();
		foreach ( $registry->local as $report_id => $capability ) {
			$served[ $registry->routes[ $report_id ] ] = $capability;
		}
		ksort( $served );

		$this->assertSame( $served, $reports );
	}

	public function test_a_request_without_provider_still_goes_to_wordpress_com() {
		$response = $this->get_report( array( 'report_fields' => self::FIELDS ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'wpcom', $response->get_headers()['X-Jetpack-Report-Provider'] );
		$this->assertCount( 1, $this->wpcom_requests );
		$this->assertSame( array(), $this->core_queries );
	}

	/**
	 * @dataProvider data_settings
	 *
	 * @param mixed       $option   Stored provider names, null when unset.
	 * @param mixed       $filtered What the filter returns, null when unfiltered.
	 * @param array       $params   Params replacing `provider=auto` and the local defaults; null removes one.
	 * @param int         $status   Expected status.
	 * @param string      $answer   Expected provider header, or error code.
	 * @param string|null $names    Provider the error message names.
	 */
	#[DataProvider( 'data_settings' )]
	public function test_serves_auto_from_the_providers_the_site_setting_allows( $option, $filtered, array $params, $status, $answer, $names = null ) {
		if ( null !== $option ) {
			update_option( 'jetpack_woocommerce_stats_report_providers', $option );
		}
		if ( null !== $filtered ) {
			add_filter( 'jetpack_woocommerce_stats_report_providers', static fn() => $filtered );
		}

		$response = $this->get_local( $params + array( 'provider' => 'auto' ) );

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $answer, 200 === $status ? $response->get_headers()['X-Jetpack-Report-Provider'] : $response->get_data()['code'] );
		if ( null !== $names ) {
			$this->assertStringContainsString( $names . ' provider', $response->get_data()['message'] );
		}
	}

	/**
	 * @return array<string, array{0: mixed, 1: mixed, 2: array, 3: int, 4: string, 5?: string}>
	 */
	public static function data_settings() {
		return array(
			'no setting'                             => array( null, null, array(), 200, 'wpcom' ),
			'local'                                  => array( 'local', null, array(), 200, 'local' ),
			'local, the whole contract'              => array( 'local', null, array( 'report_fields' => null ), 422, 'unsupported_fields' ),
			'local then wpcom, fields local serves'  => array( 'local,wpcom', null, array(), 200, 'local' ),
			'local then wpcom, the whole contract'   => array( 'local,wpcom', null, array( 'report_fields' => null ), 200, 'wpcom' ),
			'local then wpcom, over the cap'         => array( 'local,wpcom', null, self::range( '2025-01-01', '2026-05-16' ), 200, 'wpcom' ),
			'wpcom then local'                       => array( 'wpcom,local', null, array(), 200, 'wpcom' ),
			'the filter over the option, as a list'  => array( 'local', array( 'wpcom' ), array(), 200, 'wpcom' ),
			'an unregistered provider first'         => array( 'mars,local', null, array(), 200, 'local' ),
			'unregistered first, local refuses'      => array( 'mars,local', null, array( 'report_fields' => null ), 422, 'unsupported_fields' ),
			'only an unregistered provider'          => array( 'mars', null, array(), 422, 'unsupported_provider', 'mars' ),
			'only blank names'                       => array( array( ' ', '' ), null, array(), 200, 'wpcom' ),
			'a filter returning an object'           => array( 'local', new \stdClass(), array(), 200, 'wpcom' ),
			'no provider on a local site'            => array( 'local', null, array( 'provider' => null ), 200, 'wpcom' ),
			'provider=wpcom on a local site'         => array( 'local', null, array( 'provider' => 'wpcom' ), 200, 'wpcom' ),
			'provider=local on a WordPress.com site' => array( 'wpcom', null, array( 'provider' => 'local' ), 200, 'local' ),
		);
	}

	public function test_auto_does_not_fall_back_to_the_next_provider_when_the_chosen_one_is_not_ready() {
		update_option( 'jetpack_woocommerce_stats_report_providers', 'local,wpcom' );
		$GLOBALS['woocommerce_stats_mock_analytics_off'] = true;

		$response = $this->get_local( array( 'provider' => 'auto' ) );

		$this->assertSame( 'local_unavailable', $response->get_data()['code'] );
		$this->assertSame( array(), $this->wpcom_requests );
	}

	public function test_merges_the_customer_counts_of_each_run_by_interval() {
		update_option( 'timezone_string', 'America/New_York' );
		$first_hour  = array( '2026-11-01 00:00:00', '2026-11-01 00:59:59' );
		$second_hour = array( '2026-11-01 01:00:00', '2026-11-01 01:59:59' );
		$third_hour  = array( '2026-11-01 02:00:00', '2026-11-01 02:59:59' );
		// Core lists the repeated hour once when it has orders, and twice when it has none.
		$this->core_pages = array(
			$this->customers_page( 3, array( array( $first_hour, 1 ), array( $second_hour, 0 ), array( $second_hour, 0 ), array( $third_hour, 2 ) ) ),
			$this->customers_page( 7, array( array( $first_hour, 1 ), array( $second_hour, 4 ), array( $third_hour, 3 ) ) ),
		);

		$response = $this->get_local(
			array(
				'report_fields' => 'new_customers,returning_customers,total_customers',
				'from'          => '2026-11-01T00:00:00',
				'to'            => '2026-11-01T02:59:59',
				'interval'      => 'hour',
			),
			'customers/by-date'
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'new_customers'       => '3',
				'total_customers'     => '7',
				'date_start'          => '2026-11-01T00:00:00-04:00',
				'date_end'            => '2026-11-01T02:59:59-05:00',
				'returning_customers' => '4',
			),
			$data['summary']
		);
		$this->assertSame(
			array(
				array( '2026-11-01 00', '1', '0', '1' ),
				array( '2026-11-01 01', '0', '4', '4' ),
				array( '2026-11-01 02', '2', '1', '3' ),
			),
			array_map(
				static fn( $row ) => array( $row['time_interval'], $row['new_customers'], $row['returning_customers'], $row['total_customers'] ),
				$data['data']
			)
		);
		$this->assertContains( 'new_customer_sales', $data['unsupported_fields'] );
		$this->assertNotContains( 'new_customers', $data['unsupported_fields'] );
		$this->assertSame( 'customers.by_date@1', $response->get_headers()['X-Jetpack-Report-Contract'] );
	}

	/**
	 * @dataProvider data_returning_customers
	 *
	 * @param array       $new_totals Core's totals for the new customers.
	 * @param array       $all_totals Core's totals for every customer.
	 * @param string|null $returning  The returning customers expected, or null for a refused answer.
	 */
	#[DataProvider( 'data_returning_customers' )]
	public function test_takes_returning_customers_as_those_who_are_not_new( array $new_totals, array $all_totals, $returning ) {
		$this->core_pages = array(
			array( 'totals' => $new_totals ) + $this->customers_page( 0 ),
			array( 'totals' => $all_totals ) + $this->customers_page( 0 ),
		);

		$response = $this->get_local( array( 'report_fields' => 'returning_customers' ), 'customers/by-date' );
		$data     = $response->get_data();

		$this->assertSame( null === $returning ? 502 : 200, $response->get_status() );
		$this->assertSame( $returning, $data['summary']['returning_customers'] ?? null );
	}

	/**
	 * @return array<string, array{0: array, 1: array, 2: string|null}>
	 */
	public static function data_returning_customers() {
		return array(
			'a first and a repeat order in the period' => array( array( 'total_customers' => 1 ), array( 'total_customers' => 1 ), '0' ),
			'only a refund in the period'              => array( array( 'total_customers' => 0 ), array( 'total_customers' => 0 ), '0' ),
			'no count of new customers'                => array( array(), array( 'total_customers' => 4 ), null ),
			'no count of all customers'                => array( array( 'total_customers' => 4 ), array(), null ),
		);
	}

	/**
	 * @dataProvider data_customer_runs
	 *
	 * @param string $fields The `report_fields` param.
	 * @param array  $runs   The `customer_type` of each request core should get, null for none.
	 */
	#[DataProvider( 'data_customer_runs' )]
	public function test_runs_core_only_for_the_customer_counts_asked_for( $fields, array $runs ) {
		$this->core_pages = array_fill( 0, 2, $this->customers_page( 1 ) );

		$response = $this->get_local( array( 'report_fields' => $fields ), 'customers/by-date' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $runs, array_map( static fn( $query ) => $query['customer_type'] ?? null, $this->core_queries ) );
		$this->assertSame( array_fill( 0, count( $runs ), 'none' ), array_column( $this->core_queries, 'refunds' ) );
	}

	/**
	 * @return array<string, array{0: string, 1: array}>
	 */
	public static function data_customer_runs() {
		return array(
			'both types'         => array( 'new_customers,returning_customers', array( 'new', null ) ),
			'only the returning' => array( 'returning_customers', array( 'new', null ) ),
			'only the new'       => array( 'new_customers', array( 'new' ) ),
			'only the total'     => array( 'total_customers', array( null ) ),
		);
	}

	public function test_serves_each_customer_type_from_the_totals_of_its_own_core_run() {
		$this->core_pages = array( $this->customer_type_page( 150.5, 3 ), $this->customer_type_page( 249.25, 5 ) );

		$response = $this->get_customer_types();
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'new_customer_sales'        => '150.5',
				'new_customer_orders'       => '3',
				'returning_customer_sales'  => '249.25',
				'returning_customer_orders' => '5',
				'date_start'                => '2026-10-01T00:00:00+00:00',
				'date_end'                  => '2026-10-31T23:59:59+00:00',
				'total_net_sales'           => '399.75',
				'total_orders'              => '8',
			),
			$data['summary']
		);
		$this->assertSame( array(), $data['data'] );
		$this->assertContains( 'new_customer_refunds', $data['unsupported_fields'] );
		$this->assertSame( 'customers.new_returning@1', $response->get_headers()['X-Jetpack-Report-Contract'] );
		// One yearly page each, whatever core's page count, with the date type core's route would drop.
		$this->assertSame(
			array( array( 'new', 'date_paid', 'year', 1 ), array( 'returning', 'date_paid', 'year', 1 ) ),
			array_map( static fn( $query ) => array( $query['customer_type'], $query['date_type'], $query['interval'], $query['page'] ), $this->core_queries )
		);
	}

	/**
	 * @dataProvider data_customer_type_runs
	 *
	 * @param string $fields The `report_fields` param.
	 * @param array  $runs   The `customer_type` of each request core should get.
	 */
	#[DataProvider( 'data_customer_type_runs' )]
	public function test_runs_core_only_for_the_customer_types_asked_for( $fields, array $runs ) {
		$this->core_pages = array_fill( 0, 2, $this->customer_type_page( 10, 1 ) );

		$response = $this->get_customer_types( array( 'report_fields' => $fields ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $runs, array_column( $this->core_queries, 'customer_type' ) );
	}

	/**
	 * @return array<string, array{0: string, 1: array}>
	 */
	public static function data_customer_type_runs() {
		return array(
			'only the new'       => array( 'new_customer_sales', array( 'new' ) ),
			'only the returning' => array( 'returning_customer_orders', array( 'returning' ) ),
			'a total'            => array( 'total_orders', array( 'new', 'returning' ) ),
		);
	}

	public function test_leaves_out_a_total_core_cannot_add_up() {
		$this->core_pages = array( $this->customer_type_page( 10, 1 ), array( 'totals' => array( 'orders_count' => 2 ) ) + $this->customer_type_page( 0, 0 ) );

		$response = $this->get_customer_types( array( 'report_fields' => 'total_net_sales' ) );

		$this->assertSame( 502, $response->get_status() );
		$this->assertSame( 'contract_violation', $response->get_data()['code'] );
	}

	/**
	 * @dataProvider data_customer_type_filters
	 *
	 * @param array|null $filters  The `filters` param, null for none.
	 * @param string     $provider The provider expected to serve it.
	 * @param int        $requests Requests expected to reach core.
	 */
	#[DataProvider( 'data_customer_type_filters' )]
	public function test_leaves_a_filtered_customer_type_split_to_the_next_provider( $filters, $provider, $requests ) {
		update_option( 'jetpack_woocommerce_stats_report_providers', 'local,wpcom' );
		$this->core_pages = array_fill( 0, 2, $this->customer_type_page( 10, 1 ) );

		$response = $this->get_customer_types(
			array(
				'provider' => 'auto',
				'filters'  => $filters,
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $provider, $response->get_headers()['X-Jetpack-Report-Provider'] );
		$this->assertCount( $requests, $this->core_queries );
	}

	/**
	 * @return array<string, array{0: array|null, 1: string, 2: int}>
	 */
	public static function data_customer_type_filters() {
		return array(
			'every product' => array( null, 'local', 2 ),
			'bookings'      => array( self::BOOKINGS_FILTER, 'wpcom', 0 ),
		);
	}

	public function test_lists_the_products_core_ranks_by_net_revenue() {
		$this->core_pages = array(
			$this->products_page( 1, array( array( 20, 'simple', 'Hoodie', 50.5 ), array( 31, null, 'Mug (Deleted)', 10 ) ) ),
		);

		$response = $this->get_products( array( 'filters' => null ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'product_id'          => '20',
					'product_name'        => 'Hoodie',
					'product_net_revenue' => '50.5',
				),
				array(
					'product_id'          => '31',
					'product_name'        => 'Mug (Deleted)',
					'product_net_revenue' => '10',
				),
			),
			$data['data']
		);
		$this->assertSame( array( 'date_start', 'date_end' ), array_keys( $data['summary'] ) );
		$this->assertContains( 'total_revenue', $data['unsupported_fields'] );
		$this->assertNotContains( 'product_name', $data['unsupported_fields'] );
		$this->assertSame( 'products@1', $response->get_headers()['X-Jetpack-Report-Contract'] );
		$this->assertSame(
			array( 'net_revenue', 'desc', true, 25, 1 ),
			array( $this->core_queries[0]['orderby'], $this->core_queries[0]['order'], $this->core_queries[0]['extended_info'], $this->core_queries[0]['per_page'], $this->core_queries[0]['page'] )
		);
	}

	/**
	 * @dataProvider data_product_lists
	 *
	 * @param array      $pages    Each core page's products, as `[ id, type, name, net revenue ]`.
	 * @param array|null $filters  The `filters` param, null for none.
	 * @param int[]      $ids      Products expected, in order.
	 * @param int        $requests Requests expected to reach core.
	 */
	#[DataProvider( 'data_product_lists' )]
	public function test_reads_on_until_it_has_the_products_the_filter_keeps( array $pages, $filters, array $ids, $requests ) {
		$this->core_pages = array_map( fn( $products ) => $this->products_page( count( $pages ), $products ), $pages );

		$response = $this->get_products(
			array(
				'filters' => $filters,
				'limit'   => 2,
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array_map( 'strval', $ids ), array_column( $response->get_data()['data'], 'product_id' ) );
		$this->assertSame( range( 1, $requests ), array_column( $this->core_queries, 'page' ) );
	}

	/**
	 * @return array<string, array{0: array, 1: array|null, 2: int[], 3: int}>
	 */
	public static function data_product_lists() {
		$subscriptions = array_map( static fn( $id ) => array( $id, 'subscription', 'Box', 9 ), range( 100, 124 ) );

		return array(
			'no filter'                     => array( array( array( array( 1, 'subscription', 'Box', 9 ), array( 2, 'simple', 'Mug', 8 ), array( 3, 'simple', 'Cup', 7 ) ) ), null, array( 1, 2 ), 1 ),
			'other types on the first page' => array( array( array( array( 1, 'subscription', 'Box', 9 ), array( 2, 'simple', 'Mug', 8 ) ), array( array( 3, 'bundle', 'Set', 7 ), array( 4, 'variable', 'Tee', 6 ), array( 5, 'simple', 'Cup', 5 ) ) ), self::PHYSICAL_FILTER, array( 2, 4 ), 2 ),
			'a deleted product'             => array( array( array( array( 1, null, 'Box (Deleted)', 9 ), array( 2, 'simple', 'Mug', 8 ) ) ), self::PHYSICAL_FILTER, array( 2 ), 1 ),
			'one type'                      => array(
				array( array( array( 1, 'variable', 'Tee', 9 ), array( 2, 'simple', 'Mug', 8 ) ) ),
				array(
					array(
						'key'     => 'product_type',
						'value'   => 'simple',
						'compare' => '=',
					),
				),
				array( 2 ),
				1,
			),
			'500 rows, every page read'     => array( array_fill( 0, 20, $subscriptions ), self::PHYSICAL_FILTER, array(), 20 ),
			'full after the first of 21'    => array( array_merge( array( array( array( 1, 'simple', 'Mug', 9 ), array( 2, 'simple', 'Cup', 8 ) ) ), array_fill( 0, 20, $subscriptions ) ), self::PHYSICAL_FILTER, array( 1, 2 ), 1 ),
		);
	}

	/**
	 * @dataProvider data_product_date_types
	 *
	 * @param string|null $option Stored `woocommerce_date_type`, null when unset.
	 * @param array       $params Params of the request.
	 * @param array       $joins  Core's joins before the filter.
	 * @param string      $column Order stats column the period bounds expected, or the lookup's date_created.
	 * @param array       $join   Joins core should run.
	 * @param string|null $date   The order date the cache key carries, null for core's own.
	 */
	#[DataProvider( 'data_product_date_types' )]
	public function test_bounds_the_products_by_the_date_type_on_the_order_stats( $option, array $params, array $joins, $column, array $join, $date ) {
		if ( null !== $option ) {
			update_option( 'woocommerce_date_type', $option );
		}
		$this->core_pages = array( $this->products_page( 1, array( array( 2, 'simple', 'Mug', 8 ) ) ) );

		$response = $this->get_products( $params, $joins );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $join, $this->core_sql[0]['join'] );
		$this->assertSame(
			array(
				'AND ( wp_wc_order_stats.status NOT IN ( \'wc-pending\' ) )',
				"AND {$column} <= '2026-10-31 23:59:59'",
				"AND {$column} >= '2026-10-01 00:00:00'",
			),
			$this->core_sql[0]['where']
		);
		$this->assertSame( $date, $this->core_sql[0]['args']['jetpack_woocommerce_stats_order_date'] ?? null );
		$this->assertSame( array( true, true ), $this->core_sql[0]['cache'] );
		$this->assertFalse( has_filter( 'woocommerce_analytics_clauses_join_products_subquery' ) );
		$this->assertFalse( has_filter( 'woocommerce_analytics_clauses_where_products_subquery' ) );
		$this->assertFalse( has_filter( 'woocommerce_analytics_products_query_args' ) );
		$this->assertFalse( has_filter( 'woocommerce_analytics_report_should_use_cache' ) );
	}

	/**
	 * @return array<string, array{0: string|null, 1: array, 2: array, 3: string, 4: array, 5: string|null}>
	 */
	public static function data_product_date_types() {
		$stats_join = array( 'JOIN wp_wc_order_stats ON wp_wc_order_product_lookup.order_id = wp_wc_order_stats.order_id' );
		$spaced     = array( "LEFT join  `wp_wc_order_stats`\tON wp_wc_order_product_lookup.order_id = wp_wc_order_stats.order_id" );
		$straight   = array( 'STRAIGHT_JOIN wp_wc_order_stats ON wp_wc_order_product_lookup.order_id = wp_wc_order_stats.order_id' );
		$aliased    = array( 'JOIN wp_wc_order_stats AS stats ON wp_wc_order_product_lookup.order_id = stats.order_id' );

		return array(
			'date created stays core\'s'     => array( 'date_created', array(), $stats_join, 'wp_wc_order_product_lookup.`date_created`', $stats_join, null ),
			'date paid, the default'         => array( null, array(), $stats_join, 'wp_wc_order_stats.`date_paid`', $stats_join, 'date_paid' ),
			'date completed by the request'  => array( 'date_created', array( 'date_type' => 'completed' ), $stats_join, 'wp_wc_order_stats.`date_completed`', $stats_join, 'date_completed' ),
			'date paid without core\'s join' => array( 'date_paid', array(), array(), 'wp_wc_order_stats.`date_paid`', $stats_join, 'date_paid' ),
			'core\'s join spelled otherwise' => array( 'date_paid', array(), $spaced, 'wp_wc_order_stats.`date_paid`', $spaced, 'date_paid' ),
			'core\'s join as STRAIGHT_JOIN'  => array( 'date_paid', array(), $straight, 'wp_wc_order_stats.`date_paid`', $straight, 'date_paid' ),
			'core\'s join under an alias'    => array( 'date_paid', array(), $aliased, 'wp_wc_order_stats.`date_paid`', array_merge( $aliased, $stats_join ), 'date_paid' ),
		);
	}

	/**
	 * @dataProvider data_other_core_bounds
	 *
	 * @param string $bound Core's period bound, `%1$s` the comparison and `%2$s` the date.
	 * @param string $after Comparison of the lower bound.
	 */
	#[DataProvider( 'data_other_core_bounds' )]
	public function test_refuses_a_paid_date_list_when_core_bounds_the_period_another_way( $bound, $after ) {
		$this->core_bound = $bound;
		$this->core_after = $after;
		$this->core_pages = array( $this->products_page( 1, array( array( 2, 'simple', 'Mug', 8 ) ) ) );

		$response = $this->get_products();

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'local_unavailable', $response->get_data()['code'] );
		$this->assertSame( array( true, false ), $this->core_sql[0]['cache'] );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function data_other_core_bounds() {
		return array(
			'another clause'   => array( 'AND DATE( wp_wc_order_product_lookup.date_created ) %1$s \'%2$s\'', '>=' ),
			'two upper bounds' => array( 'AND wp_wc_order_product_lookup.`date_created` %1$s \'%2$s\'', '<=' ),
		);
	}

	public function test_refuses_rather_than_list_fewer_products_than_the_rows_past_500_could_add() {
		$subscriptions    = array_map( static fn( $id ) => array( $id, 'subscription', 'Box', 9 ), range( 100, 124 ) );
		$this->core_pages = array_map( fn( $products ) => $this->products_page( 21, $products ), array_fill( 0, 21, $subscriptions ) );

		$response = $this->get_products();

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'unsupported_parameter', $response->get_data()['code'] );
		$this->assertSame( 'source', $response->get_data()['data']['refusal'] );
		$this->assertSame( range( 1, 20 ), array_column( $this->core_queries, 'page' ) );
	}

	/**
	 * @dataProvider data_unservable_product_requests
	 *
	 * @param array  $params Params replacing the defaults.
	 * @param int    $status Expected status.
	 * @param string $code   Expected error code.
	 */
	#[DataProvider( 'data_unservable_product_requests' )]
	public function test_refuses_a_product_list_it_cannot_apply_before_reaching_core( array $params, $status, $code ) {
		$response = $this->get_products( $params );

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
		$this->assertSame( array(), $this->core_queries );
	}

	/**
	 * @return array<string, array{0: array, 1: int, 2: string}>
	 */
	public static function data_unservable_product_requests() {
		$filter = self::PHYSICAL_FILTER[0];

		return array(
			'a filter on another key' => array( array( 'filters' => array( array( 'key' => 'virtual' ) + $filter ) ), 422, 'unsupported_parameter' ),
			'a NOT IN filter'         => array( array( 'filters' => array( array( 'compare' => 'NOT IN' ) + $filter ) ), 422, 'unsupported_parameter' ),
			'filters as a string'     => array( array( 'filters' => 'product_type' ), 422, 'unsupported_parameter' ),
			'an order of its own'     => array( array( 'orderby' => 'items_sold' ), 422, 'unsupported_parameter' ),
			'an interval'             => array( array( 'interval' => 'day' ), 422, 'unsupported_parameter' ),
			'no limit'                => array( array( 'limit' => null ), 400, 'missing_parameter' ),
			'a limit past one page'   => array( array( 'limit' => '101' ), 400, 'invalid_parameter' ),
			'a limit of none'         => array( array( 'limit' => '0' ), 400, 'invalid_parameter' ),
		);
	}

	public function test_gives_orders_stats_the_date_type_its_route_drops() {
		update_option( 'woocommerce_date_type', 'date_created' );
		$this->core_pages = array( $this->customers_page( 1 ) );

		$this->get_local(
			array(
				'report_fields' => 'total_customers',
				'date_type'     => 'completed',
			),
			'customers/by-date'
		);

		$this->assertSame( 'date_completed', $this->core_queries[0]['date_type'] );
		$this->assertFalse( has_filter( 'woocommerce_analytics_orders_stats_query_args' ) );
	}

	public function test_removes_the_orders_stats_date_type_when_core_throws() {
		$this->core_throws = true;

		try {
			$this->get_local( array( 'report_fields' => 'total_customers' ), 'customers/by-date' );
		} catch ( \RuntimeException $exception ) {
			$this->assertSame( 'Core failed.', $exception->getMessage() );
			$this->assertFalse( has_filter( 'woocommerce_analytics_orders_stats_query_args' ) );
			return;
		}
		$this->fail( 'Core\'s exception should reach the caller.' );
	}

	/**
	 * Stand-ins for core's revenue and orders stats routes, with their capability check.
	 */
	public function register_core_route() {
		foreach ( array( 'revenue/stats', 'orders/stats', 'products' ) as $report ) {
			register_rest_route(
				'wc-analytics',
				"/reports/{$report}",
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'answer_as_core_' . strtok( $report, '/' ) ),
					'permission_callback' => function () {
						return current_user_can( 'view_woocommerce_reports' ) ? true : new \WP_Error( 'woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', array( 'status' => 403 ) );
					},
				)
			);
		}
	}

	/**
	 * Answer the revenue stats route.
	 *
	 * @param WP_REST_Request $request The core request.
	 * @return WP_REST_Response
	 */
	public function answer_as_core_revenue( WP_REST_Request $request ) {
		return $this->answer_as_core( $request->get_query_params() );
	}

	/**
	 * Answer the orders stats route, which leaves `date_type` out of the query args it filters.
	 *
	 * @param WP_REST_Request $request The core request.
	 * @return WP_REST_Response
	 * @throws \RuntimeException When the test makes core fail.
	 */
	public function answer_as_core_orders( WP_REST_Request $request ) {
		if ( $this->core_throws ) {
			throw new \RuntimeException( 'Core failed.' );
		}
		$args = array_diff_key( $request->get_query_params(), array( 'date_type' => true ) );

		return $this->answer_as_core( apply_filters( 'woocommerce_analytics_orders_stats_query_args', $args ) );
	}

	/**
	 * Answer the products route with the page of products it asks for.
	 *
	 * @param WP_REST_Request $request The core request.
	 * @return WP_REST_Response
	 */
	public function answer_as_core_products( WP_REST_Request $request ) {
		$this->core_queries[] = $request->get_query_params();
		$page                 = $this->core_pages[ (int) $request['page'] - 1 ];

		// As core: the query args filtered, the cache read, the clauses filtered as the SQL is built, then the cache written.
		$args             = apply_filters( 'woocommerce_analytics_products_query_args', array( 'per_page' => 25 ) );
		$read             = apply_filters( 'woocommerce_analytics_report_should_use_cache', true, 'products' );
		$this->core_sql[] = array(
			'args'  => $args,
			'join'  => apply_filters( 'woocommerce_analytics_clauses_join_products_subquery', $this->core_joins ),
			'where' => apply_filters(
				'woocommerce_analytics_clauses_where_products_subquery',
				array(
					'AND ( wp_wc_order_stats.status NOT IN ( \'wc-pending\' ) )',
					sprintf( $this->core_bound, '<=', '2026-10-31 23:59:59' ),
					sprintf( $this->core_bound, $this->core_after, '2026-10-01 00:00:00' ),
				)
			),
			'cache' => array( $read, apply_filters( 'woocommerce_analytics_report_should_use_cache', true, 'products' ) ),
		);

		$response = new WP_REST_Response( $page['products'] );
		$response->header( 'X-WP-TotalPages', (string) $page['pages'] );

		return $response;
	}

	/**
	 * Answer the next core page, and record the query.
	 *
	 * @param array $query Query args core reads.
	 * @return WP_REST_Response
	 */
	private function answer_as_core( array $query ) {
		$this->core_queries[] = $query;
		$page                 = $this->core_pages[ count( $this->core_queries ) - 1 ];

		$response = new WP_REST_Response(
			array(
				'totals'    => $page['totals'],
				'intervals' => $page['intervals'],
			)
		);
		$response->header( 'X-WP-TotalPages', (string) $page['pages'] );

		return $response;
	}

	/**
	 * Answer WordPress.com's report, and record the request.
	 *
	 * @param mixed  $pre  Short-circuit value.
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return array
	 */
	public function answer_as_wordpress_com( $pre, $args, $url ) {
		$this->wpcom_requests[] = $url;
		$customer_types         = '{"summary":{"new_customer_sales":"1","new_customer_orders":"1","returning_customer_sales":"1","returning_customer_orders":"1","total_net_sales":"2","total_orders":"2"},"data":[]}';

		return array(
			'response' => array( 'code' => 200 ),
			'body'     => false !== strpos( $url, 'customers/new-returning' ) ? $customer_types : '{"summary":{"orders_no":"2","orders_value_net":"1","orders_value_gross":"1","total_sales":"1","average_order_value":"1","avg_items":"1","coupons":"0","refunds":"0","total_items":"0"},"data":[]}',
			'headers'  => array(),
		);
	}

	/**
	 * A core page with one total over two orders.
	 *
	 * @param int   $pages     Pages core reports.
	 * @param array $intervals Each `[ date_start, date_end, subtotals ]`.
	 * @return array
	 */
	private function core_page( $pages, array $intervals = array() ) {
		return array(
			'totals'    => $this->core_row( 2 ),
			'intervals' => array_map(
				static function ( $interval ) {
					return array(
						'interval'   => substr( $interval[0], 0, 10 ),
						'date_start' => $interval[0],
						'date_end'   => $interval[1],
						'subtotals'  => $interval[2],
					);
				},
				$intervals
			),
			'pages'     => $pages,
		);
	}

	/**
	 * A page of core's orders stats by hour, with only the distinct customers.
	 *
	 * @param int   $total Customers of the period.
	 * @param array $hours Each `[ [ date_start, date_end ], customers ]`.
	 * @return array
	 */
	private function customers_page( $total, array $hours = array() ) {
		return array(
			'totals'    => array( 'total_customers' => $total ),
			'intervals' => array_map(
				static function ( $hour ) {
					list( $dates, $customers ) = $hour;

					return array(
						'interval'   => substr( $dates[0], 0, 13 ),
						'date_start' => $dates[0],
						'date_end'   => $dates[1],
						'subtotals'  => array( 'total_customers' => $customers ),
					);
				},
				$hours
			),
			'pages'     => 1,
		);
	}

	/**
	 * Core's orders stats for one customer type, which reports more pages than the totals need.
	 *
	 * @param float $net_revenue Net sales.
	 * @param int   $orders      Orders count.
	 * @return array
	 */
	private function customer_type_page( $net_revenue, $orders ) {
		return array(
			'totals'    => array(
				'net_revenue'  => $net_revenue,
				'orders_count' => $orders,
			),
			'intervals' => array(),
			'pages'     => 3,
		);
	}

	/**
	 * A page of core's products report, and the product types the store has.
	 *
	 * @param int   $pages    Pages core reports.
	 * @param array $products Each `[ id, type, name, net revenue ]`, the type null for a deleted product.
	 * @return array
	 */
	private function products_page( $pages, array $products ) {
		foreach ( $products as $product ) {
			if ( null !== $product[1] ) {
				$GLOBALS['woocommerce_stats_mock_product_types'][ $product[0] ] = $product[1];
			}
		}

		return array(
			'products' => array_map(
				static fn( $product ) => array(
					'product_id'    => $product[0],
					'items_sold'    => 1,
					'net_revenue'   => $product[3],
					'orders_count'  => 1,
					'extended_info' => array(
						'name' => $product[2],
						'sku'  => 'SKU-' . $product[0],
					),
				),
				$products
			),
			'pages'    => $pages,
		);
	}

	/**
	 * Core totals or subtotals, as core types them.
	 *
	 * @param int $orders Orders count; the averages are 0 without orders, as core casts them.
	 * @return array
	 */
	private function core_row( $orders ) {
		return array(
			'orders_count'        => $orders,
			'num_items_sold'      => 3 * $orders,
			'gross_sales'         => $orders ? 110.25 : 0,
			'total_sales'         => $orders ? 100.0 : 0,
			'coupons'             => $orders ? 4 : 0,
			'refunds'             => $orders ? 5.0 : 0,
			'net_revenue'         => $orders ? 90.5 : 0,
			'avg_items_per_order' => $orders ? 1.5 : 0.0,
			'avg_order_value'     => $orders ? 45.25 : 0.0,
			'segments'            => array(),
		);
	}

	/**
	 * A day range.
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return array
	 */
	private static function range( $from, $to ) {
		return array(
			'from' => $from . 'T00:00:00',
			'to'   => $to . 'T23:59:59',
		);
	}

	/**
	 * Read a report from the local provider: October 2026 by day, the served orders fields, unless replaced.
	 *
	 * @param array  $params Params replacing the defaults; null removes one.
	 * @param string $route  Route below `analytics/reports/`.
	 * @return WP_REST_Response
	 */
	private function get_local( array $params = array(), $route = 'orders/by-date' ) {
		return $this->get_report(
			$params + array(
				'provider'      => 'local',
				'report_fields' => self::FIELDS,
				'from'          => '2026-10-01T00:00:00',
				'to'            => '2026-10-02T23:59:59',
				'interval'      => 'day',
			),
			$route
		);
	}

	/**
	 * Read the products the Top performing products widget lists, from the local provider, unless replaced.
	 *
	 * @param array      $params Params replacing the defaults; null removes one.
	 * @param array|null $joins  Core's joins on the products subquery, when not the order stats one.
	 * @return WP_REST_Response
	 */
	private function get_products( array $params = array(), ?array $joins = null ) {
		$this->core_joins = $joins ?? $this->core_joins;

		return $this->get_report(
			$params + array(
				'provider'      => 'local',
				'report_fields' => 'product_id,product_name,product_net_revenue',
				'from'          => '2026-10-01T00:00:00',
				'to'            => '2026-10-31T23:59:59',
				'limit'         => '5',
				'filters'       => self::PHYSICAL_FILTER,
			),
			'products'
		);
	}

	/**
	 * Read the split of the Revenue by customer type widget, for October 2026, from the local provider, unless replaced.
	 *
	 * @param array $params Params replacing the defaults; null removes one.
	 * @return WP_REST_Response
	 */
	private function get_customer_types( array $params = array() ) {
		return $this->get_report(
			$params + array(
				'provider'      => 'local',
				'report_fields' => 'new_customer_sales,new_customer_orders,returning_customer_sales,returning_customer_orders,total_net_sales,total_orders',
				'from'          => '2026-10-01T00:00:00',
				'to'            => '2026-10-31T23:59:59',
			),
			'customers/new-returning'
		);
	}

	/**
	 * Read a report through the proxy.
	 *
	 * @param array  $params Query params; null removes one.
	 * @param string $route  Route below `analytics/reports/`.
	 * @return WP_REST_Response
	 */
	private function get_report( array $params, $route = 'orders/by-date' ) {
		$request = new WP_REST_Request( 'GET', '/' . Api_Proxy_Controller::REST_NAMESPACE . '/proxy/v2/analytics/reports/' . $route );
		$request->set_query_params( array_filter( $params, static fn( $value ) => null !== $value ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Create a user with an extra capability.
	 *
	 * @param string $role Role.
	 * @param string $cap  Capability to add.
	 * @return int
	 */
	private function create_user( $role, $cap ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'reader_' . wp_rand(),
				'user_pass'  => 'password',
				'role'       => $role,
			)
		);
		( new \WP_User( $user_id ) )->add_cap( $cap );

		return $user_id;
	}
}
