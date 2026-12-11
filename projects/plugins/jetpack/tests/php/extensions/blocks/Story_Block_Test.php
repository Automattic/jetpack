<?php
/**
 * Story Block tests
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Include the file containing the block's registration and render functions.
 */
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/story/story.php';

/**
 * Story Block tests.
 *
 * These tests primarily check that server rendered markup is not changing unexpectedly
 * when serialized fixtures are updated via the block's JS-based save behaviour.
 *
 * The goal is to catch when changes to serialized markup affects server rendering of the block.
 */
class Story_Block_Test extends \WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * A variable to track whether or not the block was already registered before the test was run.
	 *
	 * @access private
	 *
	 * @var boolean
	 */
	private $was_registered = false;

	/**
	 * Setup and ensure the block is registered before running the tests.
	 */
	public function set_up() {
		parent::set_up();
		$this->was_registered = \Automattic\Jetpack\Blocks::is_registered( 'jetpack/story' );
		\Automattic\Jetpack\Extensions\Story\register_block();
		add_filter( 'get_post_metadata', array( $this, 'get_metadata' ), 10, 3 );
	}

	/**
	 * Teardown and unregister the block if it wasn't registered before running these tests.
	 */
	public function tear_down() {
		if ( ! $this->was_registered ) {
			unregister_block_type( 'jetpack/story' );
		}
		remove_filter( 'get_post_metadata', array( $this, 'get_metadata' ) );
		parent::tear_down();
	}

	/**
	 * Mock function to retrieve metadata about some post attachement
	 *
	 * @param mixed  $metadata   Current metadata value.
	 * @param int    $object_id  ID of the object.
	 * @param string $meta_key   Meta key.
	 */
	public function get_metadata( $metadata, $object_id, $meta_key ) {
		// Attachment with id 14 represents the videopress media
		// in `extensions/blocks/story/test/fixtures/jetpack__story__story-with-videopress.html`.
		if ( 14 === $object_id && '_wp_attachment_metadata' === $meta_key ) {
			return array(
				array(
					'width'      => 320,
					'height'     => 640,
					'original'   => array(
						'url' => 'https://videos.files.wordpress.com/xxyyzz/videopress.mp4',
					),
					'videopress' => array(
						'description' => 'This is the video description',
						'poster'      => 'http://localhost/wp-includes/images/videopress_poster.png',
					),
				),
			);
		}
		return $metadata;
	}

	/**
	 * Test that the block is registered, which means that it can be registered.
	 */
	public function test_block_can_be_registered() {
		$is_registered = \Automattic\Jetpack\Blocks::is_registered( 'jetpack/story' );
		$this->assertTrue( $is_registered );
	}

	/**
	 * This test iterates over the block's serialized fixtures, and tests that the generated
	 * markup matches a fixture for the server rendered markup for the block.
	 *
	 * If no server rendered fixture can be found, then one is created.
	 */
	public function test_server_side_rendering_based_on_serialized_fixtures() {
		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			$this->markTestSkipped( 'is temporarily skipped' );
		}

		$fixtures_path = 'extensions/blocks/story/test/fixtures/';
		$file_pattern  = '*.serialized.html';
		$files         = glob( JETPACK__PLUGIN_DIR . $fixtures_path . $file_pattern );

		$fail_messages = array();

		foreach ( $files as $file ) {
			$block_markup = trim( file_get_contents( $file ) );

			$parsed_blocks   = parse_blocks( $block_markup );
			$rendered_output = render_block( $parsed_blocks[0] );

			$target_markup_filename = str_replace( '.serialized.html', '.server-rendered.html', $file );

			// Create a server rendered fixture if one does not exist.
			if ( ! file_exists( $target_markup_filename ) ) {
				file_put_contents( $target_markup_filename, $rendered_output );
				$fail_messages[] =
					sprintf(
						"No server rendered fixture could be found for the %s block's %s fixture\n" .
						"A fixture file has been created in: %s\n",
						'jetpack/story',
						basename( $file ),
						$fixtures_path . basename( $target_markup_filename )
					);
			}

			$server_rendered_fixture = file_get_contents( $target_markup_filename );
			$this->assertEquals(
				$rendered_output,
				trim( $server_rendered_fixture ),
				sprintf(
					'The results of render_block for %s called with serialized markup from %s do not match ' .
					"the server-rendered fixture: %s\n",
					'jetpack/story',
					basename( $file ),
					basename( $target_markup_filename )
				)
			);
		}

		// Fail the test if any fixtures were missing, and report that fixtures have been generated.
		if ( ! empty( $fail_messages ) ) {
			$this->fail(
				implode( "\n", $fail_messages ) .
				"\nTry running this test again. Be sure to commit generated fixture files with any code changes."
			);
		}
	}

	/**
	 * Media IDs pointing at posts the viewer cannot read must not reveal their titles.
	 *
	 * Keep below the fixture test: render() numbers stories with a static counter the fixtures bake in.
	 *
	 * @dataProvider provide_media_targets
	 *
	 * @param bool        $own_media   Whether the contributor viewing the story created the post and media.
	 * @param string|null $post_status Status of the post the media `id` points at or is attached to, null for none.
	 * @param string      $post_type   Type of that post.
	 * @param bool        $attach      Whether the `id` is an image attachment rather than the post itself.
	 * @param bool        $title_shown Whether the target's title should be rendered.
	 */
	#[DataProvider( 'provide_media_targets' )]
	public function test_media_id_title_respects_viewer_access( $own_media, $post_status, $post_type, $attach, $title_shown ) {
		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$author_id      = $own_media ? $contributor_id : self::factory()->user->create( array( 'role' => 'administrator' ) );
		$parent_id      = $post_status ? self::factory()->post->create(
			array(
				'post_author' => $author_id,
				'post_status' => $post_status,
				'post_type'   => $post_type,
				'post_title'  => 'Secret post title',
			)
		) : 0;
		$id             = $parent_id;
		if ( $attach ) {
			$id = self::factory()->attachment->create_object(
				array(
					'file'           => 'story.jpg',
					'post_parent'    => $parent_id,
					'post_author'    => $author_id,
					'post_mime_type' => 'image/jpeg',
					'post_title'     => 'Attachment title',
				)
			);
			wp_update_attachment_metadata(
				$id,
				array(
					'width'  => 576,
					'height' => 1024,
				)
			);
			update_post_meta( $id, '_wp_attachment_image_alt', 'Attachment alt' );
		}
		$title = get_post( $id )->post_title;

		wp_set_current_user( $contributor_id );

		$media = array(
			'id'   => $id,
			'type' => $attach ? 'image' : 'video',
			'mime' => $attach ? 'image/jpeg' : 'video/mp4',
			'url'  => $attach ? wp_get_attachment_url( $id ) : 'https://example.com/a.mp4',
		);
		if ( $attach ) {
			// Crafted, as the editor never saves it: must not unlock the media library lookup.
			$media['srcset'] = 'x';
		}
		$output = render_block(
			array(
				'blockName'    => 'jetpack/story',
				'attrs'        => array( 'mediaFiles' => array( $media ) ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);

		$this->assertSame( $title_shown, str_contains( $output, $title ), 'title' );
		$this->assertSame( $attach && $title_shown, str_contains( $output, 'Attachment alt' ), 'alt' );
		$this->assertSame( $attach, str_contains( $output, $media['url'] ), 'slide' );
	}

	/**
	 * Data provider for test_media_id_title_respects_viewer_access.
	 *
	 * @return array
	 */
	public static function provide_media_targets() {
		return array(
			'video pointing at a private post'  => array( false, 'private', 'post', false, false ),
			'video pointing at a draft post'    => array( false, 'draft', 'post', false, false ),
			'video pointing at a form response' => array( false, 'publish', 'feedback', false, false ),
			'image attached to a private post'  => array( false, 'private', 'post', true, false ),
			'own image attached to own draft'   => array( true, 'draft', 'post', true, true ),
			'unattached image'                  => array( false, null, 'post', true, true ),
		);
	}

	/**
	 * A negative `id` must not reach core, which absint()s it into a real attachment ID.
	 */
	public function test_negative_media_id_reads_no_attachment_data() {
		$media_files = \Automattic\Jetpack\Extensions\Story\enrich_media_files(
			array(
				array(
					'id'   => -14,
					'type' => 'video',
					'url'  => 'https://example.com/a.mp4',
				),
			)
		);

		$this->assertSame( 'https://example.com/a.mp4', $media_files[0]['url'] );
		$this->assertArrayNotHasKey( 'alt', $media_files[0] );
	}

	/**
	 * Dropping a slide must leave a list, or `slides` becomes a JSON object and the player goes blank.
	 */
	public function test_dropped_slide_keeps_slides_a_list() {
		$private_id = self::factory()->post->create( array( 'post_status' => 'private' ) );

		$media_files = \Automattic\Jetpack\Extensions\Story\enrich_media_files(
			array(
				array(
					'id'   => $private_id,
					'type' => 'video',
					'url'  => 'https://example.com/a.mp4',
				),
				array(
					'type' => 'image',
					'url'  => 'https://example.com/b.jpg',
				),
			)
		);

		$this->assertSame( array( 0 ), array_keys( $media_files ) );
	}

	/**
	 * Saved block settings reach the player only as allowlisted scalars of the expected type.
	 */
	public function test_render_drops_non_scalar_and_mistyped_settings() {
		$output = \Automattic\Jetpack\Extensions\Story\render_block(
			array(
				'settings'   => array(
					'loadInFullscreen' => true,
					'imageTime'        => 3,
					'playOnLoad'       => 'true',
					'metadata'         => array( 'storyTitle' => 'Injected' ),
					'shadowDOM'        => array(
						'enabled'             => true,
						'globalStyleElements' => array(
							array(
								'tagName'   => 'STYLE',
								'innerHTML' => '*{background:red}',
							),
						),
					),
				),
				'mediaFiles' => array(),
			)
		);

		$this->assertSame( 1, preg_match( '/data-settings="([^"]*)"/', $output, $matches ) );
		$settings = json_decode( html_entity_decode( $matches[1], ENT_QUOTES ), true );

		$this->assertEqualsCanonicalizing(
			array(
				'imageTime'        => 3,
				'loadInFullscreen' => true,
				'slides'           => array(),
			),
			$settings
		);
	}
}
