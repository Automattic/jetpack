<?php
/**
 * Tests for refusing image edits that would run out of memory.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_Error;
use WP_REST_Request;

require_once ABSPATH . 'wp-admin/includes/image-edit.php';
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/media/image-edit-memory.php';

/**
 * Tests both editors with 970 MB free. A 12000x12000 bitmap takes about 550 MB.
 */
class Image_Edit_Memory_Test extends \WorDBless\BaseTestCase {

	/**
	 * The limit to restore.
	 *
	 * @var string
	 */
	private $memory_limit;

	public function set_up() {
		parent::set_up();
		// Core raises the limit to this only from a lower one. Otherwise it uses the one PHP started with, often unlimited.
		add_filter( 'image_memory_limit', fn() => (string) ( memory_get_usage() + 970 * MB_IN_BYTES ) );
		$this->memory_limit = (string) ini_set( 'memory_limit', '512M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed
	}

	public function tear_down() {
		ini_set( 'memory_limit', $this->memory_limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed
		unset( $_REQUEST['action'], $_REQUEST['history'] );
		parent::tear_down();
	}

	/**
	 * Edits as the block editor and wp-admin send them. The wp-admin preview of these images is 600 pixels wide.
	 *
	 * @return array
	 */
	public static function data_edits() {
		$crop   = fn( $percent ) => array(
			array(
				'type' => 'crop',
				'args' => array(
					'left'   => 0,
					'top'    => 0,
					'width'  => $percent,
					'height' => $percent,
				),
			),
			array(
				'c' => array(
					'x' => 0,
					'y' => 0,
					'w' => 6 * $percent,
					'h' => 6 * $percent,
				),
			),
		);
		$rotate = fn( $angle ) => array(
			array(
				'type' => 'rotate',
				'args' => array( 'angle' => $angle ),
			),
			array( 'r' => $angle ),
		);
		$flip   = array(
			array(
				'type' => 'flip',
				'args' => array( 'flip' => array( 'horizontal' => true ) ),
			),
			array( 'f' => 2 ),
		);

		return array(
			'large crop'                => array( 12000, 'image/jpeg', array( $crop( 97 ) ), false ),
			'small crop'                => array( 12000, 'image/jpeg', array( $crop( 20 ) ), true ),
			'rotation'                  => array( 12000, 'image/jpeg', array( $rotate( 90 ) ), false ),
			'rotation, then crop'       => array( 12000, 'image/jpeg', array( $rotate( 90 ), $crop( 20 ) ), false ),
			'crop, then rotation'       => array( 12000, 'image/jpeg', array( $crop( 20 ), $rotate( 90 ) ), true ),
			'flip'                      => array( 12000, 'image/jpeg', array( $flip ), true ),
			'too large to open'         => array( 17000, 'image/jpeg', array( $crop( 1 ) ), false ),
			'JPEG that fits'            => array( 9500, 'image/jpeg', array( $rotate( 90 ) ), true ),
			'slanted, so larger'        => array( 9500, 'image/jpeg', array( $rotate( 45 ) ), false ),
			'PNG, reopened over REST'   => array( 9500, 'image/png', array( $rotate( 90 ) ), false, true ),
			'PNG rotated, then cropped' => array( 9500, 'image/png', array( $rotate( 90 ), $crop( 20 ) ), true ),
			'PNG too large to decode'   => array( 12000, 'image/png', array( $crop( 1 ) ), false ),
		);
	}

	/**
	 * @dataProvider data_edits
	 *
	 * @param int    $side  Width and height of the image.
	 * @param string $type  Its type.
	 * @param array  $edits Each edit, for the block editor and for wp-admin.
	 * @param bool   $fits  Whether the edits fit in memory in the block editor.
	 * @param bool   $fits_admin Whether they fit in wp-admin, if that differs.
	 */
	#[DataProvider( 'data_edits' )]
	public function test_refuses_only_edits_that_do_not_fit( $side, $type, $edits, $fits, $fits_admin = null ) {
		$id = wp_insert_attachment( array( 'post_mime_type' => $type ) );
		wp_update_attachment_metadata(
			$id,
			array(
				'width'  => $side,
				'height' => $side,
			)
		);

		$request = new WP_REST_Request( 'POST', "/wp/v2/media/$id/edit" );
		$request->set_param( 'id', $id );
		$request->set_param( 'modifiers', array_column( $edits, 0 ) );
		$rest = apply_filters( 'rest_dispatch_request', null, $request, '', array() );

		ini_set( 'memory_limit', '512M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action']  = 'imgedit-preview';
		$_REQUEST['history'] = wp_slash( wp_json_encode( array_column( $edits, 1 ), JSON_UNESCAPED_SLASHES ) );
		$admin               = apply_filters( 'load_image_to_edit_path', 'image.jpg', $id, 'full' );

		$this->assertSame( $fits, ! $rest instanceof WP_Error );
		$this->assertSame( $fits_admin ?? $fits ? 'image.jpg' : false, $admin );
	}

	/**
	 * The block editor edits the original upload, not the scaled copy that the metadata describes.
	 */
	public function test_block_editor_measures_the_original_upload() {
		$name = uniqid() . '.png';
		$file = get_temp_dir() . $name;
		// Only the header is needed to read the size.
		file_put_contents( $file, "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . 'IHDR' . pack( 'NN', 12000, 12000 ) . "\x08\x02\0\0\0" . pack( 'N', 0 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png' ), get_temp_dir() . 'scaled.png' );
		wp_update_attachment_metadata(
			$id,
			array(
				'width'          => 2560,
				'height'         => 2560,
				'original_image' => $name,
			)
		);

		$request = new WP_REST_Request( 'POST', "/wp/v2/media/$id/edit" );
		$request->set_param( 'id', $id );
		$request->set_param(
			'modifiers',
			array(
				array(
					'type' => 'rotate',
					'args' => array( 'angle' => 90 ),
				),
			)
		);
		$result = apply_filters( 'rest_dispatch_request', null, $request, '', array() );
		wp_delete_file( $file );

		$this->assertInstanceOf( WP_Error::class, $result );
	}
}
