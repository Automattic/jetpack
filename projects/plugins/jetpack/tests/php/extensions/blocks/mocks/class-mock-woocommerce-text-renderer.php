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
		 * Record arguments and wrap content in a presentation table.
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

			return '<table role="presentation" width="100%"><tr><td>' . $block_content . '</td></tr></table>';
		}
	}
	class_alias( 'Mock_WooCommerce_Text_Renderer', '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Text' );
}
