<?php
/**
 * Tests for Jetpack_Carousel.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'modules/carousel/jetpack-carousel.php';

/**
 * Class Jetpack_Carousel_Test
 *
 * @covers \Jetpack_Carousel
 */
#[CoversClass( Jetpack_Carousel::class )]
class Jetpack_Carousel_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * The tested instance.
	 *
	 * @var Jetpack_Carousel
	 */
	public $instance;

	/**
	 * Sets up each test.
	 *
	 * @inheritDoc
	 */
	public function set_up() {
		parent::set_up();
		$this->instance = new Jetpack_Carousel();
	}

	/**
	 * Tears down each test.
	 *
	 * @inheritDoc
	 */
	public function tear_down() {
		$GLOBALS['wp_scripts'] = null;
		parent::tear_down();
	}

	/**
	 * Creates an image attachment populated with EXIF image metadata.
	 *
	 * @return WP_Post The attachment post object.
	 */
	private function create_image_attachment_with_exif() {
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => dirname( __DIR__, 2 ) . '/jetpack-icon.jpg',
				'post_parent'    => 0,
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Test Image',
				'post_content'   => 'Test Image Description',
				'post_excerpt'   => 'Test Image Caption',
				'post_status'    => 'publish',
			)
		);

		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'width'      => 100,
				'height'     => 100,
				'file'       => 'jetpack-icon.jpg',
				'image_meta' => array(
					'camera'        => 'JetpackCam',
					'aperture'      => '2.8',
					'focal_length'  => '35',
					'shutter_speed' => '0.005',
					'iso'           => '200',
				),
			)
		);

		return get_post( $attachment_id );
	}

	/**
	 * Gets the test data for test_add_data_img_tags_and_enqueue_assets().
	 *
	 * @return array The test data.
	 */
	public static function get_data_img_tags() {
		return array(
			'amp_gallery_block'                          => array(
				'<figure class="wp-block-gallery columns-3 is-cropped"><ul class="blocks-gallery-grid"><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg" alt="" data-id="8" data-full-url="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg" data-link="https://example.com/?attachment_id=8" class="wp-image-8" srcset="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg 1000wj" sizes="(max-width: 1000px) 100vw, 1000px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-1024x341.jpg" alt="Image Alignment 1200x4002" data-id="1029" data-full-url="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1.jpg" data-link="https://example.com/?attachment_id=1029" class="wp-image-1029" srcset="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-1024x341.jpg 1024w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-300x100.jpg 300w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-768x256.jpg 768w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1.jpg 1200w" sizes="(max-width: 1024px) 100vw, 1024px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg" alt="" data-id="10" data-full-url="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg" data-link="https://example.com/?attachment_id=10" class="wp-image-10" srcset="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg 600w, https://example.com/wp-content/uploads/2020/01/858-600x400-1-300x200.jpg 300w" sizes="(max-width: 600px) 100vw, 600px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-1024x768.jpg" alt="" data-id="549" data-full-url="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1.jpg" data-link="https://example.com/?attachment_id=549" class="wp-image-549" srcset="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-1024x768.jpg 1024w, https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-300x225.jpg 300w" sizes="(max-width: 1024px) 100vw, 1024px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/03/4-150x150-1.jpg" alt="" data-id="571" data-full-url="https://example.com/wp-content/uploads/2020/03/4-150x150-1.jpg" data-link="https://example.com/?attachment_id=571" class="wp-image-571"/></figure></li></ul></figure>',
				true,
				'<figure data-amp-lightbox="true" class="wp-block-gallery columns-3 is-cropped"><ul class="blocks-gallery-grid"><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg" alt="" data-id="8" data-full-url="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg" data-link="https://example.com/?attachment_id=8" class="wp-image-8" srcset="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg 1000wj" sizes="(max-width: 1000px) 100vw, 1000px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-1024x341.jpg" alt="Image Alignment 1200x4002" data-id="1029" data-full-url="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1.jpg" data-link="https://example.com/?attachment_id=1029" class="wp-image-1029" srcset="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-1024x341.jpg 1024w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-300x100.jpg 300w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-768x256.jpg 768w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1.jpg 1200w" sizes="(max-width: 1024px) 100vw, 1024px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg" alt="" data-id="10" data-full-url="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg" data-link="https://example.com/?attachment_id=10" class="wp-image-10" srcset="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg 600w, https://example.com/wp-content/uploads/2020/01/858-600x400-1-300x200.jpg 300w" sizes="(max-width: 600px) 100vw, 600px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-1024x768.jpg" alt="" data-id="549" data-full-url="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1.jpg" data-link="https://example.com/?attachment_id=549" class="wp-image-549" srcset="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-1024x768.jpg 1024w, https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-300x225.jpg 300w" sizes="(max-width: 1024px) 100vw, 1024px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/03/4-150x150-1.jpg" alt="" data-id="571" data-full-url="https://example.com/wp-content/uploads/2020/03/4-150x150-1.jpg" data-link="https://example.com/?attachment_id=571" class="wp-image-571"/></figure></li></ul></figure>',
			),
			'amp_gallery_block_class_preceded_by_other_classes' => array(
				'<figure class="columns-3 is-cropped wp-block-gallery"><ul class="blocks-gallery-grid"><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg" alt="" data-id="8" data-full-url="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg" data-link="https://example.com/?attachment_id=8" class="wp-image-8" srcset="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg 1000wj" sizes="(max-width: 1000px) 100vw, 1000px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-1024x341.jpg" alt="Image Alignment 1200x4002" data-id="1029" data-full-url="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1.jpg" data-link="https://example.com/?attachment_id=1029" class="wp-image-1029" srcset="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-1024x341.jpg 1024w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-300x100.jpg 300w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-768x256.jpg 768w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1.jpg 1200w" sizes="(max-width: 1024px) 100vw, 1024px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg" alt="" data-id="10" data-full-url="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg" data-link="https://example.com/?attachment_id=10" class="wp-image-10" srcset="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg 600w, https://example.com/wp-content/uploads/2020/01/858-600x400-1-300x200.jpg 300w" sizes="(max-width: 600px) 100vw, 600px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-1024x768.jpg" alt="" data-id="549" data-full-url="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1.jpg" data-link="https://example.com/?attachment_id=549" class="wp-image-549" srcset="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-1024x768.jpg 1024w, https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-300x225.jpg 300w" sizes="(max-width: 1024px) 100vw, 1024px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/03/4-150x150-1.jpg" alt="" data-id="571" data-full-url="https://example.com/wp-content/uploads/2020/03/4-150x150-1.jpg" data-link="https://example.com/?attachment_id=571" class="wp-image-571"/></figure></li></ul></figure>',
				true,
				'<figure data-amp-lightbox="true" class="columns-3 is-cropped wp-block-gallery"><ul class="blocks-gallery-grid"><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg" alt="" data-id="8" data-full-url="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg" data-link="https://example.com/?attachment_id=8" class="wp-image-8" srcset="https://example.com/wp-content/uploads/2020/01/568-1000x1000-1.jpg 1000wj" sizes="(max-width: 1000px) 100vw, 1000px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-1024x341.jpg" alt="Image Alignment 1200x4002" data-id="1029" data-full-url="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1.jpg" data-link="https://example.com/?attachment_id=1029" class="wp-image-1029" srcset="https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-1024x341.jpg 1024w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-300x100.jpg 300w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1-768x256.jpg 768w, https://example.com/wp-content/uploads/2013/03/image-alignment-1200x4002-1.jpg 1200w" sizes="(max-width: 1024px) 100vw, 1024px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg" alt="" data-id="10" data-full-url="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg" data-link="https://example.com/?attachment_id=10" class="wp-image-10" srcset="https://example.com/wp-content/uploads/2020/01/858-600x400-1.jpg 600w, https://example.com/wp-content/uploads/2020/01/858-600x400-1-300x200.jpg 300w" sizes="(max-width: 600px) 100vw, 600px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-1024x768.jpg" alt="" data-id="549" data-full-url="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1.jpg" data-link="https://example.com/?attachment_id=549" class="wp-image-549" srcset="https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-1024x768.jpg 1024w, https://example.com/wp-content/uploads/2020/03/448-1600x1200-1-300x225.jpg 300w" sizes="(max-width: 1024px) 100vw, 1024px" /></figure></li><li class="blocks-gallery-item"><figure><img src="https://example.com/wp-content/uploads/2020/03/4-150x150-1.jpg" alt="" data-id="571" data-full-url="https://example.com/wp-content/uploads/2020/03/4-150x150-1.jpg" data-link="https://example.com/?attachment_id=571" class="wp-image-571"/></figure></li></ul></figure>',
			),
			'amp_gallery_shortcode'                      => array(
				'[gallery ids=571,6]',
				true,
				'[gallery amp-lightbox="true" ids=571,6]',
			),
			'amp_gallery_shortcode_more_attributes'      => array(
				'[gallery ids=571,6 icontag="div" captiontag="span"]',
				true,
				'[gallery amp-lightbox="true" ids=571,6 icontag="div" captiontag="span"]',
			),
			'amp_gallery_with_no_id'                     => array(
				'[gallery]',
				true,
			),
			'gallery_shortcode_non_amp_should_be_returned_unchanged' => array(
				'[gallery ids=571,6]',
			),
			'amp_single_image_should_have_lightbox'      => array(
				'<a href="https://example.com/726-300x300-2/"><img src="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg" alt="" class="wp-image-186" srcset="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg 300w, https://example.com/wp-content/uploads/2020/02/726-300x300-1-150x150.jpg 150w" sizes="(max-width: 300px) 100vw, 300px"></a>',
				true,
				'<img src="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg" alt=""  data-amp-lightbox="true" lightbox="true" class="wp-image-186" srcset="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg 300w, https://example.com/wp-content/uploads/2020/02/726-300x300-1-150x150.jpg 150w" sizes="(max-width: 300px) 100vw, 300px">',
			),
			'amp_single_image_should_not_have_lightbox_because_wrapped_in_link_to_media_file' => array(
				'<a href="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg"><img src="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg" alt="" class="wp-image-186" srcset="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg 300w, https://example.com/wp-content/uploads/2020/02/726-300x300-1-150x150.jpg 150w" sizes="(max-width: 300px) 100vw, 300px"></a>',
				true,
			),
			'amp_single_image_should_not_have_lightbox_because_not_wrapped_in_anchor' => array(
				'<img src="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg" alt="" class="wp-image-186" srcset="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg 300w, https://example.com/wp-content/uploads/2020/02/726-300x300-1-150x150.jpg 150w" sizes="(max-width: 300px) 100vw, 300px">',
				true,
				'<img src="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg" alt="" class="wp-image-186" srcset="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg 300w, https://example.com/wp-content/uploads/2020/02/726-300x300-1-150x150.jpg 150w" sizes="(max-width: 300px) 100vw, 300px">',
			),
			'amp_non_image_not_have_amp_lightbox'        => array(
				'<div class="entry-content"><p>This is some content</p><a href="https://example.com">Here is a link</a></div>',
				true,
			),
			'image_non_amp_should_not_have_amp_lightbox' => array(
				'<a href="https://example.com/726-300x300-2/"><img src="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg" alt="" class="wp-image-186" srcset="https://example.com/wp-content/uploads/2020/02/726-300x300-1.jpg 300w, https://example.com/wp-content/uploads/2020/02/726-300x300-1-150x150.jpg 150w" sizes="(max-width: 300px) 100vw, 300px"></a>',
			),
		);
	}

	/**
	 * Test add_data_img_tags_and_enqueue_assets.
	 *
	 * @dataProvider get_data_img_tags
	 * @param string      $content The initial content to be filtered.
	 * @param bool        $is_amp Whether this is an AMP endpoint.
	 * @param string|null $expected The filtered content.
	 */
	#[DataProvider( 'get_data_img_tags' )]
	public function test_add_data_img_tags_and_enqueue_assets( $content, $is_amp = false, $expected = null ) {
		if ( $is_amp ) {
			add_filter( 'jetpack_is_amp_request', '__return_true' );
		}

		if ( null === $expected ) {
			$expected = $content;
		}

		$this->assertEquals(
			$expected,
			$this->instance->add_data_img_tags_and_enqueue_assets( $content )
		);

		// The script should not be enqueued on AMP endpoints.
		if ( $is_amp ) {
			$this->assertFalse( wp_script_is( 'jetpack-carousel' ) );
		}
	}

	/**
	 * Adding the data attributes twice must not add them twice.
	 *
	 * Tiled Gallery output passes through this filter once as
	 * 'jetpack_tiled_galleries_block_content', from inside the block's render
	 * callback, and again as 'the_content' when single image galleries are enabled.
	 * Both hooks see the same markup, so without a guard every carousel data-*
	 * attribute is emitted twice. See JETPACK-1990.
	 */
	public function test_add_data_img_tags_and_enqueue_assets_is_idempotent() {
		$attachment = $this->create_image_attachment_with_exif();
		$content    = '<div class="tiled-gallery__item"><img alt="" data-id="' . $attachment->ID
			. '" data-height="100" data-width="100" src="https://example.com/jetpack-icon.jpg" /></div>';

		$once  = $this->instance->add_data_img_tags_and_enqueue_assets( $content );
		$twice = $this->instance->add_data_img_tags_and_enqueue_assets( $once );

		$this->assertSame( 1, substr_count( $once, 'data-attachment-id=' ) );
		$this->assertSame( $once, $twice );
	}

	/**
	 * Gets galleries rendered through each container path.
	 *
	 * @return array
	 */
	public static function get_gallery_containers() {
		return array(
			'tiled gallery block'     => array( 'jetpack/tiled-gallery', '<div class="wp-block-jetpack-tiled-gallery"></div>' ),
			'gallery shortcode style' => array( null, '<div id="gallery-1" class="gallery"></div>' ),
		);
	}

	/**
	 * A homepage on a site with no posts has no global post, but its galleries must still open the carousel (JETPACK-1255).
	 *
	 * @dataProvider get_gallery_containers
	 * @param string|null $block_name The block being rendered, or null for the gallery shortcode.
	 * @param string      $html       The gallery's rendered HTML.
	 */
	#[DataProvider( 'get_gallery_containers' )]
	public function test_container_gets_carousel_data_without_global_post( $block_name, $html ) {
		$this->go_to( home_url( '/' ) );
		$this->assertNull( $GLOBALS['post'] );

		$output = null === $block_name
			? $this->instance->add_data_to_container( $html )
			: $this->instance->filter_gallery_block_render( $html, array( 'blockName' => $block_name ) );

		$this->assertSame( 1, preg_match( "/data-carousel-extra='([^']+)'/", $output, $matches ) );
		$this->assertSame(
			array(
				'blog_id'   => get_current_blog_id(),
				'permalink' => home_url( '/' ),
			),
			json_decode( html_entity_decode( $matches[1], ENT_QUOTES ), true )
		);
	}

	/**
	 * When the EXIF display option is enabled (the default), add_data_to_images()
	 * should include the data-image-meta attribute.
	 */
	public function test_add_data_to_images_includes_image_meta_when_exif_enabled() {
		update_option( 'carousel_display_exif', 1 );
		$attachment = $this->create_image_attachment_with_exif();

		$attr = $this->instance->add_data_to_images( array(), $attachment );

		$this->assertArrayHasKey( 'data-image-meta', $attr );
		$this->assertStringContainsString( 'JetpackCam', $attr['data-image-meta'] );
		$this->assertArrayHasKey( 'data-attachment-id', $attr );
	}

	/**
	 * When the EXIF display option is disabled, add_data_to_images() should NOT
	 * include the data-image-meta attribute, while still emitting the other
	 * data-* attributes the carousel modal relies on.
	 */
	public function test_add_data_to_images_omits_image_meta_when_exif_disabled() {
		update_option( 'carousel_display_exif', 0 );
		$attachment = $this->create_image_attachment_with_exif();

		$attr = $this->instance->add_data_to_images( array(), $attachment );

		$this->assertArrayNotHasKey( 'data-image-meta', $attr );
		// Other attributes the modal needs must still be present.
		$this->assertArrayHasKey( 'data-attachment-id', $attr );
		$this->assertArrayHasKey( 'data-permalink', $attr );
		$this->assertArrayHasKey( 'data-image-title', $attr );
	}

	/**
	 * An attachment with no comments should not carry a data-comments-count attribute,
	 * so galleries without comments pay nothing for it.
	 */
	public function test_add_data_to_images_omits_comments_count_when_there_are_none() {
		$attachment = $this->create_image_attachment_with_exif();

		$attr = $this->instance->add_data_to_images( array(), $attachment );

		$this->assertArrayNotHasKey( 'data-comments-count', $attr );
	}

	/**
	 * The carousel shows its "has comments" badge from this attribute, so it must
	 * carry the attachment's approved comment count.
	 */
	public function test_add_data_to_images_includes_comments_count() {
		$attachment = $this->create_image_attachment_with_exif();

		self::factory()->comment->create_post_comments( $attachment->ID, 2 );

		$attr = $this->instance->add_data_to_images( array(), get_post( $attachment->ID ) );

		$this->assertArrayHasKey( 'data-comments-count', $attr );
		$this->assertSame( 2, $attr['data-comments-count'] );
	}

	/**
	 * Empty strings and numeric zeroes are never rendered in the EXIF panel, so they
	 * should not be serialised into the page either.
	 */
	public function test_add_data_to_images_strips_empty_image_meta_values() {
		update_option( 'carousel_display_exif', 1 );
		$attachment = $this->create_image_attachment_with_exif();

		wp_update_attachment_metadata(
			$attachment->ID,
			array(
				'width'      => 100,
				'height'     => 100,
				'file'       => 'jetpack-icon.jpg',
				'image_meta' => array(
					'camera'        => 'JetpackCam',
					'aperture'      => '0',
					'focal_length'  => '0',
					'shutter_speed' => '0',
					'iso'           => '0',
					'credit'        => '',
					'copyright'     => '',
					'orientation'   => '1',
				),
			)
		);

		$attr = $this->instance->add_data_to_images( array(), $attachment );
		$meta = json_decode( html_entity_decode( $attr['data-image-meta'], ENT_QUOTES ), true );

		$this->assertSame(
			array(
				'camera'      => 'JetpackCam',
				'orientation' => '1',
			),
			$meta
		);
	}

	/**
	 * When every metadata value is empty there is nothing to show, so the attribute
	 * should be dropped rather than emitted full of zeroes.
	 */
	public function test_add_data_to_images_omits_image_meta_when_all_values_are_empty() {
		update_option( 'carousel_display_exif', 1 );
		$attachment = $this->create_image_attachment_with_exif();

		wp_update_attachment_metadata(
			$attachment->ID,
			array(
				'width'      => 100,
				'height'     => 100,
				'file'       => 'jetpack-icon.jpg',
				'image_meta' => array(
					'camera'        => '',
					'aperture'      => '0',
					'focal_length'  => '0',
					'shutter_speed' => '0.0',
					'iso'           => '0',
				),
			)
		);

		$attr = $this->instance->add_data_to_images( array(), $attachment );

		$this->assertArrayNotHasKey( 'data-image-meta', $attr );
	}

	/**
	 * Enqueues the carousel assets and returns the script data WordPress will print.
	 *
	 * @return string The localized jetpackCarouselStrings script.
	 */
	private function get_localized_carousel_strings() {
		$GLOBALS['wp_scripts'] = null;
		$this->instance->enqueue_assets();

		return (string) wp_scripts()->get_data( 'jetpack-carousel', 'data' );
	}

	/**
	 * With the comments area turned off, nothing reads the loading text, so it must not reach the page.
	 */
	public function test_enqueue_assets_omits_loading_comments_string_when_comments_disabled() {
		update_option( 'carousel_display_comments', 0 );

		$this->assertStringNotContainsString( 'Loading Comments', $this->get_localized_carousel_strings() );
	}

	/**
	 * With the comments area turned on, the loading text is still passed to the page.
	 */
	public function test_enqueue_assets_includes_loading_comments_string_when_comments_enabled() {
		update_option( 'carousel_display_comments', 1 );

		$this->assertStringContainsString( '"loading_comments":"Loading Comments..."', $this->get_localized_carousel_strings() );
	}

	/**
	 * The login URL reaches the page only when the login link that uses it does.
	 *
	 * @dataProvider provide_login_url_cases
	 *
	 * @param int  $display_comments      Value of the carousel_display_comments option.
	 * @param int  $comment_registration  Value of the comment_registration option.
	 * @param bool $logged_in             Whether the visitor is logged in.
	 * @param bool $filter_shows_comments Whether a filter turns the comments area on.
	 * @param bool $expected              Whether the login link and URL are expected.
	 */
	#[DataProvider( 'provide_login_url_cases' )]
	public function test_login_url_is_only_included_with_the_login_link( $display_comments, $comment_registration, $logged_in, $filter_shows_comments, $expected ) {
		update_option( 'carousel_display_comments', $display_comments );
		update_option( 'comment_registration', $comment_registration );
		wp_set_current_user( $logged_in ? self::factory()->user->create() : 0 );
		if ( $filter_shows_comments ) {
			add_filter(
				'jp_carousel_localize_strings',
				static function ( $strings ) {
					$strings['display_comments'] = 1;
					return $strings;
				}
			);
		}

		$strings = $this->get_localized_carousel_strings();
		ob_start();
		$this->instance->add_carousel_skeleton();
		$skeleton = ob_get_clean();

		$this->assertSame( $expected, str_contains( $skeleton, 'jp-carousel-comment-login' ) );
		$this->assertSame( $expected, str_contains( $strings, '"login_url"' ) );
	}

	/**
	 * Data provider for test_login_url_is_only_included_with_the_login_link.
	 *
	 * @return array[]
	 */
	public static function provide_login_url_cases() {
		return array(
			'logged out, login required'          => array( 1, 1, false, false, true ),
			'logged out, anyone can comment'      => array( 1, 0, false, false, false ),
			'logged in, login required'           => array( 1, 1, true, false, false ),
			'comments area off'                   => array( 0, 1, false, false, false ),
			'comments area turned on by a filter' => array( 0, 1, false, true, true ),
		);
	}

	/**
	 * The skeleton's loading element is only rendered when the comments area is turned on.
	 */
	public function test_add_carousel_skeleton_renders_loading_comments_only_when_comments_enabled() {
		update_option( 'carousel_display_comments', 1 );
		$this->get_localized_carousel_strings();
		ob_start();
		$this->instance->add_carousel_skeleton();
		$enabled = ob_get_clean();

		update_option( 'carousel_display_comments', 0 );
		$this->instance = new Jetpack_Carousel();
		$this->get_localized_carousel_strings();
		ob_start();
		$this->instance->add_carousel_skeleton();
		$disabled = ob_get_clean();

		$this->assertStringContainsString( '<span>Loading Comments...</span>', $enabled );
		$this->assertStringNotContainsString( 'Loading Comments', $disabled );
	}

	/**
	 * A filter can turn the comments area on while the option is off; the skeleton still needs its loading text.
	 */
	public function test_add_carousel_skeleton_renders_loading_comments_when_filter_enables_comments() {
		update_option( 'carousel_display_comments', 0 );
		$force_comments = static function ( $strings ) {
			$strings['display_comments'] = 1;
			return $strings;
		};
		add_filter( 'jp_carousel_localize_strings', $force_comments );
		$this->get_localized_carousel_strings();
		ob_start();
		$this->instance->add_carousel_skeleton();
		$output = ob_get_clean();
		remove_filter( 'jp_carousel_localize_strings', $force_comments );

		$this->assertStringContainsString( '<span>Loading Comments...</span>', $output );
	}

	/**
	 * Overlay icons are decorative, so scanners must not flag them as images missing alt text.
	 */
	public function test_add_carousel_skeleton_hides_every_svg_from_assistive_technology() {
		update_option( 'carousel_display_comments', 1 );
		$this->get_localized_carousel_strings();
		ob_start();
		$this->instance->add_carousel_skeleton();
		$output = ob_get_clean();

		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$dom->loadHTML( $output );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$svgs = $dom->getElementsByTagName( 'svg' );
		$this->assertGreaterThanOrEqual( 6, $svgs->length );
		foreach ( $svgs as $svg ) {
			$this->assertSame( 'true', $svg->getAttribute( 'aria-hidden' ) );
			$this->assertSame( 'false', $svg->getAttribute( 'focusable' ) );
		}
	}
}
