<?php

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/trait.http-request-cache.php';
require_once __DIR__ . '/trait-low-backtrack-limit.php';

/**
 * @covers ::jetpack_googlemaps_embed_to_short_code
 * @covers ::jetpack_googlemaps_embed_to_short_code_callback
 * @covers ::jetpack_googlemaps_shortcode
 */
#[CoversFunction( 'jetpack_googlemaps_embed_to_short_code' )]
#[CoversFunction( 'jetpack_googlemaps_embed_to_short_code_callback' )]
#[CoversFunction( 'jetpack_googlemaps_shortcode' )]
class Jetpack_Shortcodes_Googlemaps_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Automattic\Jetpack\Tests\HttpRequestCacheTrait;
	use Automattic\Jetpack\Tests\LowBacktrackLimitTrait;

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_googlemaps_exists() {
		$this->assertTrue( shortcode_exists( 'googlemaps' ) );
	}

	/**
	 * Gets the test data for test_shortcodes_googlemaps().
	 *
	 * @return array The test data.
	 */
	public static function get_shortcode_googlemaps_data() {
		return array(
			'non_amp'         => array(
				'[googlemaps https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA&amp;w=640&amp;h=480]',
				true,
				'<div class="googlemaps"><iframe title="Google Maps" width="640" height="480" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" sandbox="allow-popups allow-scripts allow-same-origin" src="https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA"></iframe></div>',
			),
			'amp'             => array(
				'[googlemaps https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA&amp;w=640&amp;h=480]',
				false,
				'<div class="googlemaps"><iframe title="Google Maps" width="640" height="480" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" src="https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA"></iframe></div>',
			),
			'align_attribute' => array(
				'[googlemaps https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA align="center"]',
				false,
				'<div class="googlemaps aligncenter"><iframe title="Google Maps" width="425" height="350" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" src="https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA"></iframe></div>',
			),
			'title_attribute' => array(
				'[googlemaps https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA title="Map showing Langley, BC"]',
				false,
				'<div class="googlemaps"><iframe title="Map showing Langley, BC" width="425" height="350" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" src="https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA"></iframe></div>',
			),
			'blank_title'     => array(
				'[googlemaps https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA title="&nbsp;"]',
				false,
				'<div class="googlemaps"><iframe title="Google Maps" width="425" height="350" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" src="https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA"></iframe></div>',
			),
			'wrapped_title'   => array(
				"[googlemaps https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA title=\"Line one<br />\nline two\"]",
				false,
				'<div class="googlemaps"><iframe title="Line one line two" width="425" height="350" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" src="https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA"></iframe></div>',
			),
			'percent_width'   => array(
				'[googlemaps https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA&amp;w=100%&amp;h=450]',
				false,
				'<div class="googlemaps"><iframe title="Google Maps" width="100%" height="450" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" src="https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA"></iframe></div>',
			),
		);
	}

	/**
	 * Test the shortcode output.
	 *
	 * @dataProvider get_shortcode_googlemaps_data
	 * @author scotchfield
	 * @since 3.2
	 *
	 * @param string $shortcode The shortcode to render.
	 * @param bool   $is_amp    Whether this is an AMP endpoint.
	 * @param string $expected  The expected rendered shortcode.
	 */
	#[DataProvider( 'get_shortcode_googlemaps_data' )]
	public function test_shortcodes_googlemaps( $shortcode, $is_amp, $expected ) {
		if ( $is_amp && defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			self::markTestSkipped( 'WordPress.com is in the process of removing AMP plugin.' );
			return; // @phan-suppress-current-line PhanPluginUnreachableCode
		}

		if ( $is_amp ) {
			add_filter( 'jetpack_is_amp_request', '__return_true' );
		}

		$actual = preg_replace( '/\s+/', ' ', apply_shortcodes( $shortcode ) );
		$actual = preg_replace( '/(?<=>)\s+(?=<)/', '', trim( $actual ) );

		$this->assertEquals( $expected, $actual );
	}

	/**
	 * A URL-encoded ampersand (`%26`) inside a query value — e.g. a place
	 * name like "Hotel & Spa" — must survive the shortcode round-trip
	 * intact, otherwise Google's API treats the decoded `&` as a query
	 * separator and the embed 400s.
	 */
	public function test_shortcodes_googlemaps_preserves_encoded_ampersand_in_value() {
		$shortcode = '[googlemaps https://maps.google.com/maps?q=The%20Westin%20Doha%20Hotel%20%26%20Spa]';
		$rendered  = apply_shortcodes( $shortcode );

		$this->assertStringContainsString(
			'src="https://maps.google.com/maps?q=The%20Westin%20Doha%20Hotel%20%26%20Spa"',
			$rendered
		);
		$this->assertStringNotContainsString( 'Hotel%20&amp;%20Spa', $rendered );
		$this->assertStringNotContainsString( 'Hotel & Spa', $rendered );
	}

	/**
	 * An HTML-entity-encoded ampersand (`&amp;`) inside a query value should
	 * survive too. The lines that normalize `&amp;` separators must not split
	 * the value, and the rebuilt URL must encode the `&` as `%26`.
	 *
	 * @return void
	 */
	public function test_shortcodes_googlemaps_preserves_entity_encoded_ampersand_in_value() {
		$shortcode = '[googlemaps https://maps.google.com/maps?q=Hotel%20&amp;%20Spa]';
		$rendered  = apply_shortcodes( $shortcode );

		$this->assertStringContainsString(
			'src="https://maps.google.com/maps?q=Hotel%20%26%20Spa"',
			$rendered
		);
		$this->assertStringNotContainsString( 'Hotel%20&amp;%20Spa', $rendered );
	}

	/**
	 * A URL-encoded `#` (`%23`) in a value must stay encoded, otherwise the
	 * browser treats it as a fragment marker and drops the rest of the query.
	 *
	 * @return void
	 */
	public function test_shortcodes_googlemaps_preserves_encoded_hash_in_value() {
		$shortcode = '[googlemaps https://maps.google.com/maps?q=Schmidt%27s%20%231%20Pizza]';
		$rendered  = apply_shortcodes( $shortcode );

		$this->assertStringContainsString(
			'src="https://maps.google.com/maps?q=Schmidt%27s%20%231%20Pizza"',
			$rendered
		);
		$this->assertStringNotContainsString( '#1', $rendered );
	}

	/**
	 * A URL-encoded literal `%` (`%25`) must stay encoded so a value like
	 * "50% off" doesn't decay into an invalid percent escape.
	 *
	 * @return void
	 */
	public function test_shortcodes_googlemaps_preserves_encoded_percent_in_value() {
		$shortcode = '[googlemaps https://maps.google.com/maps?q=50%25%20off%20deals]';
		$rendered  = apply_shortcodes( $shortcode );

		$this->assertStringContainsString(
			'src="https://maps.google.com/maps?q=50%25%20off%20deals"',
			$rendered
		);
	}

	/**
	 * A `+` in a query value (form-urlencoded shorthand for a space) and a
	 * URL-encoded literal `+` (`%2B`) must round-trip to a URL Google's API
	 * still understands — i.e. spaces and pluses must be preserved as
	 * distinct characters.
	 *
	 * @return void
	 */
	public function test_shortcodes_googlemaps_distinguishes_plus_and_encoded_plus() {
		$shortcode = '[googlemaps https://maps.google.com/maps?q=C%2B%2B+Conference]';
		$rendered  = apply_shortcodes( $shortcode );

		// The two literal `+` chars must remain encoded as `%2B`, and the
		// space (`+` in form-urlencoded) must be encoded as `%20` or stay `+`.
		$this->assertMatchesRegularExpression(
			'@src="https://maps\.google\.com/maps\?q=C%2B%2B(\+|%20)Conference"@',
			$rendered
		);
	}

	/**
	 * The existing `mid` value contains a literal `.` — verify the dot in a
	 * value is not corrupted by parse_str() key mangling or by any rebuild
	 * encoding step.
	 *
	 * @return void
	 */
	public function test_shortcodes_googlemaps_preserves_dot_in_value() {
		$shortcode = '[googlemaps https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA]';
		$rendered  = apply_shortcodes( $shortcode );

		$this->assertStringContainsString(
			'src="https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA"',
			$rendered
		);
	}

	/**
	 * Get embed codes and the expected shortcodes.
	 */
	public static function get_embed_to_shortcode_data() {
		$url       = 'https://maps.google.com/maps?q=Sofia&amp;output=embed';
		$embed     = '<iframe width="640" height="480" src="' . $url . '"></iframe>';
		$shortcode = '[googlemaps ' . $url . '&amp;w=640&amp;h=480]';
		$default   = '[googlemaps ' . $url . '&amp;w=425&amp;h=350]';

		return array(
			'iframe'                     => array( "Before $embed after", "Before $shortcode after" ),
			'attributes after the URL'   => array( '<iframe src="' . $url . '" width="640" height="480"></iframe>', $shortcode ),
			'attributes on other lines'  => array( "<iframe\nwidth=\"640\"\nheight=\"480\"\nsrc=\"$url\">\n</iframe>", $shortcode ),
			'caption'                    => array( $embed . '<br /><small><a href="' . $url . '">View larger</a></small>', $shortcode ),
			'caption on another line'    => array( $embed . "\n<br>\n<small>View larger</small>", $shortcode ),
			'two on one line'            => array( "$embed $embed", "$shortcode $shortcode" ),
			'other source attribute'     => array( '<iframe data-src="https://example.com/" src="' . $url . '"></iframe>', $default ),
			'new embed URL'              => array( '<iframe src="https://www.google.com/maps/embed?pb=1"></iframe>', '[googlemaps https://www.google.com/maps/embed?pb=1&amp;w=425&amp;h=350]' ),
			'Google URL in another host' => array( '<iframe src="https://maps.google.com/maps?q=www.google.com/a?b"></iframe>', '[googlemaps https://maps.google.com/maps?q=www.google.com/a?b&amp;w=425&amp;h=350]' ),
			'title'                      => array( '<iframe title="Map &quot;[1]&quot; &amp; more" src="' . $url . '"></iframe><br /><small><a title="Not this" href="' . $url . '">View larger</a></small>', '[googlemaps ' . $url . '&amp;w=425&amp;h=350 title="Map \x22\x5b1\x5d\x22 &amp; more"]' ),
			'another site'               => array( '<iframe src="https://example.com/maps.google.com"></iframe>', '<iframe src="https://example.com/maps.google.com"></iframe>' ),
		);
	}

	/**
	 * Test that embed codes become shortcodes, as HTML and as encoded text.
	 *
	 * @dataProvider get_embed_to_shortcode_data
	 *
	 * @param string $embed    The embed code.
	 * @param string $expected The expected text.
	 */
	#[DataProvider( 'get_embed_to_shortcode_data' )]
	public function test_googlemaps_embed_to_shortcode( $embed, $expected ) {
		$this->assertSame( $expected, jetpack_googlemaps_embed_to_short_code( $embed ) );

		// The URLs are already encoded, so only encode the tags.
		$tags = array(
			'<' => '&lt;',
			'>' => '&gt;',
		);
		$this->assertSame( strtr( $expected, $tags ), jetpack_googlemaps_embed_to_short_code( strtr( $embed, $tags ) ) );
	}

	/**
	 * Test the format that TinyMCE uses.
	 */
	public function test_googlemaps_tinymce_embed_to_shortcode() {
		$url   = 'https://maps.google.co.uk/maps/ms?msa=0&amp;amp;output=embed';
		$embed = '&lt;iframe width="640" height="480" src="<a href="' . $url . '&quot;&gt;&lt;/iframe&gt;&lt;br">' . $url . '"&gt;&lt;/iframe&gt;&lt;br</a> /&gt;&lt;small&gt;View larger&lt;/small&gt;';

		$this->assertSame(
			'Before [googlemaps ' . $url . '&amp;w=640&amp;h=480] after',
			jetpack_googlemaps_embed_to_short_code( "Before $embed after" )
		);
	}

	/**
	 * Get text with an embed code that isn't complete, a complete one, and its shortcode.
	 */
	public static function get_incomplete_embed_data() {
		$text      = str_repeat( '/', 2000 );
		$url       = 'https://maps.google.com/maps?q=Sofia&amp;output=embed';
		$shortcode = '[googlemaps ' . $url . '&amp;w=425&amp;h=350]';
		$tinymce   = 'https://maps.google.co.uk/maps/ms?msa=0&amp;amp;output=embed';

		return array(
			// A long raw tag uses up the low limit even with a linear pattern, so it's checked on its own.
			'HTML'         => array( '<iframe src="https://maps.google.com' . $text . '</iframe>', '', '' ),
			'encoded text' => array( '&lt;iframe src="https://maps.google.com' . $text . '&lt;/iframe&gt;', ' &lt;iframe src="' . $url . '"&gt;&lt;/iframe&gt;', " $shortcode" ),
			'TinyMCE'      => array( '&lt;iframe src="<a href="https://maps.google.com' . $text . '&lt;/iframe&gt;', ' &lt;iframe src="<a href="' . $tinymce . '&quot;&gt;&lt;/iframe&gt;&lt;br">' . $tinymce . '"&gt;&lt;/iframe&gt;', ' [googlemaps ' . $tinymce . '&amp;w=425&amp;h=350]' ),
		);
	}

	/**
	 * Test that an incomplete embed code is left alone, and a later one is still converted.
	 *
	 * @dataProvider get_incomplete_embed_data
	 *
	 * @param string $incomplete The incomplete embed code.
	 * @param string $embed      A complete embed code.
	 * @param string $expected   The complete embed code's shortcode.
	 */
	#[DataProvider( 'get_incomplete_embed_data' )]
	public function test_googlemaps_incomplete_embed_is_unchanged( $incomplete, $embed, $expected ) {
		$this->assertSame( "$incomplete$expected", $this->with_low_backtrack_limit( 'jetpack_googlemaps_embed_to_short_code', "$incomplete$embed" ) );
	}
}
