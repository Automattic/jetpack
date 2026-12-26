<?php
/**
 * Tests for Automattic\Jetpack\VideoPress\Initializer methods
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack;

use Automattic\Jetpack\VideoPress\Utils;
use WorDBless\BaseTestCase;

/**
 * Class UtilsTest
 */
class UtilsTest extends BaseTestCase {
	/**
	 * Tear down after each test.
	 */
	public function tear_down() {
		delete_option( 'videopress_player_preload_disabled' );
		parent::tear_down();
	}

	/**
	 * Test that the site-wide preload opt-out overrides the block's preload attribute.
	 */
	public function test_get_video_press_url_honors_site_preload_opt_out() {
		$guid = '123abc';

		$url = Utils::get_video_press_url( $guid, array( 'preload' => 'metadata' ) );
		$this->assertStringContainsString( 'preloadContent=metadata', $url );

		update_option( 'videopress_player_preload_disabled', true );

		$url = Utils::get_video_press_url( $guid, array( 'preload' => 'metadata' ) );
		$this->assertStringContainsString( 'preloadContent=none', $url );
		$this->assertStringNotContainsString( 'preloadContent=metadata', $url );
	}

	/**
	 * Test the get_video_press_url method.
	 */
	public function test_get_video_press_url() {
		$guid = '123abc';

		// Test with default attributes.
		$url = Utils::get_video_press_url( $guid );
		$this->assertStringContainsString( 'https://videopress.com/v/' . $guid, $url );
		$this->assertStringContainsString( 'playsinline=1', $url );

		// Test with custom attributes.
		$attributes = array(
			'autoplay'            => true,
			'controls'            => false,
			'loop'                => true,
			'muted'               => true,
			'playsinline'         => true,
			'poster'              => 'https://example.com/poster.jpg',
			'preload'             => 'none',
			'seekbarColor'        => 'red',
			'seekbarPlayedColor'  => 'green',
			'seekbarLoadingColor' => 'blue',
			'useAverageColor'     => false,
		);

		$url = Utils::get_video_press_url( $guid, $attributes );
		$this->assertStringContainsString( 'https://videopress.com/v/' . $guid, $url );
		$this->assertStringContainsString( 'autoPlay=1', $url );
		$this->assertStringContainsString( 'controls=0', $url );
		$this->assertStringContainsString( 'loop=1', $url );
		$this->assertStringContainsString( 'muted=1', $url );
		$this->assertStringContainsString( 'persistVolume=0', $url );
		$this->assertStringContainsString( 'playsinline=1', $url );
		$this->assertStringContainsString( 'posterUrl=https%3A%2F%2Fexample.com%2Fposter.jpg', $url );
		$this->assertStringContainsString( 'preloadContent=none', $url );
		$this->assertStringContainsString( 'sbc=red', $url );
		$this->assertStringContainsString( 'sbpc=green', $url );
		$this->assertStringContainsString( 'sblc=blue', $url );
		$this->assertStringContainsString( 'useAverageColor=0', $url );
	}

	/**
	 * A video plays in the page unless the embed says otherwise.
	 *
	 * An iPhone plays a video in the page only when asked to. Left unsaid, play
	 * opens the system's fullscreen player, without the VideoPress controls.
	 */
	public function test_get_video_press_url_plays_inline_unless_told_not_to() {
		$guid = '123abc';

		$this->assertStringContainsString( 'playsinline=1', Utils::get_video_press_url( $guid, array( 'loop' => true ) ) );
		$this->assertStringContainsString( 'playsinline=1', Utils::get_video_press_url( $guid, array( 'playsinline' => true ) ) );

		// Off has to be said in the URL: the embed page plays in the page when it is not.
		$url = Utils::get_video_press_url( $guid, array( 'playsinline' => false ) );
		$this->assertStringContainsString( 'playsinline=0', $url );
		$this->assertStringNotContainsString( 'playsinline=1', $url );
	}

	/**
	 * The URL mentions the title only when it is hidden, so existing embeds keep their URLs.
	 */
	public function test_get_video_press_url_hides_the_title_when_asked_to() {
		$this->assertStringNotContainsString( 'title=', Utils::get_video_press_url( '123abc' ) );
		$this->assertStringNotContainsString( 'title=', Utils::get_video_press_url( '123abc', array( 'showTitle' => true ) ) );
		$this->assertStringContainsString( 'title=0', Utils::get_video_press_url( '123abc', array( 'showTitle' => false ) ) );
	}

	/**
	 * Test the get_video_press_url method with custom attributes.
	 */
	public function test_get_video_press_url_with_provided_attributes() {
		$guid = '3Nq0kSMu';

		// Test with custom attributes.
		$attributes = array(
			'controls'            => true,
			'loop'                => false,
			'muted'               => true,
			'playsinline'         => true,
			'poster'              => 'http://localhost/wp-content/uploads/2023/03/cHJpdmF0ZS9sci9pbWFnZJMvd2Vic2l0ZS8yMDIyLTA1L25zMTEwODYtaW1hZ2Uta3d2eWRqaGYuanBn.jpg',
			'preload'             => 'none',
			'seekbarColor'        => '#ff6900',
			'seekbarPlayedColor'  => '#00d084',
			'seekbarLoadingColor' => '#fcb900',
			'useAverageColor'     => false,
		);

		$url = Utils::get_video_press_url( $guid, $attributes );
		$this->assertStringContainsString( 'https://videopress.com/v/' . $guid, $url );
		$this->assertStringContainsString( 'resizeToParent=1', $url );
		$this->assertStringContainsString( 'cover=1', $url );
		$this->assertStringContainsString( 'autoPlay=0', $url );
		$this->assertStringContainsString( 'loop=0', $url );
		$this->assertStringContainsString( 'muted=1', $url );
		$this->assertStringContainsString( 'persistVolume=0', $url );
		$this->assertStringContainsString( 'playsinline=1', $url );
		$this->assertStringContainsString( 'posterUrl=http%3A%2F%2Flocalhost%2Fwp-content%2Fuploads%2F2023%2F03%2FcHJpdmF0ZS9sci9pbWFnZJMvd2Vic2l0ZS8yMDIyLTA1L25zMTEwODYtaW1hZ2Uta3d2eWRqaGYuanBn.jpg', $url );
		$this->assertStringContainsString( 'preloadContent=none', $url );
		$this->assertStringContainsString( 'sbc=' . $attributes['seekbarColor'], $url );
		$this->assertStringContainsString( 'sbpc=' . $attributes['seekbarPlayedColor'], $url );
		$this->assertStringContainsString( 'sblc=' . $attributes['seekbarLoadingColor'], $url );
		$this->assertStringContainsString( 'useAverageColor=0', $url );
	}

	/**
	 * Test the get_video_press_url with poster URL.
	 */
	public function test_get_video_press_url_posterUrl() {
		$guid = '3Nq0kSMu';

		// Test with provided poster URL.
		$attributes_with_poster = array(
			'poster' => 'http://localhost/wp-content/uploads/2023/03/poster.jpg',
		);

		$url_with_poster = Utils::get_video_press_url( $guid, $attributes_with_poster );
		$this->assertStringContainsString( 'posterUrl=' . rawurlencode( $attributes_with_poster['poster'] ), $url_with_poster );

		// Test with provided empty poster URL.
		$attributes_without_poster = array(
			'poster' => '',
		);

		$url_with_empty_poster = Utils::get_video_press_url( $guid, $attributes_without_poster );
		$this->assertStringNotContainsString( 'posterUrl', $url_with_empty_poster );

		// Test without provided poster URL.
		$attributes_without_poster = array();

		$url_without_poster = Utils::get_video_press_url( $guid, $attributes_without_poster );
		$this->assertStringNotContainsString( 'posterUrl', $url_without_poster );
	}

	/**
	 * Test the is_videopress_url method.
	 */
	public function test_is_videopress_url() {
		// Test valid VideoPress URLs.
		$valid_urls = array(
			'https://videopress.com/v/123abcde',
			'http://videopress.com/v/123abcde',
			'https://videopress.com/embed/123abcde',
			'http://videopress.com/embed/123abcde',
			'https://video.wordpress.com/v/123abcde',
			'http://video.wordpress.com/v/123abcde',
			'https://video.wordpress.com/embed/123abcde',
			'http://video.wordpress.com/embed/123abcde',
			'https://v.wordpress.com/123abcde',
			'http://v.wordpress.com/123abcde',
		);

		foreach ( $valid_urls as $url ) {
			$this->assertTrue( Utils::is_videopress_url( $url ) );
		}

		// Test invalid VideoPress URLs.
		$invalid_urls = array(
			// Invalid domain
			'https://example.com/v/123abcde',
			'http://example.com/v/123abcde',
			'https://example.com/embed/123abcde',
			'http://example.com/embed/123abcde',

			// Missing VideoPress GUID
			'https://videopress.com/v/',
			'http://videopress.com/v/',
			'https://videopress.com/embed/',
			'http://videopress.com/embed/',
			'https://video.wordpress.com/v/',
			'http://video.wordpress.com/v/',
			'https://video.wordpress.com/embed/',
			'http://video.wordpress.com/embed/',

			// Missing VideoPress GUID (shortened URL)
			'https://v.wordpress.com/',
			'http://v.wordpress.com/',

			// Not a string
			array( 'https://v.wordpress.com/' ),
			null,
		);

		foreach ( $invalid_urls as $url ) {
			$this->assertFalse( Utils::is_videopress_url( $url ) );
		}
	}

	/**
	 * Test that extract_videopress_guid_from_url returns the guid for each supported URL form.
	 */
	public function test_extract_videopress_guid_from_url_returns_guid_for_supported_forms() {
		$cases = array(
			'https://videopress.com/v/xyrdcYF4'          => 'xyrdcYF4',
			'http://videopress.com/v/xyrdcYF4'           => 'xyrdcYF4',
			'https://videopress.com/embed/xyrdcYF4'      => 'xyrdcYF4',
			'https://video.wordpress.com/v/xyrdcYF4'     => 'xyrdcYF4',
			'https://video.wordpress.com/embed/xyrdcYF4' => 'xyrdcYF4',
			'https://v.wordpress.com/xyrdcYF4'           => 'xyrdcYF4',
			'https://videopress.com/v/xyrdcYF4?foo=bar'  => 'xyrdcYF4',
			'https://videopress.com/v/xyrdcYF4/'         => 'xyrdcYF4',
			'https://videos.videopress.com/xyrdcYF4/original.mp4' => 'xyrdcYF4',
			'https://videos.files.wordpress.com/xyrdcYF4/file.mp4' => 'xyrdcYF4',
		);
		foreach ( $cases as $url => $expected_guid ) {
			$this->assertSame( $expected_guid, Utils::extract_videopress_guid_from_url( $url ), "Failed extracting guid from $url" );
		}
	}

	/**
	 * Test that extract_videopress_guid_from_url returns null for unrecognised URLs.
	 */
	public function test_extract_videopress_guid_from_url_returns_null_for_unsupported_urls() {
		$invalid_urls = array(
			'https://example.com/v/xyrdcYF4',
			'https://videopress.com/v/short',
			'https://videopress.com/something/xyrdcYF4',
			'not a url at all',
			'',
			null,
			array( 'https://videopress.com/v/xyrdcYF4' ),
		);
		foreach ( $invalid_urls as $url ) {
			$this->assertNull( Utils::extract_videopress_guid_from_url( $url ), 'Should have returned null for: ' . var_export( $url, true ) );
		}
	}
}
