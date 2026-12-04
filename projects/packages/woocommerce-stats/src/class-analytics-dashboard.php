<?php
/**
 * The WooCommerce section of the Premium Analytics dashboard.
 *
 * @package automattic/jetpack-woocommerce-stats
 */

namespace Automattic\Jetpack\WooCommerceStats;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\PremiumAnalytics\Dashboard_Section;
use Automattic\Jetpack\PremiumAnalytics\Sync\Sync_Status_Tracker;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Local_Data_Status;
use Automattic\Jetpack\WooCommerceStats\Report_Execution\Provider_Setting;
use Automattic\WooCommerce\Utilities\FeaturesUtil;
use function Automattic\Jetpack\PremiumAnalytics\get_dashboard_default_widget_instance;
use function Automattic\Jetpack\PremiumAnalytics\register_dashboard_section;
use function Automattic\Jetpack\PremiumAnalytics\register_widget_types_from_manifest;
use const Automattic\Jetpack\PremiumAnalytics\DASHBOARD_NAME;
use const Automattic\Jetpack\PremiumAnalytics\DASHBOARD_TILE_CARD;
use const Automattic\Jetpack\PremiumAnalytics\DASHBOARD_TILE_LIST;

/**
 * Registers the WooCommerce section and the package's widget types.
 *
 * The plugin that bundles it calls `init()`; both register when the dashboard's registries hydrate,
 * gated here on WooCommerce and on the reader's store reports capability.
 *
 * @since 0.1.0-alpha
 */
class Analytics_Dashboard {

	const PACKAGE_VERSION = '0.6.0';

	/**
	 * Namespaced section identifier. Its slug, `woocommerce`, keys the section's URL and stored layouts.
	 */
	const SECTION_ID = 'woocommerce-analytics/woocommerce';

	/**
	 * Widget type names the package builds, from `widgets/*\/widget.json`.
	 */
	const STORE_PERFORMANCE_TYPE         = 'woocommerce-analytics/store-performance';
	const NET_SALES_OVER_TIME_TYPE       = 'woocommerce-analytics/net-sales-over-time';
	const TOTAL_SALES_OVER_TIME_TYPE     = 'woocommerce-analytics/total-sales-over-time';
	const GROSS_SALES_OVER_TIME_TYPE     = 'woocommerce-analytics/gross-sales-over-time';
	const ORDERS_OVER_TIME_TYPE          = 'woocommerce-analytics/orders-over-time';
	const AVERAGE_ORDER_VALUE_TYPE       = 'woocommerce-analytics/average-order-value';
	const AVERAGE_ITEMS_PER_ORDER_TYPE   = 'woocommerce-analytics/average-items-per-order';
	const ITEMS_SOLD_TYPE                = 'woocommerce-analytics/items-sold';
	const BOOKINGS_OVER_TIME_TYPE        = 'woocommerce-analytics/bookings-over-time';
	const VISITORS_OVER_TIME_TYPE        = 'woocommerce-analytics/visitors-over-time';
	const NEW_VS_RETURNING_CUSTOMER_TYPE = 'woocommerce-analytics/new-vs-returning-customer';
	const PAYMENT_STATUS_TYPE            = 'woocommerce-analytics/payment-status';
	const ORDERS_FULFILLMENT_TYPE        = 'woocommerce-analytics/orders-fulfillment';
	const COUPON_USAGE_OVER_TIME_TYPE    = 'woocommerce-analytics/coupon-usage-over-time';
	const BOOKINGS_BY_STATUS_TYPE        = 'woocommerce-analytics/bookings-by-status';
	const SESSIONS_BY_DEVICE_TYPE        = 'woocommerce-analytics/sessions-by-device';

	/**
	 * The columns family, with the bookings variants of the first two.
	 */
	const REVENUE_BY_CUSTOMER_TYPE_TYPE          = 'woocommerce-analytics/revenue-by-customer-type';
	const BOOKINGS_REVENUE_BY_CUSTOMER_TYPE_TYPE = 'woocommerce-analytics/bookings-revenue-by-customer-type';
	const SALES_BY_DEVICE_TYPE                   = 'woocommerce-analytics/sales-by-device';
	const BOOKINGS_BY_DEVICE_TYPE                = 'woocommerce-analytics/bookings-by-device';
	const TOTAL_RETURNS_TYPE                     = 'woocommerce-analytics/total-returns';
	const SALES_BY_COUPON_TYPE                   = 'woocommerce-analytics/sales-by-coupon';
	const TOP_PERFORMING_PRODUCTS_TYPE           = 'woocommerce-analytics/top-performing-products';
	const TOP_PERFORMING_BOOKINGS_TYPE           = 'woocommerce-analytics/top-performing-bookings';
	const SALES_BY_UTM_SOURCE_TYPE               = 'woocommerce-analytics/sales-by-utm-source';
	const SALES_BY_UTM_CHANNEL_TYPE              = 'woocommerce-analytics/sales-by-utm-channel';
	const SALES_BY_UTM_CAMPAIGN_TYPE             = 'woocommerce-analytics/sales-by-utm-campaign';
	const VISITORS_BY_LOCATION_TYPE              = 'woocommerce-analytics/visitors-by-location';

	/**
	 * The conversion funnel, for every product and for bookings.
	 */
	const CONVERSION_RATE_TYPE                = 'woocommerce-analytics/conversion-rate';
	const STORE_CONVERSION_RATE_BOOKINGS_TYPE = 'woocommerce-analytics/store-conversion-rate-bookings';

	/**
	 * Registry actions of the dashboard package.
	 */
	const REGISTER_SECTIONS_ACTION     = 'jetpack_premium_analytics_register_dashboard_sections';
	const REGISTER_WIDGET_TYPES_ACTION = 'jetpack_premium_analytics_register_widget_types';

	/**
	 * Text domain of the widget metadata and of the built widget bundles.
	 */
	const TEXTDOMAIN = 'jetpack-woocommerce-stats-pkg';

	/**
	 * Lowest widget contract the build works against: 2.4.0, the first to export `useOpenChartBucket`.
	 */
	const MIN_WIDGET_API_VERSION = '2.4.0';

	/**
	 * Widget categories the package builds but holds back from the tab for now: the bookings
	 * reports answer 500 on a store without a synced booking (WOOA7S-2287).
	 */
	const HELD_BACK_WIDGET_CATEGORIES = array( 'bookings' );

	/**
	 * Ahead of Traffic (10), so a store's dashboard opens on this tab.
	 */
	const SECTION_ORDER = 5;

	/**
	 * Widget types the tab offers in the inserter on top of its default layout: the over-time
	 * charts a store owner may prefer over Store performance.
	 */
	const INSERTABLE_WIDGET_TYPES = array(
		self::NET_SALES_OVER_TIME_TYPE,
		self::TOTAL_SALES_OVER_TIME_TYPE,
		self::GROSS_SALES_OVER_TIME_TYPE,
		self::ORDERS_OVER_TIME_TYPE,
		self::VISITORS_OVER_TIME_TYPE,
	);

	/**
	 * Feature flag that turns WooCommerce Stats on.
	 */
	const FLAG = 'jetpack-woocommerce-stats';

	/**
	 * Filter through which WooCommerce detection is resolved, for hosts and tests without the plugin.
	 * The WooCommerce tab also needs WooCommerce 7.5 or later loaded, which the filter cannot fake.
	 */
	const WOOCOMMERCE_AVAILABLE_FILTER = 'jetpack_woocommerce_stats_woocommerce_available';

	/**
	 * Widget categories that also need the WooCommerce Bookings extension.
	 */
	const BOOKINGS_WIDGET_CATEGORIES = array( 'bookings' );

	/**
	 * The module that offers the Bookings metric to Store performance.
	 */
	const STORE_PERFORMANCE_BOOKINGS_MODULE = '@jetpack-woocommerce-stats/store-performance-bookings';

	/**
	 * Action the dashboard page fires as it enqueues its scripts: its menu slug,
	 * `Analytics::MENU_PAGE_SLUG`, under wp-build's `_init` suffix.
	 */
	const DASHBOARD_PAGE_INIT_ACTION = 'jetpack-premium-analytics-wp-admin_init';

	/**
	 * Register the feature flag, the sync opt-in and the store tracking bootstrap, then hook the section and widget-type registrants on the dashboard's registry
	 * actions, the Bookings metric on the dashboard page, the reports proxy on REST requests and its cache reset on the end of the
	 * initial sync, and the store currency on the script data.
	 *
	 * Priority 20, after the dashboard package's own registrants: an older package that still
	 * registers the section itself is found by slug and left alone.
	 *
	 * Call it before plugins_loaded completes, for the sync opt-in ({@see Sync_Configuration::register()}).
	 *
	 * @return void
	 */
	public static function init() {
		Feature_Flags::register(
			self::FLAG,
			array(
				'default'     => false,
				'description' => 'Offer WooCommerce Stats: the WooCommerce tab in Stats, its widgets and its store reports.',
				'owner'       => 'jetpack-woocommerce-stats',
			)
		);

		Sync_Configuration::register();
		WooCommerce_Analytics_Tracker::configure();

		add_action( self::REGISTER_SECTIONS_ACTION, array( __CLASS__, 'register_section' ), 20 );
		add_action( self::REGISTER_WIDGET_TYPES_ACTION, array( __CLASS__, 'register_widget_types' ), 20 );
		add_action( self::DASHBOARD_PAGE_INIT_ACTION, array( __CLASS__, 'enqueue_store_performance_bookings' ) );

		add_action( 'rest_api_init', array( Api_Proxy_Controller::class, 'init' ) );
		add_action( Report_Execution\Report_Registry::REGISTER_ACTION, array( Report_Execution\Default_Reports::class, 'register' ) );
		add_filter( 'jetpack_stats_transient_cleanup_prefixes', array( Api_Proxy_Controller::class, 'register_transient_cleanup_prefix' ) );
		add_action( Sync_Status_Tracker::MILESTONE_ACTION, array( Api_Proxy_Controller::class, 'clear_cache' ) );

		Store_Currency::init();
	}

	/**
	 * Register the WooCommerce section unless `woocommerce` or the older `store` slug is taken.
	 *
	 * @param object $registry The section registry being hydrated.
	 * @return void
	 */
	public static function register_section( $registry ) {
		if ( self::section_slug_is_taken( $registry ) ) {
			return;
		}

		// A dashboard that predates the arg still sends a disconnected site to `/connect`.
		$runs_without_connection = property_exists( Dashboard_Section::class, 'requires_connection' ) && self::runs_without_connection();

		register_dashboard_section(
			DASHBOARD_NAME,
			self::SECTION_ID,
			array(
				'label'                   => __( 'WooCommerce', 'jetpack-woocommerce-stats-pkg' ),
				'order'                   => self::SECTION_ORDER,
				'is_available'            => array( __CLASS__, 'is_section_available' ),
				// Nothing backfills historical orders to WordPress.com but the analytics full sync.
				'requires_sync'           => true,
				'requires_connection'     => ! $runs_without_connection,
				'notice'                  => $runs_without_connection
					? static function () {
						return self::get_local_mode_notice();
					}
					: array( __CLASS__, 'get_no_orders_notice' ),
				'default_layout'          => array( __CLASS__, 'get_default_layout' ),
				'insertable_widget_types' => self::INSERTABLE_WIDGET_TYPES,
			)
		);
	}

	/**
	 * The message above the tab while the store has never had an order.
	 *
	 * @return string|null The message, or null once the store has an order or without WooCommerce.
	 */
	public static function get_no_orders_notice() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}

		// The registered statuses, so an abandoned checkout draft is not mistaken for a first order.
		$orders = wc_get_orders(
			array(
				'type'   => 'shop_order',
				'status' => array_keys( wc_get_order_statuses() ),
				'limit'  => 1,
				'return' => 'ids',
			)
		);

		if ( ! empty( $orders ) ) {
			return null;
		}

		return __( 'Your store has no orders yet. Your sales, orders and customers will show here after your first order.', 'jetpack-woocommerce-stats-pkg' );
	}

	/**
	 * Whether the tab opens on this disconnected site because its provider setting puts `local`
	 * ahead of `wpcom`. Behind it, `local` serves nothing: `wpcom` covers every report.
	 *
	 * @phan-suppress PhanAccessMethodInternal, PhanAccessClassConstantInternal -- Internal to this package, not to its sub-namespace.
	 *
	 * @return bool
	 */
	private static function runs_without_connection() {
		if ( ( new Connection_Manager() )->is_connected() || ! self::is_woocommerce_available() ) {
			return false;
		}

		$providers = Provider_Setting::get_providers();
		$local     = array_search( 'local', $providers, true );
		$wpcom     = array_search( Provider_Setting::DEFAULT_PROVIDER, $providers, true );

		return false !== $local && ( false === $wpcom || $local < $wpcom );
	}

	/**
	 * The message above the tab of a disconnected store set to local: what its own data lacks, then
	 * what the missing connection holds back. A store without orders gets that message between them.
	 *
	 * @phan-suppress PhanAccessMethodInternal -- Internal to this package, not to its sub-namespace.
	 *
	 * @return string
	 */
	private static function get_local_mode_notice() {
		$data_status = new Local_Data_Status();
		$messages    = array();

		if ( ! $data_status->is_analytics_enabled() ) {
			$messages[] = __( 'WooCommerce Analytics is off, so this tab can’t read your store’s orders. Turn it on in WooCommerce › Settings › Advanced › Features.', 'jetpack-woocommerce-stats-pkg' );
		} else {
			$import = $data_status->get_import_status();
			if ( $import && $import['failed_overflow_count'] > 0 ) {
				// Retry reaches only the failures core stored; those past its cap need a full import.
				$messages[] = sprintf(
					/* translators: %d: Number of orders. */
					_n(
						'WooCommerce Analytics couldn’t import more than %d order. To import them all, run Import historical data in WooCommerce › Analytics › Settings with “Skip previously imported customers and orders” checked.',
						'WooCommerce Analytics couldn’t import more than %d orders. To import them all, run Import historical data in WooCommerce › Analytics › Settings with “Skip previously imported customers and orders” checked.',
						$import['failed_count'],
						'jetpack-woocommerce-stats-pkg'
					),
					$import['failed_count']
				);
			} elseif ( $import && $import['failed_count'] > 0 ) {
				$messages[] = sprintf(
					/* translators: %d: Number of orders. */
					_n(
						'WooCommerce Analytics couldn’t import %d order. Retry it in WooCommerce › Analytics › Settings › Import historical data.',
						'WooCommerce Analytics couldn’t import %d orders. Retry them in WooCommerce › Analytics › Settings › Import historical data.',
						$import['failed_count'],
						'jetpack-woocommerce-stats-pkg'
					),
					$import['failed_count']
				);
			}
			if ( $import && 'scheduled' === $import['mode'] ) {
				$messages[] = self::describe_scheduled_import( $import['last_processed_date'], $import['next_scheduled'] );
			}
		}

		$no_orders = self::get_no_orders_notice();
		if ( null !== $no_orders ) {
			$messages[] = $no_orders;
		}

		$messages[] = __( 'Some reports need a Jetpack connection, so they can’t load yet.', 'jetpack-woocommerce-stats-pkg' );

		return implode( ' ', $messages );
	}

	/**
	 * When a scheduled WooCommerce Analytics import last ran and runs next, as its Data status says.
	 *
	 * @param string|null $last The last update, in store time; null before the first.
	 * @param string|null $next The next update, in store time; null when none is scheduled.
	 * @return string
	 */
	private static function describe_scheduled_import( $last, $next ) {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$parts  = array(
			$last
				/* translators: %s: Date and time. */
				? sprintf( __( 'Your store’s data was last updated on %s.', 'jetpack-woocommerce-stats-pkg' ), mysql2date( $format, $last ) )
				: __( 'Your store’s data hasn’t been updated yet.', 'jetpack-woocommerce-stats-pkg' ),
		);
		if ( $next ) {
			/* translators: %s: Date and time. */
			$parts[] = sprintf( __( 'The next update runs on %s.', 'jetpack-woocommerce-stats-pkg' ), mysql2date( $format, $next ) );
		}
		$parts[] = __( 'To update it now, go to WooCommerce › Analytics › Settings.', 'jetpack-woocommerce-stats-pkg' );

		return implode( ' ', $parts );
	}

	/**
	 * The default layout of the WooCommerce tab; the inserter offers its types plus
	 * `INSERTABLE_WIDGET_TYPES`.
	 *
	 * Each group below fills one row of the dashboard grid.
	 *
	 * @return array[] Widget instances, as `get_dashboard_default_widget_instance()` builds them.
	 */
	public static function get_default_layout() {
		return array(
			get_dashboard_default_widget_instance( 'default-store-performance-widget-instance', self::STORE_PERFORMANCE_TYPE, 0, 'full', DASHBOARD_TILE_CARD ),

			get_dashboard_default_widget_instance( 'default-top-performing-products-widget-instance', self::TOP_PERFORMING_PRODUCTS_TYPE, 10, 1, DASHBOARD_TILE_LIST ),
			get_dashboard_default_widget_instance( 'default-items-sold-widget-instance', self::ITEMS_SOLD_TYPE, 15, 1, DASHBOARD_TILE_CARD ),
			get_dashboard_default_widget_instance( 'default-average-order-value-widget-instance', self::AVERAGE_ORDER_VALUE_TYPE, 20, 1, DASHBOARD_TILE_CARD ),
			get_dashboard_default_widget_instance( 'default-average-items-per-order-widget-instance', self::AVERAGE_ITEMS_PER_ORDER_TYPE, 30, 1, DASHBOARD_TILE_CARD ),

			get_dashboard_default_widget_instance( 'default-conversion-rate-widget-instance', self::CONVERSION_RATE_TYPE, 40, 1, DASHBOARD_TILE_CARD ),
			get_dashboard_default_widget_instance( 'default-visitors-by-location-widget-instance', self::VISITORS_BY_LOCATION_TYPE, 50, 2, DASHBOARD_TILE_LIST ),

			get_dashboard_default_widget_instance( 'default-new-vs-returning-customer-widget-instance', self::NEW_VS_RETURNING_CUSTOMER_TYPE, 60, 1, DASHBOARD_TILE_CARD ),
			get_dashboard_default_widget_instance( 'default-revenue-by-customer-type-widget-instance', self::REVENUE_BY_CUSTOMER_TYPE_TYPE, 70, 1, DASHBOARD_TILE_CARD ),
			get_dashboard_default_widget_instance( 'default-total-returns-widget-instance', self::TOTAL_RETURNS_TYPE, 80, 1, DASHBOARD_TILE_CARD ),

			get_dashboard_default_widget_instance( 'default-sales-by-utm-channel-widget-instance', self::SALES_BY_UTM_CHANNEL_TYPE, 90, 1, DASHBOARD_TILE_LIST ),
			get_dashboard_default_widget_instance( 'default-sales-by-utm-source-widget-instance', self::SALES_BY_UTM_SOURCE_TYPE, 100, 1, DASHBOARD_TILE_LIST ),
			get_dashboard_default_widget_instance( 'default-sales-by-utm-campaign-widget-instance', self::SALES_BY_UTM_CAMPAIGN_TYPE, 110, 1, DASHBOARD_TILE_LIST ),

			get_dashboard_default_widget_instance( 'default-orders-fulfillment-widget-instance', self::ORDERS_FULFILLMENT_TYPE, 120, 1, DASHBOARD_TILE_CARD ),
			get_dashboard_default_widget_instance( 'default-sales-by-coupon-widget-instance', self::SALES_BY_COUPON_TYPE, 130, 1, DASHBOARD_TILE_LIST ),
			get_dashboard_default_widget_instance( 'default-coupon-usage-over-time-widget-instance', self::COUPON_USAGE_OVER_TIME_TYPE, 140, 1, DASHBOARD_TILE_CARD ),

			get_dashboard_default_widget_instance( 'default-payment-status-widget-instance', self::PAYMENT_STATUS_TYPE, 150, 1, DASHBOARD_TILE_CARD ),
			get_dashboard_default_widget_instance( 'default-sessions-by-device-widget-instance', self::SESSIONS_BY_DEVICE_TYPE, 160, 1, DASHBOARD_TILE_CARD ),
			get_dashboard_default_widget_instance( 'default-sales-by-device-widget-instance', self::SALES_BY_DEVICE_TYPE, 170, 1, DASHBOARD_TILE_CARD ),
		);
	}

	/**
	 * Load the Bookings metric with the dashboard on a store running the Bookings extension.
	 *
	 * Enqueued as a module of its own: the page's boot runs only the init modules its build names,
	 * and a boot dependency is preloaded, not run. The build's own registrant hooks
	 * `wp_default_scripts`, already fired on this page hook, so it runs here.
	 *
	 * @return void
	 */
	public static function enqueue_store_performance_bookings() {
		if ( ! self::is_bookings_plugin_active() || ! self::supports_widget_contract() || ! self::is_woocommerce_available() || ! self::current_user_can_view_store_reports() ) {
			return;
		}

		self::load_build();
		if ( ! function_exists( 'jetpack_woocommerce_stats_register_script_modules' ) ) {
			return;
		}
		jetpack_woocommerce_stats_register_script_modules();

		wp_enqueue_script_module( self::STORE_PERFORMANCE_BOOKINGS_MODULE );
	}

	/**
	 * The manifest minus the categories held back from the tab, the bookings categories without
	 * their extension, and Orders fulfillment without WooCommerce's fulfillments feature.
	 *
	 * Without the feature WooCommerce records no fulfillment status, so every order would read as
	 * unfulfilled.
	 *
	 * @param array[] $widget_modules          Widget module records of the build manifest.
	 * @param bool    $bookings_available      Whether the WooCommerce Bookings extension is active.
	 * @param bool    $fulfillments_available  Whether WooCommerce's fulfillments feature is on.
	 * @return array[] The records the package registers.
	 */
	private static function remove_unavailable_widget_types( $widget_modules, $bookings_available, $fulfillments_available ) {
		return array_values(
			array_filter(
				$widget_modules,
				static function ( $widget_module ) use ( $bookings_available, $fulfillments_available ) {
					$category = $widget_module['category'] ?? '';

					if ( in_array( $category, self::HELD_BACK_WIDGET_CATEGORIES, true ) ) {
						return false;
					}

					if ( ! $fulfillments_available && self::ORDERS_FULFILLMENT_TYPE === ( $widget_module['name'] ?? '' ) ) {
						return false;
					}

					return $bookings_available || ! in_array( $category, self::BOOKINGS_WIDGET_CATEGORIES, true );
				}
			)
		);
	}

	/**
	 * Register the widget types from the package's build manifest.
	 *
	 * Loads the generated build first: after `init` it registers the widget script modules on the
	 * spot, so they reach the page import map the same request.
	 *
	 * Registers nothing without WooCommerce or for a reader who cannot see store reports: the types
	 * would only collect 403s from the proxy.
	 *
	 * @param object $registry The widget type registry being hydrated.
	 * @return void
	 */
	public static function register_widget_types( $registry ) {
		add_filter( 'jetpack_premium_analytics_error_reporting_script_origins', array( __CLASS__, 'add_error_reporting_origin' ) );

		if ( ! self::supports_widget_contract() || ! self::is_woocommerce_available() || ! self::current_user_can_view_store_reports() ) {
			return;
		}

		self::load_build();
		if ( ! function_exists( 'jetpack_woocommerce_stats_get_registered_widget_modules' ) ) {
			return;
		}

		register_widget_types_from_manifest(
			self::remove_unavailable_widget_types( jetpack_woocommerce_stats_get_registered_widget_modules(), self::is_bookings_plugin_active(), self::is_fulfillments_feature_enabled() ),
			array(
				'textdomain'    => self::TEXTDOMAIN,
				'i18n_manifest' => add_query_arg( 'ver', self::PACKAGE_VERSION, plugins_url( 'i18n-manifest.json', self::build_dir() . '/build.php' ) ),
			),
			$registry
		);
	}

	/**
	 * Append this package's dashboard build directories to the error reporting origins.
	 *
	 * The widget and module directories rather than the whole build, which also carries script that
	 * never runs on the dashboard. Every widget and module builds into one of these two, so a new
	 * one needs no change here.
	 *
	 * @param string[] $origins Absolute URL prefixes, each ending in a slash.
	 * @return string[]
	 */
	public static function add_error_reporting_origin( $origins ) {
		$origins = is_array( $origins ) ? $origins : array();
		$build   = trailingslashit( plugins_url( '', self::build_dir() . '/build.php' ) );

		$origins[] = $build . 'widgets/';
		$origins[] = $build . 'modules/';

		return $origins;
	}

	/**
	 * Whether WooCommerce Stats is on for this site. For now it is off unless the host turns the flag on.
	 *
	 * @since $$next-version$$
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return Feature_Flags::is_enabled( self::FLAG );
	}

	/**
	 * Whether the WooCommerce tab is available: a WooCommerce the sync supports is active and the
	 * reader may see store reports.
	 *
	 * @return bool
	 */
	public static function is_section_available() {
		return self::is_woocommerce_available() && Sync_Configuration::is_woocommerce_supported() && self::current_user_can_view_store_reports();
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function is_woocommerce_available() {
		$is_available = class_exists( 'WooCommerce' ) || function_exists( 'WC' );

		/**
		 * Filters whether WooCommerce was detected.
		 *
		 * @since 0.2.0
		 *
		 * @param bool $is_available Whether WooCommerce was detected in the current request.
		 */
		return (bool) apply_filters( self::WOOCOMMERCE_AVAILABLE_FILTER, $is_available );
	}

	/**
	 * Whether the current user may read the store reports, the rule the reports proxy enforces.
	 * Nobody may while WooCommerce Stats is off.
	 *
	 * @return bool
	 */
	public static function current_user_can_view_store_reports() {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers this capability.
		return self::is_enabled() && ( current_user_can( 'manage_options' ) || current_user_can( 'view_woocommerce_reports' ) );
	}

	/**
	 * Whether the WooCommerce Bookings extension is active; `is_plugin_active()` only exists in
	 * admin contexts, hence the guard.
	 *
	 * @return bool
	 */
	private static function is_bookings_plugin_active() {
		return class_exists( 'WC_Bookings' )
			|| ( function_exists( 'is_plugin_active' ) && \is_plugin_active( 'woocommerce-bookings/woocommerce-bookings.php' ) );
	}

	/**
	 * Whether WooCommerce's order fulfillments feature is on; it is off by default.
	 *
	 * @return bool
	 */
	private static function is_fulfillments_feature_enabled() {
		return class_exists( FeaturesUtil::class ) && FeaturesUtil::feature_is_enabled( 'fulfillments' );
	}

	/**
	 * Whether the dashboard's widget contract is one the widgets were built against.
	 *
	 * On an older contract the SDK module lacks a name the widgets import, and they fail to load.
	 *
	 * @return bool
	 */
	private static function supports_widget_contract() {
		// The dashboard loads the file naming its contract when its widget registry is first read,
		// which has not happened yet when the dashboard page enqueues its scripts.
		if (
			! defined( 'Automattic\\Jetpack\\PremiumAnalytics\\WIDGET_API_VERSION' )
			&& function_exists( 'Automattic\\Jetpack\\PremiumAnalytics\\ensure_widget_registry_ready' )
		) {
			\Automattic\Jetpack\PremiumAnalytics\ensure_widget_registry_ready();
		}

		if ( ! defined( 'Automattic\\Jetpack\\PremiumAnalytics\\WIDGET_API_VERSION' ) ) {
			return false;
		}

		$version = \Automattic\Jetpack\PremiumAnalytics\WIDGET_API_VERSION;

		return version_compare( $version, self::MIN_WIDGET_API_VERSION, '>=' ) && version_compare( $version, '3', '<' );
	}

	/**
	 * Load the generated build once. Guarded by symbol, not by path: two copies of the package
	 * can share a request.
	 *
	 * @return void
	 */
	private static function load_build() {
		if ( function_exists( 'jetpack_woocommerce_stats_get_registered_widget_modules' ) ) {
			return;
		}
		$loader = self::build_dir() . '/build.php';
		if ( file_exists( $loader ) ) {
			require_once $loader;
		}
	}

	/**
	 * Directory of the wp-build output.
	 *
	 * @return string
	 */
	private static function build_dir() {
		return dirname( __DIR__ ) . '/build';
	}

	/**
	 * Whether this tab's slug, or the `store` slug an older package still registers, is taken.
	 *
	 * @param object $registry The section registry being hydrated.
	 * @return bool
	 */
	private static function section_slug_is_taken( $registry ) {
		foreach ( array( 'woocommerce', 'store' ) as $slug ) {
			if ( self::dashboard_has_section_slug( $registry, DASHBOARD_NAME, $slug ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a section with the slug is registered on the dashboard.
	 *
	 * Reads the registry through the slug lookup when the package offers it, and through the full
	 * list otherwise: the package and this one ship on different cadences.
	 *
	 * @param object $registry       The registry being hydrated.
	 * @param string $dashboard_name Dashboard identifier.
	 * @param string $slug           Section slug.
	 * @return bool
	 */
	private static function dashboard_has_section_slug( $registry, $dashboard_name, $slug ) {
		if ( method_exists( $registry, 'get_registered_by_slug' ) ) {
			return null !== $registry->get_registered_by_slug( $dashboard_name, $slug );
		}

		foreach ( $registry->get_all_registered( $dashboard_name ) as $section ) {
			if ( $section->slug === $slug ) {
				return true;
			}
		}

		return false;
	}
}
