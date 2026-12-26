<?php
/**
 * Stats Initial State
 *
 * @package automattic/jetpack-stats-admin
 */

namespace Automattic\Jetpack\Stats_Admin;

use Automattic\Jetpack\Blaze;
use Automattic\Jetpack\Connection\REST_Connector;
use Automattic\Jetpack\Current_Plan as Jetpack_Plan;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Status\Host;
use Jetpack_Options;

/**
 * Class Odyssey_Config_Data
 *
 * @package automattic/jetpack-stats-admin
 */
class Odyssey_Config_Data {

	/**
	 * Set configData to window.configData.
	 *
	 * @param string $config_variable_name The config variable name.
	 * @param array  $config_data The config data.
	 */
	public function get_js_config_data( $config_variable_name = 'configData', $config_data = null ) {
		return "window.{$config_variable_name} = " . wp_json_encode(
			$config_data === null ? $this->get_data() : $config_data,
			JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
		) . ';';
	}

	/**
	 * Return the config for the app.
	 *
	 * @param bool $with_wpcom_site_record Fold in the WordPress.com site record, which the Stats page
	 *                                     app otherwise fetches before it renders anything.
	 */
	public function get_data( $with_wpcom_site_record = false ) {
		$blog_id = $this->get_connected_blog_id();
		$data    = $this->get_site_agnostic_data( $blog_id );

		/*
		 * A site the app cannot reach has no record to seed its store with. Emitting one anyway
		 * would key every entry on a blog ID of 0 and make each lookup miss, so leave it out and
		 * let the app fall back to the screens it shows without a site.
		 */
		if ( $blog_id ) {
			$data['intial_state'] = $this->get_initial_state( $blog_id, $with_wpcom_site_record );
		}

		return $data;
	}

	/**
	 * Merge the WordPress.com site record into the seeded one, as the app's `ODYSSEY_SITE_RECEIVE`
	 * reducer would: seeded top-level fields win, while WordPress.com wins inside `options` and
	 * `capabilities`. The app skips its blocking `jetpack/v4/site` request once `options.is_commercial` is set.
	 *
	 * @param array  $site   The seeded site record.
	 * @param object $record The WordPress.com site record.
	 * @return array
	 */
	protected function merge_wpcom_site_record( array $site, $record ) {
		$merged                 = array_merge( get_object_vars( $record ), $site );
		$merged['options']      = array_merge( $site['options'], $this->get_object_field( $record, 'options' ) );
		$merged['capabilities'] = array_merge( $site['capabilities'], $this->get_object_field( $record, 'capabilities' ) );

		return $merged;
	}

	/**
	 * The site record `jetpack/v4/site` would serve, read through the connection package's cache.
	 *
	 * Decoded to objects so that an empty object stays `{}` when it is printed again.
	 *
	 * @return object|null Null when WordPress.com could not supply one, or the route would refuse this user.
	 */
	protected function get_wpcom_site_record() {
		// method_exists guard: an older connection package may win the autoloader on another plugin.
		if ( ! method_exists( REST_Connector::class, 'site_data_response' ) ) {
			return null;
		}

		// `view_stats` can be granted to roles the route refuses; those users keep fetching it themselves.
		if ( true !== REST_Connector::site_data_permission_check() ) {
			return null;
		}

		// On a cache miss this runs before any HTML is sent, so give it the render budget `Dashboard::maybe_refresh_plan()` uses.
		$cap_timeout = static function ( $args, $url ) {
			if ( false !== strpos( $url, '/sites/' . Jetpack_Options::get_option( 'id' ) . '?force=wpcom' ) ) {
				$args['timeout'] = min( (int) $args['timeout'], 5 );
			}
			return $args;
		};

		$response = null;
		add_filter( 'http_request_args', $cap_timeout, 10, 2 );
		try {
			$response = REST_Connector::site_data_response();
		} finally {
			remove_filter( 'http_request_args', $cap_timeout, 10 );
		}

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$body   = $response->get_data();
		$record = isset( $body['data'] ) && is_string( $body['data'] ) ? json_decode( $body['data'] ) : null;

		return is_object( $record ) ? $record : null;
	}

	/**
	 * Read an object-valued field of a decoded record as an array.
	 *
	 * @param object $record The decoded record.
	 * @param string $field  The field name.
	 * @return array Empty when the field is missing or not an object.
	 */
	private function get_object_field( $record, $field ) {
		return isset( $record->$field ) && is_object( $record->$field ) ? get_object_vars( $record->$field ) : array();
	}

	/**
	 * The WordPress.com blog ID the app can talk to, or 0 when there is none.
	 *
	 * A site keeps its blog ID when it disconnects, but every request the app would make with it
	 * has to be signed with a token the site no longer holds. Such a site has no more to offer
	 * the app than one that was never connected.
	 *
	 * @return int
	 */
	protected function get_connected_blog_id() {
		$blog_id = (int) Jetpack_Options::get_option( 'id' );

		if ( ! Main::is_site_connected() ) {
			return 0;
		}

		// Keep registered sites in the dashboard even when their token is malformed.
		// The traffic request reports the connection error; an ID of 0 routes to plan selection.
		return $blog_id;
	}

	/**
	 * Config the app can rely on with or without a WordPress.com connection.
	 *
	 * @param int $blog_id The WordPress.com blog ID, 0 when the site is not connected.
	 * @return array
	 */
	protected function get_site_agnostic_data( $blog_id ) {
		global $wp_version;

		return array(
			'admin_page_base'                => $this->get_admin_path(),
			'api_root'                       => esc_url_raw( rest_url() ),
			'blog_id'                        => $blog_id,
			'enable_all_sections'            => false,
			'env_id'                         => 'production',
			'google_analytics_key'           => 'UA-10673494-15',
			'google_maps_and_places_api_key' => '',
			'hostname'                       => wp_parse_url( get_site_url(), PHP_URL_HOST ),
			'i18n_default_locale_slug'       => 'en',
			'i18n_locale_slug'               => $this->get_user_locale(),
			'mc_analytics_enabled'           => false,
			'meta'                           => array(),
			'nonce'                          => wp_create_nonce( 'wp_rest' ),
			'site_name'                      => \get_bloginfo( 'name' ),
			'sections'                       => array(),
			// Features are inlined @see https://github.com/Automattic/wp-calypso/pull/70122
			'features'                       => array(
				'is_running_in_jetpack_site' => ! ( new Host() )->is_wpcom_simple(),
			),
			// Intended for apps that do not use redux.
			'gmt_offset'                     => $this->get_gmt_offset(),
			// Empty for a site set to a fixed UTC offset; `gmt_offset` alone cannot follow daylight saving.
			'timezone'                       => (string) get_option( 'timezone_string' ),
			'odyssey_stats_base_url'         => admin_url( 'admin.php?page=stats' ),
			// Repeated in the site record below, which a site without a connection never gets.
			'admin_url'                      => admin_url(),
			'jetpack_version'                => defined( 'JETPACK__VERSION' ) ? JETPACK__VERSION : '',
			'stats_admin_version'            => Main::VERSION,
			'software_version'               => $wp_version,
		);
	}

	/**
	 * The Redux state the app boots with.
	 *
	 * @param int  $blog_id                The WordPress.com blog ID.
	 * @param bool $with_wpcom_site_record Fold in the WordPress.com site record.
	 * @return array
	 */
	protected function get_initial_state( $blog_id, $with_wpcom_site_record = false ) {
		global $wp_version;

		$host         = new Host();
		$capabilities = $this->get_current_user_capabilities();
		$can_blaze    = class_exists( 'Automattic\Jetpack\Blaze' ) && Blaze::should_initialize()['can_init'];

		/*
		 * Fetched first, as its `jetpack_site_data_fetched` listeners refresh the plan read below.
		 * Simple sites do not serve `jetpack/v4/site`; the app fetches their record from WordPress.com.
		 */
		$record = $with_wpcom_site_record && ! $host->is_wpcom_simple() ? $this->get_wpcom_site_record() : null;

		$site = array(
			'ID'           => $blog_id,
			'URL'          => site_url(),
			// Atomic and jetpack sites should return true.
			'jetpack'      => ! $host->is_wpcom_simple(),
			'visible'      => true,
			'capabilities' => $capabilities,
			'products'     => Jetpack_Plan::get_products(),
			'plan'         => $this->get_plan(),
			'options'      => array(
				'wordads'               => ( new Modules() )->is_active( 'wordads' ),
				'admin_url'             => admin_url(),
				'gmt_offset'            => $this->get_gmt_offset(),
				'is_automated_transfer' => $this->is_automated_transfer( $blog_id ),
				'is_wpcom_atomic'       => $host->is_woa_site(),
				'is_wpcom_simple'       => $host->is_wpcom_simple(),
				'is_vip'                => $host->is_vip_site(),
				'jetpack_version'       => defined( 'JETPACK__VERSION' ) ? JETPACK__VERSION : '',
				'stats_admin_version'   => Main::VERSION,
				'software_version'      => $wp_version,
				'can_blaze'             => $can_blaze,
				'has_stats_settings'    => ! $host->is_wpcom_simple(),
			),
		);

		if ( null !== $record ) {
			$site = $this->merge_wpcom_site_record( $site, $record );
		}

		return array(
			'currentUser' => array(
				'id'           => 1000,
				'user'         => array(
					'ID'       => 1000,
					'username' => 'no-user',
				),
				'capabilities' => array(
					"$blog_id" => $capabilities,
				),
			),
			'sites'       => array(
				'items'    => array(
					"$blog_id" => $site,
				),
				'features' => array( "$blog_id" => array( 'data' => $this->get_plan_features() ) ),
			),
		);
	}

	/**
	 * Defines a filter to set whether a site is an automated_transfer site or not.
	 *
	 * Default is false. On Atomic, this is set to true by `wpcomsh`.
	 *
	 * @param int $blog_id Blog ID.
	 *
	 * @return bool
	 */
	public function is_automated_transfer( $blog_id ) {
		/**
		 * Filter if a site is an automated-transfer site.
		 *
		 * @module json-api
		 *
		 * @since 6.4.0
		 *
		 * @param bool is_automated_transfer( $this->blog_id )
		 * @param int  $blog_id Blog identifier.
		 */
		return apply_filters(
			'jetpack_site_automated_transfer',
			false,
			$blog_id
		);
	}

	/**
	 * Get the current site GMT Offset.
	 *
	 * @return float The current site GMT Offset by hours.
	 */
	protected function get_gmt_offset() {
		return (float) get_option( 'gmt_offset' );
	}

	/**
	 * Page base for the Calypso admin page.
	 */
	protected function get_admin_path() {
		if ( ! isset( $_SERVER['PHP_SELF'] ) || ! isset( $_SERVER['QUERY_STRING'] ) ) {
			$parsed = wp_parse_url( admin_url( 'admin.php?page=stats' ) );
			return $parsed['path'] . '?' . $parsed['query'];
		}
		// We do this because page.js requires the exactly page base to be set otherwise it will not work properly.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return wp_unslash( $_SERVER['PHP_SELF'] ) . '?' . wp_unslash( $_SERVER['QUERY_STRING'] );
	}

	/**
	 * Get locale acceptable by Calypso.
	 */
	protected function get_user_locale() {
		/**
		 * In WP, locales are formatted as LANGUAGE_REGION, for example `en`, `en_US`, `es_AR`,
		 * but Calypso expects language-region, e.g. `en-us`, `en`,  `es-ar`. So we need to convert
		 * them to lower case and replace the underscore with a dash.
		 */
		$locale = strtolower( get_user_locale() );
		$locale = str_replace( '_', '-', $locale );

		return $locale;
	}

	/**
	 * Get the features of the current plan.
	 *
	 * The app cannot refresh what it paywalls on, so a WordPress.com-hosted site is asked
	 * directly; a plan cached before an upgrade gates a feature the site has already paid for.
	 */
	protected function get_plan_features() {
		// method_exists guard: an older plans package may win the autoloader on another plugin.
		if ( method_exists( Jetpack_Plan::class, 'get_wpcom_site_specific_features' ) ) {
			$features = Jetpack_Plan::get_wpcom_site_specific_features();
			if ( null !== $features ) {
				return $features;
			}
		}

		$plan = Jetpack_Plan::get();
		if ( empty( $plan['features'] ) ) {
			return array();
		}
		return $plan['features'];
	}

	/**
	 * Get the current plan.
	 *
	 * @return array
	 */
	protected function get_plan() {
		$plan = Jetpack_Plan::get();
		unset( $plan['features'] );
		unset( $plan['supports'] );
		return $plan;
	}

	/**
	 * Get the capabilities of the current user.
	 *
	 * @return array An array of capabilities.
	 */
	protected function get_current_user_capabilities() {
		return array(
			'edit_pages'          => current_user_can( 'edit_pages' ),
			'edit_posts'          => current_user_can( 'edit_posts' ),
			'edit_others_posts'   => current_user_can( 'edit_others_posts' ),
			'edit_others_pages'   => current_user_can( 'edit_others_pages' ),
			'delete_posts'        => current_user_can( 'delete_posts' ),
			'delete_others_posts' => current_user_can( 'delete_others_posts' ),
			'edit_theme_options'  => current_user_can( 'edit_theme_options' ),
			'edit_users'          => current_user_can( 'edit_users' ),
			'list_users'          => current_user_can( 'list_users' ),
			'manage_categories'   => current_user_can( 'manage_categories' ),
			'manage_options'      => current_user_can( 'manage_options' ),
			'moderate_comments'   => current_user_can( 'moderate_comments' ),
			'activate_wordads'    => current_user_can( 'manage_options' ),
			'promote_users'       => current_user_can( 'promote_users' ),
			'publish_posts'       => current_user_can( 'publish_posts' ),
			'upload_files'        => current_user_can( 'upload_files' ),
			'delete_users'        => current_user_can( 'delete_users' ),
			'remove_users'        => current_user_can( 'remove_users' ),
			'own_site'            => current_user_can( 'manage_options' ), // Administrators are considered owners on site.
			'view_stats'          => current_user_can( 'view_stats' ),
			'activate_plugins'    => current_user_can( 'activate_plugins' ),
			'install_plugins'     => current_user_can( 'install_plugins' ),
		);
	}
}
