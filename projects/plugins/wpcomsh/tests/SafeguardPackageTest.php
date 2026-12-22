<?php
/**
 * Tests for how Safeguard reads uploaded plugin packages.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Safeguard package tests.
 */
class SafeguardPackageTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	private const PLUGIN_HEADER = "<?php\n/**\n * Plugin Name: Sample\n * Version: 1.2.3\n */\n";

	/**
	 * Path of the uploaded package.
	 *
	 * @var string
	 */
	private $package;

	public function set_up() {
		parent::set_up();
		$this->package = wp_upload_dir()['path'] . '/safeguard-sample.zip';
	}

	public function tear_down() {
		wp_delete_file( $this->package );
		Safeguard\clean_folder( wp_upload_dir()['path'] . '/safeguard-sample' );
		parent::tear_down();
	}

	/**
	 * Creates the uploaded package.
	 *
	 * @param array $files File contents, keyed by path in the package.
	 */
	private function create_package( $files ) {
		$zip = new ZipArchive();
		$zip->open( $this->package, ZipArchive::CREATE | ZipArchive::OVERWRITE );
		foreach ( $files as $path => $contents ) {
			$zip->addFromString( $path, $contents );
		}
		$zip->close();
	}

	/**
	 * Data provider.
	 *
	 * @return array[]
	 */
	public static function provide_packages() {
		$error = 'process_package_fails';

		return array(
			'plugin in a folder'    => array( array( 'sample/main.php' => self::PLUGIN_HEADER ), 'sample' ),
			'single-file plugin'    => array( array( 'sample-file.php' => self::PLUGIN_HEADER ), 'sample-file' ),
			'theme'                 => array( array( 'theme/functions.php' => '<?php' ), null, $error ),
			'plugin nested deeper'  => array( array( 'wrap/sample/main.php' => self::PLUGIN_HEADER ), null, $error ),
			'no folder or PHP file' => array( array( 'readme.txt' => 'Sample' ), null, $error ),
			// The second entry needs a folder where the first put a file, so extraction stops part-way.
			'partial extraction'    => array(
				array(
					'sample/main.php'          => self::PLUGIN_HEADER,
					'sample/main.php/file.txt' => 'Sample',
				),
				null,
				'process_failed',
			),
		);
	}

	/**
	 * The files of a package never stay behind, whether or not it is a valid plugin.
	 *
	 * @dataProvider provide_packages
	 *
	 * @param array       $files      File contents, keyed by path in the package.
	 * @param string|null $slug       Expected plugin slug, or null for a rejected package.
	 * @param string|null $error_code Expected error code of a rejected package.
	 */
	#[DataProvider( 'provide_packages' )]
	public function test_reads_package_without_leaving_files( $files, $slug, $error_code = null ) {
		$this->create_package( $files );

		// A site owner's own folder that shares the package's name.
		$own_file = wp_upload_dir()['path'] . '/safeguard-sample/own.txt';
		wp_mkdir_p( dirname( $own_file ) );
		file_put_contents( $own_file, 'Own file' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$temp_folders = glob( get_temp_dir() . 'safeguard-*' );

		// A partial extraction also raises a PHP warning.
		$result = @Safeguard\get_plugin_data_from_package( $this->package ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		if ( null === $slug ) {
			$this->assertWPError( $result );
			$this->assertSame( $error_code, $result->get_error_code() );
		} else {
			$this->assertIsArray( $result );
			$this->assertSame( $slug, $result['slug'] );
			$this->assertSame( '1.2.3', $result['version'] );
		}

		$this->assertSame( array( $own_file ), glob( dirname( $own_file ) . '/*' ) );
		$this->assertSame( $temp_folders, glob( get_temp_dir() . 'safeguard-*' ) );
	}

	public function test_unpacks_into_a_new_private_folder_outside_uploads() {
		$this->create_package( array( 'sample/main.php' => self::PLUGIN_HEADER ) );

		$first  = Safeguard\uncompress_package( $this->package );
		$second = Safeguard\uncompress_package( $this->package );
		$mode   = fileperms( $first ) & 0777;
		Safeguard\clean_folder( $first );
		Safeguard\clean_folder( $second );

		$this->assertStringStartsWith( get_temp_dir(), $first );
		$this->assertStringStartsNotWith( wp_upload_dir()['basedir'], $first );
		$this->assertNotSame( $first, $second );
		$this->assertSame( 0700, $mode );
	}
}
