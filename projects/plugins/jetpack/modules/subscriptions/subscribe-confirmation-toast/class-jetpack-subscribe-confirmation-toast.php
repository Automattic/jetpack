<?php
/**
 * Shows a confirmation toast when a page loads with ?blogsub=confirmed.
 *
 * @package automattic/jetpack
 * @since $$next-version$$
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Jetpack_Subscribe_Confirmation_Toast class.
 *
 * @since $$next-version$$
 */
class Jetpack_Subscribe_Confirmation_Toast {
	/**
	 * Asset handle used for the toast stylesheet and script.
	 *
	 * @var string
	 */
	const ASSET_HANDLE = 'jetpack-subscribe-confirmation-toast';

	/**
	 * Singleton instance.
	 *
	 * @var Jetpack_Subscribe_Confirmation_Toast|null
	 */
	private static $instance;

	/**
	 * Initialize the singleton instance.
	 *
	 * @since $$next-version$$
	 *
	 * @return Jetpack_Subscribe_Confirmation_Toast
	 */
	public static function init() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register frontend hooks.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		// After redirect_canonical(), so canonical redirects still see the original URL.
		add_action( 'template_redirect', array( $this, 'strip_blogsub_from_request_uri' ), 99 );
		add_action( 'wp_footer', array( $this, 'render_toast' ) );
	}

	/**
	 * Remove `blogsub` from the request URI before the template renders.
	 *
	 * Pagination links (`get_pagenum_link()`) and Infinite Scroll's history parameters copy the current
	 * query string, so a "next page" link would otherwise carry `blogsub=confirmed` and show the toast
	 * again. `$_GET['blogsub']` is left alone so the toast still renders.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public function strip_blogsub_from_request_uri() {
		if ( ! $this->should_show_toast() || ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Only the blogsub pair is removed; the rest stays as received.
		$_SERVER['REQUEST_URI'] = self::remove_blogsub_query_arg( $_SERVER['REQUEST_URI'] );
	}

	/**
	 * Remove every `blogsub` parameter from a URI without re-encoding the others, unlike `remove_query_arg()`.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $uri Request URI, e.g. `/page/?utm_source=x&blogsub=confirmed`.
	 * @return string
	 */
	public static function remove_blogsub_query_arg( $uri ) {
		$parts = explode( '?', $uri, 2 );
		if ( ! isset( $parts[1] ) ) {
			return $uri;
		}

		$kept = array_filter(
			explode( '&', $parts[1] ),
			static function ( $part ) {
				return '' !== $part && 'blogsub' !== rawurldecode( explode( '=', $part, 2 )[0] );
			}
		);

		return $kept ? $parts[0] . '?' . implode( '&', $kept ) : $parts[0];
	}

	/**
	 * Whether the confirmation toast should show on this request.
	 *
	 * @since $$next-version$$
	 *
	 * @return bool
	 */
	public function should_show_toast() {
		if ( is_admin() || is_feed() || is_embed() || is_customize_preview() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check for preview or banner-suppression flags.
		if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) || isset( $_GET['theme_preview'] ) || isset( $_GET['customize_preview'] ) || isset( $_GET['hide_banners'] ) ) {
			return false;
		}

		return self::is_blogsub_confirmed();
	}

	/**
	 * Whether the request carries `?blogsub=confirmed`, the flag set by the subscription confirmation redirect.
	 *
	 * @since $$next-version$$
	 *
	 * @return bool
	 */
	public static function is_blogsub_confirmed() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact allowlist match against the static string 'confirmed'.
		return isset( $_GET['blogsub'] ) && is_string( $_GET['blogsub'] ) && 'confirmed' === strtolower( wp_unslash( $_GET['blogsub'] ) );
	}

	/**
	 * Build the plain-text confirmation message for the current site.
	 *
	 * @since $$next-version$$
	 *
	 * @return string
	 */
	public function get_message() {
		$site_name = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
		if ( '' === $site_name ) {
			return __( "You're now subscribed", 'jetpack' );
		}

		/* translators: %s is the site title. */
		return sprintf( __( "You're now subscribed to %s", 'jetpack' ), $site_name );
	}

	/**
	 * Enqueue the toast stylesheet and dismiss script when the toast is shown.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->should_show_toast() ) {
			return;
		}

		wp_enqueue_style(
			self::ASSET_HANDLE,
			plugins_url( 'subscribe-confirmation-toast.css', __FILE__ ),
			array(),
			JETPACK__VERSION
		);

		wp_enqueue_script(
			self::ASSET_HANDLE,
			plugins_url( 'subscribe-confirmation-toast.js', __FILE__ ),
			array(),
			JETPACK__VERSION,
			true
		);
	}

	/**
	 * Render the confirmation toast markup in the page footer.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public function render_toast() {
		if ( ! $this->should_show_toast() ) {
			return;
		}

		// Ensure assets still enqueue if a loader requires views.php after wp_enqueue_scripts.
		$this->enqueue_assets();

		$message = $this->get_message();
		/* translators: %s is the subscription confirmation message. */
		$dismiss_label = sprintf( __( '%s. Dismiss notification', 'jetpack' ), $message );
		?>
		<div class="jetpack-subscribe-confirmation-toast">
			<span class="jetpack-subscribe-confirmation-toast__live-region" role="status" aria-live="polite" aria-atomic="true"></span>
			<button type="button" class="jetpack-subscribe-confirmation-toast__button" aria-label="<?php echo esc_attr( $dismiss_label ); ?>"><?php echo esc_html( $message ); ?></button>
		</div>
		<?php
	}
}

Jetpack_Subscribe_Confirmation_Toast::init();
