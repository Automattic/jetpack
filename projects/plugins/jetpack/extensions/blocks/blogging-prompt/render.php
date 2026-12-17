<?php
/**
 * Blogging Prompt block render implementation.
 *
 * Loaded lazily from blogging-prompt.php only when the block is rendered, to keep
 * the render body out of the eager front-end PHP/opcache footprint.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Extensions\Blogging_Prompt;

use Jetpack_Gutenberg;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Dynamic rendering of the block.
 *
 * @param array  $attr    Array containing the Blogging Prompt block attributes.
 * @param string $content String containing the Blogging Prompt block content.
 *
 * @return string
 */
function render_implementation( $attr, $content ) {
	/*
	 * Enqueue necessary scripts and styles.
	 */
	Jetpack_Gutenberg::load_assets_as_required( __DIR__ );

	return $content;
}

/**
 * Render Blogging Prompt block for email.
 *
 * Displays the prompt label (when shown) as a heading followed by the prompt
 * text in a quote block, with the "View all responses" link as the quote's
 * citation when responses are shown. Gravatars are omitted.
 *
 * @since $$next-version$$
 *
 * @param string $block_content     The original block HTML content.
 * @param array  $parsed_block      The parsed block data including attributes.
 * @param object $rendering_context Email rendering context.
 *
 * @return string
 */
function render_email_implementation( $block_content, array $parsed_block, $rendering_context ) {
	if (
		! class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Text' ) ||
		! class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Quote' )
	) {
		return '';
	}

	$attrs          = is_array( $parsed_block['attrs'] ?? null ) ? $parsed_block['attrs'] : array();
	$show_label     = false !== ( $attrs['showLabel'] ?? true );
	$show_responses = false !== ( $attrs['showResponses'] ?? true );

	$extracted    = extract_email_prompt_fields( (string) $block_content );
	$prompt_label = $show_label ? sanitize_email_prompt_text( $extracted['label'] ) : '';
	$prompt_text  = sanitize_email_prompt_text( $extracted['text'] );

	if ( '' === $prompt_text ) {
		return '';
	}

	$text_renderer  = new \Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Text();
	$quote_renderer = new \Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Quote();

	$outer_email_attrs = is_array( $parsed_block['email_attrs'] ?? null ) ? $parsed_block['email_attrs'] : array();
	$theme_styles      = is_object( $rendering_context ) && method_exists( $rendering_context, 'get_theme_styles' )
		? (array) $rendering_context->get_theme_styles()
		: array();

	$quote_attr_data      = build_email_quote_attrs( $attrs );
	$quote_attrs          = $quote_attr_data['attrs'];
	$has_solid_background = $quote_attr_data['has_solid_background'];
	$has_gradient         = $quote_attr_data['has_gradient'];
	$has_text_color       = $quote_attr_data['has_text_color'];

	// The gradient is not forwarded to the quote, so drop the block's own text color when only a
	// gradient background is set; otherwise light text authored against it paints onto the canvas.
	if ( $has_text_color && $has_gradient && ! $has_solid_background ) {
		unset( $outer_email_attrs['color'] );
	}

	$inner_email_attrs = array_diff_key( $outer_email_attrs, array_flip( array( 'margin-top' ) ) );

	$output = '';

	if ( '' !== $prompt_label ) {
		$heading_email_attrs = $outer_email_attrs;
		// The heading renders above the quote box on the email canvas, so do not inherit a text
		// color authored against the block's solid background.
		if ( $has_text_color && $has_solid_background ) {
			unset( $heading_email_attrs['color'] );
		}

		$heading_html  = sprintf( '<h4 class="wp-block-heading">%s</h4>', esc_html( $prompt_label ) );
		$heading_block = array(
			'blockName'   => 'core/heading',
			'attrs'       => array( 'level' => 4 ),
			'email_attrs' => $heading_email_attrs,
		);
		$output       .= $text_renderer->render( $heading_html, $heading_block, $rendering_context );
	}

	$paragraph_attrs  = array();
	$quote_typography = $theme_styles['blocks']['core/quote']['typography'] ?? array();
	// Quote_Preprocessor only runs on core/quote blocks, so apply its typography to the synthesized paragraph.
	if ( is_array( $quote_typography ) && ! empty( $quote_typography ) ) {
		$paragraph_attrs['style'] = array( 'typography' => $quote_typography );
	}

	$paragraph_html     = sprintf( '<p>%s</p>', esc_html( $prompt_text ) );
	$paragraph_block    = array(
		'blockName'   => 'core/paragraph',
		'attrs'       => $paragraph_attrs,
		'email_attrs' => $inner_email_attrs,
	);
	$rendered_paragraph = $text_renderer->render( $paragraph_html, $paragraph_block, $rendering_context );

	if ( '' === $prompt_label ) {
		$quote_email_attrs = $outer_email_attrs;
	} else {
		$quote_email_attrs = $inner_email_attrs;
		$block_gap         = $theme_styles['spacing']['blockGap'] ?? '';
		if ( is_string( $block_gap ) && '' !== trim( $block_gap ) ) {
			$quote_email_attrs['margin-top'] = $block_gap;
		}
	}

	$citation = '';
	if ( $show_responses ) {
		$answers_link      = esc_url( (string) $extracted['answers_link'], array( 'http', 'https' ) );
		$answers_link_text = sanitize_email_prompt_text( $extracted['answers_link_text'] );
		if ( '' !== $answers_link && '' !== $answers_link_text ) {
			$citation = sprintf( '<cite><a href="%s">%s</a></cite>', $answers_link, esc_html( $answers_link_text ) );
		}
	}

	$quote_html  = '<blockquote class="wp-block-quote">' . $rendered_paragraph . $citation . '</blockquote>';
	$quote_block = array(
		'blockName'   => 'core/quote',
		'attrs'       => $quote_attrs,
		'email_attrs' => $quote_email_attrs,
	);
	$output     .= $quote_renderer->render( $quote_html, $quote_block, $rendering_context );

	return $output;
}

/**
 * Carry supported color and padding attributes from the Writing Prompt block
 * onto the synthesized core/quote block for email rendering.
 *
 * @since $$next-version$$
 *
 * @param array $attrs Writing Prompt block attributes.
 * @return array{attrs: array, has_solid_background: bool, has_gradient: bool, has_text_color: bool}
 */
function build_email_quote_attrs( array $attrs ) {
	$quote_attrs = array();
	$block_style = is_array( $attrs['style'] ?? null ) ? $attrs['style'] : array();
	$quote_style = array();

	$bg_slug   = is_string( $attrs['backgroundColor'] ?? null ) ? $attrs['backgroundColor'] : '';
	$bg_custom = is_string( $block_style['color']['background'] ?? null ) ? $block_style['color']['background'] : '';
	$grad_slug = is_string( $attrs['gradient'] ?? null ) ? $attrs['gradient'] : '';
	$grad_val  = is_string( $block_style['color']['gradient'] ?? null ) ? $block_style['color']['gradient'] : '';
	$txt_slug  = is_string( $attrs['textColor'] ?? null ) ? $attrs['textColor'] : '';
	$txt_val   = is_string( $block_style['color']['text'] ?? null ) ? $block_style['color']['text'] : '';

	$has_solid_background = '' !== $bg_slug || '' !== $bg_custom;
	$has_gradient         = '' !== $grad_slug || '' !== $grad_val;
	$has_text_color       = '' !== $txt_slug || '' !== $txt_val;

	if ( '' !== $bg_slug ) {
		$quote_attrs['backgroundColor'] = $bg_slug;
	}
	if ( '' !== $bg_custom ) {
		$quote_style['color']['background'] = $bg_custom;
	}

	if ( ! $has_gradient || $has_solid_background ) {
		if ( '' !== $txt_slug ) {
			$quote_attrs['textColor'] = $txt_slug;
		}
		if ( '' !== $txt_val ) {
			$quote_style['color']['text'] = $txt_val;
		}
	}

	if ( is_array( $block_style['spacing']['padding'] ?? null ) && ! empty( $block_style['spacing']['padding'] ) ) {
		$quote_style['spacing']['padding'] = $block_style['spacing']['padding'];
	}

	if ( ! empty( $quote_style ) ) {
		$quote_attrs['style'] = $quote_style;
	}

	return array(
		'attrs'                => $quote_attrs,
		'has_solid_background' => $has_solid_background,
		'has_gradient'         => $has_gradient,
		'has_text_color'       => $has_text_color,
	);
}

/**
 * Extract the saved prompt label, prompt text and responses link from block markup.
 *
 * These attributes are sourced from the saved HTML in block.json, so parse_blocks()
 * leaves them in the markup rather than in $parsed_block['attrs'].
 *
 * @since $$next-version$$
 *
 * @param string $block_content Saved block HTML.
 * @return array{label: ?string, text: ?string, answers_link: ?string, answers_link_text: ?string}
 */
function extract_email_prompt_fields( $block_content ) {
	$fields = array(
		'label'             => null,
		'text'              => null,
		'answers_link'      => null,
		'answers_link_text' => null,
	);

	if ( '' === trim( $block_content ) ) {
		return $fields;
	}

	$processor = \WP_HTML_Processor::create_fragment( $block_content );
	if ( ! $processor ) {
		return $fields;
	}

	$class_to_field = array(
		'jetpack-blogging-prompt__label'        => 'label',
		'jetpack-blogging-prompt__text'         => 'text',
		'jetpack-blogging-prompt__answers-link' => 'answers_link_text',
	);
	$current_field  = null;
	$field_depth    = 0;

	while ( $processor->next_token() ) {
		if ( null !== $current_field ) {
			if ( $processor->get_current_depth() > $field_depth ) {
				// Text tokens come back decoded; SCRIPT and STYLE contents are not #text tokens.
				if ( '#text' === $processor->get_token_type() ) {
					$fields[ $current_field ] .= $processor->get_modifiable_text();
				}
				continue;
			}
			$current_field = null;
		}

		if ( '#tag' !== $processor->get_token_type() || $processor->is_tag_closer() ) {
			continue;
		}

		foreach ( $class_to_field as $class_name => $field ) {
			if ( null === $fields[ $field ] && $processor->has_class( $class_name ) ) {
				$fields[ $field ] = '';
				if ( 'answers_link_text' === $field ) {
					$href                   = $processor->get_attribute( 'href' );
					$fields['answers_link'] = is_string( $href ) ? $href : null;
				}
				$current_field = $field;
				$field_depth   = $processor->get_current_depth();
				break;
			}
		}
	}

	return $fields;
}

/**
 * Normalize extracted prompt text: turn non-breaking spaces into spaces and trim.
 *
 * @since $$next-version$$
 *
 * @param mixed $value Decoded plain text.
 * @return string
 */
function sanitize_email_prompt_text( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}

	return trim( str_replace( "\xc2\xa0", ' ', $value ) );
}
