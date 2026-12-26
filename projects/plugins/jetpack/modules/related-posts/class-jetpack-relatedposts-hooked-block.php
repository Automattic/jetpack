<?php
/**
 * Hooks the Related Posts block after the post content in block theme single post templates.
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Places `jetpack/related-posts` after `core/post-content` with the Block Hooks API,
 * where classic themes would get the module's appended markup.
 *
 * Only single posts are covered; the block stays available by hand on any post type.
 * Reference scanning runs after the template has been selected or resolved.
 */
class Jetpack_RelatedPosts_Hooked_Block {

	const BLOCK  = 'jetpack/related-posts';
	const ANCHOR = 'core/post-content';

	private const HOOKED_MARKER = 'jetpackRelatedPostsHooked';

	/**
	 * Template REST requests currently being handled.
	 *
	 * @var array
	 */
	private static $template_requests = array();

	/**
	 * Hook everything up. Safe to call more than once.
	 */
	public static function init() {
		add_filter( 'hooked_block_types', array( __CLASS__, 'hook_block_types' ), 10, 4 );
		add_filter( 'hooked_block_' . self::BLOCK, array( __CLASS__, 'build_block' ), 10, 4 );
		add_filter( 'template_include', array( __CLASS__, 'deduplicate_rendered_blocks' ), 99 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'begin_template_request' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'deduplicate_template_response' ), 10, 3 );
	}

	/**
	 * Add the block after `core/post-content` in the templates and patterns that show a single post.
	 *
	 * @param mixed  $hooked_block_types Block types hooked at this anchor and position.
	 * @param string $relative_position  Position relative to the anchor.
	 * @param mixed  $anchor_block_type  Anchor block type; null for freeform content.
	 * @param mixed  $context            Template, template part, pattern array or post the anchor belongs to.
	 * @return mixed
	 */
	public static function hook_block_types( $hooked_block_types, $relative_position, $anchor_block_type, $context ) {
		if (
			self::ANCHOR !== $anchor_block_type
			|| 'after' !== $relative_position
			|| ! is_array( $hooked_block_types )
			|| in_array( self::BLOCK, $hooked_block_types, true )
			|| ! wp_is_block_theme()
			|| ! self::is_enabled()
			|| ! self::is_single_post_context( $context )
			|| self::already_placed( $context )
		) {
			return $hooked_block_types;
		}

		$hooked_block_types[] = self::BLOCK;

		return $hooked_block_types;
	}

	/**
	 * Give the hooked block the module's options, so it looks like what a classic theme shows.
	 *
	 * @param mixed  $parsed_hooked_block The hooked block, or null when suppressed.
	 * @param string $hooked_block_type   Hooked block type.
	 * @param string $relative_position   Position relative to the anchor.
	 * @param mixed  $parsed_anchor_block The anchor block.
	 * @return mixed
	 */
	public static function build_block( $parsed_hooked_block, $hooked_block_type, $relative_position, $parsed_anchor_block ) {
		if (
			! is_array( $parsed_hooked_block )
			|| 'after' !== $relative_position
			|| ! is_array( $parsed_anchor_block )
			|| self::ANCHOR !== ( $parsed_anchor_block['blockName'] ?? null )
		) {
			return $parsed_hooked_block;
		}

		$options = Jetpack_RelatedPosts::init()->get_options();

		$parsed_hooked_block['attrs'] = array(
			'postLayout'        => 'list' === $options['layout'] ? 'list' : 'grid',
			'displayDate'       => (bool) $options['show_date'],
			'displayThumbnails' => (bool) $options['show_thumbnails'],
			'displayContext'    => (bool) $options['show_context'],
			'postsToShow'       => (int) $options['size'],
		);

		if ( is_singular( 'post' ) || self::$template_requests ) {
			$parsed_hooked_block['attrs']['metadata'] = array( self::HOOKED_MARKER => true );
		}

		// The headline is an inner heading block, as the block's save function expects.
		$headline = trim( (string) $options['headline'] );
		$inner    = array();
		$html     = '<div class="wp-block-jetpack-related-posts"></div>';
		$content  = array( '<div class="wp-block-jetpack-related-posts">', null, '</div>' );

		if ( ! empty( $options['show_headline'] ) && '' !== $headline ) {
			$heading_html = '<h3 class="wp-block-heading">' . esc_html( $headline ) . '</h3>';
			$inner[]      = array(
				'blockName'    => 'core/heading',
				'attrs'        => array( 'level' => 3 ),
				'innerBlocks'  => array(),
				'innerHTML'    => $heading_html,
				'innerContent' => array( $heading_html ),
			);
		} else {
			$content = array( $html );
		}

		$parsed_hooked_block['innerBlocks']  = $inner;
		$parsed_hooked_block['innerHTML']    = $html;
		$parsed_hooked_block['innerContent'] = $content;

		return $parsed_hooked_block;
	}

	/**
	 * Whether the module's "Show related content after posts" option is on.
	 *
	 * Callbacks run only once the module is loaded, so it is already active.
	 */
	private static function is_enabled() {
		return class_exists( 'Jetpack_RelatedPosts' ) && (bool) Jetpack_RelatedPosts::init()->get_option( 'enabled' );
	}

	/**
	 * Whether the template or pattern belongs to a single-post request or editor template.
	 *
	 * @param mixed $context Template, template part, pattern array or post.
	 */
	private static function is_single_post_context( $context ) {
		// Once the front end picks a template, the request has the last word: `single` also serves other post types.
		if ( ( is_singular() || did_action( 'template_redirect' ) ) && ! is_singular( 'post' ) ) {
			return false;
		}

		if ( $context instanceof WP_Block_Template ) {
			return 'wp_template' === $context->type
				&& ( self::is_single_post_slug( (string) $context->slug )
					|| ( is_singular( 'post' ) && in_array( $context->slug, array( 'singular', 'index' ), true ) ) );
		}

		if ( is_array( $context ) ) {
			// The root template determines eligibility, including patterns without templateTypes.
			return is_singular( 'post' ) || ! empty( self::$template_requests );
		}

		return false;
	}

	/**
	 * Whether a template slug serves single posts: `single`, `single-post` or one post's `single-post-{slug}`.
	 *
	 * @param string $slug Template slug.
	 */
	private static function is_single_post_slug( $slug ) {
		return 'single' === $slug || 'single-post' === $slug || 0 === strpos( $slug, 'single-post-' );
	}

	/**
	 * Whether the post being viewed, the template or the pattern already holds the block.
	 *
	 * @param mixed $context Template or pattern array, its content not yet hooked.
	 */
	private static function already_placed( $context ) {
		$post = is_singular() ? get_queried_object() : null;

		if ( $post instanceof WP_Post && has_block( self::BLOCK, $post->post_content ) ) {
			return true;
		}

		if ( $context instanceof WP_Block_Template ) {
			$content = $context->content;
		} else {
			$content = $context['content'] ?? null;
			$path    = $context['filePath'] ?? null;

			// Core hands over a theme pattern before reading its file, the first time it is fetched.
			if ( null === $content && is_string( $path ) && is_readable( $path ) ) {
				$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local theme file.
			}
		}

		return is_string( $content ) && has_block( self::BLOCK, $content );
	}

	/**
	 * Suppress automatically inserted duplicates after the root template has been chosen.
	 *
	 * @param string $template Path to the selected template.
	 * @return string
	 */
	public static function deduplicate_rendered_blocks( $template ) {
		global $_wp_current_template_content;

		if ( ! is_singular( 'post' ) || ! wp_is_block_theme() || ! self::is_enabled() || empty( $_wp_current_template_content ) ) {
			return $template;
		}

		$seen       = array();
		$has_manual = self::has_manual_block( parse_blocks( $_wp_current_template_content ), $seen )
			|| self::has_manual_block( parse_blocks( get_post_field( 'post_content', get_queried_object_id() ) ), $seen );
		$rendered   = false;

		add_filter(
			'pre_render_block',
			static function ( $pre_render, $block ) use ( $has_manual, &$rendered ) {
				if ( ! self::is_hooked_block( $block ) ) {
					return $pre_render;
				}
				if ( $has_manual || $rendered ) {
					return '';
				}
				$rendered = '' !== $pre_render;
				return $pre_render;
			},
			100,
			2
		);

		return $template;
	}

	/**
	 * Track template requests while core resolves patterns, including in template collections.
	 *
	 * @param mixed           $response Response, if already set.
	 * @param array           $handler  REST route handler.
	 * @param WP_REST_Request $request  REST request.
	 * @return mixed
	 */
	public static function begin_template_request( $response, $handler, $request ) {
		if ( preg_match( '#^/wp/v2/templates(?:/|$)#', $request->get_route() ) && wp_is_block_theme() && self::is_enabled() ) {
			// The slug is needed to distinguish single-post templates from archive and page templates.
			$fields = $request->get_param( '_fields' );
			self::$template_requests[ spl_object_id( $request ) ] = $fields;
			if ( ! empty( $fields ) ) {
				$request->set_param( '_fields', array_merge( wp_parse_list( $fields ), array( 'slug' ) ) );
			}
		}

		return $response;
	}

	/**
	 * Remove generated duplicates and temporary markers from Site Editor template responses.
	 *
	 * @param mixed           $response REST response.
	 * @param array           $handler  REST route handler.
	 * @param WP_REST_Request $request  REST request.
	 * @return mixed
	 */
	public static function deduplicate_template_response( $response, $handler, $request ) {
		$key = spl_object_id( $request );
		if ( ! array_key_exists( $key, self::$template_requests ) ) {
			return $response;
		}

		try {
			if ( ! $response instanceof WP_REST_Response || $response->is_error() ) {
				return $response;
			}

			$data = $response->get_data();
			if ( ! is_array( $data ) ) {
				return $response;
			}

			$fields    = self::$template_requests[ $key ];
			$hide_slug = ! empty( $fields ) && ! in_array( 'slug', wp_parse_list( $fields ), true );
			if ( wp_is_numeric_array( $data ) ) {
				foreach ( $data as &$item ) {
					$item = self::deduplicate_template( $item, $hide_slug );
				}
				unset( $item );
			} else {
				$data = self::deduplicate_template( $data, $hide_slug );
			}
			$response->set_data( $data );

			return $response;
		} finally {
			$request->set_param( '_fields', self::$template_requests[ $key ] );
			unset( self::$template_requests[ $key ] );
		}
	}

	/**
	 * Normalize one REST template with patterns resolved, leaving explicit placements intact.
	 *
	 * @param array $template  REST template data.
	 * @param bool  $hide_slug Whether the client omitted the slug field.
	 * @return array
	 */
	private static function deduplicate_template( $template, $hide_slug ) {
		if ( isset( $template['content']['raw'] ) && str_contains( $template['content']['raw'], self::HOOKED_MARKER ) ) {
			$blocks                     = parse_blocks( $template['content']['raw'] );
			$seen                       = array();
			$keep_one                   = self::is_single_post_slug( $template['slug'] ?? '' ) && ! self::has_manual_block( $blocks, $seen );
			$template['content']['raw'] = serialize_blocks( self::deduplicate_blocks( $blocks, $keep_one ) );
		}
		if ( $hide_slug ) {
			unset( $template['slug'] );
		}

		return $template;
	}

	/**
	 * Whether a block was generated by the Related Posts hook in this request.
	 *
	 * @param array $block Parsed block.
	 * @return bool
	 */
	private static function is_hooked_block( $block ) {
		return self::BLOCK === $block['blockName'] && ! empty( $block['attrs']['metadata'][ self::HOOKED_MARKER ] );
	}

	/**
	 * Look for manual placements, following patterns and template parts once per reference.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $seen   Visited references.
	 * @return bool
	 */
	private static function has_manual_block( $blocks, &$seen ) {
		foreach ( $blocks as $block ) {
			if ( self::BLOCK === $block['blockName'] && ! self::is_hooked_block( $block ) ) {
				return true;
			}

			$attrs   = $block['attrs'] ?? array();
			$content = null;
			$key     = null;
			switch ( $block['blockName'] ) {
				case 'core/pattern':
					if ( isset( $attrs['slug'] ) && is_string( $attrs['slug'] ) && '' !== $attrs['slug'] ) {
						$key = 'pattern:' . $attrs['slug'];
						if ( ! isset( $seen[ $key ] ) ) {
							$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $attrs['slug'] );
							$content = $pattern['content'] ?? null;
						}
					}
					break;
				case 'core/block':
					if ( isset( $attrs['ref'] ) && is_numeric( $attrs['ref'] ) && (int) $attrs['ref'] > 0 ) {
						$key = 'block:' . (int) $attrs['ref'];
						if ( ! isset( $seen[ $key ] ) ) {
							$post = get_post( (int) $attrs['ref'] );
							if ( $post instanceof WP_Post && 'wp_block' === $post->post_type && 'publish' === $post->post_status && empty( $post->post_password ) ) {
								$content = $post->post_content;
							}
						}
					}
					break;
				case 'core/template-part':
					$theme = $attrs['theme'] ?? get_stylesheet();
					if ( get_stylesheet() === $theme && isset( $attrs['slug'] ) && is_string( $attrs['slug'] ) && '' !== $attrs['slug'] && 0 === validate_file( $attrs['slug'] ) ) {
						$id  = $theme . '//' . $attrs['slug'];
						$key = 'part:' . $id;
						if ( ! isset( $seen[ $key ] ) ) {
							$part    = get_block_template( $id, 'wp_template_part' );
							$content = $part->content ?? null;
						}
					}
					break;
			}
			if ( null !== $key ) {
				$seen[ $key ] = true;
			}
			if ( ( is_string( $content ) && self::has_manual_block( parse_blocks( $content ), $seen ) )
				|| self::has_manual_block( $block['innerBlocks'], $seen )
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Filter a parsed block list without losing the parent blocks' innerContent placeholders.
	 *
	 * @param array $blocks   Parsed blocks.
	 * @param bool  $keep_one Whether to keep the next generated block.
	 * @return array
	 */
	private static function deduplicate_blocks( $blocks, &$keep_one ) {
		$result = array();
		$anchor = null;
		foreach ( $blocks as $index => $block ) {
			$is_anchor = self::ANCHOR === $block['blockName'];
			if ( self::is_hooked_block( $block ) ) {
				if ( ! $keep_one ) {
					// Core adds ignoredHookedBlocks on insertion; don't persist an opt-out for a discarded block.
					if ( null !== $anchor && isset( $result[ $anchor ]['attrs']['metadata']['ignoredHookedBlocks'] ) ) {
						$metadata                        = &$result[ $anchor ]['attrs']['metadata'];
						$metadata['ignoredHookedBlocks'] = array_values( array_diff( $metadata['ignoredHookedBlocks'], array( self::BLOCK ) ) );
						if ( ! $metadata['ignoredHookedBlocks'] ) {
							unset( $metadata['ignoredHookedBlocks'] );
						}
						if ( ! $metadata ) {
							unset( $result[ $anchor ]['attrs']['metadata'] );
						}
						unset( $metadata );
					}
					continue;
				}
				$keep_one = false;
				unset( $block['attrs']['metadata'][ self::HOOKED_MARKER ] );
				if ( empty( $block['attrs']['metadata'] ) ) {
					unset( $block['attrs']['metadata'] );
				}
			}

			$children    = self::deduplicate_blocks( $block['innerBlocks'], $keep_one );
			$content     = array();
			$child_index = 0;
			foreach ( $block['innerContent'] as $part ) {
				if ( null !== $part || isset( $children[ $child_index++ ] ) ) {
					$content[] = $part;
				}
			}

			$block['innerBlocks']  = array_values( $children );
			$block['innerContent'] = $content;
			$result[ $index ]      = $block;
			if ( $is_anchor ) {
				$anchor = $index;
			}
		}

		return $result;
	}
}
