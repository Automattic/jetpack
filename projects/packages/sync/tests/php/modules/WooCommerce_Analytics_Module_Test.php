<?php
/**
 * Test file for Automattic\Jetpack\Sync\Modules\WooCommerce_Analytics
 *
 * @package automattic/jetpack-sync
 */

namespace Automattic\Jetpack\Sync;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;

/**
 * Class WooCommerce_Analytics_Module_Test
 *
 * Covers the public module contract that does not require a WooCommerce runtime.
 *
 * @covers Automattic\Jetpack\Sync\Modules\WooCommerce_Analytics
 */
#[CoversClass( Modules\WooCommerce_Analytics::class )]
class WooCommerce_Analytics_Module_Test extends BaseTestCase {

	/**
	 * The module instance.
	 *
	 * @var Modules\WooCommerce_Analytics
	 */
	private $module;

	/**
	 * The `pre_option_*` callbacks that set the site's timezone, keyed by option.
	 *
	 * @var callable[]
	 */
	private $timezone_filters = array();

	/**
	 * Runs once before the tests.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		require_once __DIR__ . '/../stubs/class-wc-datetime.php';
		require_once __DIR__ . '/../stubs/woocommerce-analytics-functions.php';
	}

	/**
	 * Runs before every test in this class.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->use_site_timezone( '', 0 );
		$this->module = new Modules\WooCommerce_Analytics();
	}

	/**
	 * Runs after every test in this class.
	 */
	protected function tearDown(): void {
		remove_filter( 'jetpack_sync_options_whitelist', array( $this->module, 'add_woocommerce_analytics_options_whitelist' ), 10 );
		remove_filter( 'jetpack_sync_post_meta_whitelist', array( $this->module, 'add_woocommerce_analytics_post_meta_whitelist' ), 10 );
		remove_filter( 'pre_option_timezone_string', $this->timezone_filters['timezone_string'] );
		remove_filter( 'pre_option_gmt_offset', $this->timezone_filters['gmt_offset'] );
		parent::tearDown();
	}

	/**
	 * Set the site's timezone options through filters, which tests that swap in a stub $wpdb can still read.
	 *
	 * @param string $timezone_string The `timezone_string` option.
	 * @param float  $gmt_offset      The `gmt_offset` option.
	 */
	private function use_site_timezone( $timezone_string, $gmt_offset ) {
		foreach ( array( 'timezone_string', 'gmt_offset' ) as $option ) {
			if ( isset( $this->timezone_filters[ $option ] ) ) {
				remove_filter( "pre_option_{$option}", $this->timezone_filters[ $option ] );
			}
		}

		$this->timezone_filters = array(
			'timezone_string' => static function () use ( $timezone_string ) {
				return $timezone_string;
			},
			'gmt_offset'      => static function () use ( $gmt_offset ) {
				return $gmt_offset;
			},
		);
		add_filter( 'pre_option_timezone_string', $this->timezone_filters['timezone_string'] );
		add_filter( 'pre_option_gmt_offset', $this->timezone_filters['gmt_offset'] );
	}

	/**
	 * The module registers its minimum data requirements.
	 */
	public function test_registers_minimum_data_requirements() {
		$this->assertSame( 10, has_filter( 'jetpack_sync_options_whitelist', array( $this->module, 'add_woocommerce_analytics_options_whitelist' ) ) );
		$this->assertSame( 10, has_filter( 'jetpack_sync_post_meta_whitelist', array( $this->module, 'add_woocommerce_analytics_post_meta_whitelist' ) ) );
	}

	/**
	 * The module can load without WooCommerce's OrderAttributionMeta trait.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_module_does_not_require_order_attribution_meta_trait() {
		$this->assertFalse( trait_exists( 'Automattic\\WooCommerce\\Internal\\Traits\\OrderAttributionMeta', false ) );
		$this->assertInstanceOf( Modules\WooCommerce_Analytics::class, $this->module );
	}

	/**
	 * Consumers can add options without duplicating the module minimum.
	 */
	public function test_adds_options_whitelist_minimum() {
		$options = $this->module->add_woocommerce_analytics_options_whitelist( array( 'consumer_option' ) );

		$this->assertSame(
			array( 'consumer_option', 'woocommerce_excluded_report_order_statuses' ),
			$options
		);
		$this->assertSame( $options, $this->module->add_woocommerce_analytics_options_whitelist( $options ) );
	}

	/**
	 * Consumers can add post meta without duplicating the module minimum.
	 */
	public function test_adds_post_meta_whitelist_minimum() {
		$post_meta = $this->module->add_woocommerce_analytics_post_meta_whitelist( array( '_consumer_meta' ) );

		$this->assertSame(
			array( '_consumer_meta', '_stock', '_stock_quantity', '_cogs_total_value', '_global_unique_id' ),
			$post_meta
		);
		$this->assertSame( $post_meta, $this->module->add_woocommerce_analytics_post_meta_whitelist( $post_meta ) );
	}

	/**
	 * WooCommerce 7.5 is the oldest supported version, and an unknown version is not supported.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider provide_woocommerce_versions
	 *
	 * @param string|null $version  WC_VERSION to define, or null for none.
	 * @param bool        $expected Whether that version is supported.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	#[DataProvider( 'provide_woocommerce_versions' )]
	public function test_is_woocommerce_supported( $version, $expected ) {
		if ( null !== $version ) {
			define( 'WC_VERSION', $version );
		}

		$this->assertSame( $expected, Modules\WooCommerce_Analytics::is_woocommerce_supported() );
	}

	/**
	 * Data provider for test_is_woocommerce_supported.
	 *
	 * @return array
	 */
	public static function provide_woocommerce_versions() {
		return array(
			'no version' => array( null, false ),
			'7.4.1'      => array( '7.4.1', false ),
			'7.5.0'      => array( '7.5.0', true ),
		);
	}

	/**
	 * The module name is a cross-repo contract (WPCOM dispatcher, Premium Analytics
	 * tracker and JS, the standalone WooCommerce Analytics plugin). It must never change.
	 */
	public function test_name_is_the_public_contract() {
		$this->assertSame( 'woocommerce_analytics', $this->module->name() );
	}

	/**
	 * Full sync action name is likewise consumed by the WPCOM receiving side.
	 */
	public function test_full_sync_actions() {
		$this->assertSame( array( 'jetpack_full_sync_woocommerce_analytics' ), $this->module->get_full_sync_actions() );
	}

	/**
	 * The module reads from the order stats table keyed by order_id.
	 */
	public function test_table_and_id_field() {
		global $wpdb;
		$this->assertSame( $wpdb->prefix . 'wc_order_stats', $this->module->table() );
		$this->assertSame( 'order_id', $this->module->id_field() );
	}

	/**
	 * Unsupported object types are rejected.
	 */
	public function test_get_objects_by_id_rejects_unsupported_types() {
		$this->assertSame( array(), $this->module->get_objects_by_id( 'coupon', array( 1, 2 ) ) );
		$this->assertSame( array(), $this->module->get_objects_by_id( 'order', array() ) );
		$this->assertFalse( $this->module->get_object_by_id( 'not_a_type', 1 ) );
	}

	/**
	 * The expand_data handler unwraps the first hook argument and rejects malformed input.
	 */
	public function test_expand_data() {
		$this->assertFalse( $this->module->expand_data( 'not-an-array' ) );
		$this->assertFalse( $this->module->expand_data( array() ) );
		$this->assertSame( array( 'id' => 5 ), $this->module->expand_data( array( array( 'id' => 5 ) ) ) );
	}

	/**
	 * Deletion sync ignores empty IDs and emits the filtered payload for valid IDs.
	 */
	public function test_sync_deleted_analytics_data() {
		$filter_calls = 0;
		$payloads     = array();
		$filter       = static function ( $data ) use ( &$filter_calls ) {
			++$filter_calls;
			$data['filtered'] = true;
			return $data;
		};
		$action       = static function ( $data ) use ( &$payloads ) {
			$payloads[] = $data;
		};

		add_filter( 'woocommerce_analytics_deletion_data', $filter );
		add_action( 'woocommerce_analytics_delete_reports_data', $action );

		try {
			$this->module->sync_deleted_analytics_data( 0 );
			$this->module->sync_deleted_analytics_data( 42 );
		} finally {
			remove_filter( 'woocommerce_analytics_deletion_data', $filter );
			remove_action( 'woocommerce_analytics_delete_reports_data', $action );
		}

		$this->assertSame( 1, $filter_calls );
		$this->assertSame(
			array(
				array(
					'id'       => 42,
					'filtered' => true,
				),
			),
			$payloads
		);
	}

	/**
	 * The public HPOS helper prefixes only registered statuses.
	 */
	public function test_hpos_status_helper() {
		$this->assertSame( 'wc-pending', Modules\WooCommerce_HPOS_Orders::get_wc_order_status_with_prefix( 'pending' ) );
		$this->assertSame( 'wc-checkout-draft', Modules\WooCommerce_HPOS_Orders::get_wc_order_status_with_prefix( 'checkout-draft' ) );
		$this->assertSame( 'wc-custom', Modules\WooCommerce_HPOS_Orders::get_wc_order_status_with_prefix( 'custom' ) );
		$this->assertSame( 'not-registered', Modules\WooCommerce_HPOS_Orders::get_wc_order_status_with_prefix( 'not-registered' ) );
	}

	/**
	 * Analytics keeps its legacy normalization behavior while reusing the HPOS helper.
	 */
	public function test_analytics_status_normalization() {
		$this->assertSame( 'wc-pending', $this->invoke_static_helper( 'normalize_order_status', 'pending' ) );
		$this->assertSame( 'wc-pending', $this->invoke_static_helper( 'normalize_order_status', 'wc-pending' ) );
		$this->assertSame( 'not-registered', $this->invoke_static_helper( 'normalize_order_status', 'wc-not-registered' ) );
	}

	/**
	 * Refund detection does not require WooCommerce's OrderInternalStatus enum.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_refund_detection_does_not_require_order_internal_status_enum() {
		global $wpdb;

		$enum          = 'Automattic\\WooCommerce\\Enums\\OrderInternalStatus';
		$is_refund     = false;
		$original_wpdb = $wpdb;
		$wpdb          = new class() {
			/**
			 * WordPress table prefix.
			 *
			 * @var string
			 */
			public $prefix = 'wp_';

			/**
			 * Return the order ID as the prepared query.
			 *
			 * @param string $query    Query template.
			 * @param int    $order_id Order ID.
			 * @return int
			 */
			public function prepare( $query, $order_id ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return $order_id;
			}

			/**
			 * Return representative child and parent order-stats rows.
			 *
			 * @param int    $order_id Prepared order ID.
			 * @param string $output   Requested output format.
			 * @return array|null
			 */
			public function get_row( $order_id, $output ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				$rows = array(
					101 => array( 'parent_id' => 202 ),
					202 => array( 'status' => 'wc-refunded' ),
				);

				return $rows[ $order_id ] ?? null;
			}
		};

		$this->assertFalse( class_exists( $enum, false ) );

		try {
			$is_refund = $this->invoke_instance_helper( 'is_refund_order', 101 );
		} finally {
			$wpdb = $original_wpdb;
		}

		$this->assertTrue( $is_refund );
		$this->assertFalse( class_exists( $enum, false ) );
	}

	/**
	 * Full-refund detection does not require WooCommerce's newer OrderUtil method.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_full_refund_detection_does_not_require_new_order_util_method() {
		$order_util = 'Automattic\\WooCommerce\\Utilities\\OrderUtil';

		$this->assertFalse( class_exists( $order_util, false ) );
		$this->assertFalse( $this->invoke_static_helper( 'uses_new_full_refund_data' ) );
		$this->assertFalse( class_exists( $order_util, false ) );
	}

	/**
	 * Analytics dates carry the site's local time for their own date, and the same moment.
	 *
	 * @dataProvider provide_site_dates
	 *
	 * @param string $timezone_string The site's `timezone_string` option.
	 * @param float  $gmt_offset      The site's `gmt_offset` option.
	 * @param string $value           The date to convert, in the site's time or in UTC.
	 * @param bool   $value_is_utc    Whether to pass the date as a UTC WC_DateTime rather than a local string.
	 * @param string $expected_local  The synced local time.
	 * @param string $expected_utc    The moment the synced date names, in UTC.
	 */
	#[DataProvider( 'provide_site_dates' )]
	public function test_datetime_conversion( $timezone_string, $gmt_offset, $value, $value_is_utc, $expected_local, $expected_utc ) {
		$this->use_site_timezone( $timezone_string, $gmt_offset );
		if ( $value_is_utc ) {
			$value = new \WC_DateTime( $value, new \DateTimeZone( 'UTC' ) );
		}

		$synced = $this->invoke_static_helper( 'datetime_to_object', $value );

		$this->assertSame( array( 'date', 'timezone_type', 'timezone' ), array_keys( (array) $synced ) );
		$this->assertSame( $expected_local . '.000000', $synced->date );
		$this->assertSame( 1, $synced->timezone_type, 'The receiver expects a fixed UTC offset.' );
		$moment = new \DateTime( $synced->date, new \DateTimeZone( $synced->timezone ) );
		$this->assertSame( $expected_utc, $moment->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * Data provider for test_datetime_conversion.
	 *
	 * @return array
	 */
	public static function provide_site_dates() {
		return array(
			'manual offset, local string'    => array( '', 5.5, '2024-01-02 03:04:05', false, '2024-01-02 03:04:05', '2024-01-01 21:34:05' ),
			'manual offset, UTC date'        => array( '', 5.5, '2024-01-01 21:34:05', true, '2024-01-02 03:04:05', '2024-01-01 21:34:05' ),
			'DST zone, winter local string'  => array( 'Europe/Amsterdam', 0, '2024-01-10 10:00:00', false, '2024-01-10 10:00:00', '2024-01-10 09:00:00' ),
			'DST zone, summer local string'  => array( 'Europe/Amsterdam', 0, '2024-07-10 10:00:00', false, '2024-07-10 10:00:00', '2024-07-10 08:00:00' ),
			'DST zone, winter UTC date'      => array( 'Europe/Amsterdam', 0, '2024-01-10 09:00:00', true, '2024-01-10 10:00:00', '2024-01-10 09:00:00' ),
			'DST zone, summer UTC date'      => array( 'Europe/Amsterdam', 0, '2024-07-10 08:00:00', true, '2024-07-10 10:00:00', '2024-07-10 08:00:00' ),
			'DST zone, first repeated hour'  => array( 'Europe/Amsterdam', 0, '2024-10-27 00:30:00', true, '2024-10-27 02:30:00', '2024-10-27 00:30:00' ),
			'DST zone, second repeated hour' => array( 'Europe/Amsterdam', 0, '2024-10-27 01:30:00', true, '2024-10-27 02:30:00', '2024-10-27 01:30:00' ),
		);
	}

	/**
	 * A missing date syncs as null.
	 */
	public function test_datetime_conversion_of_null() {
		$this->assertNull( $this->invoke_static_helper( 'datetime_to_object', null ) );
	}

	/**
	 * Attribution data uses WooCommerce's default meta prefix.
	 */
	public function test_order_attribution_uses_default_meta_prefix() {
		$data = $this->invoke_instance_helper( 'get_order_attribution_data', $this->get_order_stub() );

		$this->assertSame( '_wc_order_attribution_utm_campaign', $data['utm_campaign'] );
		$this->assertSame( '_wc_order_attribution_source_type', $data['source_type'] );
	}

	/**
	 * Attribution data preserves WooCommerce's filtered prefix behavior.
	 */
	public function test_order_attribution_normalizes_filtered_meta_prefix() {
		$filter = static function () {
			return '__custom_attribution__';
		};
		$data   = array();
		add_filter( 'wc_order_attribution_tracking_field_prefix', $filter );

		try {
			$data = $this->invoke_instance_helper( 'get_order_attribution_data', $this->get_order_stub() );
		} finally {
			remove_filter( 'wc_order_attribution_tracking_field_prefix', $filter );
		}

		$this->assertSame( '_custom_attribution_utm_source', $data['utm_source'] );
		$this->assertSame( '_custom_attribution_device_type', $data['device_type'] );
	}

	/**
	 * Refund attribution reads the parent order when it can be loaded.
	 */
	public function test_order_attribution_for_refund_uses_parent_order() {
		global $jetpack_sync_test_orders;

		$jetpack_sync_test_orders = array( 202 => $this->get_attribution_stub( 202, 'shop_order', 0, 'parent' ) );
		$data                     = array();

		try {
			$data = $this->invoke_instance_helper( 'get_order_attribution_data', $this->get_attribution_stub( 101, 'shop_order_refund', 202, 'refund' ) );
		} finally {
			$jetpack_sync_test_orders = array();
		}

		$this->assertSame( 101, $data['order_id'] );
		$this->assertSame( 'parent:_wc_order_attribution_utm_source', $data['utm_source'] );
	}

	/**
	 * Refund attribution falls back to the refund when the parent order is gone.
	 */
	public function test_order_attribution_for_refund_falls_back_when_parent_missing() {
		global $jetpack_sync_test_orders;

		// No parent registered, so wc_get_order() returns false for the parent ID.
		$jetpack_sync_test_orders = array();

		$data = $this->invoke_instance_helper( 'get_order_attribution_data', $this->get_attribution_stub( 101, 'shop_order_refund', 202, 'refund' ) );

		$this->assertSame( 101, $data['order_id'] );
		$this->assertSame( 'refund:_wc_order_attribution_utm_source', $data['utm_source'] );
	}

	/**
	 * Missing order items have no COGS value.
	 */
	public function test_missing_order_item_has_no_cogs_value() {
		$this->assertNull( $this->invoke_instance_helper( 'get_order_product_cogs_value', false ) );
	}

	/**
	 * Refund lookup rows negate a COGS value and keep a missing one as null.
	 *
	 * @dataProvider provide_refund_cogs_cases
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool       $cogs_enabled Whether the COGS feature is enabled.
	 * @param float|null $expected     Expected cogs_amount.
	 */
	#[DataProvider( 'provide_refund_cogs_cases' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_refund_lookup_rows_sign_cogs_amount( $cogs_enabled, $expected ) {
		global $wpdb, $jetpack_sync_test_features, $jetpack_sync_test_order_items;

		require_once __DIR__ . '/../stubs/class-featuresutil.php';
		require_once __DIR__ . '/../stubs/class-wc-order-factory.php';

		$jetpack_sync_test_features    = $cogs_enabled ? array( 'cost_of_goods_sold' ) : array();
		$jetpack_sync_test_order_items = array(
			55 => new class() {
				/**
				 * Get the item's COGS value.
				 *
				 * @return float
				 */
				public function get_cogs_value() {
					return 12.5;
				}
			},
		);

		$original_wpdb = $wpdb;
		$wpdb          = new class() {
			/**
			 * WordPress table prefix.
			 *
			 * @var string
			 */
			public $prefix = 'wp_';

			/**
			 * Return the order ID as the prepared query.
			 *
			 * @param string $query    Query template.
			 * @param int    $order_id Order ID.
			 * @return int
			 */
			public function prepare( $query, $order_id ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return $order_id;
			}

			/**
			 * Return a refund's order-stats row and its refunded parent's.
			 *
			 * @param int    $order_id Prepared order ID.
			 * @param string $output   Requested output format.
			 * @return array|null
			 */
			public function get_row( $order_id, $output ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				$rows = array(
					101 => array( 'parent_id' => 202 ),
					202 => array( 'status' => 'wc-refunded' ),
				);

				return $rows[ $order_id ] ?? null;
			}

			/**
			 * Return the refund's product lookup row.
			 *
			 * @param int    $order_id Prepared order ID.
			 * @param string $output   Requested output format.
			 * @return array
			 */
			public function get_results( $order_id, $output ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return array(
					array(
						'order_id'              => $order_id,
						'order_item_id'         => 55,
						'product_id'            => 7,
						'variation_id'          => 0,
						'customer_id'           => 3,
						'date_created'          => '2026-09-01 10:00:00',
						'product_qty'           => -1,
						'product_net_revenue'   => -10,
						'product_gross_revenue' => -10,
						'coupon_amount'         => 0,
						'tax_amount'            => 0,
						'shipping_amount'       => 0,
						'shipping_tax_amount'   => 0,
					),
				);
			}
		};

		$products = null;
		try {
			$products = $this->invoke_instance_helper( 'get_order_product_data_from_db', 101 );
		} finally {
			$wpdb = $original_wpdb;
		}

		$this->assertSame( $expected, $products[0]['cogs_amount'] );
	}

	/**
	 * Data provider for test_refund_lookup_rows_sign_cogs_amount.
	 *
	 * @return array
	 */
	public static function provide_refund_cogs_cases() {
		return array(
			'COGS disabled' => array( false, null ),
			'COGS enabled'  => array( true, -12.5 ),
		);
	}

	/**
	 * A plain order falls back to its lookup rows when WooCommerce Analytics' order class is unavailable.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_plain_order_without_analytics_class_falls_back_to_lookup_rows() {
		global $wpdb;

		require_once __DIR__ . '/../stubs/class-wc-order.php';

		$order         = new \WC_Order();
		$original_wpdb = $wpdb;
		$wpdb          = new class() {
			/**
			 * WordPress table prefix.
			 *
			 * @var string
			 */
			public $prefix = 'wp_';

			/**
			 * Return the order ID as the prepared query.
			 *
			 * @param string $query    Query template.
			 * @param int    $order_id Order ID.
			 * @return int
			 */
			public function prepare( $query, $order_id ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return $order_id;
			}

			/**
			 * Return the order's wc_order_stats row.
			 *
			 * @param int    $order_id Prepared order ID.
			 * @param string $output   Requested output format.
			 * @return array
			 */
			public function get_row( $order_id, $output ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return array(
					'order_id'       => $order_id,
					'status'         => 'wc-completed',
					'date_created'   => '2026-09-01 10:00:00',
					'date_completed' => null,
					'date_paid'      => null,
				);
			}
		};
		$this->module  = new class() extends Modules\WooCommerce_Analytics {
			/**
			 * Stand in for the wc_order_product_lookup query.
			 *
			 * @param int $order_id Order ID.
			 * @return array
			 */
			protected function get_order_product_data_from_db( $order_id ) {
				return array( 'products_from_db' => $order_id );
			}
		};

		$stats    = null;
		$products = null;
		try {
			$stats    = $this->invoke_instance_helper( 'get_order_stats_data', $order );
			$products = $this->invoke_instance_helper( 'get_order_product_data', $order );
		} finally {
			$wpdb = $original_wpdb;
		}

		$this->assertSame( 123, $stats['order_id'] );
		$this->assertSame( 'wc-completed', $stats['status'] );
		$this->assertSame( array( 'products_from_db' => 123 ), $products );
	}

	/**
	 * A plain order, as loaded while WooCommerce Analytics is disabled, is reloaded as the Analytics order class.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_plain_order_is_reloaded_as_analytics_order() {
		require_once __DIR__ . '/../stubs/overrides/class-order.php';

		$analytics_order = $this->invoke_static_helper( 'get_analytics_order', new \WC_Order() );

		$this->assertInstanceOf( \Automattic\WooCommerce\Admin\Overrides\Order::class, $analytics_order );
		$this->assertSame( 123, $analytics_order->get_id() );
	}

	/**
	 * An order that already has the report methods is used as is, and other order classes are not swapped.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_only_plain_orders_are_reloaded_as_analytics_orders() {
		require_once __DIR__ . '/../stubs/overrides/class-order.php';

		$analytics_order = new \Automattic\WooCommerce\Admin\Overrides\Order();
		$order_subclass  = new class() extends \WC_Order {};

		$this->assertSame( $analytics_order, $this->invoke_static_helper( 'get_analytics_order', $analytics_order ) );
		$this->assertFalse( $this->invoke_static_helper( 'get_analytics_order', $order_subclass ) );
		$this->assertFalse( $this->invoke_static_helper( 'get_analytics_order', false ) );
	}

	/**
	 * A plain refund is reloaded as the Analytics refund class.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_plain_refund_is_reloaded_as_analytics_refund() {
		require_once __DIR__ . '/../stubs/overrides/class-orderrefund.php';

		$analytics_refund = $this->invoke_static_helper( 'get_analytics_order', new \WC_Order_Refund() );

		$this->assertInstanceOf( \Automattic\WooCommerce\Admin\Overrides\OrderRefund::class, $analytics_refund );
		$this->assertSame( 123, $analytics_refund->get_id() );
	}

	/**
	 * Every report getter receives the same reloaded order.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_reports_data_reloads_a_plain_order_once() {
		require_once __DIR__ . '/../stubs/overrides/class-order.php';

		$this->module = new class() extends Modules\WooCommerce_Analytics {
			/**
			 * The order each getter received.
			 *
			 * @var array
			 */
			public $received = array();

			/**
			 * Record the order passed to a getter.
			 *
			 * @param object $order The order.
			 * @return array
			 */
			private function record( $order ) {
				$this->received[] = $order;
				return array( 'data' );
			}

			/**
			 * Record the order.
			 *
			 * @param object $order The order.
			 * @return array
			 */
			protected function get_order_stats_data( $order ) {
				return $this->record( $order );
			}

			/**
			 * Record the order.
			 *
			 * @param object $order The order.
			 * @return array
			 */
			protected function get_order_attribution_data( $order ) {
				return $this->record( $order );
			}

			/**
			 * Record the order.
			 *
			 * @param object $order The order.
			 * @return array
			 */
			protected function get_order_product_data( $order ) {
				return $this->record( $order );
			}

			/**
			 * Record the order.
			 *
			 * @param object $order The order.
			 * @return array
			 */
			protected function get_order_coupon_data( $order ) {
				return $this->record( $order );
			}

			/**
			 * Record the order.
			 *
			 * @param object $order The order.
			 * @return array
			 */
			protected function get_order_tax_data( $order ) {
				return $this->record( $order );
			}
		};

		$this->invoke_instance_helper( 'build_woocommerce_analytics_reports_data', new \WC_Order() );

		$this->assertCount( 5, $this->module->received );
		$this->assertInstanceOf( \Automattic\WooCommerce\Admin\Overrides\Order::class, $this->module->received[0] );
		$this->assertCount( 1, array_unique( array_map( 'spl_object_id', $this->module->received ) ) );
	}

	/**
	 * Queried orders load as the Analytics class, and the filter added for it is removed afterwards.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_orders_are_queried_as_analytics_orders() {
		require_once __DIR__ . '/../stubs/overrides/class-order.php';
		require_once __DIR__ . '/../stubs/wc-get-orders.php';

		$orders = $this->invoke_static_helper( 'get_analytics_orders', array( 'post__in' => array( 123 ) ) );

		$this->assertInstanceOf( \Automattic\WooCommerce\Admin\Overrides\Order::class, $orders[0] );
		$this->assertFalse( has_filter( 'woocommerce_order_class', array( \Automattic\WooCommerce\Admin\Overrides\Order::class, 'order_class_name' ) ) );
	}

	/**
	 * The class filter WooCommerce adds while Analytics is enabled survives the query.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_querying_orders_keeps_woocommerce_analytics_filter() {
		require_once __DIR__ . '/../stubs/overrides/class-order.php';
		require_once __DIR__ . '/../stubs/wc-get-orders.php';

		$callback = array( \Automattic\WooCommerce\Admin\Overrides\Order::class, 'order_class_name' );
		add_filter( 'woocommerce_order_class', $callback, 10, 3 );

		$this->invoke_static_helper( 'get_analytics_orders', array( 'post__in' => array( 123 ) ) );

		$this->assertSame( 10, has_filter( 'woocommerce_order_class', $callback ) );
	}

	/**
	 * The size filter always lets the first object through, then stops at the cap.
	 */
	public function test_filter_analytics_objects_by_size_always_allows_first_object() {
		$oversized = array( 10 => str_repeat( 'x', Modules\Module::MAX_SIZE_FULL_SYNC + 1 ) );

		list( $ids, $objects ) = $this->module->filter_analytics_objects_by_size( $oversized );

		$this->assertSame( array( 10 ), $ids );
		$this->assertSame( $oversized, $objects );
	}

	/**
	 * Objects past the size cap are dropped, preserving order.
	 */
	public function test_filter_analytics_objects_by_size_enforces_cap() {
		$half    = str_repeat( 'x', (int) ( Modules\Module::MAX_SIZE_FULL_SYNC * 0.6 ) );
		$objects = array(
			1 => $half,
			2 => $half,
			3 => 'small',
		);

		list( $ids, $filtered ) = $this->module->filter_analytics_objects_by_size( $objects );

		$this->assertSame( array( 1 ), $ids );
		$this->assertSame( array( 1 => $half ), $filtered );
	}

	/**
	 * Invoke a protected static helper on the Analytics module.
	 *
	 * @param string $method_name Helper method name.
	 * @param mixed  ...$arguments Helper arguments.
	 * @return mixed
	 */
	private function invoke_static_helper( $method_name, ...$arguments ) {
		$method = new \ReflectionMethod( Modules\WooCommerce_Analytics::class, $method_name );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invokeArgs( null, $arguments );
	}

	/**
	 * Invoke a non-public instance helper on the Analytics module.
	 *
	 * @param string $method_name Helper method name.
	 * @param mixed  ...$arguments Helper arguments.
	 * @return mixed
	 */
	private function invoke_instance_helper( $method_name, ...$arguments ) {
		$method = new \ReflectionMethod( Modules\WooCommerce_Analytics::class, $method_name );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invokeArgs( $this->module, $arguments );
	}

	/**
	 * Get an order stub that returns each requested meta key as its value.
	 *
	 * @return object
	 */
	private function get_order_stub() {
		return new class() {
			/**
			 * Get the order ID.
			 *
			 * @return int
			 */
			public function get_id() {
				return 123;
			}

			/**
			 * Get the order type.
			 *
			 * @return string
			 */
			public function get_type() {
				return 'shop_order';
			}

			/**
			 * Return the requested meta key.
			 *
			 * @param string $key    Meta key.
			 * @param bool   $single Whether to return a single value.
			 * @return string
			 */
			public function get_meta( $key, $single = false ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return $key;
			}
		};
	}

	/**
	 * Get an order stub whose meta values are tagged with the stub's own label.
	 *
	 * Lets attribution tests prove which order object supplied the meta.
	 *
	 * @param int    $id        Order ID.
	 * @param string $type      Order type.
	 * @param int    $parent_id Parent order ID.
	 * @param string $label     Label prefixed onto returned meta values.
	 * @return object
	 */
	private function get_attribution_stub( $id, $type, $parent_id, $label ) {
		return new class( $id, $type, $parent_id, $label ) {
			/**
			 * Order ID.
			 *
			 * @var int
			 */
			private $id;

			/**
			 * Order type.
			 *
			 * @var string
			 */
			private $type;

			/**
			 * Parent order ID.
			 *
			 * @var int
			 */
			private $parent_id;

			/**
			 * Meta value label.
			 *
			 * @var string
			 */
			private $label;

			/**
			 * Constructor.
			 *
			 * @param int    $id        Order ID.
			 * @param string $type      Order type.
			 * @param int    $parent_id Parent order ID.
			 * @param string $label     Label prefixed onto returned meta values.
			 */
			public function __construct( $id, $type, $parent_id, $label ) {
				$this->id        = $id;
				$this->type      = $type;
				$this->parent_id = $parent_id;
				$this->label     = $label;
			}

			/**
			 * Get the order ID.
			 *
			 * @return int
			 */
			public function get_id() {
				return $this->id;
			}

			/**
			 * Get the order type.
			 *
			 * @return string
			 */
			public function get_type() {
				return $this->type;
			}

			/**
			 * Get the parent order ID.
			 *
			 * @return int
			 */
			public function get_parent_id() {
				return $this->parent_id;
			}

			/**
			 * Return the requested meta key tagged with this stub's label.
			 *
			 * @param string $key    Meta key.
			 * @param bool   $single Whether to return a single value.
			 * @return string
			 */
			public function get_meta( $key, $single = false ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return $this->label . ':' . $key;
			}
		};
	}
}
