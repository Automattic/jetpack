<?php
/**
 * Tests for the WordPress.com GD image editor.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresFunction;
use WP_Error;
use WP_Image_Editor;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/media/ai-marker-image-editor.php';
require_once __DIR__ . '/trait-fake-ai-marker-tools.php';

/**
 * Uses fake exiftool and c2patool scripts, so the tests need neither tool.
 *
 * @requires function imagejpeg
 */
#[RequiresFunction( 'imagejpeg' )]
class Jetpack_WPCOM_Image_Editor_GD_Test extends \WorDBless\BaseTestCase {
	use Fake_AI_Marker_Tools;

	const AI_MARKER = 'http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia';

	const CAMERA = 'http://cv.iptc.org/newscodes/digitalsourcetype/digitalCapture';

	const COMPOSITE = 'http://cv.iptc.org/newscodes/digitalsourcetype/compositeWithTrainedAlgorithmicMedia';

	const SYNTHETIC = 'http://cv.iptc.org/newscodes/digitalsourcetype/compositeSynthetic';

	/**
	 * An image whose active manifest has an AI ingredient, signed with c2patool's test certificate.
	 */
	const C2PA_FIXTURE = __DIR__ . '/fixtures/c2pa-ai-composite.jpg';

	/**
	 * Values the editor sent to jetpack_bump_stats_extras.
	 *
	 * @var string[]
	 */
	private $stats = array();

	/**
	 * Errors the editor sent to Logstash, as array( message, extra ).
	 *
	 * @var array[]
	 */
	private $logged = array();

	/**
	 * Path download_url() wrote to, when a test mocks the download.
	 *
	 * @var string
	 */
	private $downloaded;

	/**
	 * Keeps real tools and Imagick out of the tests.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'jetpack_wpcom_ai_marker_tool_path', '__return_empty_string' );
		add_filter(
			'wp_image_editors',
			function ( $editors ) {
				return array_values( array_diff( $editors, array( 'WP_Image_Editor_Imagick' ) ) );
			},
			5
		);
		add_action(
			'jetpack_bump_stats_extras',
			function ( $name, $value ) {
				if ( 'image_editor_ai_marker' === $name ) {
					$this->stats[] = $value;
				}
			},
			10,
			2
		);
		add_filter(
			'jetpack_wpcom_ai_marker_log_enabled',
			function ( $enabled, $message, $extra ) {
				$this->logged[] = array( $message, $extra );
				return false;
			},
			10,
			3
		);

		// Each test is its own request.
		foreach ( array( 'logged', 'broken_tools' ) as $name ) {
			$property = new \ReflectionProperty( \Jetpack_WPCOM_AI_Marker::class, $name );
			// @todo Remove this call once we no longer need to support PHP <8.1.
			if ( PHP_VERSION_ID < 80100 ) {
				$property->setAccessible( true );
			}
			$property->setValue( null, array() );
		}

		// Other suites call Feature_Flags::reset(), which drops the flag this file registered on load.
		jetpack_wpcom_ai_marker_register_flag();
	}

	public function tear_down() {
		$this->remove_temp_dir();
		parent::tear_down();
	}

	/**
	 * Some hosts subclass each editor by name with eval(), so the name must be a plain identifier.
	 */
	public function test_replaces_gd_without_exiftool() {
		$this->assertSame(
			array( 'WP_Image_Editor_Imagick', 'Jetpack_WPCOM_Image_Editor_GD' ),
			jetpack_wpcom_ai_marker_image_editors( array( 'WP_Image_Editor_Imagick', 'WP_Image_Editor_GD' ) )
		);
	}

	public function test_skips_the_marker_when_the_flag_is_off() {
		$this->fake_exiftool( self::AI_MARKER );
		add_filter( 'jetpack_feature_flag_enabled_' . JETPACK_WPCOM_AI_MARKER_FLAG, '__return_false' );

		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertSame( array(), $this->calls( 'exiftool' ) );
	}

	/**
	 * Edits whose result is about 95 MB.
	 *
	 * @return array
	 */
	public static function data_large_edits() {
		return array(
			'crop'   => array( 'crop', array( 0, 0, 5000, 5000 ) ),
			'rotate' => array( 'rotate', array( 90 ) ),
		);
	}

	/**
	 * Core ignores some edit errors, so without the later checks it would save the unedited image.
	 *
	 * @dataProvider data_large_edits
	 *
	 * @param string $method The edit.
	 * @param array  $args   Its arguments.
	 */
	#[DataProvider( 'data_large_edits' )]
	public function test_refuses_an_edit_that_does_not_fit_in_memory( $method, $args ) {
		$editor = wp_get_image_editor( $this->jpeg() );
		$limit  = $this->leave_64_mb_of_memory();
		$small  = $editor->crop( 0, 0, 16, 16 );
		$this->set_editor_size( $editor, 5000, 5000 );
		$large = $editor->$method( ...$args );
		$later = $editor->crop( 0, 0, 8, 8 );
		ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed

		$this->assertTrue( $small );
		$this->assertInstanceOf( WP_Error::class, $large );
		$this->assertSame( 'image_memory_exceeded', $large->get_error_code() );
		$this->assertSame( $large, $later );
		$this->assertSame( $large, $editor->resize( 4, 4 ) );
		$this->assertFalse( apply_filters( 'wp_save_image_editor_file', null, 'image.jpeg', $editor, 'image/jpeg', 1 ) );
	}

	/**
	 * After a rotation, PHP still holds the old bitmap's rows. Counting them would refuse a crop that fits.
	 */
	public function test_allows_an_edit_that_fits_in_freed_memory() {
		$editor = wp_get_image_editor( $this->jpeg() );
		$rows   = array();
		for ( $i = 0; $i < 2400; $i++ ) {
			$rows[] = str_repeat( 'x', 20 * KB_IN_BYTES - 100 );
		}
		for ( $i = 0; $i < 2400; $i += 2 ) {
			unset( $rows[ $i ] );
		}
		$limit  = $this->leave_64_mb_of_memory();
		$result = $editor->crop( 0, 0, 3000, 3000 );
		ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed

		$this->assertTrue( $result );
	}

	/**
	 * One 3000x3000 bitmap fits in the memory left, but the two that GD needs here do not.
	 */
	public function test_refuses_to_rotate_a_palette_image_without_memory_for_two_bitmaps() {
		$source = $this->temp_path( 'gif' );
		imagegif( imagecreate( 32, 48 ), $source );
		$editor = wp_get_image_editor( $source );
		$limit  = $this->leave_64_mb_of_memory();
		$this->set_editor_size( $editor, 3000, 3000 );
		$result = $editor->rotate( 90 );
		ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Core 7.2 flips in place, so refusing a large flip without sub-sizes would block an edit that works.
	 */
	public function test_refuses_a_large_flip_only_when_core_copies_the_image() {
		add_filter( 'intermediate_image_sizes', '__return_empty_array' );
		$editor = wp_get_image_editor( $this->jpeg() );
		$limit  = $this->leave_64_mb_of_memory();
		$this->set_editor_size( $editor, 5000, 5000 );
		$result = $editor->flip( true, false );
		remove_filter( 'intermediate_image_sizes', '__return_empty_array' );
		$with_sub_sizes = $editor->flip( true, false );
		ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed

		$this->assertSame( is_wp_version_compatible( '7.2' ), true === $result );
		$this->assertInstanceOf( WP_Error::class, $with_sub_sizes );
	}

	/**
	 * Saving a PNG takes a second bitmap, so even an in-place flip could run out of memory.
	 */
	public function test_refuses_a_large_png_flip() {
		add_filter( 'intermediate_image_sizes', '__return_empty_array' );
		$source = $this->temp_path( 'png' );
		imagepng( imagecreatetruecolor( 32, 48 ), $source );
		$editor = wp_get_image_editor( $source );
		$limit  = $this->leave_64_mb_of_memory();
		$this->set_editor_size( $editor, 5000, 5000 );
		$result = $editor->flip( true, false );
		ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed

		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Core opens the saved PNG to create sub-sizes, which takes more memory than the crop.
	 */
	public function test_refuses_a_png_crop_that_fits_only_without_sub_sizes() {
		$source = $this->temp_path( 'png' );
		imagepng( imagecreatetruecolor( 32, 48 ), $source );
		$editor = wp_get_image_editor( $source );
		$limit  = $this->leave_64_mb_of_memory();
		add_filter( 'intermediate_image_sizes', '__return_empty_array' );
		$without_sub_sizes = $editor->crop( 0, 0, 3000, 3000 );
		remove_filter( 'intermediate_image_sizes', '__return_empty_array' );
		$with_sub_sizes = $editor->crop( 0, 0, 3000, 3000 );
		ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed

		$this->assertTrue( $without_sub_sizes );
		$this->assertInstanceOf( WP_Error::class, $with_sub_sizes );
	}

	/**
	 * Core retries an upload that crashes here, but a refusal would leave it without sub-sizes.
	 */
	public function test_never_refuses_the_exif_rotation() {
		add_filter( 'wp_image_maybe_exif_rotate', fn() => 6 );
		$editor = wp_get_image_editor( $this->jpeg() );
		$limit  = $this->leave_64_mb_of_memory();
		$this->set_editor_size( $editor, 5000, 5000 );
		$rotated = $editor->maybe_exif_rotate();
		$crop    = $editor->crop( 0, 0, 5000, 5000 );
		ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed

		$this->assertTrue( $rotated );
		$this->assertInstanceOf( WP_Error::class, $crop );
	}

	/**
	 * AI source types.
	 *
	 * @return array
	 */
	public static function data_types() {
		return array(
			'ai'           => array( self::AI_MARKER ),
			'ai composite' => array( self::COMPOSITE ),
			'synthetic'    => array( self::SYNTHETIC ),
		);
	}

	/**
	 * @dataProvider data_types
	 *
	 * @param string $type The source's type.
	 */
	#[DataProvider( 'data_types' )]
	public function test_writes_the_source_type_into_the_saved_file( $type ) {
		$this->fake_exiftool( $type );
		$source = $this->jpeg();
		$target = $this->temp_path( 'jpeg' );

		wp_get_image_editor( $source )->save( $target );

		$this->assertSame(
			array(
				array( '-config', '', '-m', '-S', '-XMP-iptcExt:DigitalSourceType', '-JUMBF:JUMDLabel', $source ),
				array( '-config', '', '-m', '-q', '-overwrite_original', '-XMP-x:XMPToolkit=', self::$write_arg . $type, $target ),
			),
			$this->calls( 'exiftool' )
		);
		$this->assertSame( array( 'written' ), $this->stats );
	}

	public function test_the_type_is_written_before_image_make_intermediate_size_filters_run() {
		$this->fake_exiftool( self::AI_MARKER );
		$written_when_filtered = null;
		add_filter(
			'image_make_intermediate_size',
			function ( $filename ) use ( &$written_when_filtered ) {
				$written_when_filtered = $this->written_types();
				return $filename;
			}
		);

		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertSame( array( self::AI_MARKER ), $written_when_filtered );
	}

	public function test_reads_the_type_once_from_the_source() {
		$this->fake_exiftool( self::AI_MARKER );
		$source = $this->jpeg();
		$editor = wp_get_image_editor( $source );

		$editor->save( $this->temp_path( 'jpeg' ) );
		$editor->multi_resize(
			array(
				'small' => array(
					'width'  => 16,
					'height' => 16,
					'crop'   => true,
				),
			)
		);

		$this->assertSame( array( $source ), $this->read_paths() );
		$this->assertSame( array( self::AI_MARKER, self::AI_MARKER ), $this->written_types() );
	}

	/**
	 * The tool that hangs, and the script that makes it hang.
	 *
	 * @return array
	 */
	public static function data_hangs() {
		return array(
			'exiftool'                               => array( 'exiftool', "exec sleep 5\n" ),
			'exiftool closes its output, then hangs' => array( 'exiftool', "exec >&-\nexec sleep 5\n" ),
		);
	}

	/**
	 * @dataProvider data_hangs
	 *
	 * @param string $tool The tool that hangs.
	 * @param string $body The fake tool's script.
	 */
	#[DataProvider( 'data_hangs' )]
	public function test_stops_a_tool_at_the_time_limit( $tool, $body ) {
		$this->fake_exiftool( '', 0, true );
		$this->fake_tool( $tool, $body );
		$this->limit_tools_to_one_second();
		$start = microtime( true );

		$saved = wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertLessThan( 3, microtime( true ) - $start );
		$this->assertIsArray( $saved );
		$this->assertSame( array( 'timed-out' ), $this->stats );
		$this->assertSame(
			array(
				array(
					'timed-out',
					$this->log_extra(
						array(
							'tool' => $tool,
							'step' => 'read',
						)
					),
				),
			),
			$this->logged
		);
	}

	public function test_skips_a_tool_for_the_rest_of_the_request_once_it_times_out() {
		$this->fake_tool( 'exiftool', "exec sleep 5\n" );
		$this->limit_tools_to_one_second();
		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );
		$start = microtime( true );

		$saved = wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertLessThan( 0.5, microtime( true ) - $start );
		$this->assertIsArray( $saved );
		$this->assertSame( array( 'timed-out' ), $this->stats );
	}

	/**
	 * Only SIGINT makes exiftool delete its temp file.
	 */
	public function test_interrupts_a_tool_at_the_time_limit() {
		$interrupted = $this->temp_path( 'log' );
		$this->fake_tool( 'exiftool', 'trap "touch ' . escapeshellarg( $interrupted ) . "; exit 1\" INT\nsleep 5 &\nwait\n" );
		$this->limit_tools_to_one_second();

		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertFileExists( $interrupted );
	}

	/**
	 * Scripts that print more than the tool output limit.
	 *
	 * @return array
	 */
	public static function data_too_much_output() {
		return array(
			'never stops'               => array( "exec yes\n" ),
			'exits just over the limit' => array( "exec head -c 262244 /dev/zero\n" ),
		);
	}

	/**
	 * @dataProvider data_too_much_output
	 *
	 * @param string $body The fake exiftool's script.
	 */
	#[DataProvider( 'data_too_much_output' )]
	public function test_stops_a_tool_that_prints_too_much( $body ) {
		$this->fake_tool( 'exiftool', $body );

		$saved = wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertIsArray( $saved );
		$this->assertSame( array( 'output-too-large' ), $this->stats );
		$this->assertSame(
			array(
				array(
					'output-too-large',
					$this->log_extra(
						array(
							'tool' => 'exiftool',
							'step' => 'read',
						)
					),
				),
			),
			$this->logged
		);
	}

	/**
	 * Manifest stores as c2patool prints them, with the exit status and the expected type.
	 *
	 * @return array
	 */
	public static function data_c2pa_stores() {
		$store = function ( $active, $manifests ) {
			return array(
				'active_manifest' => $active,
				'manifests'       => $manifests,
			);
		};

		return array(
			'active manifest listed last'      => array(
				$store(
					'composite',
					array(
						'ingredient' => self::manifest( self::AI_MARKER ),
						'composite'  => self::manifest( self::COMPOSITE ),
					)
				),
				0,
				self::COMPOSITE,
			),
			'AI ingredient after a camera one' => array(
				$store(
					'edit',
					array(
						'edit'   => self::manifest( null ),
						'camera' => self::manifest( self::CAMERA ),
						'ai'     => self::manifest( self::AI_MARKER ),
					)
				),
				0,
				self::AI_MARKER,
			),
			'AI composite ingredient'          => array(
				$store(
					'edit',
					array(
						'edit'   => self::manifest( null ),
						'camera' => self::manifest( self::CAMERA ),
						'ai'     => self::manifest( self::COMPOSITE ),
					)
				),
				0,
				self::COMPOSITE,
			),
			'AI action after a blank canvas'   => array(
				$store( 'a', array( 'a' => self::manifest( 'http://c2pa.org/digitalsourcetype/empty', self::AI_MARKER ) ) ),
				0,
				self::AI_MARKER,
			),
			'camera photo'                     => array( $store( 'a', array( 'a' => self::manifest( self::CAMERA ) ) ), 0, '' ),
			'no type'                          => array( $store( 'a', array( 'a' => self::manifest( null ) ) ), 0, '' ),
			'string type after a bad one'      => array(
				$store(
					'edit',
					array(
						'edit'       => self::manifest( array( 'x' => 1 ) ),
						'ingredient' => self::manifest( self::AI_MARKER ),
					)
				),
				0,
				self::AI_MARKER,
			),
			'c2patool fails'                   => array( $store( 'a', array( 'a' => self::manifest( self::AI_MARKER ) ) ), 1, '' ),
			'type with a null byte'            => array( $store( 'a', array( 'a' => self::manifest( "http://x\0y" ) ) ), 0, '' ),
		);
	}

	/**
	 * @dataProvider data_c2pa_stores
	 *
	 * @param array  $store    The manifest store the fake c2patool prints.
	 * @param int    $status   The fake c2patool's exit status.
	 * @param string $expected The type the saved file should get.
	 */
	#[DataProvider( 'data_c2pa_stores' )]
	public function test_reads_the_type_from_the_c2pa_store( $store, $status, $expected ) {
		$this->fake_exiftool( '', 0, true );
		$this->fake_c2patool( $store, $status );
		$source = $this->jpeg();

		wp_get_image_editor( $source )->save( $this->temp_path( 'jpeg' ) );

		$this->assertSame( '' === $expected ? array() : array( $expected ), $this->written_types() );
		$this->assertSame( '' !== $expected, in_array( 'from-c2pa', $this->stats, true ) );
		$args = $this->calls( 'c2patool' )[0];
		$this->assertSame( array( '--settings', $source ), array( $args[0], $args[2] ) );
		$this->assertFileEquals( Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/media/c2pa-settings.json', $args[1] );
	}

	/**
	 * What exiftool reports when c2patool must not run, and the types the saved file should get.
	 *
	 * @return array
	 */
	public static function data_no_c2patool() {
		return array(
			'XMP wins over the manifest' => array( self::COMPOSITE, true, array( self::COMPOSITE ) ),
			'camera photo'               => array( self::CAMERA, false, array() ),
			'not an IPTC type'           => array( 'x;id/trainedAlgorithmicMedia', false, array() ),
			// Most uploads have no manifest.
			'no manifest'                => array( '', false, array() ),
		);
	}

	/**
	 * @dataProvider data_no_c2patool
	 *
	 * @param string   $type     The XMP type exiftool reports.
	 * @param bool     $has_c2pa Whether exiftool reports a C2PA box.
	 * @param string[] $expected The types the saved file should get.
	 */
	#[DataProvider( 'data_no_c2patool' )]
	public function test_skips_c2patool( $type, $has_c2pa, $expected ) {
		$this->fake_exiftool( $type, 0, $has_c2pa );
		$this->fake_c2patool( array( 'manifests' => array( 'a' => self::manifest( self::AI_MARKER ) ) ) );

		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertSame( $expected, $this->written_types() );
		$this->assertSame( array(), $this->calls( 'c2patool' ) );
	}

	/**
	 * An AI edit of a camera photo can keep the camera's XMP and record the edit in C2PA.
	 */
	public function test_reads_the_c2pa_type_when_the_xmp_type_is_not_ai() {
		$this->fake_exiftool( self::CAMERA, 0, true );
		$this->fake_c2patool( array( 'manifests' => array( 'a' => self::manifest( self::AI_MARKER ) ) ) );

		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertSame( array( self::AI_MARKER ), $this->written_types() );
	}

	/**
	 * Checks the fake stores against real c2patool output. Skips without c2patool.
	 */
	public function test_reads_the_type_from_real_c2patool_output() {
		$this->fake_exiftool( '', 0, true );
		$source = $this->c2pa_fixture();

		wp_get_image_editor( $source )->save( $this->temp_path( 'jpg' ) );

		$this->assertSame( array( self::COMPOSITE ), $this->written_types() );
		$this->assertFileEquals( self::C2PA_FIXTURE, $source );
	}

	/**
	 * By default exiftool records its version in the XMP it writes. Skips without exiftool.
	 */
	public function test_the_saved_file_does_not_record_the_exiftool_version() {
		exec( 'command -v exiftool 2>/dev/null', $output, $status );
		if ( 0 !== $status ) {
			$this->markTestSkipped( 'exiftool is not installed.' );
		}
		$exiftool = trim( implode( '', $output ) );
		$this->use_tool( 'exiftool', $exiftool );
		$source = $this->jpeg();
		$saved  = $this->temp_path( 'jpeg' );
		exec( implode( ' ', array_map( 'escapeshellarg', array( $exiftool, '-m', '-q', '-overwrite_original', self::$write_arg . self::AI_MARKER, $source ) ) ) );

		wp_get_image_editor( $source )->save( $saved );

		exec( implode( ' ', array_map( 'escapeshellarg', array( $exiftool, '-m', '-S', '-XMPToolkit', '-DigitalSourceType', $saved ) ) ), $tags );
		$this->assertSame( array( 'DigitalSourceType: ' . self::AI_MARKER ), $tags );
	}

	public function test_an_image_loaded_by_url_keeps_its_type() {
		$this->fake_exiftool( self::AI_MARKER );
		$this->mock_download( $this->jpeg() );

		$this->editor_loaded_by_url()->save( $this->temp_path( 'jpeg' ) );

		$this->assertSame( array( $this->downloaded ), $this->read_paths() );
		$this->assertSame( array( self::AI_MARKER ), $this->written_types() );
		$this->assertFileDoesNotExist( $this->downloaded );
	}

	public function test_saves_the_edit_when_the_download_fails() {
		$this->fake_exiftool( self::AI_MARKER );
		$this->mock_download( null );

		$saved = $this->editor_loaded_by_url()->save( $this->temp_path( 'jpeg' ) );

		$this->assertIsArray( $saved );
		$this->assertSame( array(), $this->calls( 'exiftool' ) );
		$this->assertSame( array( 'remote-source', 'download-failed' ), $this->stats );
		$this->assertSame( array( array( 'download-failed', $this->log_extra( array( 'error' => 'http_request_failed' ) ) ) ), $this->logged );
	}

	public function test_deletes_the_download_when_the_read_fails() {
		$this->use_tool( 'exiftool', "/no/such\0tool" );
		$this->mock_download( $this->jpeg() );

		$saved = $this->editor_loaded_by_url()->save( $this->temp_path( 'jpeg' ) );

		$this->assertIsArray( $saved );
		$this->assertFileDoesNotExist( $this->downloaded );
		$this->assertSame( array( 'remote-source', 'read-error' ), $this->stats );
		$this->assertSame( array( 'read-error' ), array_column( $this->logged, 0 ) );
		// The class only: messages can hold file paths.
		$this->assertSame( 'ValueError', $this->logged[0][1]['error'] );
	}

	public function test_saves_the_edit_when_exiftool_cannot_write() {
		$this->fake_exiftool( self::AI_MARKER, 1 );

		$saved = wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertIsArray( $saved );
		$this->assertNotFalse( getimagesize( $saved['path'] ) );
		$this->assertSame( array( 'tool-failed' ), $this->stats );
		$this->assertSame(
			array(
				array(
					'tool-failed',
					$this->log_extra(
						array(
							'tool'      => 'exiftool',
							'step'      => 'write',
							'exit_code' => 1,
						)
					),
				),
			),
			$this->logged
		);
	}

	public function test_logs_a_read_that_fails() {
		$this->fake_tool( 'exiftool', "exit 3\n" );

		$saved = wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertIsArray( $saved );
		$this->assertSame( array( 'tool-failed' ), $this->stats );
		$this->assertSame(
			array(
				array(
					'tool-failed',
					$this->log_extra(
						array(
							'tool'      => 'exiftool',
							'step'      => 'read',
							'exit_code' => 3,
						)
					),
				),
			),
			$this->logged
		);
	}

	public function test_saves_the_edit_when_logging_throws() {
		$this->use_tool( 'exiftool', "/no/such\0tool" );
		add_filter(
			'jetpack_wpcom_ai_marker_log_enabled',
			/** @return never */ function () {
				throw new \RuntimeException( 'Logging failed.' );
			},
			20
		);

		$saved = wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertIsArray( $saved );
	}

	public function test_logs_a_tool_that_cannot_start() {
		$this->use_tool( 'exiftool', '/no/such/exiftool' );
		// proc_open() warns before it returns false.
		set_error_handler( '__return_true', E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler

		try {
			$saved = wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );
		} finally {
			restore_error_handler();
		}

		$this->assertIsArray( $saved );
		$this->assertSame( array( 'could-not-start' ), $this->stats );
		$this->assertSame(
			array(
				array(
					'could-not-start',
					$this->log_extra(
						array(
							'tool' => 'exiftool',
							'step' => 'read',
						)
					),
				),
			),
			$this->logged
		);
	}

	public function test_treats_exit_code_127_as_a_tool_that_cannot_start() {
		$this->fake_tool( 'exiftool', "exit 127\n" );

		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- The second save must skip the tool.
		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertSame( array( 'could-not-start' ), $this->stats );
	}

	public function test_sends_each_error_to_logstash_once_per_request() {
		$this->fake_exiftool( self::AI_MARKER, 1 );

		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- The second save is the one under test.
		wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertSame( array( 'tool-failed', 'tool-failed' ), $this->stats );
		$this->assertSame( array( 'tool-failed' ), array_column( $this->logged, 0 ) );
	}

	public function test_saves_the_edit_when_a_stats_hook_throws() {
		$this->fake_exiftool( self::AI_MARKER );
		add_action(
			'jetpack_bump_stats_extras',
			/** @return never */ function () {
				throw new \RuntimeException( 'Stats failed.' );
			},
			20
		);

		$saved = wp_get_image_editor( $this->jpeg() )->save( $this->temp_path( 'jpeg' ) );

		$this->assertIsArray( $saved );
		$this->assertSame( array( 'written' ), $this->stats );
	}

	/**
	 * A manifest with one c2pa.created action for each type.
	 *
	 * @param mixed ...$types Each action's type, or null for none.
	 * @return array
	 */
	private static function manifest( ...$types ) {
		$actions = array();
		foreach ( $types as $type ) {
			$action = array( 'action' => 'c2pa.created' );
			if ( null !== $type ) {
				$action['digitalSourceType'] = $type;
			}
			$actions[] = $action;
		}

		return array(
			'assertions' => array(
				array(
					'label' => 'c2pa.actions.v2',
					'data'  => array( 'actions' => $actions ),
				),
			),
		);
	}

	/**
	 * Returns the extra fields a Logstash entry should have.
	 *
	 * @param array $extra The fields after the stats group.
	 * @return array
	 */
	private function log_extra( array $extra ) {
		return array( 'group' => 'image_editor_ai_marker' ) + $extra;
	}

	/**
	 * Sets the tool time limit to 1 second.
	 */
	private function limit_tools_to_one_second() {
		add_filter(
			'jetpack_wpcom_ai_marker_tool_time_limit',
			function () {
				return 1;
			}
		);
	}

	/**
	 * Serves $source to download_url(), or fails the request when $source is null.
	 *
	 * @param string|null $source Path of the file to serve.
	 */
	private function mock_download( $source ) {
		add_filter(
			'pre_http_request',
			function ( $response, $args ) use ( $source ) {
				if ( null === $source ) {
					return new WP_Error( 'http_request_failed', 'Offline.' );
				}
				$this->downloaded = $args['filename'];
				copy( $source, $args['filename'] );

				return array( 'response' => array( 'code' => 200 ) );
			},
			10,
			2
		);
	}

	/**
	 * Loads from disk, then sets a URL, since tests can't mock GD's file_get_contents().
	 *
	 * @return WP_Image_Editor
	 */
	private function editor_loaded_by_url() {
		$editor = wp_get_image_editor( $this->jpeg() );
		(
			/** @phan-closure-scope \WP_Image_Editor */
			function () {
				$this->file = 'https://example.files.wordpress.com/2026/10/ai.jpeg';
			}
		)->call( $editor );

		return $editor;
	}

	/**
	 * Lowers the memory limit to 64 MB above current use.
	 *
	 * @return string The limit to restore.
	 */
	private function leave_64_mb_of_memory() {
		return (string) ini_set( 'memory_limit', (string) ( memory_get_usage() + 64 * MB_IN_BYTES ) ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed
	}

	/**
	 * Fakes the image's size, so a test needs no large bitmap.
	 *
	 * @param WP_Image_Editor $editor The editor.
	 * @param int             $width  The width.
	 * @param int             $height The height.
	 */
	private function set_editor_size( $editor, $width, $height ) {
		(
			/** @phan-closure-scope \WP_Image_Editor */
			function () use ( $width, $height ) {
				$this->update_size( $width, $height );
			}
		)->call( $editor );
	}

	/**
	 * Copies the C2PA fixture and points the editor at the real c2patool, or skips without one.
	 *
	 * @return string
	 */
	private function c2pa_fixture() {
		exec( 'command -v c2patool 2>/dev/null', $output, $status );
		if ( 0 !== $status ) {
			$this->markTestSkipped( 'c2patool is not installed.' );
		}
		$this->use_tool( 'c2patool', trim( implode( '', $output ) ) );

		$path = $this->temp_path( 'jpg' );
		copy( self::C2PA_FIXTURE, $path );

		return $path;
	}

	/**
	 * Returns the path of a fresh 32x48 JPEG.
	 *
	 * @return string
	 */
	private function jpeg() {
		$path = $this->temp_path( 'jpeg' );
		imagejpeg( imagecreatetruecolor( 32, 48 ), $path );

		return $path;
	}
}
