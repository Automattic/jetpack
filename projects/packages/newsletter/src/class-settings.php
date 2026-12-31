<?php
/**
 * A class that adds a newsletter settings screen to wp-admin.
 *
 * @package automattic/jetpack-newsletter
 */

namespace Automattic\Jetpack\Newsletter;

use Automattic\Jetpack\Admin_UI\Admin_Menu;
use Automattic\Jetpack\Admin_UI\Admin_Shell;
use Automattic\Jetpack\Assets;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Redirect;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;
use Jetpack_Tracks_Client;

/**
 * A class responsible for adding a newsletter settings screen to wp-admin.
 */
class Settings {

	const PACKAGE_VERSION = '0.22.0';

	const ADMIN_PAGE_SLUG = 'jetpack-newsletter';

	/**
	 * Slug of the retired Subscribers page, kept only to redirect stale bookmarks.
	 */
	const RETIRED_SUBSCRIBERS_PAGE_SLUG = 'jetpack-subscribers';

	/**
	 * Filter name that gates the wp-build–based dashboard.
	 *
	 * When this filter returns true, "Jetpack > Newsletter" renders the new
	 * wp-build dashboard instead of the legacy Newsletter Settings React app.
	 */
	const MODERNIZATION_FILTER = 'rsm_jetpack_ui_modernization_newsletter';

	/**
	 * Feature flag for the Newsletter Overview tab.
	 *
	 * Also gates the Stats tab and its REST endpoints: Stats is a temporary,
	 * standalone page that eases development of the Overview dashboard's
	 * eventual stats section -- it ships and retires with the same flag rather
	 * than getting an independent one.
	 */
	const OVERVIEW_FEATURE_FLAG = 'newsletter-overview';

	/**
	 * Feature flag for the custom reply-to address option. Off until WordPress.com's confirmation flow ships.
	 */
	const CUSTOM_REPLY_TO_FEATURE_FLAG = 'newsletter-custom-reply-to';

	/**
	 * Feature flag for the "Edit rules" links on the subscribe forms that show by themselves.
	 */
	const FORM_RULES_FEATURE_FLAG = 'newsletter-form-rules';

	/**
	 * Feature flag for the "Show who shared a post" toggle. Off until WordPress.com's share invitation ships.
	 */
	const SHARE_INVITE_FEATURE_FLAG = 'newsletter-share-invite';

	/**
	 * Blog option behind the toggle. WordPress.com reads it by this name.
	 */
	const SHARE_INVITE_OPTION = 'show_share_invite';

	/**
	 * Whether the class has been initialized
	 *
	 * @var boolean
	 */
	private static $initialized = false;

	/**
	 * Overrides the generated entry point path. Test seam, null in production.
	 *
	 * @var string|null
	 */
	private static $wp_build_index = null;

	/**
	 * The screen ID alias_screen_id_for_wp_build() replaced, until it is restored.
	 *
	 * @var string|null
	 */
	private static $wp_build_original_screen_id = null;

	/**
	 * Register Newsletter feature flags.
	 *
	 * @return void
	 */
	public static function register_feature_flags() {
		Feature_Flags::register(
			self::OVERVIEW_FEATURE_FLAG,
			array(
				'default'     => true,
				'description' => 'Enable the Newsletter Overview and Stats tabs.',
				'owner'       => 'jetpack-newsletter',
			)
		);

		Feature_Flags::register(
			self::CUSTOM_REPLY_TO_FEATURE_FLAG,
			array(
				'default'     => false,
				'description' => 'Let site admins send newsletter replies to a confirmed email address of their choice.',
				'owner'       => 'jetpack-newsletter',
			)
		);

		Feature_Flags::register(
			self::FORM_RULES_FEATURE_FLAG,
			array(
				'default'     => true,
				'description' => 'Show "Edit rules" for when the subscribe overlay, pop-up and floating button appear.',
				'owner'       => 'jetpack-newsletter',
			)
		);

		Feature_Flags::register(
			self::SHARE_INVITE_FEATURE_FLAG,
			array(
				'default'     => false,
				'description' => 'Let WordPress.com Simple site owners turn off the invitation to subscribe to whoever shared a post.',
				'owner'       => 'jetpack-newsletter',
			)
		);

		Subscriber_Stats_Controller::register();
		Reply_To_Controller::register();
	}

	/**
	 * Init Newsletter Settings if it wasn't already.
	 */
	public static function init() {
		self::register_feature_flags();

		if ( ! self::$initialized ) {
			self::$initialized = true;
			( new self() )->init_hooks();
		}
	}

	/**
	 * Check if the subscriptions module is active.
	 *
	 * @return bool
	 */
	private function is_subscriptions_active() {
		return ( new Modules() )->is_active( 'subscriptions' );
	}

	/**
	 * Determine whether to show the Newsletter menu item.
	 * When true, shown regardless of subscriptions module state.
	 *
	 * @return bool
	 */
	private function should_show_menu_item() {
		/**
		 * Filter to control Newsletter menu item visibility.
		 * Defaults to true.
		 *
		 * @since 0.6.0
		 * @param bool $show Whether to show the menu item.
		 */
		return apply_filters(
			'jetpack_show_newsletter_menu_item',
			true
		);
	}

	/**
	 * Whether the menu code registers the Newsletter page, and so whether the admin shell may serve it.
	 *
	 * @return bool
	 */
	private function should_add_menu() {
		// Simple sites need no Jetpack connection.
		if ( ! ( new Host() )->is_wpcom_simple() && ! ( new Connection_Manager() )->is_connected() ) {
			return false;
		}

		// The modernized screen is only useful while the subscriptions module is on; the legacy one keeps its page.
		return ! self::is_modernized() || $this->is_subscriptions_active();
	}

	/**
	 * Subscribe to necessary hooks.
	 */
	public function init_hooks() {
		// Priority 1 so this runs before the menu is built and the request is denied.
		add_action( 'admin_menu', array( __CLASS__, 'redirect_retired_subscribers_page' ), 1 );

		// Add the Reading settings notice as long as subscriptions are active.
		if ( $this->is_subscriptions_active() ) {
			add_action( 'admin_init', array( $this, 'add_reading_page_notice' ) );
		}

		// Hijack the config URLs to point to our settings page.
		// Priority 20 to override the default URL set in subscriptions.php.
		add_filter(
			'jetpack_module_configuration_url_subscriptions',
			function () {
				return Urls::get_newsletter_settings_url();
			},
			20
		);

		// Defer wp-build loading to admin_menu (priority 1) on every host. The
		// modernization filter — which third parties typically register from a
		// plugins_loaded callback — needs to have been applied before we read it,
		// and the wp-build render function needs to be defined before any menu
		// callback runs (priority 999 on standalone Jetpack, priority 999999 on
		// wpcom Simple via wpcom-admin-menu.php's call to add_wp_admin_submenu).
		// Settings::init() runs synchronously from load-jetpack.php at
		// plugin-file-include time — before any plugins_loaded callback fires —
		// so an inline check here would always see the unfiltered default.
		add_action( 'admin_menu', array( __CLASS__, 'maybe_load_wp_build' ), 1 );

		if ( class_exists( Admin_Shell::class ) ) {
			add_filter( 'jetpack_admin_shell_members', array( $this, 'add_admin_shell_member' ) );
		}

		// Priority 20 runs after add_script_data(), which replaces the whole `newsletter` key on the Newsletter page.
		add_filter( 'jetpack_admin_js_script_data', array( __CLASS__, 'add_subscribers_url_script_data' ), 20 );

		if ( self::is_share_invite_supported() ) {
			add_action( 'rest_api_init', array( __CLASS__, 'register_share_invite_setting' ) );
		}

		$host = new Host();

		// On wpcom Simple, the Jetpack menu is created at priority 999999 by wpcom-admin-menu.php,
		// which will call add_wp_admin_submenu() directly. Skip adding the menu here to avoid
		// trying to add a submenu before the parent menu exists.
		if ( $host->is_wpcom_simple() ) {
			return;
		}

		// Add admin menu item.
		// Use priority 999 to ensure menu items are queued BEFORE Admin_Menu::admin_menu_hook_callback
		// runs at priority 1000 to process all queued items.
		add_action( 'admin_menu', array( $this, 'add_wp_admin_menu' ), 999 );
	}

	/**
	 * Whether the share invitation can show on this kind of site. Only WordPress.com Simple for now.
	 *
	 * @return bool
	 */
	private static function is_share_invite_supported() {
		return ( new Host() )->is_wpcom_simple();
	}

	/**
	 * Register the option behind the "Show who shared a post" toggle.
	 *
	 * Without the default of true, WordPress ignores the first attempt to save false.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public static function register_share_invite_setting() {
		// Not a core group such as `general`: saving that settings screen would overwrite the option.
		register_setting(
			'jetpack_newsletter',
			self::SHARE_INVITE_OPTION,
			array(
				'type'              => 'boolean',
				'description'       => __( 'Invite visitors to subscribe to the person who shared a post.', 'jetpack-newsletter' ),
				'default'           => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);
	}

	/**
	 * Send the retired Subscribers page to Newsletter, which absorbed it.
	 *
	 * The slug was live for about three months, so it is still in browser histories,
	 * where it would otherwise hit WordPress's generic "not allowed to access this
	 * page" and read as a permissions error rather than a move.
	 *
	 * @return void
	 */
	public static function redirect_retired_subscribers_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		if ( self::RETIRED_SUBSCRIBERS_PAGE_SLUG !== $page || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::ADMIN_PAGE_SLUG ) );
		exit( 0 );
	}

	/**
	 * Load wp-build for the Newsletter admin page when modernization is enabled.
	 *
	 * Hooked to `admin_menu` priority 1 so the modernization filter has been
	 * registered by any opt-in code (mu-plugins, snippets, themes) before we
	 * read it, and so the wp-build render function and enqueue hook are in
	 * place before `add_wp_admin_menu` runs at priority 999.
	 *
	 * @return void
	 */
	public static function maybe_load_wp_build() {
		if ( ! self::is_modernized() || ! self::is_newsletter_admin_request() ) {
			return;
		}

		// The dashboard's styles would hide the "Newsletter is off" screen.
		if ( ! ( new Modules() )->is_active( 'subscriptions' ) ) {
			return;
		}

		self::load_wp_build_with_screen_alias();
	}

	/**
	 * Add the newsletter settings submenu to the Jetpack menu.
	 *
	 * Note: This method is NOT called on wpcom Simple sites. Simple sites use
	 * add_wp_admin_submenu() called from wpcom-admin-menu.php instead.
	 */
	public function add_wp_admin_menu() {
		if ( ! $this->should_add_menu() ) {
			return;
		}

		$host = new Host();

		// should_show_menu_item() controls visibility of the menu item.
		$show_menu   = $this->should_show_menu_item();
		$parent_slug = $show_menu ? 'jetpack' : '';

		// On Atomic, use add_submenu_page. On standalone Jetpack, use Admin_Menu when showing in menu.
		$use_jetpack_menu = ! $host->is_woa_site() && $show_menu;

		$callback = self::is_modernized() && function_exists( 'jetpack_newsletter_jetpack_newsletter_dashboard_wp_admin_render_page' )
			? 'jetpack_newsletter_jetpack_newsletter_dashboard_wp_admin_render_page'
			: array( $this, 'render' );

		// Register menu item.
		if ( $use_jetpack_menu ) {
			$page_suffix = Admin_Menu::add_menu(
				/** "Newsletter" is a product name, do not translate. */
				'Newsletter',
				'Newsletter',
				'manage_options',
				'jetpack-newsletter',
				$callback,
				null,
				array(
					'product' => 'newsletter',
					'key'     => 'jetpack-newsletter',
				)
			);
		} else {
			$page_suffix = add_submenu_page(
				$parent_slug,
				/** "Newsletter" is a product name, do not translate. */
				'Newsletter',
				'Newsletter',
				'manage_options',
				'jetpack-newsletter',
				$callback
			);
		}

		if ( $page_suffix ) {
			add_action( 'load-' . $page_suffix, array( $this, 'admin_init' ) );
		}
	}

	/**
	 * Add the newsletter settings submenu directly under the Jetpack menu.
	 *
	 * This method is called from wpcom-admin-menu.php on Simple sites at late priority
	 * (999999) when the Jetpack menu already exists.
	 */
	public function add_wp_admin_submenu() {
		if ( ! $this->should_add_menu() ) {
			return;
		}

		$parent_slug = $this->should_show_menu_item() ? 'jetpack' : '';
		$callback    = self::is_modernized() && function_exists( 'jetpack_newsletter_jetpack_newsletter_dashboard_wp_admin_render_page' )
			? 'jetpack_newsletter_jetpack_newsletter_dashboard_wp_admin_render_page'
			: array( $this, 'render' );
		$page_suffix = add_submenu_page(
			$parent_slug,
			/** "Newsletter" is a product name, do not translate. */
			'Newsletter',
			'Newsletter',
			'manage_options',
			'jetpack-newsletter',
			$callback
		);

		if ( $page_suffix ) {
			add_action( 'load-' . $page_suffix, array( $this, 'admin_init' ) );
		}
	}

	/**
	 * Register Newsletter with the admin shell, which switches between Jetpack dashboards without a page load.
	 *
	 * @since 0.19.0
	 *
	 * @param array $members Shell members keyed by admin page slug.
	 * @return array
	 */
	public function add_admin_shell_member( $members ) {
		if (
			! file_exists( self::wp_build_index_path() )
			|| ! self::is_modernized()
			|| ! $this->should_show_menu_item()
			|| ! $this->should_add_menu()
		) {
			return $members;
		}

		$members[ self::ADMIN_PAGE_SLUG ] = array(
			'build_prefix' => 'jetpack_newsletter',
			'build_page'   => 'jetpack-newsletter-dashboard',
			'init_modules' => array( '@jetpack-newsletter/init' ),
			/** "Newsletter" is a product name, do not translate. */
			'title'        => 'Newsletter',
			'header'       => array(
				'title'    => 'Newsletter',
				'subtitle' => self::landing_subtitle(),
			),
			'capability'   => 'manage_options',
			'handles'      => array( 'jetpack-script-data', 'jp-tracks', 'wp-jp-i18n-loader' ),
			'load'         => array( $this, 'load_as_admin_shell_guest' ),
		);
		return $members;
	}

	/**
	 * The subtitle of the tab a bare dashboard URL opens, as the dashboard renders it.
	 *
	 * @return string
	 */
	private static function landing_subtitle() {
		if ( ! self::is_wp_admin_subscriber_management_enabled() ) {
			return __( 'Configure how your newsletter looks, behaves, and reaches subscribers.', 'jetpack-newsletter' );
		}
		if ( Feature_Flags::is_enabled( self::OVERVIEW_FEATURE_FLAG ) ) {
			return __( 'View a summary of your newsletter.', 'jetpack-newsletter' );
		}
		return __( 'Manage everyone subscribed to your site.', 'jetpack-newsletter' );
	}

	/**
	 * Ready the Newsletter routes and page data while another dashboard's page is open, without the screen ID alias.
	 *
	 * @since 0.19.0
	 *
	 * @return void
	 */
	public function load_as_admin_shell_guest() {
		self::load_wp_build();
		$this->admin_init();
	}

	/**
	 * Admin init actions.
	 */
	public function admin_init() {
		add_filter( 'jetpack_admin_js_script_data', array( $this, 'add_script_data' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'load_admin_scripts' ) );
	}

	/**
	 * Add newsletter-specific data to the global JetpackScriptData object.
	 *
	 * @param array $data The existing script data.
	 * @return array The modified script data.
	 */
	public function add_script_data( $data ) {
		$current_user = wp_get_current_user();
		$theme        = wp_get_theme();

		$host           = new Host();
		$status         = new Status();
		$site_suffix    = $status->get_site_suffix();
		$blog_id        = (int) $host->get_wpcom_site_id();
		$is_wpcom       = $host->is_wpcom_platform();
		$is_block_theme = wp_is_block_theme();

		$default_payment_plan_url = ( $is_wpcom ? 'https://wordpress.com/earn/payments/' : 'https://cloud.jetpack.com/monetize/payments/' ) . $site_suffix;
		/**
		 * Filters where the Paid newsletter card's "Add plans" and "Manage plans" buttons go.
		 *
		 * @since 0.20.0
		 *
		 * @param string $url The site's Payments page on WordPress.com or Jetpack Cloud.
		 */
		$filtered_payment_plan_url = apply_filters( 'jetpack_newsletter_payment_plans_url', $default_payment_plan_url );
		$setup_payment_plan_url    = is_string( $filtered_payment_plan_url ) ? esc_url_raw( $filtered_payment_plan_url ) : '';
		if ( '' === $setup_payment_plan_url ) {
			$setup_payment_plan_url = $default_payment_plan_url;
		}

		$wp_admin_subscriber_management_enabled = self::is_wp_admin_subscriber_management_enabled();

		// Populate blog_id which is needed for API calls on Simple sites.
		$data['site']['wpcom']['blog_id'] = $blog_id;

		// Add newsletter-specific data.
		// Note: Common data like admin_url, rest_nonce, rest_root, title, is_wpcom_platform,
		// and user.current_user.display_name are already provided by Script_Data.
		$data['newsletter'] = array(
			'isBlockTheme'                    => $is_block_theme,
			'themeStylesheet'                 => $theme->get_stylesheet(),
			'email'                           => $current_user->user_email,
			'gravatar'                        => get_avatar_url( $current_user->ID ),
			'dateExample'                     => gmdate( get_option( 'date_format' ), time() ),
			'subscriberManagementUrl'         => $this->get_subscriber_management_url( $wp_admin_subscriber_management_enabled, $is_wpcom, $site_suffix, $blog_id ),
			'subscriberManagementEnabled'     => (bool) $wp_admin_subscriber_management_enabled,
			'overviewEnabled'                 => Feature_Flags::is_enabled( self::OVERVIEW_FEATURE_FLAG ),
			'customReplyToEnabled'            => Feature_Flags::is_enabled( self::CUSTOM_REPLY_TO_FEATURE_FLAG ),
			'replyToEmail'                    => $this->get_reply_to_email(),
			'formRulesEnabled'                => Feature_Flags::is_enabled( self::FORM_RULES_FEATURE_FLAG ),
			'customEmailFooterSupported'      => Current_Plan::supports( 'custom-newsletter-email-footer' ),
			'shareInviteEnabled'              => self::is_share_invite_supported() && Feature_Flags::is_enabled( self::SHARE_INVITE_FEATURE_FLAG ),
			'isSubscriptionSiteEditSupported' => $is_block_theme,
			'setupPaymentPlansUrl'            => $setup_payment_plan_url,
			'isSitePublic'                    => ! $status->is_private_site() && ! $status->is_coming_soon(),
			'tracksUserData'                  => Jetpack_Tracks_Client::get_connected_user_tracks_identity(),
		);

		return $data;
	}

	/**
	 * The site's stored confirmed reply-to address.
	 *
	 * @return string The address, or an empty string.
	 */
	private function get_reply_to_email() {
		$email = get_option( Reply_To_Controller::REPLY_TO_EMAIL_OPTION, '' );
		return is_string( $email ) && is_email( $email ) ? $email : '';
	}

	/**
	 * Load the admin scripts.
	 */
	public function load_admin_scripts() {
		// This callback is registered via `admin_enqueue_scripts` from `admin_init`,
		// which itself fires on `load-{$page_suffix}` in `add_wp_admin_menu()` — so it
		// only fires on the Newsletter admin page; no need to re-check the page here.
		// The Tracks transport is required on both surfaces — `analytics.initialize`
		// only queues events into `window._tkq`; without `jp-tracks` loaded, no
		// pixel.gif requests fire and the queue grows forever.
		wp_enqueue_script( 'jp-tracks', '//stats.wp.com/w.js', array(), gmdate( 'YW' ), true );
		wp_add_inline_script(
			'jp-tracks',
			sprintf(
				'window.jpTracksContext = window.jpTracksContext || {}; window.jpTracksContext.blog_id = %s;',
				absint( Connection_Manager::get_site_id( true ) )
			),
			'before'
		);

		if ( self::is_modernized() ) {
			// The i18n loader is registered on every admin page by jetpack-assets but
			// only enqueued when depended on; the esbuild bundles don't pull it in.
			// Enqueue it so the wp-build dashboard's init module can download its JS
			// translation catalogs.
			if ( wp_script_is( 'wp-jp-i18n-loader', 'registered' ) ) {
				wp_enqueue_script( 'wp-jp-i18n-loader' );
			}

			// wp-build manages the rest of its enqueue pipeline. The legacy
			// newsletter script and JetpackScriptData are intentionally skipped
			// for the wp-build dashboard.
			return;
		}

		// The legacy bundle imports `@wordpress/ui`, which reaches
		// `@wordpress/theme` and so lists `wp-theme` in its generated asset file.
		// Core does not register that handle, and `load_wp_build()` — the only
		// other caller — runs on the modernized path alone. Without this,
		// WordPress silently drops the script over the unregistered dependency
		// and the page renders blank. Request only the handles this bundle needs:
		// `wp-theme` (Core never registers it), `wp-private-apis` (so the polyfill
		// can replace Core's incomplete allowlist on older WP) and `wp-rich-text`
		// (`@wordpress/ui` also reaches `@wordpress/dataviews`, whose dataform
		// controls unlock rich-text's `privateApis` at module scope; WP 6.9 exports
		// none, which throws "Cannot unlock an undefined object"). We leave out
		// `wp-notices` so the polyfill's force-replacement never touches it.
		if ( class_exists( \Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills::class ) ) {
			\Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills::register(
				'jetpack-newsletter',
				array( 'wp-theme', 'wp-private-apis', 'wp-rich-text' )
			);
		}

		Assets::register_script(
			'jetpack-newsletter',
			'../build/newsletter.js',
			__FILE__,
			array(
				'in_footer'    => true,
				'textdomain'   => 'jetpack-newsletter',
				'enqueue'      => true,
				'dependencies' => array( 'jetpack-script-data' ),
			)
		);
	}

	/**
	 * Get the subscriber management URL based on site type and filter settings.
	 *
	 * - If jetpack_wp_admin_subscriber_management_enabled filter is true: wp-admin subscribers page
	 * - If filter is false AND wpcom site: wordpress.com/subscribers/$domain
	 * - If filter is false AND Jetpack site: jetpack.com redirect URL
	 *
	 * @param bool   $wp_admin_enabled Whether wp-admin subscriber management is enabled.
	 * @param bool   $is_wpcom         Whether this is a WordPress.com site.
	 * @param string $site_suffix      The Calypso site suffix (home host, slashes as `::`).
	 * @param int    $blog_id          The blog ID.
	 * @return string The subscriber management URL.
	 */
	private function get_subscriber_management_url( $wp_admin_enabled, $is_wpcom, $site_suffix, $blog_id ) {
		// If wp-admin subscriber management is enabled, use the wp-admin page.
		if ( $wp_admin_enabled ) {
			return admin_url( 'admin.php?page=subscribers' );
		}

		// For wpcom sites, use the wordpress.com URL.
		if ( $is_wpcom ) {
			return 'https://wordpress.com/subscribers/' . $site_suffix;
		}

		// For Jetpack sites, use the jetpack.com redirect URL.
		$site_id = $blog_id ? (int) $blog_id : Connection_Manager::get_site_id( true );
		$args    = ( ! empty( $site_id ) )
			? array( 'site' => $site_id )
			: array();

		return Redirect::get_url(
			'jetpack-settings-jetpack-manage-subscribers',
			$args
		);
	}

	/**
	 * Render the newsletter settings page.
	 */
	public function render() {
		?>
		<div id="newsletter-settings-root"></div>
		<?php
	}

	/**
	 * Register a notice on the Reading settings page to clarify that the RSS
	 * excerpt setting does not control newsletter emails.
	 *
	 * @since 0.5.1
	 */
	public function add_reading_page_notice() {
		add_settings_field(
			'jetpack_newsletter_reading_notice',
			'',
			array( $this, 'render_reading_page_notice' ),
			'reading',
			'default'
		);
	}

	/**
	 * Render the clarifying notice on the Reading settings page.
	 *
	 * Uses JavaScript to relocate the notice next to the "For each post in a feed"
	 * (rss_use_excerpt) setting.
	 *
	 * @since 0.5.1
	 */
	public function render_reading_page_notice() {
		$newsletter_url = Urls::get_newsletter_settings_url();

		printf(
			'<p class="description" id="jetpack-newsletter-reading-notice">%s</p>',
			sprintf(
				wp_kses(
					/* translators: %s is a link to the Newsletter settings page. */
					__( 'To control what’s included in newsletter emails, visit your <a href="%s">Newsletter settings</a>.', 'jetpack-newsletter' ),
					array(
						'a' => array(
							'href' => array(),
						),
					)
				),
				esc_url( $newsletter_url )
			)
		);
		?>
		<script type="text/javascript">
			document.addEventListener( 'DOMContentLoaded', function() {
				var notice = document.getElementById( 'jetpack-newsletter-reading-notice' );
				var excerptInput = document.querySelector( 'input[name="rss_use_excerpt"]' );
				var excerptRow = excerptInput ? excerptInput.closest( 'tr' ) : null;

				if ( ! notice || ! excerptRow ) {
					return;
				}

				// Remember the original parent before moving the notice.
				var originalTable = notice.closest( 'table' );
				var excerptTable = excerptRow.closest( 'table' );

				// Move the notice into the rss_use_excerpt row's fieldset.
				excerptRow.querySelector( 'td' ).appendChild( notice );

				// Remove the now-empty original table (if it's different from the excerpt's table).
				if ( originalTable && originalTable !== excerptTable ) {
					originalTable.remove();
				}
			} );
		</script>
		<?php
	}

	/**
	 * Absolute path to the entry point generated by the WP build script.
	 *
	 * @return string
	 */
	private static function wp_build_index_path() {
		return self::$wp_build_index ?? dirname( __DIR__ ) . '/build/build.php';
	}

	/**
	 * Load the wp-build entry file and register its polyfills.
	 *
	 * Only called on `?page=jetpack-newsletter` admin requests when the
	 * modernization filter is enabled. Keeps wp-build off every other request.
	 *
	 * @return void
	 */
	private static function load_wp_build() {
		$build_index = self::wp_build_index_path();

		if ( ! file_exists( $build_index ) ) {
			return;
		}

		require_once $build_index;

		// wp-build registers standalone modules (e.g. the init module) on
		// wp_default_scripts, which has already fired by admin_menu. Register them
		// directly so the init module makes it into the import map.
		if ( function_exists( 'jetpack_newsletter_register_script_modules' ) ) {
			jetpack_newsletter_register_script_modules(); // @phan-suppress-current-line PhanUndeclaredFunction -- Checked with function_exists(); defined in the generated build/modules.php, which Phan excludes.
		}

		\Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills::register(
			'jetpack-newsletter',
			array_merge(
				\Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills::SCRIPT_HANDLES,
				\Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills::MODULE_IDS
			),
			null,
			array(
				array(
					'prefix' => 'jetpack_newsletter',
					'slug'   => 'jetpack-newsletter-dashboard',
				),
			)
		);
	}

	/**
	 * Load wp-build with the screen ID aliased across its generated enqueue check.
	 *
	 * @see WP_Build_Screen_Id::load_with_alias()
	 * @return void
	 */
	private static function load_wp_build_with_screen_alias() {
		// Fallback: an older wp-build-polyfills under the jetpack-autoloader may predate load_with_alias().
		if ( method_exists( \Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Screen_Id::class, 'load_with_alias' ) ) {
			\Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Screen_Id::load_with_alias(
				array( __CLASS__, 'alias_screen_id_for_wp_build' ),
				array( __CLASS__, 'restore_screen_id_after_wp_build' ),
				function () {
					self::load_wp_build();
				}
			);
			return;
		}

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'alias_screen_id_for_wp_build' ) );
		self::load_wp_build();
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'restore_screen_id_after_wp_build' ) );
	}

	/**
	 * Alias the current screen ID to satisfy wp-build's auto-generated enqueue check.
	 *
	 * Wp-build's `<page>-wp-admin` enqueue callback enqueues only when the screen ID
	 * matches the wp-build page slug (`jetpack-newsletter-dashboard`). Our wp-admin
	 * menu slug stays `jetpack-newsletter`, so we mutate the screen object in place
	 * to make the check pass without changing the user-facing URL.
	 *
	 * Hooked only when modernization is on AND we're on the Newsletter admin page,
	 * so this never affects any other request.
	 *
	 * @since 0.16.0 Takes no argument; hooked on `admin_enqueue_scripts`.
	 *
	 * @return void
	 */
	public static function alias_screen_id_for_wp_build() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		self::$wp_build_original_screen_id = $screen->id;
		$screen->id                        = 'jetpack-newsletter-dashboard';
	}

	/**
	 * Undo alias_screen_id_for_wp_build(), so code after the generated check sees the real screen ID.
	 *
	 * @since 0.16.0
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
	 * Returns true when the wp-build modernization filter is enabled.
	 *
	 * The modernized Newsletter dashboard, wp-admin subscriber management, and the
	 * retired Calypso Subscribers submenu now default on for every site. Hosts (and
	 * a11ns who want the legacy view back) can still force the legacy experience with
	 * `add_filter( self::MODERNIZATION_FILTER, '__return_false' );`.
	 *
	 * @return bool
	 */
	private static function is_modernized() {
		return (bool) apply_filters( self::MODERNIZATION_FILTER, true );
	}

	/**
	 * Returns true when subscribers are managed in wp-admin rather than on WordPress.com or Jetpack Cloud.
	 *
	 * @return bool
	 */
	private static function is_wp_admin_subscriber_management_enabled() {
		/** This filter is documented in projects/plugins/jetpack/modules/subscriptions.php */
		return (bool) apply_filters( 'jetpack_wp_admin_subscriber_management_enabled', true );
	}

	/**
	 * Publish the Subscribers tab URL so other dashboards can link to it.
	 *
	 * @since 0.17.0
	 *
	 * @param array $data The existing script data.
	 * @return array The script data, with `newsletter.subscribersUrl` set to null when the current user cannot open the tab.
	 */
	public static function add_subscribers_url_script_data( $data ) {
		$data['newsletter']['subscribersUrl'] = self::is_subscribers_tab_available() ? Urls::get_subscribers_url() : null;

		return $data;
	}

	/**
	 * Whether the current user can open the Subscribers tab of the Newsletter page.
	 *
	 * Reads the admin menu, so it returns false until `admin_menu` has run.
	 *
	 * @return bool
	 */
	private static function is_subscribers_tab_available() {
		// The legacy page and a host that manages subscribers elsewhere both leave the page Settings-only.
		if ( ! self::is_modernized() || ! self::is_wp_admin_subscriber_management_enabled() ) {
			return false;
		}

		// Registration applies the page's own gates: a connected site, the subscriptions module, and `manage_options`.
		return function_exists( 'menu_page_url' ) && '' !== menu_page_url( self::ADMIN_PAGE_SLUG, false );
	}

	/**
	 * Returns true when the current request targets the Newsletter admin page.
	 *
	 * Used to scope wp-build loading to the one page that needs it. The
	 * `$_GET['page']` value is populated by wp-admin/admin.php before any of
	 * our hooks fire, so this check is reliable from `init_hooks()` onwards.
	 *
	 * @return bool
	 */
	private static function is_newsletter_admin_request() {
		if ( ! is_admin() || ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		return sanitize_text_field( wp_unslash( $_GET['page'] ) ) === self::ADMIN_PAGE_SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}
