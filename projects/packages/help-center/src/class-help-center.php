<?php
/**
 * Help center
 *
 * @package automattic/jetpack-help-center
 */

namespace Automattic\Jetpack\Help_Center;

use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Status\Host;

/**
 * Class Help_Center
 */
class Help_Center {
	/**
	 * The package version of the Help Center package.
	 *
	 * @var string
	 */
	const PACKAGE_VERSION = '0.5.0';

	/**
	 * ExPlat experiment behind the "Get Help" label and the chat-forward opening.
	 *
	 * @var string
	 */
	const GET_HELP_EXPERIMENT = 'calypso_help_center_get_help_chat_forward';

	/**
	 * Variation of GET_HELP_EXPERIMENT that gets both changes.
	 *
	 * @var string
	 */
	const GET_HELP_VARIATION = 'treatment';

	/**
	 * Feature flag that opens the Help Center in its own WordPress.com window instead of in place.
	 *
	 * @var string
	 */
	const POPUP_FLAG = 'help-center-popup';

	/**
	 * Window features of the Help Center's own window.
	 *
	 * @var string
	 */
	const POPUP_WINDOW_FEATURES = 'popup=yes,width=420,height=720';

	/**
	 * Name of the Help Center's own window, which is how a later click finds it again.
	 *
	 * @var string
	 */
	const POPUP_WINDOW_NAME = 'wpcom-help-center';

	/**
	 * Class instance.
	 *
	 * @var Help_Center|null
	 */
	private static $instance = null;

	/**
	 * WP.com request client.
	 *
	 * @var Wpcom_Request_Client
	 */
	private $wpcom_request_client;

	/**
	 * Bot slug for new interactions.
	 *
	 * @var string|null
	 */
	private $new_interactions_bot_slug;

	/**
	 * Bot slug for new logged-out interactions.
	 *
	 * @var string|null
	 */
	private $new_logged_out_interactions_bot_slug;

	/**
	 * Memoized result of should_show_get_help_label() for this request.
	 *
	 * @var bool|null
	 */
	private $show_get_help_label = null;

	/**
	 * Whether the current site is a support site.
	 *
	 * @var bool
	 */
	private $is_support_site = false;

	/**
	 * Whether the current site is a forum site.
	 *
	 * @var bool
	 */
	private $is_forum_site = false;

	/**
	 * The purchases of the current site.
	 *
	 * @var array
	 */
	private $purchases = array();

	/**
	 * Help_Center constructor.
	 *
	 * @param Wpcom_Request_Client|null $wpcom_request_client                 WP.com request client.
	 * @param string|null               $new_interactions_bot_slug            Bot slug for new interactions.
	 * @param string|null               $new_logged_out_interactions_bot_slug Bot slug for new logged-out interactions.
	 */
	public function __construct( ?Wpcom_Request_Client $wpcom_request_client = null, ?string $new_interactions_bot_slug = null, ?string $new_logged_out_interactions_bot_slug = null ) {
		$this->wpcom_request_client                 = $wpcom_request_client ?? new Jetpack_Wpcom_Request_Client();
		$this->new_interactions_bot_slug            = $new_interactions_bot_slug;
		$this->new_logged_out_interactions_bot_slug = $new_logged_out_interactions_bot_slug;

		if ( function_exists( 'wpcom_get_site_purchases' ) ) {
			$this->purchases = wp_list_filter( wpcom_get_site_purchases(), array( 'product_type' => 'bundle' ) );
		}

		$blog_id               = get_current_blog_id();
		$this->is_forum_site   = defined( 'WPCOM_FORUM_BLOG_IDS' ) && in_array( $blog_id, (array) WPCOM_FORUM_BLOG_IDS, true );
		$this->is_support_site = ( defined( 'WPCOM_SUPPORT_BLOG_IDS' ) && in_array( $blog_id, (array) WPCOM_SUPPORT_BLOG_IDS, true ) ) || $this->is_forum_site;

		// Always register REST API endpoints.
		add_action( 'rest_api_init', array( $this, 'register_rest_api' ) );
		add_filter( 'calypso_preferences_update', array( $this, 'calypso_preferences_update' ) );

		// Handle customizer separately.
		if ( is_customize_preview() ) {
			add_action( 'customize_controls_enqueue_scripts', array( $this, 'enqueue_customizer_scripts' ) );
			add_action( 'customize_controls_print_footer_scripts', array( $this, 'add_help_center_container' ) );
			return;
		}

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_wp_admin_scripts' ), 100 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_wp_admin_scripts' ), 100 );
		add_filter( 'in_admin_header', array( $this, 'jetpack_remove_core_help_tab' ) );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_node' ), 12 );
	}

	/**
	 * Update the calypso preferences.
	 *
	 * @param \stdClass $preferences The preferences.
	 * @return \stdClass The preferences.
	 */
	public function calypso_preferences_update( $preferences ) {
		// Check if help_center_router_history exists and is a valid array structure
		if ( ! isset( $preferences->help_center_router_history ) ||
			! is_array( $preferences->help_center_router_history ) ) {
			return $preferences;
		}

		$router_history = $preferences->help_center_router_history;

		// Check if entries exist and is an array
		if ( ! isset( $router_history['entries'] ) ||
			! is_array( $router_history['entries'] ) ) {
			return $preferences;
		}

		$entries = $router_history['entries'];

		// Limit entries to 50 to prevent spamming entries in the router history.
		if ( count( $entries ) > 50 ) {
			// Keep only the last 49 entries and add the root entry at the beginning.
			$entries = array_slice( $entries, -49 );
			// Keep the start at root so the back button always works.
			array_unshift(
				$entries,
				array(
					'pathname' => '/',
					'search'   => '',
					'hash'     => '',
					'key'      => 'default',
					'state'    => null,
				)
			);

			// Update the preferences object directly
			$preferences->help_center_router_history['entries'] = $entries;
			$preferences->help_center_router_history['index']   = 49;
		}

		return $preferences;
	}

	/**
	 * Returns ISO 639 conforming locale string of the current user.
	 *
	 * @return string ISO 639 locale string e.g. "en"
	 */
	public static function determine_iso_639_locale() {
		$language = get_user_locale();
		$language = strtolower( $language );

		if ( in_array( $language, array( 'pt_br', 'pt-br', 'zh_tw', 'zh-tw', 'zh_cn', 'zh-cn' ), true ) ) {
			$language = str_replace( '_', '-', $language );
		} else {
			$language = preg_replace( '/([-_].*)$/i', '', $language );
		}

		if ( empty( $language ) ) {
			return 'en';
		}

		return $language;
	}

	/**
	 * We prefer to use the Help Center instead of the Help tab.
	 */
	public function jetpack_remove_core_help_tab() {
		?>
			<style>#contextual-help-link-wrap { display: none; }</style>
		<?php
	}

	/**
	 * Returns whether the current request is coming from the a8c proxy.
	 */
	private static function is_proxied() {
		return isset( $_SERVER['A8C_PROXIED_REQUEST'] )
			? sanitize_text_field( wp_unslash( $_SERVER['A8C_PROXIED_REQUEST'] ) )
			: defined( 'A8C_PROXIED_REQUEST' ) && A8C_PROXIED_REQUEST;
	}

	/**
	 * Creates instance.
	 *
	 * @param Wpcom_Request_Client|null $wpcom_request_client                 WP.com request client.
	 * @param string|null               $new_interactions_bot_slug            Bot slug for new interactions.
	 * @param string|null               $new_logged_out_interactions_bot_slug Bot slug for new logged-out interactions.
	 * @return self|null
	 */
	public static function init( ?Wpcom_Request_Client $wpcom_request_client = null, ?string $new_interactions_bot_slug = null, ?string $new_logged_out_interactions_bot_slug = null ) {
		self::register_feature_flags();

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		if ( str_contains( $request_uri, 'wp-content/plugins/gutenberg-core' ) || str_contains( $request_uri, 'preview=true' ) ) {
			return null;
		}

		if ( self::$instance === null ) {
			if ( null === $wpcom_request_client ) {
				/**
				 * Filters the client used for authenticated WordPress.com requests.
				 *
				 * @since 0.1.0
				 *
				 * @param Wpcom_Request_Client $wpcom_request_client WP.com request client.
				 */
				$wpcom_request_client = apply_filters( 'jetpack_help_center_wpcom_request_client', new Jetpack_Wpcom_Request_Client() );

				if ( ! $wpcom_request_client instanceof Wpcom_Request_Client ) {
					_doing_it_wrong(
						__METHOD__,
						esc_html__( 'The jetpack_help_center_wpcom_request_client filter must return a Wpcom_Request_Client instance.', 'jetpack-help-center' ),
						esc_html( self::PACKAGE_VERSION )
					);
					$wpcom_request_client = new Jetpack_Wpcom_Request_Client();
				}
			}

			self::$instance = new self( $wpcom_request_client, $new_interactions_bot_slug, $new_logged_out_interactions_bot_slug );
		}

		return self::$instance;
	}

	/**
	 * Registers the package's feature flags.
	 *
	 * @since $$next-version$$
	 */
	public static function register_feature_flags() {
		Feature_Flags::register(
			self::POPUP_FLAG,
			array(
				'default'     => false,
				'description' => 'Open the Help Center in its own WordPress.com window instead of in place.',
				'owner'       => 'help-center',
			)
		);
	}

	/**
	 * Returns the singleton instance, or null if init() hasn't run or short-circuited.
	 *
	 * @return self|null
	 */
	public static function get_instance(): ?self {
		return self::$instance;
	}

	/**
	 * Enqueue Help Center assets.
	 *
	 * @param string $variant The variant of the asset file to get.
	 * @param array  $dependencies The asset file to get.
	 * @param string $version The version of the asset file to get.
	 */
	public function enqueue_script( $variant, $dependencies, $version ) {
		$script_dependencies = $dependencies ?? array();

		if ( $variant !== 'wp-admin-disconnected' && $variant !== 'gutenberg-disconnected' ) {
			$locale = self::determine_iso_639_locale();

			if ( 'en' !== $locale ) {
				// Load translations directly from widgets.wp.com.
				wp_enqueue_script(
					'help-center-translations',
					'https://widgets.wp.com/help-center/languages/' . $locale . '-v1.js',
					array( 'wp-i18n' ),
					$version,
					true
				);

				$script_dependencies[] = 'help-center-translations';
			}
		}

		// If the user is not connected, the Help Center icon will link to the support page.
		// The disconnected version is significantly smaller than the connected version.
		wp_enqueue_script(
			'help-center',
			'https://widgets.wp.com/help-center/help-center-' . $variant . '.min.js',
			$script_dependencies,
			$version,
			true
		);

		// The node carries an href so the keyboard can reach it, but where the panel opens
		// in place the click must not navigate. Registered here so a Jetpack-only deploy
		// behaves, rather than relying on the bundle to cancel it.
		if ( $this->opens_help_center_in_place() ) {
			wp_add_inline_script(
				'help-center',
				"document.addEventListener( 'click', function ( event ) {"
				. "if ( event.target.closest( '#wp-admin-bar-help-center > .ab-item' ) ) { event.preventDefault(); }"
				. '} );',
				'before'
			);
		} elseif ( $this->opens_in_popup() ) {
			wp_add_inline_script( 'help-center', $this->get_popup_inline_script(), 'before' );
		}

		wp_enqueue_style(
			'help-center-' . $variant . '-style',
			'https://widgets.wp.com/help-center/help-center-' . $variant . ( is_rtl() ? '.rtl.css' : '.css' ),
			array(),
			$version
		);

		// The bundle stylesheet sizes the item for an icon alone; a labelled item lays out as a row.
		wp_add_inline_style(
			'help-center-' . $variant . '-style',
			'#wpadminbar #wp-toolbar #wp-admin-bar-help-center .help-center-entry-label{display:none;padding-inline-start:6px;white-space:nowrap;}'
			. '@media (min-width:783px){'
			. '#wpadminbar #wp-toolbar #wp-admin-bar-help-center .help-center-entry-label{display:block;}'
			. '#wpadminbar #wp-toolbar #wp-admin-bar-help-center.has-help-entry-label{width:auto;}'
			. '#wpadminbar #wp-toolbar #wp-admin-bar-help-center.has-help-entry-label>.ab-item{display:flex;align-items:center;padding:0 11px;}'
			. '#wpadminbar #wp-toolbar #wp-admin-bar-help-center.has-help-entry-label>.ab-item>span:first-child{display:flex;}'
			. '#wpadminbar #wp-toolbar #wp-admin-bar-help-center.has-help-entry-label svg{position:static;float:none;margin:0;padding:4px 0;}'
			. '}'
		);

		// Core recolours admin bar icons through `.ab-icon::before`, which only reaches the
		// dashicon font. This icon is an SVG, so it has to follow the item's colour itself.
		wp_add_inline_style(
			'help-center-' . $variant . '-style',
			'#wpadminbar #wp-toolbar #wp-admin-bar-help-center>.ab-item:hover .ab-icon,'
			. '#wpadminbar #wp-toolbar #wp-admin-bar-help-center>.ab-item:focus .ab-icon{color:inherit;}'
		);

		// In the block editor the Help Center is already present in the editor toolbar
		// via SlotFill at viewports >= 600px. Hide the admin bar item at those widths
		// to avoid showing it in two places; keep it visible on mobile where the admin
		// bar is the primary navigation and the SlotFill button is hidden.
		if ( $variant === 'gutenberg' || $variant === 'gutenberg-disconnected' ) {
			wp_add_inline_style(
				'help-center-' . $variant . '-style',
				'@media (min-width:600px){#wpadminbar #wp-admin-bar-help-center{display:none!important;}}'
			);
		}

		// This information is only needed for the connected version of the help center.
		if ( $variant !== 'wp-admin-disconnected' && $variant !== 'gutenberg-disconnected' ) {
			wp_add_inline_script(
				'help-center',
				'if ( typeof helpCenterData === "undefined" ) { var helpCenterData = ' . wp_json_encode(
					$this->get_help_center_data( $variant ),
					JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
				) . '; }',
				'before'
			);
		}

		$should_enqueue_wp_components = ! is_admin() || ( is_customize_preview() && ( new Host() )->is_wpcom_simple() );

		if ( $should_enqueue_wp_components ) {
			$stylesheet     = is_rtl() ? 'build/components/style-rtl.css' : 'build/components/style.css';
			$stylesheet_url = plugins_url( 'gutenberg/' . $stylesheet );

			if ( function_exists( 'gutenberg_url' ) ) {
				// @phan-suppress-next-line PhanUndeclaredFunction
				$stylesheet_url = gutenberg_url( $stylesheet );
			}
			// Enqueue wp-component styles because they're not enqueued in wp-admin outside of the editor.
			wp_enqueue_style(
				'wp-components',
				$stylesheet_url,
				array( 'dashicons' ),
				$version
			);
		}
	}

	/**
	 * Whether the current user is in the treatment of the "Get Help" label experiment.
	 *
	 * Assigns (rendering the entry point is the exposure) and caches per user for an hour.
	 *
	 * @return bool
	 */
	private function should_show_get_help_label() {
		if ( null !== $this->show_get_help_label ) {
			return $this->show_get_help_label;
		}

		$this->show_get_help_label = $this->resolve_get_help_label();

		return $this->show_get_help_label;
	}

	/**
	 * Resolves the experiment arm once per request.
	 *
	 * @return bool
	 */
	private function resolve_get_help_label() {
		$experiment_name      = self::GET_HELP_EXPERIMENT;
		$experiment_variation = self::GET_HELP_VARIATION;

		/**
		 * Forces the variation, for QA. Return a variation name, or null to use ExPlat.
		 *
		 * @param string|null $override The forced variation, or null.
		 */
		$override = apply_filters( 'wpcom_help_center_get_help_label_variation', null );
		if ( null !== $override ) {
			return $experiment_variation === $override;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}

		$cache_key     = 'help-center-get-help-label-' . $user_id . '-' . $experiment_name;
		$cached_result = get_transient( $cache_key );
		if ( false !== $cached_result ) {
			return (bool) $cached_result;
		}

		// Null until ExPlat answers: an unanswered assignment must not be cached as the control.
		$variation = null;

		if ( ( new Host() )->is_wpcom_simple() ) {
			$variation = \ExPlat\assign_current_user( $experiment_name );
		} elseif ( $this->wpcom_request_client->is_user_connected() ) {
			$request_path = '/experiments/0.1.0/assignments/wpcom';
			$response     = $this->wpcom_request_client->request(
				add_query_arg( array( 'experiment_names' => $experiment_name ), $request_path ),
				'v2'
			);

			if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
				$data      = json_decode( wp_remote_retrieve_body( $response ), true );
				$variation = $data['variations'][ $experiment_name ] ?? null;
			}
		}

		if ( null === $variation ) {
			return false;
		}

		$result = $experiment_variation === $variation;
		set_transient( $cache_key, $result ? 1 : 0, HOUR_IN_SECONDS );

		return $result;
	}

	/**
	 * Get current site details.
	 */
	public function get_current_site() {
		if ( $this->is_support_site ) {
			return null;
		}

		/*
		 * Use the WP.com blog ID of wpcomsh or WP.com when it is loaded. Otherwise, read it through
		 * `Jetpack_Options`, which reads the platform's external storage before the `jetpack_options`
		 * row. After a site migration onto Atomic, the row can lack the ID.
		 */
		$site = function_exists( '_wpcom_get_current_blog_id' ) ? (int) \_wpcom_get_current_blog_id() : 0;
		if ( ! $site && class_exists( 'Jetpack_Options' ) ) {
			$site = (int) \Jetpack_Options::get_option( 'id' );
		}
		if ( ! $site ) {
			$site = get_current_blog_id();
		}

		$logo_id = get_option( 'site_logo' );
		$bundles = $this->purchases;
		$plan    = array_pop( $bundles );

		$return_data = array(
			'ID'              => $site,
			'name'            => get_bloginfo( 'name' ),
			'URL'             => get_bloginfo( 'url' ),
			'plan'            => array(
				'product_slug' => $plan->product_slug ?? null,
			),
			'is_wpcom_atomic' => defined( 'IS_ATOMIC' ) && IS_ATOMIC,
			'jetpack'         => true === apply_filters( 'is_jetpack_site', false, $site ),
			'logo'            => array(
				'id'    => $logo_id,
				'sizes' => array(),
				'url'   => wp_get_attachment_image_src( $logo_id, 'thumbnail' )[0] ?? '',
			),
			'options'         => array(
				'launchpad_screen' => get_option( 'launchpad_screen' ),
				'site_intent'      => get_option( 'site_intent' ),
				'admin_url'        => get_admin_url(),
			),
		);

		return $return_data;
	}

	/**
	 * Build the helpCenterData payload for the connected Help Center bundles.
	 *
	 * Exposed so frontend consumers can mount Help Center outside the
	 * admin-only enqueue path without re-implementing the payload
	 * field-for-field.
	 *
	 * Note: this is the payload for the *connected* bundles. The disconnected
	 * variants ('wp-admin-disconnected', 'gutenberg-disconnected') do not
	 * consume helpCenterData and are not valid input here.
	 *
	 * @param string $variant   Bundle variant driving the default sectionName.
	 *                          One of 'wp-admin', 'logged-out', 'customizer',
	 *                          'gutenberg'.
	 * @param array  $overrides Shallow-merged onto the result via array_replace
	 *                          (e.g. array( 'sectionName' => 'landpack' )).
	 *                          Replacing a sub-array (e.g. 'currentUser')
	 *                          replaces it whole — no deep merge.
	 * @return array            JSON-ready associative array.
	 */
	public function get_help_center_data( string $variant = 'wp-admin', array $overrides = array() ): array {
		$user_id            = get_current_user_id();
		$user_data          = get_userdata( $user_id );
		$username           = $user_data ? $user_data->user_login : null;
		$user_email         = $user_data ? $user_data->user_email : null;
		$display_name       = $user_data ? $user_data->display_name : null;
		$avatar_url         = $user_data ? ( function_exists( 'wpcom_get_avatar_url' ) ? wpcom_get_avatar_url( $user_email, 64, '', true )[0] : get_avatar_url( $user_id ) ) : null;
		$is_commerce_garden = defined( 'IS_COMMERCE_GARDEN' );

		if ( $this->is_forum_site ) {
			$section_name = 'wp.com/forums';
		} elseif ( $this->is_support_site ) {
			$section_name = 'wp.com/support';
		} else {
			$section_name = $variant;
		}

		$data = array(
			'isProxied'        => boolval( self::is_proxied() ),
			'isSU'             => defined( 'WPCOM_SUPPORT_SESSION' ) && WPCOM_SUPPORT_SESSION,
			'isSSP'            => isset( $_COOKIE['ssp'] ),
			'sectionName'      => $section_name,
			'isCommerceGarden' => $is_commerce_garden,
			'currentUser'      => array(
				'ID'           => $user_id,
				'username'     => $username,
				'display_name' => $display_name,
				'avatar_URL'   => $avatar_url,
				'email'        => $user_email,
				'is_a11n'      => function_exists( '\is_automattician' ) && \is_automattician( $user_id ),
			),
			'site'             => $this->get_current_site(),
			'locale'           => self::determine_iso_639_locale(),
		);

		if ( null !== $this->new_interactions_bot_slug ) {
			$data['newInteractionsBotSlug'] = $this->new_interactions_bot_slug;
		}

		if ( null !== $this->new_logged_out_interactions_bot_slug ) {
			$data['newLoggedOutInteractionsBotSlug'] = $this->new_logged_out_interactions_bot_slug;
		}

		// The editor toolbar draws its own entry point.
		if ( $this->should_show_get_help_label() ) {
			$data['entryLabel'] = __( 'Get Help', 'jetpack-help-center' );
			// The Help Center reads the variation from here and opens on the AI chat.
			$data['experimentVariations'] = array( self::GET_HELP_EXPERIMENT => self::GET_HELP_VARIATION );
		}

		return array_replace( $data, $overrides );
	}

	/**
	 * Register the Help Center endpoints.
	 */
	public function register_rest_api() {
		require_once __DIR__ . '/class-wp-rest-help-center-authenticate.php';
		$controller = new WP_REST_Help_Center_Authenticate( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-sibyl.php';
		$controller = new WP_REST_Help_Center_Sibyl( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-support-status.php';
		$controller = new WP_REST_Help_Center_Support_Status( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-search.php';
		$controller = new WP_REST_Help_Center_Search( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-jetpack-search-ai.php';
		$controller = new WP_REST_Help_Center_Jetpack_Search_AI( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-jetpack-connection-health.php';
		$controller = new WP_REST_Help_Center_Jetpack_Connection_Health( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-fetch-post.php';
		$controller = new WP_REST_Help_Center_Fetch_Post( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-article-rating.php';
		$controller = new WP_REST_Help_Center_Article_Rating( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-ticket.php';
		$controller = new WP_REST_Help_Center_Ticket( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-forum.php';
		$controller = new WP_REST_Help_Center_Forum( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-support-activity.php';
		$controller = new WP_REST_Help_Center_Support_Activity( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-support-interactions.php';
		$controller = new WP_REST_Help_Center_Support_Interactions( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-user-fields.php';
		$controller = new WP_REST_Help_Center_User_Fields( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-classify-chat.php';
		$controller = new WP_REST_Help_Center_Classify_Chat( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-odie.php';
		$controller = new WP_REST_Help_Center_Odie( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-ai-agent.php';
		$controller = new WP_REST_Help_Center_AI_Agent( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-persisted-open-state.php';
		$controller = new WP_REST_Help_Center_Persisted_Open_State( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-email-support-enabled.php';
		$controller = new WP_REST_Help_Center_Email_Support_Enabled( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-ticket-csat.php';
		$controller = new WP_REST_Help_Center_Ticket_CSAT( $this->wpcom_request_client );
		$controller->register_rest_route();

		require_once __DIR__ . '/class-wp-rest-help-center-cta.php';
		$controller = new WP_REST_Help_Center_CTA( $this->wpcom_request_client );
		$controller->register_rest_route();
	}

	/**
	 * Returns true if the admin bar is set.
	 */
	public function is_admin_bar() {
		global $wp_admin_bar;
		return is_object( $wp_admin_bar );
	}

	/**
	 * Returns true if the current screen if the block editor.
	 */
	public function is_block_editor() {
		global $current_screen;

		if ( ! $current_screen ) {
			return false;
		}

		// widgets screen does have the block editor but also no Gutenberg top bar.
		return $current_screen->is_block_editor() && $current_screen->id !== 'widgets';
	}

	/**
	 * Returns true if the current screen is the woo commerce admin home page.
	 */
	private function is_wc_admin_home_page() {
		global $current_screen;
		return $current_screen && $current_screen->id === 'woocommerce_page_wc-admin';
	}

	/**
	 * Returns true if the current user is connected through Jetpack
	 */
	public function is_jetpack_disconnected() {
		$blog_id = get_current_blog_id();

		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			return ! $this->wpcom_request_client->is_user_connected();
		}

		if ( true === apply_filters( 'is_jetpack_site', false, $blog_id ) ) {
			return ! $this->wpcom_request_client->is_user_connected();
		}

		return false;
	}

	/**
	 * Returns true if...
	 * 1. The current user can edit posts.
	 * 2. The current user is a member of the blog.
	 * 3. The current request is not in the admin.
	 * 4. The current request is not in the block editor.
	 *
	 * @return bool True if the this is being loaded on the frontend.
	 */
	public function is_loading_on_frontend() {
		$can_edit_posts = current_user_can( 'edit_posts' ) && is_user_member_of_blog();

		return ! is_admin() && ! $this->is_block_editor() && $can_edit_posts;
	}

	/**
	 * Returns the URL for the Help Center redirect.
	 *
	 * Always set on the admin bar node: without an href WordPress renders the item as a
	 * div, which the keyboard cannot reach and the admin bar's hover styles skip. Where
	 * the panel is available its bundle opens it and cancels the navigation, so this is
	 * the fallback for disconnected sites and for a failed script load.
	 *
	 * @return string
	 */
	public function get_help_center_url() {
		if ( $this->opens_in_popup() ) {
			return $this->get_popup_url();
		}

		return 'https://wordpress.com/help?help-center=home';
	}

	/**
	 * Whether the Help Center opens in its own WordPress.com window instead of in place.
	 *
	 * @since $$next-version$$
	 *
	 * @return bool
	 */
	public function opens_in_popup() {
		return ! $this->is_support_site && Feature_Flags::is_enabled( self::POPUP_FLAG );
	}

	/**
	 * Returns the URL the Help Center's own window loads.
	 *
	 * @since $$next-version$$
	 *
	 * @return string
	 */
	public function get_popup_url() {
		$site = $this->get_current_site();
		$url  = 'https://wordpress.com/help?popup';

		if ( ! empty( $site['ID'] ) ) {
			$url = add_query_arg( 'siteId', (int) $site['ID'], $url );
		}

		/**
		 * Filters the URL the Help Center's own window loads.
		 *
		 * @since $$next-version$$
		 *
		 * @param string $url The window's URL.
		 */
		return (string) apply_filters( 'jetpack_help_center_popup_url', $url );
	}

	/**
	 * Script that opens the Help Center's own window, or focuses it when it is already open.
	 *
	 * It answers the admin bar and support links, and hands the window to the bundles for their own entry points.
	 *
	 * @return string
	 */
	private function get_popup_inline_script() {
		$config = wp_json_encode(
			array(
				'url'      => $this->get_popup_url(),
				'features' => self::POPUP_WINDOW_FEATURES,
				'name'     => self::POPUP_WINDOW_NAME,
			),
			JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
		);

		return 'window.helpCenterPopup = ' . $config . ';'
			. "document.addEventListener( 'click', function ( event ) {"
			. "var entry = event.target.closest( '#wp-admin-bar-help-center > .ab-item' );"
			. "var doc = entry ? null : event.target.closest( 'a[data-target=\"wpcom-help-center\"]' );"
			// A modified click keeps the browser's own behaviour, such as opening a tab.
			. 'if ( ( ! entry && ! doc ) || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) { return; }'
			. 'var popup = window.helpCenterPopup;'
			. 'var left = Math.max( 0, window.screenX + window.outerWidth - 444 );'
			// An empty URL returns the window of that name without reloading it, or a blank new one.
			. "var opened = window.open( '', popup.name, popup.features + ',left=' + left + ',top=' + ( window.screenY + 96 ) );"
			// When the browser blocks the window, the link still opens the page in a tab.
			. 'if ( ! opened ) { return; }'
			. 'event.preventDefault();'
			. 'var isBlank = false;'
			// Another origin's location can't be read: the window already shows the Help Center.
			. "try { isBlank = opened.location.href === 'about:blank'; } catch ( error ) {}"
			. "if ( doc ) { opened.location.href = popup.url + ( popup.url.indexOf( '?' ) === -1 ? '?' : '&' ) + 'link=' + encodeURIComponent( doc.href ); }"
			. 'else if ( isBlank ) { opened.location.href = popup.url; }'
			. 'opened.focus();'
			. '} );';
	}

	/**
	 * Whether the entry points lead to WordPress.com, so the page only needs the light bundle.
	 *
	 * @return bool
	 */
	private function links_out() {
		return $this->opens_in_popup() || $this->is_jetpack_disconnected();
	}

	/**
	 * Whether the Help Center panel opens in place instead of following the node's href.
	 *
	 * @return bool
	 */
	public function opens_help_center_in_place() {
		return ! $this->opens_in_popup()
			&& ! $this->is_jetpack_disconnected()
			&& ! ( $this->is_loading_on_frontend() && ! $this->is_support_site );
	}

	/**
	 * Get the asset via file-system on wpcom and via network on Atomic sites.
	 *
	 * @param string $filepath The URL to download the asset file from.
	 */
	private static function get_assets_json( $filepath ) {
		$accessible_directly = file_exists( ABSPATH . '/' . $filepath );
		if ( $accessible_directly ) {
			return json_decode( file_get_contents( ABSPATH . '/' . $filepath ), true );
		}
		$request = wp_remote_get( 'https://' . $filepath );
		if ( is_wp_error( $request ) ) {
			return null;
		}
		return json_decode( wp_remote_retrieve_body( $request ), true );
	}

	/**
	 * Enqueue Help Center assets for the customizer.
	 */
	public function enqueue_customizer_scripts() {
		if ( $this->links_out() ) {
			$variant = 'wp-admin-disconnected';
		} else {
			$variant = 'customizer';
		}

		$cache_key  = 'help-center-asset-' . $variant . '.asset.json';
		$asset_file = get_transient( $cache_key );

		if ( false === $asset_file ) {
			$asset_file = self::get_assets_json( 'widgets.wp.com/help-center/help-center-' . $variant . '.asset.json' );
			if ( null === $asset_file ) {
				return;
			}
			set_transient( $cache_key, $asset_file, HOUR_IN_SECONDS );
		}

		// When the request is proxied, use a random cache buster as the version for easier debugging.
		$version = self::is_proxied() ? wp_rand() : $asset_file['version'];

		$this->enqueue_script( $variant, $asset_file['dependencies'], $version );
	}

	/**
	 * Add Help Center container div in customizer.
	 */
	public function add_help_center_container() {
		?>
		<div id="help-center-customizer"></div>
		<?php
	}

	/**
	 * Which Help Center variant this request gets, or null when it gets none.
	 *
	 * @return string|null 'wp-admin', 'wp-admin-disconnected', 'gutenberg', 'gutenberg-disconnected', 'logged-out', or null.
	 */
	private function get_active_variant() {
		if ( $this->is_wc_admin_home_page() ) {
			return null;
		}

		require_once ABSPATH . 'wp-admin/includes/screen.php';

		$can_edit_posts = current_user_can( 'edit_posts' ) && is_user_member_of_blog();
		$is_p2          = str_contains( get_stylesheet(), 'pub/p2' ) || function_exists( '\WPForTeams\is_wpforteams_site' ) && is_wpforteams_site( get_current_blog_id() );

		/**
		 * Filters whether to load the logged-out Help Center bundle on the current frontend request.
		 *
		 * Consumers can use this filter to opt public-facing surfaces into the
		 * Help Center without taking ownership of its asset-loading logic.
		 *
		 * @since 0.2.0
		 *
		 * @param bool $should_load Whether to load the logged-out Help Center bundle.
		 */
		$should_load_logged_out = ! is_admin()
			&& (bool) apply_filters( 'jetpack_help_center_should_load_logged_out', false );

		// We will show the help center icon in the admin bar when;
		// 1. On wp-admin
		// 2. On the front end of the site if the current user can edit posts
		// 3. On the front end of the site and the theme is not P2
		// 4. If it is the frontend we show the disconnected version of the help center.
		if ( ! is_admin() && ( ! $can_edit_posts || $is_p2 ) && ! $this->is_support_site && ! $should_load_logged_out ) {
			return null;
		}

		// Do not load Help Center for logged-out users if we are not on support sites.
		if ( ! is_user_logged_in() && ! $this->is_support_site && ! $should_load_logged_out ) {
			return null;
		}

		$suffix = $this->links_out() ? '-disconnected' : '';

		if ( $should_load_logged_out ) {
			$variant = 'logged-out';
		} elseif ( $this->is_support_site ) {
			if ( ! is_user_logged_in() ) {
				$variant = 'logged-out';
			} else {
				$variant = ( $this->is_block_editor() ? 'gutenberg' : 'wp-admin' ) . $suffix;
			}
		} elseif ( $this->is_loading_on_frontend() ) {
			$variant = 'wp-admin-disconnected';
		} else {
			$variant = ( $this->is_block_editor() ? 'gutenberg' : 'wp-admin' ) . $suffix;
		}

		return $variant;
	}

	/**
	 * Add the Help Center "?" to the admin bar.
	 *
	 * Eligibility is resolved here, not at hook time: the admin-bar REST endpoints fire
	 * `admin_bar_menu` without enqueueing scripts.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The WP_Admin_Bar instance.
	 */
	public function add_admin_bar_node( $wp_admin_bar ) {
		$variant = $this->get_active_variant();
		if ( ! in_array( $variant, array( 'wp-admin', 'wp-admin-disconnected', 'gutenberg', 'gutenberg-disconnected' ), true ) ) {
			return;
		}

		$show_label = $this->should_show_get_help_label();
		// Calypso renders `menu_title` as the entry point's label, so it stays empty without one.
		$menu_title = $show_label ? __( 'Get Help', 'jetpack-help-center' ) : '';
		$tooltip    = $show_label ? $menu_title : __( 'Help Center', 'jetpack-help-center' );
		$meta       = array(
			'menu_title' => $menu_title,
			'icon'       => 'help',
			'html'       => '<div id="help-center-masterbar" />',
			'class'      => 'menupop',
			'target'     => '_blank',
			'title'      => $tooltip,
		);
		if ( $show_label ) {
			$meta['class'] .= ' has-help-entry-label';
		}

		$icon  = function_exists( 'wp_is_valid_icon_name' ) ? 'core-admin/help' : false;
		$title = $icon ? '' : '<span>' . self::get_admin_bar_icons() . '</span>';
		if ( $show_label ) {
			$title .= '<span class="help-center-entry-label" aria-hidden="true"><span>' . esc_html( $menu_title ) . '</span></span>';
		}

		$wp_admin_bar->add_menu(
			array(
				'id'     => 'help-center',
				'title'  => $title,
				'icon'   => $icon,
				'parent' => 'top-secondary',
				'href'   => $this->get_help_center_url(),
				'meta'   => $meta,
			)
		);
	}

	/**
	 * The entry point's icons: the default one, and the one the unread badge swaps in.
	 *
	 * Both are always rendered; the stylesheet shows one at a time.
	 *
	 * @return string
	 */
	private static function get_admin_bar_icons() {
		return '<svg id="help-center-icon" class="ab-icon" width="24" height="24" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">'
			. '<path fill="currentColor" fill-rule="evenodd" clip-rule="evenodd" d="M12 2C6.477 2 2 6.477 2 12s4.477 10 10 10 10-4.477 10-10S17.523 2 12 2zm-1 16v-2h2v2h-2zm2-3v-1.141A3.991 3.991 0 0016 10a4 4 0 00-8 0h2c0-1.103.897-2 2-2s2 .897 2 2-.897 2-2 2a1 1 0 00-1 1v2h2z" />'
			. '</svg>'
			. '<svg id="help-center-icon-with-notification" class="ab-icon" width="24" height="24" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg">'
			. '<path d="M12 2C6.477 2 2 6.477 2 12C2 17.523 6.477 22 12 22C17.523 22 22 17.523 22 12C22 6.477 17.523 2 12 2ZM13 18H11V16H13V18ZM13 13.859V15H11V13C11 12.448 11.448 12 12 12C13.103 12 14 11.103 14 10C14 8.897 13.103 8 12 8C10.897 8 10 8.897 10 10H8C8 7.791 9.791 6 12 6C14.209 6 16 7.791 16 10C16 11.862 14.722 13.413 13 13.859Z" fill="currentColor"/>'
			. '<circle cx="20" cy="3.5" r="4.3" fill="#e65054" stroke="#1d2327" stroke-width="2"/>'
			. '</svg>';
	}

	/**
	 * Enqueue the Help Center bundle for this request's variant.
	 */
	public function enqueue_wp_admin_scripts() {
		$variant = $this->get_active_variant();
		if ( null === $variant ) {
			return;
		}

		$cache_key  = 'help-center-asset-' . $variant . '.asset.json';
		$asset_file = get_transient( $cache_key );

		if ( false === $asset_file ) {
			$asset_file = self::get_assets_json( 'widgets.wp.com/help-center/help-center-' . $variant . '.asset.json' );
			if ( null === $asset_file ) {
				return;
			}
			set_transient( $cache_key, $asset_file, HOUR_IN_SECONDS );
		}

		// When the request is proxied, use a random cache buster as the version for easier debugging.
		$version = self::is_proxied() ? wp_rand() : $asset_file['version'];

		$this->enqueue_script( $variant, $asset_file['dependencies'], $version );
	}
}
