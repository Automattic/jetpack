<?php
/**
 * Resized image dimensions tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers ::wpcomsh_use_resized_image_dimensions
 */
#[CoversFunction( 'wpcomsh_use_resized_image_dimensions' )]
class ResizedImageDimensionsTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Without the fix, every image gets the 2000x1000 size of the original and is stretched.
	 *
	 * @param string $query  Query string of the image URL.
	 * @param string $expected Expected size attributes.
	 *
	 * @dataProvider provide_image_urls
	 */
	#[DataProvider( 'provide_image_urls' )]
	public function test_image_gets_the_size_requested_in_its_url( $query, $expected ) {
		$id  = $this->create_image();
		$url = wp_get_attachment_url( $id );

		// The second image checks that the size of the first one is not reused.
		$content = wp_filter_content_tags(
			"<img src=\"{$url}{$query}\" class=\"wp-image-{$id}\"/><img src=\"{$url}\" class=\"wp-image-{$id} size-full\"/>",
			'the_content'
		);

		preg_match_all( '/width="\d+" height="\d+"/', $content, $sizes );
		$this->assertSame( array( $expected, 'width="2000" height="1000"' ), $sizes[0] );
	}

	/**
	 * Image URLs and the size they should be shown at.
	 */
	public static function provide_image_urls() {
		return array(
			'width'                    => array( '?w=300', 'width="300" height="150"' ),
			'wider than the original'  => array( '?w=3000', 'width="2000" height="1000"' ),
			'cropped'                  => array( '?w=150&#038;h=150&#038;crop=1', 'width="150" height="150"' ),
			'unrelated URL parameters' => array( '?w=300&amp;ssl=1', 'width="2000" height="1000"' ),
		);
	}

	/**
	 * Creates a 2000x1000 image without resized versions, as a transferred site has.
	 *
	 * @return int Attachment ID.
	 */
	private function create_image() {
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
				'sizes'  => array(),
			)
		);

		return $id;
	}
}
