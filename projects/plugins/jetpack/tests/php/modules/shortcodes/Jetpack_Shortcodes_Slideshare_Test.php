<?php

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/trait.http-request-cache.php';

/**
 * @covers ::slideshare_shortcode
 */
#[CoversFunction( 'slideshare_shortcode' )]
class Jetpack_Shortcodes_Slideshare_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Automattic\Jetpack\Tests\HttpRequestCacheTrait;

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_slideshare_exists() {
		$this->assertTrue( shortcode_exists( 'slideshare' ) );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_slideshare() {
		$content = '[slideshare]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertNotEquals( $content, $shortcode_content );
	}

	public function test_shortcodes_slideshare_id_content() {
		$content = '[slideshare id=5342235]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertSame( 0, strpos( $shortcode_content, "<iframe src='https://www.slideshare.net/slideshow/embed_code/5342235'" ) );
	}

	public function test_shortcodes_slideshare_fb_arg() {
		$content = '[slideshare id=5342235&amp;fb=0&amp;mw=0&amp;mh=0&amp;sc=no]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertEquals( ! false, strpos( $shortcode_content, 'frameborder' ) );
	}

	public function test_shortcodes_slideshare_no_fb_arg() {
		$content = '[slideshare id=5342235&amp;mw=0&amp;mh=0&amp;sc=no]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringNotContainsString( 'frameborder', $shortcode_content );
	}

	/**
	 * Gets shortcodes with scalar and non-scalar arguments.
	 *
	 * @return array[] The test data.
	 */
	public static function get_slideshare_arguments() {
		$player = "<iframe src='https://www.slideshare.net/slideshow/embed_code/5342235'";

		return array(
			'valid sc'           => array( '[slideshare id=5342235&sc=NO]', $player, " scrolling='no'" ),
			'non-scalar sc'      => array( '[slideshare id=5342235&sc%5B%5D=no]', $player, '' ),
			'non-scalar id'      => array( '[slideshare w=400&id%5B%5D=5342235]', '<!-- SlideShare error: id is missing', '' ),
			'nothing but arrays' => array( '[slideshare w=&w%5B%5D=400]', '<!-- SlideShare error: no arguments -->', '' ),
		);
	}

	/**
	 * Test that the shortcode uses scalar arguments and ignores others.
	 *
	 * @dataProvider get_slideshare_arguments
	 *
	 * @param string $content   The shortcode.
	 * @param string $start     How the output starts.
	 * @param string $scrolling The expected scrolling attribute, or an empty string for none.
	 */
	#[DataProvider( 'get_slideshare_arguments' )]
	public function test_shortcodes_slideshare_arguments( $content, $start, $scrolling ) {
		$output = apply_shortcodes( $content );

		$this->assertStringStartsWith( $start, $output );
		if ( $scrolling ) {
			$this->assertStringContainsString( $scrolling, $output );
		} else {
			$this->assertStringNotContainsString( 'scrolling', $output );
		}
	}
}
