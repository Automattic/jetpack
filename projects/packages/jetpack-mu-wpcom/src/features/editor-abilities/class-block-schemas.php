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
	 * Style-support groups, in the order a compact schema lists them.
	 *
	 * The keys the apply_*_support() methods write under `attributes.style.properties`; a fixed
	 * order keeps the output stable whatever order those ran in.
	 */
	public const STYLE_GROUPS = array( 'color', 'spacing', 'border', 'typography', 'background' );

	/**
	 * Attributes never worth a line in a compact schema.
	 *
	 * `style` is replaced wholesale by `styleSupports`; `lock` controls editor UI affordances
	 * (move/remove locking) and is not something an agent sets when authoring blocks.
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
	 * FORMAT_INSTRUCTIONS documents the compact form; see compact_schema() for what is dropped
	 * and why.
	 *
	 * @param array $block_names    Array of block names to retrieve schemas for.
	 * @param array $client_schemas Schemas for blocks the server-side registry does not know,
	 *                              such as ones only the editor registers.
	 * @return array Array of compact block schemas indexed by block name.
	 */
	public static function compact_schemas_for( array $block_names, array $client_schemas = array() ): array {
		return array_map(
			static fn( $schema ) => is_array( $schema ) ? self::compact_schema( $schema ) : $schema,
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
	 * Get full JSON schemas for the specified block names.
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
			'category'       => $block_type->category,
			'keywords'       => $block_type->keywords,
			'styles'         => $block_type->styles,
			'variations'     => $block_type->variations,
			'supports'       => $block_type->supports,
			'example'        => $block_type->example,
			'style'          => $block_type->style,
			'attributes'     => $block_type->attributes,
			'allowed_blocks' => $block_type->allowed_blocks,
		);

		if ( isset( self::$additional_instructions[ $block_type->name ] ) ) {
			$serialized['additional_instructions'] = self::$additional_instructions[ $block_type->name ];
		}

		$serialized = self::apply_color_support( $serialized, $block_type );
		$serialized = self::apply_spacing_support( $serialized, $block_type );
		$serialized = self::apply_border_support( $serialized, $block_type );
		$serialized = self::apply_typography_support( $serialized, $block_type );

		return self::apply_background_support( $serialized, $block_type );
	}

	/**
	 * Apply color support transformations to block schema.
	 * Adds style.color properties and the theme palette attributes (textColor, backgroundColor, gradient).
	 *
	 * @param array          $serialized  The serialized block type data.
	 * @param \WP_Block_Type $block_type  The block type object.
	 * @return array The modified serialized data.
	 */
	private static function apply_color_support( array $serialized, \WP_Block_Type $block_type ): array {
		$color_support = $block_type->supports['color'] ?? false;

		if ( ! $color_support ) {
			return $serialized;
		}

		$has_text_colors_support       = true === $color_support ||
			( isset( $color_support['text'] ) && $color_support['text'] ) ||
			( is_array( $color_support ) && ! isset( $color_support['text'] ) );
		$has_background_colors_support = true === $color_support ||
			( isset( $color_support['background'] ) && $color_support['background'] ) ||
			( is_array( $color_support ) && ! isset( $color_support['background'] ) );
		$has_gradients_support         = $color_support['gradients'] ?? false;

		if ( ! $has_text_colors_support && ! $has_background_colors_support && ! $has_gradients_support ) {
			return $serialized;
		}

		if ( ! isset( $serialized['attributes']['style'] ) ) {
			$serialized['attributes']['style'] = array(
				'type'       => 'object',
				'properties' => array(),
			);
		}

		$color_properties = array();

		if ( $has_text_colors_support ) {
			$color_properties['text'] = array( 'type' => 'string' );
		}

		if ( $has_background_colors_support ) {
			$color_properties['background'] = array( 'type' => 'string' );
		}

		if ( $has_gradients_support ) {
			$color_properties['gradient'] = array( 'type' => 'string' );
		}

		if ( ! empty( $color_properties ) ) {
			if ( ! isset( $serialized['attributes']['style']['properties'] ) ) {
				$serialized['attributes']['style']['properties'] = array();
			}
			$serialized['attributes']['style']['properties']['color'] = array(
				'type'       => 'object',
				'properties' => $color_properties,
			);
		}

		if ( $has_text_colors_support && ! isset( $serialized['attributes']['textColor'] ) ) {
			$serialized['attributes']['textColor'] = array(
				'type'        => 'string',
				'description' => 'Only for text color slugs from theme palette (e.g., "custom-green", "primary")',
			);
		}

		if ( $has_background_colors_support && ! isset( $serialized['attributes']['backgroundColor'] ) ) {
			$serialized['attributes']['backgroundColor'] = array(
				'type'        => 'string',
				'description' => 'Only for background color slugs from theme palette (e.g., "custom-green", "primary")',
			);
		}

		if ( $has_gradients_support && ! isset( $serialized['attributes']['gradient'] ) ) {
			$serialized['attributes']['gradient'] = array(
				'type'        => 'string',
				'description' => 'Only for gradient slugs from theme palette',
			);
		}

		return $serialized;
	}

	/**
	 * Apply spacing support transformations to block schema.
	 * Adds style.spacing properties for margin and padding support.
	 *
	 * @param array          $serialized  The serialized block type data.
	 * @param \WP_Block_Type $block_type  The block type object.
	 * @return array The modified serialized data.
	 */
	private static function apply_spacing_support( array $serialized, \WP_Block_Type $block_type ): array {
		$spacing_support = $block_type->supports['spacing'] ?? false;

		if ( ! $spacing_support ) {
			return $serialized;
		}

		$has_margin_support  = $spacing_support['margin'] ?? false;
		$has_padding_support = $spacing_support['padding'] ?? false;

		if ( ! $has_margin_support && ! $has_padding_support ) {
			return $serialized;
		}

		if ( ! isset( $serialized['attributes']['style'] ) ) {
			$serialized['attributes']['style'] = array(
				'type'       => 'object',
				'properties' => array(),
			);
		}

		$spacing_properties = array();

		if ( $has_margin_support ) {
			$spacing_properties['margin'] = array(
				'type'       => 'object',
				'properties' => array(
					'top'    => array( 'type' => 'string' ),
					'right'  => array( 'type' => 'string' ),
					'bottom' => array( 'type' => 'string' ),
					'left'   => array( 'type' => 'string' ),
				),
			);
		}

		if ( $has_padding_support ) {
			$spacing_properties['padding'] = array(
				'type'       => 'object',
				'properties' => array(
					'top'    => array( 'type' => 'string' ),
					'right'  => array( 'type' => 'string' ),
					'bottom' => array( 'type' => 'string' ),
					'left'   => array( 'type' => 'string' ),
				),
			);
		}

		if ( ! empty( $spacing_properties ) ) {
			if ( ! isset( $serialized['attributes']['style']['properties'] ) ) {
				$serialized['attributes']['style']['properties'] = array();
			}
			$serialized['attributes']['style']['properties']['spacing'] = array(
				'type'       => 'object',
				'properties' => $spacing_properties,
			);
		}

		if ( $has_margin_support && isset( $serialized['attributes']['margin'] ) ) {
			unset( $serialized['attributes']['margin'] );
		}

		if ( $has_padding_support && isset( $serialized['attributes']['padding'] ) ) {
			unset( $serialized['attributes']['padding'] );
		}

		return $serialized;
	}

	/**
	 * Apply border support transformations to block schema.
	 * Adds style.border properties for blocks that support __experimentalBorder.
	 *
	 * @param array          $serialized  The serialized block type data.
	 * @param \WP_Block_Type $block_type  The block type object.
	 * @return array The modified serialized data.
	 */
	private static function apply_border_support( array $serialized, \WP_Block_Type $block_type ): array {
		$border_support = $block_type->supports['__experimentalBorder'] ?? false;

		if ( ! $border_support ) {
			return $serialized;
		}

		$has_border_color_support  = self::has_border_feature_support( $block_type, 'color' );
		$has_border_width_support  = self::has_border_feature_support( $block_type, 'width' );
		$has_border_style_support  = self::has_border_feature_support( $block_type, 'style' );
		$has_border_radius_support = self::has_border_feature_support( $block_type, 'radius' );

		if ( ! $has_border_color_support && ! $has_border_width_support && ! $has_border_style_support && ! $has_border_radius_support ) {
			return $serialized;
		}

		if ( ! isset( $serialized['attributes']['style'] ) ) {
			$serialized['attributes']['style'] = array(
				'type'       => 'object',
				'properties' => array(),
			);
		}

		$border_properties = array();

		if ( $has_border_color_support ) {
			$border_properties['color'] = array( 'type' => 'string' );
		}

		if ( $has_border_width_support ) {
			$border_properties['width'] = array( 'type' => 'string' );
		}

		if ( $has_border_style_support ) {
			$border_properties['style'] = array( 'type' => 'string' );
		}

		if ( $has_border_radius_support ) {
			$border_properties['radius'] = array(
				'oneOf' => array(
					array( 'type' => 'string' ),
					array(
						'type'       => 'object',
						'properties' => array(
							'topLeft'     => array( 'type' => 'string' ),
							'topRight'    => array( 'type' => 'string' ),
							'bottomLeft'  => array( 'type' => 'string' ),
							'bottomRight' => array( 'type' => 'string' ),
						),
					),
				),
			);
		}

		if ( $has_border_color_support || $has_border_width_support || $has_border_style_support ) {
			$side_properties = array();

			if ( $has_border_color_support ) {
				$side_properties['color'] = array( 'type' => 'string' );
			}
			if ( $has_border_width_support ) {
				$side_properties['width'] = array( 'type' => 'string' );
			}
			if ( $has_border_style_support ) {
				$side_properties['style'] = array( 'type' => 'string' );
			}

			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				$border_properties[ $side ] = array(
					'type'       => 'object',
					'properties' => $side_properties,
				);
			}
		}

		if ( ! empty( $border_properties ) ) {
			if ( ! isset( $serialized['attributes']['style']['properties'] ) ) {
				$serialized['attributes']['style']['properties'] = array();
			}
			$serialized['attributes']['style']['properties']['border'] = array(
				'type'       => 'object',
				'properties' => $border_properties,
			);
		}

		if ( $has_border_color_support && ! isset( $serialized['attributes']['borderColor'] ) ) {
			$serialized['attributes']['borderColor'] = array(
				'type'        => 'string',
				'description' => 'For border color slug from theme palette (e.g., "custom-green", "primary")',
			);
		}

		return $serialized;
	}

	/**
	 * Checks whether the current block type supports the border feature requested.
	 *
	 * Mimics gutenberg_has_border_feature_support() from Gutenberg core.
	 *
	 * @param \WP_Block_Type $block_type    Block type to check for support.
	 * @param string         $feature       Name of the feature to check support for.
	 * @param mixed          $default_value Fallback value for feature support, defaults to false.
	 * @return bool Whether or not the feature is supported.
	 */
	private static function has_border_feature_support( \WP_Block_Type $block_type, string $feature, $default_value = false ): bool {
		$block_type_supports_border = $block_type->supports['__experimentalBorder'] ?? $default_value;
		if ( true === $block_type_supports_border ) {
			return true;
		}

		// Cast: a block can set a feature to any value, and strict types would throw on a non-bool.
		$border_support = $block_type->supports['__experimentalBorder'] ?? array();
		if ( is_array( $border_support ) ) {
			return (bool) ( $border_support[ $feature ] ?? $default_value );
		}

		return (bool) $default_value;
	}

	/**
	 * Apply typography support transformations to block schema.
	 * Adds style.typography properties for blocks that support typography features.
	 *
	 * @param array          $serialized  The serialized block type data.
	 * @param \WP_Block_Type $block_type  The block type object.
	 * @return array The modified serialized data.
	 */
	private static function apply_typography_support( array $serialized, \WP_Block_Type $block_type ): array {
		$typography_support = $block_type->supports['typography'] ?? false;

		if ( ! $typography_support ) {
			return $serialized;
		}

		$has_font_family_support     = $typography_support['__experimentalFontFamily'] ?? false;
		$has_font_size_support       = $typography_support['fontSize'] ?? false;
		$has_font_style_support      = $typography_support['__experimentalFontStyle'] ?? false;
		$has_font_weight_support     = $typography_support['__experimentalFontWeight'] ?? false;
		$has_letter_spacing_support  = $typography_support['__experimentalLetterSpacing'] ?? false;
		$has_line_height_support     = $typography_support['lineHeight'] ?? false;
		$has_text_align_support      = $typography_support['textAlign'] ?? false;
		$has_text_columns_support    = $typography_support['textColumns'] ?? false;
		$has_text_decoration_support = $typography_support['__experimentalTextDecoration'] ?? false;
		$has_text_transform_support  = $typography_support['__experimentalTextTransform'] ?? false;
		$has_writing_mode_support    = $typography_support['__experimentalWritingMode'] ?? false;

		$has_any_typography_support = $has_font_family_support
			|| $has_font_size_support
			|| $has_font_style_support
			|| $has_font_weight_support
			|| $has_letter_spacing_support
			|| $has_line_height_support
			|| $has_text_align_support
			|| $has_text_columns_support
			|| $has_text_decoration_support
			|| $has_text_transform_support
			|| $has_writing_mode_support;

		if ( ! $has_any_typography_support ) {
			return $serialized;
		}

		if ( ! isset( $serialized['attributes']['style'] ) ) {
			$serialized['attributes']['style'] = array(
				'type'       => 'object',
				'properties' => array(),
			);
		}

		$typography_properties = array();

		if ( $has_font_family_support ) {
			$typography_properties['fontFamily'] = array( 'type' => 'string' );
		}

		if ( $has_font_size_support ) {
			$typography_properties['fontSize'] = array( 'type' => 'string' );
		}

		if ( $has_font_style_support ) {
			$typography_properties['fontStyle'] = array( 'type' => 'string' );
		}

		if ( $has_font_weight_support ) {
			$typography_properties['fontWeight'] = array( 'type' => 'string' );
		}

		if ( $has_letter_spacing_support ) {
			$typography_properties['letterSpacing'] = array( 'type' => 'string' );
		}

		if ( $has_line_height_support ) {
			$typography_properties['lineHeight'] = array( 'type' => 'string' );
		}

		if ( $has_text_align_support ) {
			$typography_properties['textAlign'] = array( 'type' => 'string' );
		}

		if ( $has_text_columns_support ) {
			$typography_properties['textColumns'] = array( 'type' => 'string' );
		}

		if ( $has_text_decoration_support ) {
			$typography_properties['textDecoration'] = array( 'type' => 'string' );
		}

		if ( $has_text_transform_support ) {
			$typography_properties['textTransform'] = array( 'type' => 'string' );
		}

		if ( $has_writing_mode_support ) {
			$typography_properties['writingMode'] = array( 'type' => 'string' );
		}

		if ( ! empty( $typography_properties ) ) {
			if ( ! isset( $serialized['attributes']['style']['properties'] ) ) {
				$serialized['attributes']['style']['properties'] = array();
			}
			$serialized['attributes']['style']['properties']['typography'] = array(
				'type'       => 'object',
				'properties' => $typography_properties,
			);
		}

		return $serialized;
	}

	/**
	 * Apply background support transformations to block schema.
	 * Adds style.background properties for blocks that support background features.
	 *
	 * @param array          $serialized  The serialized block type data.
	 * @param \WP_Block_Type $block_type  The block type object.
	 * @return array The modified serialized data.
	 */
	private static function apply_background_support( array $serialized, \WP_Block_Type $block_type ): array {
		$background_support = $block_type->supports['background'] ?? false;

		if ( ! $background_support ) {
			return $serialized;
		}

		$has_background_image_support      = $background_support['backgroundImage'] ?? false;
		$has_background_size_support       = $background_support['backgroundSize'] ?? false;
		$has_background_position_support   = $background_support['backgroundPosition'] ?? false;
		$has_background_repeat_support     = $background_support['backgroundRepeat'] ?? false;
		$has_background_attachment_support = $background_support['backgroundAttachment'] ?? false;

		$has_any_background_support = $has_background_image_support
			|| $has_background_size_support
			|| $has_background_position_support
			|| $has_background_repeat_support
			|| $has_background_attachment_support;

		if ( ! $has_any_background_support ) {
			return $serialized;
		}

		if ( ! isset( $serialized['attributes']['style'] ) ) {
			$serialized['attributes']['style'] = array(
				'type'       => 'object',
				'properties' => array(),
			);
		}

		$background_properties = array();

		if ( $has_background_image_support ) {
			$background_properties['backgroundImage'] = array(
				'type'        => 'string',
				'description' => 'Background image URL or CSS gradient',
			);
		}

		if ( $has_background_size_support ) {
			$background_properties['backgroundSize'] = array(
				'type'        => 'string',
				'description' => 'How the background image should be sized',
				'enum'        => array( 'auto', 'cover', 'contain' ),
			);
		}

		if ( $has_background_position_support ) {
			$background_properties['backgroundPosition'] = array(
				'type'        => 'string',
				'description' => 'Position of the background image',
				'enum'        => array(
					'left top',
					'left center',
					'left bottom',
					'center top',
					'center center',
					'center bottom',
					'right top',
					'right center',
					'right bottom',
					'50% 50%',
					'0% 0%',
					'100% 100%',
				),
			);
		}

		if ( $has_background_repeat_support ) {
			$background_properties['backgroundRepeat'] = array(
				'type'        => 'string',
				'description' => 'How the background image should be repeated',
				'enum'        => array( 'repeat', 'repeat-x', 'repeat-y', 'no-repeat' ),
			);
		}

		if ( $has_background_attachment_support ) {
			$background_properties['backgroundAttachment'] = array(
				'type'        => 'string',
				'description' => 'Whether the background image is fixed or scrolls with content',
				'enum'        => array( 'scroll', 'fixed', 'local' ),
			);
		}

		if ( ! empty( $background_properties ) ) {
			if ( ! isset( $serialized['attributes']['style']['properties'] ) ) {
				$serialized['attributes']['style']['properties'] = array();
			}
			$serialized['attributes']['style']['properties']['background'] = array(
				'type'       => 'object',
				'properties' => $background_properties,
			);
		}

		return $serialized;
	}
}
