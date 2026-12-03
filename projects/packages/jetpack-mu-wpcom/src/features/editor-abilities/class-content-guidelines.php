<?php
/**
 * The site's content guidelines, as agents read them.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Editor_Abilities;

/**
 * Reads the guidelines the site's Settings → Guidelines screen stores as Knowledge posts.
 */
class Content_Guidelines {

	public const CATEGORIES = array( 'copy', 'images', 'site', 'additional' );

	/**
	 * How agents should use the guidelines, for the ability's `meta.instructions`.
	 */
	public const INSTRUCTIONS = <<<'INSTRUCTIONS'
Call this tool to retrieve site-specific content guidelines before generating or editing images.
- Use category "images" for general site image guidelines (brand style, colors, subject matter).
- Use block_type (e.g. "core/image") when a block context is available to retrieve block-specific guidelines, which take precedence over general image guidelines.
- Use category "site" for broader brand context (voice, tone, visual identity).
- If a call with block_type returns null, the block has no guidelines of its own: call again without block_type.
- If a call without block_type returns null, no guidelines have been configured — proceed with the user's instructions.
INSTRUCTIONS;

	/**
	 * The guidelines for a category, or for one block type when it's given.
	 *
	 * @param string $category   One of CATEGORIES.
	 * @param string $block_type Optional block name, e.g. `core/image`, read in place of the category.
	 * @return string|null The guidelines, or null when none are set.
	 */
	public static function get( string $category, string $block_type = '' ): ?string {
		$slug = '' === $block_type
			? 'guideline-' . $category
			: 'guideline-block-' . str_replace( '/', '_', $block_type );

		// By `post_name__in`, not `name`: a `name` query is singular, and WP_Query drops `tax_query` from those.
		$posts = get_posts(
			array(
				'post_name__in'  => array( $slug ),
				'post_type'      => 'wp_knowledge',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'wp_knowledge_type',
						'field'    => 'slug',
						'terms'    => 'guideline',
					),
				),
			)
		);

		if ( empty( $posts ) || '' === trim( $posts[0]->post_content ) ) {
			return null;
		}

		return $posts[0]->post_content;
	}
}
