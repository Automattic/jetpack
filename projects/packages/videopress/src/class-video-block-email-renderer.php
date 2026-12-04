<?php
/**
 * VideoPress video block email renderer class.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

/**
 * Handles rendering VideoPress video blocks for email contexts.
 */
class Video_Block_Email_Renderer {

	/**
	 * Render VideoPress video block for email.
	 *
	 * @param string $block_content     The original block HTML content.
	 * @param array  $parsed_block      The parsed block data including attributes.
	 * @param object $rendering_context Email rendering context.
	 *
	 * @return string
	 */
	public static function render( $block_content, $parsed_block, $rendering_context ) {
		// Validate input parameters.
		if ( ! isset( $parsed_block['attrs'] ) || ! is_array( $parsed_block['attrs'] ) ) {
			return '';
		}

		$attributes = $parsed_block['attrs'];

		// Get the VideoPress URL from the guid attribute.
		$videopress_url = self::get_videopress_url( $attributes );

		if ( empty( $videopress_url ) ) {
			return '';
		}

		// For private videos, render a simple link to the post since the video isn't accessible on VideoPress.
		// The isPrivate attribute is pre-computed by the block editor based on video and site settings.
		if ( isset( $attributes['isPrivate'] ) && true === $attributes['isPrivate'] ) {
			return self::render_link( $parsed_block );
		}

		$poster = self::get_poster_url( $attributes, self::layout_width( $parsed_block, $rendering_context ) );

		if ( '' !== $poster && class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Video' ) ) {
			return self::render_poster( $poster, $videopress_url, $parsed_block['email_attrs'] ?? array(), $rendering_context );
		}

		if ( ! class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Embed' ) ) {
			return '';
		}

		// Without a poster, let WooCommerce's embed renderer fetch the oEmbed thumbnail.
		$mock_embed_block = array(
			'blockName' => 'core/embed',
			'attrs'     => array(
				'url'              => $videopress_url,
				'providerNameSlug' => 'videopress',
			),
			'innerHTML' => sprintf(
				'<figure class="wp-block-embed is-type-video is-provider-videopress"><div class="wp-block-embed__wrapper">%s</div></figure>',
				esc_url( $videopress_url )
			),
		);

		// Preserve email_attrs if present (used for spacing/width calculations).
		if ( ! empty( $parsed_block['email_attrs'] ) ) {
			$mock_embed_block['email_attrs'] = $parsed_block['email_attrs'];
		}

		// Use WooCommerce's core embed renderer.
		// @phan-suppress-next-line PhanUndeclaredClassMethod -- Optional WooCommerce dependency, checked with class_exists() above.
		$woo_embed_renderer = new \Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Embed();

		// @phan-suppress-next-line PhanUndeclaredClassMethod -- Optional WooCommerce dependency, checked with class_exists() above.
		return $woo_embed_renderer->render( $mock_embed_block['innerHTML'], $mock_embed_block, $rendering_context );
	}

	/**
	 * A poster with a play button linking to the video, through WooCommerce's Video renderer.
	 *
	 * @param string $poster            Poster URL.
	 * @param string $video_url         URL the poster links to.
	 * @param array  $email_attrs       The email editor's attributes for the block, if any.
	 * @param object $rendering_context Email rendering context.
	 *
	 * @return string
	 */
	public static function render_poster( $poster, $video_url, $email_attrs, $rendering_context ) {
		$video_block = array(
			'blockName' => 'core/video',
			'attrs'     => array(
				'poster'   => $poster,
				'videoUrl' => $video_url,
			),
			'innerHTML' => '<figure class="wp-block-video"></figure>',
		);

		if ( ! empty( $email_attrs ) ) {
			$video_block['email_attrs'] = $email_attrs;
		}

		// @phan-suppress-next-line PhanUndeclaredClassMethod -- Optional WooCommerce dependency, callers check class_exists().
		$video_renderer = new \Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Video();

		// @phan-suppress-next-line PhanUndeclaredClassMethod -- Optional WooCommerce dependency, callers check class_exists().
		return $video_renderer->render( $video_block['innerHTML'], $video_block, $rendering_context );
	}

	/**
	 * The block's poster, else the video's own, resized for 2x screens; '' when there is neither.
	 *
	 * @param array $attributes Block attributes, with a valid guid.
	 * @param int   $width      Block width in the email, in pixels.
	 *
	 * @return string
	 */
	private static function get_poster_url( $attributes, $width ) {
		$poster = isset( $attributes['poster'] ) && is_string( $attributes['poster'] ) ? $attributes['poster'] : '';

		// Blocks uploaded without a custom poster don't save one.
		if ( '' === $poster ) {
			$details = self::get_public_video_details( $attributes['guid'] );
			$poster  = $details && ! empty( $details->poster ) && is_string( $details->poster ) ? $details->poster : '';
		}

		$poster = esc_url_raw( $poster, array( 'http', 'https' ) );
		if ( '' === $poster ) {
			return '';
		}

		// Drop a saved size so Photon neither keeps it nor replicates its crop.
		$poster = remove_query_arg( array( 'w', 'h', 'fit', 'resize', 'crop' ), $poster );

		$args = array( 'w' => 2 * $width );

		// WordPress.com defines the function but doesn't hook the filter while sending newsletters.
		if ( function_exists( 'jetpack_photon_url' ) ) {
			// @phan-suppress-next-line PhanUndeclaredFunction -- Provided by the Jetpack plugin or WordPress.com at runtime; guarded by `function_exists` above.
			return (string) jetpack_photon_url( $poster, $args );
		}

		return (string) apply_filters( 'jetpack_photon_url', $poster, $args );
	}

	/**
	 * A video's details as anyone may see them, or null when they can't be looked up or the video is private.
	 *
	 * @param string $guid Video GUID.
	 *
	 * @return object|null
	 */
	public static function get_public_video_details( $guid ) {
		$details = function_exists( 'videopress_get_video_details' ) ? videopress_get_video_details( $guid ) : null;

		return is_object( $details ) && ! is_wp_error( $details ) && empty( $details->is_private ) ? $details : null;
	}

	/**
	 * The block's width in the email, e.g. narrower inside a column; else the content width, else 600px.
	 *
	 * @param array  $parsed_block      The parsed block data, with the email editor's email_attrs.
	 * @param object $rendering_context Email rendering context.
	 *
	 * @return int Width in pixels.
	 */
	public static function layout_width( $parsed_block, $rendering_context ) {
		$block_width = (int) ( $parsed_block['email_attrs']['width'] ?? 0 );
		if ( $block_width > 0 ) {
			return $block_width;
		}

		if ( is_object( $rendering_context ) && method_exists( $rendering_context, 'get_layout_width_without_padding' ) ) {
			$width = (int) $rendering_context->get_layout_width_without_padding();
			if ( $width > 0 ) {
				return $width;
			}
		}

		return 600;
	}

	/**
	 * Render a simple link for private VideoPress videos in emails.
	 * Links to the post containing the video since private videos aren't accessible on VideoPress.
	 *
	 * @param array $parsed_block The parsed block data.
	 *
	 * @return string The rendered link HTML.
	 */
	private static function render_link( $parsed_block ) {
		$post_url = get_the_permalink();

		if ( empty( $post_url ) ) {
			return '';
		}

		$link_text = __( 'Visit the post to watch the video', 'jetpack-videopress-pkg' );

		$link_html = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( $post_url ),
			esc_html( $link_text )
		);

		// Wrap with spacing if email_attrs are present.
		$email_attrs = $parsed_block['email_attrs'] ?? array();
		if ( ! empty( $email_attrs['padding'] ) ) {
			$link_html = sprintf(
				'<p style="padding: %s;">%s</p>',
				esc_attr( $email_attrs['padding'] ),
				$link_html
			);
		}

		return $link_html;
	}

	/**
	 * Get the VideoPress URL from block attributes for email rendering.
	 *
	 * @param array $attributes Block attributes.
	 *
	 * @return string VideoPress URL or empty string.
	 */
	private static function get_videopress_url( $attributes ) {
		// Construct URL from guid attribute.
		if ( ! empty( $attributes['guid'] ) ) {
			$guid = $attributes['guid'];

			// VideoPress guids are alphanumeric only (e.g., "nfbj0J36").
			// Validate format to prevent any injection issues.
			if ( preg_match( '/^[a-zA-Z0-9]+$/', $guid ) ) {
				return 'https://videopress.com/v/' . $guid;
			}
		}

		return '';
	}
}
