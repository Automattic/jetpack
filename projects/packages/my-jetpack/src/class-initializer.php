<?php
/**
 * WP Admin page with information and configuration shared among all Jetpack stand-alone plugins
 *
 * @package automattic/my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Admin_UI\Admin_Menu;
use Automattic\Jetpack\Admin_UI\Admin_Shell;
use Automattic\Jetpack\Assets;
use Automattic\Jetpack\Boost_Speed_Score\Speed_Score;
use Automattic\Jetpack\Boost_Speed_Score\Speed_Score_History;
use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Error_Handler as Connection_Error_Handler;
use Automattic\Jetpack\Connection\Initial_State as Connection_Initial_State;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Connection\Rest_Authentication as Connection_Rest_Authentication;
use Automattic\Jetpack\Connection\REST_Jetpack_AI_JWT;
use Automattic\Jetpack\Constants as Jetpack_Constants;
use Automattic\Jetpack\CookieState;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\ExPlat;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\JITMS\JITM;
use Automattic\Jetpack\Licensing;
use Automattic\Jetpack\Menu_Badges\Menu_Badges;
use Automattic\Jetpack\Menu_Badges\Notification_Counts;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Partner_Coupon;
use Automattic\Jetpack\Plugins_Installer;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host as Status_Host;
use Automattic\Jetpack\Sync\Functions as Sync_Functions;
use Automattic\Jetpack\Terms_Of_Service;
use Automattic\Jetpack\Tracking;
use Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills;
use Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Screen_Id;
use Jetpack;
use WP_Error;

/**
 * The main Initializer class that registers the admin menu and eneuque the assets.
 */
class Initializer {

	/**
	 * My Jetpack package version
	 *
	 * @var string
	 */
	const PACKAGE_VERSION = '6.24.0';

	/**
	 * Feature flag that swaps the single-screen onboarding takeover for the setup wizard.
	 */
	const ONBOARDING_WIZARD_FEATURE_FLAG = 'my-jetpack-onboarding-wizard';

	/**
	 * User option recording that this user chose to skip setup.
	 *
	 * Per user rather than per site, because skipping is one person saying "not
	 * now": a second admin arriving at a site nobody has set up should still be
	 * offered the flow. Finishing it is the site-wide fact, and that is
	 * ONBOARDING_COMPLETED_OPTION.
	 *
	 * A user option rather than plain user meta: `wp_usermeta` is network-wide, so
	 * without the blog prefix a skip on one site would silence setup on all of them.
	 */
	const ONBOARDING_DISMISSED_USER_OPTION = 'jetpack_my_jetpack_onboarding_dismissed';

	/**
	 * Option recording that someone has finished setup on this site.
	 *
	 * Site-wide, because the flow connects the site and switches modules on, so a
	 * second admin does not need it again. Deliberately not autoloaded.
	 */
	const ONBOARDING_COMPLETED_OPTION = 'jetpack_my_jetpack_onboarding_completed';

	/**
	 * `from` the setup wizard sends when it registers the site.
	 *
	 * Same string as the wizard's connect link. That request is what switches
	 * Jetpack's default modules on, before the features step has asked.
	 */
	const ONBOARDING_WIZARD_FROM = 'my_jetpack_onboarding';

	/**
	 * Default modules the wizard's connection holds back, so the features step decides them.
	 *
	 * The features step's rows, less SEO, which stays on with its switch, plus Blaze, which has no row.
	 * Skipping or abandoning setup switches them on; every other default keeps Jetpack's normal behavior.
	 *
	 * @var string[]
	 */
	const ONBOARDING_HELD_BACK_MODULES = array(
		'stats',
		'contact-form',
		'publicize',
		'ai',
		'subscriptions',
		'monitor',
		'blaze',
	);

	/**
	 * Option listing the default modules the wizard's connection held back, for a skip to switch on.
	 *
	 * Cleared once the features step applies, and a module drops out once anything switches it. Not autoloaded.
	 */
	const ONBOARDING_HELD_MODULES_OPTION = 'jetpack_my_jetpack_onboarding_held_modules';

	/**
	 * Whether Jetpack is switching its default modules on for the setup wizard.
	 *
	 * A worker handles more than one request, so this cannot outlive the one that set it.
	 *
	 * @var bool
	 */
	private static $limit_onboarding_modules = false;

	/**
	 * Whether activate_held_modules() is switching modules, which must not count as the user's choice.
	 *
	 * @var bool
	 */
	private static $activating_held_modules = false;

	/**
	 * Handle for the classic script that carries the React initial state.
	 *
	 * Plugins that render My Jetpack components on their own pages (Boost) depend on this name.
	 */
	const DATA_SCRIPT_HANDLE = 'my_jetpack_main_app';

	/**
	 * Handle for the webpack bundle that renders the onboarding takeover.
	 */
	const ONBOARDING_SCRIPT_HANDLE = 'my_jetpack_onboarding';

	/**
	 * Handle for the webpack bundle that gives dashboards outside My Jetpack the shared header's controls.
	 */
	const HEADER_CONTROLS_SCRIPT_HANDLE = 'my-jetpack-header-controls';

	/**
	 * The wp-build page ID, which the generated enqueue check expects as the screen ID.
	 */
	const WP_BUILD_PAGE_ID = 'my-jetpack-dashboard';

	/**
	 * HTML container ID for the IDC screen on My Jetpack page.
	 */
	private const IDC_CONTAINER_ID = 'my-jetpack-identity-crisis-container';

	public const JETPACK_PLUGIN_SLUGS = array(
		'jetpack-backup',
		'jetpack-boost',
		'zerobscrm',
		'jetpack',
		'jetpack-protect',
		'jetpack-social',
		'jetpack-videopress',
		'jetpack-search',
		'jetpack-stats',
	);

	private const MY_JETPACK_SITE_INFO_TRANSIENT_KEY = 'my-jetpack-site-info';

	/**
	 * Feature flag for connecting the WordPress.com account from a Features card that needs one.
	 *
	 * @var string
	 */
	public const ACCOUNT_CONNECT_FLAG = 'my-jetpack-account-connect';

	/**
	 * Feature flag for the shared header's global controls.
	 *
	 * @var string
	 */
	public const HEADER_CONTROLS_FLAG = 'my-jetpack-header-controls';

	/**
	 * Feature flag for Overview v1.
	 *
	 * @var string
	 */
	public const OVERVIEW_V1_FLAG = 'my-jetpack-overview-v1';

	/**
	 * Feature flag for sending classic Modules links to Features.
	 *
	 * @var string
	 */
	public const MODULES_TO_FEATURES_FLAG = 'my-jetpack-modules-to-features';

	/**
	 * Feature flag for consolidating settings in My Jetpack instead of the Settings screen.
	 *
	 * @var string
	 */
	public const SETTINGS_CONSOLIDATION_FLAG = 'my-jetpack-settings-consolidation';

	/**
	 * Modules whose Jetpack settings link opens in the Features panel. A subset of `moduleSettings` in `settings-panel/registry.ts`; see there for which modules stay out.
	 */
	public const SETTINGS_PANEL_MODULES = array( 'carousel', 'comments', 'infinite-scroll', 'markdown', 'post-by-email', 'related-posts' );

	/**
	 * Holds info/data about the site (from the /sites/%d endpoint)
	 *
	 * @var object
	 */
	public static $site_info;

	/**
	 * The screen ID alias_screen_id_for_wp_build() replaced, until it is restored.
	 *
	 * @var string|null
	 */
	private static $wp_build_original_screen_id = null;

	/**
	 * Initialize My Jetpack
	 *
	 * @return void
	 */
	public static function init() {
		self::register_feature_flags();

		// Before the gate: the Jetpack plugin renders this package's connection screen and footer
		// links even where My Jetpack is off, and `myJetpackInitialState` only exists on its own page.
		add_filter( 'jetpack_admin_js_script_data', array( __CLASS__, 'add_admin_script_data' ) );
		add_action( 'admin_head', array( __CLASS__, 'print_modules_fallback' ) );

		if ( ! self::should_initialize() || did_action( 'my_jetpack_init' ) ) {
			return;
		}

		if ( self::is_offline_features_enabled() ) {
			add_filter( 'jetpack_my_jetpack_should_enable_add_license_screen', '__return_false' );
			Connection_Rest_Authentication::init();
			add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'use_local_module_options' ), 10, 3 );
			add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'restore_module_options' ), 10, 3 );
			add_action( 'rest_api_init', array( __CLASS__, 'register_rest_endpoints' ) );
			add_action( 'admin_menu', array( __CLASS__, 'maybe_load_wp_build' ), 1 );
			add_action( 'admin_menu', array( __CLASS__, 'add_my_jetpack_menu_item' ) );
			do_action( 'my_jetpack_init' );
			return;
		}

		// Answer "is this product on?" for admin menu registration.
		Menu_Visibility::init();
		Turned_Off_Page::init();

		self::register_settings_panel_urls();

		// Extend jetpack plugins action links.
		Products::extend_plugins_action_links();

		// Set up the REST authentication hooks.
		Connection_Rest_Authentication::init();

		Red_Bubble_Notifications::register_cache_invalidation();

		// The Jetpack plugin keeps the stored plan current from its own hooks; the standalone plugins rely on these.
		add_action( 'jetpack_site_data_fetched', array( Current_Plan::class, 'update_from_site_record' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_refresh_stale_plan' ) );

		if ( self::is_licensing_ui_enabled() ) {
			Licensing::instance()->initialize();
		}

		// Initialize Boost Speed Score
		new Speed_Score( array(), 'jetpack-my-jetpack' );

		// Add custom WP REST API endoints.
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_endpoints' ) );

		// Both of wp-build's deadlines fall later in this request: its enqueue check must be
		// hooked before `admin_enqueue_scripts`, and its render function defined before
		// the page callback.
		add_action( 'admin_menu', array( __CLASS__, 'maybe_load_wp_build' ), 1 );

		add_action( 'admin_menu', array( __CLASS__, 'add_my_jetpack_menu_item' ) );

		if ( class_exists( Admin_Shell::class ) ) {
			add_filter( 'jetpack_admin_shell_members', array( __CLASS__, 'add_admin_shell_member' ) );
			// Standalone plugins reach admin-ui only through the admin menu, which admin-ajax never builds.
			if ( method_exists( Admin_Shell::class, 'init' ) ) {
				Admin_Shell::init();
			}
		}

		add_action( 'admin_init', array( __CLASS__, 'setup_historically_active_jetpack_modules_sync' ) );

		// Not on admin_init: modules are usually toggled over REST, where admin_init never fires.
		add_action( 'jetpack_activate_module', array( Historically_Active_Modules::class, 'expire_refresh' ) );
		add_action( 'jetpack_deactivate_module', array( Historically_Active_Modules::class, 'expire_refresh' ) );

		// Nothing else gets to talk over the takeover. See both methods for why it
		// takes two hooks rather than one.
		add_action( 'in_admin_header', array( __CLASS__, 'silence_onboarding_notices' ), PHP_INT_MAX );
		add_filter( 'jetpack_display_jitms_on_screen', array( __CLASS__, 'hide_onboarding_jitms' ), 10, 2 );
		// Registered on admin_menu (not admin_init) and well before priority 100000, so the
		// counts it registers exist before the menu-badges renderer runs on admin_menu 100000.
		add_action( 'admin_menu', array( __CLASS__, 'maybe_show_red_bubble' ), 30 );

		// Set up the ExPlat package endpoints
		ExPlat::init();

		// Sets up JITMS.
		JITM::configure();

		// Track whether the user is an agency, for the Automattic for Agencies banner.
		Jetpack_Manage::init();

		// Get started registers the site, which usually switches on Jetpack's whole default list.
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'note_onboarding_registration' ), 10, 3 );
		// After Jetpack's own default-module filters, the last of which runs at 99.
		add_filter( 'jetpack_get_default_modules', array( __CLASS__, 'limit_onboarding_default_modules' ), 100 );
		// Either side of Jetpack's handler at 10, which switches on the account modules registration left off.
		add_action( 'jetpack_authorize_ending_authorized', array( __CLASS__, 'note_onboarding_authorize' ), 9 );
		add_action( 'jetpack_authorize_ending_authorized', array( __CLASS__, 'forget_onboarding_module_limit' ), 100 );
		add_action( 'shutdown', array( __CLASS__, 'forget_onboarding_module_limit' ) );
		// Any switch of a held-back module is a choice a later skip must not undo.
		foreach ( array( 'jetpack_pre_activate_module', 'jetpack_pre_deactivate_module', 'jetpack_activate_module', 'jetpack_deactivate_module' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget_held_module' ) );
		}
		add_action( 'jetpack_site_disconnected', array( __CLASS__, 'forget_held_modules' ) );

		/**
		 * Fires after the My Jetpack package is initialized
		 *
		 * @since 0.1.0
		 */
		do_action( 'my_jetpack_init' );
	}

	/**
	 * Keep uncached module-list options local on the offline route.
	 *
	 * @since 6.10.0
	 * @param mixed            $response Response before the callback.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  REST request.
	 * @return mixed
	 */
	public static function use_local_module_options( $response, $handler, $request ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- WordPress REST filter signature.
		if ( '/jetpack/v4/module/all' === $request->get_route() ) {
			// Keep module activation editable when the standalone plugin is not running;
			// a stale autoloaded VideoPress class can still attach its forcing filter.
			if ( ! Jetpack_Constants::is_defined( 'JETPACK_VIDEOPRESS_ROOT_FILE' )
				&& ! Products\Videopress::is_standalone_plugin_active()
				&& remove_filter( 'jetpack_active_modules', array( \Automattic\Jetpack\VideoPress\Module_Control::class, 'add_videopress_to_array' ) )
				&& class_exists( 'Jetpack_Modules_Overrides', false )
			) {
				\Jetpack_Modules_Overrides::instance()->clear_cache();
			}
			// Older Jetpack versions read a single Monitor setting for the whole site.
			add_filter( 'default_option_monitor_receive_notifications', '__return_false' );
			add_filter( 'default_option_monitor_receive_notifications' . get_current_user_id(), '__return_false' );
			add_filter( 'default_option_post_by_email_address' . get_current_user_id(), '__return_false' );
		}
		return $response;
	}

	/**
	 * Restore normal option reads after the offline module-list callback.
	 *
	 * @since 6.10.0
	 * @param mixed            $response Response after the callback.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  REST request.
	 * @return mixed
	 */
	public static function restore_module_options( $response, $handler, $request ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- WordPress REST filter signature.
		if ( '/jetpack/v4/module/all' === $request->get_route() ) {
			remove_filter( 'default_option_monitor_receive_notifications', '__return_false' );
			remove_filter( 'default_option_monitor_receive_notifications' . get_current_user_id(), '__return_false' );
			remove_filter( 'default_option_post_by_email_address' . get_current_user_id(), '__return_false' );
		}
		return $response;
	}

	/**
	 * Acts as a feature flag, returning a boolean for whether we should show the licensing UI.
	 *
	 * @since 1.2.0
	 *
	 * @return boolean
	 */
	public static function is_licensing_ui_enabled() {
		// Default changed to true in 1.5.0.
		$is_enabled = true;

		/*
		 * Bail if My Jetpack is not enabled,
		 * and thus the licensing UI shouldn't be enabled either.
		 */
		if ( ! self::should_initialize() ) {
			$is_enabled = false;
		}

		/**
		 * Acts as a feature flag, returning a boolean for whether we should show the licensing UI.
		 *
		 * @param bool $is_enabled Defaults to true.
		 *
		 * @since 1.2.0
		 * @since 1.5.0 Update default value to true.
		 */
		return apply_filters(
			'jetpack_my_jetpack_should_enable_add_license_screen',
			$is_enabled
		);
	}

	/**
	 * Add My Jetpack menu item to the admin menu.
	 *
	 * @return void
	 */
	public static function add_my_jetpack_menu_item() {
		if ( self::is_offline_features_enabled() && ! self::current_user_can_access_page() ) {
			return;
		}

		$position    = defined( Admin_Menu::class . '::POSITION_FIRST' ) ? Admin_Menu::POSITION_FIRST : -10;
		$menu_slug   = 'my-jetpack';
		$page_suffix = Admin_Menu::add_menu(
			__( 'My Jetpack', 'jetpack-my-jetpack' ),
			__( 'My Jetpack', 'jetpack-my-jetpack' ),
			'edit_posts',
			$menu_slug,
			array( __CLASS__, 'admin_page' ),
			$position
		);
		add_action( 'load-' . $page_suffix, array( __CLASS__, 'admin_init' ) );
		// Users who can edit posts but have no Jetpack menu get an admin_page_ hook instead.
		add_action( 'load-admin_page_' . $menu_slug, array( __CLASS__, 'admin_init' ) );
	}

	/**
	 * Whether the current user may access the page selected by My Jetpack.
	 *
	 * @since 6.10.0
	 * @return bool
	 */
	public static function current_user_can_access_page() {
		return current_user_can( 'edit_posts' )
			&& ( ! self::is_offline_features_enabled() || REST_Main_Features::permissions_callback() );
	}

	/**
	 * Callback for the load my jetpack page hook.
	 *
	 * @return void
	 */
	public static function admin_init() {
		// Read the Jetpack state before any output: reading it deletes its cookie.
		if ( self::shows_settings_notices() ) {
			( new CookieState() )->state();
		}

		if ( self::is_offline_features_enabled() ) {
			if ( ! self::current_user_can_access_page() ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'jetpack-my-jetpack' ), 403 );
			}
			self::maybe_activate_abandoned_held_modules();
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
			return;
		}

		self::maybe_redirect_to_onboarding();
		self::maybe_activate_abandoned_held_modules();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- No nonce needed for redirect flow control
		$step = isset( $_GET['step'] ) ? sanitize_text_field( wp_unslash( $_GET['step'] ) ) : '';

		// If the user reaches the onboarding page, add a class to the body
		if ( $step === 'onboarding' ) {
			add_filter( 'admin_body_class', array( __CLASS__, 'add_onboarding_admin_body_class' ) );
		}

		self::$site_info = self::get_site_info();
		add_filter( 'identity_crisis_container_id', array( static::class, 'get_idc_container_id' ) );
		// The Safe Mode window shows the new screen itself.
		add_filter( 'jetpack_identity_crisis_show_notice', '__return_false' );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
	}

	/**
	 * Whether this user has already settled setup, one way or the other.
	 *
	 * Two separate facts. Finishing is site-wide: the wizard connects the site and
	 * switches modules on, so once it is done nobody needs the takeover again.
	 * Skipping is this person saying "not now", and it must not answer for the next
	 * admin who arrives at a site nobody has set up.
	 *
	 * @internal Not part of the package's public API.
	 *
	 * @return bool
	 */
	public static function is_onboarding_settled() {
		if ( get_option( self::ONBOARDING_COMPLETED_OPTION, false ) ) {
			return true;
		}

		return (bool) get_user_option( self::ONBOARDING_DISMISSED_USER_OPTION );
	}

	/**
	 * Send the user into setup when they land on My Jetpack without one.
	 *
	 * Runs from My Jetpack's own page load, which nothing but a request for that page
	 * reaches and which fires before any output, so it needs no guards of its own.
	 *
	 * @return void
	 */
	public static function maybe_redirect_to_onboarding() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- No nonce needed for redirect flow control
		$step          = isset( $_GET['step'] ) ? sanitize_text_field( wp_unslash( $_GET['step'] ) ) : '';
		$redirect_args = self::get_onboarding_redirect_args_for_step( $step );

		if ( null === $redirect_args ) {
			return;
		}

		$location = wp_sanitize_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );

		// Remove wp_get_referer filter applied in `fix_redirect` method of `Jetpack_Admin` class
		remove_filter( 'wp_redirect', 'wp_get_referer' );
		wp_safe_redirect( $location );

		exit( 0 );
	}

	/**
	 * Get the setup redirect for the current user and site at the requested step.
	 *
	 * @param string $step The requested setup step, or empty for the dashboard.
	 * @return array|null Query args for the redirect, or null to stay on the page.
	 */
	private static function get_onboarding_redirect_args_for_step( $step ) {
		$wizard_enabled = self::is_onboarding_wizard_enabled();
		$connection     = new Connection_Manager();

		// Only the wizard connects a user, so only it may count a site-only connection as
		// unfinished setup. The single screen can only register the site, so asking it for
		// an owner leaves that site on a screen with no way back out.
		$connection_done = $wizard_enabled ? $connection->has_connected_owner() : $connection->is_connected();

		// Onboarding's only action is the connect request, which answers a user
		// without `jetpack_connect` with a 403.
		return self::get_onboarding_redirect_args(
			$step,
			$connection_done,
			self::is_onboarding_available() && current_user_can( 'jetpack_connect' ),
			$wizard_enabled,
			// Only the wizard records a settled run, and only a registered site may act on one:
			// My Jetpack requires the site connection that accepting the terms creates.
			$wizard_enabled && $connection->is_connected() && self::is_onboarding_settled()
		);
	}

	/**
	 * Whether the My Jetpack onboarding flow is available on this site.
	 *
	 * WordPress.com Simple sites are connected by definition and don't manage their
	 * connection through My Jetpack, so the onboarding flow (which asks the user to
	 * connect) never applies there. A pending partner coupon brings its own connect screen.
	 *
	 * @internal Not part of the package's public API.
	 *
	 * @return bool
	 */
	public static function is_onboarding_available() {
		if ( self::is_offline_features_enabled() ) {
			return false;
		}
		return ! ( new Status_Host() )->is_wpcom_simple() && null === self::get_partner_coupon_screen();
	}

	/**
	 * The partner coupon screen's data, when it should replace the dashboard.
	 *
	 * Coupons exist only with the Jetpack plugin, which supplies their products and images.
	 *
	 * @since 6.5.0
	 *
	 * @return array{coupon: array, assetBaseUrl: string}|null
	 */
	public static function get_partner_coupon_screen() {
		if (
			self::is_offline_features_enabled()
			|| ! self::should_initialize()
			|| ! current_user_can( 'manage_options' )
			|| ! Jetpack_Constants::is_defined( 'JETPACK__PLUGIN_FILE' )
		) {
			return null;
		}

		$coupon = Partner_Coupon::get_coupon();
		if ( ! $coupon ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which screen renders.
		if ( ! isset( $_GET['showCouponRedemption'] ) && ( new Connection_Manager() )->has_connected_owner() ) {
			return null;
		}

		return array(
			'coupon'       => $coupon,
			'assetBaseUrl' => plugins_url( '', Jetpack_Constants::get_constant( 'JETPACK__PLUGIN_FILE' ) ),
		);
	}

	/**
	 * Decide whether the current My Jetpack request should redirect, and where to.
	 *
	 * @internal Not part of the package's public API.
	 *
	 * @param string $step                 The current `step` query param.
	 * @param bool   $connection_done      Whether the connection the takeover asks for is in place:
	 *                                     a connected owner with the wizard, a connected site without it.
	 * @param bool   $onboarding_available Whether the onboarding flow is available on this site.
	 * @param bool   $wizard_enabled       Whether the takeover renders the setup wizard.
	 * @param bool   $is_settled           Whether this user has already finished or skipped setup.
	 * @return array|null Query args for the redirect, or null to stay on the current page.
	 */
	public static function get_onboarding_redirect_args( $step, $connection_done, $onboarding_available, $wizard_enabled = false, $is_settled = false ) {
		/*
		 * Only the automatic redirect is suppressed once setup is settled. Asking for
		 * the onboarding page by its own URL still works, so someone who skipped can
		 * go back to it, and so can a second admin the site-wide flag does not cover.
		 */
		if ( $onboarding_available && ! $connection_done && ! $is_settled && $step !== 'onboarding' ) {
			// The connection setup asks for is not in place, so setup is unfinished.
			return array(
				'page' => 'my-jetpack',
				'step' => 'onboarding',
			);
		}

		// The wizard connects mid-flow: the user authorizes on WordPress.com and is sent
		// back here to finish setup, so arriving connected is not the same as finishing.
		if ( $step === 'onboarding' && $connection_done && $onboarding_available && $wizard_enabled ) {
			return null;
		}

		if ( $step === 'onboarding' && ( ! $onboarding_available || $connection_done ) ) {
			// Nothing left to set up here, or onboarding does not apply on this site.
			return array( 'page' => 'my-jetpack' );
		}

		return null;
	}

	/**
	 * Empty the notice channels while the takeover is on screen.
	 *
	 * The takeover hides `.notice`, `.error` and `.updated` in CSS, which only
	 * catches notices that use WordPress's own classes. Plenty do not, and a plugin
	 * announcing itself in its own markup lands on top of a full-screen flow that
	 * has no way to scroll past it.
	 *
	 * On `in_admin_header`, the last hook before `admin-header.php` prints notices,
	 * so a notice registered late is caught too.
	 *
	 * @return void
	 */
	public static function silence_onboarding_notices() {
		if ( ! self::is_onboarding_request() ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	/**
	 * Keep Just In Time Messages off the takeover.
	 *
	 * Emptying the notice channels above would also drop the JITM, since that is how
	 * it renders, but only after it has enqueued its script and stylesheet. This is
	 * the package's own opt-out and it runs before any of that.
	 *
	 * The screen id cannot answer this on its own: the takeover and the My Jetpack
	 * dashboard are the same screen, and only the query arg separates them.
	 *
	 * @param bool   $show      Whether to show JITMs on this screen.
	 * @param string $screen_id The current screen's id.
	 * @return bool
	 */
	public static function hide_onboarding_jitms( $show, $screen_id ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Required by the filter signature.
		return self::is_onboarding_request() ? false : $show;
	}

	/**
	 * Add a body class to the My Jetpack onboarding page.
	 * This class hides the WP Admin toolbar and the sidebar menu.
	 *
	 * @param string $classes The body classes.
	 * @return string The modified body classes.
	 */
	public static function add_onboarding_admin_body_class( $classes ) {
		$classes .= ' jetpack-admin-full-screen';
		return $classes;
	}

	/**
	 * Returns whether we are in condition to track to use
	 * Analytics functionality like Tracks, MC, or GA.
	 */
	public static function can_use_analytics() {
		$status     = new Status();
		$connection = new Connection_Manager();
		$tracking   = new Tracking( 'jetpack', $connection );

		return $tracking->should_enable_tracking( new Terms_Of_Service(), $status );
	}

	/**
	 * Whether the onboarding takeover renders the setup wizard.
	 *
	 * Self-hosted only. On WordPress.com the platform owns the connection and nobody chose
	 * to install Jetpack, so a screen inviting them to start with it and connect an account
	 * does not apply. `is_wpcom_platform()` covers Simple and WordPress.com on Atomic, and
	 * requires wpcomsh, so other Atomic-hosted products still count as self-hosted here.
	 *
	 * @since 6.11.0
	 *
	 * @return bool
	 */
	public static function is_onboarding_wizard_enabled() {
		if ( ( new Status_Host() )->is_wpcom_platform() ) {
			return false;
		}

		if ( ! Feature_Flags::is_enabled( self::ONBOARDING_WIZARD_FEATURE_FLAG ) ) {
			return false;
		}

		// Its features step switches Jetpack modules, whose routes only the Jetpack plugin has.
		if ( ! class_exists( 'Jetpack' ) ) {
			return false;
		}

		// The wizard registers the site at its own first step, which writes the marker
		// below, so asking again on the way back from WordPress.com would drop someone
		// out of a run already under way.
		if ( ( new Connection_Manager() )->is_connected() ) {
			return true;
		}

		return self::has_never_registered_jetpack();
	}

	/**
	 * Whether the Jetpack plugin has never registered this site.
	 *
	 * `unique_registrations` is written on `jetpack_site_registered` by the Jetpack plugin
	 * alone, so a site that has only ever run a standalone plugin still reads as new here.
	 *
	 * @internal Not part of the package's public API.
	 *
	 * @since 6.11.0
	 *
	 * @return bool
	 */
	public static function has_never_registered_jetpack() {
		return ! \Jetpack_Options::get_option( 'unique_registrations' );
	}

	/**
	 * The wizard's configuration, or null while the takeover stays on its single screen.
	 *
	 * @since 6.11.0
	 *
	 * @return array{exitUrl: string, featuresUrl: string, dashboardUrl: string, runScope: string, seoPlugin: string|null, heldModules: string[]}|null
	 */
	public static function get_onboarding_wizard_state() {
		if ( ! self::is_onboarding_wizard_enabled() ) {
			return null;
		}

		/** This filter is documented in projects/packages/seo/src/class-seo-tools.php */
		$seo_plugin = apply_filters( 'jetpack_seo_conflicting_plugin', null );
		$held       = get_option( self::ONBOARDING_HELD_MODULES_OPTION, array() );

		return array(
			// Where skipping the wizard lands: the admin menu is hidden, so leaving is always one click.
			'exitUrl'      => admin_url( 'admin.php?page=my-jetpack' ),
			// Where finishing lands: Features, as a full page load so it leaves the takeover.
			'featuresUrl'  => add_query_arg(
				array(
					'page' => 'my-jetpack',
					'p'    => rawurlencode( '/features' ),
				),
				admin_url( 'admin.php' )
			),
			// Where leaving Jetpack altogether lands: wp-admin's own dashboard.
			'dashboardUrl' => admin_url(),
			// Keys the run in session storage, which subdirectory sites on one domain share.
			'runScope'     => substr( md5( admin_url() . '|' . get_current_user_id() ), 0, 12 ),
			// Jetpack's SEO switches itself off beside another SEO plugin, so the wizard leaves its row out.
			'seoPlugin'    => is_string( $seo_plugin ) && '' !== trim( $seo_plugin ) ? trim( $seo_plugin ) : null,
			// Untouched, these keep the state the user saw even if something switches them mid-run.
			'heldModules'  => is_array( $held ) ? array_values( array_filter( $held, 'is_string' ) ) : array(),
		);
	}

	/**
	 * Remember a registration that came from the setup wizard.
	 *
	 * @since 6.22.0
	 * @internal
	 *
	 * @param mixed            $result  Response to short-circuit with, or null.
	 * @param \WP_REST_Server  $server  Server instance.
	 * @param \WP_REST_Request $request Request used to generate the response.
	 * @return mixed
	 */
	public static function note_onboarding_registration( $result, $server, $request ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- WordPress REST filter signature.
		if ( ! $request instanceof \WP_REST_Request || '/jetpack/v4/connection/register' !== $request->get_route() ) {
			return $result;
		}

		self::$limit_onboarding_modules = self::ONBOARDING_WIZARD_FROM === (string) $request->get_param( 'from' )
			&& self::is_onboarding_wizard_enabled();

		return $result;
	}

	/**
	 * Remember an account connection that returns to the setup wizard.
	 *
	 * @since 6.22.0
	 * @internal
	 *
	 * @param array|\ArrayAccess $data The authorize request: the browser's query, or WordPress.com's call.
	 * @return void
	 */
	public static function note_onboarding_authorize( $data ) {
		self::$limit_onboarding_modules = self::is_onboarding_return( $data ) && self::is_onboarding_wizard_enabled();
	}

	/**
	 * Whether an authorize request sends the user back to the setup wizard.
	 *
	 * @since 6.22.0
	 *
	 * @param array|\ArrayAccess $data The authorize request.
	 * @return bool
	 */
	private static function is_onboarding_return( $data ) {
		$returns = array();

		// The browser's request carries the return address as `redirect`; WordPress.com's nests it in `redirect_uri`.
		if ( isset( $data['redirect'] ) && is_string( $data['redirect'] ) ) {
			$returns[] = $data['redirect'];
		}

		if ( isset( $data['redirect_uri'] ) && is_string( $data['redirect_uri'] ) ) {
			parse_str( (string) wp_parse_url( $data['redirect_uri'], PHP_URL_QUERY ), $outer );
			if ( isset( $outer['redirect'] ) && is_string( $outer['redirect'] ) ) {
				$returns[] = $outer['redirect'];
			}
		}

		foreach ( $returns as $return ) {
			// Decoded until it stops changing, since a hop can encode it once more.
			for ( $hops = 0; $hops < 3; $hops++ ) {
				$decoded = rawurldecode( $return );
				if ( $decoded === $return ) {
					break;
				}
				$return = $decoded;
			}

			parse_str( (string) wp_parse_url( $return, PHP_URL_QUERY ), $query );
			if ( isset( $query['page'] ) && isset( $query['step'] ) && 'my-jetpack' === $query['page'] && 'onboarding' === $query['step'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Hold back the features step's modules while the setup wizard connects the site, and record them.
	 *
	 * @since 6.22.0
	 * @internal
	 *
	 * @param array $modules Modules Jetpack would otherwise switch on.
	 * @return array
	 */
	public static function limit_onboarding_default_modules( $modules ) {
		if ( ! is_array( $modules ) || ! self::$limit_onboarding_modules ) {
			return $modules;
		}

		$held = array_values( array_intersect( $modules, self::ONBOARDING_HELD_BACK_MODULES ) );
		if ( $held ) {
			$recorded = get_option( self::ONBOARDING_HELD_MODULES_OPTION, array() );
			$recorded = is_array( $recorded ) ? $recorded : array();
			update_option( self::ONBOARDING_HELD_MODULES_OPTION, array_values( array_unique( array_merge( $recorded, $held ) ) ), false );
		}

		return array_values( array_diff( $modules, self::ONBOARDING_HELD_BACK_MODULES ) );
	}

	/**
	 * Switch on the default modules the wizard's connection held back, keeping any that fail for a retry.
	 *
	 * Read once and written once, so a request that exits mid-activation leaves the record whole.
	 *
	 * @since 6.22.0
	 * @internal
	 *
	 * @return void
	 */
	public static function activate_held_modules() {
		$held = get_option( self::ONBOARDING_HELD_MODULES_OPTION, array() );
		if ( ! is_array( $held ) || ! $held ) {
			self::forget_held_modules();
			return;
		}

		$modules   = new Modules();
		$available = $modules->get_available();
		// Without the Jetpack plugin, the list is only what standalone plugins register.
		$knows_all = class_exists( 'Jetpack' );
		$failed    = array();

		self::$activating_held_modules = true;
		try {
			foreach ( $held as $slug ) {
				if ( ! is_string( $slug ) ) {
					continue;
				}

				// A module Jetpack doesn't have can't be retried into existence, so it is dropped.
				if ( ! in_array( $slug, $available, true ) ) {
					if ( ! $knows_all ) {
						$failed[] = $slug;
					}
					continue;
				}

				if ( ! $modules->activate( $slug, false, false ) ) {
					$failed[] = $slug;
				}
			}
		} finally {
			self::$activating_held_modules = false;
		}

		if ( $failed ) {
			update_option( self::ONBOARDING_HELD_MODULES_OPTION, $failed, false );
		} else {
			self::forget_held_modules();
		}
	}

	/**
	 * Treat landing on My Jetpack outside the wizard, with modules still held back, as a skip.
	 *
	 * @since 6.22.0
	 * @internal
	 *
	 * @return void
	 */
	public static function maybe_activate_abandoned_held_modules() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether this is the wizard's own page.
		$step = isset( $_GET['step'] ) ? sanitize_text_field( wp_unslash( $_GET['step'] ) ) : '';

		if ( 'onboarding' === $step || ! get_option( self::ONBOARDING_HELD_MODULES_OPTION ) || ! current_user_can( 'jetpack_connect' ) ) {
			return;
		}

		// With the Jetpack plugin off, the wizard's flag reads as off too; that is not the user leaving.
		if ( ! class_exists( 'Jetpack' ) ) {
			return;
		}

		// Someone who settled setup with the wizard still running left it on purpose; nothing was abandoned.
		if ( self::is_onboarding_settled() && self::is_onboarding_wizard_enabled() ) {
			return;
		}

		self::activate_held_modules();
	}

	/**
	 * Drop one module from the held-back record once something switches it.
	 *
	 * @since 6.22.0
	 * @internal
	 *
	 * @param string $module Module slug.
	 * @return void
	 */
	public static function forget_held_module( $module ) {
		if ( self::$activating_held_modules ) {
			return;
		}

		$held = get_option( self::ONBOARDING_HELD_MODULES_OPTION, array() );
		if ( ! is_array( $held ) || ! in_array( $module, $held, true ) ) {
			return;
		}

		$held = array_values( array_diff( $held, array( $module ) ) );
		if ( $held ) {
			update_option( self::ONBOARDING_HELD_MODULES_OPTION, $held, false );
		} else {
			self::forget_held_modules();
		}
	}

	/**
	 * Forget the held-back record: the features step has applied, or the site has disconnected.
	 *
	 * @since 6.22.0
	 * @internal
	 *
	 * @return void
	 */
	public static function forget_held_modules() {
		delete_option( self::ONBOARDING_HELD_MODULES_OPTION );
	}

	/**
	 * Give any later activation Jetpack's full defaults again.
	 *
	 * @since 6.22.0
	 * @internal
	 *
	 * @return void
	 */
	public static function forget_onboarding_module_limit() {
		self::$limit_onboarding_modules = false;
	}

	/**
	 * Whether the current request targets the My Jetpack admin page.
	 *
	 * @since 6.3.0
	 *
	 * @return bool
	 */
	public static function is_my_jetpack_admin_request() {
		if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		return sanitize_text_field( wp_unslash( $_GET['page'] ) ) === 'my-jetpack'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Whether the current request is the full-viewport onboarding takeover.
	 *
	 * Onboarding hides all wp-admin chrome and never renders through wp-build. The page
	 * is part of the question: `in_admin_header` and the JITM filter run everywhere.
	 *
	 * @since 6.3.0
	 *
	 * @return bool
	 */
	public static function is_onboarding_request() {
		if ( ! self::is_my_jetpack_admin_request() ) {
			return false;
		}

		if ( ! isset( $_GET['step'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		return sanitize_text_field( wp_unslash( $_GET['step'] ) ) === 'onboarding'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Whether this request is the onboarding takeover rather than the dashboard.
	 *
	 * Loading wp-build, enqueueing scripts and rendering the page must all agree,
	 * so they share this one expression.
	 *
	 * @since 6.3.0
	 *
	 * @return bool
	 */
	public static function is_onboarding_takeover() {
		return self::is_onboarding_request() && self::is_onboarding_available();
	}

	/**
	 * Alias the screen ID to satisfy wp-build's generated enqueue check.
	 *
	 * @since 6.3.0
	 *
	 * @return void
	 */
	public static function alias_screen_id_for_wp_build() {
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		self::$wp_build_original_screen_id = $screen->id;
		$screen->id                        = self::WP_BUILD_PAGE_ID;
	}

	/**
	 * Undo alias_screen_id_for_wp_build(), since JITM builds its message path from the screen ID.
	 *
	 * @since 6.3.0
	 *
	 * @return void
	 */
	public static function restore_screen_id_after_wp_build() {
		$screen = get_current_screen();

		if ( ! $screen || null === self::$wp_build_original_screen_id ) {
			return;
		}

		$screen->id                        = self::$wp_build_original_screen_id;
		self::$wp_build_original_screen_id = null;
	}

	/**
	 * Whether this request should load wp-build at all.
	 *
	 * Also what keeps WP_Build_Polyfills from replacing core scripts on every other admin page.
	 *
	 * @since 6.3.0
	 *
	 * @return bool
	 */
	public static function should_load_wp_build() {
		return self::is_my_jetpack_admin_request() && ! self::is_onboarding_takeover();
	}

	/**
	 * Whether this request renders the dashboard through wp-build.
	 *
	 * The generated render function is missing where the package was never built.
	 *
	 * @since 6.3.0
	 *
	 * @return bool
	 */
	public static function should_render_wp_build() {
		return ! self::is_onboarding_takeover()
			&& function_exists( 'jetpack_my_jetpack_my_jetpack_dashboard_wp_admin_render_page' );
	}

	/**
	 * Load wp-build for the My Jetpack dashboard.
	 *
	 * @since 6.3.0
	 *
	 * @return void
	 */
	public static function maybe_load_wp_build() {
		if ( ! self::should_load_wp_build() ) {
			return;
		}

		$build_index = dirname( __DIR__ ) . '/build/build.php';

		if ( file_exists( $build_index ) ) {
			self::load_wp_build( $build_index );
		}
	}

	/**
	 * Require the generated wp-build index and wire it into this request.
	 *
	 * @since 6.3.0
	 *
	 * @param string $build_index Path to the generated `build.php`.
	 * @return void
	 */
	public static function load_wp_build( $build_index ) {
		self::require_wp_build_with_screen_alias( $build_index );

		// wp-build hooks module registration to wp_default_scripts, which has
		// already fired by admin_menu — call it directly or the init module
		// never reaches the import map.
		if ( function_exists( 'jetpack_my_jetpack_register_script_modules' ) ) {
			jetpack_my_jetpack_register_script_modules(); // @phan-suppress-current-line PhanUndeclaredFunction -- Checked with function_exists(); defined in the generated build/modules.php, which Phan excludes.
		}

		WP_Build_Polyfills::register(
			'my-jetpack',
			array_merge( WP_Build_Polyfills::SCRIPT_HANDLES, WP_Build_Polyfills::MODULE_IDS ),
			null,
			array(
				array(
					'prefix' => 'jetpack_my_jetpack',
					'slug'   => self::WP_BUILD_PAGE_ID,
				),
			)
		);
	}

	/**
	 * Register My Jetpack with the admin shell, which switches between Jetpack dashboards without a page load.
	 *
	 * @since 6.18.0
	 *
	 * @param array $members Shell members keyed by admin page slug.
	 * @return array
	 */
	public static function add_admin_shell_member( $members ) {
		// A site that still needs onboarding is redirected to the takeover, which isn't a wp-build page.
		if ( ! self::current_user_can_access_page() || ! file_exists( dirname( __DIR__ ) . '/build/build.php' ) || null !== self::get_onboarding_redirect_args_for_step( '' ) ) {
			return $members;
		}

		$members['my-jetpack'] = array(
			'build_prefix' => 'jetpack_my_jetpack',
			'build_page'   => self::WP_BUILD_PAGE_ID,
			'init_modules' => array( '@jetpack-my-jetpack/init' ),
			'title'        => 'My Jetpack',
			'header'       => array(
				'title'    => 'Jetpack',
				'subtitle' => '',
			),
			'capability'   => 'edit_posts',
			'handles'      => array( 'my_jetpack_main_app', 'my_jetpack_ai_app', 'jetpack-script-data', 'jetpack-connection', 'my-jetpack-header-controls', 'wp-jp-i18n-loader' ),
			'load'         => array( __CLASS__, 'load_as_admin_shell_guest' ),
		);
		return $members;
	}

	/**
	 * Ready My Jetpack's routes and page data while another dashboard's page is open.
	 *
	 * Skips the screen ID alias: on another page it would make the generated enqueue boot a second app.
	 *
	 * @since 6.18.0
	 *
	 * @return void
	 */
	public static function load_as_admin_shell_guest() {
		require_once dirname( __DIR__ ) . '/build/build.php';

		if ( function_exists( 'jetpack_my_jetpack_register_script_modules' ) ) {
			jetpack_my_jetpack_register_script_modules(); // @phan-suppress-current-line PhanUndeclaredFunction -- Checked with function_exists(); defined in the generated build/modules.php, which Phan excludes.
		}
		WP_Build_Polyfills::register(
			'my-jetpack',
			array_merge( WP_Build_Polyfills::SCRIPT_HANDLES, WP_Build_Polyfills::MODULE_IDS )
		);

		// On the host page the shell removes this again; the guest endpoint runs it.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
	}

	/**
	 * Require the generated build file with the screen ID aliased across its enqueue check.
	 *
	 * @see WP_Build_Screen_Id::load_with_alias()
	 * @param string $build_index Path to the generated `build.php`.
	 * @return void
	 */
	private static function require_wp_build_with_screen_alias( $build_index ) {
		// Fallback: an older wp-build-polyfills under the jetpack-autoloader may predate load_with_alias().
		if ( method_exists( WP_Build_Screen_Id::class, 'load_with_alias' ) ) {
			WP_Build_Screen_Id::load_with_alias(
				array( __CLASS__, 'alias_screen_id_for_wp_build' ),
				array( __CLASS__, 'restore_screen_id_after_wp_build' ),
				function () use ( $build_index ) {
					require_once $build_index;
				}
			);
			return;
		}

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'alias_screen_id_for_wp_build' ) );
		require_once $build_index;
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'restore_screen_id_after_wp_build' ) );
	}

	/**
	 * Enqueue admin page assets.
	 *
	 * @return void
	 */
	public static function enqueue_scripts() {
		if ( self::is_offline_features_enabled() ) {
			$data_handle = self::DATA_SCRIPT_HANDLE;
			wp_register_script( $data_handle, false, array(), self::PACKAGE_VERSION, true );
			wp_enqueue_script( $data_handle );
			add_filter( 'jetpack_admin_js_script_data', array( __CLASS__, 'add_script_data' ) );
			wp_localize_script(
				$data_handle,
				'myJetpackInitialState',
				array(
					'isOfflineFeatures'     => true,
					'products'              => array( 'items' => array() ),
					'adminUrl'              => esc_url( admin_url() ),
					'assetsUrl'             => self::get_assets_url(),
					'isJetpackPluginActive' => class_exists( 'Jetpack' ),
					'hiddenFeatures'        => Feature_Visibility::get_hidden(),
					'deprecatedModules'     => Feature_Visibility::get_deprecated_modules(),
					'myJetpackFlags'        => self::get_my_jetpack_flags(),
				)
			);
			wp_localize_script(
				$data_handle,
				'myJetpackRest',
				array(
					'apiRoot'  => esc_url_raw( rest_url() ),
					'apiNonce' => wp_create_nonce( 'wp_rest' ),
				)
			);
			if ( wp_script_is( 'wp-jp-i18n-loader', 'registered' ) ) {
				wp_enqueue_script( 'wp-jp-i18n-loader' );
			}
			self::maybe_enqueue_header_controls_script();
			return;
		}

		/**
		 * Fires after the My Jetpack page is initialized.
		 * Allows for enqueuing additional scripts only on the My Jetpack page.
		 *
		 * @since 4.35.7
		 */
		do_action( 'myjetpack_enqueue_scripts' );
		add_filter( 'jetpack_admin_js_script_data', array( __CLASS__, 'add_script_data' ) );

		// Script-less: it only prints the state below, before the dashboard's boot runs on DOMContentLoaded.
		$data_handle = self::DATA_SCRIPT_HANDLE;
		wp_register_script( $data_handle, false, array(), self::PACKAGE_VERSION, true );
		wp_enqueue_script( $data_handle );
		self::maybe_enqueue_header_controls_script();

		if ( self::is_my_jetpack_admin_request() && self::is_onboarding_takeover() ) {
			Assets::register_script(
				self::ONBOARDING_SCRIPT_HANDLE,
				'../build/onboarding.js',
				__FILE__,
				array(
					'dependencies' => array( $data_handle ),
					'enqueue'      => true,
					'in_footer'    => true,
					'textdomain'   => 'jetpack-my-jetpack',
				)
			);
		} elseif ( self::should_render_wp_build() && wp_script_is( 'wp-jp-i18n-loader', 'registered' ) ) {
			// Registered on every admin page but only enqueued when depended on; the esbuild bundles don't pull it in.
			wp_enqueue_script( 'wp-jp-i18n-loader' );
		}

		$modules             = new Modules();
		$connection          = new Connection_Manager();
		$speed_score_history = new Speed_Score_History( home_url() );
		$latest_score        = $speed_score_history->latest();
		$previous_score      = array();
		if ( $speed_score_history->count() > 1 ) {
			$previous_score = $speed_score_history->latest( 1 );
		}
		$latest_score['previousScores'] = $previous_score['scores'] ?? array();

		$sandboxed_domain = '';
		$is_dev_version   = false;
		if ( class_exists( 'Jetpack' ) ) {
			$is_dev_version   = Jetpack::is_development_version();
			$sandboxed_domain = defined( 'JETPACK__SANDBOX_DOMAIN' ) ? JETPACK__SANDBOX_DOMAIN : '';
		}

		wp_localize_script(
			$data_handle,
			'myJetpackInitialState',
			array(
				'products'               => array(
					'items' => Products::get_products(),
				),
				'mainFeatures'           => Main_Features::get_state(),
				'featuresBanner'         => array( 'isDismissed' => REST_Main_Features::is_banner_dismissed() ),
				'onboardingWizard'       => self::get_onboarding_wizard_state(),
				'header'                 => self::get_header_state(),
				'plugins'                => Plugins_Installer::get_plugins(),
				'themes'                 => Sync_Functions::get_themes(),
				'myJetpackUrl'           => admin_url( 'admin.php?page=my-jetpack' ),
				'myJetpackCheckoutUri'   => admin_url( 'admin.php?page=my-jetpack' ),
				'topJetpackMenuItemUrl'  => Admin_Menu::get_top_level_menu_item_url(),
				'siteSuffix'             => ( new Status() )->get_site_suffix(),
				'siteUrl'                => esc_url( get_site_url() ),
				'homeUrl'                => esc_url_raw( home_url() ),
				'blogID'                 => Connection_Manager::get_site_id( true ),
				'myJetpackVersion'       => self::PACKAGE_VERSION,
				'planSlug'               => self::get_plan_slug(),
				'tracks'                 => self::get_tracks_flags(),
				'myJetpackFlags'         => self::get_my_jetpack_flags(),
				'fileSystemWriteAccess'  => self::has_file_system_write_access(),
				'loadAddLicenseScreen'   => self::is_licensing_ui_enabled(),
				'planUrls'               => self::get_plan_urls(),
				'adminUrl'               => esc_url( admin_url() ),
				'assetsUrl'              => self::get_assets_url(),
				'webpackPublicPath'      => self::get_build_url(),
				'IDCContainerID'         => static::get_idc_container_id(),
				'userIsAdmin'            => current_user_can( 'manage_options' ),
				'lifecycleStats'         => array(
					'jetpackPlugins'                      => self::get_installed_jetpack_plugins(),
					'historicallyActiveModules'           => \Jetpack_Options::get_option( 'historically_active_modules', array() ),
					'historicallyActiveModulesRefreshDue' => Historically_Active_Modules::is_refresh_due(),
					'brokenModules'                       => Red_Bubble_Notifications::check_for_broken_modules(),
					'isSiteConnected'                     => $connection->is_connected(),
					'isUserConnected'                     => $connection->is_user_connected(),
					'modules'                             => self::get_active_modules(),
				),
				'recommendedModules'     => array(
					'modules'    => self::get_recommended_modules(),
					'isFirstRun' => \Jetpack_Options::get_option( 'recommendations_first_run', true ),
					'dismissed'  => \Jetpack_Options::get_option( 'dismissed_recommendations', false ),
				),
				'isStatsModuleActive'    => $modules->is_active( 'stats' ),
				'canUserViewStats'       => current_user_can( 'manage_options' ) || current_user_can( 'view_stats' ),
				'hiddenFeatures'         => Feature_Visibility::get_hidden(),
				'deprecatedModules'      => Feature_Visibility::get_deprecated_modules(),
				'sandboxedDomain'        => $sandboxed_domain,
				'isDevVersion'           => $is_dev_version,
				'isAtomic'               => ( new Status_Host() )->is_woa_site(),
				'isJetpackPluginActive'  => class_exists( 'Jetpack' ),
				'latestBoostSpeedScores' => $latest_score,
				'protectPageModuleUrls'  => (object) Products\Protect::get_protect_page_module_urls(),
				'partnerCoupon'          => self::get_partner_coupon_screen(),
				'settingsNotices'        => self::get_settings_notices_state(),
			)
		);

		wp_localize_script(
			$data_handle,
			'myJetpackRest',
			array(
				'apiRoot'  => esc_url_raw( rest_url() ),
				'apiNonce' => wp_create_nonce( 'wp_rest' ),
			)
		);

		// Connection Initial State.
		Connection_Initial_State::render_script( $data_handle );

		// Required for Analytics.
		if ( self::can_use_analytics() ) {
			Tracking::register_tracks_functions_scripts( true );
		}
	}

	/**
	 * The site's plan product slug, as Tracks events report it.
	 *
	 * @since 6.21.0
	 *
	 * @return string The slug, such as `jetpack_free` or `business-bundle`.
	 */
	private static function get_plan_slug() {
		$plan = Current_Plan::get();

		return isset( $plan['product_slug'] ) ? (string) $plan['product_slug'] : '';
	}

	/**
	 * Whether an Automattician is acting and whether the site is for testing, as Tracks events report them.
	 *
	 * Nested so `wp_localize_script()` keeps them booleans: it casts top-level scalars to strings.
	 *
	 * @since 6.23.0
	 *
	 * @return array{isA11n: bool, isTest: bool}
	 */
	private static function get_tracks_flags() {
		$host = wp_parse_url( site_url(), PHP_URL_HOST );

		return array(
			'isA11n' => ( function_exists( 'is_automattician' ) && (bool) is_automattician() )
				|| Jetpack_Constants::is_true( 'AT_PROXIED_REQUEST' ),
			'isTest' => (bool) get_option( 'wpcom_is_staging_site' )
				|| 'production' !== wp_get_environment_type()
				|| ( new Status() )->is_local_site()
				|| ( is_string( $host ) && 1 === preg_match( '/\.jurassic\.(ninja|tube)$/i', $host ) ),
		);
	}

	/**
	 * What the shared header needs beyond the rest of the state, so it renders without a request.
	 *
	 * @since 6.10.0
	 *
	 * @return array{connectorsUrl: string|null} The state.
	 */
	public static function get_header_state() {
		return array(
			// The same probe the connection package uses: the core screen ships with WordPress 7.0.
			// `connector` names the connection package's card, which opens its details for it.
			'connectorsUrl' => file_exists( ABSPATH . 'wp-admin/options-connectors.php' ) ? admin_url( 'options-connectors.php?connector=wordpress_com' ) : null,
		);
	}

	/**
	 * Where a host sends the plan links, in place of Jetpack's own checkout and purchases.
	 *
	 * @since 6.19.0
	 *
	 * @return array{purchase: string|false, manage: string|false} An empty string keeps Jetpack's own link; false hides the link.
	 */
	public static function get_plan_urls() {
		$plan_urls = array(
			'purchase' => '',
			'manage'   => '',
		);

		/**
		 * Filters where My Jetpack's "Purchase a plan" and "Manage your plan" links go, for a host that sells its own plans.
		 *
		 * An answer that is neither an http or https URL nor false is discarded, keeping Jetpack's own link.
		 *
		 * @since 6.19.0
		 * @param array{purchase: string|false, manage: string|false} $plan_urls The URL of each link; an empty string keeps Jetpack's own, and false hides the link.
		 */
		$filtered = apply_filters( 'jetpack_my_jetpack_plan_urls', $plan_urls );
		$filtered = is_array( $filtered ) ? $filtered : array();

		foreach ( array_keys( $plan_urls ) as $link ) {
			$answer = $filtered[ $link ] ?? null;

			if ( is_string( $answer ) ) {
				$plan_urls[ $link ] = esc_url_raw( $answer, array( 'http', 'https' ) );
			} elseif ( false === $answer ) {
				$plan_urls[ $link ] = false;
			}
		}

		return $plan_urls;
	}

	/**
	 * Add My Jetpack data to the unified script data object.
	 *
	 * @param array $data The script data.
	 * @return array
	 */
	public static function add_script_data( $data ) {
		$block_availability = ! self::is_offline_features_enabled() && class_exists( '\Jetpack_Gutenberg' )
			? \Jetpack_Gutenberg::get_cached_availability()
			: array();

		$data['myJetpack']['siteEditor'] = array(
			'isBlockTheme'            => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
			'isSharingBlockAvailable' => isset( $block_availability['sharing-buttons'] )
				&& $block_availability['sharing-buttons']['available'],
			'isLikeBlockAvailable'    => isset( $block_availability['like'] )
				&& $block_availability['like']['available'],
		);

		return $data;
	}

	/**
	 * Whether module management can use the REST API.
	 *
	 * @since 6.11.0
	 * @return bool
	 */
	public static function is_modules_rest_api_enabled() {
		/** This filter is documented in wp-includes/rest-api/class-wp-rest-server.php */
		$enabled = apply_filters( 'rest_enabled', true );
		$user    = wp_get_current_user();
		$auth    = false;
		// Passing true skips WordPress's nonce check, which would sign the user out; restore the user if another filter clears it.
		try {
			/** This filter is documented in wp-includes/rest-api/class-wp-rest-server.php */
			$auth = apply_filters( 'rest_authentication_errors', true );
		} finally {
			wp_set_current_user( $user->ID );
		}
		return $enabled && ! is_wp_error( $enabled ) && false !== $auth && ! is_wp_error( $auth );
	}

	/**
	 * Get a Features management link with a classic Modules fallback.
	 *
	 * @since 6.11.0
	 * @param array     $args     Query arguments from a classic Modules screen link; only `s` and `module_tag` can carry over to Features.
	 * @param bool|null $eligible Set to true when the URL points at the Features tab, false when it is the classic Modules screen.
	 * @return string The management URL.
	 */
	public static function get_modules_management_url( $args = array(), &$eligible = null ) {
		$eligible  = false;
		$available = self::host_shows_my_jetpack() && self::is_modules_to_features_enabled();
		$classic   = add_query_arg( array_merge( urlencode_deep( $args ), array( 'page' => 'jetpack_modules' ) ), admin_url( 'admin.php' ) );
		if (
			! $available
			|| array_diff( array_keys( $args ), array( 's', 'module_tag' ) )
			|| array_filter( $args, 'is_string' ) !== $args
			// Keep links on Modules unless Features can show controls for this installation.
			|| Main_Features::PLUGIN_ACTIVE !== Main_Features::get_plugin_status( Product::JETPACK_PLUGIN_SLUG )
			|| ! current_user_can( 'jetpack_manage_modules' )
			|| ! current_user_can( 'manage_options' )
			|| ! self::current_user_can_access_page()
			|| ( new Status() )->is_offline_mode()
			|| ( new Status_Host() )->is_wpcom_simple()
			|| is_network_admin()
			|| ! self::should_initialize()
			|| ! ( new Connection_Manager() )->is_connected()
			|| null !== self::get_partner_coupon_screen()
			// Predict My Jetpack's setup redirect for a Features URL with no step; keep both decisions in sync.
			|| null !== self::get_onboarding_redirect_args_for_step( '' )
			|| ! self::is_modules_rest_api_enabled()
		) {
			return $classic;
		}

		if ( isset( $args['module_tag'] ) && '' !== $args['module_tag'] ) {
			if ( ! function_exists( 'jetpack_get_module_i18n_tag' ) ) {
				return $classic;
			}
			$known      = array();
			$modules    = new Modules();
			$hidden     = Main_Features::get_hidden_modules();
			$deprecated = Feature_Visibility::get_deprecated_modules();
			foreach ( $modules->get_available() as $slug ) {
				if ( in_array( $slug, $hidden, true ) || ( in_array( $slug, $deprecated, true ) && ! $modules->is_active( $slug ) ) ) {
					continue;
				}
				$module = $modules->get( $slug );
				$known  = array_merge( $known, $module['module_tags'] ?? array() );
			}
			$known = array_map( array( Jetpack::class, 'translate_module_tag' ), $known );
			if ( ! in_array( $args['module_tag'], $known, true ) ) {
				return $classic;
			}
		}

		if ( isset( $args['s'] ) && '' !== $args['s'] ) {
			require_once JETPACK__PLUGIN_DIR . 'class.jetpack-admin.php';
			$hidden        = Main_Features::get_hidden_modules();
			$deprecated    = Feature_Visibility::get_deprecated_modules();
			$hidden_match  = false;
			$visible_match = false;
			foreach ( Jetpack::get_translated_modules( \Jetpack_Admin::init()->get_modules() ) as $slug => $module ) {
				if ( ! empty( $args['module_tag'] ) && ! in_array( $args['module_tag'], $module['module_tags'], true ) ) {
					continue;
				}
				$text  = $module['name'] . ' ' . $module['description'] . ' ' . $module['long_description'] . ' ' . $module['search_terms'] . ' ' . implode( ',', $module['module_tags'] );
				$match = function_exists( 'mb_stripos' ) ? mb_stripos( $text, $args['s'] ) : stripos( $text, $args['s'] );
				if ( false === $match ) {
					continue;
				}
				if ( in_array( $slug, $hidden, true ) || ( in_array( $slug, $deprecated, true ) && ! $module['activated'] ) ) {
					$hidden_match = true;
				} else {
					$visible_match = true;
					break;
				}
			}
			if ( $hidden_match && ! $visible_match ) {
				return $classic;
			}
		}

		$eligible = true;
		$hash     = array();
		if ( isset( $args['s'] ) && '' !== $args['s'] ) {
			$hash['search'] = $args['s'];
		}
		if ( isset( $args['module_tag'] ) && '' !== $args['module_tag'] ) {
			$hash['module_tag'] = $args['module_tag'];
		}
		return add_query_arg(
			array_merge(
				urlencode_deep( $args ),
				array(
					'page'             => 'my-jetpack',
					'modules_fallback' => '1',
				)
			),
			admin_url( 'admin.php' )
		)
			. '#/features' . ( $hash ? '?' . http_build_query( $hash, '', '&', PHP_QUERY_RFC3986 ) : '' );
	}

	/**
	 * With `my-jetpack-modules-to-features` on, send My Jetpack requests with `modules_fallback=1` back to classic Modules:
	 * always without JavaScript, and for everyone when REST is unavailable.
	 *
	 * @since 6.11.0
	 * @return void
	 */
	public static function print_modules_fallback() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only navigation fallback.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only the exact allowlisted marker is accepted.
		if ( ! self::is_modules_to_features_enabled() || 'my-jetpack' !== ( $_GET['page'] ?? null ) || '1' !== ( $_GET['modules_fallback'] ?? null ) || Main_Features::PLUGIN_ACTIVE !== Main_Features::get_plugin_status( Product::JETPACK_PLUGIN_SLUG ) || ! current_user_can( 'jetpack_manage_modules' ) ) {
			return;
		}
		$args = array( 'page' => 'jetpack_modules' );
		foreach ( array( 's', 'module_tag' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
				$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$meta = '<meta http-equiv="refresh" content="0; url=' . esc_url( add_query_arg( urlencode_deep( $args ), admin_url( 'admin.php' ) ) ) . '">';
		echo '<noscript>' . $meta . '</noscript>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- URL escaped above.
		if ( ! self::is_modules_rest_api_enabled() ) {
			echo $meta; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- URL escaped above.
		}
	}

	/**
	 * Get the slug and label of the Features tab, for footer links to it.
	 *
	 * Kept for footers built before the Products tab was removed: Jetpack 16.3 calls this, and
	 * older JS footers read it from script data. Without it they link to "Products".
	 *
	 * @since 6.4.0
	 *
	 * @return array{slug: string, label: string}
	 */
	public static function get_products_section() {
		return array(
			'slug'  => 'features',
			'label' => _x( 'Features', 'Navigation item', 'jetpack-my-jetpack' ),
		);
	}

	/**
	 * Add My Jetpack's availability, image base URL and link targets to admin script data.
	 *
	 * Printed on every admin page by Script_Data, so the connection screen can resolve its
	 * illustrations and Jetpack footers know whether to link to My Jetpack.
	 *
	 * @since 6.3.0
	 *
	 * @param array $data Script data.
	 * @return array
	 */
	public static function add_admin_script_data( $data ) {
		$data['myJetpack']['isAvailable']           = self::is_admin_page_available();
		$data['myJetpack']['isShownByHost']         = self::host_shows_my_jetpack();
		$data['myJetpack']['assetsUrl']             = self::get_assets_url();
		$data['myJetpack']['productsSection']       = self::get_products_section();
		$data['myJetpack']['settingsConsolidation'] = self::is_settings_consolidation_enabled();
		$data['myJetpack']['showsSettingsNotices']  = self::shows_settings_notices();
		// The admin shell loads a page as a guest, which names it as the member and sends no `page`.
		$guest = method_exists( Admin_Shell::class, 'requested_guest' ) ? Admin_Shell::requested_guest() : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects which navigation data to seed.
		if ( in_array( $_GET['page'] ?? $guest, array( 'my-jetpack', 'jetpack-settings', 'jetpack' ), true ) ) {
			$data['myJetpack']['modulesManagementUrl'] = self::get_modules_management_url();
			$data['myJetpack']['googleAnalyticsPanel'] = Google_Analytics_Settings::is_available()
				? self::get_settings_panel_url( Google_Analytics_Settings::SLUG )
				: false;
			// Features finds this row by its translated name alone, so the link searches for that.
			$data['myJetpack']['googleAnalyticsUpgrade'] = Main_Features::offers_google_analytics_upgrade()
				? admin_url( 'admin.php?page=my-jetpack#/features?search=' . rawurlencode( Google_Analytics_Settings::get_upgrade_entry( array() )['name'] ) )
				: false;
		}

		// Only administrators can open the pages this points at, so spare everyone else the lookup.
		if ( current_user_can( 'manage_options' ) ) {
			$data['myJetpack']['aiManageUrl'] = esc_url_raw( Products\Jetpack_Ai::get_manage_url() );
		}

		// Only for an unconnected user, whose product pages may not register; the list is stale once a feature is switched on.
		if ( self::is_my_jetpack_admin_request() && REST_Main_Features::permissions_callback() && ! ( new Connection_Manager() )->is_user_connected() ) {
			$data['myJetpack']['availableAdminPages'] = self::get_registered_admin_page_slugs();
		}

		if (
			self::is_my_jetpack_admin_request()
			&& self::is_offline_features_enabled()
			&& self::should_initialize()
			&& REST_Main_Features::permissions_callback()
		) {
			$data['myJetpack']['offlineFeatures'] = array(
				'mainFeatures' => Main_Features::get_state( true ),
				'plugins'      => Plugins_Installer::get_plugins(),
			);
			$data['myJetpack']['offlineFeatures']['mainFeatures']['available_admin_pages'] = self::get_registered_admin_page_slugs();
		}

		return $data;
	}

	/**
	 * Get the slugs of registered admin pages.
	 *
	 * Skip hooks containing `?`: they are `edit.php?post_type=...` style pages, not page slugs.
	 *
	 * @return string[]
	 */
	private static function get_registered_admin_page_slugs() {
		global $_registered_pages;

		$hooks = array_filter(
			array_keys( $_registered_pages ?? array() ),
			static fn( $hook ) => false !== strpos( $hook, '_page_' ) && false === strpos( $hook, '?' )
		);

		return array_values(
			array_unique(
				array_map( static fn( $hook ) => substr( $hook, strpos( $hook, '_page_' ) + 6 ), $hooks )
			)
		);
	}

	/**
	 * Whether My Jetpack's admin page is available to the current user.
	 *
	 * Meaningful only after admin_menu has registered the page.
	 *
	 * @since 6.5.0
	 *
	 * @return bool
	 */
	public static function is_admin_page_available() {
		global $_registered_pages;

		return did_action( 'my_jetpack_init' ) > 0
			&& isset( $_registered_pages[ get_plugin_page_hookname( 'my-jetpack', 'jetpack' ) ] )
			&& current_user_can( 'edit_posts' );
	}

	/**
	 * Get the base URL of the package's build directory, with a trailing slash.
	 *
	 * @since 6.22.0
	 *
	 * @return string
	 */
	private static function get_build_url() {
		return trailingslashit( Assets::normalize_path( plugins_url( '../build/', __FILE__ ) ) );
	}

	/**
	 * Get the base URL of the package's built images, with a trailing slash.
	 *
	 * @since 6.3.0
	 *
	 * @return string
	 */
	public static function get_assets_url() {
		return self::get_build_url() . 'images/';
	}

	/**
	 * Get installed Jetpack plugins
	 *
	 * @return array
	 */
	public static function get_installed_jetpack_plugins() {
		$plugin_slugs = array_keys( Plugins_Installer::get_plugins() );
		$plugin_slugs = array_map(
			static function ( $slug ) {
				$parts = explode( '/', $slug );
				// Return the last segment of the filepath without the PHP extension
				return str_replace( '.php', '', $parts[ count( $parts ) - 1 ] );
			},
			$plugin_slugs
		);

		return array_values( array_intersect( self::JETPACK_PLUGIN_SLUGS, $plugin_slugs ) );
	}

	/**
	 * Get active modules (except ones enabled by default)
	 *
	 * @return array
	 */
	public static function get_active_modules() {
		$modules        = new Modules();
		$active_modules = $modules->get_active();

		// if the Jetpack plugin is active, filter out the modules that are active by default
		if ( class_exists( 'Jetpack' ) && ! empty( $active_modules ) ) {
			$active_modules = array_diff( $active_modules, Jetpack::get_default_modules() );
		}
		return array_values( $active_modules );
	}

	/**
	 * Determine if the current user is "new" to Jetpack
	 * This is used to vary some messaging in My Jetpack
	 *
	 * On the front-end, purchases are also taken into account
	 *
	 * @return bool
	 */
	public static function is_jetpack_user_new() {
		// is the user connected?
		$connection = new Connection_Manager();
		if ( $connection->is_user_connected() ) {
			return false;
		}

		// TODO: add a data point for the last known connection/ disconnection time

		// are any modules active?
		$active_modules = self::get_active_modules();
		if ( ! empty( $active_modules ) ) {
			return false;
		}

		// check for other Jetpack plugins that are installed on the site (active or not)
		// If there's more than one Jetpack plugin active, this user is not "new"
		$plugin_slugs              = array_keys( Plugins_Installer::get_plugins() );
		$plugin_slugs              = array_map(
			static function ( $slug ) {
				$parts = explode( '/', $slug );
				// Return the last segment of the filepath without the PHP extension
				return str_replace( '.php', '', $parts[ count( $parts ) - 1 ] );
			},
			$plugin_slugs
		);
		$installed_jetpack_plugins = array_intersect( self::JETPACK_PLUGIN_SLUGS, $plugin_slugs );
		if ( is_countable( $installed_jetpack_plugins ) && count( $installed_jetpack_plugins ) >= 2 ) {
			return false;
		}

		// Does the site have any purchases?
		$purchases = Wpcom_Products::get_site_current_purchases();
		if ( ! empty( $purchases ) && ! is_wp_error( $purchases ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Register My Jetpack's feature flags.
	 *
	 * @since 6.11.0
	 *
	 * @return void
	 */
	public static function register_feature_flags() {
		Feature_Flags::register(
			self::ACCOUNT_CONNECT_FLAG,
			array(
				'default'     => true,
				'description' => 'Connect the account from the Install or Connect button of Features cards that need one, turn the chosen module on once Install Jetpack or Activate Jetpack finishes setup, hide Active and Inactive where the control already shows the state, exclude features from Available when their only action is an install the user cannot make, and show host restrictions below card descriptions.',
				'owner'       => 'my-jetpack',
			)
		);
		Feature_Flags::register(
			self::HEADER_CONTROLS_FLAG,
			array(
				'default'     => true,
				'description' => 'Show the global controls in the shared header of My Jetpack and Boost.',
				'owner'       => 'my-jetpack',
			)
		);
		Feature_Flags::register(
			self::OVERVIEW_V1_FLAG,
			array(
				'default'     => false,
				'description' => 'Show Overview v1 in My Jetpack.',
				'owner'       => 'my-jetpack',
			)
		);
		Feature_Flags::register(
			self::MODULES_TO_FEATURES_FLAG,
			array(
				'default'     => true,
				'description' => 'Open supported classic Modules links in Features.',
				'owner'       => 'my-jetpack',
			)
		);
		Feature_Flags::register(
			self::SETTINGS_CONSOLIDATION_FLAG,
			array(
				'default'     => true,
				'description' => 'Move settings out of the Settings screen to their new homes: open small features\' settings in a panel from Configure in Features, remove or replace their Settings cards with pointers, and show settings in their new places.',
				'owner'       => 'my-jetpack',
			)
		);

		// Without the Jetpack plugin, nothing else registers the shell flag on requests that build no admin menu (CLI, REST, AJAX).
		if ( method_exists( Admin_Shell::class, 'register_feature_flag' ) ) {
			Admin_Shell::register_feature_flag();
		}
	}

	/**
	 * Whether the shared header shows its controls: the flag is on, My Jetpack runs, and not in offline Features.
	 *
	 * Boost's dashboard gets My Jetpack's page state even where My Jetpack is off, hence the second check.
	 * Offline Features prints no connection state for the controls to read, and has no connection to show.
	 *
	 * @return bool
	 */
	private static function is_header_controls_enabled() {
		return Feature_Flags::is_enabled( self::HEADER_CONTROLS_FLAG )
			&& self::should_initialize()
			&& ! self::is_offline_features_enabled();
	}

	/**
	 * Give dashboards outside My Jetpack, such as Boost's, the header's controls as a shared script.
	 *
	 * Bundling them instead would ship a second copy of the connection package next to the page's own.
	 *
	 * @return void
	 */
	private static function maybe_enqueue_header_controls_script() {
		if ( self::is_my_jetpack_admin_request() || ! self::is_header_controls_enabled() ) {
			return;
		}

		Assets::register_script(
			self::HEADER_CONTROLS_SCRIPT_HANDLE,
			'../build/header-controls.js',
			__FILE__,
			array(
				'dependencies' => array( self::DATA_SCRIPT_HANDLE ),
				'enqueue'      => true,
				'in_footer'    => true,
				'textdomain'   => 'jetpack-my-jetpack',
			)
		);
	}

	/**
	 *  Build flags for My Jetpack UI
	 *
	 *  @return array
	 */
	public static function get_my_jetpack_flags() {
		$flags = array(
			'videoPressStats'          => Jetpack_Constants::is_true( 'JETPACK_MY_JETPACK_VIDEOPRESS_STATS_ENABLED' ),
			'showFullJetpackStatsCard' => class_exists( 'Jetpack' ) || Products\Stats::is_standalone_plugin_active(),
			// Only says which destination `manage_url` is: the legacy Stats page
			// caches its report and wants a `force_refresh` hint the dashboard does not.
			'premiumAnalyticsEnabled'  => Products\Stats::is_premium_analytics_enabled(),
			'showAiModuleToggle'       => Products\Jetpack_Ai::is_feature_ui_enabled(),
			// Core's verdict on WP_AI_SUPPORT; WordPress versions without it have no way to turn AI off.
			'hostAllowsAi'             => ! function_exists( 'wp_supports_ai' ) || wp_supports_ai(),
			// The switch too: a later `jetpack_ai_enabled` callback can answer yes while it is off.
			'aiHeldOff'                => Products\Jetpack_Ai::is_held_off() || ! Products\Jetpack_Ai::is_module_active(),
			// Custom code holding AI off, as the Jetpack plugin reports it; an absent or older plugin cannot say.
			// @phan-suppress-next-line PhanUndeclaredClassMethod, PhanUndeclaredClassReference -- Supplied by the optional Jetpack plugin.
			'aiForcedOff'              => method_exists( '\\Jetpack_AI_Settings', 'get_master_forced_off_route' ) && '' !== \Jetpack_AI_Settings::get_master_forced_off_route(),
			'headerControls'           => self::is_header_controls_enabled(),
			'accountConnect'           => Feature_Flags::is_enabled( self::ACCOUNT_CONNECT_FLAG ),
			'overviewV1'               => self::is_overview_v1_enabled(),
		);

		if ( $flags['accountConnect'] ) {
			$flags['showAiModuleToggleOnceConnected'] = Products\Jetpack_Ai::is_feature_ui_waiting_for_owner();
		}

		return $flags;
	}

	/**
	 * Whether My Jetpack shows Overview v1.
	 *
	 * @since 6.10.0
	 * @return bool
	 */
	public static function is_overview_v1_enabled() {
		return Feature_Flags::is_enabled( self::OVERVIEW_V1_FLAG );
	}

	/**
	 * Whether the host shows My Jetpack.
	 *
	 * @return bool
	 */
	private static function host_shows_my_jetpack() {
		/**
		 * Filters whether the host shows My Jetpack, which lets Modules links open Features and settings move to My Jetpack.
		 *
		 * @since 6.11.0
		 * @since 6.17.1 False also keeps settings on the Settings screen.
		 * @since 6.19.0 False also removes the links to My Jetpack from Jetpack admin headers and footers.
		 * @param bool $available True to allow the Features tab; false keeps the classic Modules and Settings screens, for a host where My Jetpack is not shown.
		 */
		return (bool) apply_filters( 'jetpack_my_jetpack_modules_management_available', true );
	}

	/**
	 * Whether settings move to My Jetpack on this site: the flag is on, My Jetpack initializes, and the host shows it.
	 *
	 * It needs no admin menu, so URL builders that also run in REST use it, while page loads use `is_settings_consolidation_enabled()`.
	 *
	 * @since 6.17.1
	 *
	 * @return bool
	 */
	public static function is_settings_consolidation_on_for_site() {
		return Feature_Flags::is_enabled( self::SETTINGS_CONSOLIDATION_FLAG )
			&& self::should_initialize()
			&& self::host_shows_my_jetpack();
	}

	/**
	 * Whether settings move to My Jetpack: consolidation is on for the site and My Jetpack's page is available.
	 *
	 * Without the page, moved settings would have nowhere to go, so they stay on the Settings screen.
	 *
	 * @since 6.15.0
	 *
	 * @return bool
	 */
	public static function is_settings_consolidation_enabled() {
		return self::is_settings_consolidation_on_for_site() && self::is_admin_page_available();
	}

	/**
	 * Whether My Jetpack shows the notices Jetpack › Settings used to show, which settings consolidation moves here.
	 *
	 * Plugins check that this method exists before sending a pending `Jetpack::state()` here instead of to Settings.
	 *
	 * @since 6.19.0
	 *
	 * @return bool
	 */
	public static function shows_settings_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which setup step is open.
		$step = isset( $_GET['step'] ) ? sanitize_text_field( wp_unslash( $_GET['step'] ) ) : '';

		// Neither the offline Features page nor onboarding has the notice slot.
		return self::is_settings_consolidation_enabled()
			&& ! self::is_offline_features_enabled()
			&& 'onboarding' !== $step
			&& null === self::get_onboarding_redirect_args_for_step( $step );
	}

	/**
	 * What the notices moved from Jetpack › Settings need, or null while they stay there, leaving the Jetpack state to Settings.
	 *
	 * @since 6.19.0
	 *
	 * @return array|null
	 */
	public static function get_settings_notices_state() {
		if ( ! self::shows_settings_notices() ) {
			return null;
		}

		$cookie_state = new CookieState();

		return array(
			'jetpackState'         => array(
				'error'            => $cookie_state->state( 'error' ),
				'errorDescription' => $cookie_state->state( 'error_description' ),
				'message'          => $cookie_state->state( 'message' ),
			),
			'jetpackVersion'       => defined( 'JETPACK__VERSION' ) ? constant( 'JETPACK__VERSION' ) : null,
			// Settings showed it only to admins, the users who can change it.
			'searchEnginesVisible' => current_user_can( 'manage_options' ) ? '0' !== (string) get_option( 'blog_public' ) : null,
		);
	}

	/**
	 * Point the module's configure URL at its settings panel while settings consolidation is on for the site.
	 *
	 * @since 6.16.0
	 *
	 * @return void
	 */
	public static function register_settings_panel_urls() {
		foreach ( self::SETTINGS_PANEL_MODULES as $module ) {
			add_filter(
				'jetpack_module_configuration_url_' . $module,
				static function ( $url ) use ( $module ) {
					// Only Jetpack's settings-search default: a module's own page, such as SEO's, is its real home.
					return false === strpos( (string) $url, 'page=jetpack-settings#/settings?term=' )
						? $url
						: self::resolve_settings_url( $module, $url );
				}
			);
		}
	}

	/**
	 * Where a module's settings live: its panel in Features while settings consolidation is on for the site, `$fallback` otherwise.
	 *
	 * @since 6.16.0
	 *
	 * @param string $module   The module slug.
	 * @param string $fallback The URL to use when the settings stay where they were.
	 * @return string
	 */
	public static function resolve_settings_url( $module, $fallback ) {
		if ( ! in_array( $module, self::SETTINGS_PANEL_MODULES, true ) || ! self::is_settings_consolidation_on_for_site() ) {
			return $fallback;
		}

		return self::get_settings_panel_url( $module );
	}

	/**
	 * The URL that opens a settings panel in Features.
	 *
	 * @since 6.18.0
	 *
	 * @param string $slug The module or settings entry slug.
	 * @return string
	 */
	public static function get_settings_panel_url( $slug ) {
		return add_query_arg(
			array(
				'page' => 'my-jetpack',
				'p'    => rawurlencode( '/features?configure=' . $slug ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Whether Modules links may use Features.
	 *
	 * @return bool
	 */
	private static function is_modules_to_features_enabled() {
		return Feature_Flags::is_enabled( self::MODULES_TO_FEATURES_FLAG );
	}

	/**
	 * Echoes the admin page content.
	 *
	 * @return void
	 */
	public static function admin_page() {
		// Asked again here rather than inferred from the redirect: with the wizard on a
		// connected user is deliberately left on this screen to finish setup, and anyone
		// who cannot connect never reaches it.
		if ( self::is_onboarding_takeover() ) {
			echo '<div id="my-jetpack-container"></div>';
			return;
		}

		if ( self::should_render_wp_build() ) {
			jetpack_my_jetpack_my_jetpack_dashboard_wp_admin_render_page(); // @phan-suppress-current-line PhanUndeclaredFunction -- should_render_wp_build() checks function_exists(); defined in the generated build/pages/, which Phan excludes.
		}
	}

	/**
	 * Register the REST API routes.
	 *
	 * @return void
	 */
	public static function register_rest_endpoints() {
		if ( self::is_offline_features_enabled() ) {
			( new REST_Main_Features() )->register_rest_routes();
			return;
		}

		new REST_Products();
		new REST_Purchases();
		( new REST_Jetpack_AI_JWT() )->register_rest_route();
		new REST_Recommendations_Evaluation();

		( new REST_Onboarding() )->register_rest_routes();
		( new REST_Main_Features() )->register_rest_routes();
		Google_Analytics_Settings::register_rest_routes();

		Products::register_product_endpoints();
		Historically_Active_Modules::register_rest_endpoints();
		Jetpack_Manage::register_rest_endpoints();
		Red_Bubble_Notifications::register_rest_endpoints();

		if ( self::is_overview_v1_enabled() ) {
			REST_Blog_Posts::register_rest_endpoints();
		}

		register_rest_route(
			'my-jetpack/v1',
			'site',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => __CLASS__ . '::get_site',
				'permission_callback' => __CLASS__ . '::permissions_callback',
			)
		);

		register_rest_route(
			'my-jetpack/v1',
			'site/dismiss-welcome-banner',
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => __CLASS__ . '::dismiss_welcome_banner',
				'permission_callback' => __CLASS__ . '::permissions_callback',
			)
		);
	}

	/**
	 * Check user capability to access the endpoint.
	 *
	 * @access public
	 * @static
	 *
	 * @return true|WP_Error
	 */
	public static function permissions_callback() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Return true if we should initialize the My Jetpack admin page.
	 */
	public static function should_initialize() {
		$should = true;

		if ( ( new Status() )->is_offline_mode() ) {
			$should = self::is_offline_features_enabled();
		}

		/**
		 * Allows filtering whether My Jetpack should be initialized.
		 * Outside REST requests, once the user is set, this cannot enable offline Features for a user without access.
		 *
		 * @since 0.5.0-alpha
		 *
		 * @param bool $shoud_initialize Should we initialize My Jetpack?
		 */
		$should = apply_filters( 'jetpack_my_jetpack_should_initialize', $should );

		// REST authenticates after route registration; its permission callbacks check access.
		if ( self::is_offline_features_enabled() && ! Jetpack_Constants::is_true( 'REST_REQUEST' ) && function_exists( 'wp_get_current_user' ) && did_action( 'set_current_user' ) && ! self::current_user_can_access_page() ) {
			return false;
		}

		return $should;
	}

	/**
	 * Whether the site uses the local Features entry instead of the connected dashboard.
	 *
	 * @since 6.10.0
	 * @return bool
	 */
	public static function is_offline_features_enabled() {
		if ( ! ( new Status() )->is_offline_mode() ) {
			return false;
		}

		/**
		 * Enable local Features data and entry in offline mode.
		 *
		 * @since 6.10.0
		 * @since 6.15.0 Enabled by default.
		 * @param bool $enabled Whether to enable offline Features. Default true.
		 */
		return (bool) apply_filters( 'jetpack_my_jetpack_offline_features', true );
	}

	/**
	 * Refresh the stored plan when an admin loads a wp-admin page and it was last received over a day ago.
	 *
	 * Cron cannot be relied on, and refresh_if_stale() tries at most once a day, so one page load a day pays for it.
	 *
	 * @return void
	 */
	public static function maybe_refresh_stale_plan() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || ! method_exists( Current_Plan::class, 'refresh_if_stale' ) ) {
			return;
		}

		Current_Plan::refresh_if_stale( array( 'timeout' => 5 ) );
	}

	/**
	 * Hook into several connection-based actions to update the historically active Jetpack modules
	 * If the transient that indicates the list needs to be synced, update it and delete the transient
	 *
	 * @return void
	 */
	public static function setup_historically_active_jetpack_modules_sync() {
		// yummmm. ham.
		$ham = new Historically_Active_Modules();
		if ( get_transient( $ham::UPDATE_HISTORICALLY_ACTIVE_JETPACK_MODULES_KEY ) && ! wp_doing_ajax() ) {
			$ham::update_historically_active_jetpack_modules();
			delete_transient( $ham::UPDATE_HISTORICALLY_ACTIVE_JETPACK_MODULES_KEY );
		}

		$actions = array(
			'jetpack_site_registered',
			'jetpack_user_authorized',
			'activated_plugin',
		);

		foreach ( $actions as $action ) {
			add_action( $action, array( $ham, 'queue_historically_active_jetpack_modules_update' ), 5 );
		}

		// Modules are often updated async, so we need to update them right away as there will sometimes be no page reload.
		add_action( 'jetpack_activate_module', array( $ham, 'update_historically_active_jetpack_modules' ), 5 );
	}

	/**
	 * Site full-data endpoint.
	 *
	 * @return object Site data.
	 */
	public static function get_site() {
		$site_id           = \Jetpack_Options::get_option( 'id' );
		$wpcom_endpoint    = sprintf( '/sites/%d?force=wpcom', $site_id );
		$wpcom_api_version = '1.1';
		$response          = Client::wpcom_json_api_request_as_blog( $wpcom_endpoint, $wpcom_api_version );
		$response_code     = wp_remote_retrieve_response_code( $response );
		$body              = json_decode( wp_remote_retrieve_body( $response ) );

		if ( is_wp_error( $response ) || empty( $response['body'] ) ) {
			return new WP_Error( 'site_data_fetch_failed', 'Site data fetch failed', array( 'status' => $response_code ) );
		}

		return rest_ensure_response( $body );
	}

	/**
	 * Populates the self::$site_info var with site data from the /sites/%d endpoint
	 *
	 * @return object|WP_Error
	 */
	public static function get_site_info() {
		static $site_info = null;

		if ( $site_info !== null ) {
			return $site_info;
		}

		// Check for a cached value before doing lookup
		$stored_site_info = get_transient( self::MY_JETPACK_SITE_INFO_TRANSIENT_KEY );
		if ( $stored_site_info !== false ) {
			return $stored_site_info;
		}

		$response = self::get_site();
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$site_info = $response->data;
		set_transient( self::MY_JETPACK_SITE_INFO_TRANSIENT_KEY, $site_info, DAY_IN_SECONDS );

		return $site_info;
	}

	/**
	 * Returns whether a site has been determined "commercial" or not.
	 *
	 * @return bool|null
	 */
	public static function is_commercial_site() {
		if ( is_wp_error( self::$site_info ) ) {
			return null;
		}

		return empty( self::$site_info->options->is_commercial ) ? false : self::$site_info->options->is_commercial;
	}

	/**
	 * Check if site is registered (has been connected before).
	 *
	 * @return bool
	 */
	public static function is_registered() {
		return (bool) \Jetpack_Options::get_option( 'id' );
	}

	/**
	 * Dismiss the welcome banner.
	 *
	 * @return \WP_REST_Response
	 */
	public static function dismiss_welcome_banner() {
		\Jetpack_Options::update_option( 'dismissed_welcome_banner', true );
		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Returns "yes" if the site has file write access to the plugins folder, "no" otherwise.
	 *
	 * @return string
	 **/
	public static function has_file_system_write_access() {

		$cache = get_transient( 'my_jetpack_write_access' );

		if ( false !== $cache ) {
			return $cache;
		}

		if ( ! function_exists( 'get_filesystem_method' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		require_once ABSPATH . 'wp-admin/includes/template.php';

		$write_access = 'no';

		$filesystem_method = get_filesystem_method( array(), WP_PLUGIN_DIR );
		if ( 'direct' === $filesystem_method ) {
			$write_access = 'yes';
		}

		if ( 'no' === $write_access ) {
			ob_start();
			$filesystem_credentials_are_stored = request_filesystem_credentials( self_admin_url() );
			ob_end_clean();

			if ( $filesystem_credentials_are_stored ) {
				$write_access = 'yes';
			}
		}

		set_transient( 'my_jetpack_write_access', $write_access, 30 * MINUTE_IN_SECONDS );

		return $write_access;
	}

	/**
	 * Get container IDC for the IDC screen.
	 *
	 * @return string
	 */
	public static function get_idc_container_id() {
		return static::IDC_CONTAINER_ID;
	}

	/**
	 * Conditionally append the red bubble notification to the "Jetpack" menu item if there are alerts to show.
	 *
	 * On My Jetpack page: Uses blocking behavior to fetch fresh data.
	 * On other admin pages: Uses cached data only to avoid blocking, with async JS fetch if cache is empty.
	 *
	 * @return void
	 */
	public static function maybe_show_red_bubble() {
		global $pagenow;

		// Don't show red bubble alerts for non-admin users
		// These alerts are generally only actionable for admins
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Don't show any red bubbles when Jetpack is disconnected
		// Users can't act on most alerts without a connection
		$connection = new Connection_Manager();
		if ( ! $connection->is_connected() ) {
			return;
		}

		// Check if we're on the My Jetpack page.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page               = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		$is_my_jetpack_page = $pagenow === 'admin.php' && $page === 'my-jetpack';

		if ( $is_my_jetpack_page ) {
			// On My Jetpack page: use blocking behavior for fresh data.
			add_filter( 'my_jetpack_red_bubble_notification_slugs', array( Red_Bubble_Notifications::class, 'add_red_bubble_alerts' ) );
			$red_bubble_alerts = Red_Bubble_Notifications::get_red_bubble_alerts();
		} else {
			// On other pages: use cached data only to avoid blocking.
			$cached_alerts = Red_Bubble_Notifications::get_cached_alerts();

			if ( false === $cached_alerts ) {
				// No cache: warm it asynchronously via JS. Register a hidden zero-count
				// placeholder so Menu_Renderer emits a `my-jetpack` badge element the
				// warmer can reveal (see async-notification-bubble.ts) without a reload.
				Menu_Badges::init(); // idempotent; wires the renderer.
				Notification_Counts::register(
					'my-jetpack',
					array(
						'menu_slug' => 'my-jetpack',
						'count'     => 0,
						'type'      => 'count',
					)
				);
				add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_red_bubble_script' ) );
				return;
			}

			$red_bubble_alerts = $cached_alerts;
		}

		$red_bubble_alerts = Red_Bubble_Notifications::remove_dismissed_alerts( $red_bubble_alerts, $_COOKIE ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only checked for emptiness.

		// Filter out silent alerts.
		$red_bubble_alerts = array_filter(
			$red_bubble_alerts,
			function ( $alert ) {
				return empty( $alert['is_silent'] );
			}
		);

		// Report each non-silent alert to the central menu-badges registry as an
		// attention entry (count 1). The registry + renderer own the badge.
		Menu_Badges::init(); // idempotent; wires the renderer.

		// Connection errors are owned by the Error Handler (the single source of truth):
		// surface any it reports for this viewer as their own attention entry. Read live
		// rather than from the red-bubble transient, which can be an hour old.
		$has_connection_error = self::has_connection_error();
		if ( $has_connection_error ) {
			Notification_Counts::register(
				'my-jetpack-connection-error',
				array(
					'menu_slug' => 'my-jetpack',
					'type'      => 'attention',
				)
			);
		}

		$counted_elsewhere = self::get_alerts_counted_elsewhere();
		foreach ( array_keys( $red_bubble_alerts ) as $slug ) {
			if ( in_array( $slug, $counted_elsewhere, true ) ) {
				continue;
			}
			// The missing-connection slug and a connection error describe the same broken
			// connection; count it once (the error, above, is the more specific signal).
			if ( $has_connection_error && 'missing-connection' === $slug ) {
				continue;
			}
			Notification_Counts::register(
				'my-jetpack-' . $slug,
				array(
					'menu_slug' => 'my-jetpack',
					'type'      => 'attention',
				)
			);
		}
	}

	/**
	 * Whether the Connection Error Handler reports a displayable connection error
	 * for the current viewer.
	 *
	 * Read live (not via the red-bubble transient): get_displayable_errors() is a
	 * cached option read that the Error Handler already scopes and caches per viewer.
	 * Guarded for the mid-plugin-update window, where a stale connection package
	 * predating the method can be loaded.
	 *
	 * @return bool
	 */
	private static function has_connection_error() {
		if ( ! class_exists( Connection_Error_Handler::class ) || ! method_exists( Connection_Error_Handler::class, 'get_displayable_errors' ) ) {
			return false;
		}
		return ! empty( Connection_Error_Handler::get_instance()->get_displayable_errors() );
	}

	/**
	 * Alerts left out of the My Jetpack badge because another menu item already counts them.
	 *
	 * The Protect page reports its own count, from the standalone plugin (class-jetpack-protect.php::admin_page_init())
	 * or the Protect package's dashboard; without either, nobody else counts the threats, so they must stay.
	 *
	 * @return string[] Alert slugs.
	 */
	private static function get_alerts_counted_elsewhere() {
		// Without has_protect_page(), use the standalone plugin check this relied on before that method existed.
		$has_protect_page = method_exists( Products\Protect::class, 'has_protect_page' ) ? Products\Protect::has_protect_page() : Products\Protect::is_standalone_plugin_active();
		return $has_protect_page ? array( 'protect_has_threats' ) : array();
	}

	/**
	 * Enqueue the notification bubble script.
	 * Fetches fresh alert data via REST API without blocking page load.
	 *
	 * @return void
	 */
	public static function enqueue_red_bubble_script() {
		Assets::register_script(
			'my-jetpack-notification-bubble',
			'../build/async-notification-bubble.js',
			__FILE__,
			array(
				'enqueue'   => true,
				'in_footer' => true,
			)
		);
		wp_localize_script(
			'my-jetpack-notification-bubble',
			'myJetpackNotificationBubble',
			array( 'excludedAlerts' => self::get_alerts_counted_elsewhere() )
		);
	}

	/**
	 * Get list of module names sorted by their recommendation score
	 *
	 * @return array|null
	 */
	public static function get_recommended_modules() {
		$recommendations_evaluation = \Jetpack_Options::get_option( 'recommendations_evaluation', null );

		if ( empty( $recommendations_evaluation ) || ! is_array( $recommendations_evaluation ) ) {
			return null;
		}

		arsort( $recommendations_evaluation ); // Sort by scores in descending order

		return array_keys( $recommendations_evaluation ); // Get only module names
	}
}
