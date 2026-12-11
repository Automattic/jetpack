<?php
/**
 * Mock class for WooCommerce Email Editor Quote Renderer
 *
 * @package automattic/jetpack
 */

if ( ! class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Quote' ) ) {
	/**
	 * Mock implementation of WooCommerce Quote Renderer for testing.
	 */
	class Mock_WooCommerce_Quote_Renderer {
		/**
		 * Mock render method mirroring the Quote renderer's wrapper behavior.
		 *
		 * @param string $block_content     The block content.
		 * @param array  $parsed_block      The parsed block data.
		 * @param object $rendering_context The email rendering context.
		 * @return string
		 */
		public function render( $block_content, $parsed_block, $rendering_context ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			$inner_html = $block_content;
			if ( preg_match( '/<blockquote\b[^>]*>(.*)<\/blockquote>/s', (string) $block_content, $matches ) ) {
				$inner_html = $matches[1];
			}

			$margin_top = $parsed_block['email_attrs']['margin-top'] ?? '';
			$gap_style  = '' !== $margin_top ? 'margin-top:' . esc_attr( $margin_top ) . ';' : '';

			return sprintf(
				'<div class="email-block-layout" style="%1$s"><table role="presentation" class="email-block-quote wp-block-quote" width="100%%"><tr><td class="email-block-quote-content">%2$s</td></tr></table></div>',
				$gap_style,
				$inner_html
			);
		}
	}
	class_alias( 'Mock_WooCommerce_Quote_Renderer', '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Quote' );
}
