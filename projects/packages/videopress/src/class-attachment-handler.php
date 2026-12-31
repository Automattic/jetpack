<?php
/**
 * VideoPress Attachment_Handler
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Current_Plan;
use Jetpack_Options;
use WP_Error;
use WP_Post;

/**
 * VideoPress Attachment_Handler class.
 */
class Attachment_Handler {

	/**
	 * Seconds to wait for WordPress.com to delete a video; it often takes close to 10, the Connection client's default.
	 */
	const DELETE_TIMEOUT = 60;

	/**
	 * Why the last VideoPress delete in this request was blocked, if it was.
	 *
	 * @var string|null
	 */
	private static $delete_error = null;

	/**
	 * Initializer
	 *
	 * This method should be called only once by the Initializer class. Do not call this method again.
	 */
	public static function init() {

		if ( ! Status::is_active() ) {
			return;
		}

		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'maybe_get_attached_url_for_videopress' ), 10, 2 );
		add_filter( 'get_attached_file', array( __CLASS__, 'maybe_get_attached_url_for_videopress' ), 10, 2 );

		if ( Current_Plan::supports( 'videopress' ) ) {
			add_filter( 'upload_mimes', array( __CLASS__, 'add_video_upload_mimes' ), 999 );
		}

		add_filter( 'pre_delete_attachment', array( __CLASS__, 'delete_video_wpcom' ), 10, 2 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'explain_rest_delete_failure' ) );
		add_filter( 'wp_mime_type_icon', array( __CLASS__, 'wp_mime_type_icon' ), 10, 3 );
		add_filter( 'wp_video_extensions', array( __CLASS__, 'add_videopress_extenstion' ) );

		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'conversion_failure_field' ), 10, 2 );
		add_filter( 'wp_prepare_attachment_for_js', array( __CLASS__, 'prepare_attachment_for_js' ) );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'ajax_query_attachments_args' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'media_list_table_query' ) );

		add_filter( 'user_has_cap', array( __CLASS__, 'disable_delete_if_disconnected' ), 10, 3 );

		add_action( 'admin_print_scripts-upload.php', array( __CLASS__, 'enqueue_media_library_poll' ) );
		add_action( 'admin_print_scripts-upload.php', array( __CLASS__, 'enqueue_media_library_bulk_delete' ) );
		add_action( 'admin_print_styles-upload.php', array( __CLASS__, 'enqueue_media_library_styles' ) );
		add_filter( 'heartbeat_received', array( __CLASS__, 'heartbeat_received' ), 10, 2 );
	}

	/**
	 * Returns the VideoPress URL for the give post id, otherwise returns the provided default.
	 *
	 * This is an attachment-based filter handler.
	 *
	 * @param string $default The default return value if post id is not a VideoPress video.
	 * @param int    $post_id The post id for the current attachment.
	 */
	public static function maybe_get_attached_url_for_videopress( $default, $post_id ) {
		$videopress_url = videopress_get_attachment_url( $post_id );

		if ( null !== $videopress_url ) {
			return $videopress_url;
		}

		return $default;
	}

	/**
	 * Makes sure that all video mimes are added in, as multi site installs can remove them.
	 *
	 * @param array $existing_mimes Mime types to extend/filter.
	 * @return array
	 */
	public static function add_video_upload_mimes( $existing_mimes = array() ) {
		$mime_types  = wp_get_mime_types();
		$video_types = array_filter( $mime_types, array( __CLASS__, 'filter_video_mimes' ) );

		foreach ( $video_types as $key => $value ) {
			$existing_mimes[ $key ] = $value;
		}

		// Make sure that videopress mimes are considered videos.
		$existing_mimes['videopress'] = 'video/videopress';

		return $existing_mimes;
	}

	/**
	 * Filter designed to get rid of non video mime types.
	 *
	 * @param string $value Mime type to filter.
	 * @return int
	 */
	public static function filter_video_mimes( $value ) {
		return preg_match( '@^video/@', $value );
	}

	/**
	 * Attempts to delete a VideoPress video from wp.com.
	 * Will block the deletion from continuing if certain errors return from the wp.com API.
	 *
	 * @param bool|null $delete Short-circuit value from earlier filters; null by default (unused).
	 * @param WP_Post   $post   The post object.
	 *
	 * @return null|false null if deletion should continue, false to block it.
	 */
	public static function delete_video_wpcom( $delete, $post ) {
		if ( ! is_videopress_attachment( $post->ID ) ) {
			return null;
		}
		self::$delete_error = null;

		$guid = get_post_meta( $post->ID, 'videopress_guid', true );
		// WordPress.com is never asked to delete a GUID that fails this check.
		if ( empty( $guid ) || ! Utils::attachment_has_guid( $post->ID, $guid ) ) {
			self::delete_video_poster_attachment( $post->ID );
			return null;
		}

		// Phone home and have wp.com delete the VideoPress entry and files.
		$wpcom_response = Client::wpcom_json_api_request_as_blog(
			sprintf( '/videos/%s/delete', $guid ),
			'1.1',
			array(
				'method'  => 'POST',
				'timeout' => self::DELETE_TIMEOUT,
			),
			array( 'user_id' => get_current_user_id() )
		);

		// Return false, not the WP_Error: core treats any truthy value as a successful delete.
		if ( is_wp_error( $wpcom_response ) ) {
			self::$delete_error = __( 'WordPress.com did not confirm that the video was deleted, so it was kept. Try again.', 'jetpack-videopress-pkg' );
			return false;
		}

		// Upon success or a 404 (video already deleted on wp.com), return null to allow the deletion to continue.
		if ( 200 === $wpcom_response['response']['code'] || 404 === $wpcom_response['response']['code'] ) {
			self::delete_video_poster_attachment( $post->ID );
			return null;
		}

		// The site can't delete a video that WordPress.com keeps under another site, so only its own copy goes.
		if ( in_array( (int) $wpcom_response['response']['code'], array( 401, 403 ), true ) && self::belongs_to_another_site( $guid ) ) {
			self::delete_video_poster_attachment( $post->ID );
			return null;
		}

		// Otherwise we stop the deletion from proceeding.
		self::$delete_error = sprintf(
			/* translators: %d: HTTP status code. */
			__( 'WordPress.com could not delete this video (error %d).', 'jetpack-videopress-pkg' ),
			(int) $wpcom_response['response']['code']
		);
		return false;
	}

	/**
	 * Whether WordPress.com says that a video belongs to another site.
	 *
	 * This happens when a site's connection changes, for example after a migration: its attachments still point at
	 * the videos of its old WordPress.com blog ID.
	 *
	 * @param string $guid The video GUID.
	 * @return bool False also when the owner can't be confirmed.
	 */
	private static function belongs_to_another_site( $guid ) {
		$response = Client::wpcom_json_api_request_as_blog( sprintf( '/videos/%s', $guid ), '1.1' );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}

		$video   = json_decode( wp_remote_retrieve_body( $response ), true );
		$owner   = (int) ( $video['blog_id'] ?? 0 );
		$site_id = (int) Jetpack_Options::get_option( 'id' );

		return $owner > 0 && $site_id > 0 && $owner !== $site_id;
	}

	/**
	 * Replaces the REST API's generic "cannot be deleted" error with the reason a VideoPress delete was blocked.
	 *
	 * @since 0.63.1
	 *
	 * @param mixed $response Result of the endpoint callback.
	 * @return mixed
	 */
	public static function explain_rest_delete_failure( $response ) {
		if ( null === self::$delete_error || ! is_wp_error( $response ) || 'rest_cannot_delete' !== $response->get_error_code() ) {
			return $response;
		}
		$message            = self::$delete_error;
		self::$delete_error = null;
		return new WP_Error( 'videopress_delete_failed', $message, array( 'status' => 502 ) );
	}

	/**
	 * Deletes a video poster attachment if it exists.
	 *
	 * @param int $attachment_id the WP attachment id.
	 */
	private static function delete_video_poster_attachment( $attachment_id ) {
		$thumbnail_id = get_post_meta( $attachment_id, '_thumbnail_id', true );
		if ( ! empty( $thumbnail_id ) ) {
			// Let's ensure this is a VP poster image before we delete it.
			if ( '1' === get_post_meta( $thumbnail_id, 'videopress_poster_image', true ) ) {
				// This call triggers the `delete_video_wpcom` filter again but it bails early at the is_videopress_attachment() check.
				wp_delete_attachment( $thumbnail_id );
			}
		}
	}

	/**
	 * Filter the mime type icon.
	 *
	 * @param string $icon Icon path.
	 * @param string $mime Mime type.
	 * @param int    $post_id Post ID.
	 *
	 * @return string
	 */
	public static function wp_mime_type_icon( $icon, $mime, $post_id ) {

		if ( $mime !== 'video/videopress' ) {
			return $icon;
		}

		$status = get_post_meta( $post_id, 'videopress_status', true );

		if ( $status === 'complete' || $status === 'failed' ) {
			return $icon;
		}

		return 'https://wordpress.com/wp-content/mu-plugins/videopress/images/media-video-processing-icon.png';
	}

	/**
	 * Filter the list of supported video formats.
	 *
	 * @param array $extensions Supported video formats.
	 *
	 * @return array
	 */
	public static function add_videopress_extenstion( $extensions ) {
		$extensions[] = 'videopress';
		return $extensions;
	}

	/**
	 * Make sure that any Video that has a VideoPress GUID passes that data back.
	 *
	 * @param array $post Attachment data array.
	 * @return array
	 */
	public static function prepare_attachment_for_js( $post ) {
		if ( 'video' === $post['type'] ) {
			$guid = get_post_meta( $post['id'], 'videopress_guid', true );
			if ( $guid ) {
				$post['videopress_guid'] = $guid;
			}
			$status = get_post_meta( $post['id'], 'videopress_status', true );
			if ( $status ) {
				$post['videopress_status'] = $status;
			}
		}
		return $post;
	}

	/**
	 * Explain a terminal conversion failure in the Media Library details.
	 *
	 * @since 0.58.0
	 *
	 * @param array   $fields Attachment fields.
	 * @param WP_Post $post Attachment.
	 * @return array
	 */
	public static function conversion_failure_field( $fields, $post ) {
		if ( 'failed' === get_post_meta( $post->ID, 'videopress_status', true ) ) {
			$fields['videopress_conversion_error'] = array(
				'label' => __( 'VideoPress', 'jetpack-videopress-pkg' ),
				'input' => 'html',
				'html'  => esc_html__( 'Conversion failed. Delete this video and upload it again.', 'jetpack-videopress-pkg' ),
			);
		}
		return $fields;
	}

	/**
	 * Media Grid:
	 * Filter out any videopress video posters that we've downloaded,
	 * so that they don't seem to display twice.
	 *
	 * @param array $args Query variables.
	 */
	public static function ajax_query_attachments_args( $args ) {
		$meta_query = array(
			array(
				'key'     => 'videopress_poster_image',
				'compare' => 'NOT EXISTS',
			),
		);

		// If there was already a meta query, let's AND it via
		// nesting it with our new one. No need to specify the
		// relation, as it defaults to AND.
		if ( ! empty( $args['meta_query'] ) ) {
			$meta_query[] = $args['meta_query'];
		}
		$args['meta_query'] = $meta_query;

		return $args;
	}

	/**
	 * Media List:
	 * Do the same as `videopress_ajax_query_attachments_args()` but for the list view.
	 *
	 * @param array $query WP_Query instance.
	 */
	public static function media_list_table_query( $query ) {

		if (
			! function_exists( 'get_current_screen' )
			|| get_current_screen() === null
		) {
			return;
		}

		if ( is_admin() && $query->is_main_query() && ( 'upload' === get_current_screen()->id ) ) {
			$meta_query = array(
				array(
					'key'     => 'videopress_poster_image',
					'compare' => 'NOT EXISTS',
				),
			);

			$old_meta_query = $query->get( 'meta_query' );
			if ( $old_meta_query ) {
				$meta_query[] = $old_meta_query;
			}

			$query->set( 'meta_query', $meta_query );
		}
	}

	/**
	 * Filter to disable the `delete_post` capability
	 * for VideoPress attachments if the current user is
	 * not connected.
	 *
	 * @param array $allcaps All the capabilities of the user.
	 * @param array $cap     [0] Required capability.
	 * @param array $args    [0] Requested capability.
	 *                       [1] User ID.
	 *                       [2] Associated object ID.
	 * @return array the filtered array of capabilities.
	 */
	public static function disable_delete_if_disconnected( $allcaps, $cap, $args ) {

		// Only apply this filter to `delete_post` checks
		if ( ! isset( $args[0] ) || 'delete_post' !== $args[0] ) {
			return $allcaps;
		}

		// Only apply this filter to VideoPress attachments
		if ( ! isset( $args[2] ) || ! is_videopress_attachment( $args[2] ) ) {
			return $allcaps;
		}

		// Set the capability to false if the user can't perform the actions
		if ( ! Data::can_perform_action() ) {
			$allcaps[ $cap[0] ] = false;
		}

		return $allcaps;
	}

	/**
	 * Enqueues the script that hooks into WP Heartbeat to refresh
	 * processing VideoPress video data in the media library grid.
	 *
	 * @since 0.35.4
	 *
	 * @return void
	 */
	public static function enqueue_media_library_poll() {
		wp_enqueue_script(
			'videopress-media-library-poll',
			plugins_url( 'js/media-library-poll.js', __FILE__ ),
			array( 'jquery', 'heartbeat', 'media-grid' ),
			Package_Version::PACKAGE_VERSION,
			true
		);

		add_filter( 'heartbeat_settings', array( __CLASS__, 'heartbeat_settings' ) );
	}

	/**
	 * Replaces the Media Library list view's single-request bulk delete with per-item requests
	 * when VideoPress videos are selected, since each one waits on WordPress.com.
	 *
	 * @since 0.63.1
	 *
	 * @return void
	 */
	public static function enqueue_media_library_bulk_delete() {
		global $wp_list_table, $wp_query;

		if ( ! $wp_list_table instanceof \WP_Media_List_Table || ! $wp_query instanceof \WP_Query ) {
			return;
		}

		$videopress_ids = array();
		foreach ( $wp_query->posts as $post ) {
			if ( $post instanceof WP_Post && 'video/videopress' === $post->post_mime_type ) {
				$videopress_ids[] = $post->ID;
			}
		}
		if ( empty( $videopress_ids ) ) {
			return;
		}

		wp_enqueue_script(
			'videopress-media-library-bulk-delete',
			plugins_url( 'js/media-library-bulk-delete.js', __FILE__ ),
			array( 'jquery', 'wp-api-fetch' ),
			Package_Version::PACKAGE_VERSION,
			true
		);
		wp_localize_script(
			'videopress-media-library-bulk-delete',
			'videopressMediaBulkDelete',
			array(
				'videoPressIds' => $videopress_ids,
				'strings'       => array(
					/* translators: %1$s: number of items processed so far, %2$s: number of items selected. */
					'progress'     => __( 'Deleting media: %1$s of %2$s done. Keep this page open until it finishes.', 'jetpack-videopress-pkg' ),
					/* translators: %1$s: number of items deleted, %2$s: number of items selected. */
					'done'         => __( 'Deleted %1$s of %2$s selected items.', 'jetpack-videopress-pkg' ),
					/* translators: %1$s: number of items deleted, %2$s: number of items selected, %3$s: number of items that failed. */
					'partial'      => __( 'Deleted %1$s of %2$s selected items. %3$s could not be deleted and are still selected, so you can try again:', 'jetpack-videopress-pkg' ),
					/* translators: %1$s: media title, %2$s: error message. */
					'failure'      => __( '%1$s: %2$s', 'jetpack-videopress-pkg' ),
					'unknownError' => __( 'The item could not be deleted.', 'jetpack-videopress-pkg' ),
				),
			)
		);
	}

	/**
	 * Adds inline styles for the media library grid on the upload page.
	 *
	 * @since 0.35.4
	 *
	 * @return void
	 */
	public static function enqueue_media_library_styles() {
		// Constrain poster images so they fit within the media library grid cell.
		wp_add_inline_style(
			'media-views',
			'.attachment-preview.type-video .thumbnail .centered img.thumbnail { max-width: 100%; max-height: 100%; }'
		);
	}

	/**
	 * Lowers the Heartbeat minimum interval on the media library page
	 * so the polling script can request a faster tick rate.
	 *
	 * @since 0.35.4
	 *
	 * @param array $settings Heartbeat settings.
	 * @return array
	 */
	public static function heartbeat_settings( $settings ) {
		$settings['minimalInterval'] = 5;

		return $settings;
	}

	/**
	 * Heartbeat API handler that checks the processing status of VideoPress videos.
	 *
	 * @since 0.35.4
	 *
	 * @param array $response The Heartbeat response.
	 * @param array $data     The data sent with the Heartbeat request.
	 * @return array
	 */
	public static function heartbeat_received( $response, $data ) {
		if ( empty( $data['videopress_processing_ids'] ) || ! is_array( $data['videopress_processing_ids'] ) ) {
			return $response;
		}

		$statuses = array();
		foreach ( $data['videopress_processing_ids'] as $id ) {
			$id = (int) $id;

			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}

			$status = get_post_meta( $id, 'videopress_status', true );
			if ( $status ) {
				$statuses[ $id ] = $status;
			}
		}

		if ( ! empty( $statuses ) ) {
			$response['videopress_processing_status'] = $statuses;
		}

		return $response;
	}
}
