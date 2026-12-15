<?php
/**
 * Whether a post's body is withheld from the public by a content gate.
 *
 * @package automattic/jetpack-seo-package
 */

namespace Automattic\Jetpack\SEO;

/**
 * Whether a post's body is withheld from an anonymous reader.
 *
 * Crawler-facing surfaces (meta descriptions, Open Graph tags, JSON-LD, llms.txt)
 * read the raw `post_content` column, so they never pass through the `the_content`
 * chain where the subscriptions paywall is installed and must ask this themselves.
 *
 * Visitor-independent by design: those surfaces are cached and shared, so their
 * output must not vary by who fetched them.
 *
 * @since 0.9.2
 */
class Content_Gate {

	/**
	 * Post meta set when a post contains paid content.
	 *
	 * @var string
	 */
	const META_CONTAINS_PAID_CONTENT = '_jetpack_memberships_contains_paid_content';

	/**
	 * Post meta set when a post contains paywalled content.
	 *
	 * @var string
	 */
	const META_CONTAINS_PAYWALLED_CONTENT = '_jetpack_memberships_contains_paywalled_content';

	/**
	 * Post meta holding the post-level Newsletter access setting.
	 *
	 * @var string
	 */
	const META_NEWSLETTER_ACCESS = '_jetpack_newsletter_access';

	/**
	 * The access level that means "no gate".
	 *
	 * @var string
	 */
	const ACCESS_LEVEL_EVERYBODY = 'everybody';

	/**
	 * The block that splits a post into a public teaser and a gated body.
	 *
	 * @var string
	 */
	const BLOCK_PAYWALL = 'jetpack/paywall';

	/**
	 * The namespace whose blocks hide their own content at render time.
	 *
	 * @var string
	 */
	const BLOCK_NAMESPACE_PREMIUM_CONTENT = 'premium-content';

	/**
	 * The block that wraps gated content.
	 *
	 * @var string
	 */
	const BLOCK_PREMIUM_CONTENT = self::BLOCK_NAMESPACE_PREMIUM_CONTENT . '/container';

	/**
	 * Whether this post's body is withheld from an anonymous reader.
	 *
	 * Any Newsletter access level other than "everybody" counts as gated, even one
	 * the front end would not enforce (an unknown value, or the Subscriptions
	 * module switched off after the level was set). Erring that way withholds a
	 * summary; erring the other way publishes a paywalled body.
	 *
	 * @since 0.9.2
	 *
	 * @param \WP_Post|int|null $post Post, post ID, or null for the global post.
	 * @return bool True when the body must not be published.
	 */
	public static function is_gated( $post = null ) {
		// A WP_Post is taken as given: get_post() would re-query it by ID.
		$post = $post instanceof \WP_Post ? $post : get_post( $post );

		if ( ! $post instanceof \WP_Post ) {
			return true;
		}

		if ( ! empty( $post->post_password ) ) {
			return true;
		}

		if (
			get_post_meta( $post->ID, self::META_CONTAINS_PAID_CONTENT, true )
			|| get_post_meta( $post->ID, self::META_CONTAINS_PAYWALLED_CONTENT, true )
			|| has_block( self::BLOCK_PREMIUM_CONTENT, $post )
			|| has_block( self::BLOCK_PAYWALL, $post )
			|| self::patterns_hold( array( self::BLOCK_PAYWALL, self::BLOCK_PREMIUM_CONTENT ), $post->post_content )
		) {
			return true;
		}

		return self::ACCESS_LEVEL_EVERYBODY !== self::access_level( $post->ID );
	}

	/**
	 * Whether a media file attached to this post is withheld from an anonymous reader.
	 *
	 * A Paid Content block gates only what it wraps, so media placed outside every
	 * such block stays public. Every other gate withholds the whole body, and a URL
	 * that can't be found in the body counts as withheld.
	 *
	 * @since $$next-version$$
	 *
	 * @param \WP_Post|int|null $post Post, post ID, or null for the global post.
	 * @param string            $url  Media URL, such as a feed enclosure's.
	 * @return bool True when the media must not be published.
	 */
	public static function withholds_media( $post, $url ) {
		$post = $post instanceof \WP_Post ? $post : get_post( $post );

		if ( ! $post instanceof \WP_Post ) {
			return true;
		}

		if ( ! self::is_gated( $post ) ) {
			return false;
		}

		if (
			'' === (string) $url
			|| ! empty( $post->post_password )
			|| get_post_meta( $post->ID, self::META_CONTAINS_PAYWALLED_CONTENT, true )
			|| has_block( self::BLOCK_PAYWALL, $post )
			|| self::patterns_hold( array( self::BLOCK_PAYWALL ), $post->post_content )
			|| self::ACCESS_LEVEL_EVERYBODY !== self::access_level( $post->ID )
		) {
			return true;
		}

		$visited = array();
		return ! self::blocks_publish( (string) $url, parse_blocks( $post->post_content ), $visited );
	}

	/**
	 * The part of a gated post's body that is published to everyone anyway.
	 *
	 * A `jetpack/paywall` post serves everything above the block to anonymous
	 * readers, but only because `do_blocks()` then renders that prefix: a
	 * `premium-content` block inside it hides itself, which raw markup does not.
	 *
	 * @since 0.9.2
	 *
	 * @param \WP_Post|int|null $post Post, post ID, or null for the global post.
	 * @return string Public teaser, or '' when no part of the body is public.
	 */
	public static function public_teaser( $post = null ) {
		$post = $post instanceof \WP_Post ? $post : get_post( $post );

		if ( ! $post instanceof \WP_Post || ! empty( $post->post_password ) ) {
			return '';
		}

		if ( has_block( 'core/block', $post->post_content ) ) {
			// A synced pattern can hold the Paywall, above or instead of one placed in the post, so cut at the
			// first top-level block that holds one, as the subscriptions paywall does.
			$blocks = parse_blocks( $post->post_content );
			$teaser = null;
			foreach ( $blocks as $index => $block ) {
				$visited = array();
				if ( self::blocks_hold( array( self::BLOCK_PAYWALL ), array( $block ), $visited ) ) {
					$teaser = serialize_blocks( array_slice( $blocks, 0, $index ) );
					break;
				}
			}
			if ( null === $teaser ) {
				return '';
			}
		} else {
			// Split on the same delimiter the subscriptions paywall splits on, so the
			// teaser we summarize is the one the front end actually serves.
			$delimiter = '<!-- wp:' . self::BLOCK_PAYWALL . ' /-->';
			if ( ! str_contains( $post->post_content, $delimiter ) ) {
				return '';
			}

			$teaser = strstr( $post->post_content, $delimiter, true );
		}

		// Callers summarize this without rendering it, so a block that withholds
		// its own content at render time would publish here as plain text.
		if ( str_contains( $teaser, '<!-- wp:' . self::BLOCK_NAMESPACE_PREMIUM_CONTENT . '/' ) ) {
			return '';
		}

		return $teaser;
	}

	/**
	 * Whether block markup holds one of the given blocks inside the synced patterns it references.
	 *
	 * @since 0.16.0
	 *
	 * @param string[] $block_names Full block names.
	 * @param string   $content     Block markup.
	 * @return bool
	 */
	private static function patterns_hold( array $block_names, $content ) {
		if ( ! has_block( 'core/block', $content ) ) {
			return false;
		}

		$visited = array();
		return self::blocks_hold( $block_names, parse_blocks( $content ), $visited );
	}

	/**
	 * Whether parsed blocks hold one of the given blocks, directly or inside the synced patterns they reference.
	 *
	 * Patterns are followed whatever their status, so a gate in a draft pattern errs toward withholding.
	 *
	 * @since 0.16.0
	 *
	 * @param string[] $block_names Full block names.
	 * @param array    $blocks      Parsed blocks.
	 * @param array    $visited     Pattern IDs already searched, keyed by ID, so reference loops end.
	 * @return bool
	 */
	private static function blocks_hold( array $block_names, array $blocks, array &$visited ) {
		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? null;
			if ( in_array( $name, $block_names, true ) ) {
				return true;
			}

			$ref = 'core/block' === $name ? (int) ( $block['attrs']['ref'] ?? 0 ) : 0;
			if ( $ref && ! isset( $visited[ $ref ] ) ) {
				$visited[ $ref ] = true;
				$pattern         = get_post( $ref );
				if ( $pattern instanceof \WP_Post && 'wp_block' === $pattern->post_type && self::blocks_hold( $block_names, parse_blocks( $pattern->post_content ), $visited ) ) {
					return true;
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && self::blocks_hold( $block_names, $block['innerBlocks'], $visited ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether parsed blocks hold a URL outside every `premium-content` block, directly or inside the synced patterns they reference.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $url     URL to look for.
	 * @param array  $blocks  Parsed blocks.
	 * @param array  $visited Pattern IDs already searched, keyed by ID, so reference loops end.
	 * @return bool
	 */
	private static function blocks_publish( $url, array $blocks, array &$visited ) {
		foreach ( $blocks as $block ) {
			if ( str_starts_with( (string) ( $block['blockName'] ?? '' ), self::BLOCK_NAMESPACE_PREMIUM_CONTENT . '/' ) ) {
				continue;
			}

			if ( str_contains( (string) ( $block['innerHTML'] ?? '' ), $url ) ) {
				return true;
			}

			$ref = 'core/block' === ( $block['blockName'] ?? null ) ? (int) ( $block['attrs']['ref'] ?? 0 ) : 0;
			if ( $ref && ! isset( $visited[ $ref ] ) ) {
				$visited[ $ref ] = true;
				$pattern         = get_post( $ref );
				if ( $pattern instanceof \WP_Post && 'wp_block' === $pattern->post_type && self::blocks_publish( $url, parse_blocks( $pattern->post_content ), $visited ) ) {
					return true;
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && self::blocks_publish( $url, $block['innerBlocks'], $visited ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The post's Newsletter access level.
	 *
	 * Unset and non-string values read as "everybody", as the front end treats
	 * them, so a post the site renders in full keeps its summary.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function access_level( $post_id ) {
		$access_level = get_post_meta( $post_id, self::META_NEWSLETTER_ACCESS, true );

		if ( empty( $access_level ) || ! is_string( $access_level ) ) {
			return self::ACCESS_LEVEL_EVERYBODY;
		}

		return $access_level;
	}
}
