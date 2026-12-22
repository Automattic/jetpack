<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- The script tags are sample embed codes.

/**
 * @covers ::jetpack_replace_embed_code
 * @covers ::jetpack_youtube_embed_to_short_code
 * @covers ::jetpack_facebook_embed_reversal
 * @covers ::jetpack_instagram_embed_reversal
 * @covers ::jetpack_soundcloud_embed_reversal
 * @covers ::dailymotion_embed_to_shortcode
 * @covers ::dailymotion_channel_reversal
 * @covers ::jetpack_dailymotion_embed_reversal
 * @covers \CrowdsignalShortcode
 * @covers \MailChimp_Subscriber_Popup
 */
#[CoversFunction( 'jetpack_replace_embed_code' )]
#[CoversFunction( 'jetpack_youtube_embed_to_short_code' )]
#[CoversFunction( 'jetpack_facebook_embed_reversal' )]
#[CoversFunction( 'jetpack_instagram_embed_reversal' )]
#[CoversFunction( 'jetpack_soundcloud_embed_reversal' )]
#[CoversFunction( 'dailymotion_embed_to_shortcode' )]
#[CoversFunction( 'dailymotion_channel_reversal' )]
#[CoversFunction( 'jetpack_dailymotion_embed_reversal' )]
#[CoversClass( CrowdsignalShortcode::class )]
#[CoversClass( MailChimp_Subscriber_Popup::class )]
class Jetpack_Shortcodes_Embed_Code_Conversion_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Mailchimp embed code, with placeholders for the config and the JSON values.
	 *
	 * @var string
	 */
	const MAILCHIMP = '<script type="text/javascript" src="//downloads.mailchimp.com/js/signup-forms/popup/unique-methods/embed.js" data-dojo-config="%s"></script><script type="text/javascript">window.dojoRequire(["mojo/signup-forms/Loader"], function(L) { L.start({%s}) })</script>';

	/**
	 * Runs the Crowdsignal converter without registering its hooks again.
	 *
	 * @param string $content The content.
	 *
	 * @return string The converted content.
	 */
	public static function convert_crowdsignal( $content ) {
		$shortcode = ( new ReflectionClass( CrowdsignalShortcode::class ) )->newInstanceWithoutConstructor();

		return $shortcode->crowdsignal_embed_to_shortcode( $content );
	}

	/**
	 * Gets content with the embed code "[x]", and the expected result.
	 *
	 * @return array[] The test data.
	 */
	public static function get_replacements() {
		return array(
			'no embed code'            => array( ' text ', 'new', ' text ' ),
			'whitespace on both sides' => array( " a \t\r\n\f\v[x] \n b ", 'new', " a\n\nnew\n\nb " ),
			'other bytes are kept'     => array( "a\0[x]\xc2\xa0b", 'new', "a\0\n\nnew\n\n\xc2\xa0b" ),
			'every copy'               => array( 'a [x] b [x]  [x]', 'new', "a\n\nnew\n\nb\n\nnew\n\n\n\nnew\n\n" ),
			'literal replacement'      => array( '[x]', 'a$0b$1c\\0d\\\\e', "\n\na\$0b\$1c\\0d\\\\e\n\n" ),
		);
	}

	/**
	 * Test replacing an embed code and the whitespace around it.
	 *
	 * @dataProvider get_replacements
	 *
	 * @param string $content     The content.
	 * @param string $replacement The replacement.
	 * @param string $expected    The expected content.
	 */
	#[DataProvider( 'get_replacements' )]
	public function test_replace_embed_code( $content, $replacement, $expected ) {
		$this->assertSame( $expected, jetpack_replace_embed_code( $content, '[x]', $replacement ) );
	}

	/**
	 * Gets converters, an embed code for each, and the text that replaces it.
	 *
	 * @return array[] The test data.
	 */
	public static function get_embeds() {
		$instagram = '<blockquote class="instagram-media" data-x="1"><a href="https://www.instagram.com/p/abc/">Link</a></blockquote><script async src="//platform.instagram.com/en_US/embeds.js"></script>';

		return array(
			'youtube iframe'       => array( 'jetpack_youtube_embed_to_short_code', '<iframe width="560" height="315" src="https://www.youtube.com/embed/abc"></iframe>', '[youtube https://www.youtube.com/watch?v=abc&w=560&h=315]' ),
			'youtube object'       => array( 'jetpack_youtube_embed_to_short_code', '<object width="560" height="315"><param name="wmode" value="x"></param><param name="movie" value="//www.youtube.com/v/abc"></param></object>', '[youtube https://www.youtube.com/watch?v=abc&w=560&h=315]' ),
			'facebook'             => array( 'jetpack_facebook_embed_reversal', '<iframe width="500" src="https://www.facebook.com/plugins/post.php?href=https%3A%2F%2Fwww.facebook.com%2Fa%2Fposts%2F1"></iframe>', "\n\nhttps://www.facebook.com/a/posts/1\n\n" ),
			'instagram iframe'     => array( 'jetpack_instagram_embed_reversal', '<iframe src="https://www.instagram.com/p/abc/embed/" width="612"></iframe>', "\n\nhttps://www.instagram.com/p/abc\n\n" ),
			'instagram blockquote' => array( 'jetpack_instagram_embed_reversal', $instagram, "\n\nhttps://www.instagram.com/p/abc\n\n" ),
			'soundcloud'           => array( 'jetpack_soundcloud_embed_reversal', '<iframe width="100%" src="https://w.soundcloud.com/player/?url=https%3A//api.soundcloud.com/tracks/1&amp;visual=true"></iframe>', "\n\n[soundcloud url=\"https://api.soundcloud.com/tracks/1\" params=\"visual=true\" width=\"100%\" iframe=\"true\" /]\n\n" ),
			'dailymotion channel'  => array( 'dailymotion_channel_reversal', '<iframe width="300px" src="//www.dailymotion.com/badge/user/abc?type=grid"></iframe>', "\n\n[dailymotion-channel user=abc type=grid]\n\n" ),
			'dailymotion iframe'   => array( 'jetpack_dailymotion_embed_reversal', '<iframe width="480" src="//www.dailymotion.com/embed/video/abc"></iframe><br /><a href="http://www.dailymotion.com/video/abc">Title</a> <i>by <a href="http://www.dailymotion.com/user">User</a></i>', "\n\nhttps://dailymotion.com/video/abc\n\n" ),
			'crowdsignal'          => array( array( __CLASS__, 'convert_crowdsignal' ), '<script type="text/javascript" src="https://static.polldaddy.com/p/12.js"></script><noscript><a href="https://polldaddy.com/poll/12/">Poll</a></noscript>', ' [crowdsignal poll=12]' ),
			'mailchimp'            => array( array( 'MailChimp_Subscriber_Popup', 'reversal' ), sprintf( self::MAILCHIMP, 'a: b', '"uuid":"1","lid":"2"' ), "\n\n[mailchimp_subscriber_popup uuid='1' lid='2']\n\n" ),
			'dailymotion object'   => array( 'dailymotion_embed_to_shortcode', "<object width=\"480\"><PARAM name=\"a\" value=\"b\" /><param name=\"movie\" value=\"x\"></param>\n<embed type=\"application/x-shockwave-flash\" src=\"http://www.dailymotion.com/swf/video/abc\"></embed></object><br /><b><a href=\"x\">Title</a></b><br /><i>By <a href=\"y\">User</a></i>", '[dailymotion id=abc]' ),
		);
	}

	/**
	 * Test that raw and encoded embed codes are converted, and an unfinished opening tag before them is kept.
	 *
	 * @dataProvider get_embeds
	 *
	 * @param callable $converter The converter.
	 * @param string   $embed     The embed code.
	 * @param string   $expected  The text that replaces it.
	 */
	#[DataProvider( 'get_embeds' )]
	public function test_embed_after_unfinished_tag( $converter, $embed, $expected ) {
		$tag     = strtok( $embed, ' ' ) . ' ';
		$encoded = htmlspecialchars( $embed, ENT_NOQUOTES, 'UTF-8', false );

		$this->assertSame( 'a' . $expected . 'b', $converter( 'a' . $embed . 'b' ) );
		$this->assertSame( 'a' . $expected . 'b', $converter( 'a' . $encoded . 'b' ) );
		$this->assertSame( rtrim( $tag ) . ( "\n" === $expected[0] ? '' : ' ' ) . $expected, $converter( $tag . $embed ) );
		$this->assertSame( PREG_NO_ERROR, preg_last_error() );
	}

	/**
	 * Gets converters, and embed codes with %s where a long attribute goes.
	 *
	 * @return array[] The test data.
	 */
	public static function get_long_embeds() {
		return array(
			'facebook'            => array( 'jetpack_facebook_embed_reversal', '<iframe title="%s" src="https://www.facebook.com/plugins/post.php?href=example"></iframe>', 'http://example' ),
			'instagram'           => array( 'jetpack_instagram_embed_reversal', '<iframe title="%s" src="https://www.instagram.com/p/abc/"></iframe>', 'https://www.instagram.com/p/abc' ),
			'soundcloud'          => array( 'jetpack_soundcloud_embed_reversal', '<iframe title="%s" src="https://w.soundcloud.com/player/?url=https%%3A//api.soundcloud.com/tracks/1"></iframe>', '[soundcloud url="https://api.soundcloud.com/tracks/1" params="" width="100%" iframe="true" /]' ),
			'dailymotion channel' => array( 'dailymotion_channel_reversal', '<iframe title="%s" src="//www.dailymotion.com/badge/user/abc?type=grid"></iframe>', '[dailymotion-channel user=abc type=grid]' ),
			'mailchimp'           => array( array( 'MailChimp_Subscriber_Popup', 'reversal' ), sprintf( self::MAILCHIMP, '%s', '"uuid":"1"' ), "[mailchimp_subscriber_popup uuid='1']" ),
			'dailymotion iframe'  => array( 'jetpack_dailymotion_embed_reversal', '<iframe title="%s" src="//www.dailymotion.com/embed/video/abc"></iframe>', 'https://dailymotion.com/video/abc' ),
		);
	}

	/**
	 * Test that long embed codes are converted, and the text around them is kept.
	 *
	 * @dataProvider get_long_embeds
	 *
	 * @param callable $converter The converter.
	 * @param string   $embed     The embed code, with a placeholder.
	 * @param string   $expected  The text that replaces it.
	 */
	#[DataProvider( 'get_long_embeds' )]
	public function test_long_embed( $converter, $embed, $expected ) {
		$embed = sprintf( $embed, str_repeat( 'a', 40000 ) );

		$this->assertSame( "before\n\n$expected\n\nafter", $converter( "before $embed after" ) );
		$this->assertSame( "before\n\n$expected\n\nafter", $converter( 'before ' . htmlspecialchars( $embed, ENT_NOQUOTES, 'UTF-8', false ) . ' after' ) );
	}

	/**
	 * Gets content with elements that end in different ways, and the expected result.
	 *
	 * @return array[] The test data.
	 */
	public static function get_separate_elements() {
		$youtube     = '<iframe src="https://www.youtube.com/embed/%s">';
		$object      = '<object><param name="movie" value="//www.youtube.com/v/abc"></param></object>';
		$instagram   = '<blockquote class="instagram-media" data-x="1"><a href="https://www.instagram.com/p/%s/">Link</a></blockquote>';
		$dailymotion = '<object><param name="movie" value="x"></param><embed src="http://www.dailymotion.com/swf/%s" type="application/x-shockwave-flash"/></object><br /><b><a href="x">Title</a></b><br /><i>By <a href="y">User</a></i>';
		$crowdsignal = '<script src="https://static.polldaddy.com/p/%s.js"></script>';
		$mailchimp   = strstr( sprintf( self::MAILCHIMP, 'a: b', 'unfinished' ), '})', true );
		$params      = '<object>' . str_repeat( '<param name="a" value="b"></param>', 40 );
		$sources     = '<object><embed' . str_repeat( ' src="http://www.dailymotion.com/swf/x"', 1500 );

		return array(
			'youtube, first iframe not closed'      => array( 'jetpack_youtube_embed_to_short_code', sprintf( $youtube, 'one' ) . ' text ' . sprintf( $youtube, 'two' ) . '</iframe>', sprintf( $youtube, 'one' ) . ' text [youtube https://www.youtube.com/watch?v=two]' ),
			'youtube, separate objects'             => array( 'jetpack_youtube_embed_to_short_code', '<object>one</object> text ' . $object, '<object>one</object> text [youtube https://www.youtube.com/watch?v=abc]' ),
			'youtube, object not closed'            => array( 'jetpack_youtube_embed_to_short_code', '<object>' . str_repeat( '<param name="movie" value="//www.youtube.com/v/x">', 300 ) . "\n$object", '<object>' . str_repeat( '<param name="movie" value="//www.youtube.com/v/x">', 300 ) . "\n[youtube https://www.youtube.com/watch?v=abc]" ),
			'instagram, one script'                 => array( 'jetpack_instagram_embed_reversal', sprintf( $instagram, 'one' ) . ' text ' . sprintf( $instagram, 'two' ) . '<script src="//platform.instagram.com/en_US/embeds.js"></script>', sprintf( $instagram, 'one' ) . " text\n\nhttps://www.instagram.com/p/two\n\n" ),
			'crowdsignal, noscript not closed'      => array( array( __CLASS__, 'convert_crowdsignal' ), sprintf( $crowdsignal, '12' ) . '<noscript>text ' . sprintf( $crowdsignal, '34' ) . '<noscript>end</noscript>', ' [crowdsignal poll=12]<noscript>text  [crowdsignal poll=34]' ),
			'mailchimp, first one unfinished'       => array( array( 'MailChimp_Subscriber_Popup', 'reversal' ), $mailchimp . sprintf( self::MAILCHIMP, 'a: b', '"uuid":"1"' ), $mailchimp . "\n\n[mailchimp_subscriber_popup uuid='1']\n\n" ),
			'dailymotion, two on one line'          => array( 'dailymotion_embed_to_shortcode', sprintf( $dailymotion, 'one' ) . ' text ' . sprintf( $dailymotion, 'two' ), '[dailymotion id=one] text [dailymotion id=two]' ),
			'dailymotion, unfinished object'        => array( 'dailymotion_embed_to_shortcode', "$params\n" . sprintf( $dailymotion, 'two' ), "$params\n[dailymotion id=two]" ),
			'youtube, nested objects'               => array( 'jetpack_youtube_embed_to_short_code', '<object width="425" height="344"><param name="movie" value="//www.youtube.com/v/abc"></param><!--[if !IE]>--><object type="application/x-shockwave-flash" data="//www.youtube.com/v/abc"><!--<![endif]-->Flash<!--[if !IE]>--></object><!--<![endif]--></object> end', '[youtube https://www.youtube.com/watch?v=abc&w=425&h=344] end' ),
			'instagram, locale crosses a quote'     => array( 'jetpack_instagram_embed_reversal', '<blockquote class="instagram-media" data-x="1">q</blockquote><script src="//platform.instagram.com/a" data="b/embeds.js"></script>', '<blockquote class="instagram-media" data-x="1">q</blockquote><script src="//platform.instagram.com/a" data="b/embeds.js"></script>' ),
			'dailymotion, many embed sources'       => array( 'dailymotion_embed_to_shortcode', $sources . "\n" . sprintf( $dailymotion, 'two' ), $sources . "\n[dailymotion id=two]" ),
			'dailymotion, other link in credit'     => array( 'jetpack_dailymotion_embed_reversal', '<iframe src="//www.dailymotion.com/embed/video/abc"></iframe><br /><a href="http://www.dailymotion.com/video/abc">T</a> <i>via <a href="http://example.com/">ex</a> by <a href="http://www.dailymotion.com/u">u</a></i>', "\n\nhttps://dailymotion.com/video/abc\n\n" ),
			'dailymotion, credit link not finished' => array( 'jetpack_dailymotion_embed_reversal', '<iframe src="//www.dailymotion.com/embed/video/one"></iframe><i>by <a <iframe src="//www.dailymotion.com/embed/video/two"></iframe> <a href="http://www.dailymotion.com/u">u</a></i>', "\n\nhttps://dailymotion.com/video/one\n\n<i>by <a\n\nhttps://dailymotion.com/video/two\n\n</i>" ),
			'dailymotion, link not closed'          => array( 'jetpack_dailymotion_embed_reversal', '<iframe src="//www.dailymotion.com/embed/video/one"></iframe><a href="//www.dailymotion.com/x">text <iframe src="//www.dailymotion.com/embed/video/two"></iframe> end</a>', "\n\nhttps://dailymotion.com/video/one\n\n<a href=\"//www.dailymotion.com/x\">text\n\nhttps://dailymotion.com/video/two\n\nend</a>" ),
		);
	}

	/**
	 * Test that a match stays inside one element.
	 *
	 * @dataProvider get_separate_elements
	 *
	 * @param callable $converter The converter.
	 * @param string   $content   The content.
	 * @param string   $expected  The expected content.
	 */
	#[DataProvider( 'get_separate_elements' )]
	public function test_match_stays_in_one_element( $converter, $content, $expected ) {
		$this->assertSame( $expected, $converter( $content ) );
		$this->assertSame( PREG_NO_ERROR, preg_last_error() );
	}

	/**
	 * Test that encoded embed codes in other elements are converted the same way.
	 *
	 * @dataProvider get_separate_elements
	 *
	 * @param callable $converter The converter.
	 * @param string   $content   The content.
	 * @param string   $expected  The expected content.
	 */
	#[DataProvider( 'get_separate_elements' )]
	public function test_encoded_match_stays_in_one_element( $converter, $content, $expected ) {
		$encode = static function ( $text ) {
			return htmlspecialchars( $text, ENT_NOQUOTES );
		};

		// The object converter escapes the shortcode's query string differently for encoded text.
		$this->assertSame( str_replace( '&amp;', '&', $encode( $expected ) ), str_replace( '&amp;', '&', $converter( $encode( $content ) ) ) );
	}

	/**
	 * Test that text in the replacement isn't treated as a reference to the embed code.
	 */
	public function test_replacement_text_is_literal() {
		$embed = '<iframe src="https://www.facebook.com/plugins/post.php?href=https%3A%2F%2Fwww.facebook.com%2F%240%241"></iframe>';

		$this->assertSame( "a\n\nhttps://www.facebook.com/\$0\$1\n\nb", jetpack_facebook_embed_reversal( "a $embed b" ) );
	}
}
