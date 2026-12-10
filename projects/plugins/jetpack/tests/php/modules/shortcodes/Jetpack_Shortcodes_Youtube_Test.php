<?php

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/trait.http-request-cache.php';

/**
 * @covers ::jetpack_shortcode_youtube_args
 * @covers ::jetpack_shortcode_youtube_dimensions
 * @covers ::wpcom_youtube_oembed_fetch_url
 * @covers ::jetpack_youtube_id
 * @covers ::jetpack_youtube_shortcode
 * @covers ::wpcom_youtube_get_regex
 * @covers ::jetpack_fix_youtube_shortcode_display_filter
 */
#[CoversFunction( 'jetpack_shortcode_youtube_args' )]
#[CoversFunction( 'jetpack_shortcode_youtube_dimensions' )]
#[CoversFunction( 'wpcom_youtube_oembed_fetch_url' )]
#[CoversFunction( 'jetpack_youtube_id' )]
#[CoversFunction( 'jetpack_youtube_shortcode' )]
#[CoversFunction( 'wpcom_youtube_get_regex' )]
#[CoversFunction( 'jetpack_fix_youtube_shortcode_display_filter' )]
class Jetpack_Shortcodes_Youtube_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Automattic\Jetpack\Tests\HttpRequestCacheTrait;

	/**
	 * Mock global $content_width value.
	 *
	 * @var int
	 */
	const CONTENT_WIDTH = 600;

	/**
	 * Tear down after each test.
	 *
	 * @inheritDoc
	 */
	public function tear_down() {
		unset( $GLOBALS['content_width'] );
		ini_restore( 'pcre.backtrack_limit' );
		parent::tear_down();
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_youtube_exists() {
		$this->assertTrue( shortcode_exists( 'youtube' ) );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_youtube() {
		$content = '[youtube]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertNotEquals( $content, $shortcode_content );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_youtube_url() {
		$youtube_id = 'JaNH56Vpg-A';
		$url        = 'http://www.youtube.com/watch?v=' . $youtube_id;
		$content    = '[youtube=' . $url . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( $youtube_id, $shortcode_content );
	}

	/**
	 * Tests options within a YouTube URL as parsed as expected iframe parameters.
	 *
	 * @author kraftbj
	 * @dataProvider get_youtube_id_options
	 * @since 9.9
	 *
	 * @param string $url The YouTube URL.
	 * @param string $expected The expected iframe parameter output.
	 */
	#[DataProvider( 'get_youtube_id_options' )]
	public function test_shortcodes_youtube_id_options( $url, $expected ) {
		$output = jetpack_youtube_id( $url );

		$this->assertStringContainsString( $expected, $output );
	}

	/**
	 * Data provider with various YouTube URLs with the expected iframe parameter.
	 */
	public static function get_youtube_id_options() {
		return array(
			't_as_seconds' => array(
				'https://youtu.be/o-IvKy3322k?t=10683',
				'start=10683',
			),
			't_as_mixed'   => array(
				'https://youtu.be/o-IvKy3322k?t=1m1s',
				'start=61',
			),
			'shorts_url'   => array(
				'https://youtube.com/shorts/VIDEO_ID',
				'VIDEO_ID',
			),
			'live_url'     => array(
				'https://www.youtube.com/live/VIDEO_ID',
				'VIDEO_ID',
			),
		);
	}

	/**
	 * @author robertbpugh
	 * @dataProvider get_youtube_regex_urls
	 * @since 16.4
	 *
	 * @param string $url      The URL to match.
	 * @param bool   $expected Whether the regex should match it.
	 */
	#[DataProvider( 'get_youtube_regex_urls' )]
	public function test_wpcom_youtube_get_regex_matches_url( $url, $expected ) {
		$this->assertSame( $expected, (bool) preg_match( wpcom_youtube_get_regex(), $url ) );
	}

	/**
	 * URLs the embed handler and the oEmbed fallback filter gate on.
	 *
	 * @return array
	 */
	public static function get_youtube_regex_urls() {
		return array(
			'watch_url'    => array( 'https://www.youtube.com/watch?v=VIDEO_ID', true ),
			'short_url'    => array( 'https://youtu.be/VIDEO_ID', true ),
			'v_url'        => array( 'https://www.youtube.com/v/VIDEO_ID', true ),
			'playlist_url' => array( 'https://www.youtube.com/playlist?list=LIST_ID', true ),
			'shorts_url'   => array( 'https://www.youtube.com/shorts/VIDEO_ID', false ),
			'live_url'     => array( 'https://www.youtube.com/live/VIDEO_ID?si=SHARE_ID', true ),
			'other_host'   => array( 'https://example.com/live/VIDEO_ID', false ),
		);
	}

	/**
	 * @author Toro_Unit
	 * @since 3.9
	 */
	public function test_shortcodes_youtube_replace_url_with_iframe_in_the_content() {
		global $post;

		$youtube_id = 'JaNH56Vpg-A';
		$url        = 'http://www.youtube.com/watch?v=' . $youtube_id;
		$post       = self::factory()->post->create_and_get( array( 'post_content' => "[youtube $url]" ) );

		setup_postdata( $post );
		ob_start();
		// This below is needed since Core inserts "loading=lazy" right after the iframe opener.
		add_filter( 'wp_lazy_loading_enabled', '__return_false' );
		the_content();
		remove_all_filters( 'wp_lazy_loading_enabled' );
		$actual = ob_get_clean();
		wp_reset_postdata();
		$this->assertStringContainsString( '<span class="embed-youtube"', $actual );
		$this->assertStringContainsString( '<iframe class="youtube-player"', $actual );
		$this->assertStringContainsString( "https://www.youtube.com/embed/$youtube_id", $actual );
	}

	/**
	 * A bare YouTube URL in post content should go through Jetpack's embed handler,
	 * and the iframe it outputs should have a title so screen readers can name it.
	 */
	public function test_shortcodes_youtube_bare_url_iframe_has_title() {
		global $post;

		$youtube_id = 'JaNH56Vpg-A';
		$post       = self::factory()->post->create_and_get( array( 'post_content' => "https://www.youtube.com/watch?v=$youtube_id" ) );

		// The bootstrap loads the shortcodes module after `init`, so the handler isn't registered yet.
		wpcom_youtube_embed_crazy_url_init();

		setup_postdata( $post );
		ob_start();
		add_filter( 'wp_lazy_loading_enabled', '__return_false' );
		the_content();
		remove_all_filters( 'wp_lazy_loading_enabled' );
		$actual = ob_get_clean();
		wp_reset_postdata();
		$this->assertStringContainsString( '<iframe class="youtube-player" title="YouTube video player"', $actual );
		$this->assertStringContainsString( "https://www.youtube.com/embed/$youtube_id", $actual );
	}

	/**
	 * Gets the test data for jetpack_shortcode_youtube_args().
	 *
	 * @return array[] The test data.
	 */
	public static function get_youtube_args_data() {
		return array(
			'empty_url'                        => array(
				array(),
				false,
			),
			'only_in_query'                    => array(
				array( 'query' => 'foo=baz&bar=example&even=more' ),
				array(
					'foo'  => 'baz',
					'bar'  => 'example',
					'even' => 'more',
				),
			),
			'only_in_fragment'                 => array(
				array( 'fragment' => 'example=shown&additional=here' ),
				false,
			),
			'in_query_and_fragment'            => array(
				array(
					'query'    => 'foo=baz&example=more',
					'fragment' => 'add=another&there=more',
				),
				array(
					'foo'     => 'baz',
					'example' => 'more',
					'add'     => 'another',
					'there'   => 'more',
				),
			),
			'query_and_fragment_have_same_key' => array(
				array(
					'query'    => 'foo=inquery',
					'fragment' => 'foo=infragment',
				),
				array( 'foo' => 'inquery' ),
			),
			'non_scalar_values'                => array(
				array(
					'query'    => 'foo=baz&list[]=one&nested[a][b]=two',
					'fragment' => 'add=another&there[]=more',
				),
				array(
					'foo' => 'baz',
					'add' => 'another',
				),
			),
			'only_non_scalar_values'           => array(
				array( 'query' => 'foo[]=baz' ),
				array(),
			),
		);
	}

	/**
	 * Test jetpack_shortcode_youtube_args.
	 *
	 * @dataProvider get_youtube_args_data
	 * @param array      $url The parsed URL in which to look for query args.
	 * @param array|bool $expected The expected return value of the tested function.
	 */
	#[DataProvider( 'get_youtube_args_data' )]
	public function test_jetpack_shortcode_youtube_args( $url, $expected ) {
		$this->assertEquals( $expected, jetpack_shortcode_youtube_args( $url ) );
	}

	/**
	 * Gets the test data for jetpack_youtube_id().
	 *
	 * @return array[] The test data.
	 */
	public static function get_amp_youtube_data() {
		$height                   = 360;
		$width                    = 640;
		$GLOBALS['content_width'] = $width;

		return array(
			'no_url'                  => array(
				'',
				'<!--YouTube Error: bad URL entered-->',
				'<!--YouTube Error: bad URL entered-->',
			),
			'valid_url'               => array(
				'https://www.youtube.com/watch?v=SVRiktFlWxI',
				'<span class="embed-youtube" style="text-align:center; display: block;"><amp-youtube data-videoid="SVRiktFlWxI" data-param-rel="1" data-param-showsearch="0" data-param-showinfo="1" data-param-iv_load_policy="1" data-param-fs="1" data-param-hl="en-US" data-param-autohide="2" data-param-wmode="transparent" width="' . $width . '" height="' . $height . '" layout="responsive"><a href="https://www.youtube.com/watch?v=SVRiktFlWxI" placeholder><amp-img src="https://i.ytimg.com/vi/SVRiktFlWxI/hqdefault.jpg" alt="YouTube Poster" layout="fill" object-fit="cover"><noscript><img src="https://i.ytimg.com/vi/SVRiktFlWxI/hqdefault.jpg" loading="lazy" decoding="async" alt="YouTube Poster"></noscript></amp-img></a></amp-youtube></span>',
				'<span class="embed-youtube" style="text-align:center; display: block;"><iframe class="youtube-player" title="YouTube video player" width="640" height="360" src="https://www.youtube.com/embed/SVRiktFlWxI?version=3&#038;rel=1&#038;showsearch=0&#038;showinfo=1&#038;iv_load_policy=1&#038;fs=1&#038;hl=en-US&#038;autohide=2&#038;wmode=transparent" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation allow-popups-to-escape-sandbox"></iframe></span>',
			),
			'short_youtube_url'       => array(
				'https://youtu.be/gS6_xOABTWo',
				'<span class="embed-youtube" style="text-align:center; display: block;"><amp-youtube data-videoid="gS6_xOABTWo" data-param-rel="1" data-param-showsearch="0" data-param-showinfo="1" data-param-iv_load_policy="1" data-param-fs="1" data-param-hl="en-US" data-param-autohide="2" data-param-wmode="transparent" width="' . $width . '" height="' . $height . '" layout="responsive"><a href="https://www.youtube.com/watch?v=gS6_xOABTWo" placeholder><amp-img src="https://i.ytimg.com/vi/gS6_xOABTWo/hqdefault.jpg" alt="YouTube Poster" layout="fill" object-fit="cover"><noscript><img src="https://i.ytimg.com/vi/gS6_xOABTWo/hqdefault.jpg" loading="lazy" decoding="async" alt="YouTube Poster"></noscript></amp-img></a></amp-youtube></span>',
				'<span class="embed-youtube" style="text-align:center; display: block;"><iframe class="youtube-player" title="YouTube video player" width="640" height="360" src="https://www.youtube.com/embed/gS6_xOABTWo?version=3&#038;rel=1&#038;showsearch=0&#038;showinfo=1&#038;iv_load_policy=1&#038;fs=1&#038;hl=en-US&#038;autohide=2&#038;wmode=transparent" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation allow-popups-to-escape-sandbox"></iframe></span>',
			),
			'url_without_id'          => array(
				'https://youtube.com',
				'<!--YouTube Error: bad URL entered-->',
				'<!--YouTube Error: bad URL entered-->',
			),
			'videoseries_url'         => array(
				'https://www.youtube.com/videoseries?list=PL56C3506BBE979C1B',
				'<span class="embed-youtube" style="text-align:center; display: block;"><iframe class="youtube-player" title="YouTube video player" width="640" height="360" layout="responsive" src="https://www.youtube.com/embed?version=3&#038;rel=1&#038;showsearch=0&#038;showinfo=1&#038;iv_load_policy=1&#038;fs=1&#038;hl=en-US&#038;autohide=2&#038;wmode=transparent&#038;listType=playlist&#038;list=PL56C3506BBE979C1B" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation allow-popups-to-escape-sandbox"></iframe></span>',
				'<span class="embed-youtube" style="text-align:center; display: block;"><iframe class="youtube-player" title="YouTube video player" width="640" height="360" src="https://www.youtube.com/embed?version=3&#038;rel=1&#038;showsearch=0&#038;showinfo=1&#038;iv_load_policy=1&#038;fs=1&#038;hl=en-US&#038;autohide=2&#038;wmode=transparent&#038;listType=playlist&#038;list=PL56C3506BBE979C1B" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation allow-popups-to-escape-sandbox"></iframe></span>',
			),
			'with_v_query_param'      => array(
				'https://www.youtube.com/watch?v=WVbQ-oro7FQ',
				'<span class="embed-youtube" style="text-align:center; display: block;"><amp-youtube data-videoid="WVbQ-oro7FQ" data-param-rel="1" data-param-showsearch="0" data-param-showinfo="1" data-param-iv_load_policy="1" data-param-fs="1" data-param-hl="en-US" data-param-autohide="2" data-param-wmode="transparent" width="' . $width . '" height="' . $height . '" layout="responsive"><a href="https://www.youtube.com/watch?v=WVbQ-oro7FQ" placeholder><amp-img src="https://i.ytimg.com/vi/WVbQ-oro7FQ/hqdefault.jpg" alt="YouTube Poster" layout="fill" object-fit="cover"><noscript><img src="https://i.ytimg.com/vi/WVbQ-oro7FQ/hqdefault.jpg" loading="lazy" decoding="async" alt="YouTube Poster"></noscript></amp-img></a></amp-youtube></span>',
				'<span class="embed-youtube" style="text-align:center; display: block;"><iframe class="youtube-player" title="YouTube video player" width="640" height="360" src="https://www.youtube.com/embed/WVbQ-oro7FQ?version=3&#038;rel=1&#038;showsearch=0&#038;showinfo=1&#038;iv_load_policy=1&#038;fs=1&#038;hl=en-US&#038;autohide=2&#038;wmode=transparent" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation allow-popups-to-escape-sandbox"></iframe></span>',
			),
			'only_width_in_url'       => array(
				'youtube="https://www.youtube.com/watch?v=SVRiktFlWxI&w=850"',
				'<span class="embed-youtube" style="text-align:center; display: block;"><amp-youtube data-videoid="SVRiktFlWxI" data-param-rel="1" data-param-showsearch="0" data-param-showinfo="1" data-param-iv_load_policy="1" data-param-fs="1" data-param-hl="en-US" data-param-autohide="2" data-param-wmode="transparent" width="850" height="479" layout="responsive"><a href="https://www.youtube.com/watch?v=SVRiktFlWxI" placeholder><amp-img src="https://i.ytimg.com/vi/SVRiktFlWxI/hqdefault.jpg" alt="YouTube Poster" layout="fill" object-fit="cover"><noscript><img src="https://i.ytimg.com/vi/SVRiktFlWxI/hqdefault.jpg" loading="lazy" decoding="async" alt="YouTube Poster"></noscript></amp-img></a></amp-youtube></span>',
				'<span class="embed-youtube" style="text-align:center; display: block;"><iframe class="youtube-player" title="YouTube video player" width="850" height="479" src="https://www.youtube.com/embed/SVRiktFlWxI?version=3&#038;rel=1&#038;showsearch=0&#038;showinfo=1&#038;iv_load_policy=1&#038;fs=1&#038;hl=en-US&#038;autohide=2&#038;wmode=transparent" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation allow-popups-to-escape-sandbox"></iframe></span>',
			),
			'only_height_in_url'      => array(
				'youtube="https://www.youtube.com/watch?v=SVRiktFlWxI&h=550"',
				'<span class="embed-youtube" style="text-align:center; display: block;"><amp-youtube data-videoid="SVRiktFlWxI" data-param-rel="1" data-param-showsearch="0" data-param-showinfo="1" data-param-iv_load_policy="1" data-param-fs="1" data-param-hl="en-US" data-param-autohide="2" data-param-wmode="transparent" width="' . $width . '" height="550" layout="responsive"><a href="https://www.youtube.com/watch?v=SVRiktFlWxI" placeholder><amp-img src="https://i.ytimg.com/vi/SVRiktFlWxI/hqdefault.jpg" alt="YouTube Poster" layout="fill" object-fit="cover"><noscript><img src="https://i.ytimg.com/vi/SVRiktFlWxI/hqdefault.jpg" loading="lazy" decoding="async" alt="YouTube Poster"></noscript></amp-img></a></amp-youtube></span>',
				'<span class="embed-youtube" style="text-align:center; display: block;"><iframe class="youtube-player" title="YouTube video player" width="640" height="550" src="https://www.youtube.com/embed/SVRiktFlWxI?version=3&#038;rel=1&#038;showsearch=0&#038;showinfo=1&#038;iv_load_policy=1&#038;fs=1&#038;hl=en-US&#038;autohide=2&#038;wmode=transparent" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation allow-popups-to-escape-sandbox"></iframe></span>',
			),
			'width_and_height_in_url' => array(
				'youtube="https://www.youtube.com/watch?v=SVRiktFlWxI&w=600&h=400"',
				'<span class="embed-youtube" style="text-align:center; display: block;"><amp-youtube data-videoid="SVRiktFlWxI" data-param-rel="1" data-param-showsearch="0" data-param-showinfo="1" data-param-iv_load_policy="1" data-param-fs="1" data-param-hl="en-US" data-param-autohide="2" data-param-wmode="transparent" width="600" height="400" layout="responsive"><a href="https://www.youtube.com/watch?v=SVRiktFlWxI" placeholder><amp-img src="https://i.ytimg.com/vi/SVRiktFlWxI/hqdefault.jpg" alt="YouTube Poster" layout="fill" object-fit="cover"><noscript><img src="https://i.ytimg.com/vi/SVRiktFlWxI/hqdefault.jpg" loading="lazy" decoding="async" alt="YouTube Poster"></noscript></amp-img></a></amp-youtube></span>',
				'<span class="embed-youtube" style="text-align:center; display: block;"><iframe class="youtube-player" title="YouTube video player" width="600" height="400" src="https://www.youtube.com/embed/SVRiktFlWxI?version=3&#038;rel=1&#038;showsearch=0&#038;showinfo=1&#038;iv_load_policy=1&#038;fs=1&#038;hl=en-US&#038;autohide=2&#038;wmode=transparent" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation allow-popups-to-escape-sandbox"></iframe></span>',
			),
		);
	}

	/**
	 * Test jetpack_youtube_id().
	 *
	 * @dataProvider get_amp_youtube_data
	 * @param string $url             The shortcode URL.
	 * @param string $expected_amp    The expected shortcode returned from the function on AMP pages.
	 * @param string $expected_nonamp The expected shortcode returned from the function on non-AMP pages.
	 */
	#[DataProvider( 'get_amp_youtube_data' )]
	public function test_youtube_id( $url, $expected_amp, $expected_nonamp ) {
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			self::markTestSkipped( 'WordPress.com does not run the latest version of the AMP plugin yet.' );
			return; // @phan-suppress-current-line PhanPluginUnreachableCode
		}

		add_filter( 'jetpack_is_amp_request', '__return_true' );
		$this->assertEquals( $expected_amp, jetpack_youtube_id( $url ) );

		remove_filter( 'jetpack_is_amp_request', '__return_true' );
		$this->assertEquals( $expected_nonamp, jetpack_youtube_id( $url ) );
	}

	/**
	 * Gets the test data for get_amp_youtube_shortcode_data().
	 *
	 * @return array[] The test data.
	 */
	public static function get_amp_youtube_shortcode_data() {
		return array(
			'empty_argument'  => array(
				array(),
				array( self::CONTENT_WIDTH, 338 ),
			),
			'only_w_present'  => array(
				array( 'w' => 500 ),
				array( 500, 282 ),
			),
			'only_h_present'  => array(
				array( 'h' => 600 ),
				array( self::CONTENT_WIDTH, 600 ),
			),
			'w_and_h_present' => array(
				array(
					'w' => 500,
					'h' => 400,
				),
				array( 500, 400 ),
			),
		);
	}

	/**
	 * Test jetpack_youtube_id().
	 *
	 * @dataProvider get_amp_youtube_shortcode_data
	 * @param array  $query_args The query args to pass to the function.
	 * @param string $expected The expected return value.
	 */
	#[DataProvider( 'get_amp_youtube_shortcode_data' )]
	public function test_jetpack_shortcode_youtube_dimensions( $query_args, $expected ) {
		$GLOBALS['content_width'] = self::CONTENT_WIDTH;
		$this->assertEquals( $expected, jetpack_shortcode_youtube_dimensions( $query_args ) );
	}

	/**
	 * List of variation of YouTube embed URLs.
	 */
	public static function get_youtube_urls() {
		return array(
			'valid_url'                          => array(
				'https://www.youtube.com/watch?v=SVRiktFlWxI',
				'https://www.youtube.com/watch?v=SVRiktFlWxI',
			),
			'short_youtube_url'                  => array(
				'https://youtu.be/gS6_xOABTWo',
				'https://youtu.be/gS6_xOABTWo',
			),
			'video_id_ending_with_question_mark' => array(
				'https://www.youtube.com/watch?v=WVbQ-oro7FQ?',
				'https://www.youtube.com/watch?v=WVbQ-oro7FQ',
			),
		);
	}

	/**
	 * Test different oEmbed URLs and their output.
	 *
	 * @dataProvider get_youtube_urls
	 *
	 * @param string $original The original YouTube provider URL.
	 * @param string $expected The final YouTube provider URL after wpcom_youtube_oembed_fetch_url.
	 */
	#[DataProvider( 'get_youtube_urls' )]
	public function test_youtube_oembed_fetch_url( $original, $expected ) {
		$provider_url = apply_filters(
			'oembed_fetch_url',
			'https://www.youtube.com/oembed?url=' . rawurlencode( $original ),
			$original,
			''
		);

		$this->assertEquals(
			$provider_url,
			'https://www.youtube.com/oembed?url=' . rawurlencode( $expected )
		);
	}

	/**
	 * Gets YouTube URLs with scalar and non-scalar query args.
	 *
	 * @return array[] The test data.
	 */
	public static function get_youtube_query_arg_urls() {
		$video = 'https://www.youtube.com/watch?v=SVRiktFlWxI';

		return array(
			'valid wmode and theme' => array( $video . '&wmode=Opaque&theme=light', array( '/embed/SVRiktFlWxI?', 'wmode=Opaque', 'theme=light' ) ),
			'non-scalar wmode'      => array( $video . '&wmode[]=opaque', array( '/embed/SVRiktFlWxI?', 'wmode=transparent' ) ),
			'encoded brackets'      => array( $video . '&wmode%5B%5D=opaque', array( '/embed/SVRiktFlWxI?', 'wmode=transparent' ) ),
			'non-scalar theme'      => array( $video . '&theme[]=light', array( '/embed/SVRiktFlWxI?' ), array( 'theme' ) ),
			'non-scalar in hash'    => array( $video . '#wmode[]=opaque', array( '/embed/SVRiktFlWxI?', 'wmode=transparent' ) ),
			'non-scalar list'       => array( $video . '&list[]=PL56C3506BBE979C1B', array( '/embed/SVRiktFlWxI?' ), array( 'listType' ) ),
			'non-scalar v and list' => array( 'https://www.youtube.com/watch?v[]=SVRiktFlWxI&list=PL56C3506BBE979C1B', array( 'youtube.com/embed?', 'list=PL56C3506BBE979C1B' ) ),
			'only non-scalar v'     => array( 'https://www.youtube.com/watch?v[]=SVRiktFlWxI', array( '<!--YouTube Error: bad URL entered-->' ), array( '<iframe' ) ),
			'no usable id'          => array( 'https://www.youtube.com/watch?v[]=SVRiktFlWxI&rel=0', array( '<!--YouTube Error: bad URL entered-->' ), array( '<iframe' ) ),
		);
	}

	/**
	 * Test that jetpack_youtube_id() uses scalar query args and ignores others.
	 *
	 * @dataProvider get_youtube_query_arg_urls
	 *
	 * @param string   $url      The YouTube URL.
	 * @param string[] $expected Strings the output contains.
	 * @param string[] $missing  Strings the output doesn't contain.
	 */
	#[DataProvider( 'get_youtube_query_arg_urls' )]
	public function test_youtube_id_query_args( $url, $expected, $missing = array() ) {
		$output = jetpack_youtube_id( $url );

		foreach ( $expected as $string ) {
			$this->assertStringContainsString( $string, $output );
		}
		foreach ( $missing as $string ) {
			$this->assertStringNotContainsString( $string, $output );
		}
	}

	/**
	 * Gets content with [youtube=] shortcodes, and the expected result.
	 *
	 * @return array[] The test data.
	 */
	public static function get_youtube_equals_shortcodes() {
		return array(
			'one'                     => array( '[youtube=https://youtu.be/abc]', '[youtube https://youtu.be/abc]' ),
			'two'                     => array( 'a [youtube=x] b [youtube=y]', 'a [youtube x] b [youtube y]' ),
			'unclosed one before'     => array( '[youtube=a [youtube=b]', '[youtube a [youtube=b]' ),
			'no bracket on that line' => array( "[youtube=a\n[youtube=b]", "[youtube=a\n[youtube b]" ),
		);
	}

	/**
	 * Test that [youtube=] shortcodes get a space instead of the equals sign.
	 *
	 * @dataProvider get_youtube_equals_shortcodes
	 *
	 * @param string $content  The content.
	 * @param string $expected The expected content.
	 */
	#[DataProvider( 'get_youtube_equals_shortcodes' )]
	public function test_fix_youtube_shortcode_display_filter( $content, $expected ) {
		$this->assertSame( $expected, jetpack_fix_youtube_shortcode_display_filter( $content ) );
	}

	/**
	 * Test that a long run of unclosed [youtube= is scanned once, so a low backtrack limit isn't reached.
	 */
	public function test_fix_youtube_shortcode_display_filter_long_unclosed_run() {
		ini_set( 'pcre.backtrack_limit', '1000' );
		$content = str_repeat( '[youtube=', 2000 ) . "\n]";

		$this->assertSame( $content, jetpack_fix_youtube_shortcode_display_filter( $content ) );
		$this->assertSame( PREG_NO_ERROR, preg_last_error() );
	}

	/**
	 * Test that the content is kept when the pattern fails.
	 */
	public function test_fix_youtube_shortcode_display_filter_keeps_content_on_pcre_error() {
		ini_set( 'pcre.backtrack_limit', '1' );

		$this->assertSame( '[youtube=a]', jetpack_fix_youtube_shortcode_display_filter( '[youtube=a]' ) );
	}
}
