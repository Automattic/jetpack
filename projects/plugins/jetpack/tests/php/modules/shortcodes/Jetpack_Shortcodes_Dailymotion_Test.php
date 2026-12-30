<?php

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/trait.http-request-cache.php';

/**
 * @covers ::dailymotion_shortcode
 * @covers ::dailymotion_channel_reversal
 */
#[CoversFunction( 'dailymotion_shortcode' )]
#[CoversFunction( 'dailymotion_channel_reversal' )]
class Jetpack_Shortcodes_Dailymotion_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Automattic\Jetpack\Tests\HttpRequestCacheTrait;

	/**
	 * The global $content_width value.
	 *
	 * @var string
	 */
	const CONTENT_WIDTH = 600;

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_dailymotion_exists() {
		$this->assertTrue( shortcode_exists( 'dailymotion' ) );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_dailymotion_id() {
		$id      = 'x8oma9';
		$content = '[dailymotion id=' . $id . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( $id, $shortcode_content );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_dailymotion_missing_id() {
		$content = '[dailymotion]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertEquals( '<!--Dailymotion error: bad or missing ID-->', $shortcode_content );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_dailymotion_title() {
		$id      = 'x8oma9';
		$title   = '2';
		$content = '[dailymotion id=' . $id . ' title=' . $title . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( $id, $shortcode_content );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_dailymotion_user() {
		$id      = 'x8oma9';
		$user    = '3';
		$content = '[dailymotion id=' . $id . ' user=' . $user . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( $id, $shortcode_content );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_dailymotion_video() {
		$id      = 'x8oma9';
		$video   = '4';
		$content = '[dailymotion id=' . $id . ' video=' . $video . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( $id, $shortcode_content );
	}

	/**
	 * @author mathildes
	 * @since 4.2.0
	 */
	public function test_shortcodes_dailymotion_width_height() {
		$video_id = 'x8oma9';
		$width    = '350';
		$height   = '500';
		$content  = '[dailymotion id=' . $video_id . ' width=' . $width . ' height=' . $height . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( $video_id, $shortcode_content );
		$this->assertStringContainsString( 'width="' . $width . '"', $shortcode_content );
		$this->assertStringContainsString( 'height="' . $height . '"', $shortcode_content );
	}

		/**
		 * @author mathildes
		 * @since 4.2.0
		 */
	public function test_shortcodes_dailymotion_params() {
		// only testing a subset of params
		$video_id = 'x8oma9';
		$content  = '[dailymotion id='
			. $video_id
			. ' autoplay=1 endscreen-enable=0 mute=1 sharing-enable=0 start=45 subtitles-default=en ui-highlight=ffcc33 ui-logo=0 ui-start-screen-info=0 ui-theme=dark]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( $video_id, $shortcode_content );
		$this->assertStringContainsString( 'autoplay=1', $shortcode_content );
		$this->assertStringContainsString( 'endscreen-enable=0', $shortcode_content );
		$this->assertStringContainsString( 'mute=1', $shortcode_content );
		$this->assertStringContainsString( 'sharing-enable=0', $shortcode_content );
		$this->assertStringContainsString( 'start=45', $shortcode_content );
		$this->assertStringContainsString( 'subtitles-default=en', $shortcode_content );
		$this->assertStringContainsString( 'ui-highlight=ffcc33', $shortcode_content );
		$this->assertStringContainsString( 'ui-logo=0', $shortcode_content );
		$this->assertStringContainsString( 'ui-start-screen-info=0', $shortcode_content );
		$this->assertStringContainsString( 'ui-theme=dark', $shortcode_content );
	}

	/**
	 * Gets the test data for test_shortcodes_dailymotion_amp().
	 *
	 * @return array The test data.
	 */
	public static function get_dailymotion_amp_data() {
		$id             = 26423151;
		$default_height = 471;

		return array(
			'no_attribute'          => array(
				'[dailymotion]',
				'<!--Dailymotion error: bad or missing ID-->',
			),
			'plain_id'              => array(
				'[dailymotion ' . $id . ']',
				'<amp-dailymotion data-videoid="' . $id . '" layout="responsive" width="' . self::CONTENT_WIDTH . '" height="' . $default_height . '"></amp-dailymotion>',
			),
			'id_value_as_attribute' => array(
				'[dailymotion id=' . $id . ']',
				'<amp-dailymotion data-videoid="' . $id . '" layout="responsive" width="' . self::CONTENT_WIDTH . '" height="' . $default_height . '"></amp-dailymotion>',
			),
			'dailymotion_value'     => array(
				'[dailymotion=' . $id . ']',
				'<amp-dailymotion data-videoid="' . $id . '" layout="responsive" width="' . self::CONTENT_WIDTH . '" height="' . $default_height . '"></amp-dailymotion>',
			),
			'width_in_attributes'   => array(
				'[dailymotion ' . $id . ' width=300]',
				'<amp-dailymotion data-videoid="' . $id . '" layout="responsive" width="300" height="235"></amp-dailymotion>',
			),
			'0_width_in_attributes' => array(
				'[dailymotion ' . $id . ' width=0]',
				'<amp-dailymotion data-videoid="' . $id . '" layout="responsive" width="' . self::CONTENT_WIDTH . '" height="' . $default_height . '"></amp-dailymotion>',
			),
		);
	}

	/**
	 * Test the AMP-compatible [dailymotion] shortcode on an AMP endpoint.
	 *
	 * @dataProvider get_dailymotion_amp_data
	 * @since 8.0.0
	 *
	 * @param string $shortcode_content The shortcode, like [dailymotion 1234].
	 * @param string $expected The expected return value of the function.
	 */
	#[DataProvider( 'get_dailymotion_amp_data' )]
	public function test_shortcodes_dailymotion_amp( $shortcode_content, $expected ) {
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			self::markTestSkipped( 'WordPress.com does not run the latest version of the AMP plugin yet.' );
			return; // @phan-suppress-current-line PhanPluginUnreachableCode
		}

		global $content_width;
		$content_width = self::CONTENT_WIDTH;

		add_filter( 'jetpack_is_amp_request', '__return_true' );
		$this->assertEquals( $expected, apply_shortcodes( $shortcode_content ) );
	}

	/**
	 * Test that the AMP [dailymotion] shortcode logic doesn't run on a non-AMP endpoint.
	 *
	 * @dataProvider get_dailymotion_amp_data
	 * @since 8.0.0
	 *
	 * @param string $shortcode_content The shortcode as entered in the editor.
	 * @param string $expected The expected return value of the function. Unused in this method.
	 */
	#[DataProvider( 'get_dailymotion_amp_data' )]
	// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- PHPUnit 12.2 requires methods with data providers to have an exact param count match
	public function test_shortcodes_dailymotion_non_amp( $shortcode_content, $expected ) {
		add_filter( 'jetpack_is_amp_request', '__return_false' );
		$this->assertStringNotContainsString( 'amp-dailymotion', apply_shortcodes( $shortcode_content ) );
	}

	/**
	 * Gets shortcodes with scalar and non-scalar arguments.
	 *
	 * @return array[] The test data.
	 */
	public static function get_dailymotion_arguments() {
		$player = 'src="https://www.dailymotion.com/embed/video/x8oma9';

		return array(
			'valid arguments'     => array( '[dailymotion id=x8oma9&ui-theme=dark&user=MyUser]', array( $player . '?ui-theme=dark"', '>MyUser</a>' ) ),
			'non-scalar id'       => array( '[dailymotion title=Title&id%5B%5D=x8oma9]', array( '<!--Dailymotion error: bad or missing ID-->' ) ),
			'non-scalar ui-theme' => array( '[dailymotion id=x8oma9&ui-theme%5B%5D=dark]', array( $player . '"' ) ),
			'non-scalar title'    => array( '[dailymotion id=x8oma9&video=x8oma9&title%5B%5D=Title]', array( $player . '"' ) ),
			'non-scalar user'     => array( '[dailymotion id=x8oma9&user%5B%5D=MyUser]', array( $player . '"' ) ),
		);
	}

	/**
	 * Test that the shortcode uses scalar arguments and ignores others.
	 *
	 * @dataProvider get_dailymotion_arguments
	 *
	 * @param string   $content  The shortcode.
	 * @param string[] $expected Strings the output contains.
	 */
	#[DataProvider( 'get_dailymotion_arguments' )]
	public function test_shortcodes_dailymotion_arguments( $content, $expected ) {
		add_filter( 'jetpack_is_amp_request', '__return_false' );
		$output = apply_shortcodes( $content );

		foreach ( $expected as $string ) {
			$this->assertStringContainsString( $string, $output );
		}
	}

	/**
	 * Gets channel embed codes with each kind of user part, and the expected result.
	 *
	 * @return array[] The test data.
	 */
	public static function get_channel_embeds() {
		$embed = '<iframe width="300px" src="//www.dailymotion.com/badge/user/%s"></iframe>';

		return array(
			'no type'   => array( sprintf( $embed, 'abc' ), "\n\n[dailymotion-channel user=abc type=badge]\n\n" ),
			'carousel'  => array( sprintf( $embed, 'abc?type=carousel' ), "\n\n[dailymotion-channel user=abc type=carousel]\n\n" ),
			'no user'   => array( sprintf( $embed, '?type=grid' ), sprintf( $embed, '?type=grid' ) ),
			'not a url' => array( sprintf( $embed, 'abc:99999' ), sprintf( $embed, 'abc:99999' ) ),
		);
	}

	/**
	 * Test channel embed codes with and without a type or a user.
	 *
	 * @dataProvider get_channel_embeds
	 *
	 * @param string $content  The content.
	 * @param string $expected The expected content.
	 */
	#[DataProvider( 'get_channel_embeds' )]
	public function test_channel_reversal_without_type_or_user( $content, $expected ) {
		$this->assertSame( $expected, dailymotion_channel_reversal( $content ) );
	}
}
