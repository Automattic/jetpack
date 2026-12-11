<?php
/**
 * Tests for Help_Center::get_help_center_data().
 *
 * @package automattic/jetpack-help-center
 */

use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Help_Center\Help_Center;
use Automattic\Jetpack\Help_Center\WP_REST_Help_Center_Support_Activity;
use Automattic\Jetpack\Help_Center\Wpcom_Request_Client;
use Automattic\Jetpack\Status\Cache as Status_Cache;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Class Help_Center_Data_Test
 */
class Help_Center_Data_Test extends \WorDBless\BaseTestCase {

	/**
	 * @var int
	 */
	private $user_id;

	/**
	 * @var Help_Center
	 */
	private $help_center;

	/**
	 * Filters added by a single test, removed in tear_down.
	 *
	 * @var array<array{0: string, 1: callable}>
	 */
	private $temporary_filters = array();

	public function set_up() {
		parent::set_up();

		$this->user_id = wp_insert_user(
			array(
				'user_login'   => 'help_center_user',
				'user_pass'    => 'password',
				'user_email'   => 'help_center_user@example.com',
				'display_name' => 'Help Center User',
				'role'         => 'administrator',
			)
		);
		wp_set_current_user( $this->user_id );

		$this->help_center = new Help_Center();
	}

	public function tear_down() {
		foreach ( $this->temporary_filters as list( $hook, $callback ) ) {
			remove_filter( $hook, $callback );
		}
		$this->temporary_filters = array();
		Feature_Flags::reset();
		Status_Cache::clear();

		delete_transient( $this->get_help_label_cache_key() );

		// The Help_Center constructor registers hooks against $this. Without this,
		// each test would leak duplicate callbacks into later tests in the session.
		self::remove_help_center_hooks( $this->help_center );

		// test_get_instance_returns_singleton_after_init may have populated the
		// class-static singleton via init(); reset it so later tests start clean.
		$singleton = Help_Center::get_instance();
		if ( $singleton !== null ) {
			self::remove_help_center_hooks( $singleton );
			$property = new \ReflectionProperty( Help_Center::class, 'instance' );
			if ( PHP_VERSION_ID < 80100 ) {
				$property->setAccessible( true );
			}
			$property->setValue( null, null );
		}

		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * @param string   $hook     Filter name.
	 * @param callable $callback Filter callback.
	 */
	private function add_temporary_filter( string $hook, $callback ): void {
		add_filter( $hook, $callback );
		$this->temporary_filters[] = array( $hook, $callback );
	}

	/**
	 * @param string $variation Variation the experiment should report.
	 */
	private function force_label_variation( string $variation ): void {
		$this->add_temporary_filter(
			'wpcom_help_center_get_help_label_variation',
			static function () use ( $variation ) {
				return $variation;
			}
		);
	}

	private static function remove_help_center_hooks( Help_Center $instance ): void {
		remove_action( 'rest_api_init', array( $instance, 'register_rest_api' ) );
		remove_filter( 'calypso_preferences_update', array( $instance, 'calypso_preferences_update' ) );
		remove_action( 'admin_enqueue_scripts', array( $instance, 'enqueue_wp_admin_scripts' ), 100 );
		remove_action( 'wp_enqueue_scripts', array( $instance, 'enqueue_wp_admin_scripts' ), 100 );
		remove_action( 'next_admin_init', array( $instance, 'enqueue_wp_admin_scripts' ), 1000 );
		remove_filter( 'in_admin_header', array( $instance, 'jetpack_remove_core_help_tab' ) );
		remove_action( 'admin_bar_menu', array( $instance, 'add_admin_bar_node' ), 12 );
	}

	public function test_payload_has_stable_top_level_keys() {
		// Adding a field is a deliberate change — frontend consumers depend on this shape.
		$this->assertSame(
			array(
				'isProxied',
				'isSU',
				'isSSP',
				'sectionName',
				'isCommerceGarden',
				'currentUser',
				'site',
				'locale',
			),
			array_keys( $this->help_center->get_help_center_data( 'wp-admin' ) )
		);
	}

	public function test_current_user_block_reflects_logged_in_user() {
		$current_user = $this->help_center->get_help_center_data( 'wp-admin' )['currentUser'];

		$this->assertSame( $this->user_id, $current_user['ID'] );
		$this->assertSame( 'help_center_user', $current_user['username'] );
		$this->assertSame( 'Help Center User', $current_user['display_name'] );
		$this->assertSame( 'help_center_user@example.com', $current_user['email'] );
	}

	/**
	 * @dataProvider variant_section_name_provider
	 */
	#[DataProvider( 'variant_section_name_provider' )]
	public function test_variant_drives_section_name_default( string $variant, string $expected ) {
		$this->assertSame(
			$expected,
			$this->help_center->get_help_center_data( $variant )['sectionName']
		);
	}

	public static function variant_section_name_provider(): array {
		return array(
			'wp-admin'   => array( 'wp-admin', 'wp-admin' ),
			'gutenberg'  => array( 'gutenberg', 'gutenberg' ),
			'customizer' => array( 'customizer', 'customizer' ),
			'ciab-admin' => array( 'ciab-admin', 'ciab-admin' ),
			'logged-out' => array( 'logged-out', 'logged-out' ),
		);
	}

	public function test_default_variant_is_wp_admin() {
		$this->assertSame( 'wp-admin', $this->help_center->get_help_center_data()['sectionName'] );
	}

	public function test_overrides_shallow_merge_top_level_and_replace_subarrays() {
		$data = $this->help_center->get_help_center_data(
			'wp-admin',
			array(
				'sectionName' => 'landpack',
				'currentUser' => array( 'ID' => 0 ),
			)
		);

		$this->assertSame( 'landpack', $data['sectionName'], 'top-level override replaces' );
		$this->assertSame( array( 'ID' => 0 ), $data['currentUser'], 'sub-array override replaces wholesale (no deep merge)' );
		$this->assertSame( 'en', $data['locale'], 'untouched fields keep computed values' );
	}

	public function test_get_instance_returns_singleton_after_init() {
		Help_Center::init();
		$this->assertInstanceOf( Help_Center::class, Help_Center::get_instance() );
	}

	public function test_init_includes_configured_bot_slugs_in_payload() {
		$help_center = Help_Center::init( null, 'new-interactions-bot', 'new-logged-out-interactions-bot' );
		$data        = $help_center->get_help_center_data();

		$this->assertSame( 'new-interactions-bot', $data['newInteractionsBotSlug'] );
		$this->assertSame( 'new-logged-out-interactions-bot', $data['newLoggedOutInteractionsBotSlug'] );
	}

	public function test_init_omits_unset_bot_slugs_from_payload() {
		$help_center = Help_Center::init();
		$data        = $help_center->get_help_center_data();

		$this->assertArrayNotHasKey( 'newInteractionsBotSlug', $data );
		$this->assertArrayNotHasKey( 'newLoggedOutInteractionsBotSlug', $data );
	}

	public function test_init_omits_unset_logged_out_bot_slug_from_payload() {
		$help_center = Help_Center::init( null, 'new-interactions-bot' );
		$data        = $help_center->get_help_center_data();

		$this->assertSame( 'new-interactions-bot', $data['newInteractionsBotSlug'] );
		$this->assertArrayNotHasKey( 'newLoggedOutInteractionsBotSlug', $data );
	}

	public function test_admin_bar_help_node_is_a_link_so_the_keyboard_can_reach_it() {
		$node = $this->render_help_center_admin_bar_node();

		// Without an href WordPress renders an `ab-empty-item` div, which is not focusable.
		$this->assertNotEmpty( $node->href );
	}

	public function test_admin_bar_help_node_is_registered_without_a_script_enqueue() {
		$node = $this->render_help_center_admin_bar_node();

		$this->assertNotNull( $node );
		$this->assertFalse( wp_script_is( 'help-center', 'enqueued' ) );
		// The client contract Calypso renders the entry point from.
		$this->assertArrayHasKey( 'menu_title', $node->meta );
		$this->assertSame( 'help', $node->meta['icon'] );
	}

	public function test_help_center_data_carries_the_entry_label_for_the_treatment() {
		$this->force_label_variation( 'treatment' );

		$data = $this->help_center->get_help_center_data( 'gutenberg' );

		$this->assertSame( 'Get Help', $data['entryLabel'] );
		$this->assertSame(
			array( Help_Center::GET_HELP_EXPERIMENT => Help_Center::GET_HELP_VARIATION ),
			$data['experimentVariations']
		);
	}

	public function test_an_unresolved_assignment_is_not_cached_as_the_control() {
		$help_center = $this->help_center_with_assignment_response( new \WP_Error( 'http_request_failed', 'timeout' ) );

		$data = $help_center->get_help_center_data( 'gutenberg' );

		$this->assertArrayNotHasKey( 'entryLabel', $data );
		// Caching the failure would keep the user out of the experiment for an hour.
		$this->assertFalse( get_transient( $this->get_help_label_cache_key() ) );

		self::remove_help_center_hooks( $help_center );
	}

	public function test_a_resolved_assignment_is_cached() {
		$help_center = $this->help_center_with_assignment_response(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode(
					array( 'variations' => array( Help_Center::GET_HELP_EXPERIMENT => Help_Center::GET_HELP_VARIATION ) ),
					JSON_UNESCAPED_SLASHES
				),
			)
		);

		$data = $help_center->get_help_center_data( 'gutenberg' );

		$this->assertSame( 'Get Help', $data['entryLabel'] );
		$this->assertSame( '1', (string) get_transient( $this->get_help_label_cache_key() ) );

		self::remove_help_center_hooks( $help_center );
	}

	/**
	 * @return string
	 */
	private function get_help_label_cache_key(): string {
		return 'help-center-get-help-label-' . $this->user_id . '-' . Help_Center::GET_HELP_EXPERIMENT;
	}

	/**
	 * A Help Center whose ExPlat assignment request returns the given response.
	 *
	 * @param mixed $response What the request client returns.
	 * @return Help_Center
	 */
	private function help_center_with_assignment_response( $response ): Help_Center {
		$client = new class( $response ) implements Wpcom_Request_Client {
			/**
			 * @var mixed
			 */
			private $response;

			/**
			 * @param mixed $response What request() returns.
			 */
			public function __construct( $response ) {
				$this->response = $response;
			}

			public function is_user_connected() {
				return true;
			}

			// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter, VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The stub answers every request the same way.
			public function request(
				$path,
				$version = '2',
				$args = array(),
				$body = null,
				$base_api_path = 'wpcom'
			) {
				return $this->response;
			}
			// phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter, VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		};

		return new Help_Center( $client );
	}

	public function test_help_center_data_omits_the_experiment_variation_for_the_control() {
		$this->force_label_variation( 'control' );

		$data = $this->help_center->get_help_center_data( 'gutenberg' );

		$this->assertArrayNotHasKey( 'entryLabel', $data );
		$this->assertArrayNotHasKey( 'experimentVariations', $data );
	}

	public function test_admin_bar_help_node_is_absent_for_logged_out_users() {
		wp_set_current_user( 0 );

		$this->assertNull( $this->render_help_center_admin_bar_node() );
	}

	public function test_admin_bar_help_node_is_icon_only_by_default() {
		$node = $this->render_help_center_admin_bar_node();

		$this->assertNotNull( $node );
		$this->assertStringNotContainsString( 'help-center-entry-label', $node->title );
		$this->assertSame( '', $node->meta['menu_title'] );
		$this->assertSame( 'Help Center', $node->meta['title'] );
		$this->assertStringNotContainsString( 'has-help-entry-label', $node->meta['class'] );
	}

	public function test_admin_bar_help_node_shows_the_label_for_the_treatment() {
		$this->force_label_variation( 'treatment' );

		$node = $this->render_help_center_admin_bar_node();

		$this->assertStringContainsString(
			'<span class="help-center-entry-label" aria-hidden="true"><span>Get Help</span></span>',
			$node->title
		);
		$this->assertSame( 'Get Help', $node->meta['menu_title'] );
		$this->assertStringContainsString( 'has-help-entry-label', $node->meta['class'] );
		$this->assertSame( 'Get Help', $node->meta['title'] );
	}

	/**
	 * Runs the admin bar as a wp-admin request — no script enqueue — and returns the Help Center node.
	 *
	 * @return object|null
	 */
	private function render_help_center_admin_bar_node() {
		require_once ABSPATH . 'wp-includes/class-wp-admin-bar.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';

		try {
			set_current_screen( 'dashboard' );

			// Not initialize()d: that looks up the user's blogs, which the node does not need.
			$wp_admin_bar = new \WP_Admin_Bar();
			do_action_ref_array( 'admin_bar_menu', array( &$wp_admin_bar ) );

			return $wp_admin_bar->get_node( 'help-center' );
		} finally {
			$GLOBALS['current_screen'] = null;
		}
	}

	/**
	 * Makes the site a WoA site with the flag that runs the Help Center on WordPress.com turned on.
	 */
	private function enable_embed(): void {
		Status_Cache::set( 'is_woa_site', true );
		$this->add_temporary_filter( 'jetpack_feature_flag_enabled_' . Help_Center::EMBED_FLAG, '__return_true' );
	}

	public function test_init_registers_the_embed_flag_off_by_default_on_woa_sites() {
		Status_Cache::set( 'is_woa_site', true );
		Help_Center::init();

		$this->assertArrayHasKey( Help_Center::EMBED_FLAG, Feature_Flags::all() );
		$this->assertFalse( Help_Center::get_instance()->uses_embed() );
	}

	public function test_embed_flag_does_nothing_off_woa_sites() {
		$this->add_temporary_filter( 'jetpack_feature_flag_enabled_' . Help_Center::EMBED_FLAG, '__return_true' );
		Help_Center::init();

		$this->assertArrayNotHasKey( Help_Center::EMBED_FLAG, Feature_Flags::all() );
		$this->assertFalse( Help_Center::get_instance()->uses_embed() );
		$this->assertSame( 'https://wordpress.com/help?help-center=home', $this->render_help_center_admin_bar_node()->href );
	}

	public function test_admin_bar_help_node_links_to_the_help_page_by_default() {
		$this->assertSame( 'https://wordpress.com/help?help-center=home', $this->render_help_center_admin_bar_node()->href );
	}

	public function test_admin_bar_help_node_links_to_the_help_center_window_with_the_flag() {
		$this->enable_embed();

		$this->assertSame(
			'https://wordpress.com/help?popup&siteId=' . get_current_blog_id(),
			$this->render_help_center_admin_bar_node()->href
		);
	}

	public function test_embed_flag_loads_the_light_bundle_with_its_config() {
		$this->enable_embed();
		$this->add_temporary_filter(
			'jetpack_help_center_embed_url',
			static function () {
				return 'https://example.org/help';
			}
		);
		set_transient(
			'help-center-asset-wp-admin-embed.asset.json',
			array(
				'dependencies' => array(),
				'version'      => 'test-version',
			),
			HOUR_IN_SECONDS
		);

		try {
			set_current_screen( 'dashboard' );
			$this->help_center->enqueue_wp_admin_scripts();

			// The in-place app must not load: WordPress.com runs the only Help Center.
			$this->assertStringContainsString(
				'help-center-wp-admin-embed.min.js',
				wp_scripts()->registered['help-center']->src
			);
			$this->assertFalse( $this->help_center->opens_help_center_in_place() );

			$inline  = implode( '', (array) wp_scripts()->get_data( 'help-center', 'before' ) );
			$site_id = get_current_blog_id();
			$this->assertStringContainsString(
				'window.helpCenterEmbed = {"url":"https://example.org/help",'
				. '"fallbackUrl":"https://example.org/help?popup\u0026siteId=' . $site_id . '",'
				. '"siteId":' . $site_id . ',"sectionName":"wp-admin",',
				$inline
			);
			$this->assertStringNotContainsString( 'helpCenterData', $inline );
		} finally {
			$GLOBALS['current_screen'] = null;
			delete_transient( 'help-center-asset-wp-admin-embed.asset.json' );
			wp_dequeue_script( 'help-center' );
			wp_deregister_script( 'help-center' );
			wp_dequeue_style( 'help-center-wp-admin-embed-style' );
			wp_deregister_style( 'help-center-wp-admin-embed-style' );
		}
	}

	public function test_consumer_can_load_logged_out_bundle_on_frontend() {
		wp_set_current_user( 0 );
		set_transient(
			'help-center-asset-logged-out.asset.json',
			array(
				'dependencies' => array(),
				'version'      => 'test-version',
			),
			HOUR_IN_SECONDS
		);

		$should_load = static function () {
			return true;
		};
		add_filter( 'jetpack_help_center_should_load_logged_out', $should_load );

		try {
			$this->help_center->enqueue_wp_admin_scripts();

			$this->assertTrue( wp_script_is( 'help-center', 'enqueued' ) );
			$this->assertStringContainsString(
				'help-center-logged-out.min.js',
				wp_scripts()->registered['help-center']->src
			);
			$this->assertTrue( wp_style_is( 'help-center-logged-out-style', 'enqueued' ) );
		} finally {
			remove_filter( 'jetpack_help_center_should_load_logged_out', $should_load );
			delete_transient( 'help-center-asset-logged-out.asset.json' );
			wp_dequeue_script( 'help-center' );
			wp_deregister_script( 'help-center' );
			wp_dequeue_style( 'help-center-logged-out-style' );
			wp_deregister_style( 'help-center-logged-out-style' );
		}
	}

	public function test_rest_proxy_routes_allow_logged_out_requests() {
		wp_set_current_user( 0 );
		$this->help_center->register_rest_api();

		$routes = rest_get_server()->get_routes( 'help-center' );
		$this->assertNotEmpty( $routes );

		foreach ( $routes as $route_handlers ) {
			foreach ( $route_handlers as $handler ) {
				if ( isset( $handler['permission_callback'] ) ) {
					$this->assertSame( '__return_true', $handler['permission_callback'] );
				}
			}
		}
	}

	public function test_init_uses_filtered_wpcom_request_client() {
		$wpcom_request_client = new class() implements Wpcom_Request_Client {
			public function is_user_connected() {
				return true;
			}

			public function request(
				$path,
				$version = '2',
				$args = array(),
				$body = null,
				$base_api_path = 'wpcom'
			) {
				return compact( 'path', 'version', 'args', 'body', 'base_api_path' );
			}
		};

		$filter = static function () use ( $wpcom_request_client ) {
			return $wpcom_request_client;
		};
		add_filter( 'jetpack_help_center_wpcom_request_client', $filter );

		$help_center = null;
		try {
			$help_center = Help_Center::init();
		} finally {
			remove_filter( 'jetpack_help_center_wpcom_request_client', $filter );
		}

		$this->assertInstanceOf( Help_Center::class, $help_center );
		$property = new \ReflectionProperty( Help_Center::class, 'wpcom_request_client' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$this->assertSame( $wpcom_request_client, $property->getValue( $help_center ) );
	}

	public function test_rest_controller_uses_injected_wpcom_request_client() {
		$wpcom_request_client = new class() implements Wpcom_Request_Client {
			/**
			 * Captured requests.
			 *
			 * @var array
			 */
			public $requests = array();

			public function is_user_connected() {
				return true;
			}

			public function request(
				$path,
				$version = '2',
				$args = array(),
				$body = null,
				$base_api_path = 'wpcom'
			) {
				$this->requests[] = compact( 'path', 'version', 'args', 'body', 'base_api_path' );
				return array( 'body' => '{"items":[]}' );
			}
		};

		$controller = new WP_REST_Help_Center_Support_Activity( $wpcom_request_client );
		$controller->get_support_activity();

		$this->assertSame(
			array(
				array(
					'path'          => '/support-activity',
					'version'       => '2',
					'args'          => array(),
					'body'          => null,
					'base_api_path' => 'wpcom',
				),
			),
			$wpcom_request_client->requests
		);
	}

	public function test_connection_status_uses_injected_wpcom_request_client() {
		$wpcom_request_client = new class() implements Wpcom_Request_Client {
			public function is_user_connected() {
				return true;
			}

			public function request(
				$path,
				$version = '2',
				$args = array(),
				$body = null,
				$base_api_path = 'wpcom'
			) {
				return compact( 'path', 'version', 'args', 'body', 'base_api_path' );
			}
		};
		$help_center          = new Help_Center( $wpcom_request_client );
		$is_jetpack_site      = static function () {
			return true;
		};

		add_filter( 'is_jetpack_site', $is_jetpack_site );
		try {
			$this->assertFalse( $help_center->is_jetpack_disconnected() );
		} finally {
			remove_filter( 'is_jetpack_site', $is_jetpack_site );
			self::remove_help_center_hooks( $help_center );
		}
	}
}
