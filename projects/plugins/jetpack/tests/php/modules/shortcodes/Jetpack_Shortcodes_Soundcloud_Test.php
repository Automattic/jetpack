<?php

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/trait.http-request-cache.php';

/**
 * @covers ::soundcloud_shortcode
 * @covers ::soundcloud_get_option
 * @covers ::soundcloud_url_has_tracklist
 * @covers ::jetpack_soundcloud_embed_reversal
 */
#[CoversFunction( 'jetpack_soundcloud_embed_reversal' )]
#[CoversFunction( 'soundcloud_get_option' )]
#[CoversFunction( 'soundcloud_shortcode' )]
#[CoversFunction( 'soundcloud_url_has_tracklist' )]
class Jetpack_Shortcodes_Soundcloud_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Automattic\Jetpack\Tests\HttpRequestCacheTrait;

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_soundcloud_exists() {
		$this->assertTrue( shortcode_exists( 'soundcloud' ) );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_soundcloud() {
		$content = '[soundcloud]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertNotEquals( $content, $shortcode_content );
	}

	public function test_shortcodes_soundcloud_html() {
		$content = '[soundcloud url="https://api.soundcloud.com/tracks/156661852" params="auto_play=false&amp;hide_related=false&amp;visual=true" width="100%" height="450" iframe="true" /]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( '<iframe width="100%" height="450"', $shortcode_content );
		$this->assertStringContainsString( 'w.soundcloud.com/player/?url=https%3A%2F%2Fapi.soundcloud.com%2Ftracks%2F156661852&#038;auto_play=false&#038;hide_related=false&#038;visual=true', $shortcode_content );
	}

	public function test_shortcodes_implicit_non_visual() {
		$content = '[soundcloud url="https://api.soundcloud.com/tracks/156661852" params="auto_play=false&amp;hide_related=false" width="100%" height="450" iframe="true" /]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( '<iframe width="100%" height="450"', $shortcode_content );
		$this->assertStringContainsString( 'w.soundcloud.com/player/?url=https%3A%2F%2Fapi.soundcloud.com%2Ftracks%2F156661852&#038;auto_play=false&#038;hide_related=false', $shortcode_content );
	}

	public function test_shortcodes_explicit_non_visual() {
		$content = '[soundcloud url="https://api.soundcloud.com/tracks/156661852" params="auto_play=false&amp;hide_related=false&amp;visual=false" width="100%" height="450" iframe="true" /]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( '<iframe width="100%" height="450"', $shortcode_content );
		$this->assertStringContainsString( 'w.soundcloud.com/player/?url=https%3A%2F%2Fapi.soundcloud.com%2Ftracks%2F156661852&#038;auto_play=false&#038;hide_related=false', $shortcode_content );
	}

	/**
	 * Test single tracks with no height specified.
	 *
	 * @since 7.4.0
	 */
	public function tests_shortcodes_soundcloud_single_track_no_height() {
		$content = '[soundcloud url="https://soundcloud.com/closetorgan/paul-is-dead"]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( '<iframe width="100%" height="166"', $shortcode_content );
		$this->assertStringContainsString( 'w.soundcloud.com/player/?url=https%3A%2F%2Fsoundcloud.com%2Fclosetorgan%2Fpaul-is-dead&#038;width=false&#038;height=false&#038;auto_play=false&#038;hide_related=false&#038;visual=false&#038;show_comments=false&#038;color=false&#038;show_user=false&#038;show_reposts=false', $shortcode_content );
	}

	/**
	 * Tests albums with no height specified.
	 *
	 * @since 7.4.0
	 */
	public function tests_shortcodes_soundcloud_album_no_height() {
		$content = '[soundcloud url="https://soundcloud.com/closetorgan/sets/smells-like-lynx-africa-private"]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( '<iframe width="100%" height="450"', $shortcode_content );
		$this->assertStringContainsString( 'w.soundcloud.com/player/?url=https%3A%2F%2Fsoundcloud.com%2Fclosetorgan%2Fsets%2Fsmells-like-lynx-africa-private&#038;width=false&#038;height=false&#038;auto_play=false&#038;hide_related=false&#038;visual=false&#038;show_comments=false&#038;color=false&#038;show_user=false&#038;show_reposts=false', $shortcode_content );
	}

	/**
	 * Tests albums with a custom color.
	 *
	 * @since 7.4.0
	 */
	public function tests_shortcodes_soundcloud_album_custom_color() {
		$content = '[soundcloud url="https://soundcloud.com/closetorgan/sets/smells-like-lynx-africa-private" color="00cc11"]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( '<iframe width="100%" height="450"', $shortcode_content );
		$this->assertStringContainsString( 'w.soundcloud.com/player/?url=https%3A%2F%2Fsoundcloud.com%2Fclosetorgan%2Fsets%2Fsmells-like-lynx-africa-private&#038;width=false&#038;height=false&#038;auto_play=false&#038;hide_related=false&#038;visual=false&#038;show_comments=false&#038;show_user=false&#038;show_reposts=false&#038;color=00cc11', $shortcode_content );
	}

	/**
	 * Shortcode reversals.
	 */
	public function test_shortcodes_soundcloud_reversal_player() {
		$content = '<iframe width="100%" height="450" scrolling="no" frameborder="no" src="https://w.soundcloud.com/player/?url=https%3A//api.soundcloud.com/playlists/4142297&amp;auto_play=false&amp;hide_related=false&amp;show_comments=true&amp;show_user=true&amp;show_reposts=false&amp;visual=true"></iframe>';

		$shortcode_content = jetpack_soundcloud_embed_reversal( $content );
		$shortcode_content = str_replace( "\n", '', $shortcode_content );

		$this->assertEquals( '[soundcloud url="https://api.soundcloud.com/playlists/4142297" params="auto_play=false&amp;hide_related=false&amp;show_comments=true&amp;show_user=true&amp;show_reposts=false&amp;visual=true" width="100%" height="450" iframe="true" /]', $shortcode_content );
	}

	public function test_shortcodes_soundcloud_reversal_embed() {
		// Hook onto the filter explicitly, as it's not loaded in the front-end.
		add_filter( 'pre_kses', 'jetpack_soundcloud_embed_reversal' );
		add_filter( 'pre_kses', array( 'Filter_Embedded_HTML_Objects', 'filter' ), 11 );
		add_filter( 'pre_kses', array( 'Filter_Embedded_HTML_Objects', 'maybe_create_links' ), 100 ); // See WPCom_Embed_Stats::init().

		$content = '<object height="81" width="100%">
				<param name="movie" value="https://player.soundcloud.com/player.swf?url=http://api.soundcloud.com/tracks/70198773" />
				<param name="allowscriptaccess" value="always" />
				<embed allowscriptaccess="always" height="81" src="https://player.soundcloud.com/player.swf?url=http://api.soundcloud.com/tracks/70198773" type="application/x-shockwave-flash" width="100%"></embed>
			</object>';

		$shortcode_content = wp_kses_post( $content );

		$this->assertEquals( '<a href="https://player.soundcloud.com/player.swf?url=http://api.soundcloud.com/tracks/70198773">https://player.soundcloud.com/player.swf?url=http://api.soundcloud.com/tracks/70198773</a>', $shortcode_content );

		remove_filter( 'pre_kses', 'jetpack_soundcloud_embed_reversal' );
		remove_filter( 'pre_kses', array( 'Filter_Embedded_HTML_Objects', 'filter' ), 11 );
		remove_filter( 'pre_kses', array( 'Filter_Embedded_HTML_Objects', 'maybe_create_links' ), 100 ); // See WPCom_Embed_Stats::init().
	}

	/**
	 * Tests the shortcode output on an AMP endpoint.
	 *
	 * @since 8.0.0
	 */
	public function tests_shortcodes_soundcloud_amp() {
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			self::markTestSkipped( 'WordPress.com does not run the latest version of the AMP plugin yet.' );
			return; // @phan-suppress-current-line PhanPluginUnreachableCode
		}

		// Simulate the oEmbed filter in the AMP plugin that should run on calling $wp_embed->shortcode().
		$oembed_markup = '<amp-soundcloud></amp-soundcloud>';
		add_filter(
			'embed_oembed_html',
			static function ( $cache ) use ( $oembed_markup ) {
				unset( $cache );
				return $oembed_markup;
			}
		);

		$content_with_url       = '[soundcloud url="https://soundcloud.com/necmusic/mozart-concerto-for-piano-no-2"]';
		$content_with_empty_url = '[soundcloud url=""]';

		// If the URL is empty, the AMP logic should not run.
		$this->assertStringNotContainsString( $oembed_markup, apply_shortcodes( $content_with_empty_url ) );

		// This is still not an AMP endpoint, so the AMP logic should not run.
		$this->assertStringNotContainsString( $oembed_markup, apply_shortcodes( $content_with_url ) );

		// Now that this is an AMP endpoint with a URL value, the AMP logic should run.
		add_filter( 'jetpack_is_amp_request', '__return_true' );
		$this->assertEquals( $oembed_markup, apply_shortcodes( $content_with_url ) );
	}

	/**
	 * Gets values for the params attribute, and part of the player each one should produce.
	 *
	 * @return array[] The test data.
	 */
	public static function get_soundcloud_params() {
		return array(
			'valid params'          => array( 'width=300&amp;height=200&amp;color=00cc11', '<iframe width="300" height="200"', 'color=00cc11' ),
			'non-scalar width'      => array( 'width%5B%5D=300', '<iframe width="400" height="350"', 'tracks%2F156661852' ),
			'non-scalar height'     => array( 'height%5B%5D=200', '<iframe width="400" height="350"', 'tracks%2F156661852' ),
			'entities for brackets' => array( 'height&#91;&#93;=200', '<iframe width="400" height="350"', 'tracks%2F156661852' ),
			'non-scalar url'        => array( 'url%5B%5D=example', '<iframe width="400" height="350"', 'tracks%2F156661852' ),
			'non-scalar color'      => array( 'color%5B%5D=00cc11', '<iframe width="400" height="350"', 'tracks%2F156661852' ),
		);
	}

	/**
	 * Test that the shortcode uses scalar params and ignores others.
	 *
	 * @dataProvider get_soundcloud_params
	 *
	 * @param string $params The params attribute.
	 * @param string $iframe The expected start of the iframe.
	 * @param string $src    A string the player URL contains.
	 */
	#[DataProvider( 'get_soundcloud_params' )]
	public function test_shortcodes_soundcloud_params( $params, $iframe, $src ) {
		$output = apply_shortcodes( '[soundcloud url="https://api.soundcloud.com/tracks/156661852" params="' . $params . '" width="400" height="350"]' );

		$this->assertStringStartsWith( $iframe, $output );
		$this->assertStringContainsString( $src, $output );
	}

	/**
	 * Gets SoundCloud player URLs and the content they're converted to.
	 *
	 * @return array[] The test data.
	 */
	public static function get_soundcloud_player_urls() {
		$player = 'https://w.soundcloud.com/player/';
		$track  = 'url=https%3A//api.soundcloud.com/tracks/150745932';

		return array(
			'valid url'           => array( $player . '?' . $track . '&amp;visual=true', '[soundcloud url="https://api.soundcloud.com/tracks/150745932" params="visual=true" width="100%" iframe="true" /]' ),
			'non-scalar argument' => array( $player . '?' . $track . '&amp;visual=true&amp;color[]=1', '[soundcloud url="https://api.soundcloud.com/tracks/150745932" params="visual=true" width="100%" iframe="true" /]' ),
			'non-scalar url'      => array( $player . '?url[]=example', '<iframe src="' . $player . '?url[]=example"></iframe>' ),
			'no url'              => array( $player . '?visual=true', '<iframe src="' . $player . '?visual=true"></iframe>' ),
		);
	}

	/**
	 * Test that embed reversal uses scalar arguments and ignores others.
	 *
	 * @dataProvider get_soundcloud_player_urls
	 *
	 * @param string $src      The iframe source.
	 * @param string $expected The expected content.
	 */
	#[DataProvider( 'get_soundcloud_player_urls' )]
	public function test_soundcloud_embed_reversal_arguments( $src, $expected ) {
		$this->assertSame( $expected, trim( jetpack_soundcloud_embed_reversal( '<iframe src="' . $src . '"></iframe>' ) ) );
	}

	/**
	 * Test that embed reversal handles encoded markup with valid and non-scalar URLs.
	 */
	public function test_soundcloud_embed_reversal_encoded_markup() {
		$player  = '&lt;iframe src="https://w.soundcloud.com/player/?%s"&gt;&lt;/iframe&gt;';
		$valid   = sprintf( $player, 'url=https%3A//api.soundcloud.com/tracks/150745932&amp;visual=true' );
		$ignored = sprintf( $player, 'url[]=example' );

		$this->assertSame( '[soundcloud url="https://api.soundcloud.com/tracks/150745932" params="visual=true" width="100%" iframe="true" /]', trim( jetpack_soundcloud_embed_reversal( $valid ) ) );
		$this->assertSame( $ignored, jetpack_soundcloud_embed_reversal( $ignored ) );
	}
}
