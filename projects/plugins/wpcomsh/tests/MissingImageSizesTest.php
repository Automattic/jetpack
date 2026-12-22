<?php
/**
 * Missing image sizes tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers ::wpcomsh_add_missing_image_sizes
 */
#[CoversFunction( 'wpcomsh_add_missing_image_sizes' )]
class MissingImageSizesTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Without sizes, the browser can only load the file in `src`.
	 */
	public function test_transferred_image_gets_a_srcset_at_its_chosen_size() {
		$this->skip_on_private_site();

		$id  = $this->create_image( array() );
		$url = wp_get_attachment_url( $id );

		$content = wp_filter_content_tags( "<img src=\"{$url}?w=300\" class=\"wp-image-{$id}\"/>", 'the_content' );

		$this->assertStringContainsString( 'width="300" height="150"', $content );
		$this->assertStringContainsString( 'photo-300x150.jpg 300w', $content );
		$this->assertStringContainsString( 'photo-1024x512.jpg 1024w', $content );
		$this->assertStringContainsString( '(max-width: 300px) 100vw, 300px"', $content );
	}

	/**
	 * The editor builds the Resolution setting from the sizes in the REST response.
	 */
	public function test_rest_response_lists_the_sizes_of_a_transferred_image() {
		$this->skip_on_private_site();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->create_image( array() );

		$sizes = rest_do_request( "/wp/v2/media/{$id}" )->get_data()['media_details']['sizes'];

		$this->assertStringEndsWith( '/photo-300x150.jpg', $sizes['medium']['source_url'] );
		$this->assertStringEndsWith( '/photo-150x150.jpg', $sizes['thumbnail']['source_url'] );
	}

	/**
	 * A plugin filtering `image_resize_dimensions` triggered "Undefined array key 4" and wrote sizes without dimensions.
	 *
	 * @param mixed $dimensions What the filter returns.
	 *
	 * @dataProvider data_unexpected_resize_dimensions
	 */
	#[DataProvider( 'data_unexpected_resize_dimensions' )]
	public function test_unexpected_resize_dimensions_add_no_sizes( $dimensions ) {
		$this->skip_on_private_site();

		add_filter(
			'image_resize_dimensions',
			function () use ( $dimensions ) {
				return $dimensions;
			}
		);

		$this->assertSame( array(), wp_get_attachment_metadata( $this->create_image( array() ) )['sizes'] );
	}

	/**
	 * Data provider for test_unexpected_resize_dimensions_add_no_sizes.
	 *
	 * @return array
	 */
	public static function data_unexpected_resize_dimensions() {
		return array(
			'short array'    => array( array( 0, 0, 0, 0 ) ),
			'true'           => array( true ),
			'text width'     => array( array( 0, 0, 0, 0, 'wide', 150, 2000, 1000 ) ),
			'negative width' => array( array( 0, 0, 0, 0, -300, 150, 2000, 1000 ) ),
			'array width'    => array( array( 0, 0, 0, 0, array( 300 ), 150, 2000, 1000 ) ),
		);
	}

	/**
	 * Sizes recorded on upload can differ from the current settings, and their files are already in use.
	 */
	public function test_recorded_sizes_are_kept() {
		$sizes = array(
			'medium' => array(
				'file'      => 'photo-250x125.jpg',
				'width'     => 250,
				'height'    => 125,
				'mime-type' => 'image/jpeg',
			),
		);

		$this->assertSame( $sizes, wp_get_attachment_metadata( $this->create_image( $sizes ) )['sizes'] );
	}

	/**
	 * The transfer clears the icon's sizes because resized icons can be missing.
	 */
	public function test_site_icon_still_uses_the_full_size_file() {
		$id = $this->create_image( array() );
		update_option( 'site_icon', $id );

		$this->assertStringEndsWith( '/photo.jpg', get_site_icon_url( 32 ) );
	}

	/**
	 * Private sites get no sizes, and the WP Cloud test site is private.
	 */
	private function skip_on_private_site() {
		if ( \Private_Site\site_is_private() ) {
			$this->markTestSkipped( 'Missing sizes are only filled in on public sites.' );
		}
	}

	/**
	 * Creates a 2000x1000 image.
	 *
	 * @param array $sizes Recorded sizes.
	 * @return int Attachment ID.
	 */
	private function create_image( $sizes ) {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/photo.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'width'  => 2000,
				'height' => 1000,
				'file'   => '2026/12/photo.jpg',
				'sizes'  => $sizes,
			)
		);

		return $id;
	}
}
