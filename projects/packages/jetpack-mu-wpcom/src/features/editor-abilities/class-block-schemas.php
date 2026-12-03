<?php
/**
 * Compact block schemas for agents that edit blocks.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Editor_Abilities;

/**
 * Reads registered block types and reduces them to the compact form agents read.
 */
class Block_Schemas {

	/**
	 * Style-support groups, in the order a compact schema lists them, so the output stays stable.
	 */
	public const STYLE_GROUPS = array( 'color', 'spacing', 'border', 'typography', 'background' );

	/**
	 * The `supports` features that turn on each style group. Color has its own rules.
	 */
	private const GROUP_FEATURES = array(
		'spacing'    => array( 'margin', 'padding' ),
		'border'     => array( 'color', 'width', 'style', 'radius' ),
		'typography' => array(
			'fontSize',
			'lineHeight',
			'textAlign',
			'textColumns',
			'__experimentalFontFamily',
			'__experimentalFontStyle',
			'__experimentalFontWeight',
			'__experimentalLetterSpacing',
			'__experimentalTextDecoration',
			'__experimentalTextTransform',
			'__experimentalWritingMode',
		),
		'background' => array( 'backgroundImage', 'backgroundSize', 'backgroundPosition', 'backgroundRepeat', 'backgroundAttachment' ),
	);

	/**
	 * Attributes a compact schema leaves out: `styleSupports` replaces `style`, and agents don't set `lock`.
	 */
	private const SKIPPED_ATTRIBUTES = array( 'style', 'lock' );

	/**
	 * How to read the compact form, for the ability's `meta.instructions`.
	 */
	public const FORMAT_INSTRUCTIONS = <<<'FORMAT'
Block schemas are given in a compact form. For each block:

- "attrs" maps each settable attribute to its type. "=x" is the block's default value; "(a|b|c)" is the closed set of allowed values. For example "tagName": "string=group" and "align": "string(wide|full)".
- "styleSupports" lists which style groups the block supports. Each listed group unlocks these paths under the block's "style" attribute:
  - color — style.color.text, style.color.background, style.color.gradient. For a theme palette slug use the textColor, backgroundColor or gradient attribute instead.
  - spacing — style.spacing.margin.{top,right,bottom,left} and style.spacing.padding.{top,right,bottom,left}.
  - border — style.border.{color,width,style,radius}, plus style.border.{top,right,bottom,left}.{color,width,style}. radius is either a single string or an object of {topLeft,topRight,bottomLeft,bottomRight}. For a theme palette slug use the borderColor attribute instead.
  - typography — style.typography.{fontFamily,fontSize,fontStyle,fontWeight,letterSpacing,lineHeight,textAlign,textColumns,textDecoration,textTransform,writingMode}.
  - background — style.background.{backgroundImage,backgroundSize,backgroundPosition,backgroundRepeat,backgroundAttachment}. backgroundSize is auto|cover|contain; backgroundRepeat is repeat|repeat-x|repeat-y|no-repeat; backgroundAttachment is scroll|fixed|local.
  A group that is not listed is not supported by that block. Do not set paths from an unlisted group.
- "blockStyles" are block style variations, applied by putting "is-style-" plus the style name in the className attribute.
- "variations" are named preset configurations of the block.
- "allowedBlocks" restricts which block types may be direct children. When it is absent, the normal nesting rules apply.
- "note" is authoritative guidance for that specific block and overrides the general rules above.
- "exampleJson" shows the block's correct shape.
- A schema of {"error":"Block type not registered"} means the block is unavailable on this site. Do not use it.
FORMAT;

	/**
	 * Additional instructions for complicated blocks where the schema alone isn't clear.
	 *
	 * @var array
	 */
	private static array $additional_instructions = array(
		'core/quote'            => array(
			'instructions' => 'The actual quote content is nested in the innerBlocks, with a core/paragraph by default, but other content and layout blocks can be used.',
			'example_json' => array(
				'name'        => 'core/quote',
				'isValid'     => true,
				'attributes'  => array(
					'citation' => 'Benjamin Franklin',
				),
				'innerBlocks' => array(
					array(
						'name'       => 'core/paragraph',
						'isValid'    => true,
						'attributes' => array(
							'content' => 'The content of the quote is added here',
							'dropCap' => false,
						),
					),
				),
			),
		),
		'core/cover'            => array(
			'instructions' => 'If the user asks to remove a core/cover block image you should only delete `url`, `id`, and `alt` attributes and leave all other attributes in place. Do not delete the entire block just to remove the image. If the user asks to change/set the background color set it via the customOverlayColor attribute and delete the dimRatio attribute.',
		),
		'core/columns'          => array(
			'instructions' => 'Only core/column blocks can be direct children of core/columns. You cannot add rows to core/columns - duplicate entire columns block instead. If the user does not request a specific width set `align` attribute to `wide` by default.',
		),
		'core/buttons'          => array(
			'instructions' => 'Can only contain core/button blocks. If adding non-button near core/button: insert as sibling of the core/buttons parent, not inside core/buttons.',
		),
		'core/button'           => array(
			'instructions' => 'A core/button must always be inside core/buttons block. If adding non-button near button: insert as sibling of core/buttons parent, not inside buttons. For theme border colors, ALWAYS use the "borderColor" attribute with theme palette slugs (e.g., "custom-green", "primary") - DO NOT use style.border.color for theme colors.',
		),
		'core/list'             => array(
			'instructions' => 'The items in a list are always stored as core/list-item inner blocks.',
		),
		// Its title and description read as though visitors rate. Don't turn that into "nothing can":
		// crowdsignal-forms, not on every site, has reader-facing blocks, so the agent has to look them up.
		'jetpack/rating-star'   => array(
			'instructions' => 'DISPLAY ONLY. This renders the score the author sets in the `rating` attribute (default 1) out of `maxRating` (default 5) as static schema.org review markup. Visitors CANNOT click it, vote, or change the score, nothing is counted, and no result is stored anywhere. Do not describe it as a rating form and do not say each page gets its own reader score. If the user wants their readers to rate or vote on something, say that this block cannot do it, then look up `crowdsignal-forms/applause`, `crowdsignal-forms/vote`, `crowdsignal-forms/poll` and `crowdsignal-forms/nps`, which do collect and count reader responses. Those are not present on every site, so check them with this tool before recommending one — a "Block type not registered" result means that block is unavailable here. Never tell the user there is no way at all for readers to rate or vote without having checked.',
		),
		'jetpack/subscriptions' => array(
			'instructions' => 'This is the block for newsletter signup: it renders the email field and subscribe button visitors actually use. Add this block when the user wants readers to subscribe. There is NO URL that opens a subscription form — do not send anyone to a `?subscribe=1` query string or any other invented endpoint, because no such route exists and it will simply load the page it is on. If the user reports that the block is showing their own email address and worries it is public: the field is prefilled with the address of whoever is *viewing* it while logged in, so the author sees their own and a logged-out visitor sees the placeholder. Their address is not exposed to anyone, and that is not a reason to remove the block.',
		),
	);

	/**
	 * Build compact schemas for the specified block names.
	 *
	 * @param array $block_names    Array of block names to retrieve schemas for.
	 * @param array $client_schemas Schemas a caller has for blocks the server-side registry does not know.
	 * @return array Array of compact block schemas indexed by block name.
	 */
	public static function compact_schemas_for( array $block_names, array $client_schemas = array() ): array {
		return array_map(
			static fn( array $schema ) => self::compact_schema( $schema ),
			self::get_block_schemas( $block_names, $client_schemas )
		);
	}

	/**
	 * Reduce one serialize_block_type() result to the parts an editing agent acts on.
	 *
	 * The `style` tree becomes a list of group names, whose paths FORMAT_INSTRUCTIONS spells out once.
	 * An unregistered block's `{error, name}` passes through, since callers match on `error`.
	 *
	 * @param array $schema One serialize_block_type() result.
	 * @return array The compact form.
	 */
	private static function compact_schema( array $schema ): array {
		if ( isset( $schema['error'] ) ) {
			return $schema;
		}

		$compact = array();

		foreach ( array( 'name', 'title', 'description' ) as $key ) {
			if ( ! empty( $schema[ $key ] ) && is_string( $schema[ $key ] ) ) {
				$compact[ $key ] = $schema[ $key ];
			}
		}

		$attributes = is_array( $schema['attributes'] ?? null ) ? $schema['attributes'] : array();

		$attrs = array();

		foreach ( $attributes as $attribute_name => $attribute ) {
			if ( in_array( $attribute_name, self::SKIPPED_ATTRIBUTES, true ) ) {
				continue;
			}

			$attrs[ $attribute_name ] = self::compact_attribute( is_array( $attribute ) ? $attribute : array() );
		}

		if ( ! empty( $attrs ) ) {
			$compact['attrs'] = $attrs;
		}

		$style_supports = self::style_supports( $attributes );
		if ( ! empty( $style_supports ) ) {
			$compact['styleSupports'] = $style_supports;
		}

		$block_styles = self::names_of( $schema['styles'] ?? null );
		if ( ! empty( $block_styles ) ) {
			$compact['blockStyles'] = $block_styles;
		}

		$variations = self::names_of( $schema['variations'] ?? null );
		if ( ! empty( $variations ) ) {
			$compact['variations'] = $variations;
		}

		if ( ! empty( $schema['allowed_blocks'] ) && is_array( $schema['allowed_blocks'] ) ) {
			$compact['allowedBlocks'] = array_values( $schema['allowed_blocks'] );
		}

		$instructions = $schema['additional_instructions'] ?? null;
		if ( is_array( $instructions ) ) {
			if ( ! empty( $instructions['instructions'] ) ) {
				$compact['note'] = $instructions['instructions'];
			}
			if ( ! empty( $instructions['example_json'] ) ) {
				$compact['exampleJson'] = $instructions['example_json'];
			}
		}

		return $compact;
	}

	/**
	 * Render one attribute as a type string: `type`, `type(a|b|c)`, `type=default`.
	 *
	 * Descriptions are dropped: the only ones are the theme-palette notes FORMAT_INSTRUCTIONS gives once.
	 *
	 * @param array $attribute One entry from the schema's `attributes` map.
	 * @return string
	 */
	private static function compact_attribute( array $attribute ): string {
		$type = $attribute['type'] ?? null;
		if ( is_array( $type ) ) {
			$type = implode( '|', array_map( 'strval', $type ) );
		}

		$compact = is_string( $type ) && '' !== $type ? $type : 'any';

		if ( ! empty( $attribute['enum'] ) && is_array( $attribute['enum'] ) ) {
			$values = array_filter( $attribute['enum'], static fn( $value ) => is_scalar( $value ) );
			if ( ! empty( $values ) ) {
				$compact .= '(' . implode( '|', array_map( array( self::class, 'scalar_to_string' ), $values ) ) . ')';
			}
		}

		if ( array_key_exists( 'default', $attribute ) && is_scalar( $attribute['default'] ) ) {
			$compact .= '=' . self::scalar_to_string( $attribute['default'] );
		}

		return $compact;
	}

	/**
	 * Which style groups a block supports, read back off the synthesised `style` attribute.
	 *
	 * @param array $attributes The schema's `attributes` map.
	 * @return string[] Supported group slugs, in STYLE_GROUPS order.
	 */
	private static function style_supports( array $attributes ): array {
		$properties = $attributes['style']['properties'] ?? null;

		if ( ! is_array( $properties ) ) {
			return array();
		}

		return array_values(
			array_filter(
				self::STYLE_GROUPS,
				static fn( $group ) => isset( $properties[ $group ] )
			)
		);
	}

	/**
	 * Pull the `name` off each entry of a styles or variations list; the rest is inserter presentation.
	 *
	 * @param mixed $entries A styles or variations list.
	 * @return string[]
	 */
	private static function names_of( $entries ): array {
		if ( ! is_array( $entries ) ) {
			return array();
		}

		$names = array();

		foreach ( $entries as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['name'] ) && is_string( $entry['name'] ) ) {
				$names[] = $entry['name'];
			}
		}

		return $names;
	}

	/**
	 * Render a scalar the way it appears in block JSON, so `false` does not become `''`.
	 *
	 * @param mixed $value A scalar.
	 * @return string
	 */
	private static function scalar_to_string( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		return (string) $value;
	}

	/**
	 * Serialized schemas for the specified block names, from the registry or else the client.
	 *
	 * @param array $block_names    Array of block names to retrieve schemas for.
	 * @param array $client_schemas Client-supplied schemas for unregistered blocks.
	 * @return array Array of block schemas indexed by block name.
	 */
	private static function get_block_schemas( array $block_names, array $client_schemas = array() ): array {
		$block_registry = \WP_Block_Type_Registry::get_instance();
		$schemas        = array();

		foreach ( $block_names as $block_name ) {
			$block_type = $block_registry->get_registered( $block_name );

			if ( $block_type ) {
				$schemas[ $block_name ] = self::serialize_block_type( $block_type );
			} else {
				$client_schema = null;

				foreach ( $client_schemas as $schema ) {
					if ( isset( $schema['name'] ) && $schema['name'] === $block_name ) {
						$client_schema = $schema;
						break;
					}
				}

				if ( $client_schema ) {
					$schemas[ $block_name ] = $client_schema;
				} else {
					$schemas[ $block_name ] = array(
						'error' => 'Block type not registered',
						'name'  => $block_name,
					);
				}
			}
		}

		return $schemas;
	}

	/**
	 * Serialize a WP_Block_Type object to an array.
	 *
	 * @param \WP_Block_Type $block_type The block type to serialize.
	 * @return array The serialized block type data.
	 */
	private static function serialize_block_type( \WP_Block_Type $block_type ): array {
		$serialized = array(
			'name'           => $block_type->name,
			'title'          => $block_type->title,
			'description'    => $block_type->description,
			'styles'         => $block_type->styles,
			'variations'     => $block_type->variations,
			'attributes'     => $block_type->attributes,
			'allowed_blocks' => $block_type->allowed_blocks,
		);

		if ( isset( self::$additional_instructions[ $block_type->name ] ) ) {
			$serialized['additional_instructions'] = self::$additional_instructions[ $block_type->name ];
		}

		return self::apply_style_supports( $serialized, is_array( $block_type->supports ) ? $block_type->supports : array() );
	}

	/**
	 * Mark the style groups a block supports under `style.properties`, where compact_schema() reads them,
	 * and add the theme palette attributes its color and border supports bring.
	 *
	 * The rules follow Gutenberg's block supports.
	 *
	 * @param array $serialized The serialized block type data.
	 * @param array $supports   The block type's `supports`.
	 * @return array The serialized data with its style groups and palette attributes.
	 */
	private static function apply_style_supports( array $serialized, array $supports ): array {
		$color  = $supports['color'] ?? false;
		$border = $supports['__experimentalBorder'] ?? false;

		$palette = array(
			'textColor'       => self::supports_color( $color, 'text' ),
			'backgroundColor' => self::supports_color( $color, 'background' ),
			'gradient'        => self::supports_any( $color, array( 'gradients' ) ),
			'borderColor'     => true === $border || self::supports_any( $border, array( 'color' ) ),
		);
		$groups  = array(
			'color'      => $palette['textColor'] || $palette['backgroundColor'] || $palette['gradient'],
			'spacing'    => self::supports_any( $supports['spacing'] ?? false, self::GROUP_FEATURES['spacing'] ),
			'border'     => true === $border || self::supports_any( $border, self::GROUP_FEATURES['border'] ),
			'typography' => self::supports_any( $supports['typography'] ?? false, self::GROUP_FEATURES['typography'] ),
			'background' => self::supports_any( $supports['background'] ?? false, self::GROUP_FEATURES['background'] ),
		);

		foreach ( array_keys( array_filter( $groups ) ) as $group ) {
			$serialized['attributes']['style']['properties'][ $group ] = array( 'type' => 'object' );
		}

		foreach ( array_keys( array_filter( $palette ) ) as $attribute ) {
			$serialized['attributes'][ $attribute ] ??= array( 'type' => 'string' );
		}

		return $serialized;
	}

	/**
	 * Whether a supports entry is an array that turns on any of these features.
	 *
	 * Blocks can set a feature to any value, not only `true`, so this goes by truthiness.
	 *
	 * @param mixed    $support  The supports entry.
	 * @param string[] $features Feature keys.
	 * @return bool
	 */
	private static function supports_any( $support, array $features ): bool {
		return is_array( $support ) && ! empty( array_filter( array_intersect_key( $support, array_flip( $features ) ) ) );
	}

	/**
	 * Whether color support covers text or background colors, which are on unless the block turns them off.
	 *
	 * @param mixed  $color   The `color` supports entry.
	 * @param string $feature `text` or `background`.
	 * @return bool
	 */
	private static function supports_color( $color, string $feature ): bool {
		return true === $color || ( is_array( $color ) && ! empty( $color ) && (bool) ( $color[ $feature ] ?? true ) );
	}
}
