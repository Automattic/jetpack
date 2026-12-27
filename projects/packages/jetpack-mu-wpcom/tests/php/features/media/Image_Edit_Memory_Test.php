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
 * Tests both editors with a 1 GB limit. A 12000x12000 bitmap takes about 550 MB.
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
		$this->memory_limit = (string) ini_set( 'memory_limit', '1024M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed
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
			'large crop'             => array( 12000, 'image/jpeg', array( $crop( 97 ) ), false ),
			'small crop'             => array( 12000, 'image/jpeg', array( $crop( 20 ) ), true ),
			'rotation'               => array( 12000, 'image/jpeg', array( $rotate( 90 ) ), false ),
			'rotation, then crop'    => array( 12000, 'image/jpeg', array( $rotate( 90 ), $crop( 20 ) ), false ),
			'crop, then rotation'    => array( 12000, 'image/jpeg', array( $crop( 20 ), $rotate( 90 ) ), true ),
			'flip'                   => array( 12000, 'image/jpeg', array( $flip ), true ),
			'too large to open'      => array( 17000, 'image/jpeg', array( $crop( 1 ) ), false ),
			'JPEG that fits'         => array( 9500, 'image/jpeg', array( $rotate( 90 ) ), true ),
			'slanted, so larger'     => array( 9500, 'image/jpeg', array( $rotate( 45 ) ), false ),
			'PNG, which is reopened' => array( 9500, 'image/png', array( $rotate( 90 ) ), false ),
		);
	}

	/**
	 * @dataProvider data_edits
	 *
	 * @param int    $side  Width and height of the image.
	 * @param string $type  Its type.
	 * @param array  $edits Each edit, for the block editor and for wp-admin.
	 * @param bool   $fits  Whether the edits fit in memory.
	 */
	#[DataProvider( 'data_edits' )]
	public function test_refuses_only_edits_that_do_not_fit( $side, $type, $edits, $fits ) {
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

		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action']  = 'imgedit-preview';
		$_REQUEST['history'] = wp_slash( wp_json_encode( array_column( $edits, 1 ), JSON_UNESCAPED_SLASHES ) );
		$admin               = apply_filters( 'load_image_to_edit_path', 'image.jpg', $id, 'full' );

		$this->assertSame( $fits, ! $rest instanceof WP_Error );
		$this->assertSame( $fits ? 'image.jpg' : false, $admin );
	}
}
