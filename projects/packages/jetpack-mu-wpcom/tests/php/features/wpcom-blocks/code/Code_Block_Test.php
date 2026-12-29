<?php
/**
 * Code Block test file
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Code_Block;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;

require_once Jetpack_Mu_Wpcom::BASE_DIR . 'features/wpcom-blocks/code/class-code-block.php';

/**
 * Class Code_Block_Test
 */
class Code_Block_Test extends \WorDBless\BaseTestCase {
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

	/**
	 * Wrapping and line numbers each add a wrapper class, and must not overwrite each other.
	 */
	public function test_render_block_combines_wrapper_classes() {
		$html = Code_Block::render_block(
			array(
				'tokenizedLines'  => array( array( array( 'YQ==' ) ) ),
				'language'        => '',
				'showLineNumbers' => true,
				'wrapLines'       => true,
			),
			'<pre class="wp-block-code"><code>a</code></pre>'
		);
		$this->assertStringContainsString( 'show-line-numbers wrap-lines', $html );
	}

	/**
	 * Shortcode examples in a code block must render as text, not run.
	 */
	public function test_render_block_encodes_shortcode_openers() {
		$html = Code_Block::render_block(
			array(
				'tokenizedLines' => array(
					array( array( 'W2dyYXZhdGFyIGVtYWlsPSJoZWxsb0BleGFtcGxlLmNvbSIgc2l6ZT0iMTI4Il0=' ) ),
				),
				'language'       => '',
				'showCopyButton' => true,
			),
			'<pre class="wp-block-code"><code>[gravatar email="hello@example.com" size="128"]</code></pre>'
		);
		$this->assertStringNotContainsString( '[gravatar', $html );
		$this->assertStringContainsString( '&#091;gravatar', $html );
	}
}
