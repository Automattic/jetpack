<?php
/**
 * Proposed changes to the active theme's templates and template parts.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals;

use WP_Block_Template;
use WP_Error;

/**
 * One item replaces one template's block markup. A template the site hasn't customised has no post until apply creates one.
 */
class Template_Handler implements Proposal_Handler {

	const TYPE = 'template';

	/** Template post type => label. */
	const TEMPLATE_TYPES = array(
		'wp_template'      => 'Template',
		'wp_template_part' => 'Template part',
	);

	/** Request keys. */
	const KEYS = array( 'template_type', 'slug', 'content' );

	/**
	 * Proposed content by template ID ("theme//slug"), then by template type, while previewing.
	 *
	 * @var array<string, array<string, string>>
	 */
	private $previewed = array();

	/**
	 * Proposed content by template post ID, while previewing.
	 *
	 * @var array<int, string>
	 */
	private $previewed_posts = array();

	/**
	 * {@inheritDoc}
	 *
	 * The request takes template_type, slug and content, the whole new block markup.
	 *
	 * @param array $request The agent's request for this item.
	 */
	public function build( array $request ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new WP_Error( 'proposal_forbidden', 'You cannot change this site\'s templates.' );
		}
		$unknown = array_diff( array_keys( $request ), self::KEYS );
		if ( $unknown ) {
			return new WP_Error( 'proposal_invalid_item', sprintf( 'Template changes cannot include %s. Known keys: %s.', implode( ', ', $unknown ), implode( ', ', self::KEYS ) ) );
		}
		$type = $request['template_type'] ?? null;
		if ( ! is_string( $type ) || ! isset( self::TEMPLATE_TYPES[ $type ] ) ) {
			return new WP_Error( 'proposal_invalid_item', sprintf( 'template_type must be %s.', implode( ' or ', array_keys( self::TEMPLATE_TYPES ) ) ) );
		}
		$slug = $request['slug'] ?? null;
		if ( ! is_string( $slug ) || '' === $slug || sanitize_title( $slug ) !== $slug ) {
			return new WP_Error( 'proposal_invalid_item', 'slug must be a template slug, such as "index" or "header".' );
		}
		if ( ! is_string( $request['content'] ?? null ) ) {
			return new WP_Error( 'proposal_invalid_item', 'content must be the template\'s whole block markup.' );
		}

		$id       = get_stylesheet() . '//' . $slug;
		$template = get_block_template( $id, $type );
		if ( ! $template ) {
			return new WP_Error( 'proposal_invalid_item', sprintf( 'The active theme has no %s "%s". New templates are not supported yet.', strtolower( self::TEMPLATE_TYPES[ $type ] ), $slug ) );
		}

		// Filtered even for users with unfiltered_html, as post changes are, so the preview shows what apply saves.
		$submitted = $request['content'];
		$content   = wp_kses_post( $submitted );
		if ( ! self::block_counts( $content ) ) {
			return new WP_Error( 'proposal_invalid_item', 'content must hold block markup, such as <!-- wp:template-part {"slug":"header"} /-->.' );
		}
		if ( $content === $template->content ) {
			return new WP_Error( 'proposal_no_changes', sprintf( 'The %s already has this content. Nothing to propose.', strtolower( self::TEMPLATE_TYPES[ $type ] ) ) );
		}

		$built = array(
			'target' => array(
				'template_type' => $type,
				'id'            => $id,
			),
			'base'   => self::base( $template ),
			'change' => array( 'content' => $content ),
		);
		if ( $submitted !== $content ) {
			/** This filter is documented in handlers/class-post-fields-handler.php */
			$built['warning'] = apply_filters( 'jetpack_proposals_content_warnings', null, $submitted, $content );
		}
		return $built;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function is_valid( array $item ): bool {
		$target = $item['target'];
		$base   = $item['base'];
		if ( array( 'template_type', 'id' ) !== array_keys( $target ) || ! is_string( $target['template_type'] ) || ! isset( self::TEMPLATE_TYPES[ $target['template_type'] ] ) ) {
			return false;
		}
		if ( ! is_string( $target['id'] ) || ! preg_match( '#^[^/]+(?:/[^/]+)?//[a-z0-9_-]+$#', $target['id'] ) ) {
			return false;
		}
		if ( array( 'post_id', 'content_hash', 'title', 'blocks' ) !== array_keys( $base ) || ! is_int( $base['post_id'] ) || $base['post_id'] < 0 || ! is_string( $base['content_hash'] ) || ! is_string( $base['title'] ) || ! is_array( $base['blocks'] ) ) {
			return false;
		}
		foreach ( $base['blocks'] as $name => $count ) {
			if ( ! is_string( $name ) || ! is_int( $count ) || $count < 1 ) {
				return false;
			}
		}
		return array( 'content' ) === array_keys( $item['change'] ) && is_string( $item['change']['content'] ) && '' !== $item['change']['content'];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function targets( array $item ): array {
		return array( $item['target']['template_type'] . ':' . $item['target']['id'] );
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
		$label = strtolower( self::TEMPLATE_TYPES[ $item['target']['template_type'] ] );
		if ( 0 !== strpos( $item['target']['id'], get_stylesheet() . '//' ) ) {
			return array( array( 'reason' => 'The site switched themes.' ) );
		}
		$template = get_block_template( $item['target']['id'], $item['target']['template_type'] );
		if ( ! $template ) {
			return array( array( 'reason' => sprintf( 'The %s no longer exists.', $label ) ) );
		}
		$live = self::base( $template );
		if ( $live['post_id'] !== $item['base']['post_id'] || $live['content_hash'] !== $item['base']['content_hash'] ) {
			return array( array( 'reason' => sprintf( 'The %s changed.', $label ) ) );
		}
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $items Stored items.
	 */
	public function start_preview( array $items ): void {
		foreach ( $items as $item ) {
			$content = wp_kses_post( $item['change']['content'] );

			$this->previewed[ $item['target']['id'] ][ $item['target']['template_type'] ] = $content;
			if ( $item['base']['post_id'] ) {
				$this->previewed_posts[ $item['base']['post_id'] ] = $content;
			}
		}
		// Customised template parts are read with WP_Query, not through the template filters.
		add_filter( 'posts_results', array( $this, 'filter_posts_results' ), 10, 1 );
		add_filter( 'get_block_templates', array( $this, 'filter_templates' ), PHP_INT_MAX, 3 );
		add_filter( 'get_block_template', array( $this, 'filter_template' ), PHP_INT_MAX, 3 );
		add_filter( 'get_block_file_template', array( $this, 'filter_template' ), PHP_INT_MAX, 3 );
		// Anything that saves a template during the preview would save the overlay.
		add_filter( 'wp_insert_post_empty_content', array( $this, 'block_template_write' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Show the proposed content on customised template posts. Clones, since the object cache is shared.
	 *
	 * @param \WP_Post[] $posts Query results.
	 * @return \WP_Post[]
	 */
	public function filter_posts_results( array $posts ): array {
		foreach ( $posts as $index => $post ) {
			if ( isset( $this->previewed_posts[ (int) $post->ID ] ) && isset( self::TEMPLATE_TYPES[ $post->post_type ] ) ) {
				$overlay               = clone $post;
				$overlay->post_content = $this->previewed_posts[ (int) $post->ID ];
				$posts[ $index ]       = $overlay;
			}
		}
		return $posts;
	}

	/**
	 * Show the proposed content in a template list.
	 *
	 * @param WP_Block_Template[] $templates     Templates.
	 * @param array               $query         Query.
	 * @param string              $template_type Template type.
	 * @return WP_Block_Template[]
	 */
	public function filter_templates( $templates, $query, $template_type ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Filter signature.
		foreach ( (array) $templates as $index => $template ) {
			$templates[ $index ] = $this->filter_template( $template, $template->id ?? '', $template_type );
		}
		return $templates;
	}

	/**
	 * Show the proposed content in a template.
	 *
	 * @param WP_Block_Template|null $template      Template.
	 * @param string                 $id            Template ID.
	 * @param string                 $template_type Template type.
	 * @return WP_Block_Template|null
	 */
	public function filter_template( $template, $id, $template_type ) {
		if ( ! $template instanceof WP_Block_Template || ! isset( $this->previewed[ $template->id ][ $template_type ] ) ) {
			return $template;
		}
		$overlay          = clone $template;
		$overlay->content = $this->previewed[ $template->id ][ $template_type ];
		return $overlay;
	}

	/**
	 * Refuse writes to templates and template parts during the preview.
	 *
	 * @param bool  $maybe_empty Whether core treats the post as empty.
	 * @param array $postarr     Post data.
	 */
	public function block_template_write( $maybe_empty, $postarr ) {
		return isset( self::TEMPLATE_TYPES[ $postarr['post_type'] ?? '' ] ) ? true : $maybe_empty;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Template parts and most templates show on the home page; the description names the template.
	 *
	 * @param array $item Stored item.
	 */
	public function preview_target( array $item ): ?string { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		return home_url( '/' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Saved as the site editor saves it: the customised post is updated, or created for a theme template.
	 *
	 * @param array $item Stored item.
	 */
	public function apply( array $item ): array {
		$type     = $item['target']['template_type'];
		$label    = strtolower( self::TEMPLATE_TYPES[ $type ] );
		$template = get_block_template( $item['target']['id'], $type );
		$content  = wp_kses_post( $item['change']['content'] );
		if ( ! $template ) {
			return array(
				'changed' => array(),
				'error'   => sprintf( 'The %s no longer exists.', $label ),
			);
		}

		if ( $template->wp_id ) {
			$changes = array(
				'ID'           => (int) $template->wp_id,
				'post_content' => $content,
			);
		} else {
			$terms = array( 'wp_theme' => $template->theme );
			if ( 'wp_template_part' === $type ) {
				$terms['wp_template_part_area'] = $template->area;
			}
			$changes = array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_name'    => $template->slug,
				'post_title'   => $template->title,
				'post_excerpt' => $template->description,
				'post_content' => $content,
				'tax_input'    => $terms,
			);
		}
		// As the site editor saves: hooked blocks the markup leaves out stay out, so the result matches the preview.
		$changes = inject_ignored_hooked_blocks_metadata_attributes( (object) $changes );
		if ( is_wp_error( $changes ) ) {
			$post_id = $changes;
		} else {
			$content = $changes->post_content;
			$post_id = $template->wp_id ? wp_update_post( wp_slash( (array) $changes ), true ) : wp_insert_post( wp_slash( (array) $changes ), true );
		}

		$saved = is_wp_error( $post_id ) ? null : get_post( (int) $post_id );
		$after = get_block_template( $item['target']['id'], $type );
		if ( ! $saved || $saved->post_content !== $content || ! $after || (int) $after->wp_id !== (int) $saved->ID ) {
			return array(
				'changed' => array(),
				'error'   => sprintf( 'Could not save the %s.', $label ),
			);
		}
		return array( 'changed' => array( 'content' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Templates are hard to read in chat, so the description summarises and points at the preview.
	 *
	 * @param array  $item   Stored item.
	 * @param string $status Proposal status.
	 */
	public function describe( array $item, string $status ): array {
		$type    = $item['target']['template_type'];
		$slug    = substr( $item['target']['id'], strpos( $item['target']['id'], '//' ) + 2 );
		$entries = array(
			array(
				'label' => self::TEMPLATE_TYPES[ $type ],
				'kind'  => 'text',
				// A theme part theme.json doesn't name is titled with its slug.
				'to'    => $item['base']['title'] === $slug ? $slug : sprintf( '%s (%s)', $item['base']['title'], $slug ),
			),
			array(
				'label' => 'Blocks',
				'kind'  => 'text',
				'to'    => self::describe_blocks( $item['base']['blocks'], self::block_counts( $item['change']['content'] ) ),
			),
		);

		$template = 'pending' === $status ? get_block_template( $item['target']['id'], $type ) : null;
		if ( $template ) {
			$entries[] = array(
				'label' => 'Markup',
				'kind'  => 'diff',
				'diff'  => Post_Fields_Handler::content_diff( $template->content, $item['change']['content'] ),
			);
		}
		$entries[] = array(
			'label' => 'Note',
			'kind'  => 'text',
			'to'    => 'Templates are hard to summarise: the preview is the real check.',
		);
		return $entries;
	}

	/**
	 * What conflicts compare, plus what descriptions need from the live template.
	 *
	 * @param WP_Block_Template $template Template.
	 * @return array{post_id: int, content_hash: string, title: string, blocks: array<string, int>}
	 */
	private static function base( WP_Block_Template $template ): array {
		return array(
			'post_id'      => (int) $template->wp_id,
			'content_hash' => md5( (string) $template->content ),
			'title'        => (string) $template->title,
			'blocks'       => self::block_counts( (string) $template->content ),
		);
	}

	/**
	 * Blocks by name, nested ones included.
	 *
	 * @param string $content Block markup.
	 * @return array<string, int>
	 */
	private static function block_counts( string $content ): array {
		$counts = array();
		$count  = static function ( array $blocks ) use ( &$count, &$counts ) {
			foreach ( $blocks as $block ) {
				if ( null !== $block['blockName'] ) {
					$counts[ $block['blockName'] ] = ( $counts[ $block['blockName'] ] ?? 0 ) + 1;
				}
				$count( $block['innerBlocks'] );
			}
		};
		$count( parse_blocks( $content ) );
		ksort( $counts );
		return $counts;
	}

	/**
	 * Blocks added and removed, by block title.
	 *
	 * @param array<string, int> $from Blocks before.
	 * @param array<string, int> $to   Blocks after.
	 */
	private static function describe_blocks( array $from, array $to ): string {
		$changes = array();
		foreach ( array_unique( array_merge( array_keys( $from ), array_keys( $to ) ) ) as $name ) {
			$difference = ( $to[ $name ] ?? 0 ) - ( $from[ $name ] ?? 0 );
			if ( $difference ) {
				$block     = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
				$title     = $block && $block->title ? $block->title : $name;
				$changes[] = sprintf( '%s %d %s', $difference > 0 ? 'Adds' : 'Removes', abs( $difference ), $title );
			}
		}
		return $changes ? implode( '; ', $changes ) . '.' : 'The same blocks, with changed attributes or text.';
	}
}
