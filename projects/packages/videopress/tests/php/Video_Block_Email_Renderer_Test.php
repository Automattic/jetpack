<?php
/**
 * Tests for VideoPress video block email renderer.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

// Include mock classes for WooCommerce Email Editor helpers FIRST.
// This ensures the mock class is available when Video_Block_Email_Renderer checks for it.
require_once __DIR__ . '/mocks/class-mock-woocommerce-embed-renderer.php';
require_once __DIR__ . '/mocks/class-mock-woocommerce-video-renderer.php';
require_once __DIR__ . '/mocks/jetpack-photon-url.php';
require_once __DIR__ . '/../../src/utility-functions.php';

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Tests for VideoPress video block email renderer.
 *
 * @covers \Automattic\Jetpack\VideoPress\Video_Block_Email_Renderer::render
 * @covers \Automattic\Jetpack\VideoPress\Video_Block_Email_Renderer::get_videopress_url
 * @covers \Automattic\Jetpack\VideoPress\Video_Block_Email_Renderer::render_link
 * @covers \Automattic\Jetpack\VideoPress\Video_Block_Email_Renderer::get_poster_url
 * @covers \Automattic\Jetpack\VideoPress\Video_Block_Email_Renderer::layout_width
 * @covers \Automattic\Jetpack\VideoPress\Video_Block_Email_Renderer::render_poster
 * @covers \Automattic\Jetpack\VideoPress\Video_Block_Email_Renderer::get_public_video_details
 */
#[CoversMethod( Video_Block_Email_Renderer::class, 'render' )]
#[CoversMethod( Video_Block_Email_Renderer::class, 'get_videopress_url' )]
#[CoversMethod( Video_Block_Email_Renderer::class, 'render_link' )]
#[CoversMethod( Video_Block_Email_Renderer::class, 'get_poster_url' )]
#[CoversMethod( Video_Block_Email_Renderer::class, 'layout_width' )]
#[CoversMethod( Video_Block_Email_Renderer::class, 'render_poster' )]
#[CoversMethod( Video_Block_Email_Renderer::class, 'get_public_video_details' )]
class Video_Block_Email_Renderer_Test extends BaseTestCase {

	/**
	 * Keep the video lookup off the network, as an unreachable VideoPress API would be.
	 */
	protected function set_up() {
		add_filter( 'pre_http_request', array( $this, 'block_http' ) );
	}

	/**
	 * Remove the HTTP block.
	 */
	protected function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'block_http' ) );
	}

	/**
	 * Fail every outgoing request.
	 *
	 * @return \WP_Error
	 */
	public function block_http() {
		return new \WP_Error( 'http_blocked', 'No network in tests.' );
	}

	/**
	 * Helper to create a parsed block with attributes.
	 *
	 * @param array $attrs Block attributes.
	 * @param array $email_attrs Optional email attributes.
	 * @return array Parsed block structure.
	 */
	private function create_parsed_block( $attrs = array(), $email_attrs = null ) {
		$block = array(
			'attrs' => $attrs,
		);

		if ( null !== $email_attrs ) {
			$block['email_attrs'] = $email_attrs;
		}

		return $block;
	}

	/**
	 * Helper to create a rendering context mock.
	 *
	 * @return object Mock rendering context.
	 */
	private function create_rendering_context_mock() {
		return new class() {
			/**
			 * Get layout width.
			 *
			 * @return string
			 */
			public function get_layout_width_without_padding() {
				return '600px';
			}
		};
	}

	/**
	 * Test render with valid guid.
	 */
	public function test_render_email_with_valid_guid() {
		$parsed_block = $this->create_parsed_block( array( 'guid' => 'nfbj0J36' ) );
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		// Should return HTML content from the mock renderer.
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'email-embed-video', $result );
		$this->assertStringContainsString( 'https://videopress.com/v/nfbj0J36', $result );
		$this->assertStringContainsString( 'data-provider="videopress"', $result );
	}

	/**
	 * Test render with missing attrs.
	 */
	public function test_render_email_with_missing_attrs() {
		$mock_context = $this->create_rendering_context_mock();

		// Test with missing attrs key.
		$result = Video_Block_Email_Renderer::render( '', array( 'not-attrs' => array() ), $mock_context );
		$this->assertSame( '', $result );

		// Test with non-array attrs.
		$result = Video_Block_Email_Renderer::render( '', array( 'attrs' => 'not-an-array' ), $mock_context );
		$this->assertSame( '', $result );
	}

	/**
	 * Test render with missing guid.
	 */
	public function test_render_email_with_missing_guid() {
		$parsed_block = $this->create_parsed_block( array( 'title' => 'Test Video' ) );
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		$this->assertSame( '', $result );
	}

	/**
	 * Test render with empty guid.
	 */
	public function test_render_email_with_empty_guid() {
		$parsed_block = $this->create_parsed_block( array( 'guid' => '' ) );
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		$this->assertSame( '', $result );
	}

	/**
	 * Data provider for invalid guid test cases.
	 *
	 * @return array Test cases with invalid guids.
	 */
	public static function invalid_guid_provider() {
		return array(
			'contains spaces'        => array( 'abc 123' ),
			'contains special chars' => array( 'abc<script>alert(1)</script>' ),
			'contains slashes'       => array( 'abc/def' ),
			'contains dots'          => array( 'abc.def' ),
			'contains hyphens'       => array( 'abc-def' ),
			'contains underscores'   => array( 'abc_def' ),
			'contains url'           => array( 'https://evil.com' ),
			'contains html entities' => array( '&lt;script&gt;' ),
			'contains null byte'     => array( "abc\x00def" ),
		);
	}

	/**
	 * Test render rejects invalid guid characters (security).
	 *
	 * @dataProvider invalid_guid_provider
	 * @param string $invalid_guid The invalid guid to test.
	 */
	#[DataProvider( 'invalid_guid_provider' )]
	public function test_render_email_rejects_invalid_guid_characters( $invalid_guid ) {
		$parsed_block = $this->create_parsed_block( array( 'guid' => $invalid_guid ) );
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		// Should return empty string for invalid guids.
		$this->assertSame( '', $result, "Invalid guid '$invalid_guid' should be rejected" );
	}

	/**
	 * Data provider for valid guid test cases.
	 *
	 * @return array Test cases with valid guids.
	 */
	public static function valid_guid_provider() {
		return array(
			'lowercase letters'   => array( 'abcdefgh' ),
			'uppercase letters'   => array( 'ABCDEFGH' ),
			'numbers'             => array( '12345678' ),
			'mixed case and nums' => array( 'nfbj0J36' ),
			'all lowercase mixed' => array( 'abc123xy' ),
			'single character'    => array( 'a' ),
			'long guid'           => array( 'abcdefghijklmnop1234567890' ),
		);
	}

	/**
	 * Test render accepts valid guid formats.
	 *
	 * @dataProvider valid_guid_provider
	 * @param string $valid_guid The valid guid to test.
	 */
	#[DataProvider( 'valid_guid_provider' )]
	public function test_render_email_accepts_valid_guid_formats( $valid_guid ) {
		$parsed_block = $this->create_parsed_block( array( 'guid' => $valid_guid ) );
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		// Should return HTML content for valid guids.
		$this->assertNotEmpty( $result, "Valid guid '$valid_guid' should be accepted" );
		$this->assertStringContainsString( "https://videopress.com/v/$valid_guid", $result );
	}

	/**
	 * Test render preserves email_attrs.
	 */
	public function test_render_email_preserves_email_attrs() {
		$email_attrs = array(
			'width'   => '500px',
			'padding' => '10px',
		);

		$parsed_block = $this->create_parsed_block(
			array( 'guid' => 'testguid' ),
			$email_attrs
		);
		$mock_context = $this->create_rendering_context_mock();

		// The mock renderer doesn't use email_attrs, but we verify the function doesn't error.
		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'https://videopress.com/v/testguid', $result );
	}

	/**
	 * Test render constructs correct mock block structure.
	 */
	public function test_render_email_constructs_correct_mock_block() {
		$parsed_block = $this->create_parsed_block( array( 'guid' => 'abc123' ) );
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		// Verify the mock renderer received correct provider.
		$this->assertStringContainsString( 'data-provider="videopress"', $result );

		// Verify correct URL format.
		$this->assertStringContainsString( 'https://videopress.com/v/abc123', $result );
	}

	/**
	 * Test URL construction produces correct format.
	 */
	public function test_url_construction_format() {
		$parsed_block = $this->create_parsed_block( array( 'guid' => 'MyVideo1' ) );
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		// URL should be exactly https://videopress.com/v/{guid}.
		$this->assertStringContainsString( 'href="https://videopress.com/v/MyVideo1"', $result );
	}

	/**
	 * Test render works with real-world block attributes.
	 */
	public function test_render_email_with_realistic_block_attributes() {
		// Simulate attributes from a real VideoPress block.
		$parsed_block = $this->create_parsed_block(
			array(
				'title'          => 'small-video-1-mp4',
				'description'    => '',
				'id'             => 175,
				'guid'           => 'nfbj0J36',
				'src'            => 'https://videos.files.wordpress.com/nfbj0J36/small-video-1.mp4',
				'videoRatio'     => 57.166666666666664,
				'privacySetting' => 2,
				'allowDownload'  => false,
				'rating'         => 'G',
				'isPrivate'      => false,
				'duration'       => 5568,
			)
		);
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'https://videopress.com/v/nfbj0J36', $result );
	}

	/**
	 * Test that block_content parameter is accepted but not required.
	 */
	public function test_render_email_accepts_block_content_parameter() {
		$parsed_block  = $this->create_parsed_block( array( 'guid' => 'testguid' ) );
		$mock_context  = $this->create_rendering_context_mock();
		$block_content = '<div>Some original content</div>';

		// Should work with non-empty block_content.
		$result = Video_Block_Email_Renderer::render( $block_content, $parsed_block, $mock_context );

		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'https://videopress.com/v/testguid', $result );
	}

	/**
	 * Test render with private video renders a link fallback to the post.
	 */
	public function test_render_email_with_private_video_renders_link() {
		// Create a post so get_the_permalink() returns a valid URL.
		$post_id         = wp_insert_post(
			array(
				'post_title'  => 'Test Post',
				'post_status' => 'publish',
			)
		);
		$GLOBALS['post'] = get_post( $post_id );

		$parsed_block = $this->create_parsed_block(
			array(
				'guid'      => 'privatevid',
				'isPrivate' => true,
			)
		);
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		// Should render a simple link to the post instead of video embed.
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( '<a href=', $result );
		$this->assertStringContainsString( 'Visit the post to watch the video', $result );
		// Should NOT contain the embed wrapper that the mock renderer produces.
		$this->assertStringNotContainsString( 'email-embed-video', $result );
		// Should NOT link to VideoPress since video is private.
		$this->assertStringNotContainsString( 'videopress.com', $result );

		// Clean up.
		wp_delete_post( $post_id, true );
		unset( $GLOBALS['post'] );
	}

	/**
	 * Test render with public video renders full embed.
	 */
	public function test_render_email_with_public_video_renders_embed() {
		$parsed_block = $this->create_parsed_block(
			array(
				'guid'      => 'publicvid',
				'isPrivate' => false,
			)
		);
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		// Should render the full embed (via mock renderer).
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'https://videopress.com/v/publicvid', $result );
		$this->assertStringContainsString( 'email-embed-video', $result );
	}

	/**
	 * Test render private video link includes padding when email_attrs present.
	 */
	public function test_render_email_private_video_link_with_padding() {
		// Create a post so get_the_permalink() returns a valid URL.
		$post_id         = wp_insert_post(
			array(
				'post_title'  => 'Test Post',
				'post_status' => 'publish',
			)
		);
		$GLOBALS['post'] = get_post( $post_id );

		$parsed_block = $this->create_parsed_block(
			array(
				'guid'      => 'privatevid',
				'isPrivate' => true,
			),
			array( 'padding' => '20px' )
		);
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'padding: 20px', $result );
		$this->assertStringContainsString( '<p style=', $result );

		// Clean up.
		wp_delete_post( $post_id, true );
		unset( $GLOBALS['post'] );
	}

	/**
	 * Test render with private video returns empty when no post context.
	 */
	public function test_render_email_with_private_video_no_post_returns_empty() {
		// Ensure no post context.
		unset( $GLOBALS['post'] );

		$parsed_block = $this->create_parsed_block(
			array(
				'guid'      => 'privatevid',
				'isPrivate' => true,
			)
		);
		$mock_context = $this->create_rendering_context_mock();

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $mock_context );

		// Should return empty string when no post URL available.
		$this->assertSame( '', $result );
	}

	/**
	 * Posters whose saved size must give way to 2x the layout width.
	 *
	 * @return array
	 */
	public static function poster_provider() {
		return array(
			'poster in a 300px column' => array( 'https://videos.files.wordpress.com/abc123/poster.jpg', array( 'width' => '300px' ), 'https://videos.files.wordpress.com/abc123/poster.jpg?w=600' ),
			'poster with stale size'   => array( 'https://videos.files.wordpress.com/abc123/poster.jpg?w=500&h=281&fit=500%2C281&resize=500%2C281&crop=1', null, 'https://videos.files.wordpress.com/abc123/poster.jpg?w=1200' ),
		);
	}

	/**
	 * A block with a poster renders it at 2x the layout width, linking to the video.
	 *
	 * @dataProvider poster_provider
	 * @param string     $poster      The block's poster attribute.
	 * @param array|null $email_attrs The email editor's attributes for the block.
	 * @param string     $expected    The poster URL the email should use.
	 */
	#[DataProvider( 'poster_provider' )]
	public function test_render_email_uses_block_poster_at_twice_layout_width( $poster, $email_attrs, $expected ) {
		$parsed_block = $this->create_parsed_block(
			array(
				'guid'   => 'abc123',
				'poster' => $poster,
			),
			$email_attrs
		);

		$result = Video_Block_Email_Renderer::render( '', $parsed_block, $this->create_rendering_context_mock() );

		$this->assertStringContainsString( sprintf( 'data-poster="%s"', esc_url( $expected ) ), $result );
		$this->assertStringContainsString( 'href="https://videopress.com/v/abc123"', $result );
	}

	/**
	 * A block saved without a poster uses the video's own poster, resized like a saved one.
	 */
	public function test_render_email_without_poster_uses_videos_poster() {
		set_transient( 'jetpack_videopress_abc12345', (object) array( 'poster' => 'https://videos.files.wordpress.com/abc12345/poster_vp9_1440p.jpg' ), HOUR_IN_SECONDS );

		$result = Video_Block_Email_Renderer::render( '', $this->create_parsed_block( array( 'guid' => 'abc12345' ) ), $this->create_rendering_context_mock() );

		$this->assertStringContainsString( 'data-poster="https://videos.files.wordpress.com/abc12345/poster_vp9_1440p.jpg?w=1200"', $result );
	}

	/**
	 * A private video's looked-up poster isn't shown; the block keeps the oEmbed path, as before.
	 */
	public function test_render_email_private_video_does_not_use_looked_up_poster() {
		set_transient(
			'jetpack_videopress_abc12345',
			(object) array(
				'poster'     => 'https://videos.files.wordpress.com/abc12345/poster_vp9_1440p.jpg',
				'is_private' => true,
			),
			HOUR_IN_SECONDS
		);

		$result = Video_Block_Email_Renderer::render( '', $this->create_parsed_block( array( 'guid' => 'abc12345' ) ), $this->create_rendering_context_mock() );

		$this->assertSame( '<div class="email-embed-video" data-provider="videopress"><a href="https://videopress.com/v/abc12345">Watch Video</a></div>', $result );
	}
}
