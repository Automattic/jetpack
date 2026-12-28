<?php
/**
 * Gift banner for the wp-admin Dashboard.
 *
 * Points admins of Simple and Atomic sites to gifting a WordPress.com site.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Common;
use Automattic\Jetpack\Status\Host;

/**
 * Whether the current user should see the gift banner.
 *
 * @return bool
 */
function wpcom_should_show_gift_banner() {
	return current_user_can( 'manage_options' )
		&& ! get_option( 'wpcom_is_staging_site' )
		&& ! get_user_meta( get_current_user_id(), 'wpcom_gift_banner_dismissed', true );
}

/**
 * Renders the gift banner. Its script shows it, unless the AI assistant banner is showing.
 */
function wpcom_render_gift_banner() {
	$cta_url = 'https://wordpress.com/gift-a-website/';
	if ( function_exists( 'localized_wpcom_url' ) ) {
		$cta_url = localized_wpcom_url( $cta_url );
	}
	?>
	<div id="wpcom-gift-banner" class="notice is-dismissible" style="border-left-color: #3858E9;" data-nonce="<?php echo esc_attr( wp_create_nonce( 'dismiss_wpcom_gift_banner' ) ); ?>" hidden>
		<div class="wpcom-gift-banner__layout">
			<svg width="24" height="24" viewBox="0 0 400 400" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
				<path d="M391.528 188.061L309.455 159.75C276.997 148.597 251.403 123.003 240.25 90.5451L211.939 8.47185C208.079 -2.82395 191.921 -2.82395 188.061 8.47185L159.75 90.5451C148.597 123.003 123.003 148.597 90.5451 159.75L8.47185 188.061C-2.82395 191.921 -2.82395 208.079 8.47185 211.939L90.5451 240.25C123.003 251.403 148.597 276.997 159.75 309.455L188.061 391.528C191.921 402.824 208.079 402.824 211.939 391.528L240.25 309.455C251.403 276.997 276.997 251.403 309.455 240.25L391.528 211.939C402.824 208.079 402.824 191.921 391.528 188.061ZM295.728 206.077L254.692 220.232C238.391 225.809 225.666 238.677 220.089 254.835L205.934 295.871C203.932 301.591 195.925 301.591 193.923 295.871L179.768 254.835C174.191 238.534 161.323 225.809 145.165 220.232L104.129 206.077C98.4093 204.075 98.4093 196.068 104.129 194.066L145.165 179.911C161.466 174.334 174.191 161.466 179.768 145.308L193.923 104.272C195.925 98.5523 203.932 98.5523 205.934 104.272L220.089 145.308C225.666 161.609 238.534 174.334 254.692 179.911L295.728 194.066C301.448 196.068 301.448 204.075 295.728 206.077Z" fill="#3858E9"/>
			</svg>
			<div class="wpcom-gift-banner__body">
				<div class="wpcom-gift-banner__text">
					<strong><?php esc_html_e( 'Gift a place on the web', 'jetpack-mu-wpcom' ); ?></strong><br>
					<?php esc_html_e( 'Give someone special a site on WordPress.com to share their passions, tell their story, or bring their big idea to life.', 'jetpack-mu-wpcom' ); ?>
				</div>
				<a href="<?php echo esc_url( $cta_url ); ?>" class="button-secondary" target="_blank" rel="noreferrer">
					<?php esc_html_e( 'Learn more', 'jetpack-mu-wpcom' ); ?>
				</a>
			</div>
		</div>
	</div>
	<style>
		#wpcom-gift-banner[hidden] {
			display: none;
		}
		#wpcom-gift-banner .wpcom-gift-banner__layout {
			display: flex;
			align-items: center;
			gap: 16px;
			padding: 4px 0;
		}
		#wpcom-gift-banner .wpcom-gift-banner__layout > svg {
			flex-shrink: 0;
		}
		#wpcom-gift-banner .wpcom-gift-banner__body {
			display: flex;
			align-items: center;
			gap: 16px;
			flex: 1;
		}
		#wpcom-gift-banner .wpcom-gift-banner__text {
			flex: 1;
		}
		#wpcom-gift-banner .button-secondary {
			white-space: nowrap;
		}
		#wpcom-gift-banner .notice-dismiss {
			top: 50%;
			transform: translateY(-50%);
		}
		#wpcom-gift-banner .notice-dismiss:before {
			content: "\2715";
			font-family: inherit;
			color: #787c82;
			background: none;
		}
		@media ( max-width: 782px ) {
			#wpcom-gift-banner .wpcom-gift-banner__layout {
				align-items: flex-start;
				gap: 8px;
			}
			#wpcom-gift-banner .wpcom-gift-banner__layout > svg {
				width: 18px;
				height: 18px;
				margin-top: 4px;
			}
			#wpcom-gift-banner .wpcom-gift-banner__body {
				flex-direction: column;
				align-items: flex-start;
				gap: 12px;
			}
			#wpcom-gift-banner .wpcom-gift-banner__text {
				font-size: 13px;
				line-height: 1.5;
			}
			#wpcom-gift-banner .wpcom-gift-banner__text strong {
				font-size: 14px;
			}
			#wpcom-gift-banner .notice-dismiss {
				top: 8px;
				transform: none;
			}
		}
	</style>
	<?php
}

/**
 * Adds the gift banner to the Dashboard screen.
 *
 * @param WP_Screen $screen The current screen.
 */
function wpcom_maybe_add_gift_banner( $screen ) {
	if ( 'dashboard' !== $screen->id || ! wpcom_should_show_gift_banner() ) {
		return;
	}

	add_action( 'admin_notices', 'wpcom_render_gift_banner', 1 );

	$handle = jetpack_mu_wpcom_enqueue_assets( 'wpcom-gift-banner', array( 'js' ) );
	Common\wpcom_enqueue_tracking_scripts( $handle );
	wp_localize_script(
		$handle,
		'wpcomGiftBanner',
		array(
			'trackProps' => array(
				'site_type' => ( new Host() )->is_wpcom_simple() ? 'simple' : 'atomic',
			),
		)
	);
}
add_action( 'current_screen', 'wpcom_maybe_add_gift_banner' );

/**
 * AJAX handler to dismiss the gift banner.
 */
function wpcom_dismiss_gift_banner() {
	check_ajax_referer( 'dismiss_wpcom_gift_banner', 'nonce' );
	update_user_meta( get_current_user_id(), 'wpcom_gift_banner_dismissed', 1 );
	wp_send_json_success( null, 200, JSON_UNESCAPED_SLASHES );
}
add_action( 'wp_ajax_dismiss_wpcom_gift_banner', 'wpcom_dismiss_gift_banner' );
