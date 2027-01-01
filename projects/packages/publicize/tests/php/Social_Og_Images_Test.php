<?php
/**
 * Tests for Publicize_Base::add_jetpack_social_og_images().
 *
 * @package automattic/jetpack-publicize
 */

namespace Automattic\Jetpack\Publicize;

use Automattic\Jetpack\Current_Plan;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Publicize\Publicize_Base::add_jetpack_social_og_images
 */
#[CoversMethod( Publicize_Base::class, 'add_jetpack_social_og_images' )]
class Social_Og_Images_Test extends BaseTestCase {

	/**
	 * ID of the post being viewed.
	 *
	 * @var int
	 */
	private $post_id;

	/**
	 * Main query before the test.
	 *
	 * @var \WP_Query|null
	 */
	private $original_wp_query;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'wp_get_attachment_image_src', array( $this, 'filter_attachment_image_src' ) );
		add_post_type_support( 'post', 'publicize' );

		$this->post_id = wp_insert_post(
			array(
				'post_title'  => 'Post',
				'post_status' => 'publish',
			)
		);

		$this->original_wp_query          = $GLOBALS['wp_query'] ?? null;
		$GLOBALS['post']                  = get_post( $this->post_id );
		$GLOBALS['wp_query']              = new \WP_Query();
		$GLOBALS['wp_query']->is_singular = true;
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'wp_get_attachment_image_src', array( $this, 'filter_attachment_image_src' ) );
		remove_post_type_support( 'post', 'publicize' );
		$GLOBALS['wp_query'] = $this->original_wp_query;
		unset( $GLOBALS['post'] );
		self::reset_active_plan_cache();

		parent::tear_down();
	}

	/**
	 * Return a fixed source for every attachment.
	 *
	 * @return array Attachment image source.
	 */
	public function filter_attachment_image_src() {
		return array( 'https://example.com/card.jpg', 1200, 630, false );
	}

	/**
	 * Test that the alt tags describe the attached image.
	 *
	 * @dataProvider provide_original_tags
	 *
	 * @param array $tags Tags of the original image.
	 */
	#[DataProvider( 'provide_original_tags' )]
	public function test_attached_image_uses_its_own_alt_text( $tags ) {
		$this->attach_image( 'CARD ALT' );

		$tags = ( new Publicize() )->add_jetpack_social_og_images( $tags );

		$this->assertSame( 'https://example.com/card.jpg', $tags['og:image'] );
		$this->assertSame( 'CARD ALT', $tags['og:image:alt'] );
		$this->assertSame( 'https://example.com/card.jpg', $tags['twitter:image'] );
		$this->assertSame( 'CARD ALT', $tags['twitter:image:alt'] );
	}

	/**
	 * Test that the alt tags of the original image are removed when the attached image has no alt text.
	 *
	 * @dataProvider provide_original_tags
	 *
	 * @param array $tags Tags of the original image.
	 */
	#[DataProvider( 'provide_original_tags' )]
	public function test_attached_image_without_alt_text_has_no_alt_tags( $tags ) {
		$this->attach_image( '' );

		$tags = ( new Publicize() )->add_jetpack_social_og_images( $tags );

		$this->assertSame( 'https://example.com/card.jpg', $tags['og:image'] );
		$this->assertArrayNotHasKey( 'og:image:alt', $tags );
		$this->assertArrayNotHasKey( 'twitter:image:alt', $tags );
	}

	/**
	 * Data provider with the tags of the original image.
	 *
	 * @return array
	 */
	public static function provide_original_tags() {
		return array(
			'original image with alt text'    => array( self::get_original_tags() ),
			'original image without alt text' => array(
				array(
					'og:image'      => 'https://example.com/featured.jpg',
					'og:image:alt'  => '',
					'twitter:image' => 'https://example.com/featured.jpg',
				),
			),
			'no original image'               => array( array() ),
		);
	}

	/**
	 * Test that a long alt text is only shortened for Twitter.
	 */
	public function test_long_alt_text_is_shortened_for_twitter() {
		$this->attach_image( str_repeat( 'é', 500 ) );

		$tags = ( new Publicize() )->add_jetpack_social_og_images( self::get_original_tags() );

		$this->assertSame( str_repeat( 'é', 500 ), $tags['og:image:alt'] );
		$this->assertSame( str_repeat( 'é', 420 ), $tags['twitter:image:alt'] );
	}

	/**
	 * Test that a generated image does not keep the alt text of the original image.
	 */
	public function test_generated_image_does_not_keep_the_original_alt_text() {
		update_post_meta(
			$this->post_id,
			Publicize_Base::POST_JETPACK_SOCIAL_OPTIONS,
			array(
				'image_generator_settings' => array(
					'enabled' => true,
					'token'   => 'test-token',
				),
			)
		);

		$tags = ( new Publicize() )->add_jetpack_social_og_images( self::get_original_tags() );

		$this->assertStringContainsString( 'test-token', $tags['og:image'] );
		$this->assertArrayNotHasKey( 'og:image:alt', $tags );
		$this->assertArrayNotHasKey( 'twitter:image:alt', $tags );
	}

	/**
	 * Test that a crop of the featured image keeps its alt text.
	 */
	public function test_featured_image_crop_keeps_its_alt_text() {
		$plan                       = Current_Plan::PLAN_DATA['free'];
		$plan['features']['active'] = array( 'social-image-focal-point' );
		update_option( Current_Plan::PLAN_OPTION, $plan, true );
		self::reset_active_plan_cache();

		$attachment_id = $this->create_image( 'FEATURED ALT' );
		update_post_meta(
			$attachment_id,
			Publicize_Base::ATTACHMENT_IMAGE_FOCAL_POINT,
			array(
				'x' => 0.75,
				'y' => 0.5,
			)
		);
		update_post_meta( $this->post_id, '_thumbnail_id', $attachment_id );

		$tags = ( new Publicize() )->add_jetpack_social_og_images( self::get_original_tags() );

		$this->assertStringContainsString( 'crop=', $tags['og:image'] );
		$this->assertSame( 'FEATURED ALT', $tags['og:image:alt'] );
		$this->assertSame( 'FEATURED ALT', $tags['twitter:image:alt'] );
	}

	/**
	 * Get the tags of an original image with alt text.
	 *
	 * @return array
	 */
	private static function get_original_tags() {
		return array(
			'og:image'          => 'https://example.com/featured.jpg',
			'og:image:alt'      => 'FEATURED ALT',
			'twitter:image'     => 'https://example.com/featured.jpg',
			'twitter:image:alt' => 'FEATURED ALT',
		);
	}

	/**
	 * Choose an image as the social image of the post.
	 *
	 * @param string $alt Alt text of the image.
	 */
	private function attach_image( $alt ) {
		update_post_meta(
			$this->post_id,
			Publicize_Base::POST_JETPACK_SOCIAL_OPTIONS,
			array( 'attached_media' => array( array( 'id' => $this->create_image( $alt ) ) ) )
		);
	}

	/**
	 * Create an image attachment.
	 *
	 * @param string $alt Alt text of the image.
	 * @return int Attachment ID.
	 */
	private function create_image( $alt ) {
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Image',
				'post_status'    => 'inherit',
			)
		);

		update_post_meta( $attachment_id, '_wp_attached_file', '2026/12/image.jpg' );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'width'  => 3000,
				'height' => 1050,
				'file'   => '2026/12/image.jpg',
			)
		);

		return $attachment_id;
	}

	/**
	 * Force the next `Current_Plan::get()` to re-read from the option store.
	 */
	private static function reset_active_plan_cache() {
		$property = ( new \ReflectionClass( Current_Plan::class ) )->getProperty( 'active_plan_cache' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, null );
	}
}
