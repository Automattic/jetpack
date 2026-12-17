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
		 * Recorded render invocations.
		 *
		 * @var array<int, array{block_content: string, parsed_block: array, rendering_context: object}>
		 */
		public static $calls = array();

		/**
		 * Clear recorded render invocations.
		 */
		public static function reset() {
			self::$calls = array();
		}

		/**
		 * Record arguments and unwrap the blockquote into a presentation table.
		 *
		 * @param string $block_content     The block content.
		 * @param array  $parsed_block      The parsed block data.
		 * @param object $rendering_context The email rendering context.
		 * @return string
		 */
		public function render( $block_content, $parsed_block, $rendering_context ) {
			self::$calls[] = array(
				'block_content'     => $block_content,
				'parsed_block'      => $parsed_block,
				'rendering_context' => $rendering_context,
			);

			if ( ! preg_match( '/<blockquote\b[^>]*>(.*)<\/blockquote>/s', (string) $block_content, $matches ) ) {
				return (string) $block_content;
			}

			return '<table role="presentation" width="100%"><tr><td>' . $matches[1] . '</td></tr></table>';
		}
	}
	class_alias( 'Mock_WooCommerce_Quote_Renderer', '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Quote' );
}
