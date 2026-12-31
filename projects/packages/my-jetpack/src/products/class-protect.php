<?php
/**
 * Protect product
 *
 * @package my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack\Products;

use Automattic\Jetpack\Modules;
use Automattic\Jetpack\My_Jetpack\Hybrid_Product;
use Automattic\Jetpack\My_Jetpack\Products;
use Automattic\Jetpack\My_Jetpack\Wpcom_Products;
use Automattic\Jetpack\Protect\Dashboard;
use Automattic\Jetpack\Protect\Dashboard_Threats;
use Automattic\Jetpack\Protect\Threat_Count;
use Automattic\Jetpack\Protect_Status\Plan;
use Automattic\Jetpack\Protect_Status\Status as Protect_Status;
use Automattic\Jetpack\Redirect;
use Automattic\Jetpack\Status\Host;
use Automattic\Jetpack\Waf\Waf_Runner;
use WP_Error;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Class responsible for handling the Protect product
 */
class Protect extends Hybrid_Product {

	const FREE_TIER_SLUG             = 'free';
	const UPGRADED_TIER_SLUG         = 'upgraded';
	const UPGRADED_TIER_PRODUCT_SLUG = 'jetpack_scan';

	const SCAN_FEATURE_SLUG     = 'scan';
	const FIREWALL_FEATURE_SLUG = 'firewall';

	/**
	 * Keys from Waf_Runner::get_config() that may be exposed to users without `manage_options`.
	 *
	 * My Jetpack is reachable with `edit_posts`, and the Protect card renders these two as
	 * on/off status indicators. Everything else the WAF config carries (IP allow/block lists,
	 * the bootstrap file path, data sharing settings) is administrator-only.
	 *
	 * @var string[]
	 */
	private const NON_ADMIN_WAF_CONFIG_KEYS = array(
		'jetpack_waf_automatic_rules',
		'brute_force_protection',
	);

	/**
	 * Status_Model properties that may be exposed to users without `manage_options`.
	 *
	 * My Jetpack is reachable with `edit_posts`, and the Protect card renders scan counts, the
	 * last scan time and whether that scan failed from these. The rest of the status report --
	 * the scan state, the error details, the list of fixable threat IDs -- is administrator-only.
	 *
	 * @var string[]
	 */
	private const NON_ADMIN_SCAN_DATA_KEYS = array(
		'last_checked',
		'last_scan_failed',
		'num_threats',
		'num_plugins_threats',
		'num_themes_threats',
		'threats',
		'plugins',
		'themes',
		'core',
		'files',
		'database',
	);

	/**
	 * Threat_Model properties that may be exposed to users without `manage_options`.
	 *
	 * The card counts threats and critical (severity >= 5) threats; it never renders a threat.
	 * Everything else a threat carries -- the infected file path, the surrounding source, the
	 * signature, the database table and the vulnerable extension version -- is administrator-only.
	 *
	 * @var string[]
	 */
	private const NON_ADMIN_THREAT_KEYS = array( 'severity' );

	/**
	 * The product slug
	 *
	 * @var string
	 */
	public static $slug = 'protect';

	/**
	 * The Jetpack module name, used where the `protect-dashboard` module is not on offer.
	 *
	 * @var string
	 */
	public static $module_name = 'protect';

	/**
	 * The module that loads the Protect page.
	 *
	 * @var string
	 */
	const DASHBOARD_MODULE_NAME = 'protect-dashboard';

	/**
	 * The filename (id) of the plugin associated with this product.
	 *
	 * @var string
	 */
	public static $plugin_filename = array(
		'jetpack-protect/jetpack-protect.php',
		'protect/jetpack-protect.php',
		'jetpack-protect-dev/jetpack-protect.php',
	);

	/**
	 * The slug of the plugin associated with this product.
	 *
	 * @var string
	 */
	public static $plugin_slug = 'jetpack-protect';

	/**
	 * Get the module that switches Protect on: the Protect page's, wherever the Jetpack plugin offers it.
	 *
	 * Not with the standalone plugin active: the page module would take over that plugin's dashboard (see JETPACK-3062).
	 *
	 * @since 6.12.0
	 *
	 * @return string
	 */
	public static function get_module_name() {
		if ( ! static::is_standalone_plugin_active() && self::is_dashboard_module_available() ) {
			return self::DASHBOARD_MODULE_NAME;
		}
		return static::$module_name;
	}

	/**
	 * Leave the standalone plugin alone where the Jetpack plugin already delivers the Protect page.
	 *
	 * @since 6.12.0
	 *
	 * @return bool
	 */
	public static function should_use_standalone_plugin() {
		return ! ( static::is_jetpack_plugin_active() && self::is_dashboard_module_available() );
	}

	/**
	 * Whether the Jetpack plugin offers the module that loads the Protect page, which it hides while the Jetpack Protect plugin is active.
	 *
	 * Not Modules::is_module(): it passes any slug.
	 *
	 * @since 6.12.0
	 *
	 * @return bool
	 */
	public static function is_dashboard_module_available() {
		return in_array( self::DASHBOARD_MODULE_NAME, (array) ( new Modules() )->get_available(), true );
	}

	/**
	 * Activate local product steps without scheduling connected modules offline.
	 *
	 * @since 6.10.0
	 * @param bool|WP_Error $current_result The plugin activation result.
	 * @param bool          $local          Whether to keep activation local.
	 * @return bool|WP_Error
	 */
	public static function do_product_specific_activation( $current_result, $local = false ) {
		if ( $local ) {
			// Protect's deferred admin hook would activate connected modules on the next request.
			delete_option( static::$plugin_slug . '_activated' );
		}
		return parent::do_product_specific_activation( $current_result, $local );
	}

	/**
	 * The category of the product
	 *
	 * @var string
	 */
	public static $category = 'security';

	/**
	 * Whether this product requires a user connection
	 *
	 * @var string
	 */
	public static $requires_user_connection = false;

	/**
	 * Whether this product has a free offering
	 *
	 * @var bool
	 */
	public static $has_free_offering = true;

	/**
	 * Protect has a standalone plugin
	 *
	 * @var bool
	 */
	public static $has_standalone_plugin = true;

	/**
	 * The feature slug that identifies the paid plan
	 *
	 * @var string
	 */
	public static $feature_identifying_paid_plan = 'scan';

	/**
	 * Setup Protect REST API endpoints
	 *
	 * @return void
	 */
	public static function register_endpoints(): void {
		parent::register_endpoints();
		// Get Jetpack Protect data.
		register_rest_route(
			'my-jetpack/v1',
			'/site/protect/data',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => __CLASS__ . '::get_site_protect_data',
				'permission_callback' => __CLASS__ . '::permissions_callback',
			)
		);
	}

	/**
	 * Checks if the user has the correct permissions
	 */
	public static function permissions_callback() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Get the product name
	 *
	 * @return string
	 */
	public static function get_name() {
		return 'Protect';
	}

	/**
	 * Get the product title
	 *
	 * @return string
	 */
	public static function get_title() {
		return 'Jetpack Protect';
	}

	/**
	 * Get the internationalized product description
	 *
	 * @return string
	 */
	public static function get_description() {
		return __( 'Guard against malware and bad actors 24/7', 'jetpack-my-jetpack' );
	}

	/**
	 * Get the internationalized product long description
	 *
	 * @return string
	 */
	public static function get_long_description() {
		return __( 'Protect your site from bad actors and malware 24/7. Clean up security vulnerabilities with one click.', 'jetpack-my-jetpack' );
	}

	/**
	 * Get the internationalized features list
	 *
	 * @return array Protect features list
	 */
	public static function get_features() {
		return array(
			__( 'Over 20,000 listed vulnerabilities', 'jetpack-my-jetpack' ),
			__( 'Daily automatic scans', 'jetpack-my-jetpack' ),
			__( 'Check plugin and theme version status', 'jetpack-my-jetpack' ),
			__( 'Easy to navigate and use', 'jetpack-my-jetpack' ),
		);
	}

	/**
	 * Get the product's available tiers
	 *
	 * @return string[] Slugs of the available tiers
	 */
	public static function get_tiers() {
		return array(
			self::UPGRADED_TIER_SLUG,
			self::FREE_TIER_SLUG,
		);
	}

	/**
	 * Get the internationalized comparison of free vs upgraded features
	 *
	 * @deprecated 6.10.0
	 *
	 * @return array[] Protect features comparison
	 */
	public static function get_features_by_tier() {
		_deprecated_function( __METHOD__, 'jetpack-my-jetpack-6.10.0' );

		return array(
			array(
				'name'  => __( 'Scan for threats and vulnerabilities', 'jetpack-my-jetpack' ),
				'tiers' => array(
					self::FREE_TIER_SLUG     => array(
						'included'    => true,
						'description' => __( 'Check items against database', 'jetpack-my-jetpack' ),
					),
					self::UPGRADED_TIER_SLUG => array(
						'included'    => true,
						'description' => __( 'Line by line malware scanning', 'jetpack-my-jetpack' ),
					),
				),
			),
			array(
				'name'  => __( 'Daily automated scans', 'jetpack-my-jetpack' ),
				'tiers' => array(
					self::FREE_TIER_SLUG     => array( 'included' => true ),
					self::UPGRADED_TIER_SLUG => array(
						'included'    => true,
						'description' => __( 'Plus on-demand manual scans', 'jetpack-my-jetpack' ),
					),
				),
			),
			array(
				'name'  => __( 'Firewall', 'jetpack-my-jetpack' ),
				'tiers' => array(
					self::FREE_TIER_SLUG     => array(
						'included'    => false,
						'description' => __( 'Manual rules only', 'jetpack-my-jetpack' ),
					),
					self::UPGRADED_TIER_SLUG => array(
						'included'    => true,
						'description' => __( 'Automatic protection and rule updates', 'jetpack-my-jetpack' ),
					),
				),
			),
			array(
				'name'  => __( 'Login protection', 'jetpack-my-jetpack' ),
				'tiers' => array(
					self::FREE_TIER_SLUG     => array( 'included' => true ),
					self::UPGRADED_TIER_SLUG => array( 'included' => true ),
				),
			),
			array(
				'name'  => __( 'Account protection', 'jetpack-my-jetpack' ),
				'tiers' => array(
					self::FREE_TIER_SLUG     => array( 'included' => true ),
					self::UPGRADED_TIER_SLUG => array( 'included' => true ),
				),
			),
			array(
				'name'  => __( 'Access to scan on Cloud', 'jetpack-my-jetpack' ),
				'tiers' => array(
					self::FREE_TIER_SLUG     => array( 'included' => false ),
					self::UPGRADED_TIER_SLUG => array( 'included' => true ),
				),
			),
			array(
				'name'  => __( 'One-click auto fixes', 'jetpack-my-jetpack' ),
				'tiers' => array(
					self::FREE_TIER_SLUG     => array( 'included' => false ),
					self::UPGRADED_TIER_SLUG => array( 'included' => true ),
				),
			),
			array(
				'name'  => __( 'Notifications', 'jetpack-my-jetpack' ),
				'tiers' => array(
					self::FREE_TIER_SLUG     => array( 'included' => false ),
					self::UPGRADED_TIER_SLUG => array( 'included' => true ),
				),
			),
			array(
				'name'  => __( 'Severity labels', 'jetpack-my-jetpack' ),
				'tiers' => array(
					self::FREE_TIER_SLUG     => array( 'included' => false ),
					self::UPGRADED_TIER_SLUG => array( 'included' => true ),
				),
			),
		);
	}

	/**
	 * Get the product pricing details
	 *
	 * @return array Pricing details
	 */
	public static function get_pricing_for_ui() {
		return array(
			'tiers' => array(
				self::FREE_TIER_SLUG     => array(
					'available' => true,
					'is_free'   => true,
				),
				self::UPGRADED_TIER_SLUG => array_merge(
					array(
						'available'          => true,
						'wpcom_product_slug' => self::UPGRADED_TIER_PRODUCT_SLUG,
					),
					Wpcom_Products::get_product_pricing( self::UPGRADED_TIER_PRODUCT_SLUG )
				),
			),
		);
	}

	/**
	 * Determines whether the module/plugin/product needs the users attention.
	 * Typically due to some sort of error where user troubleshooting is needed.
	 *
	 * Only open threats count: not those the site fixed since Scan last scanned.
	 * When refreshing the status fails, the stored one is used, as Protect's threat count does.
	 *
	 * @return boolean|array
	 */
	public static function does_module_need_attention() {
		if ( self::is_scan_upgrade_only() ) {
			return false;
		}

		$protect_data = Protect_Status::get_status();
		if ( is_wp_error( $protect_data ) ) {
			return false;
		}

		// A failed refresh comes back with no threats. Protect Status before 0.9 has no get_cached_status().
		if ( ! empty( $protect_data->error ) && method_exists( Protect_Status::class, 'get_cached_status' ) ) {
			$protect_data = Protect_Status::get_cached_status();
			if ( null === $protect_data ) {
				return false;
			}
		}

		$threats = self::get_open_threats( $protect_data ) ?? $protect_data->threats;
		if ( empty( $threats ) ) {
			return false;
		}

		$critical_threat_count = self::count_critical( $threats );
		$open_ids              = array_map(
			function ( $threat ) {
				return $threat->id ?? null;
			},
			$threats
		);

		return array(
			'type' => $critical_threat_count ? 'error' : 'warning',
			'data' => array(
				'threat_count'          => count( $threats ),
				'critical_threat_count' => $critical_threat_count,
				'fixable_threat_ids'    => array_values( array_intersect( (array) $protect_data->fixable_threat_ids, $open_ids ) ),
			),
		);
	}

	/**
	 * Get the product-slugs of the paid plans for this product.
	 * (Do not include bundle plans, unless it's a bundle plan itself).
	 *
	 * @return array
	 */
	public static function get_paid_plan_product_slugs() {
		return Scan::get_paid_plan_product_slugs();
	}

	/**
	 * Whether the site pays for Scan, by the same check as the Protect page.
	 *
	 * @return bool
	 */
	public static function has_paid_plan_for_product() {
		return Plan::has_required_plan();
	}

	/**
	 * Get the card's status, Expired for a lapsed purchase that Protect Status no longer counts.
	 *
	 * @return string
	 */
	public static function get_status() {
		$status = parent::get_status();

		// Plan only sees active purchases; the purchases lookup still lists a lapsed one, as for other products.
		if ( Products::STATUS_CAN_UPGRADE === $status && static::is_paid_plan_expired() ) {
			return Products::STATUS_EXPIRED;
		}

		return $status;
	}

	/**
	 * Checks whether the product can be upgraded - i.e. this shows the /#add-protect interstitial
	 *
	 * @return boolean
	 */
	public static function is_upgradable() {
		return ! self::has_paid_plan_for_product();
	}

	/**
	 * Get the URL the user is taken after purchasing the product through the checkout
	 *
	 * @return ?string
	 */
	public static function get_post_checkout_url() {
		return self::get_manage_url();
	}

	/**
	 * Get the URL the user is taken after purchasing the product through the checkout for each product feature
	 *
	 * @return ?array
	 */
	public static function get_post_checkout_urls_by_feature() {
		return array(
			self::SCAN_FEATURE_SLUG     => self::get_post_checkout_url(),
			self::FIREWALL_FEATURE_SLUG => self::get_firewall_settings_url(),
		);
	}

	/**
	 * Where each Jetpack security module's settings live while the Protect package's dashboard is the Protect page.
	 *
	 * Screens that would offer one of these settings link there instead.
	 *
	 * @since 6.12.0
	 *
	 * @return array<string, string> Settings URLs keyed by module slug; empty without the dashboard.
	 */
	public static function get_protect_page_module_urls() {
		// method_exists, not class_exists: an older bundled Protect package can ship the class without it.
		$dashboard = 'Automattic\Jetpack\Protect\Dashboard';
		if ( ! did_action( 'jetpack_protect_dashboard_initialized' ) || ! method_exists( $dashboard, 'get_module_settings_urls' ) ) {
			return array();
		}

		return (array) $dashboard::get_module_settings_urls();
	}

	/**
	 * The firewall's settings: the Protect page's Firewall card, or the standalone plugin's Firewall screen.
	 *
	 * @return string
	 */
	private static function get_firewall_settings_url() {
		return self::get_protect_page_module_urls()['waf'] ?? admin_url( 'admin.php?page=jetpack-protect#/firewall' );
	}

	/**
	 * Whether wp-admin has a Protect page, from the standalone plugin or the Protect package's dashboard.
	 *
	 * @since 6.11.0
	 *
	 * @return bool
	 */
	public static function has_protect_page() {
		return static::is_standalone_plugin_active() || (bool) did_action( 'jetpack_protect_dashboard_initialized' );
	}

	/**
	 * Get the product info, with whether the Protect page exists and where Scan's results are listed.
	 *
	 * @return array
	 */
	public static function get_info() {
		return array_merge(
			parent::get_info(),
			array(
				'has_protect_page' => static::has_protect_page(),
				'scan_results_url' => static::get_manage_url(),
			)
		);
	}

	/**
	 * Where a site with Scan manages its threats without the Protect page: WordPress.com on WoA, Jetpack Cloud elsewhere.
	 *
	 * @return string
	 */
	public static function get_scan_dashboard_url() {
		return Redirect::get_url( ( new Host() )->is_woa_site() ? 'my-jetpack-manage-scan-wpcom' : 'my-jetpack-manage-scan' );
	}

	/**
	 * Get the URL where the user manages the product
	 *
	 * @return ?string
	 */
	public static function get_manage_url() {
		if ( static::has_protect_page() ) {
			// Protect admin dashboard.
			return admin_url( 'admin.php?page=jetpack-protect' );
		}

		if ( static::has_paid_plan_for_product() ) {
			return static::get_scan_dashboard_url();
		}

		// Free users without standalone plugin go to the Protect details page.
		return admin_url( 'admin.php?page=my-jetpack#/protect-details' );
	}

	/**
	 * Get the URL where the user manages the product for each product feature
	 *
	 * @return ?array
	 */
	public static function get_manage_urls_by_feature() {
		return array(
			self::SCAN_FEATURE_SLUG     => self::get_manage_url(),
			self::FIREWALL_FEATURE_SLUG => self::get_firewall_settings_url(),
		);
	}

	/**
	 * Return product bundles list
	 * that supports the product.
	 *
	 * @return array Products bundle list.
	 */
	public static function is_upgradable_by_bundle() {
		return array( 'security', 'complete' );
	}

	/**
	 * Return site Jetpack Protect data for the REST API.
	 *
	 * @return WP_Rest_Response|WP_Error
	 */
	public static function get_site_protect_data() {
		$scan_data = Protect_Status::get_status();

		$waf_config          = array();
		$waf_supported       = false;
		$is_waf_enabled      = false;
		$is_provided_by_host = false;

		if ( class_exists( 'Automattic\Jetpack\Waf\Waf_Runner' ) ) {
			$waf_config          = Waf_Runner::get_config();
			$is_waf_enabled      = Waf_Runner::is_enabled();
			$waf_supported       = Waf_Runner::is_supported_environment();
			$is_provided_by_host = method_exists( Waf_Runner::class, 'is_provided_by_host' ) && Waf_Runner::is_provided_by_host();
		}

		$upgrade_only = self::is_scan_upgrade_only();
		$threat_count = self::get_threat_count();
		// No count means no stored status, a malformed one, or a Protect package too old to read it, so don't read it here.
		$stored_status = null === $threat_count ? null : Protect_Status::get_cached_status();

		return rest_ensure_response(
			array(
				'scanData'            => $upgrade_only ? self::without_scan_results( $scan_data ) : self::filter_scan_data_by_capability( $scan_data ),
				'scanUpgradeOnly'     => $upgrade_only,
				'threatCount'         => $threat_count,
				'criticalThreatCount' => self::get_critical_threat_count( $stored_status ),
				// Date of the last check in the stored status the counts use; scanData has no date when fetching a fresh status fails.
				'storedLastChecked'   => $stored_status->last_checked ?? null,
				'wafConfig'           => array_merge(
					self::filter_waf_config_by_capability( $waf_config ),
					array(
						'waf_supported'        => $waf_supported,
						'waf_enabled'          => $is_waf_enabled,
						'waf_provided_by_host' => $is_provided_by_host,
					),
					array( 'blocked_logins' => (int) get_site_option( 'jetpack_protect_blocked_attempts', 0 ) )
				),
			)
		);
	}

	/**
	 * Whether Protect shows only a Scan upgrade on this site, so My Jetpack must not show results either.
	 *
	 * @return bool False when the Protect package is too old to tell.
	 */
	private static function is_scan_upgrade_only() {
		return class_exists( Dashboard::class ) && method_exists( Dashboard::class, 'is_scan_upgrade_only' ) && Dashboard::is_scan_upgrade_only();
	}

	/**
	 * Keep the scan date and failure flag, and drop every threat and the software they name.
	 *
	 * @param object|array $scan_data The scan status.
	 * @return array
	 */
	private static function without_scan_results( $scan_data ) {
		return array_merge(
			array_intersect_key( (array) $scan_data, array_flip( array( 'last_checked', 'last_scan_failed' ) ) ),
			array(
				'num_threats'         => 0,
				'num_plugins_threats' => 0,
				'num_themes_threats'  => 0,
				'threats'             => array(),
				'plugins'             => array(),
				'themes'              => array(),
				'core'                => array(),
				'files'               => array(),
				'database'            => array(),
			)
		);
	}

	/**
	 * The count Protect shows in its menu badge, which leaves out threats the site fixed since Scan last scanned.
	 *
	 * @return int|null Null when Protect is too old to tell, or has no stored status yet.
	 */
	private static function get_threat_count() {
		if ( ! class_exists( Threat_Count::class ) || ! method_exists( Threat_Count::class, 'get_cached' ) ) {
			return null;
		}
		return Threat_Count::get_cached();
	}

	/**
	 * How many of the threats get_threat_count() counts are critical.
	 *
	 * Worked out here because users without `manage_options` get no threat IDs to leave fixed threats out with.
	 *
	 * @param object|null $status The stored Protect status.
	 * @return int|null Null when Protect is too old to tell, or has no stored status yet.
	 */
	private static function get_critical_threat_count( $status ) {
		$open = null === $status ? null : self::get_open_threats( $status );
		return null === $open ? null : self::count_critical( $open );
	}

	/**
	 * Scan's threats without the ones the site fixed since Scan last scanned, as Protect counts them.
	 *
	 * @param object $status A Protect status.
	 * @return array|null Null when Protect is too old to tell.
	 */
	private static function get_open_threats( $status ) {
		if ( ! method_exists( Dashboard_Threats::class, 'without_resolved' ) ) {
			return null;
		}
		// Protect 0.5 has no get_scanned_at(), and its get_cached() passes last_checked instead.
		$scanned_at = method_exists( Dashboard_Threats::class, 'get_scanned_at' )
			? Dashboard_Threats::get_scanned_at( $status )
			: ( $status->last_checked ?? null );
		return Dashboard_Threats::without_resolved( $status->threats, $scanned_at );
	}

	/**
	 * How many of the threats are critical.
	 *
	 * @param array $threats Threats.
	 * @return int
	 */
	private static function count_critical( $threats ) {
		return count(
			array_filter(
				$threats,
				function ( $threat ) {
					return ( $threat->severity ?? 0 ) >= 5;
				}
			)
		);
	}

	/**
	 * Reduce the WAF configuration to the keys the current user is allowed to read.
	 *
	 * @param array $waf_config The WAF configuration as returned by Waf_Runner::get_config().
	 * @return array
	 */
	private static function filter_waf_config_by_capability( array $waf_config ) {
		if ( current_user_can( 'manage_options' ) ) {
			return $waf_config;
		}

		return array_intersect_key( $waf_config, array_flip( self::NON_ADMIN_WAF_CONFIG_KEYS ) );
	}

	/**
	 * Reduce the scan status to the parts the current user is allowed to read.
	 *
	 * @param \Automattic\Jetpack\Protect_Models\Status_Model $scan_data The scan status as returned by Protect_Status::get_status().
	 * @return \Automattic\Jetpack\Protect_Models\Status_Model|array
	 */
	private static function filter_scan_data_by_capability( $scan_data ) {
		if ( current_user_can( 'manage_options' ) ) {
			return $scan_data;
		}

		$filtered = array_intersect_key( (array) $scan_data, array_flip( self::NON_ADMIN_SCAN_DATA_KEYS ) );

		// `files` and `database` hold Threat_Model instances, not extensions.
		foreach ( array( 'threats', 'files', 'database' ) as $key ) {
			$filtered[ $key ] = array_map( array( __CLASS__, 'redact_threat' ), (array) ( $filtered[ $key ] ?? array() ) );
		}

		foreach ( array( 'plugins', 'themes' ) as $key ) {
			$filtered[ $key ] = array_map( array( __CLASS__, 'redact_extension' ), (array) ( $filtered[ $key ] ?? array() ) );
		}

		$filtered['core'] = self::redact_extension( $filtered['core'] ?? array() );

		return $filtered;
	}

	/**
	 * Reduce a threat to the properties a user without `manage_options` may read.
	 *
	 * @param object|array $threat A Threat_Model instance.
	 * @return array
	 */
	private static function redact_threat( $threat ) {
		return array_intersect_key( (array) $threat, array_flip( self::NON_ADMIN_THREAT_KEYS ) );
	}

	/**
	 * Reduce an extension to the properties a user without `manage_options` may read.
	 *
	 * Only the nested threats survive: the extension's name, slug and installed version identify
	 * which vulnerable software the site is running.
	 *
	 * @param object|array $extension An Extension_Model instance.
	 * @return array
	 */
	private static function redact_extension( $extension ) {
		$threats = ( (array) $extension )['threats'] ?? array();

		return array( 'threats' => array_map( array( __CLASS__, 'redact_threat' ), (array) $threats ) );
	}
}
