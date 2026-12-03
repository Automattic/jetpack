<?php
/**
 * Tests for the compact block schemas.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Editor_Abilities\Block_Schemas;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Editor_Abilities\Block_Schemas
 */
#[CoversClass( Block_Schemas::class )]
class Block_Schemas_Test extends \WorDBless\BaseTestCase {

	/**
	 * Run a private method.
	 *
	 * @param string $method Method name.
	 * @param mixed  $arg    Its argument.
	 * @return array
	 */
	private static function call( string $method, $arg ): array {
		return ( new ReflectionMethod( Block_Schemas::class, $method ) )->invoke( null, $arg );
	}

	/**
	 * A schema in the shape serialize_block_type() returns.
	 *
	 * @param array $overrides Keys to replace.
	 * @return array
	 */
	private static function verbose_schema( array $overrides = array() ): array {
		return array_merge(
			array(
				'name'           => 'core/group',
				'title'          => 'Group',
				'description'    => 'Gather blocks in a layout container.',
				'category'       => 'design',
				'keywords'       => array( 'container' ),
				'styles'         => array(
					array(
						'name'  => 'rounded',
						'label' => 'Rounded',
					),
				),
				'variations'     => array(
					array(
						'name'  => 'group-row',
						'title' => 'Row',
						'icon'  => '<svg></svg>',
					),
				),
				'supports'       => array( 'align' => array( 'wide', 'full' ) ),
				'example'        => array( 'attributes' => array() ),
				'style'          => 'wp-block-group',
				'attributes'     => array(
					'tagName'         => array(
						'type'    => 'string',
						'default' => 'group',
					),
					'align'           => array(
						'type' => 'string',
						'enum' => array( 'wide', 'full' ),
					),
					'lock'            => array( 'type' => 'object' ),
					'backgroundColor' => array(
						'type'        => 'string',
						'description' => 'Only for theme palette slugs.',
					),
					'style'           => array(
						'type'       => 'object',
						'properties' => array(
							'typography' => array( 'type' => 'object' ),
							'color'      => array( 'type' => 'object' ),
						),
					),
				),
				'allowed_blocks' => null,
			),
			$overrides
		);
	}

	public function test_keeps_only_what_an_editing_agent_acts_on(): void {
		$compact = self::call( 'compact_schema', self::verbose_schema() );

		$this->assertSame(
			array(
				'name'          => 'core/group',
				'title'         => 'Group',
				'description'   => 'Gather blocks in a layout container.',
				'attrs'         => array(
					'tagName'         => 'string=group',
					'align'           => 'string(wide|full)',
					'backgroundColor' => 'string',
				),
				'styleSupports' => array( 'color', 'typography' ),
				'blockStyles'   => array( 'rounded' ),
				'variations'    => array( 'group-row' ),
			),
			$compact
		);
	}

	/**
	 * Schema fields and what their compact form should hold.
	 *
	 * @return array
	 */
	public static function optional_fields(): array {
		return array(
			'nesting rules'      => array( array( 'allowed_blocks' => array( 'core/column' ) ), 'allowedBlocks', array( 'core/column' ) ),
			'no nesting rules'   => array( array( 'allowed_blocks' => null ), 'allowedBlocks', null ),
			'no style supports'  => array( array( 'attributes' => array() ), 'styleSupports', null ),
			'a per-block note'   => array( array( 'additional_instructions' => array( 'instructions' => 'Use columns.' ) ), 'note', 'Use columns.' ),
			'a per-block sample' => array( array( 'additional_instructions' => array( 'example_json' => array( 'name' => 'core/quote' ) ) ), 'exampleJson', array( 'name' => 'core/quote' ) ),
		);
	}

	/**
	 * Optional keys appear only when the schema sets them: an empty one would read as an empty set.
	 *
	 * @param array  $overrides Schema keys to replace.
	 * @param string $key       Compact key.
	 * @param mixed  $expected  Its value, or null when it should be absent.
	 * @dataProvider optional_fields
	 */
	#[DataProvider( 'optional_fields' )]
	public function test_optional_fields( array $overrides, string $key, $expected ): void {
		$compact = self::call( 'compact_schema', self::verbose_schema( $overrides ) );

		$this->assertSame( $expected, $compact[ $key ] ?? null );
	}

	/**
	 * Attributes and how they read.
	 *
	 * @return array
	 */
	public static function attributes(): array {
		return array(
			'boolean default' => array(
				array(
					'type'    => 'boolean',
					'default' => false,
				),
				'boolean=false',
			),
			'number default'  => array(
				array(
					'type'    => 'number',
					'default' => 50,
				),
				'number=50',
			),
			'no type'         => array( array( 'source' => 'html' ), 'any' ),
		);
	}

	/**
	 * Values read as they would in block JSON.
	 *
	 * @param array  $attribute The attribute schema.
	 * @param string $expected  Its compact form.
	 * @dataProvider attributes
	 */
	#[DataProvider( 'attributes' )]
	public function test_attribute_reads_as_in_block_json( array $attribute, string $expected ): void {
		$compact = self::call( 'compact_schema', self::verbose_schema( array( 'attributes' => array( 'x' => $attribute ) ) ) );

		$this->assertSame( $expected, $compact['attrs']['x'] );
	}

	public function test_every_compact_key_and_style_group_is_documented(): void {
		$compact = self::call(
			'compact_schema',
			self::verbose_schema(
				array(
					'allowed_blocks'          => array( 'core/column' ),
					'additional_instructions' => array(
						'instructions' => 'note',
						'example_json' => array(),
					),
				)
			)
		);

		foreach ( array_diff( array_keys( $compact ), array( 'name', 'title', 'description' ) ) as $key ) {
			$this->assertStringContainsString( '"' . $key . '"', Block_Schemas::FORMAT_INSTRUCTIONS );
		}

		foreach ( Block_Schemas::STYLE_GROUPS as $group ) {
			$this->assertStringContainsString( "\n  - {$group} — ", Block_Schemas::FORMAT_INSTRUCTIONS );
		}
	}

	public function test_resolves_registered_and_unknown_blocks(): void {
		$schemas = Block_Schemas::compact_schemas_for( array( 'core/group', 'acme/nope' ) );

		$this->assertSame( 'core/group', $schemas['core/group']['name'] );
		$this->assertArrayHasKey( 'attrs', $schemas['core/group'] );
		$this->assertArrayNotHasKey( 'supports', $schemas['core/group'] );
		$this->assertSame(
			array(
				'error' => 'Block type not registered',
				'name'  => 'acme/nope',
			),
			$schemas['acme/nope']
		);
	}

	/**
	 * Third-party blocks can set a border feature to any value, not only `true`.
	 */
	public function test_a_non_boolean_border_feature_still_counts(): void {
		$block = new WP_Block_Type( 'acme/card', array( 'supports' => array( '__experimentalBorder' => array( 'radius' => 1 ) ) ) );

		$compact = self::call( 'compact_schema', self::call( 'serialize_block_type', $block ) );

		$this->assertSame( array( 'border' ), $compact['styleSupports'] );
	}

	/**
	 * A block's own `padding` setting stays beside `style.spacing`, as `jetpack/subscriptions` has one.
	 */
	public function test_keeps_a_blocks_own_spacing_attributes(): void {
		$block = new WP_Block_Type(
			'acme/signup',
			array(
				'supports'   => array( 'spacing' => array( 'padding' => true ) ),
				'attributes' => array(
					'padding' => array(
						'type'    => 'number',
						'default' => 15,
					),
				),
			)
		);

		$compact = self::call( 'compact_schema', self::call( 'serialize_block_type', $block ) );

		$this->assertSame( 'number=15', $compact['attrs']['padding'] );
		$this->assertSame( array( 'spacing' ), $compact['styleSupports'] );
	}

	/**
	 * Blocks whose own schema misleads, and the facts their note has to keep.
	 *
	 * @return array
	 */
	public static function corrected_blocks(): array {
		return array(
			'rating is display only'         => array( 'jetpack/rating-star', array( 'DISPLAY ONLY', 'CANNOT click' ) ),
			'rating points at reader blocks' => array( 'jetpack/rating-star', array( 'crowdsignal-forms/applause', 'crowdsignal-forms/vote', 'crowdsignal-forms/poll', 'crowdsignal-forms/nps', 'not present on every site' ) ),
			'no URL opens a signup'          => array( 'jetpack/subscriptions', array( '?subscribe=1', 'NO URL that opens a subscription form' ) ),
			'the signup shows the viewer'    => array( 'jetpack/subscriptions', array( 'not exposed to anyone', 'not a reason to remove the block' ) ),
		);
	}

	/**
	 * Each note reaches the block's schema.
	 *
	 * @param string   $block   Block name.
	 * @param string[] $phrases Phrases the note must keep.
	 * @dataProvider corrected_blocks
	 */
	#[DataProvider( 'corrected_blocks' )]
	public function test_note_keeps_its_facts( string $block, array $phrases ): void {
		$note = self::call( 'serialize_block_type', new WP_Block_Type( $block, array() ) )['additional_instructions']['instructions'];

		foreach ( $phrases as $phrase ) {
			$this->assertStringContainsString( $phrase, $note );
		}
	}

	public function test_blocks_without_a_note_get_none(): void {
		$serialized = self::call( 'serialize_block_type', new WP_Block_Type( 'core/paragraph', array() ) );

		$this->assertArrayNotHasKey( 'additional_instructions', $serialized );
	}
}
