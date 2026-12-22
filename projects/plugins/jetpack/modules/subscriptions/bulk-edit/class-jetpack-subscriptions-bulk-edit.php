<?php
/**
 * Bulk Edit newsletter email guard and UI for the Posts list table.
 *
 * @package automattic/jetpack
 * @since $$next-version$$
 */

use Automattic\Jetpack\Status\Host;
use Automattic\Jetpack\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/** Protects against accidental subscriber email floods when bulk-publishing posts. */
class Jetpack_Subscriptions_Bulk_Edit {

	/** Register Bulk Edit hooks in WP Admin. */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_footer', array( __CLASS__, 'render' ) );
		add_action( 'check_admin_referer', array( __CLASS__, 'guard_bulk_publish' ), 10, 2 );
	}

	/** Enqueue the Bulk Edit script and print the hidden warning box on the Posts screen. */
	public static function render() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-post' !== $screen->id || ! current_user_can( 'publish_posts' ) || ! get_option( 'wpcom_newsletter_send_default', true ) ) {
			return;
		}
		wp_enqueue_script( 'jetpack-subscriptions-bulk-edit', plugins_url( 'bulk-edit.js', __FILE__ ), array( 'inline-edit-post', 'wp-a11y', 'wp-api-fetch' ), JETPACK__VERSION, true );
		$count = '<span class="jp-bulk-email-count"></span>';
		$allow = array( 'span' => array( 'class' => true ) );
		?>
		<div id="jp-bulk-email" class="notice notice-warning inline" style="clear:both" hidden>
			<div data-jp-bulk-mode="multiple" hidden>
				<p><?php esc_html_e( "These posts won't be emailed to your subscribers unless you check the box below.", 'jetpack' ); ?></p>
				<p><label><input type="hidden" name="jetpack_bulk_email" value="skip" disabled /><input type="checkbox" name="jetpack_bulk_email" value="send" disabled /> <?php esc_html_e( 'Send a separate email for each post', 'jetpack' ); ?></label></p>
				<p><?php /* translators: %s is the number of unpublished posts selected to publish. */ echo wp_kses( sprintf( __( 'Posts to publish: %s', 'jetpack' ), $count ), $allow ); ?></p>
			</div>
			<div data-jp-bulk-mode="single" hidden>
				<p><?php esc_html_e( 'This post will be emailed to your subscribers unless you check the box below.', 'jetpack' ); ?></p>
				<p><label><input type="hidden" name="jetpack_bulk_email" value="send" disabled /><input type="checkbox" name="jetpack_bulk_email" value="skip" disabled /> <?php esc_html_e( "Don't email subscribers", 'jetpack' ); ?></label></p>
			</div>
			<p data-jp-bulk-subs hidden><?php /* translators: %s is the number of email subscribers on the site. */ echo wp_kses( sprintf( __( 'Total email subscribers: %s', 'jetpack' ), '<span></span>' ), $allow ); ?></p>
		</div>
		<?php
	}

	/**
	 * Guard a verified bulk-publish request and record its outcome on shutdown.
	 *
	 * @param string    $action Nonce action being verified.
	 * @param false|int $result Nonce verification result.
	 */
	public static function guard_bulk_publish( $action, $result ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified by check_admin_referer() before this action fires.
		if (
			'bulk-posts' !== $action || ! $result || empty( $_REQUEST['bulk_edit'] ) || empty( $_REQUEST['post'] )
			|| ! isset( $_REQUEST['_status'] ) || ! is_string( $_REQUEST['_status'] ) || 'publish' !== sanitize_key( wp_unslash( $_REQUEST['_status'] ) )
			|| ! current_user_can( 'publish_posts' ) || ! get_option( 'wpcom_newsletter_send_default', true )
		) {
			return;
		}
		$ids = array();
		foreach ( array_unique( array_map( 'absint', (array) wp_unslash( $_REQUEST['post'] ) ) ) as $id ) {
			$post = $id > 0 && current_user_can( 'edit_post', $id ) ? get_post( $id ) : null;
			if ( $post && 'post' === $post->post_type && ! in_array( $post->post_status, array( 'publish', 'trash', 'auto-draft' ), true ) ) {
				$ids[] = $id;
			}
		}
		$default   = count( $ids ) >= 2 ? 'skip' : 'send';
		$requested = isset( $_REQUEST['jetpack_bulk_email'] ) && is_string( $_REQUEST['jetpack_bulk_email'] ) ? sanitize_key( wp_unslash( $_REQUEST['jetpack_bulk_email'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$choice = in_array( $requested, array( 'send', 'skip' ), true ) ? $requested : $default;

		$skip = static function ( $post_id, $data ) use ( $ids ) {
			if ( in_array( (int) $post_id, $ids, true ) && in_array( $data['post_status'] ?? '', array( 'publish', 'future' ), true ) ) {
				update_post_meta( (int) $post_id, '_jetpack_dont_email_post_to_subs', 1 );
			}
		};
		if ( 'skip' === $choice ) {
			add_action( 'pre_post_update', $skip, 10, 2 );
		}

		$track = static function ( $updated ) use ( $ids, $choice, $default, $skip, &$track ) {
			remove_action( 'pre_post_update', $skip );
			remove_action( 'bulk_edit_posts', $track );
			$count = 0;
			foreach ( array_intersect( $ids, array_map( 'absint', (array) $updated ) ) as $id ) {
				if ( 'publish' === get_post_status( $id ) ) {
					++$count;
				}
			}
			if ( $count > 0 ) {
				$props  = array(
					'post_count'      => $count,
					'email_action'    => 'skip' === $choice ? 'skipped' : 'sent',
					'changed_default' => $choice !== $default,
				);
				$record = static function () use ( $props ) {
					// Atomic sites may not have the Jetpack terms option set, so Tracking alone would drop the event.
					if ( function_exists( 'wpcomsh_record_tracks_event' ) ) {
						wpcomsh_record_tracks_event( 'jetpack_newsletter_bulk_publish', $props );
						return;
					}
					if ( ! ( new Host() )->is_wpcom_simple() ) {
						( new Tracking() )->record_user_event( 'newsletter_bulk_publish', $props );
						return;
					}
					if ( ! function_exists( 'tracks_record_event' ) && function_exists( 'require_lib' ) ) {
						require_lib( 'tracks/client' );
					}
					if ( function_exists( 'tracks_record_event' ) ) {
						tracks_record_event( wp_get_current_user(), 'jetpack_newsletter_bulk_publish', $props );
					}
				};
				add_action( 'shutdown', $record );
			}
		};
		add_action( 'bulk_edit_posts', $track );
	}
}
