<?php
/**
 * Proposed changes to navigation menus (wp_navigation posts).
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals;

use WP_Block_List;
use WP_Error;

/**
 * One item replaces one menu's links. Links are stored as a list, not markup, so a link can refer to new content.
 *
 * The markup is built when previewing and applying, once new content has an ID and, on apply, a permalink.
 */
class Navigation_Handler implements Proposal_Ref_Handler {

	const TYPE = 'navigation';

	/** Request keys. */
	const KEYS = array( 'menu_id', 'links' );

	/** Keys a link takes. */
	const LINK_KEYS = array( 'label', 'post_id', 'url', 'children' );

	/** Post types a link can point at. */
	const LINK_POST_TYPES = array( 'page', 'post' );

	/** Most links in a menu, nested ones included. */
	const MAX_LINKS = 100;

	/** Deepest nesting: a link, its submenu, and one more. */
	const MAX_DEPTH = 3;

	/**
	 * Proposed links by menu ID, while previewing.
	 *
	 * @var array<int, array>
	 */
	private $previewed = array();

	/**
	 * Attributes of the navigation block rendering one of the previewed menus, while it renders.
	 *
	 * @var array|null
	 */
	private $rendering = null;

	/**
	 * {@inheritDoc}
	 *
	 * The request takes menu_id and links, the whole new list. Each link has a label and a post_id
	 * (or a ref to a new page or post) or a url, and may have children.
	 *
	 * @param array $request The agent's request for this item.
	 */
	public function build( array $request ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new WP_Error( 'proposal_forbidden', 'You cannot change this site\'s menus.' );
		}
		$unknown = array_diff( array_keys( $request ), self::KEYS );
		if ( $unknown ) {
			return new WP_Error( 'proposal_invalid_item', sprintf( 'Menu changes cannot include %s. Known keys: %s.', implode( ', ', $unknown ), implode( ', ', self::KEYS ) ) );
		}
		$menu_id = $request['menu_id'] ?? null;
		$menu    = is_int( $menu_id ) && $menu_id > 0 ? get_post( $menu_id ) : null;
		if ( ! $menu || 'wp_navigation' !== $menu->post_type || 'publish' !== $menu->post_status ) {
			return new WP_Error( 'proposal_invalid_item', 'menu_id must be the ID of a published navigation menu (a wp_navigation post).' );
		}
		if ( ! is_array( $request['links'] ?? null ) || ! array_is_list( $request['links'] ) ) {
			return new WP_Error( 'proposal_invalid_item', 'links must be a list of links.' );
		}

		$count = 0;
		$links = self::normalize_links( $request['links'], 1, $count );
		if ( is_wp_error( $links ) ) {
			return $links;
		}
		$markup = self::markup( $links );
		if ( $markup === $menu->post_content ) {
			return new WP_Error( 'proposal_no_changes', 'The menu already has these links. Nothing to propose.' );
		}

		$summary = self::summarize( parse_blocks( $menu->post_content ) );
		return array(
			'target' => array( 'menu_id' => $menu_id ),
			'base'   => array(
				'modified_gmt' => $menu->post_modified_gmt,
				'content_hash' => md5( $menu->post_content ),
				'title'        => $menu->post_title,
				'links'        => $summary['links'],
				'other'        => $summary['other'],
			),
			'change' => array( 'links' => $links ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function is_valid( array $item ): bool {
		$base = $item['base'];
		if ( array( 'menu_id' ) !== array_keys( $item['target'] ) || ! is_int( $item['target']['menu_id'] ) || $item['target']['menu_id'] <= 0 ) {
			return false;
		}
		if ( array( 'modified_gmt', 'content_hash', 'title', 'links', 'other' ) !== array_keys( $base ) || ! is_string( $base['modified_gmt'] ) || ! is_string( $base['content_hash'] ) || ! is_string( $base['title'] ) ) {
			return false;
		}
		foreach ( array( 'links', 'other' ) as $key ) {
			if ( ! is_array( $base[ $key ] ) || ! array_is_list( $base[ $key ] ) || array_filter( $base[ $key ], static fn( $line ) => ! is_string( $line ) ) ) {
				return false;
			}
		}
		$count = 0;
		return array( 'links' ) === array_keys( $item['change'] ) && self::is_valid_links( $item['change']['links'], 1, $count );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function targets( array $item ): array {
		return array( 'navigation:' . $item['target']['menu_id'] );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function can_review( array $item ): bool { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		return current_user_can( 'edit_theme_options' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function conflicts( array $item ): array {
		$menu = get_post( $item['target']['menu_id'] );
		if ( ! $menu || 'wp_navigation' !== $menu->post_type || 'publish' !== $menu->post_status ) {
			return array( array( 'reason' => 'The menu was deleted.' ) );
		}
		if ( $menu->post_modified_gmt !== $item['base']['modified_gmt'] || md5( $menu->post_content ) !== $item['base']['content_hash'] ) {
			return array( array( 'reason' => 'The menu changed.' ) );
		}
		$conflicts = array();
		foreach ( self::linked_posts( $item['change']['links'] ) as $link ) {
			$post = get_post( $link['post_id'] );
			// A new page is a draft until the proposal publishes it first.
			$allowed = isset( $link['ref'] ) ? array( 'draft', 'publish' ) : array( 'publish' );
			if ( ! $post || ! in_array( $post->post_status, $allowed, true ) ) {
				$conflicts[] = array(
					'reason' => isset( $link['ref'] )
						? sprintf( 'The new page "%s" for the link "%s" was deleted.', $link['ref'], $link['label'] )
						: sprintf( 'The link "%s" points at %d, which is no longer published.', $link['label'], $link['post_id'] ),
				);
			}
		}
		return $conflicts;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 * @param array $ids  Ref => post ID.
	 */
	public function resolve_refs( array $item, array $ids ): array {
		$resolve                 = static function ( array $links ) use ( &$resolve, $ids ): array {
			foreach ( $links as $index => $link ) {
				if ( isset( $link['ref'] ) ) {
					$links[ $index ]['post_id'] = (int) ( $ids[ $link['ref'] ] ?? 0 );
				}
				if ( isset( $link['children'] ) ) {
					$links[ $index ]['children'] = $resolve( $link['children'] );
				}
			}
			return $links;
		};
		$item['change']['links'] = $resolve( $item['change']['links'] );
		return $item;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $items Stored items.
	 */
	public function start_preview( array $items ): void {
		foreach ( $items as $item ) {
			$this->previewed[ $item['target']['menu_id'] ] = $item['change']['links'];
		}
		// Core reads the menu with get_post(), which no query filter reaches, so the rendered links are replaced.
		add_filter( 'render_block_data', array( $this, 'track_navigation_block' ), 10, 1 );
		add_filter( 'block_core_navigation_render_inner_blocks', array( $this, 'filter_inner_blocks' ), 10, 1 );
		add_filter( 'wp_insert_post_empty_content', array( $this, 'block_menu_write' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Note which previewed menu the navigation block about to render shows, if any.
	 *
	 * @param array $parsed_block Parsed block.
	 * @return array
	 */
	public function track_navigation_block( $parsed_block ) {
		if ( 'core/navigation' === ( $parsed_block['blockName'] ?? null ) ) {
			$ref             = (int) ( $parsed_block['attrs']['ref'] ?? 0 );
			$this->rendering = isset( $this->previewed[ $ref ] ) ? $parsed_block['attrs'] : null;
		}
		return $parsed_block;
	}

	/**
	 * Render the proposed links in place of a previewed menu's.
	 *
	 * @param WP_Block_List $inner_blocks Inner blocks.
	 * @return WP_Block_List
	 */
	public function filter_inner_blocks( $inner_blocks ) {
		if ( null === $this->rendering ) {
			return $inner_blocks;
		}
		$attributes      = $this->rendering;
		$this->rendering = null;
		// Core adds hooked blocks, such as a mini cart, when it renders a menu; they stay after apply.
		$markup = apply_block_hooks_to_content_from_post_object( self::markup( $this->previewed[ (int) $attributes['ref'] ] ), get_post( (int) $attributes['ref'] ) );
		return new WP_Block_List( parse_blocks( $markup ), $attributes );
	}

	/**
	 * Refuse writes to a previewed menu.
	 *
	 * @param bool  $maybe_empty Whether core treats the post as empty.
	 * @param array $postarr     Post data.
	 */
	public function block_menu_write( $maybe_empty, $postarr ) {
		return isset( $this->previewed[ (int) ( $postarr['ID'] ?? 0 ) ] ) ? true : $maybe_empty;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Menus usually show in the header, on every page.
	 *
	 * @param array $item Stored item.
	 */
	public function preview_target( array $item ): ?string { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		return home_url( '/' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * New content was published by its earlier item, so links get their final permalinks here.
	 *
	 * @param array $item Stored item.
	 */
	public function apply( array $item ): array {
		$markup = self::markup( $item['change']['links'] );
		$saved  = wp_update_post(
			wp_slash(
				array(
					'ID'           => $item['target']['menu_id'],
					'post_content' => $markup,
				)
			),
			true
		);
		if ( is_wp_error( $saved ) || get_post_field( 'post_content', $item['target']['menu_id'], 'raw' ) !== $markup ) {
			return array(
				'changed' => array(),
				'error'   => 'Could not save the menu.',
			);
		}
		return array( 'changed' => array( 'links' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array  $item   Stored item.
	 * @param string $status Proposal status.
	 */
	public function describe( array $item, string $status ): array { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		$entries = array(
			array(
				'label' => 'Menu',
				'kind'  => 'text',
				'to'    => sprintf( '%s (menu %d)', $item['base']['title'], $item['target']['menu_id'] ),
			),
			array(
				'label' => 'Links',
				'kind'  => 'list',
				'from'  => $item['base']['links'],
				'to'    => self::describe_links( $item['change']['links'] ),
			),
		);
		if ( $item['base']['other'] ) {
			$entries[] = array(
				'label' => 'Removed blocks',
				'kind'  => 'list',
				'from'  => $item['base']['other'],
				'to'    => array(),
			);
		}
		$entries[] = array(
			'label' => 'Note',
			'kind'  => 'text',
			'to'    => 'Menus are easiest to check in the preview.',
		);
		return $entries;
	}

	/**
	 * Validate and sanitize requested links.
	 *
	 * @param array $links Requested links.
	 * @param int   $depth Nesting depth, from 1.
	 * @param int   $count Links so far.
	 * @return array|WP_Error
	 */
	private static function normalize_links( array $links, int $depth, int &$count ) {
		$normalized = array();
		foreach ( $links as $link ) {
			if ( ++$count > self::MAX_LINKS ) {
				return new WP_Error( 'proposal_invalid_item', sprintf( 'A menu can have at most %d links.', self::MAX_LINKS ) );
			}
			if ( ! is_array( $link ) || array_diff( array_keys( $link ), self::LINK_KEYS ) ) {
				return new WP_Error( 'proposal_invalid_item', sprintf( 'Each link takes %s.', implode( ', ', self::LINK_KEYS ) ) );
			}
			$label = is_string( $link['label'] ?? null ) ? trim( wp_kses( $link['label'], 'title_save_pre' ) ) : '';
			if ( '' === $label ) {
				return new WP_Error( 'proposal_invalid_item', 'Each link needs a label.' );
			}
			if ( isset( $link['post_id'] ) === isset( $link['url'] ) ) {
				return new WP_Error( 'proposal_invalid_item', sprintf( 'The link "%s" needs a post_id or a url, not both.', $label ) );
			}

			$entry = array( 'label' => $label );
			if ( isset( $link['url'] ) ) {
				$url = is_string( $link['url'] ) ? esc_url_raw( $link['url'] ) : '';
				if ( '' === $url ) {
					return new WP_Error( 'proposal_invalid_item', sprintf( 'The link "%s" has an invalid url.', $label ) );
				}
				$entry['url'] = $url;
			} elseif ( is_array( $link['post_id'] ) && isset( $link['post_id']['ref'] ) ) {
				// The engine has checked the ref; its type is the new content's post type.
				if ( ! in_array( $link['post_id']['type'] ?? null, self::LINK_POST_TYPES, true ) ) {
					return new WP_Error( 'proposal_invalid_ref', sprintf( 'The link "%s" must refer to a new page or post.', $label ) );
				}
				$entry['post_id'] = 0;
				$entry['ref']     = (string) $link['post_id']['ref'];
			} else {
				$post = is_int( $link['post_id'] ) ? get_post( $link['post_id'] ) : null;
				if ( ! $post || ! in_array( $post->post_type, self::LINK_POST_TYPES, true ) || 'publish' !== $post->post_status ) {
					return new WP_Error( 'proposal_invalid_item', sprintf( 'The link "%s" must point at a published page or post.', $label ) );
				}
				$entry['post_id'] = (int) $post->ID;
			}

			if ( isset( $link['children'] ) ) {
				if ( ! is_array( $link['children'] ) || ! array_is_list( $link['children'] ) || ! $link['children'] ) {
					return new WP_Error( 'proposal_invalid_item', sprintf( 'The children of "%s" must be a list of links.', $label ) );
				}
				if ( $depth >= self::MAX_DEPTH ) {
					return new WP_Error( 'proposal_invalid_item', sprintf( 'Menus can nest at most %d levels.', self::MAX_DEPTH ) );
				}
				$children = self::normalize_links( $link['children'], $depth + 1, $count );
				if ( is_wp_error( $children ) ) {
					return $children;
				}
				$entry['children'] = $children;
			}
			$normalized[] = $entry;
		}
		return $normalized;
	}

	/**
	 * Whether stored links have a shape normalize_links() and resolve_refs() could have produced.
	 *
	 * @param mixed $links Stored links.
	 * @param int   $depth Nesting depth, from 1.
	 * @param int   $count Links so far.
	 */
	private static function is_valid_links( $links, int $depth, int &$count ): bool {
		if ( ! is_array( $links ) || ! array_is_list( $links ) || ( $depth > 1 && ! $links ) || $depth > self::MAX_DEPTH ) {
			return false;
		}
		foreach ( $links as $link ) {
			if ( ++$count > self::MAX_LINKS || ! is_array( $link ) || ! is_string( $link['label'] ?? null ) || '' === $link['label'] ) {
				return false;
			}
			$keys = array_keys( $link );
			if ( isset( $link['url'] ) ) {
				$valid = is_string( $link['url'] ) && '' !== $link['url'] && ! array_diff( $keys, array( 'label', 'url', 'children' ) );
			} else {
				$valid = is_int( $link['post_id'] ?? null ) && $link['post_id'] > 0
					&& ( ! array_key_exists( 'ref', $link ) || Proposal_Refs::is_slug( $link['ref'] ) )
					&& ! array_diff( $keys, array( 'label', 'post_id', 'ref', 'children' ) );
			}
			if ( ! $valid || ( array_key_exists( 'children', $link ) && ! self::is_valid_links( $link['children'], $depth + 1, $count ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Links as navigation block markup.
	 *
	 * @param array $links Stored links.
	 */
	private static function markup( array $links ): string {
		// Saving runs kses on block attributes for users without unfiltered_html, which would make the read-back differ.
		return wp_kses_post( serialize_blocks( array_map( array( __CLASS__, 'link_block' ), $links ) ) );
	}

	/**
	 * One link as a parsed navigation-link block, or navigation-submenu when it has children.
	 *
	 * @param array $link Stored link.
	 */
	private static function link_block( array $link ): array {
		if ( isset( $link['url'] ) ) {
			$attrs = array(
				'label' => $link['label'],
				'url'   => $link['url'],
				'kind'  => 'custom',
			);
		} else {
			// Before resolve_refs(), a new page has no ID; get_post( 0 ) would be the global post.
			$post  = $link['post_id'] ? get_post( $link['post_id'] ) : null;
			$attrs = array(
				'label' => $link['label'],
				'type'  => $post ? $post->post_type : 'page',
				'id'    => $link['post_id'],
				'url'   => $post ? (string) get_permalink( $post ) : '',
				'kind'  => 'post-type',
			);
		}
		$children = array_map( array( __CLASS__, 'link_block' ), $link['children'] ?? array() );
		return array(
			'blockName'    => $children ? 'core/navigation-submenu' : 'core/navigation-link',
			'attrs'        => $attrs,
			'innerBlocks'  => $children,
			'innerHTML'    => '',
			'innerContent' => array_fill( 0, count( $children ), null ),
		);
	}

	/**
	 * Links that point at posts, nested ones included.
	 *
	 * @param array $links Stored links.
	 * @return array[]
	 */
	private static function linked_posts( array $links ): array {
		$linked = array();
		foreach ( $links as $link ) {
			if ( isset( $link['post_id'] ) ) {
				$linked[] = $link;
			}
			$linked = array_merge( $linked, self::linked_posts( $link['children'] ?? array() ) );
		}
		return $linked;
	}

	/**
	 * A live menu's links as lines, and the titles of its other blocks.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param int   $depth  Nesting depth, from 0.
	 * @return array{links: string[], other: string[]}
	 */
	private static function summarize( array $blocks, int $depth = 0 ): array {
		$summary = array(
			'links' => array(),
			'other' => array(),
		);
		foreach ( $blocks as $block ) {
			$name = $block['blockName'];
			if ( null === $name ) {
				continue;
			}
			if ( in_array( $name, array( 'core/navigation-link', 'core/navigation-submenu' ), true ) ) {
				$attrs              = $block['attrs'];
				$summary['links'][] = str_repeat( '— ', $depth ) . sprintf( '%s → %s', wp_strip_all_tags( (string) ( $attrs['label'] ?? '' ) ), $attrs['url'] ?? '' );
				$nested             = self::summarize( $block['innerBlocks'], $depth + 1 );
				$summary['links']   = array_merge( $summary['links'], $nested['links'] );
				$summary['other']   = array_merge( $summary['other'], $nested['other'] );
			} else {
				$type               = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
				$summary['other'][] = $type && $type->title ? $type->title : $name;
			}
		}
		return $summary;
	}

	/**
	 * Proposed links as lines.
	 *
	 * @param array $links Stored links.
	 * @param int   $depth Nesting depth, from 0.
	 * @return string[]
	 */
	private static function describe_links( array $links, int $depth = 0 ): array {
		$lines = array();
		foreach ( $links as $link ) {
			if ( isset( $link['url'] ) ) {
				$target = $link['url'];
			} elseif ( isset( $link['ref'] ) ) {
				$target = sprintf( 'new %s "%s"', get_post_type( $link['post_id'] ) ? get_post_type( $link['post_id'] ) : 'page', get_the_title( $link['post_id'] ) );
			} else {
				$target = sprintf( '%s (%s %d)', get_the_title( $link['post_id'] ), get_post_type( $link['post_id'] ), $link['post_id'] );
			}
			$lines[] = str_repeat( '— ', $depth ) . sprintf( '%s → %s', wp_strip_all_tags( $link['label'] ), $target );
			$lines   = array_merge( $lines, self::describe_links( $link['children'] ?? array(), $depth + 1 ) );
		}
		return $lines;
	}
}
