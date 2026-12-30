<?php
/**
 * The Utils class.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

/**
 * The Utils class.
 */
class Utils {
	/**
	 * Build a VideoPress video URL based on the guid and block attributes.
	 *
	 * @param string|null $guid       - Video GUID; null returns null.
	 * @param array       $attributes - Video block attributes. Default is an empty array.
	 *
	 * @return string|null VideoPress video URL with the specified attributes, or null without a guid.
	 */
	public static function get_video_press_url( $guid, $attributes = array() ) {
		if ( ! $guid ) {
			return null;
		}

		$video_press_url_options = wp_parse_args(
			$attributes,
			array(
				'autoplay'            => false,
				'controls'            => true,
				'showTitle'           => true,
				'loop'                => false,
				'muted'               => false,
				// On by default: an iPhone plays a video in the page only when
				// asked to, and opens the system's fullscreen player otherwise,
				// without the VideoPress controls.
				'playsinline'         => true,
				'poster'              => '',
				'preload'             => 'metadata',
				'seekbarColor'        => '',
				'seekbarPlayedColor'  => '',
				'seekbarLoadingColor' => '',
				'useAverageColor'     => true,
			)
		);

		// The site-wide opt-out wins over the block's own preload attribute.
		if ( Data::get_videopress_player_preload_disabled() ) {
			$video_press_url_options['preload'] = 'none';
		}

		$query_args = array(
			'resizeToParent'  => 1,
			'cover'           => 1,
			'autoPlay'        => (int) $video_press_url_options['autoplay'],
			'controls'        => (int) $video_press_url_options['controls'],
			'loop'            => (int) $video_press_url_options['loop'],
			'muted'           => (int) $video_press_url_options['muted'],
			'persistVolume'   => $video_press_url_options['muted'] ? 0 : 1,
			'playsinline'     => (int) $video_press_url_options['playsinline'],
			'preloadContent'  => $video_press_url_options['preload'],
			'sbc'             => $video_press_url_options['seekbarColor'],
			'sbpc'            => $video_press_url_options['seekbarPlayedColor'],
			'sblc'            => $video_press_url_options['seekbarLoadingColor'],
			'useAverageColor' => (int) $video_press_url_options['useAverageColor'],
		);

		// Only when hidden, so the URLs of existing embeds, and their oEmbed caches, stay as they are.
		if ( ! $video_press_url_options['showTitle'] ) {
			$query_args['title'] = 0;
		}

		if ( ! empty( $video_press_url_options['poster'] ) ) {
			$query_args['posterUrl'] = rawurlencode( $video_press_url_options['poster'] );
		}

		if ( isset( $video_press_url_options['at'] ) && (int) $video_press_url_options['at'] > 0 ) {
			$query_args['at'] = (int) $video_press_url_options['at'];
		}

		$url = 'https://videopress.com/v/' . $guid;
		return add_query_arg( $query_args, $url );
	}

	/**
	 * Determines if a given URL is a VideoPress URL.
	 *
	 * @since x.x.x
	 *
	 * @param mixed $url The URL to check. Non-strings return false.
	 * @return bool True if the URL is a VideoPress URL, false otherwise.
	 */
	public static function is_videopress_url( $url ) {
		return null !== self::extract_videopress_guid_from_url( $url );
	}

	/**
	 * Extract the VideoPress guid from a recognised VideoPress URL.
	 *
	 * @param mixed $url The URL to inspect. Non-strings return null.
	 * @return string|null The 8-character guid, or null if the URL is not a recognised VideoPress URL.
	 */
	public static function extract_videopress_guid_from_url( $url ) {
		if ( ! is_string( $url ) ) {
			return null;
		}
		$pattern = '/^https?:\/\/(?:(?:v(?:ideo)?\.wordpress\.com|videopress\.com)\/(?:v|embed)|v\.wordpress\.com|videos\.(?:videopress\.com|files\.wordpress\.com))\/([a-z\d]{8})(\/|\b)/i'; // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText
		if ( preg_match( $pattern, $url, $matches ) ) {
			return $matches[1];
		}
		return null;
	}

	/**
	 * Whether VideoPress stored a GUID on an attachment, under the exact `videopress_guid` key.
	 *
	 * Placeholders get that meta before transcoding fills in the metadata, so a metadata GUID only has to agree when present.
	 *
	 * @since 0.67.0
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $guid          VideoPress GUID.
	 * @return bool
	 */
	public static function attachment_has_guid( $attachment_id, $guid ) {
		if ( ! is_string( $guid ) || '' === $guid || ! in_array( $guid, (array) get_post_meta( $attachment_id, 'videopress_guid', false ), true ) ) {
			return false;
		}

		$meta      = wp_get_attachment_metadata( $attachment_id );
		$meta_guid = is_array( $meta ) && isset( $meta['videopress']['guid'] ) ? $meta['videopress']['guid'] : '';

		return '' === $meta_guid || $meta_guid === $guid;
	}
}
