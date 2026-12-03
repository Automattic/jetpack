<?php
/**
 * FileRestorer Test file.
 *
 * @package wpcomsh
 */

use Imports\Utils\FileRestorer;

/**
 * FileRestorerTest Class.
 */
class FileRestorerTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * The FileRestorer instance.
	 *
	 * @var FileRestorer
	 */
	private $file_restorer;

	/**
	 * Sets up the test environment before each test.
	 */
	protected function setUp(): void {
		$this->file_restorer = new FileRestorer( '/path/to/source', '/path/to/destination' );
	}

	/**
	 * Tests the is_file_excluded method with a SQL file.
	 *
	 * This test checks that the is_file_excluded method correctly identifies a SQL file as excluded.
	 */
	public function test_is_sql_file_excluded() {
		// Replace this with a file that should be excluded.
		$excluded_file = '/path/to/excluded/file.sql';

		$this->assertTrue( $this->file_restorer->is_file_excluded( $excluded_file ) );
	}

	/**
	 * Tests the is_file_excluded method with a core file.
	 *
	 * This test checks that the is_file_excluded method correctly identifies a core file as excluded.
	 */
	public function test_is_core_file_excluded() {
		// Replace this with a file that should be excluded.
		$excluded_file = '/path/to/wp-admin/file.php';

		$this->assertTrue( $this->file_restorer->is_file_excluded( $excluded_file ) );
	}

	/**
	 * Tests that restore_files moves restored files and leaves skipped files in the source.
	 */
	public function test_restore_files_moves_files_and_keeps_skipped_files() {
		$root = realpath( get_temp_dir() ) . '/wpcomsh-file-restorer-' . wp_generate_password( 8, false );
		$src  = "$root/src/wp-content/uploads";
		$dest = "$root/dest/wp-content/uploads";
		wp_mkdir_p( $src );
		wp_mkdir_p( $dest );
		file_put_contents( "$src/image.jpg", 'image' );
		file_put_contents( "$src/linked.txt", 'linked' );
		file_put_contents( "$root/target.txt", 'target' );
		symlink( "$root/target.txt", "$dest/linked.txt" );

		$restorer = new FileRestorer( "$root/src", "$root/dest" );
		$restorer->enqueue_files();
		$this->assertTrue( $restorer->restore_files() );

		$this->assertFileDoesNotExist( "$src/image.jpg" );
		$this->assertSame( 'image', file_get_contents( "$dest/image.jpg" ) );
		$this->assertSame( 'linked', file_get_contents( "$src/linked.txt" ) );
		$this->assertSame( 'target', file_get_contents( "$dest/linked.txt" ) );

		\Imports\Playground_Clean_Up::remove_folder( $root );
	}

	/**
	 * Tests the get_file_exclusion_list method.
	 *
	 * This test checks that the get_file_exclusion_list method returns an array, and that each item in the array is an array with a 'pattern' and a 'message'.
	 */
	public function test_get_file_exclusion_list() {
		$exclusion_list = $this->file_restorer->get_file_exclusion_list();

		// Check that the exclusion list is an array.
		$this->assertIsArray( $exclusion_list );

		// Check that each item in the exclusion list is an array with a 'pattern' and a 'message'.
		foreach ( $exclusion_list as $exclusion ) {
			$this->assertIsArray( $exclusion );
			$this->assertArrayHasKey( 'pattern', $exclusion );
			$this->assertArrayHasKey( 'message', $exclusion );
		}
	}
}
