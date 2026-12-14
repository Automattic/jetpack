<?php
/**
 * Code Block highlight.php engine test file
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Code_Block_Highlight_Php;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once Jetpack_Mu_Wpcom::BASE_DIR . 'features/wpcom-blocks/code/class-code-block-highlight-php.php';

/**
 * Class Code_Block_Highlight_Php_Test
 *
 * @covers \Automattic\Jetpack\Code_Block_Highlight_Php
 */
#[CoversClass( Code_Block_Highlight_Php::class )]
class Code_Block_Highlight_Php_Test extends \WorDBless\BaseTestCase {
	/**
	 * Every mapped language must have a grammar, or blocks in it silently render unhighlighted.
	 *
	 * Checks the files rather than loading every grammar, which would exhaust the suite's memory limit.
	 */
	public function test_every_mapped_language_has_a_grammar() {
		$grammar_dir = dirname( ( new ReflectionClass( Highlight\Highlighter::class ) )->getFileName() ) . '/languages/';
		$missing     = array();
		foreach ( Code_Block_Highlight_Php::LANGUAGES as $language => $id ) {
			if ( ! is_readable( $grammar_dir . $id . '.json' ) ) {
				$missing[] = $language;
			}
		}
		$this->assertSame( array(), $missing );
	}

	/**
	 * Languages without a mapping fall back to the editor's tokens.
	 */
	public function test_unmapped_language_returns_null() {
		$this->assertNull( ( new Code_Block_Highlight_Php() )->highlight( 'x', 'Sass' ) );
	}

	/**
	 * Test conversion of highlight.php output into lines of segments.
	 *
	 * @dataProvider provide_html_to_lines
	 *
	 * @param string $html     highlight.php output.
	 * @param array  $expected Expected lines.
	 */
	#[DataProvider( 'provide_html_to_lines' )]
	public function test_html_to_lines( string $html, array $expected ) {
		$this->assertSame( $expected, Code_Block_Highlight_Php::html_to_lines( $html ) );
	}

	/**
	 * Data provider for test_html_to_lines.
	 *
	 * @return array
	 */
	public static function provide_html_to_lines(): array {
		return array(
			'span across lines is split per line' => array(
				"<span class=\"hljs-comment\">/* a\nb */</span>\nx",
				array(
					array( array( '/* a', 'tok-comment' ) ),
					array( array( 'b */', 'tok-comment' ) ),
					array( array( 'x' ) ),
				),
			),
			'title depends on its parent'         => array(
				'<span class="hljs-class"><span class="hljs-title">A</span></span><span class="hljs-function"><span class="hljs-title">f</span></span>',
				array(
					array(
						array( 'A', 'tok-className' ),
						array( 'f', 'tok-variableName tok-definition' ),
					),
				),
			),
			'subst is unstyled inside a string'   => array(
				'<span class="hljs-string">`a <span class="hljs-subst">${b}</span>`</span>',
				array(
					array(
						array( '`a ', 'tok-string' ),
						array( '${b}' ),
						array( '`', 'tok-string' ),
					),
				),
			),
			'unmapped class inherits its parent'  => array(
				'<span class="hljs-string"><span class="hljs-unknown">a</span></span>',
				array( array( array( 'a', 'tok-string' ) ) ),
			),
			'entities are decoded'                => array(
				'<span class="hljs-tag">&lt;</span>&amp;amp;',
				array(
					array(
						array( '<', 'tok-punctuation' ),
						array( '&amp;' ),
					),
				),
			),
		);
	}
}
