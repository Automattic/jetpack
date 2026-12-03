<?php
/**
 * The read-only abilities agents use while editing blocks.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Editor_Abilities;

use Automattic\Jetpack\WP_Abilities\Registrar;

/**
 * Registers the block schema and content guideline abilities.
 *
 * They keep the names WordPress.com Simple sites give them, which serve their own versions instead:
 * see the `jetpack_wp_abilities_should_register` filter in wpcom's `wpcom-jetpack-abilities.php`.
 */
class Editor_Abilities extends Registrar {

	private const READ_ONLY = array(
		'readonly'    => true,
		'destructive' => false,
		'idempotent'  => true,
	);

	/**
	 * Registered unless the site turns Jetpack's abilities off.
	 *
	 * @return bool
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * The category slug.
	 *
	 * @return string
	 */
	public static function get_category_slug(): string {
		return 'site-editing';
	}

	/**
	 * The category definition.
	 *
	 * @return array
	 */
	public static function get_category_definition(): array {
		return array(
			'label'       => __( 'Site Editing', 'jetpack-mu-wpcom' ),
			'description' => 'Abilities for editing site design and structure.',
		);
	}

	/**
	 * The ability definitions.
	 *
	 * @return array
	 */
	public static function get_abilities(): array {
		return array(
			'wpcom/get-block-schemas'      => array(
				'label'               => __( 'Get Block Schemas', 'jetpack-mu-wpcom' ),
				'description'         => 'This tool retrieves the full JSON schema for specified WordPress blocks.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'block_names' => array(
							'type'        => 'array',
							'description' => 'Array of block names to get schemas for (e.g., ["core/heading", "core/paragraph"])',
							'items'       => array( 'type' => 'string' ),
							'minItems'    => 1,
						),
					),
					'required'   => array( 'block_names' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => static fn( array $input ) => Block_Schemas::compact_schemas_for( $input['block_names'] ),
				'permission_callback' => array( __CLASS__, 'can_edit_posts' ),
				'meta'                => array(
					'instructions' => Block_Schemas::FORMAT_INSTRUCTIONS,
					'annotations'  => self::READ_ONLY,
					'show_in_rest' => true,
				),
			),
			'wpcom/get-content-guidelines' => array(
				'label'               => __( 'Get Content Guidelines', 'jetpack-mu-wpcom' ),
				'description'         => 'Returns site content guidelines for the specified category.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'category'   => array(
							'type'        => 'string',
							'description' => 'The guideline category to retrieve.',
							'enum'        => Content_Guidelines::CATEGORIES,
						),
						'block_type' => array(
							'type'        => 'string',
							'description' => 'Optional block name (e.g. "core/image"). When provided, returns block-specific guidelines instead of the category guidelines.',
						),
					),
					'required'   => array( 'category' ),
				),
				'output_schema'       => array( 'type' => array( 'string', 'null' ) ),
				'execute_callback'    => static fn( array $input ) => Content_Guidelines::get( $input['category'], $input['block_type'] ?? '' ),
				'permission_callback' => array( __CLASS__, 'can_edit_posts' ),
				'meta'                => array(
					'instructions' => <<<'INSTRUCTIONS'
Call this tool to retrieve site-specific content guidelines before generating or editing images.
- Use category "images" for general site image guidelines (brand style, colors, subject matter).
- Use block_type (e.g. "core/image") when a block context is available to retrieve block-specific guidelines, which take precedence over general image guidelines.
- Use category "site" for broader brand context (voice, tone, visual identity).
- If the tool returns null, no guidelines have been configured — proceed with the user's instructions.
INSTRUCTIONS
					,
					'annotations'  => self::READ_ONLY,
					'show_in_rest' => true,
				),
			),
		);
	}

	/**
	 * Both abilities are for people who write on the site.
	 *
	 * @return bool
	 */
	public static function can_edit_posts(): bool {
		return current_user_can( 'edit_posts' );
	}
}
