<?php

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/trait.http-request-cache.php';

class Jetpack_Shortcodes_Brightcove_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Automattic\Jetpack\Tests\HttpRequestCacheTrait;

	/**
	 * Verify that [brightcove] exists.
	 *
	 * @since  4.5.0
	 */
	public function test_shortcodes_brightcove_exists() {
		$this->assertTrue( shortcode_exists( 'brightcove' ) );
	}

	/**
	 * Verify that calling apply_shortcodes with the shortcode doesn't return the same content.
	 *
	 * @since 4.5.0
	 */
	public function test_shortcodes_brightcove() {
		$content = '[brightcove]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertNotEquals( $content, $shortcode_content );
		$this->assertEquals( '<!-- Missing Brightcove parameters -->', $shortcode_content );
	}

	/**
	 * Verify that rendering the shortcode returns a Brightcove player.
	 *
	 * @since 4.5.0
	 */
	public function test_shortcodes_brightcove_video_id() {
		$video_id   = '68143720001';
		$account_id = '57838016001';
		$content    = "[brightcove video_id='$video_id' account_id='$account_id']";

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( '<iframe src="//players.brightcove.net/' . $account_id . '/default_default/index.html?videoId=' . $video_id . '"', $shortcode_content );
	}

	/**
	 * Verify that player IDs are kept as they are in the player URL.
	 *
	 * @dataProvider get_player_urls
	 *
	 * @param string $attributes Shortcode attributes.
	 * @param string $url        Expected player URL, without the host.
	 */
	#[DataProvider( 'get_player_urls' )]
	public function test_shortcodes_brightcove_player_url( $attributes, $url ) {
		$this->assertSame(
			'<iframe src="//players.brightcove.net/' . $url . '" allowfullscreen webkitallowfullscreen mozallowfullscreen style="width: 640px; height: 360px;"></iframe>',
			apply_shortcodes( "[brightcove $attributes]" )
		);
	}

	/**
	 * Data provider for test_shortcodes_brightcove_player_url().
	 *
	 * @return array[]
	 */
	public static function get_player_urls() {
		return array(
			'reference ID and custom player' => array(
				'video_id="ref:my-video" account_id="123" player_id="Ab1_x-9" width="640" height="360"',
				'123/Ab1_x-9_default/index.html?videoId=ref:my-video',
			),
			'encoded reference ID'           => array(
				'video_id="ref%3Amy-video" account_id="123" width="640" height="360"',
				'123/default_default/index.html?videoId=ref%3Amy-video',
			),
			'older single attribute syntax'  => array(
				'video_id=ref%3Amy-video&account_id=123&width=640&height=360',
				'123/default_default/index.html?videoId=ref:my-video',
			),
			'encoded account and player IDs' => array(
				'video_id="1" account_id="12%3A3" player_id="Ab%3A1" width="640" height="360"',
				'12%3A3/Ab%3A1_default/index.html?videoId=1',
			),
		);
	}

	/**
	 * Verify which dimensions are added to the player's style.
	 *
	 * @dataProvider get_dimensions
	 *
	 * @param string $attributes Shortcode attributes for the dimensions.
	 * @param string $style      Expected style.
	 */
	#[DataProvider( 'get_dimensions' )]
	public function test_shortcodes_brightcove_dimensions( $attributes, $style ) {
		$this->assertStringContainsString(
			' style="' . $style . '"></iframe>',
			apply_shortcodes( "[brightcove video_id='1' account_id='123' $attributes]" )
		);
	}

	/**
	 * Data provider for test_shortcodes_brightcove_dimensions().
	 *
	 * @return array[]
	 */
	public static function get_dimensions() {
		return array(
			'decimal and zero'  => array( 'width="640.5" height="0"', 'width: 640.5px; height: 0px;' ),
			'defaults'          => array( '', '' ),
			'units'             => array( 'width="640px" height="50%"', '' ),
			'empty'             => array( 'width="" height="360"', 'height: 360px;' ),
			'more than a value' => array( 'width="640; color: red" height="360"', 'height: 360px;' ),
			'exponent and sign' => array( 'width="1e3" height="+5"', '' ),
			'padded'            => array( 'width=" 640" height="360 "', 'width: 640px; height: 360px;' ),
			'leading dot'       => array( 'width=".5" height="360"', 'width: .5px; height: 360px;' ),
		);
	}

	/**
	 * Verify that attribute values can't add markup to the player iframe.
	 *
	 * @dataProvider get_iframe_sources
	 *
	 * @param string $shortcode Shortcode to render.
	 * @param string $src       Expected iframe src.
	 */
	#[DataProvider( 'get_iframe_sources' )]
	public function test_shortcodes_brightcove_iframe_attributes( $shortcode, $src ) {
		$processor = new WP_HTML_Tag_Processor( apply_shortcodes( $shortcode ) );

		$this->assertTrue( $processor->next_tag( 'iframe' ) );
		$this->assertSame(
			array( 'src', 'allowfullscreen', 'webkitallowfullscreen', 'mozallowfullscreen', 'style' ),
			$processor->get_attribute_names_with_prefix( '' )
		);
		$this->assertSame( $src, $processor->get_attribute( 'src' ) );
		$this->assertFalse( $processor->next_tag() );
	}

	/**
	 * Data provider for test_shortcodes_brightcove_iframe_attributes().
	 *
	 * @return array[]
	 */
	public static function get_iframe_sources() {
		return array(
			'format directives'                    => array(
				'[brightcove account_id="%1$c%2$c" video_id="%s%1$s" width="34" height="360"]',
				'//players.brightcove.net/%1$c%2$c/default_default/index.html?videoId=%s%1$s',
			),
			'quote and brackets'                   => array(
				'[brightcove account_id=\'1"2\' player_id="a<b>c" video_id="x>y" width="640" height="360"]',
				'//players.brightcove.net/1"2/a<b>c_default/index.html?videoId=x>y',
			),
			'quote and brackets, single attribute' => array(
				'[brightcove video_id=a%22b%3Cc%3E&account_id=123]',
				'//players.brightcove.net/123/default_default/index.html?videoId=a"b<c>',
			),
			'array value, single attribute'        => array(
				'[brightcove account_id=123&video_id%5B%5D=x]',
				'//players.brightcove.net/123/default_default/index.html?videoId=',
			),
		);
	}

	/**
	 * Verify that the legacy player keeps its parameters and skips array values.
	 */
	public function test_shortcodes_brightcove_legacy_player() {
		$shortcode_content = apply_shortcodes( '[brightcove exp3=123&vid=456&w=486&h=412&pk%5B%5D=abc]' );

		$this->assertStringContainsString( '<param name="playerID" value="123" />', $shortcode_content );
		$this->assertStringContainsString( '<param name="@videoPlayer" value="456" />', $shortcode_content );
		$this->assertStringContainsString( '<param name="width" value="486" />', $shortcode_content );
		$this->assertStringContainsString( '<param name="playerKey" value="" />', $shortcode_content );
	}
}
