<?php
/**
 * Tests for the Jetpack_Sitemap_Buffer class.
 *
 * @package automattic/jetpack
 * @since 4.7.0
 *
 * phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'modules/sitemaps/sitemap-constants.php';
require_once JETPACK__PLUGIN_DIR . 'modules/sitemaps/sitemap-buffer.php';
require_once JETPACK__PLUGIN_DIR . 'modules/sitemaps/sitemap-buffer-fallback.php';
require_once JETPACK__PLUGIN_DIR . 'modules/sitemaps/sitemap-buffer-xmlwriter.php';
require_once JETPACK__PLUGIN_DIR . 'modules/sitemaps/sitemap-buffer-page-xmlwriter.php';

/**
 * Test class for Jetpack_Sitemap_Buffer.
 *
 * @since 4.7.0
 * @covers \Jetpack_Sitemap_Buffer
 * @covers \Jetpack_Sitemap_Buffer_Fallback
 * @covers \Jetpack_Sitemap_Buffer_XMLWriter
 * @covers ::jetpack_sitemap_strip_invalid_xml_chars
 */
#[CoversClass( Jetpack_Sitemap_Buffer::class )]
#[CoversClass( Jetpack_Sitemap_Buffer_Fallback::class )]
#[CoversClass( Jetpack_Sitemap_Buffer_XMLWriter::class )]
#[CoversFunction( 'jetpack_sitemap_strip_invalid_xml_chars' )]
class Jetpack_Sitemap_Buffer_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Construct a new buffer.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_constructor() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 1, 10, '1970-01-01 00:00:00' );
		$this->assertEquals(
			'<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL
			. '<dummy/>' . PHP_EOL,
			$buffer->contents()
		);
	}

	/**
	 * Add items to a buffer.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_append() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 2, 128, '1970-01-01 00:00:00' );
		$buffer->append( 'foo' );
		$buffer->append( 'bar' );
		$this->assertEquals(
			'<?xml version="1.0" encoding="UTF-8"?>'
			. PHP_EOL
			. '<dummy>foobar</dummy>'
			. PHP_EOL,
			$buffer->contents()
		);
	}

	/**
	 * New buffer is empty; buffer with items is not empty.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_is_empty() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 2, 64, '1970-01-01 00:00:00' );
		$this->assertTrue( $buffer->is_empty() );
		$buffer->append( 'foo' );
		$this->assertFalse( $buffer->is_empty() );
	}

	/**
	 * Try to add an item to a buffer at item capacity.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_add_item_at_item_capacity() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 1, 48, '1970-01-01 00:00:00' );
		$buffer->append( 'foo' );
		$buffer->append( 'bar' );
		$this->assertEquals(
			'<?xml version="1.0" encoding="UTF-8"?>'
			. PHP_EOL
			. '<dummy>foo</dummy>'
			. PHP_EOL,
			$buffer->contents()
		);
	}

	/**
	 * Try to add an item to a buffer at byte capacity.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_add_item_at_byte_capacity() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 100, 48, '1970-01-01 00:00:00' );
		$buffer->append( 'foobarbazxyzzy' );
		$buffer->append( 'quux' );
		$this->assertEquals(
			'<?xml version="1.0" encoding="UTF-8"?>'
			. PHP_EOL
			. '<dummy>foobarbazxyzzy</dummy>'
			. PHP_EOL,
			$buffer->contents()
		);
	}

	/**
	 * Try to add an item to a buffer which is below byte capacity, but item is too large.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_add_item_below_byte_capacity() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 1, 48, '1970-01-01 00:00:00' );
		$buffer->append( 'foobarbazquux' );
		$buffer->append( 'crunchly' );
		$this->assertEquals(
			'<?xml version="1.0" encoding="UTF-8"?>'
			. PHP_EOL
			. '<dummy>foobarbazquux</dummy>'
			. PHP_EOL,
			$buffer->contents()
		);
	}

	/**
	 * Buffer at item capacity is full.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_is_full_item_capacity() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 2, 1024, '1970-01-01 00:00:00' );
		$buffer->append( 'foo' );
		$this->assertFalse( $buffer->is_full() );
		$buffer->append( 'bar' );
		$this->assertFalse( $buffer->is_full() );
		$buffer->append( 'baz' );
		$this->assertTrue( $buffer->is_full() );
	}

	/**
	 * Buffer at byte capacity is full.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_is_full_byte_capacity() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 10, 44, '1970-01-01 00:00:00' );
		$buffer->append( 'foo' );
		$this->assertFalse( $buffer->is_full() );
		$buffer->append( 'bar' );
		$this->assertFalse( $buffer->is_full() );
		$buffer->append( 'baz' );
		$this->assertTrue( $buffer->is_full() );
	}

	/**
	 * Last modified time is given by constructor if we don't view any new times.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_last_modified() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 2, 16, '1970-01-01 00:00:00' );
		$this->assertEquals( '1970-01-01 00:00:00', $buffer->last_modified() );
	}

	/**
	 * Last modified time updates if we view a more recent time.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_view_time_update() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 2, 16, '1970-01-01 00:00:00' );
		$buffer->view_time( '1971-01-01 00:00:00' );
		$this->assertEquals( '1971-01-01 00:00:00', $buffer->last_modified() );
	}

	/**
	 * Last modified time does not update if we view a less recent time.
	 *
	 * @group jetpack-sitemap
	 * @since 4.7.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_sitemap_buffer_view_time_do_not_update() {
		$buffer = new Jetpack_Sitemap_Buffer_Dummy( 2, 16, '1971-01-01 00:00:00' );
		$buffer->view_time( '1970-01-01 00:00:00' );
		$this->assertEquals( '1971-01-01 00:00:00', $buffer->last_modified() );
	}

	/**
	 * Test array_to_xml_string with a real-life example of an array.
	 *
	 * @group jetpack-sitemap
	 * @since 5.1.0
	 */
	#[Group( 'jetpack-sitemap' )]
	public function test_news_sitemap_item_to_xml() {
		$timestamp = gmdate( 'r' );
		$array     = array(
			'url' => array(
				'loc'       => 'http://example.com/blog-url-about-stuff',
				'lastmod'   => $timestamp,
				'news:news' => array(
					'news:publication'      => array(
						'news:name'     => 'Blog about stuff',
						'news:language' => 'en',
					),
					'news:title'            => 'Stuff with stuff to escape, like less than signs: < and ampersands: &',
					'news:publication_date' => $timestamp,
					'news:genres'           => 'Blog with some already escaped stuff: &amp;&#321;',
				),
			),
		);

		foreach (
			array(
				new Jetpack_Sitemap_Buffer_Dummy( JP_SITEMAP_MAX_ITEMS, JP_SITEMAP_MAX_BYTES, $timestamp ),
				new Jetpack_Sitemap_Buffer_Fallback_Dummy( JP_SITEMAP_MAX_ITEMS, JP_SITEMAP_MAX_BYTES, $timestamp ),
			) as $buffer
		) {
			$buffer->append( $array );

			// Normalize the XML by removing whitespace between tags and normalizing newlines
			$actual = preg_replace( '/>\s+</', '><', $buffer->contents() );
			$actual = str_replace( "\r\n", "\n", $actual );

			$expected = '<?xml version="1.0" encoding="UTF-8"?><dummy><url><loc>http://example.com/blog-url-about-stuff</loc>'
				. "<lastmod>$timestamp</lastmod>"
				. '<news:news><news:publication>'
				. '<news:name>Blog about stuff</news:name>'
				. '<news:language>en</news:language>'
				. '</news:publication>'
				. '<news:title>Stuff with stuff to escape, like less than signs: &lt; and ampersands: &amp;</news:title>'
				. "<news:publication_date>$timestamp</news:publication_date>"
				. '<news:genres>Blog with some already escaped stuff: &amp;amp;&amp;#321;</news:genres>'
				. '</news:news></url></dummy>' . "\n";

			$this->assertEquals(
				$expected,
				$actual,
				get_class( $buffer )
			);
		}
	}

	/**
	 * Every buffer type writes only characters XML 1.0 allows.
	 *
	 * @dataProvider provide_values_with_invalid_xml_chars
	 * @group jetpack-sitemap
	 * @since $$next-version$$
	 *
	 * @param string $value    The value to write.
	 * @param string $expected The value an XML parser should read back.
	 */
	#[DataProvider( 'provide_values_with_invalid_xml_chars' )]
	#[Group( 'jetpack-sitemap' )]
	public function test_buffers_write_only_valid_xml_chars( $value, $expected ) {
		$time = '1970-01-01 00:00:00';

		foreach (
			array(
				new Jetpack_Sitemap_Buffer_Dummy( JP_SITEMAP_MAX_ITEMS, JP_SITEMAP_MAX_BYTES, $time ),
				new Jetpack_Sitemap_Buffer_Fallback_Dummy( JP_SITEMAP_MAX_ITEMS, JP_SITEMAP_MAX_BYTES, $time ),
				new Jetpack_Sitemap_Buffer_Page_XMLWriter( JP_SITEMAP_MAX_ITEMS, JP_SITEMAP_MAX_BYTES, $time ),
			) as $buffer
		) {
			// Image, video and news values are nested, which the DOMDocument buffer writes separately.
			$buffer->append(
				array(
					'url' => array(
						'loc'    => $value,
						'nested' => array( 'title' => $value ),
					),
				)
			);

			$doc = new DOMDocument();
			$this->assertTrue( @$doc->loadXML( $buffer->contents() ), get_class( $buffer ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The assertion reports parse failures.
			// Compare values, not just validity: newer libxml2 versions replace control characters themselves.
			foreach ( array( 'loc', 'title' ) as $tag ) {
				$this->assertSame( $expected, $doc->getElementsByTagName( $tag )->item( 0 )->textContent, get_class( $buffer ) . ": $tag" ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
		}
	}

	/**
	 * Data provider for test_buffers_write_only_valid_xml_chars().
	 *
	 * @return array
	 */
	public static function provide_values_with_invalid_xml_chars() {
		return array(
			'control character'           => array( "a\x01b", 'ab' ),
			'null byte'                   => array( "a\x00b", 'ab' ),
			'last control character'      => array( "a\x1Fb", 'ab' ),
			'noncharacter'                => array( "a\u{FFFE}b", 'ab' ),
			'malformed UTF-8'             => array( "a\xC3(b", "a\u{FFFD}(b" ),
			'allowed whitespace and text' => array( "a\tb\nc \u{00E9}\u{1F600} &<", "a\tb\nc \u{00E9}\u{1F600} &<" ),
		);
	}
}

/**
 * Dummy testing class for a concrete Buffer implementation
 */
class Jetpack_Sitemap_Buffer_Dummy extends Jetpack_Sitemap_Buffer {
	public function get_root_element() {
		if ( ! isset( $this->root ) ) {
			$this->root = $this->doc->createElement( 'dummy' );
			$this->doc->appendChild( $this->root );
		}

		return $this->root;
	}
}

/**
 * Dummy testing class for a concrete Buffer implementation for users with no XML support.
 */
class Jetpack_Sitemap_Buffer_Fallback_Dummy extends Jetpack_Sitemap_Buffer_Fallback {
	public function get_root_element() {
		if ( ! isset( $this->root ) ) {
			$this->root = array( '<dummy>', '</dummy>' );
		}

		return $this->root;
	}
}
