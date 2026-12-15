<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @since      1.0.0
 * @package    automattic/jetpack-boost
 */

namespace Automattic\Jetpack_Boost\Admin;

use Automattic\Jetpack\Admin_UI\Admin_Menu;
use Automattic\Jetpack\Admin_UI\Admin_Shell;
use Automattic\Jetpack\Assets;
use Automattic\Jetpack\Boost_Speed_Score\Speed_Score;
use Automattic\Jetpack\My_Jetpack\Initializer as My_Jetpack_Initializer;
use Automattic\Jetpack\WP_Build_Polyfills\WP_Build_Polyfills;
use Automattic\Jetpack\WP_JS_Data_Sync\Data_Sync;
use Automattic\Jetpack_Boost\Data_Sync\Getting_Started_Entry;
use Automattic\Jetpack_Boost\Lib\Analytics;
use Automattic\Jetpack_Boost\Lib\Debug;
use Automattic\Jetpack_Boost\Lib\Environment_Change_Detector;
use Automattic\Jetpack_Boost\Lib\Premium_Features;
use Automattic\Jetpack_Boost\Modules\Modules_Setup;

class Admin {
	/**
	 * Menu slug.
	 */
	const MENU_SLUG = 'jetpack-boost';

	/**
	 * Whether this request loaded the dashboard build.
	 *
	 * @var bool
	 */
	private $dashboard_build_loaded = false;

	/**
	 * The screen ID alias_screen_id_for_wp_build() replaced, until it is restored.
	 *
	 * @var string|null
	 */
	private $wp_build_original_screen_id = null;

	public function init( Modules_Setup $modules ) {
		Environment_Change_Detector::init();

		// Initiate speed scores.
		new Speed_Score( $modules->get_ready_active_optimization_modules(), 'boost-plugin' );

		add_action( 'init', array( new Analytics(), 'init' ) );
		add_filter( 'plugin_action_links_' . JETPACK_BOOST_PLUGIN_BASE, array( $this, 'plugin_page_settings_link' ) );
		add_action( 'admin_menu', array( $this, 'handle_admin_menu' ), 1 ); // Akismet uses 4, so we use 1 to ensure both menus are added when only they exist.
		if ( class_exists( Admin_Shell::class ) ) {
			add_filter( 'jetpack_admin_shell_members', array( $this, 'add_admin_shell_member' ) );
		}
	}

	/**
	 * Register Boost with the admin shell, which switches between Jetpack dashboards without a page load.
	 *
	 * @since 4.9.0
	 *
	 * @param array $members Shell members keyed by admin page slug.
	 * @return array
	 */
	public function add_admin_shell_member( $members ) {
		if ( ! file_exists( self::build_file() ) ) {
			return $members;
		}

		$members[ JETPACK_BOOST_SLUG ] = array(
			'build_prefix' => 'jetpack_boost',
			'build_page'   => 'jetpack-boost-dashboard',
			'init_modules' => array( '@jetpack-boost/init' ),
			'title'        => 'Boost', // "Boost" is a product name, do not translate.
			'capability'   => 'manage_options',
			// The webpack bundle renders the dashboard's content into the wp-build page; it carries the Boost and DataSync data.
			// My Jetpack's header controls script fills the account control in Boost's header.
			'handles'      => array( 'jetpack-boost-admin', 'my-jetpack-header-controls', 'wp-jp-i18n-loader' ),
			'load'         => array( $this, 'load_as_admin_shell_guest' ),
		);
		// The Getting Started screen, which a bare menu link opens until it's done, has no page header.
		$members[ JETPACK_BOOST_SLUG ]['header'] = ( new Getting_Started_Entry() )->get() ? false : array(
			'title'    => 'Boost',
			'subtitle' => __( 'Improve your site speed and performance.', 'jetpack-boost' ),
		);
		return $members;
	}

	/**
	 * Ready Boost's routes and page data while another dashboard's page is open, without the screen ID alias.
	 *
	 * Leaves admin_init()'s fuller check of the premium features and its Cloud CSS activation to Boost's own page load.
	 * Here, refresh_premium_features() clears the cached features only when My Jetpack reports different ones.
	 *
	 * @since 4.9.0
	 *
	 * @return void
	 */
	public function load_as_admin_shell_guest() {
		$build_file = self::build_file();
		require_once $build_file;
		if ( ! function_exists( 'jetpack_boost_register_script_modules' ) ) {
			return;
		}
		$this->register_wp_build();

		// On the host page the shell removes these again; the guest endpoint, which a menu hover also requests, runs them.
		add_action( 'admin_enqueue_scripts', array( $this, 'refresh_premium_features' ), 1 );
		$this->add_enqueue_hooks();
		// Boost's own page attaches the DataSync state when it renders the page body, which the guest endpoint doesn't print.
		Data_Sync::get_instance( JETPACK_BOOST_DATASYNC_NAMESPACE )->attach_to_plugin( 'jetpack-boost-admin', 'admin_enqueue_scripts' );
	}

	public function handle_admin_menu() {
		$this->maybe_load_wp_build();

		/**
		 * Filters the number of problems shown in the Boost sidebar menu
		 *
		 * @param int $count the number of problems shown.
		 *
		 * @since   1.0.0
		 */
		// Only report the count to users who can actually reach the Boost menu
		// (added below with the 'manage_options' cap). Otherwise the central
		// menu-badges total would include problems the current user can't see.
		if ( current_user_can( 'manage_options' ) ) {
			$total_problems = apply_filters( 'jetpack_boost_total_problem_count', 0 );
			\Automattic\Jetpack\Menu_Badges\Menu_Badges::init(); // idempotent; wires the renderer.
			\Automattic\Jetpack\Menu_Badges\Notification_Counts::register(
				'jetpack-boost',
				array(
					'menu_slug' => JETPACK_BOOST_SLUG,
					'count'     => (int) $total_problems,
					'type'      => 'count',
				)
			);
		}

		$page_suffix = Admin_Menu::add_menu(
			__( 'Jetpack Boost - Settings', 'jetpack-boost' ),
			'Boost', // "Boost" is a product name, do not translate.
			'manage_options',
			JETPACK_BOOST_SLUG,
			$this->dashboard_build_loaded ? 'jetpack_boost_jetpack_boost_dashboard_wp_admin_render_page' : array( $this, 'render_missing_build_notice' ),
			null,
			array(
				'product' => 'boost',
				'key'     => 'jetpack-boost',
			)
		);
		add_action( 'load-' . $page_suffix, array( $this, 'admin_init' ) );
	}

	/**
	 * Load the dashboard build on Boost's admin page.
	 */
	private function maybe_load_wp_build() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( JETPACK_BOOST_SLUG !== $page || ! is_admin() || ! $this->dashboard_build_is_available() ) {
			return;
		}

		$this->register_wp_build();
	}

	/**
	 * Register the polyfills and script modules of the generated build, once it is loaded.
	 */
	private function register_wp_build() {
		WP_Build_Polyfills::register(
			'jetpack-boost',
			array_merge( WP_Build_Polyfills::SCRIPT_HANDLES, WP_Build_Polyfills::MODULE_IDS ),
			null,
			array(
				array(
					'prefix' => 'jetpack_boost',
					'slug'   => 'jetpack-boost-dashboard',
				),
			)
		);

		// wp_default_scripts has already fired by admin_menu, so register the init module now.
		jetpack_boost_register_script_modules(); // @phan-suppress-current-line PhanUndeclaredFunction -- Defined by the generated build; callers check it exists.
		$this->dashboard_build_loaded = true;
	}

	/**
	 * Path to the generated build's entry file.
	 *
	 * @return string
	 */
	private static function build_file() {
		return JETPACK_BOOST_DIR_PATH . '/build/build.php';
	}

	/**
	 * Load the generated dashboard, if its build is present.
	 *
	 * @return bool Whether the generated dashboard is available.
	 */
	private function dashboard_build_is_available() {
		$build_file = self::build_file();
		if ( ! file_exists( $build_file ) ) {
			Debug::log( 'Dashboard build is missing; showing the missing-build notice.' );
			return false;
		}

		// Hooked around the require, so only the generated enqueue callback, with its init action and REST preloading, sees the alias.
		add_action( 'admin_enqueue_scripts', array( $this, 'alias_screen_id_for_wp_build' ) );
		require_once $build_file;
		add_action( 'admin_enqueue_scripts', array( $this, 'restore_screen_id_after_wp_build' ) );

		if ( function_exists( 'jetpack_boost_register_script_modules' )
			&& function_exists( 'jetpack_boost_jetpack_boost_dashboard_wp_admin_render_page' ) ) {
			return true;
		}

		remove_action( 'admin_enqueue_scripts', array( $this, 'alias_screen_id_for_wp_build' ) );
		remove_action( 'admin_enqueue_scripts', array( $this, 'restore_screen_id_after_wp_build' ) );
		return false;
	}

	/**
	 * Match wp-build's enqueue screen without changing the Boost menu URL.
	 *
	 * @since 4.7.1
	 * @since 4.8.0 Reads the current screen itself and records the ID it replaces.
	 */
	public function alias_screen_id_for_wp_build() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$this->wp_build_original_screen_id = $screen->id;
		$screen->id                        = 'jetpack-boost-dashboard';
	}

	/**
	 * Undo alias_screen_id_for_wp_build(), since JITM builds its message path from the screen ID.
	 *
	 * @since 4.8.0
	 */
	public function restore_screen_id_after_wp_build() {
		$screen = get_current_screen();
		if ( ! $screen || null === $this->wp_build_original_screen_id ) {
			return;
		}

		$screen->id                        = $this->wp_build_original_screen_id;
		$this->wp_build_original_screen_id = null;
	}

	/**
	 * Enqueue scripts and styles for the admin page.
	 */
	public function admin_init() {
		// Refetch the premium features unless the site features this page loads anyway still match them.
		$cache_confirmed = Premium_Features::is_cache_confirmed();
		if ( ! $cache_confirmed ) {
			Premium_Features::clear_cache();
		}
		if ( current_user_can( 'manage_options' ) ) {
			$already_activated = get_option( Premium_Features::CLOUD_CSS_ACTIVATED_OPTION );
			Premium_Features::enable_cloud_css_after_upgrade( $cache_confirmed );
			if ( $this->dashboard_build_loaded && ! $already_activated && get_option( Premium_Features::CLOUD_CSS_ACTIVATED_OPTION ) ) {
				jetpack_boost_ds_set( 'cloud_css_upgrade_notice', true );
			}
		}

		$this->add_enqueue_hooks();
	}

	/**
	 * Clear the cached premium features when My Jetpack reports different ones, so a site that just bought a plan opens Boost on its dashboard, not Getting Started.
	 *
	 * Unlike admin_init(), keeps the cache when the site isn't connected or My Jetpack gives no answer, so a failed lookup on a menu hover doesn't clear a paid site's cache.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public function refresh_premium_features() {
		if ( Premium_Features::is_cache_contradicted() ) {
			Premium_Features::clear_cache();
		}
	}

	/**
	 * Hook the dashboard's scripts, on Boost's own page and in the admin shell's guest endpoint.
	 */
	private function add_enqueue_hooks() {
		add_action( 'admin_enqueue_scripts', array( My_Jetpack_Initializer::class, 'enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {
		/**
		 * Filters the internal path to the distributed assets used by the plugin
		 *
		 * @param string $path the path to the assets
		 */
		$internal_path = apply_filters( 'jetpack_boost_asset_internal_path', 'app/assets/dist/' );

		$admin_js_handle = 'jetpack-boost-admin';

		$admin_js_dependencies = array(
			'wp-i18n',
			'wp-components',
			'my_jetpack_main_app',
		);

		Assets::register_script(
			$admin_js_handle,
			$internal_path . 'jetpack-boost.js',
			JETPACK_BOOST_PATH,
			array(
				'dependencies' => $admin_js_dependencies,
				'in_footer'    => true,
				'textdomain'   => 'jetpack-boost',
				'css_path'     => $internal_path . 'jetpack-boost.css',
			)
		);

		wp_localize_script(
			$admin_js_handle,
			'Jetpack_Boost',
			( new Config() )->constants()
		);

		Assets::enqueue_script( $admin_js_handle );

		if ( $this->dashboard_build_loaded ) {
			$this->localize_api_settings( $admin_js_handle );
			$i18n_loader_registered = wp_script_is( 'wp-jp-i18n-loader', 'registered' );
			if ( $i18n_loader_registered ) {
				wp_enqueue_script( 'wp-jp-i18n-loader' );
			}

			// The webpack handle carries Boost constants and DataSync bootstrap needed before modules run.
			$prerequisites = wp_scripts()->query( 'jetpack-boost-dashboard-wp-admin-prerequisites', 'registered' );
			if ( $prerequisites ) {
				$prerequisites->deps[] = $admin_js_handle;
				if ( $i18n_loader_registered ) {
					$prerequisites->deps[] = 'wp-jp-i18n-loader';
				}
			} elseif ( ! wp_doing_ajax() ) {
				// The admin shell's guest endpoint has no prerequisites handle: the shell runs the bundle before it boots the page.
				Debug::log( 'Modern dashboard prerequisites are not registered; bootstrap dependencies could not be attached.' );
			}
		}
	}

	/**
	 * Get settings link.
	 *
	 * @param array $links the array of links.
	 */
	public function plugin_page_settings_link( $links ) {
		$settings_link = '<a href="' . admin_url( 'admin.php?page=jetpack-boost' ) . '">' . esc_html__( 'Settings', 'jetpack-boost' ) . '</a>';
		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Localize the REST API settings for a script.
	 *
	 * @param string $handle Script handle.
	 */
	private function localize_api_settings( $handle ) {
		wp_localize_script(
			$handle,
			'wpApiSettings',
			array(
				'root'  => esc_url_raw( rest_url() ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Explain why the page is empty when the dashboard build is missing or incomplete.
	 */
	public function render_missing_build_notice() {
		?>
		<div class="wrap">
			<div class="notice notice-error">
				<p><?php esc_html_e( 'Jetpack Boost could not load its dashboard because some plugin files are missing. Reinstall Jetpack Boost to fix this.', 'jetpack-boost' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Whether the modern dashboard is enabled. It always is, now that the legacy dashboard is gone.
	 *
	 * @deprecated 4.10.0
	 *
	 * @return bool Always true.
	 */
	public static function is_modernization_enabled() {
		_deprecated_function( __METHOD__, 'jetpack-boost-4.10.0' );
		return true;
	}

	/**
	 * Render the page body the legacy dashboard used to mount into.
	 *
	 * @deprecated 4.10.0 Renders the missing-build notice, since the legacy dashboard is gone.
	 */
	public function render_settings() {
		_deprecated_function( __METHOD__, 'jetpack-boost-4.10.0' );
		$this->render_missing_build_notice();
	}
}
