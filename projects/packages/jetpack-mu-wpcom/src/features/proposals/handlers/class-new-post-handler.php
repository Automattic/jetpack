<?php
/**
 * Proposed new pages and posts.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals;

use WP_Error;

/**
 * Each item is a draft, created when the proposal is stored and published when it is applied.
 */
class New_Post_Handler implements Proposal_Content_Handler {

	const TYPE = 'new_post';

	const POST_TYPES = array( 'post', 'page' );

	/** Request keys build() takes. The engine handles ref. */
	const KEYS = array( 'post_type', 'title', 'content', 'excerpt', 'slug' );

	/** On each draft a proposal created: the proposal's uuid. */
	const DRAFT_META = '_jetpack_proposal';

	/** Most of a new post's content an agent is sent. */
	const MAX_DESCRIBED_BYTES = 4096;

	/**
	 * Draft IDs this request is previewing.
	 *
	 * @var array<int, true>
	 */
	private $previewed = array();

	/**
	 * {@inheritDoc}
	 *
	 * The request takes post_type and title, plus any of: content, excerpt, slug.
	 *
	 * @param array $request The agent's request for this item.
	 */
	public function build( array $request ) {
		$unknown = array_diff( array_keys( $request ), self::KEYS );
		if ( $unknown ) {
			return new WP_Error( 'proposal_invalid_item', sprintf( 'New content cannot include %s.', implode( ', ', $unknown ) ) );
		}
		$post_type = $request['post_type'] ?? null;
		if ( ! in_array( $post_type, self::POST_TYPES, true ) ) {
			return new WP_Error( 'proposal_invalid_item', sprintf( 'New content must be a %s.', implode( ' or ', self::POST_TYPES ) ) );
		}
		$post_type_object = get_post_type_object( $post_type );
		if ( ! $post_type_object || ! current_user_can( $post_type_object->cap->create_posts ) ) {
			return new WP_Error( 'proposal_forbidden', sprintf( 'You cannot create a %s.', $post_type ) );
		}
		foreach ( array( 'title', 'content', 'excerpt', 'slug' ) as $key ) {
			if ( isset( $request[ $key ] ) && ! is_string( $request[ $key ] ) ) {
				return new WP_Error( 'proposal_invalid_item', sprintf( 'The %s of new content must be text.', $key ) );
			}
		}

		// Filtered even for users with unfiltered_html, as post changes are, so the preview shows what apply publishes.
		$fields = array(
			'post_title'   => wp_kses( $request['title'] ?? '', 'title_save_pre' ),
			'post_content' => wp_kses_post( $request['content'] ?? '' ),
			'post_excerpt' => wp_kses_post( $request['excerpt'] ?? '' ),
			'post_name'    => sanitize_title( $request['slug'] ?? '' ),
		);
		if ( '' === trim( $fields['post_title'] ) ) {
			return new WP_Error( 'proposal_invalid_item', sprintf( 'A new %s needs a title.', $post_type ) );
		}

		$built     = array(
			'target' => array(
				'post_id'   => 0,
				'post_type' => $post_type,
			),
			'base'   => array(),
			'change' => array( 'fields' => $fields ),
		);
		$submitted = $request['content'] ?? '';
		if ( $submitted !== $fields['post_content'] ) {
			/** This filter is documented in handlers/class-post-fields-handler.php */
			$built['warning'] = apply_filters( 'jetpack_proposals_content_warnings', null, $submitted, $fields['post_content'] );
		}
		return $built;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array      $item     Built item.
	 * @param array|null $previous The same ref's item in the version being replaced.
	 * @param string     $uuid     The proposal's uuid.
	 */
	public function prepare( array $item, ?array $previous, string $uuid ) {
		$fields    = $item['change']['fields'];
		$post_type = $item['target']['post_type'];
		$draft     = $previous && $post_type === $previous['target']['post_type'] ? get_post( (int) $previous['target']['post_id'] ) : null;
		$draft     = $draft && 'draft' === $draft->post_status ? $draft : null;

		if ( $draft ) {
			$post_id = (int) $draft->ID;
			// An unchanged draft keeps its modified time, so a resent rejected version still hashes the same.
			$changed = array_filter( $fields, static fn( $value, $field ) => $value !== $draft->$field && ! ( 'post_name' === $field && '' === $value ), ARRAY_FILTER_USE_BOTH );
			if ( $changed ) {
				$updated = wp_update_post( wp_slash( array( 'ID' => $post_id ) + $changed ), true );
				if ( is_wp_error( $updated ) ) {
					return new WP_Error( 'proposal_not_saved', sprintf( 'Nothing was saved: the draft of the new %s could not be updated.', $post_type ) );
				}
			}
		} else {
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => $post_type,
						'post_status' => 'draft',
						'post_author' => get_current_user_id(),
						'meta_input'  => array( self::DRAFT_META => $uuid ),
					) + $fields
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				return new WP_Error( 'proposal_not_saved', sprintf( 'Nothing was saved: the draft of the new %s could not be created.', $post_type ) );
			}
		}

		$post = get_post( (int) $post_id );
		if ( ! $post ) {
			return new WP_Error( 'proposal_not_saved', sprintf( 'Nothing was saved: the draft of the new %s could not be read back.', $post_type ) );
		}
		$item['target']['post_id'] = (int) $post->ID;
		$item['base']              = array(
			'modified_gmt' => $post->post_modified_gmt,
			'content_hash' => md5( $post->post_content ),
		);
		$item['change']            = array( 'publish' => true );
		return $item;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item   Stored item.
	 * @param bool  $delete Delete outright.
	 */
	public function release( array $item, bool $delete ): void {
		$post = get_post( (int) $item['target']['post_id'] );
		// Only a draft still carrying the marker: someone may have published it, or reused the ID's post.
		if ( ! $post || 'draft' !== $post->post_status || ! get_post_meta( $post->ID, self::DRAFT_META, true ) ) {
			return;
		}
		if ( $delete ) {
			wp_delete_post( $post->ID, true );
		} else {
			wp_trash_post( $post->ID );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Built item.
	 */
	public function ref_type( array $item ): string {
		return (string) $item['target']['post_type'];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Prepared item.
	 */
	public function ref_id( array $item ): int {
		return (int) $item['target']['post_id'];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function is_valid( array $item ): bool {
		$target = $item['target'];
		$base   = $item['base'];
		return array( 'post_id', 'post_type' ) === array_keys( $target )
			&& is_int( $target['post_id'] ) && $target['post_id'] > 0
			&& in_array( $target['post_type'], self::POST_TYPES, true )
			&& array( 'modified_gmt', 'content_hash' ) === array_keys( $base )
			&& is_string( $base['modified_gmt'] ) && is_string( $base['content_hash'] )
			&& array( 'publish' => true ) === $item['change'];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function targets( array $item ): array {
		return array( 'post:' . $item['target']['post_id'] );
	}

	/**
	 * {@inheritDoc}
	 *
	 * A missing draft is a conflict, so the type's capability stands in for it.
	 *
	 * @param array $item Stored item.
	 */
	public function can_review( array $item ): bool {
		$post_id = (int) $item['target']['post_id'];
		if ( get_post( $post_id ) ) {
			return current_user_can( 'edit_post', $post_id ) && current_user_can( 'publish_post', $post_id );
		}
		$post_type_object = get_post_type_object( $item['target']['post_type'] );
		return $post_type_object && current_user_can( $post_type_object->cap->publish_posts );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function conflicts( array $item ): array {
		$post_id = (int) $item['target']['post_id'];
		$post    = get_post( $post_id );
		$noun    = 'new ' . $item['target']['post_type'];
		if ( ! $post || 'trash' === $post->post_status ) {
			$reason = sprintf( 'The draft of the %s was deleted.', $noun );
		} elseif ( 'draft' !== $post->post_status ) {
			$reason = sprintf( 'The draft of the %s was published or scheduled outside the proposal.', $noun );
		} elseif ( $post->post_modified_gmt !== $item['base']['modified_gmt'] || md5( $post->post_content ) !== $item['base']['content_hash'] ) {
			$reason = sprintf( 'The draft of the %s was edited outside the proposal.', $noun );
		} else {
			return array();
		}
		return array(
			array(
				'post_id' => $post_id,
				'reason'  => $reason,
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $items Stored items.
	 */
	public function start_preview( array $items ): void {
		foreach ( $items as $item ) {
			$this->previewed[ (int) $item['target']['post_id'] ] = true;
		}
		add_filter( 'posts_results', array( $this, 'filter_posts_results' ), 10, 1 );
		// Menu links skip unpublished posts, which would hide a link to a new page.
		add_filter( 'render_block_core_navigation_link_allowed_post_status', array( $this, 'allow_draft_links' ), 10, 2 );

		// The drafts keep their IDs, so anything that saves them during the preview would change the proposal.
		add_filter( 'wp_insert_post_empty_content', array( $this, 'block_post_write' ), PHP_INT_MAX, 2 );
		foreach ( array( 'add', 'update', 'delete' ) as $operation ) {
			add_filter( "{$operation}_post_metadata", array( $this, 'block_meta_write' ), PHP_INT_MAX, 2 );
		}
	}

	/**
	 * Show the drafts as published, so a new page can be the front page. Clones, since the object cache is shared.
	 *
	 * @param \WP_Post[] $posts Query results.
	 * @return \WP_Post[]
	 */
	public function filter_posts_results( array $posts ): array {
		foreach ( $posts as $index => $post ) {
			if ( isset( $this->previewed[ (int) $post->ID ] ) && 'draft' === $post->post_status ) {
				$overlay              = clone $post;
				$overlay->post_status = 'publish';
				$posts[ $index ]      = $overlay;
			}
		}
		return $posts;
	}

	/**
	 * Let a menu link to a previewed draft render.
	 *
	 * @param string[] $statuses   Allowed post statuses.
	 * @param array    $attributes Link block attributes.
	 * @return string[]
	 */
	public function allow_draft_links( $statuses, $attributes ) {
		return isset( $this->previewed[ (int) ( $attributes['id'] ?? 0 ) ] ) ? array_merge( (array) $statuses, array( 'draft' ) ) : $statuses;
	}

	/**
	 * Refuse saves to a previewed draft.
	 *
	 * @param bool  $maybe_empty Whether the post counts as empty.
	 * @param array $postarr     Post data.
	 * @return bool
	 */
	public function block_post_write( $maybe_empty, $postarr ) {
		return isset( $this->previewed[ (int) ( $postarr['ID'] ?? 0 ) ] ) ? true : $maybe_empty;
	}

	/**
	 * Refuse meta writes to a previewed draft.
	 *
	 * @param mixed $check     Short-circuit value.
	 * @param int   $object_id Post ID.
	 * @return mixed
	 */
	public function block_meta_write( $check, $object_id ) {
		return isset( $this->previewed[ (int) $object_id ] ) ? false : $check;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function preview_target( array $item ): ?string {
		$url = get_permalink( (int) $item['target']['post_id'] );
		return $url ? $url : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function apply( array $item ): array {
		$post_id = (int) $item['target']['post_id'];
		$result  = array(
			'post_id' => $post_id,
			'changed' => array(),
		);
		$updated = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $updated ) || 'publish' !== get_post_status( $post_id ) ) {
			$result['error'] = sprintf( 'Could not publish the new %s.', $item['target']['post_type'] );
			return $result;
		}
		delete_post_meta( $post_id, self::DRAFT_META );
		$result['changed'][] = 'published';
		return $result;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array  $item   Stored item.
	 * @param string $status Proposal status.
	 */
	public function describe( array $item, string $status ): array { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		$post = get_post( (int) $item['target']['post_id'] );
		$noun = 'page' === $item['target']['post_type'] ? 'page' : 'post';
		if ( ! $post ) {
			return array(
				array(
					'label' => 'New ' . $noun,
					'kind'  => 'text',
					'to'    => 'The draft was deleted.',
				),
			);
		}

		$entries = array(
			array(
				'label' => 'New ' . $noun,
				'kind'  => 'text',
				'to'    => $post->post_title,
			),
		);
		if ( '' !== $post->post_name ) {
			$entries[] = array(
				'label' => 'Slug',
				'kind'  => 'text',
				'to'    => $post->post_name,
			);
		}
		if ( '' !== $post->post_excerpt ) {
			$entries[] = array(
				'label' => 'Excerpt',
				'kind'  => 'text',
				'to'    => $post->post_excerpt,
			);
		}
		$content = $post->post_content;
		if ( strlen( $content ) > self::MAX_DESCRIBED_BYTES ) {
			$content = mb_strcut( $content, 0, self::MAX_DESCRIBED_BYTES ) . '…';
		}
		$entries[] = array(
			'label' => 'Content',
			'kind'  => 'text',
			'to'    => $content,
		);
		return $entries;
	}

	/**
	 * Label the proposal's drafts in wp-admin's post list, so editors know why they exist.
	 *
	 * @param string[] $states Post states.
	 * @param \WP_Post $post   Post.
	 * @return string[]
	 */
	public static function label_draft( $states, $post ) {
		if ( $post instanceof \WP_Post && 'draft' === $post->post_status && get_post_meta( $post->ID, self::DRAFT_META, true ) ) {
			$states['jetpack_proposal'] = __( 'Proposal', 'jetpack-mu-wpcom' );
		}
		return $states;
	}
}
