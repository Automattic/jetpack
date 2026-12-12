<?php
/**
 * Code Block test file
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Code_Block;
use Automattic\Jetpack\Code_Block_Highlight_Php;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;

require_once Jetpack_Mu_Wpcom::BASE_DIR . 'features/wpcom-blocks/code/class-code-block.php';

/**
 * Class Code_Block_Test
 */
class Code_Block_Test extends \WorDBless\BaseTestCase {
	/**
	 * Remove the highlighter filter between tests.
	 */
	public function tear_down() {
		remove_all_filters( 'jetpack_mu_wpcom_code_block_highlighter' );
		parent::tear_down();
	}

	/**
	 * Use the highlight.php engine.
	 */
	private function enable_highlighter() {
		add_filter(
			'jetpack_mu_wpcom_code_block_highlighter',
			function () {
				return new Code_Block_Highlight_Php();
			}
		);
	}

	/**
	 * Content saved without the editor (REST, MCP) has a language but no tokens.
	 */
	public function test_render_block_highlights_code_without_stored_tokens() {
		$this->enable_highlighter();
		$html = Code_Block::render_block(
			array( 'language' => 'JavaScript' ),
			'<pre class="wp-block-code"><code>const a = 1;</code></pre>'
		);
		$this->assertStringContainsString( '<code class="language-javascript"><div class="cm-line"><span class="tok-keyword">const</span> a = <span class="tok-number">1</span>;</div></code>', $html );
	}

	/**
	 * Stored tokens are used when the engine does not support the language.
	 */
	public function test_render_block_falls_back_to_stored_tokens() {
		$this->enable_highlighter();
		$html = Code_Block::render_block(
			array(
				'language'       => 'Sass',
				'tokenizedLines' => array( array( array( base64_encode( 'a' ), 'tok-keyword' ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			),
			'<pre class="wp-block-code"><code>a</code></pre>'
		);
		$this->assertStringContainsString( '<div class="cm-line"><span class="tok-keyword">a</span></div>', $html );
	}

	/**
	 * Without an engine, content without stored tokens renders as saved.
	 */
	public function test_render_block_without_highlighter_returns_content_unchanged() {
		$content = '<pre class="wp-block-code"><code>const a = 1;</code></pre>';
		$this->assertSame( $content, Code_Block::render_block( array( 'language' => 'JavaScript' ), $content ) );
	}

	/**
	 * Test that `register_block_type_args` returns false when passed false,
	 * instead of crashing with a TypeError.
	 *
	 * The WordPress `register_block_type_args` filter can legitimately pass
	 * false to cancel block registration. Our filter callback must not crash.
	 */
	public function test_register_block_type_args_passes_through_false() {
		$result = Code_Block::register_block_type_args( false, 'woocommerce/cart' );
		$this->assertFalse( $result );
	}

	/**
	 * Test that `register_block_type_args` returns false when passed false
	 * even for the core/code block type.
	 */
	public function test_register_block_type_args_passes_through_false_for_core_code() {
		$result = Code_Block::register_block_type_args( false, 'core/code' );
		$this->assertFalse( $result );
	}

	/**
	 * Test that `register_block_type_args` returns the array unchanged for
	 * non-core/code block types.
	 */
	public function test_register_block_type_args_returns_array_unchanged_for_other_blocks() {
		$args   = array( 'render_callback' => null );
		$result = Code_Block::register_block_type_args( $args, 'core/paragraph' );
		$this->assertSame( $args, $result );
	}
}
