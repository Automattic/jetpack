<?php
/**
 * Code Block test file
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Code_Block;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;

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
	 * Test rendering blocks saved without the editor's tokens.
	 *
	 * @dataProvider provide_render_block_without_tokens
	 *
	 * @param array       $attributes Block attributes.
	 * @param string|null $expected   Expected markup inside CODE, or null if the content should be unchanged.
	 */
	#[DataProvider( 'provide_render_block_without_tokens' )]
	public function test_render_block_without_tokens( array $attributes, ?string $expected ) {
		$content = "<pre class=\"wp-block-code\"><code>a &lt; b\n\nc</code></pre>";
		$output  = Code_Block::render_block( $attributes, $content );

		if ( null === $expected ) {
			$this->assertSame( $content, $output );
			return;
		}
		$this->assertStringContainsString( 'data-highlight-language="TypeScript"', $output );
		$this->assertStringContainsString( $expected, $output );
	}

	/**
	 * Data provider for test_render_block_without_tokens.
	 *
	 * @return array
	 */
	public static function provide_render_block_without_tokens(): array {
		return array(
			'with a language, lines render plain for the browser to highlight' => array(
				array(
					'language'       => 'TypeScript',
					'tokenizedLines' => array(),
				),
				'<code class="language-typescript"><div class="cm-line">a &lt; b</div><div class="cm-line"></div><div class="cm-line">c</div></code>',
			),
			'without a language, the content is unchanged' => array(
				array(
					'language'       => '',
					'tokenizedLines' => array(),
				),
				null,
			),
		);
	}
}
