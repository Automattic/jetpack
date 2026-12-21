<?php
/**
 * The modernized VideoPress dashboard React initial state.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use Automattic\Jetpack\Connection\Initial_State as Connection_Initial_State;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\My_Jetpack\Product;
use Automattic\Jetpack\My_Jetpack\Products as My_Jetpack_Products;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;
use Jetpack_Options;
use function admin_url;
use function esc_url_raw;
use function get_bloginfo;
use function get_current_user_id;
use function get_locale;
use function get_option;
use function get_site_url;
use function get_user_meta;
use function plugins_url;
use function rest_url;
use function wp_add_inline_script;
use function wp_create_nonce;
use function wp_json_encode;
use function wp_parse_url;
use function wp_script_is;

/**
 * The modernized VideoPress dashboard React initial state.
 *
 * Mirrors the Activity Log dashboard pattern: a small structured payload
 * inlined as `var JPVIDEOPRESS_INITIAL_STATE=...` before the wp-build boot
 * script runs. Phases 6 and 8 will consume the payload via per-file
 * `declare const` ambient types.
 */
class Initial_State {

	const SCRIPT_HANDLE = 'jetpack-videopress-dashboard-wp-admin-prerequisites';

	/**
	 * WPCOM product slug purchased by the dashboard's upgrade CTA.
	 *
	 * Mirrors the product `Plan::get_product()` resolves to
	 * (`$products->jetpack_videopress`). Kept as a constant rather than read
	 * from `Plan::get_product()` because that helper issues a synchronous
	 * WPCOM request, which we don't want to incur on every page render.
	 */
	const VIDEOPRESS_PRODUCT_SLUG = 'jetpack_videopress';

	/**
	 * Register the inline-state enqueue hook.
	 *
	 * Hooks `admin_enqueue_scripts` at priority 11 so the wp-build page
	 * (`build/pages/jetpack-videopress-dashboard/page-wp-admin.php`) has
	 * already registered the prerequisites handle at its default priority 10.
	 * The `wp_script_is( ..., 'registered' )` check inside the callback
	 * doubles as the page guard.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 11 );
	}

	/**
	 * Inline the initial-state payload before the wp-build boot script.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! Admin_UI::is_modernized() ) {
			return;
		}

		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'registered' ) ) {
			return;
		}

		self::attach_to( self::SCRIPT_HANDLE );
	}

	/**
	 * Inline the initial-state payload, and the connection state, before a script.
	 *
	 * @since 0.63.0
	 *
	 * @param string $handle A registered script handle.
	 * @return void
	 */
	public static function attach_to( $handle ) {
		wp_add_inline_script( $handle, self::get_script(), 'before' );
	}

	/**
	 * The initial-state payload and the connection state, as one inline script.
	 *
	 * @since 0.64.0
	 *
	 * @return string
	 */
	public static function get_script() {
		// Hydrate the JP connection store (`window.JP_CONNECTION_INITIAL_STATE`)
		// so shared connection-aware hooks — notably
		// `useProductCheckoutWorkflow`, which powers the upgrade CTA — work on
		// the modernized dashboard exactly as they do on the legacy one. This
		// also sets `window.jpTracksContext.blog_id` for `@automattic/jetpack-analytics`.
		return ( new self() )->render() . "\n" . Connection_Initial_State::render();
	}

	/**
	 * Get the initial state data.
	 *
	 * @return array
	 */
	private function get_data() {
		$gmt_offset      = get_option( 'gmt_offset' );
		$timezone_string = get_option( 'timezone_string' );
		$home_host       = wp_parse_url( get_site_url(), PHP_URL_HOST );

		return array(
			'API'                    => array(
				'WP_API_root'  => esc_url_raw( rest_url() ),
				'WP_API_nonce' => wp_create_nonce( 'wp_rest' ),
				'contentNonce' => wp_create_nonce( 'videopress-content-nonce' ),
			),
			'jetpackStatus'          => array(
				'calypsoSlug' => ( new Status() )->get_site_suffix(),
			),
			'product'                => array(
				// Fed to `useProductCheckoutWorkflow` as the product to purchase.
				'slug' => self::VIDEOPRESS_PRODUCT_SLUG,
			),
			'siteData'               => array(
				'id'                    => Jetpack_Options::get_option( 'id' ),
				'title'                 => get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : get_site_url(),
				'adminUrl'              => esc_url_raw( admin_url() ),
				'slug'                  => is_string( $home_host ) ? $home_host : '',
				'gmtOffset'             => is_numeric( $gmt_offset ) ? (float) $gmt_offset : 0.0,
				'timezoneString'        => is_string( $timezone_string ) ? $timezone_string : '',
				'locale'                => str_replace( '_', '-', (string) get_locale() ),
				// Paid-tier capability check. Drives the free-tier UX (callout /
				// DataViews configuration) once designer input lands. Backed by
				// `Product::get_site_features_from_wpcom()`, which caches the WPCOM
				// `/sites/%d/features` response in a 15-second site transient. On a
				// cache miss this issues a synchronous WPCOM request that blocks
				// page rendering until it returns.
				'hasVideoPressAccess'   => self::has_videopress_access(),
				// False on WoA plans without VideoPress (e.g. Personal). Those sites can't
				// upload at all, so the dashboard must not describe them as the free plan.
				'isVideoPressEligible'  => self::is_videopress_eligible(),
				'isVideoPress1TB'       => self::has_videopress_feature( 'videopress-1tb-storage' ),
				'isVideoPressUnlimited' => self::has_videopress_feature( 'videopress-unlimited-storage' ),
			),
			'assets'                 => array(
				'buildUrl' => plugins_url( '../build/', __FILE__ ),
			),
			// Per-user preferences. Read from user meta so a dismissal holds in every browser.
			'currentUser'            => array(
				'onboardingSeen' => (bool) get_user_meta( get_current_user_id(), VideoPress_Rest_Api_V1_Settings::ONBOARDING_SEEN_META_KEY, true ),
			),
			// Feature gates mirrored from the PHP-side filters so the client can
			// hide gated UI without a round trip.
			'features'               => array(
				'chaptersEditor' => Admin_UI::is_chapters_editor_enabled(),
				'trimCut'        => Admin_UI::is_trim_cut_enabled(),
			),
			// Authoritative map of accepted upload types (extension => mimetype),
			// so the dashboard's drag-and-drop filter accepts exactly what the
			// VideoPress backend supports rather than guessing client-side.
			'allowedVideoExtensions' => Admin_UI::get_allowed_video_extensions(),
			// Product/pricing payload for the pre-connection upsell. Only
			// populated when the site isn't connected — the only time the
			// connection gate renders the upsell — so connected dashboards never
			// incur the synchronous WPCOM pricing request `get_pricing_data()`
			// makes. Skipped on WordPress.com Simple, where the connection gate is
			// bypassed (Simple sites are inherently wpcom-connected).
			'pricing'                => ( ( new Host() )->is_wpcom_simple() || ( new Connection_Manager() )->is_connected() ) ? null : $this->get_pricing_data(),
		);
	}

	/**
	 * Product description, feature list, and yearly price for the
	 * pre-connection upsell (a port of the legacy dashboard's pricing table).
	 *
	 * Backed by `Plan::get_product_price()`, which issues a synchronous WPCOM
	 * request, so this only runs for disconnected sites. Returns null when the
	 * product or price data isn't available (e.g. the WPCOM request fails), in
	 * which case the gate falls back to the plain connect screen.
	 *
	 * @return array|null The upsell payload, or null when it can't be built.
	 */
	private function get_pricing_data() {
		$site_product  = My_Jetpack_Products::get_product( 'videopress' );
		$product_price = Plan::get_product_price();

		// Plan::get_product_price() returns a WP_Error when the WPCOM products
		// request doesn't come back 200, and `isset()` on a non-ArrayAccess
		// object is a fatal in PHP 8 — so the array check has to come first.
		if ( ! is_array( $site_product ) || ! is_array( $product_price ) || ! isset( $product_price['yearly'] ) ) {
			return null;
		}

		return array(
			'title'    => isset( $site_product['description'] ) ? (string) $site_product['description'] : '',
			'features' => isset( $site_product['features'] ) ? array_values( (array) $site_product['features'] ) : array(),
			'yearly'   => $product_price['yearly'],
		);
	}

	/**
	 * Whether the site has any paid VideoPress feature flag active.
	 *
	 * Matches the active-features check used by the existing
	 * `videopress/v1/features` REST endpoint: any of the storage tiers
	 * counts as paid access. On WPCOM the legacy `videopress` slug also
	 * grants access.
	 *
	 * @return bool|null Null when site features could not be retrieved.
	 */
	public static function has_videopress_access() {
		$feature_slugs = array( 'videopress-1tb-storage', 'videopress-unlimited-storage' );
		if ( ( new Host() )->is_wpcom_platform() ) {
			$feature_slugs[] = 'videopress';
		}

		foreach ( $feature_slugs as $feature_slug ) {
			$has_feature = self::has_videopress_feature( $feature_slug );
			if ( null === $has_feature || $has_feature ) {
				return $has_feature;
			}
		}

		return false;
	}

	/**
	 * Whether the site's plan can upload VideoPress videos at all.
	 *
	 * Only WoA sites are gated by plan here. Elsewhere Current_Plan::supports()
	 * reports the free tier as available to every plan, so the check is true.
	 *
	 * @return bool
	 */
	public static function is_videopress_eligible() {
		if ( ! ( new Host() )->is_woa_site() ) {
			return true;
		}

		return (bool) Current_Plan::supports( 'videopress' );
	}

	/**
	 * Whether the named feature appears in the WPCOM active-features list.
	 *
	 * @param string $feature_slug Feature slug as returned by WPCOM (e.g. `videopress-1tb-storage`).
	 * @return bool|null Null when site features could not be retrieved.
	 */
	private static function has_videopress_feature( $feature_slug ) {
		if ( ( new Host() )->is_wpcom_simple() ) {
			return function_exists( 'wpcom_site_has_feature' ) && (bool) wpcom_site_has_feature( $feature_slug );
		}

		$features = Product::get_site_features_from_wpcom();

		if ( is_wp_error( $features ) ) {
			return null;
		}

		$active = $features['active'] ?? array();

		return in_array( $feature_slug, $active, true );
	}

	/**
	 * Render the initial state into a JavaScript variable.
	 *
	 * @return string
	 */
	public function render() {
		return 'var JPVIDEOPRESS_INITIAL_STATE=' . wp_json_encode( $this->get_data(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . ';';
	}
}
