<?php
/**
 * Jetpack Copy Post Abilities Registration
 *
 * Registers Jetpack Copy Post abilities with the WordPress Abilities API.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Plugin\Abilities;

use Automattic\Jetpack\WP_Abilities\Registrar;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers Jetpack Copy Post abilities with the WordPress Abilities API.
 *
 * Exposes one write ability that copies a post or page into a new draft
 * through the same code as the Copy link in the Posts list.
 */
class Copy_Post_Abilities extends Registrar {

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * Returns the category slug this registrar owns.
	 *
	 * @return string
	 */
	public static function get_category_slug(): string {
		return 'jetpack-copy-post';
	}

	/**
	 * Returns the category definition passed to wp_register_ability_category().
	 *
	 * @return array
	 */
	public static function get_category_definition(): array {
		return array(
			// "Jetpack" is a product name and should not be translated.
			'label'       => 'Jetpack Copy Post',
			'description' => 'Abilities for copying posts and pages into new drafts.',
		);
	}

	/**
	 * Returns the ability specs this registrar owns as a [ slug => spec ] map.
	 *
	 * @return array<string, array>
	 */
	public static function get_abilities(): array {
		return array(
			'jetpack-copy-post/copy-post' => array(
				'label'               => __( 'Copy a post', 'jetpack' ),
				'description'         => 'Copy, or duplicate, one post or page into a new draft, as the Duplicate link in the Posts list does. The draft gets the original\'s title, content, excerpt, categories and tags, featured image, post format, discussion settings, password, footnotes, and Likes and sharing settings, and the current user becomes its author. Terms in custom taxonomies are copied for every post type except posts and pages. The original is left unchanged, and the copy stays a draft until someone publishes it. Each call makes another draft, so repeating it creates duplicate copies. `title` replaces the copied title. The user must be able to edit the original and to create posts of its type. Copy Post supports posts, pages, testimonials and portfolio projects by default; other post types return an error. `edit_url` opens the draft in the editor.',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'post_id' ),
					'properties'           => array(
						'post_id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'ID of the post or page to copy.',
						),
						'title'   => array(
							'type'        => 'string',
							'description' => 'Title for the copy. When omitted or empty, the copy keeps the original title.',
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'   => array(
							'type'        => 'integer',
							'description' => 'ID of the new draft.',
						),
						'post_type' => array( 'type' => 'string' ),
						'title'     => array( 'type' => 'string' ),
						'edit_url'  => array(
							'type'        => 'string',
							'description' => 'Link that opens the draft in the editor.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'copy_post' ),
				'permission_callback' => array( __CLASS__, 'can_copy_post' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'public'       => true,
					'show_in_rest' => true,
					'mcp'          => array(
						'public' => true,
						'type'   => 'tool',
					),
				),
			),
		);
	}

	/**
	 * Permission check, matching the Copy link: the user can create posts of the source's type and edit the source.
	 *
	 * @param array|null $input Input matching the ability's input_schema.
	 * @return bool
	 */
	public static function can_copy_post( $input = null ): bool {
		$source = self::get_source_post( $input );
		if ( ! $source ) {
			// Lets the execute callback report an unknown ID to users who can copy posts.
			return current_user_can( 'edit_posts' );
		}

		$post_type = get_post_type_object( $source->post_type );
		return $post_type instanceof \WP_Post_Type
			&& current_user_can( $post_type->cap->create_posts )
			&& current_user_can( 'edit_post', $source->ID );
	}

	/**
	 * Execute: copy a post into a new draft.
	 *
	 * @param array|null $input Input matching the ability's input_schema.
	 * @return array|\WP_Error
	 */
	public static function copy_post( $input = null ) {
		$source = self::get_source_post( $input );
		if ( ! $source ) {
			return new \WP_Error(
				'jetpack_copy_post_invalid_post_id',
				__( 'There is no post with this ID. Check the ID of the post or page to copy.', 'jetpack' ),
				array( 'status' => 404 )
			);
		}

		$copier = new \Jetpack_Copy_Post();
		if ( ! $copier->supports_post_type( $source ) ) {
			return new \WP_Error(
				'jetpack_copy_post_invalid_post_type',
				sprintf(
					/* translators: %s: post type slug, such as "product". */
					__( 'Copy Post can’t copy posts of the "%s" type.', 'jetpack' ),
					$source->post_type
				),
				array( 'status' => 400 )
			);
		}

		$title    = isset( $input['title'] ) && is_string( $input['title'] ) ? trim( $input['title'] ) : '';
		$draft_id = $copier->copy_to_draft( $source, '' === $title ? null : $title );
		if ( is_wp_error( $draft_id ) ) {
			return $draft_id;
		}

		return array(
			'post_id'   => $draft_id,
			'post_type' => $source->post_type,
			'title'     => (string) get_post_field( 'post_title', $draft_id, 'raw' ),
			'edit_url'  => (string) get_edit_post_link( $draft_id, 'raw' ),
		);
	}

	/**
	 * The post named by the input's post_id, if it exists.
	 *
	 * @param array|null $input Ability input.
	 * @return \WP_Post|null
	 */
	private static function get_source_post( $input ) {
		// Unlike get_post(), it doesn't fall back to the global post for an ID of 0.
		$post = \WP_Post::get_instance( $input['post_id'] ?? 0 );
		return $post ? $post : null;
	}
}
