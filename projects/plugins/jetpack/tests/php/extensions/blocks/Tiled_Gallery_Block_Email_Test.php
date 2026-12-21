<?php
/**
 * Tiled Gallery Block Email Rendering tests
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/tiled-gallery/tiled-gallery.php';

// Include mock classes for WooCommerce Email Editor helpers
require_once __DIR__ . '/mocks/class-mock-styles-helper.php';
require_once __DIR__ . '/mocks/class-mock-table-wrapper-helper.php';

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tiled Gallery Block Email Rendering tests.
 *
 * These tests verify the render_email function works correctly for various scenarios
 * including valid inputs, security validation, layout styles, and grid generation.
 *
 * @covers Automattic\Jetpack\Extensions\Tiled_Gallery::render_email
 * @covers Automattic\Jetpack\Extensions\Tiled_Gallery::build_columns_layout_content
 * @covers Automattic\Jetpack\Extensions\Tiled_Gallery::group_images_into_columns
 * @covers Automattic\Jetpack\Extensions\Tiled_Gallery::get_balanced_column_widths
 */
#[CoversMethod( Automattic\Jetpack\Extensions\Tiled_Gallery::class, 'render_email' )]
#[CoversMethod( Automattic\Jetpack\Extensions\Tiled_Gallery::class, 'build_columns_layout_content' )]
#[CoversMethod( Automattic\Jetpack\Extensions\Tiled_Gallery::class, 'group_images_into_columns' )]
#[CoversMethod( Automattic\Jetpack\Extensions\Tiled_Gallery::class, 'get_balanced_column_widths' )]
class Tiled_Gallery_Block_Email_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Helper to create a parsed block with test images.
	 *
	 * @param array $attrs Optional custom attributes.
	 * @return array Parsed block structure.
	 */
	private function create_parsed_block_with_attrs( $attrs = array() ) {
		$default_attrs = array(
			'images' => array(
				array(
					'url' => 'http://example.com/test-image-1.jpg',
					'alt' => 'Test Alt Text 1',
					'id'  => 1,
				),
				array(
					'url' => 'http://example.com/test-image-2.jpg',
					'alt' => 'Test Alt Text 2',
					'id'  => 2,
				),
				array(
					'url' => 'http://example.com/test-image-3.jpg',
					'alt' => 'Test Alt Text 3',
					'id'  => 3,
				),
			),
		);

		return array(
			'attrs' => array_merge( $default_attrs, $attrs ),
		);
	}

	/**
	 * Helper to create a rendering context mock.
	 *
	 * @param string $width The width to return from get_layout_width_without_padding.
	 * @return object Mock rendering context.
	 */
	private function create_rendering_context_mock( $width = '600px' ) {
		return new class( $width ) {
			private $width;

			public function __construct( $width ) {
				$this->width = $width;
			}

			public function get_layout_width_without_padding() {
				return $this->width;
			}
		};
	}

	/**
	 * Test render_email with valid images - mosaic layout.
	 */
	public function test_render_email_with_valid_images_mosaic() {
		$parsed_block = $this->create_parsed_block_with_attrs();
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return HTML content
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( '<table', $result );
		$this->assertStringContainsString( '<img', $result );

		// Should contain table-based layout for email compatibility
		$this->assertStringContainsString( 'border-collapse: collapse', $result );

		// Should contain margin styling for email spacing
		$this->assertStringContainsString( 'margin: 16px 0', $result );
	}

	/**
	 * Each layout's rows fill the email width, at pixel sizes Outlook honors; mosaic rows share a height from the aspect ratios.
	 *
	 * @param array  $layout_attrs   Block attributes choosing the layout.
	 * @param string $source         Block attribute the images come from: 'ids' or 'images'.
	 * @param array  $dimensions     Width and height of each image, or null when unknown.
	 * @param array  $expected_sizes Expected width and height attributes of each image.
	 * @param array  $expected_cells Expected width percentage of each image's cell.
	 * @param bool   $expected_crop  Whether the images are cropped with object-fit.
	 * @dataProvider provide_galleries
	 */
	#[DataProvider( 'provide_galleries' )]
	public function test_render_email_sizes_images_to_fit_email_width( $layout_attrs, $source, $dimensions, $expected_sizes, $expected_cells, $expected_crop ) {
		$attrs = $layout_attrs;
		foreach ( $dimensions as $index => $size ) {
			if ( 'images' === $source ) {
				$attrs['images'][] = array(
					'url'    => "http://example.com/photo-$index.jpg",
					'width'  => $size ? $size[0] : null,
					'height' => $size ? $size[1] : null,
				);
				continue;
			}

			$id = self::factory()->attachment->create_object(
				array(
					'file'           => "photo-$index.jpg",
					'post_mime_type' => 'image/jpeg',
				)
			);
			wp_update_attachment_metadata(
				$id,
				array(
					'file'   => "photo-$index.jpg",
					'width'  => $size[0],
					'height' => $size[1],
				)
			);
			$attrs['ids'][] = $id;
		}

		// Square and Circle crop through Photon, so make sure it handles the uploads URL.
		add_filter( 'jetpack_photon_development_mode', '__return_false' );
		add_filter( 'jetpack_photon_skip_for_url', '__return_false' );
		$result = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', array( 'attrs' => $attrs ), $this->create_rendering_context_mock( '740px' ) );
		remove_filter( 'jetpack_photon_development_mode', '__return_false' );
		remove_filter( 'jetpack_photon_skip_for_url', '__return_false' );

		preg_match_all( '/<img [^>]*width="(\d+)"(?: height="(\d+)")?/', $result, $sizes );
		$this->assertSame( $expected_sizes, array_map( null, $sizes[1], $sizes[2] ) );

		// Clients other than Outlook lay the row out from the cell widths: each image plus 4px of padding, out of 740px.
		preg_match_all( '/<td style="width: ([\d.]+)%/', $result, $cells );
		$this->assertSame( $expected_cells, $cells[1] );
		$this->assertSame( $expected_crop, str_contains( $result, 'object-fit' ) );
	}

	/**
	 * Galleries rendered at 740px, where each row's images fill 740px less 4px of cell padding per image.
	 *
	 * @return array
	 */
	public static function provide_galleries() {
		return array(
			// 728px / ( 1.5 + 0.5 + 1.5 ) = 208px tall.
			'landscape and portrait share a row' => array(
				array(),
				'ids',
				array( array( 600, 400 ), array( 400, 800 ), array( 600, 400 ) ),
				array( array( '312', '208' ), array( '104', '208' ), array( '312', '208' ) ),
				array( '42.7027', '14.5946', '42.7027' ),
				false,
			),
			// Each image is alone in its 736px row: the 6:1 panorama is 123px tall, the 3:2 landscapes 491px.
			'a panorama gets a row of its own'   => array(
				array(),
				'ids',
				array( array( 600, 400 ), array( 900, 150 ), array( 600, 400 ) ),
				array( array( '736', '491' ), array( '736', '123' ), array( '736', '491' ) ),
				array( '100', '100', '100' ),
				false,
			),
			// The 3:1 panorama opens the gallery alone at 736px / 3 = 245px tall; the landscapes share 732px at 244px tall.
			'a panorama opens the gallery'       => array(
				array(),
				'ids',
				array( array( 900, 300 ), array( 600, 400 ), array( 600, 400 ) ),
				array( array( '736', '245' ), array( '366', '244' ), array( '366', '244' ) ),
				array( '100', '50', '50' ),
				false,
			),
			// The image without dimensions counts as square, 728px / ( 1.5 + 1 + 1 ) = 208px tall, but gets no height.
			'images attribute, one size unknown' => array(
				array(),
				'images',
				array( array( 600, 400 ), null, array( 500, 500 ) ),
				array( array( '312', '208' ), array( '208', '' ), array( '208', '208' ) ),
				array( '42.7027', '28.6486', '28.6486' ),
				false,
			),
			// The first row takes the odd image; the 1300px square crops fill 736px and 732px / 2.
			'square, 2 columns'                  => array(
				array(
					'className' => 'is-style-square',
					'columns'   => 2,
				),
				'ids',
				array( array( 600, 400 ), array( 600, 400 ), array( 600, 400 ) ),
				array( array( '736', '736' ), array( '366', '366' ), array( '366', '366' ) ),
				array( '100', '50', '50' ),
				true,
			),
			// 728px / 3 leaves 2px over, which the last image takes.
			'circle, 3 columns'                  => array(
				array(
					'className' => 'is-style-circle',
					'columns'   => 3,
				),
				'ids',
				array( array( 600, 400 ), array( 600, 400 ), array( 600, 400 ) ),
				array( array( '242', '242' ), array( '242', '242' ), array( '244', '244' ) ),
				array( '33.2432', '33.2432', '33.5135' ),
				true,
			),
			// Images fill the columns in order; widths from the columns' ratios end them within 2px of 253px.
			'columns, 3 columns'                 => array(
				array(
					'className' => 'is-style-columns',
					'columns'   => 3,
				),
				'ids',
				array( array( 600, 400 ), array( 400, 800 ), array( 600, 400 ), array( 500, 500 ) ),
				array( array( '94', '63' ), array( '94', '188' ), array( '381', '254' ), array( '253', '253' ) ),
				array( '13.2432', '52.027', '34.7297' ),
				false,
			),
			// The 6:1 panorama fills the middle column's share, so only two columns are drawn, ending at 543px and 544px.
			'columns, a panorama empties one'    => array(
				array(
					'className' => 'is-style-columns',
					'columns'   => 3,
				),
				'ids',
				array( array( 500, 500 ), array( 900, 150 ), array( 500, 500 ), array( 500, 500 ) ),
				array( array( '462', '462' ), array( '462', '77' ), array( '270', '270' ), array( '270', '270' ) ),
				array( '62.973', '37.027' ),
				false,
			),
			'columns, fewer images than columns' => array(
				array(
					'className' => 'is-style-columns',
					'columns'   => 3,
				),
				'ids',
				array( array( 250, 500 ), array( 500, 500 ) ),
				array( array( '244', '488' ), array( '488', '488' ) ),
				array( '33.5135', '66.4865' ),
				false,
			),
			// The first column's gaps outgrow its height, so its width would come out negative; it keeps 1px and the row still fits 740px.
			'columns, gaps outgrow first column' => array(
				array(
					'className' => 'is-style-columns',
					'columns'   => 2,
				),
				'ids',
				array( array( 2000, 100 ), array( 2000, 100 ), array( 2000, 100 ), array( 4000, 10 ), array( 4000, 10 ) ),
				array( array( '1', '1' ), array( '1', '1' ), array( '1', '1' ), array( '1', '1' ), array( '731', '2' ) ),
				array( '0.6757', '99.3243' ),
				false,
			),
			// The last column's gaps outgrow its height, so the first would take the whole row; it stops at 731px and leaves the last 1px.
			'columns, gaps outgrow last column'  => array(
				array(
					'className' => 'is-style-columns',
					'columns'   => 2,
				),
				'ids',
				array( array( 4000, 10 ), array( 2000, 100 ), array( 2000, 100 ), array( 2000, 100 ) ),
				array( array( '731', '2' ), array( '1', '1' ), array( '1', '1' ), array( '1', '1' ) ),
				array( '99.3243', '0.6757' ),
				false,
			),
		);
	}

	/**
	 * A square image is cropped through Photon, since a site's own uploads URL ignores resize; one Photon skips gets no height.
	 *
	 * @param bool   $photon_skips    Whether Photon skips the image URL.
	 * @param string $expected_src    Expected image URL.
	 * @param string $expected_height Expected height attribute, or '' for none.
	 * @dataProvider provide_square_image_urls
	 */
	#[DataProvider( 'provide_square_image_urls' )]
	public function test_render_email_crops_square_images_through_photon( $photon_skips, $expected_src, $expected_height ) {
		add_filter( 'jetpack_photon_development_mode', '__return_false' );
		add_filter( 'jetpack_photon_skip_for_url', $photon_skips ? '__return_true' : '__return_false' );
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => 'photo.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);

		$result = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email(
			'',
			array(
				'attrs' => array(
					'ids'       => array( $id ),
					'className' => 'is-style-square',
				),
			),
			$this->create_rendering_context_mock( '740px' )
		);
		remove_filter( 'jetpack_photon_development_mode', '__return_false' );
		remove_filter( 'jetpack_photon_skip_for_url', $photon_skips ? '__return_true' : '__return_false' );

		preg_match( '/<img [^>]*src="([^"]+)" width="(\d+)"(?: height="(\d+)")?/', $result, $image );
		$this->assertSame( array( $expected_src, '736', $expected_height ), array( $image[1], $image[2], $image[3] ?? '' ) );
	}

	/**
	 * Square image URLs Photon handles and skips.
	 *
	 * @return array
	 */
	public static function provide_square_image_urls() {
		return array(
			'self-hosted uploads URL' => array( false, 'https://i0.wp.com/example.org/wp-content/uploads/photo.jpg?resize=1300%2C1300', '736' ),
			'URL Photon skips'        => array( true, 'http://example.org/wp-content/uploads/photo.jpg', '' ),
		);
	}

	/**
	 * Test render_email with square layout style.
	 */
	public function test_render_email_with_square_layout() {
		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'className' => 'is-style-square',
				'columns'   => 2,
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return HTML content with square layout
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( '<table', $result );
		$this->assertStringContainsString( '<img', $result );

		// Should contain table-based layout for email compatibility
		$this->assertStringContainsString( 'border-collapse: collapse', $result );
	}

	/**
	 * Test render_email with circle layout style.
	 */
	public function test_render_email_with_circle_layout() {
		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'className' => 'is-style-circle',
				'columns'   => 3,
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return HTML content with circle styling
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'border-radius:50%', $result );
	}

	/**
	 * Test render_email with columns layout style.
	 */
	public function test_render_email_with_columns_layout() {
		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'className' => 'is-style-columns',
				'columns'   => 2,
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return HTML content with columns layout
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'border-collapse: collapse', $result );
	}

	/**
	 * Test render_email with rounded corners.
	 */
	public function test_render_email_with_rounded_corners() {
		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'roundedCorners' => 10,
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should contain border radius styling
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'border-radius:10px', $result );
	}

	/**
	 * Test render_email with missing attrs.
	 */
	public function test_render_email_with_missing_attrs() {
		$mock_context = $this->create_rendering_context_mock();

		// Test with missing attrs
		$result = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', array( 'not-attrs' => array() ), $mock_context );
		$this->assertSame( '', $result );

		// Test with empty attrs
		$result = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', array( 'attrs' => array() ), $mock_context );
		$this->assertSame( '', $result );
	}

	/**
	 * Test render_email with invalid attachment IDs.
	 */
	public function test_render_email_with_invalid_attachment_ids() {
		$parsed_block = array(
			'attrs' => array(
				'ids' => array( 99999, 99998 ), // Non-existent IDs
			),
		);

		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return empty string when no valid images
		$this->assertSame( '', $result );
	}

	/**
	 * Test render_email with invalid images array.
	 */
	public function test_render_email_with_invalid_images() {
		$parsed_block = array(
			'attrs' => array(
				'images' => array(
					array(
						'url' => '', // Invalid/empty URL
						'alt' => 'Test Alt Text',
						'id'  => 1,
					),
				),
			),
		);

		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return empty string when no valid images
		$this->assertSame( '', $result );
	}

	/**
	 * Test render_email security - column validation.
	 */
	public function test_render_email_security_column_validation() {
		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'columns' => 50, // Excessive number of columns
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should still render (columns should be clamped to max 6)
		$this->assertNotEmpty( $result );
	}

	/**
	 * Test render_email security - border radius validation.
	 */
	public function test_render_email_security_border_radius_validation() {
		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'roundedCorners' => 100, // Excessive border radius
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should render with clamped border radius (max 20px)
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'border-radius:20px', $result );
		$this->assertStringNotContainsString( 'border-radius:100px', $result );
	}

	/**
	 * Test render_email with no link setting (default: none).
	 */
	public function test_render_email_with_no_link() {
		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'linkTo' => 'none',
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return HTML content without any links
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( '<img', $result );
		$this->assertStringNotContainsString( '<a href=', $result );
	}

	/**
	 * Test render_email with media file links.
	 */
	public function test_render_email_with_media_links() {
		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'linkTo' => 'media',
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return HTML content with media file links
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( '<a href="http://example.com/test-image-1.jpg">', $result );
		$this->assertStringContainsString( '<a href="http://example.com/test-image-2.jpg">', $result );
		$this->assertStringContainsString( '<a href="http://example.com/test-image-3.jpg">', $result );
	}

	/**
	 * Test render_email with attachment page links.
	 */
	public function test_render_email_with_attachment_links() {
		// Create test attachments
		$attachment_id_1 = $this->factory()->attachment->create();
		$attachment_id_2 = $this->factory()->attachment->create();
		$attachment_id_3 = $this->factory()->attachment->create();

		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'linkTo' => 'attachment',
				'images' => array(
					array(
						'url' => 'http://example.com/test-image-1.jpg',
						'alt' => 'Test Alt Text 1',
						'id'  => $attachment_id_1,
					),
					array(
						'url' => 'http://example.com/test-image-2.jpg',
						'alt' => 'Test Alt Text 2',
						'id'  => $attachment_id_2,
					),
					array(
						'url' => 'http://example.com/test-image-3.jpg',
						'alt' => 'Test Alt Text 3',
						'id'  => $attachment_id_3,
					),
				),
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return HTML content with attachment page links
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( '<a href=', $result );

		// Check that links contain attachment URLs
		$expected_url_1 = get_permalink( $attachment_id_1 );
		$expected_url_2 = get_permalink( $attachment_id_2 );
		$expected_url_3 = get_permalink( $attachment_id_3 );

		if ( $expected_url_1 ) {
			$this->assertStringContainsString( 'href="' . esc_url( $expected_url_1 ) . '"', $result );
		}
		if ( $expected_url_2 ) {
			$this->assertStringContainsString( 'href="' . esc_url( $expected_url_2 ) . '"', $result );
		}
		if ( $expected_url_3 ) {
			$this->assertStringContainsString( 'href="' . esc_url( $expected_url_3 ) . '"', $result );
		}
	}

	/**
	 * Test render_email with invalid linkTo setting.
	 */
	public function test_render_email_with_invalid_link_setting() {
		$parsed_block = $this->create_parsed_block_with_attrs(
			array(
				'linkTo' => 'invalid-setting',
			)
		);
		$mock_context = $this->create_rendering_context_mock();
		$result       = \Automattic\Jetpack\Extensions\Tiled_Gallery::render_email( '', $parsed_block, $mock_context );

		// Should return HTML content without any links (fallback to no links)
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( '<img', $result );
		$this->assertStringNotContainsString( '<a href=', $result );
	}
}
