<?php
/**
 * Coming Soon
 *
 * @package A8C\FSE\Coming_soon
 */

namespace A8C\FSE\Coming_soon;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;

require_once __DIR__ . '/../../utils.php';

/**
 * Determines whether the coming soon page should be shown.
 *
 * @return boolean
 */
function should_show_coming_soon_page() {
	if ( ! is_singular() && ! is_archive() && ! is_search() && ! is_front_page() && ! is_home() && ! is_404() ) {
		return false;
	}

	$share_code = get_share_code();
	if ( is_accessed_by_valid_share_link( $share_code ) ) {
		track_preview_link_event( get_share_visit_properties() );
		$secure = is_ssl();
		// SameSite=None lets the share link keep working when the site is previewed in a cross-site iframe.
		setcookie(
			'wp_share_code',
			$share_code,
			array(
				'expires'  => time() + 3600,
				'path'     => '/',
				'secure'   => $secure,
				'httponly' => true,
				'samesite' => $secure ? 'None' : 'Lax',
			)
		);
		return false;
	}

	$should_show = ( (int) get_option( 'wpcom_public_coming_soon' ) === 1 );

	// Everyone from Administrator to Subscriber will be able to see the site.
	// See https://wordpress.org/support/article/roles-and-capabilities/ for all roles and capabilities.
	// We can update to `edit_post` to be stricter, or open it up as an editable feature.
	if ( is_user_logged_in() && current_user_can( 'read' ) ) {
		$should_show = false;
	}

	// Allow folks to hook into this method to set their own rules.
	// We'll use to on WordPress.com to check further user privileges.
	$should_show = apply_filters( 'a8c_show_coming_soon_page', $should_show );

	if ( $should_show && is_unlaunched_big_sky_site_seen_from_a8c_proxy() ) {
		// A cached copy would show the unlaunched site to regular visitors.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		add_action( 'wp_footer', __NAMESPACE__ . '\render_unlaunched_site_banner' );
		return false;
	}

	return $should_show;
}

/**
 * Whether an Automattician on the a8c proxy is opening an unlaunched Big Sky site on WordPress.com on Atomic.
 *
 * Lets us look at the Big Sky builds customers never launched, without a support session.
 * WordPress.com writes `big_sky_enable` when it turns Big Sky on, so a missing option means no.
 *
 * @return bool
 */
function is_unlaunched_big_sky_site_seen_from_a8c_proxy() {
	if ( ! Constants::is_true( 'AT_PROXIED_REQUEST' ) || ! is_woa_site() ) {
		return false;
	}

	if ( '1' !== (string) get_option( 'big_sky_enable' ) ) {
		return false;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only switch back to the Coming Soon page.
	return ! isset( $_GET['wpcom_show_coming_soon'] );
}

/**
 * Render the banner that tells an Automattician the site is not launched.
 *
 * @return void
 */
function render_unlaunched_site_banner() {
	$coming_soon_url = add_query_arg( 'wpcom_show_coming_soon', '1' );
	?>
	<div role="status" style="position:fixed;inset:auto 16px 16px 16px;z-index:100000;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:12px 16px;border-radius:8px;background:#1e1e1e;color:#fff;font:14px/1.4 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;box-shadow:0 4px 16px rgba(0,0,0,.3);">
		<span>
			<strong><?php esc_html_e( 'This site is not launched.', 'jetpack-mu-wpcom' ); ?></strong>
			<?php esc_html_e( 'You see it because you are on the Automattic proxy. Visitors see Coming Soon.', 'jetpack-mu-wpcom' ); ?>
		</span>
		<a href="<?php echo esc_url( $coming_soon_url ); ?>" style="padding:6px 12px;border-radius:4px;background:#fff;color:#1e1e1e;text-decoration:none;font-weight:600;"><?php esc_html_e( 'See what visitors see', 'jetpack-mu-wpcom' ); ?></a>
	</div>
	<?php
}

/**
 * Gets share code from URL or Cookie.
 *
 * @return string
 */
function get_share_code() {
	if ( isset( $_GET['share'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- No data written to site, used in conditionally displaying coming-soon page and adding robots headers.
		return sanitize_key( wp_unslash( $_GET['share'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- No data written to site, used in conditionally displaying coming-soon page and adding robots headers.
	} elseif ( isset( $_COOKIE['wp_share_code'] ) ) {
		return sanitize_key( wp_unslash( $_COOKIE['wp_share_code'] ) );
	}
	return '';
}

/**
 * Determines whether the coming soon page should be bypassed.
 *
 * It checks if share code is provided as GET parameter, or as a cookie.
 * Then it validates the code against blog option, and if sharing code is valid,
 * it allows bypassing the Coming Soon page.
 *
 * @param string $share_code Share code to check against blog option value.
 *
 * @return bool
 */
function is_accessed_by_valid_share_link( $share_code ) {
	$preview_links_option = get_option( 'wpcom_public_preview_links' );

	if ( ! is_array( $preview_links_option ) || array() === $preview_links_option || ! $share_code ) {
		return false;
	}

	if ( ! in_array( $share_code, array_column( $preview_links_option, 'code' ), true ) ) {
		return false;
	}

	return true;
}

/**
 * Add X-Robots-Tag header to prevent from indexing page that includes share code.
 *
 * @param array $headers Headers.
 * @return array Headers.
 */
function maybe_add_x_robots_headers( $headers ) {
	if ( get_share_code() ) {
		$headers['X-Robots-Tag'] = 'noindex, nofollow';
	}
	return $headers;
}
add_filter( 'wp_headers', __NAMESPACE__ . '\maybe_add_x_robots_headers' );

/**
 * Describes how a share link visit reached the site.
 *
 * A visit whose code came from the URL without the cookie, referred by a page of this site, is one
 * where the browser dropped the share cookie between pages.
 *
 * @return array Tracks event properties.
 */
function get_share_visit_properties() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only, used for analytics.
	$referer_host = wp_parse_url( (string) wp_get_raw_referer(), PHP_URL_HOST );

	return array(
		'share_source'   => isset( $_GET['share'] ) ? 'url' : 'cookie',
		'has_cookie'     => isset( $_COOKIE['wp_share_code'] ),
		'from_same_site' => strtolower( (string) $referer_host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
		'sec_fetch_dest' => isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '',
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

/**
 * Track site preview event.
 *
 * @param array $properties The event properties.
 * @return void
 */
function track_preview_link_event( $properties = array() ) {
	$event_name = 'wpcom_site_previewed';
	if ( function_exists( 'wpcomsh_record_tracks_event' ) ) {
		wpcomsh_record_tracks_event( $event_name, $properties );
	} else {
		require_lib( 'tracks/client' );
		tracks_record_event( get_current_user_id(), $event_name, $properties );
	}
}

/**
 * Returns the WP.com logo
 *
 * @return string
 */
function coming_soon_share_image() {
	return 'https://s1.wp.com/home.logged-out/images/wpcom-og-image.jpg';
}

/**
 * Renders a fallback coming soon page
 */
function render_fallback_coming_soon_page() {
	if ( ! defined( 'GRAVATAR_HOVERCARDS__DISABLE' ) ) {
		define( 'GRAVATAR_HOVERCARDS__DISABLE', true );
	}

	// Disable WP scripts, likes, social og meta, cookie banner.
	remove_action( 'wp_enqueue_scripts', 'wpcom_actionbar_enqueue_scripts', 101 );
	add_filter( 'jetpack_action_bar_enabled', '__return_false' );
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_head', 'header_js', 5 );
	remove_action( 'wp_head', 'global_css', 5 );
	remove_action( 'wp_footer', 'stats_footer', 101 );
	add_filter( 'infinite_scroll_archive_supported', '__return_false', 99 ); // Disable infinite scroll feature.
	add_filter( 'jetpack_disable_eu_cookie_law_widget', '__return_true', 1 );
	add_filter( 'wpcom_disable_logged_out_follow', '__return_true', 10, 1 ); // Disable follow actionbar.
	add_filter( 'wpl_is_enabled_sitewide', '__return_false', 10, 1 ); // Disable likes.
	add_filter( 'woocommerce_demo_store', '__return_false' ); // Prevent the the wocommerce demo store notice from displaying.
	add_filter( 'jetpack_open_graph_image_default', __NAMESPACE__ . '\coming_soon_share_image' ); // Set the default OG image.
	add_filter( 'jetpack_twitter_cards_image_default', __NAMESPACE__ . '\coming_soon_share_image' ); // Set the default Twitter Card image.
	wp_enqueue_style( 'recoleta-font', '//s1.wp.com/i/fonts/recoleta/css/400.min.css', array(), Jetpack_Mu_Wpcom::PACKAGE_VERSION );

	// The page is not the site, so the theme's and plugins' styles would only restyle it.
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\dequeue_site_styles', PHP_INT_MAX );
	add_action( 'wp_footer', __NAMESPACE__ . '\dequeue_site_styles', 19 );
	remove_action( 'wp_head', 'wp_custom_css_cb', 101 );

	include __DIR__ . '/fallback-coming-soon-page.php';
}

/**
 * Keeps only the styles the coming soon page itself needs, plus the admin bar's for logged-in viewers
 * and the debug bar's, which hosts such as WordPress.com on Atomic print over the page for their staff.
 *
 * Runs again before the footer prints late styles, as styles such as global styles are also enqueued there.
 */
function dequeue_site_styles() {
	$styles        = wp_styles();
	$styles->queue = array_values( array_intersect( $styles->queue, array( 'recoleta-font', 'admin-bar', 'dashicons', 'debug-bar' ) ) );
}

/**
 * This filter makes sure it's possible to fetch `wpcom_public_coming_soon` option via public-api.wordpress.com.
 *
 * @param object $options array Retrieved site options, ready to be returned as API respomnse.
 *
 * @return array current value of `wpcom_public_coming_soon`
 */
function add_public_coming_soon_to_settings_endpoint_get( $options ) {
	$wpcom_public_coming_soon            = (int) get_option( 'wpcom_public_coming_soon' );
	$options['wpcom_public_coming_soon'] = $wpcom_public_coming_soon;

	return $options;
}
add_filter( 'site_settings_endpoint_get', __NAMESPACE__ . '\add_public_coming_soon_to_settings_endpoint_get' );

/**
 * This filter makes sure it's possible to change `wpcom_public_coming_soon` option via public-api.wordpress.com.
 *
 * @param object $input Filtered POST input.
 * @param object $unfiltered_input Raw and unfiltered POST input.
 *
 * @return mixed
 */
function add_public_coming_soon_to_settings_endpoint_post( $input, $unfiltered_input ) {
	if ( is_array( $unfiltered_input ) && array_key_exists( 'wpcom_public_coming_soon', $unfiltered_input ) ) {
		$input['wpcom_public_coming_soon'] = (int) $unfiltered_input['wpcom_public_coming_soon'];

		// Avoid updating the value of the `wpcom_public_coming_soon` if the request wants to change the option.
		remove_action( 'update_option_blog_public', __NAMESPACE__ . '\disable_coming_soon_on_privacy_change', 10 );
	}
	return $input;
}
add_filter( 'rest_api_update_site_settings', __NAMESPACE__ . '\add_public_coming_soon_to_settings_endpoint_post', 10, 2 );

/**
 * Launch the site when the privacy mode changes from public-not-indexed
 * This can happen due to clicking the launch button from the banner
 * Or due to manually updating the setting in wp-admin or calypso settings page.
 *
 * @param  string $old_value the old value of blog_public.
 * @param  string $value     the new value of blog_public.
 * @return bool              whether an update occurred.
 */
function disable_coming_soon_on_privacy_change( $old_value, $value ) {
	if ( 0 !== (int) $old_value || 0 === (int) $value ) {
		// Do nothing if not moving from public-not-indexed.
		return false;
	}
	update_option( 'wpcom_public_coming_soon', 0 );
	return true;
}
add_action( 'update_option_blog_public', __NAMESPACE__ . '\disable_coming_soon_on_privacy_change', 10, 2 );

/**
 * Adds the `wpcom_public_coming_soon` option to new sites  if requested by the client.
 *
 * @param int    $blog_id    Blog ID.
 * @param int    $user_id    User ID.
 * @param string $domain     Site domain.
 * @param string $path       Site path.
 * @param int    $network_id Network ID. Only relevant on multi-network installations.
 * @param array  $meta       Meta data. Used to set initial site options.
 * @return bool              whether an update occurred.
 */
function add_option_to_new_site( $blog_id, $user_id, $domain, $path, $network_id, $meta ) {
	if ( isset( $meta['public'] )
		&& 0 === $meta['public']
		&& isset( $meta['options']['wpcom_public_coming_soon'] )
		&& 1 === (int) $meta['options']['wpcom_public_coming_soon']
	) {
		if ( function_exists( 'add_blog_option' ) ) {
			add_blog_option( $blog_id, 'wpcom_public_coming_soon', 1 );
		}
		return true;
	}
	return false;
}

add_action( 'wpmu_new_blog', __NAMESPACE__ . '\add_option_to_new_site', 10, 6 );

/**
 * Decides whether to render to the site's coming soon page and performs
 * the render.
 *
 * @param string $template The template to render.
 */
function coming_soon_page( $template ) {
	if ( ! should_show_coming_soon_page() ) {
		return $template;
	}

	render_fallback_coming_soon_page();
	die( 0 );
}
add_filter( 'template_include', __NAMESPACE__ . '\coming_soon_page' );
