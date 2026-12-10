<?php
/**
 * Tests for Filter_Embedded_HTML_Objects.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for Filter_Embedded_HTML_Objects.
 *
 * @covers \Filter_Embedded_HTML_Objects
 */
#[CoversClass( Filter_Embedded_HTML_Objects::class )]
class Jetpack_Shortcodes_Filter_Embedded_HTML_Objects_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		Filter_Embedded_HTML_Objects::$failed_embeds = array();
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		Filter_Embedded_HTML_Objects::$failed_embeds = array();
		parent::tear_down();
	}

	/**
	 * Get text and the elements that should be found in it.
	 */
	public static function get_element_data() {
		$iframe = '<iframe src="https://example.com/a">Text</iframe>';
		$script = '<script src="https://example.com/b"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript

		return array(
			'one element'                  => array( "Before $iframe after", array( $iframe ) ),
			'two elements'                 => array( "$iframe text $iframe", array( $iframe, $iframe ) ),
			'incomplete other element'     => array( "<div>text $iframe", array( $iframe ) ),
			'incomplete one after another' => array( "$iframe <iframe src=\"https://example.com/c\">", array( $iframe ) ),
			'opening tag without an end'   => array( "$script <script", array( $script ) ),
			'only incomplete elements'     => array( str_repeat( '<iframe src="https://example.com/a">', 3 ), array() ),
		);
	}

	/**
	 * Test that complete elements are found, as HTML and as encoded text.
	 *
	 * @dataProvider get_element_data
	 *
	 * @param string   $content  The text to filter.
	 * @param string[] $expected The elements that should be found.
	 */
	#[DataProvider( 'get_element_data' )]
	public function test_finds_complete_elements( $content, $expected ) {
		$this->assertSame( $content, Filter_Embedded_HTML_Objects::filter( $content ) );
		$this->assertSame( $expected, array_column( Filter_Embedded_HTML_Objects::$failed_embeds, 'match' ) );

		Filter_Embedded_HTML_Objects::$failed_embeds = array();

		$encoded = htmlspecialchars( $content, ENT_NOQUOTES );
		$this->assertSame( $encoded, Filter_Embedded_HTML_Objects::filter( $encoded ) );
		$this->assertSame(
			array_map(
				static function ( $element ) {
					return htmlspecialchars( $element, ENT_NOQUOTES );
				},
				$expected
			),
			array_column( Filter_Embedded_HTML_Objects::$failed_embeds, 'match' )
		);
	}

	/**
	 * Test that an encoded element is found after text with repeated ampersands.
	 */
	public function test_finds_encoded_element_after_ampersands() {
		$element = '&lt;iframe src="https://example.com/a"&gt;&lt;/iframe&gt;';

		Filter_Embedded_HTML_Objects::filter( "&lt;iframe&gt;a && b $element" );

		$this->assertSame( array( $element ), array_column( Filter_Embedded_HTML_Objects::$failed_embeds, 'match' ) );
	}
}
