<?php
/**
 * Mock class for WooCommerce Email Editor Text Renderer
 *
 * @package automattic/jetpack
 */

if ( ! class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Text' ) ) {
	/**
	 * Mock implementation of WooCommerce Text Renderer for testing.
	 */
	class Mock_WooCommerce_Text_Renderer {
		/**
		 * Mock render method mirroring the Text renderer's table + spacer wrapper.
		 *
		 * @param string $block_content     The block content.
		 * @param array  $parsed_block      The parsed block data.
		 * @param object $rendering_context The email rendering context.
		 * @return string
		 */
		public function render( $block_content, $parsed_block, $rendering_context ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			if ( '' === trim( wp_strip_all_tags( (string) $block_content ) ) ) {
				return '';
			}

			$margin_top = $parsed_block['email_attrs']['margin-top'] ?? '';
			$gap_style  = '' !== $margin_top ? 'margin-top:' . esc_attr( $margin_top ) . ';' : '';

			return sprintf(
				'<div class="email-block-layout" style="%1$s"><table role="presentation" width="100%%"><tr><td class="email-text-block">%2$s</td></tr></table></div>',
				$gap_style,
				$block_content
			);
		}
	}
	class_alias( 'Mock_WooCommerce_Text_Renderer', '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Text' );
}
