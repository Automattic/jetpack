<?php
/**
 * Jetpack AI admin page.
 *
 * Registers the "AI" submenu item under Jetpack and mounts the React-based
 * MCP settings interface.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Activity_Log\Jetpack_Activity_Log;
use Automattic\Jetpack\Activity_Log\REST_Controller as Activity_Log_REST_Controller;
use Automattic\Jetpack\Admin_UI\Admin_Menu;
use Automattic\Jetpack\Agents_Manager\Agents_Manager;
use Automattic\Jetpack\Connection\Initial_State as Connection_Initial_State;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Redirect;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;
use Automattic\Jetpack\Terms_Of_Service;
use Automattic\Jetpack\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

require_once dirname( __DIR__ ) . '/class-jetpack-ai-feature-flags.php';
require_once dirname( __DIR__ ) . '/class-jetpack-ai-settings.php';
require_once dirname( __DIR__ ) . '/class-jetpack-ai-skills-catalog.php';
require_once __DIR__ . '/class-jetpack-wp-build-page.php';

/**
 * Builds the Jetpack AI admin page and its sidebar menu entry.
 */
class Jetpack_AI_Page {

	/**
	 * The wp-build route's page id, which must not be the `jetpack-ai` menu slug.
	 *
	 * @var string
	 */
	const WP_BUILD_PAGE_ID = 'jetpack-ai-hub';

	/**
	 * Activity Log actor ID that WordPress.com matches against every MCP agent event.
	 *
	 * @var string
	 */
	const ALL_AI_AGENTS_ACTOR_ID = 'mcp:*';

	/**
	 * Whether this request renders through wp-build.
	 *
	 * Checks the render function too: if the build output is missing, the request would
	 * otherwise get no bundle at all now that the legacy entry is gone.
	 *
	 * @since 16.3
	 *
	 * @return bool
	 */
	public static function should_render_wp_build() {
		return function_exists( 'jetpack_plugin_jetpack_ai_hub_wp_admin_render_page' );
	}

	/**
	 * Whether the current request targets the AI Hub admin page.
	 *
	 * @since 16.3
	 *
	 * @return bool
	 */
	private static function is_ai_admin_request() {
		if ( ! is_admin() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the page slug only.
		return isset( $_GET['page'] ) && 'jetpack-ai' === sanitize_text_field( wp_unslash( $_GET['page'] ) );
	}

	/**
	 * Load wp-build for the AI Hub page.
	 *
	 * @since 16.3
	 *
	 * @return void
	 */
	public static function maybe_load_wp_build() {
		if ( self::is_ai_admin_request() ) {
			Jetpack_WP_Build_Page::load( self::WP_BUILD_PAGE_ID );
		}
	}

	/**
	 * Register Jetpack AI with the admin shell, which switches between Jetpack dashboards without a page load.
	 *
	 * @since 16.5
	 *
	 * @param array $members Shell members keyed by admin page slug.
	 * @return array
	 */
	public function add_admin_shell_member( $members ) {
		// On Simple, mu-wpcom registers the page and hooks this, as Jetpack_Admin never runs there.
		if ( ! file_exists( JETPACK__PLUGIN_DIR . 'build/build.php' ) || ! $this->should_add_menu() ) {
			return $members;
		}

		$members['jetpack-ai'] = array(
			'build_prefix' => 'jetpack_plugin',
			'build_page'   => self::WP_BUILD_PAGE_ID,
			'init_modules' => array( '@jetpack-plugin/init' ),
			// "Jetpack AI" is a product name and should not be translated.
			'title'        => 'Jetpack AI',
			'header'       => array(
				'title'    => 'Jetpack AI',
				'subtitle' => __( 'Connect your AI agent, give it skills, and decide what it can do.', 'jetpack' ),
			),
			'capability'   => 'manage_options',
			// My Jetpack's header controls script fills the account control in the page header.
			'handles'      => array( 'jetpack-ai-admin', 'jetpack-script-data', 'jp-tracks-functions', 'my-jetpack-header-controls', 'wp-jp-i18n-loader' ),
			'load'         => array( $this, 'load_as_admin_shell_guest' ),
		);
		return $members;
	}

	/**
	 * Ready the AI Hub routes and page data while another dashboard's page is open, without the screen ID alias.
	 *
	 * @since 16.5
	 *
	 * @return void
	 */
	public function load_as_admin_shell_guest() {
		if ( Jetpack_WP_Build_Page::load( self::WP_BUILD_PAGE_ID, false ) ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'page_admin_scripts' ) );
			$this->load_header_controls();
		}
	}

	/**
	 * Whether add_actions() registers the page, and so whether the admin shell may serve it.
	 *
	 * @return bool
	 */
	private function should_add_menu() {
		$is_offline_mode = ( new Status() )->is_offline_mode();

		if ( ! current_user_can( 'manage_options' ) && ( $is_offline_mode || ! Jetpack::is_connection_ready() ) ) {
			return false;
		}

		return Jetpack::is_connection_ready() || $is_offline_mode;
	}

	/**
	 * Register the page and its page-specific hooks.
	 *
	 * The AI Hub owns its full React layout, so it does not need the legacy
	 * Jetpack_Admin_Page lifecycle. Keeping this controller independent also
	 * lets WordPress.com Simple load the same page without replacing its
	 * request-wide Jetpack_Admin_Page compatibility stub.
	 */
	public function add_actions() {
		if ( ! $this->should_add_menu() ) {
			return;
		}

		$hook = $this->get_page_hook();
		if ( ! $hook ) {
			return;
		}

		add_action( 'admin_print_scripts-' . $hook, array( $this, 'page_admin_scripts' ) );

		// Preserve the standalone Jetpack page's existing base stylesheet. Simple
		// never loaded it for the Hub because it conflicts with wpcom admin pages.
		if ( ! ( new Host() )->is_wpcom_simple() ) {
			add_action( 'admin_print_styles-' . $hook, array( $this, 'admin_styles' ) );
		}

		$this->add_page_actions( $hook );
	}

	/**
	 * Register the "AI" submenu under the Jetpack top-level menu.
	 *
	 * @return string|false Hook returned by Admin_Menu::add_menu().
	 */
	public function get_page_hook() {
		return Admin_Menu::add_menu(
			// "Jetpack AI" is a product name and should not be translated.
			'Jetpack AI',
			'Jetpack AI',
			'manage_options',
			'jetpack-ai',
			array( $this, 'render' ),
			null,
			array(
				'product' => 'jetpack-ai',
				'key'     => 'jetpack-ai',
			)
		);
	}

	/**
	 * Attach page-specific actions.
	 *
	 * @param string $hook The page hook returned by get_page_hook().
	 */
	public function add_page_actions( $hook ) {
		add_action( 'load-' . $hook, array( $this, 'load_agents_manager' ) );
		add_action( 'load-' . $hook, array( $this, 'load_header_controls' ) );
	}

	/**
	 * Have My Jetpack print the page state its header controls read, and enqueue their script.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public function load_header_controls() {
		// WordPress.com Simple has no Jetpack connection for the controls to show.
		if ( self::has_my_jetpack() && ! ( new Host() )->is_wpcom_simple() ) {
			// The same callback the admin shell hooks for My Jetpack, so it runs once.
			add_action( 'admin_enqueue_scripts', array( \Automattic\Jetpack\My_Jetpack\Initializer::class, 'enqueue_scripts' ) );
		}
	}

	/**
	 * Enqueue the stylesheet historically supplied by Jetpack_Admin_Page.
	 */
	public function admin_styles() {
		$min = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';

		wp_enqueue_style( 'jetpack-admin', plugins_url( "css/jetpack-admin{$min}.css", JETPACK__PLUGIN_FILE ), array( 'genericons', 'jetpack-connection' ), JETPACK__VERSION . '-20121016' );
		wp_style_add_data( 'jetpack-admin', 'rtl', 'replace' );
		wp_style_add_data( 'jetpack-admin', 'suffix', $min );
	}

	/**
	 * Request the existing Agents Manager shell for this page.
	 */
	public function load_agents_manager() {
		if ( ! self::is_scheduled_tasks_enabled() ) {
			return;
		}

		Agents_Manager::init();

		add_filter( 'agents_manager_should_load', '__return_true' );
		add_filter( 'agents_manager_agent_id', array( $this, 'get_agents_manager_agent_id' ) );
		add_filter( 'agents_manager_agent_providers', array( $this, 'add_scheduled_tasks_provider' ) );
		add_filter( 'jetpack_ai_sidebar_agents_manager_data', array( $this, 'add_scheduled_tasks_data' ) );
	}

	/**
	 * Use the generic WP Orchestrator agent in AI Hub.
	 *
	 * @return string Agent ID.
	 */
	public function get_agents_manager_agent_id() {
		return 'wp-orchestrator';
	}

	/**
	 * Add the AI Hub provider that supplies scheduled task starter prompts.
	 *
	 * @param array $providers Existing provider module URLs.
	 * @return array Updated provider module URLs.
	 */
	public function add_scheduled_tasks_provider( $providers ) {
		$providers[] = add_query_arg(
			'ver',
			JETPACK__VERSION,
			plugins_url( '_inc/jetpack-ai-scheduled-tasks-provider.js', JETPACK__PLUGIN_FILE )
		);

		return $providers;
	}

	/**
	 * Customize Agents Manager's empty view for the Scheduled tasks page.
	 *
	 * @param array $data Existing Agents Manager data.
	 * @return array Updated Agents Manager data.
	 */
	public function add_scheduled_tasks_data( $data ) {
		$current_user = wp_get_current_user();

		$data['emptyViewHeading'] = sprintf(
			/* translators: %s: Current user's display name. */
			__( 'Howdy %s! Let’s schedule a task.', 'jetpack' ),
			$current_user->display_name
		);
		$data['emptyViewHelp']                     = __( 'Got a different request? Ask away.', 'jetpack' );
		$data['scheduledTaskEmptyViewSuggestions'] = array(
			array(
				'id'         => 'create-daily-reminder',
				'label'      => __( 'Create a daily reminder', 'jetpack' ),
				'prompt'     => __( 'Create a daily reminder', 'jetpack' ),
				'autoSubmit' => true,
			),
			array(
				'id'         => 'draft-weekly-post',
				'label'      => __( 'Draft a weekly post', 'jetpack' ),
				'prompt'     => __( 'Draft a weekly post', 'jetpack' ),
				'autoSubmit' => true,
			),
			array(
				'id'         => 'schedule-monthly-report',
				'label'      => __( 'Schedule a monthly report', 'jetpack' ),
				'prompt'     => __( 'Schedule a monthly report', 'jetpack' ),
				'autoSubmit' => true,
			),
		);

		return $data;
	}

	/**
	 * Whether the Scheduled tasks tab and its Agents Manager sidebar are enabled.
	 *
	 * @since 16.2
	 *
	 * @return bool
	 */
	private static function is_scheduled_tasks_enabled() {
		return Feature_Flags::is_enabled( Jetpack_AI_Feature_Flags::SCHEDULED_TASKS );
	}

	/**
	 * Enqueue scripts and styles for the AI admin page.
	 */
	public function page_admin_scripts() {
		// wp-build owns the route bundle and its dependencies; this handle only carries the
		// inline settings below, so the plugin version is version enough to bust its cache.
		$script_version = JETPACK__VERSION;

		$blog_id     = Connection_Manager::get_site_id( true );
		$status      = new Status();
		$site_suffix = $status->get_site_suffix();
		// Use the plain hostname for the Atomic activity log URL — get_site_suffix() can
		// include '::' for subdirectory installs, which would break the URL. This matches
		// the approach used by jetpack-mu-wpcom for the sidebar Activity Log link.
		$site_host         = wp_parse_url( home_url(), PHP_URL_HOST );
		$activity_log_site = ( is_string( $site_host ) && '' !== $site_host ) ? $site_host : $site_suffix;

		// Link to the Jetpack SEO page when it registers, which takes both checks below
		// (see the SEO package's Initializer::init()); otherwise to the Traffic card.
		$seo_settings_url          = admin_url( 'admin.php?page=jetpack-settings#/traffic' );
		$is_internal_test          = jetpack_is_internal_testing_environment();
		$show_scheduled_tasks_view = self::is_scheduled_tasks_enabled();
		if (
			// is_available() is the newer of the two; an older SEO package loaded first can lack it.
			method_exists( '\Automattic\Jetpack\SEO\Initializer', 'is_available' )
			&& \Automattic\Jetpack\SEO\Initializer::is_available()
			&& \Automattic\Jetpack\SEO\Initializer::is_seo_surface_visible()
		) {
			$seo_settings_url = admin_url( 'admin.php?page=jetpack-seo' );
		}

		// The route bundle is registered by wp-build; this handle exists only to carry the
		// inline settings below, which the app reads from `window.jetpackAiSettings`.
		wp_register_script( 'jetpack-ai-admin', false, array(), $script_version, true );
		wp_enqueue_script( 'jetpack-ai-admin' );

		// The Tracks sender (w.js); without it, queued events never leave the
		// browser. Consent-gated like the other surfaces that load it.
		$can_send_tracks = ( new Tracking( 'jetpack', new Connection_Manager() ) )->should_enable_tracking( new Terms_Of_Service(), $status );
		if ( $can_send_tracks ) {
			Tracking::register_tracks_functions_scripts( true );
		}

		// Unconditional, as on the other Jetpack admin pages: the connection store
		// reads it, and only Scheduled tasks used to need it here.
		Connection_Initial_State::render_script( 'jetpack-ai-admin' );

		$host            = new Host();
		$has_my_jetpack  = self::has_my_jetpack();
		$is_offline_mode = $status->is_offline_mode();

		/**
		 * Filters the host-specific AI Hub configuration.
		 *
		 * @since 16.2
		 *
		 * @param array $config AI Hub host configuration.
		 */
		$config = apply_filters(
			'jetpack_ai_admin_config',
			array(
				// Only the Settings tab's AI features section; the key keeps its old name for hosts that filter it.
				'showGatedViews'    => ! $host->is_wpcom_platform() || ( $host->is_woa_site() && $is_internal_test ),
				'showA12sBadge'     => $host->is_woa_site() && $is_internal_test,
				// The same verdicts the feature-settings endpoint reports. That call
				// exists for the AI Features toggles; the notice must not wait on it.
				'isUserConnected'   => Jetpack_AI_Settings::user_is_connected(),
				'isConnected'       => Jetpack_AI_Settings::site_is_connected(),
				'hostAllowsAi'      => Jetpack_AI_Settings::host_allows_ai(),
				'masterEnabled'     => Jetpack_AI_Settings::is_master_enabled(),
				// The route, not a flag: each one documents a different hook.
				'masterForcedOff'   => Jetpack_AI_Settings::get_master_forced_off_route(),
				'isOfflineMode'     => $is_offline_mode,
				'canConnectSite'    => current_user_can( 'jetpack_connect' ),
				// These three answer one question; a filter changing one alone leaves
				// a label pointing at a page that is not there.
				'hasMyJetpack'      => $has_my_jetpack,
				'userConnectionUrl' => $has_my_jetpack
					? 'admin.php?page=my-jetpack#/connection'
					: 'admin.php?page=jetpack-settings#/connect-user',
				'manageUrl'         => $has_my_jetpack
					? 'admin.php?page=my-jetpack#/features'
					: 'admin.php?page=jetpack_modules',
				'mcpSettingsApi'    => array(
					'path'   => '/wpcom/v2/jetpack-ai/mcp-settings',
					'format' => 'jetpack',
				),
				// Self-hosted sites get the Hub's `-self-hosted` ChatGPT and Claude connect links.
				'isSelfHosted'      => ! $host->is_wpcom_platform(),
				// WordPress.com MCP runs a site's own abilities on every Jetpack site,
				// Atomic included, as Calypso's MCP page shows them.
				'showSiteAbilities' => ! $host->is_wpcom_simple(),
			)
		);

		// WordPress.com sites use Calypso's log; self-hosted sites use the wp-admin page, which only
		// exists while the `activity-log` module is on. An empty URL hides the row.
		$activity_log_filtered = false;
		if ( $host->is_wpcom_platform() ) {
			$activity_log_url = 'https://wordpress.com/activity-log/' . $activity_log_site;
			// Answered by the host, without a remote call.
			$activity_log_filtered = Current_Plan::supports( 'full-activity-log' );
		} elseif ( ( new Modules() )->is_active( 'activity-log' ) ) {
			$activity_log_url = admin_url( 'admin.php?page=' . Jetpack_Activity_Log::PAGE_SLUG );
			// Filters need paid access. That check can call WordPress.com, so skip it
			// when the row can't show: offline, or without a linked user.
			$activity_log_filtered = ! $is_offline_mode
				&& ! empty( $config['isUserConnected'] )
				&& Activity_Log_REST_Controller::has_activity_logs_access();
		} else {
			$activity_log_url = '';
		}
		if ( $activity_log_filtered ) {
			// add_query_arg() does not encode values.
			$activity_log_url = add_query_arg( 'actor', rawurlencode( self::ALL_AI_AGENTS_ACTOR_ID ), $activity_log_url );
		}

		// Simple holds no blog token to sign the purchases request with, so its plan stays unknown (null).
		$plan_info = $host->is_wpcom_simple() ? array( 'name' => null ) : self::get_ai_plan_info();

		// A filtered config without the key falls back to the host, not to WordPress.com.
		$is_self_hosted = true === ( $config['isSelfHosted'] ?? ! $host->is_wpcom_platform() );

		$settings = array(
			'blogId'              => $blog_id ? (int) $blog_id : 0,
			'activityLogUrl'      => $activity_log_url,
			'activityLogFiltered' => $activity_log_filtered,
			'seoSettingsUrl'      => $seo_settings_url,
			'searchSettingsUrl'   => self::get_search_settings_url(),
			'siteAdminUrl'        => admin_url(),
			// The address the skill prompts name; admin_url() follows siteurl, not home.
			'siteHomeUrl'         => home_url(),
			'userConnectionUrl'   => esc_url_raw( $config['userConnectionUrl'] ?? '' ),
			'manageUrl'           => esc_url_raw( $config['manageUrl'] ?? '' ),
			'hasMyJetpack'        => ! empty( $config['hasMyJetpack'] ),
			'isConnected'         => ! empty( $config['isConnected'] ),
			'hostAllowsAi'        => ! empty( $config['hostAllowsAi'] ),
			'masterEnabled'       => ! empty( $config['masterEnabled'] ),
			'masterForcedOff'     => in_array(
				$config['masterForcedOff'] ?? '',
				array(
					Jetpack_AI_Settings::FORCED_OFF_ROUTE_FILTER,
					Jetpack_AI_Settings::FORCED_OFF_ROUTE_FILTER_VIP,
					Jetpack_AI_Settings::FORCED_OFF_ROUTE_MODULES,
				),
				true
			) ? $config['masterForcedOff'] : '',
			'isOfflineMode'       => ! empty( $config['isOfflineMode'] ),
			'canConnectSite'      => ! empty( $config['canConnectSite'] ),
			'apiRoot'             => esc_url_raw( rest_url() ),
			'apiNonce'            => wp_create_nonce( 'wp_rest' ),
			'pluginUrl'           => plugins_url( '', JETPACK__PLUGIN_FILE ),
			// Images ship from the plugin directory, so the plugin version is what busts their cache.
			'assetsVersion'       => JETPACK__VERSION,
			// WordPress.com sells AI with its plans. Other hosts must not get
			// that URL: it 403s there (AIINT-404).
			'upgradeUrl'          => Redirect::get_url( $is_self_hosted ? 'jetpack-ai-hub-upgrade' : 'jetpack-ai-hub-upgrade-wpcom' ),
			// The purchase granting AI, or null when unknown — the usage card only
			// uses it to pick the loading-skeleton shape before the usage fetch lands.
			'planName'            => $plan_info['name'],
			'showFeaturesView'    => ! empty( $config['showGatedViews'] ),
			'showA12sBadge'       => ! empty( $config['showA12sBadge'] ),
			// The Scheduled tasks tab ships disabled by default.
			'featureFlags'        => array(
				Jetpack_AI_Feature_Flags::SCHEDULED_TASKS => $show_scheduled_tasks_view,
			),
			// The usage endpoint proxies as the current user, which needs
			// their own WordPress.com account linked — not just the site.
			'isUserConnected'     => ! empty( $config['isUserConnected'] ),
			// Tracks audience properties for the jetpack_mcp_* events, per the
			// Tracks standards for AI product events (AIINT-586). The client
			// sends them as the strings 'true'/'false' (AIINT-576).
			'isA11n'              => self::is_current_user_automattician(),
			'isTest'              => $is_internal_test,
			// Identity for Tracks; the lookup can call WordPress.com on a
			// cache miss, so it shares the sender's guard.
			'tracksUserData'      => $can_send_tracks ? self::get_tracks_user_data() : null,
			'mcpSettingsApi'      => $config['mcpSettingsApi'] ?? array(),
			'isSelfHosted'        => $is_self_hosted,
			'showSiteAbilities'   => true === ( $config['showSiteAbilities'] ?? false ),
			// Only what is already cached, so the catalog never holds up the page; the client loads it otherwise.
			'skills'              => Jetpack_AI_Skills_Catalog::get_cached_index(),
		);

		wp_add_inline_script(
			'jetpack-ai-admin',
			'var jetpackAiSettings = ' . wp_json_encode(
				$settings,
				JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);

		/*
		 * `@automattic/jetpack-analytics` reads `window.jpTracksContext.blog_id` at
		 * event-fire time and attaches it to every Tracks event fired from this page.
		 * Without it, JS-fired events from self-hosted sites carry no blog_id — the
		 * Tracks pixel cannot resolve the site — so the events cannot be joined to
		 * plan or site data. Mirrors Connection\Initial_State::render().
		 */
		wp_add_inline_script(
			'jetpack-ai-admin',
			sprintf(
				'window.jpTracksContext = window.jpTracksContext || {}; window.jpTracksContext.blog_id = %s;',
				absint( $blog_id )
			),
			'before'
		);
	}

	/**
	 * Connected-user identity for Tracks; null when no WordPress.com account is
	 * linked. Two keys only, so email and locale stay out of the page HTML.
	 *
	 * @return array{userid:int, username:string}|null
	 */
	private static function get_tracks_user_data() {
		$identity = \Jetpack_Tracks_Client::get_connected_user_tracks_identity();
		if ( ! is_array( $identity ) || ! isset( $identity['userid'] ) || ! isset( $identity['username'] ) ) {
			return null;
		}

		return array(
			'userid'   => (int) $identity['userid'],
			'username' => (string) $identity['username'],
		);
	}

	/**
	 * Whether the current user is an Automattician.
	 *
	 * Identity check for the Tracks `is_a11n` audience property — it answers
	 * "who is this", not "may they use the tool", so it deliberately does not
	 * consult the MCP allowlist: allowlisted external testers are not a11ns.
	 *
	 * On wpcom Simple/Atomic the platform's is_automattician() is authoritative.
	 * Self-hosted Jetpack has no platform check; there the Tracks identity of a
	 * connected user is their WordPress.com account, so the connected account's
	 * email domain is the identity signal.
	 *
	 * @return bool
	 */
	private static function is_current_user_automattician() {
		if ( function_exists( 'is_automattician' ) ) {
			return (bool) is_automattician( get_current_user_id() );
		}

		$user_data = ( new Connection_Manager() )->get_connected_user_data();
		$email     = is_array( $user_data ) && ! empty( $user_data['email'] )
			? strtolower( (string) $user_data['email'] )
			: '';

		return '' !== $email && '@automattic.com' === substr( $email, -15 );
	}

	/**
	 * The Search dashboard page the AI Answers row links to, or '' once a host
	 * has removed it. Removal is remove_submenu_page() on `admin_menu`, which only
	 * unsets the registry entry — menu_page_url() still answers for the page and
	 * wp-admin then denies it — so the registry is read after that hook has run.
	 *
	 * @return string
	 */
	private static function get_search_settings_url() {
		global $submenu;

		// Older bundled Search versions only know #/ai-answers; newer ones redirect it to #/ai.
		$url = admin_url( 'admin.php?page=jetpack-search#/ai-answers' );

		// The admin shell's guest endpoint runs on admin-ajax, which never builds the menu.
		if ( wp_doing_ajax() ) {
			return self::search_page_will_register() ? $url : '';
		}

		// Search registers under the Jetpack menu, or menu-less (parent '') when
		// `jetpack_search_should_add_search_submenu` says no; both are reachable.
		foreach ( array( 'jetpack', '' ) as $parent ) {
			foreach ( (array) ( $submenu[ $parent ] ?? array() ) as $item ) {
				if ( isset( $item[2] ) && 'jetpack-search' === $item[2] ) {
					return $url;
				}
			}
		}

		return '';
	}

	/**
	 * Whether the Search dashboard has hooked its page registration, for requests that never build the menu.
	 *
	 * A host that removes the page on `admin_menu` isn't seen here.
	 *
	 * @since 16.5
	 *
	 * @return bool
	 */
	private static function search_page_will_register() {
		global $wp_filter;
		if ( ! class_exists( '\Automattic\Jetpack\Search\Dashboard' ) || ! isset( $wp_filter['admin_menu'] ) ) {
			return false;
		}
		foreach ( $wp_filter['admin_menu']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if ( is_array( $function ) && $function[0] instanceof \Automattic\Jetpack\Search\Dashboard && 'add_wp_admin_submenu' === $function[1] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether My Jetpack is loaded on this host.
	 *
	 * Hosts drop it with the `jetpack_my_jetpack_should_initialize` filter, and
	 * VIP removes it from outside this codebase, where that filter cannot answer.
	 *
	 * @return bool
	 */
	private static function has_my_jetpack() {
		if ( ( new Host() )->is_vip_site() ) {
			return false;
		}

		return class_exists( 'Automattic\\Jetpack\\My_Jetpack\\Initializer' )
			&& method_exists( 'Automattic\\Jetpack\\My_Jetpack\\Initializer', 'should_initialize' )
			&& \Automattic\Jetpack\My_Jetpack\Initializer::should_initialize();
	}

	/**
	 * Name of the purchase granting this site AI ("Jetpack Complete"), from
	 * My Jetpack's purchase data — its Plans section's source.
	 *
	 * @return array{name: string} An empty string when nothing paid grants AI
	 *                             or the data is unavailable.
	 */
	private static function get_ai_plan_info() {
		$empty = array( 'name' => '' );

		if ( ! class_exists( '\Automattic\Jetpack\My_Jetpack\Products\Jetpack_Ai' ) ) {
			return $empty;
		}

		// The purchase lookup can make remote requests; cache the outcome
		// (empty included) so the admin page pays that cost at most hourly.
		$cached = get_transient( 'jetpack_ai_overview_plan_info' );
		if ( is_array( $cached ) ) {
			return array_merge( $empty, $cached );
		}

		// A failed lookup is not "no purchase": skip the hour-long cache so the
		// next page load can try again instead of pinning a blank name.
		if ( is_wp_error( \Automattic\Jetpack\My_Jetpack\Wpcom_Products::get_site_current_purchases() ) ) {
			return $empty;
		}

		$purchase = \Automattic\Jetpack\My_Jetpack\Products\Jetpack_Ai::get_paid_plan_purchase_for_product();

		// A WordPress.com site names its own plan, never a Jetpack one.
		if ( self::is_jetpack_purchase( $purchase ) && ( new Host() )->is_woa_site() ) {
			$purchase = self::get_wpcom_plan_purchase();
		}

		$info = $empty;
		if ( $purchase && ! empty( $purchase->product_name ) && 'expired' !== ( $purchase->expiry_status ?? '' ) ) {
			// The design shows the bare plan name ("Complete", "Business"), so
			// trim the store names' brand prefixes; they are untranslated.
			$info['name'] = (string) preg_replace( '/^(Jetpack|WordPress\.com) /', '', (string) $purchase->product_name );
		}

		set_transient( 'jetpack_ai_overview_plan_info', $info, HOUR_IN_SECONDS );

		return $info;
	}

	/**
	 * Whether a purchase was bought from the Jetpack store.
	 *
	 * @param object|null $purchase Purchase from My Jetpack.
	 * @return bool
	 */
	private static function is_jetpack_purchase( $purchase ) {
		return (bool) $purchase && 0 === strpos( (string) ( $purchase->product_slug ?? '' ), 'jetpack_' );
	}

	/**
	 * The purchase behind the site's current WordPress.com plan.
	 *
	 * The plan record carries only a slug and a display name lives on purchases,
	 * so the slug is matched back to the purchase that created it.
	 *
	 * @return object|null Null when the plan or its purchase cannot be found.
	 */
	private static function get_wpcom_plan_purchase() {
		$current_plan = \Automattic\Jetpack\My_Jetpack\Wpcom_Products::get_site_current_plan();
		$plan_slug    = is_array( $current_plan ) && ! empty( $current_plan['product_slug'] )
			? (string) $current_plan['product_slug']
			: '';

		// An empty slug simply matches nothing below, so it needs no guard.
		foreach ( (array) \Automattic\Jetpack\My_Jetpack\Wpcom_Products::get_site_current_purchases() as $purchase ) {
			if ( $plan_slug === ( $purchase->product_slug ?? '' ) ) {
				return $purchase;
			}
		}

		return null;
	}

	/**
	 * Override the base render() to skip wrap_ui entirely.
	 *
	 * Wrap_ui renders the Jetpack masthead header and static footer, which
	 * duplicate the header/footer that AdminPage (React) already provides.
	 * Calling page_render() directly lets AdminPage own the full layout.
	 */
	public function render() {
		$this->page_render();
	}

	/**
	 * Render the page, or say why it could not be rendered.
	 *
	 * The generated wp-build page owns the markup the app mounts into.
	 */
	public function page_render() {
		if ( self::should_render_wp_build() ) {
			jetpack_plugin_jetpack_ai_hub_wp_admin_render_page(); // @phan-suppress-current-line PhanUndeclaredFunction -- should_render_wp_build() checks function_exists(); defined in the generated build/pages/, which Phan excludes.
			return;
		}

		// The build output is missing; say so rather than leaving a silent blank page.
		printf(
			'<div class="wrap"><h1>%s</h1><div class="notice notice-error"><p>%s</p></div></div>',
			esc_html__( 'Jetpack AI', 'jetpack' ),
			esc_html__( 'Jetpack AI could not be loaded because its assets are missing. Reinstalling or updating the plugin usually fixes this. If it keeps happening, contact your site administrator or host.', 'jetpack' )
		);
	}
}

/*
 * wp-build must load before add_actions() runs on any host, so hook it here: Jetpack_Admin and
 * mu-wpcom's WordPress.com Simple integration both require this file before `admin_menu`, and
 * add_action() dedupes.
 */
add_action( 'admin_menu', array( 'Jetpack_AI_Page', 'maybe_load_wp_build' ), 1 );
