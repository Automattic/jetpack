<?php
/**
 * FileRestorer Test file.
 *
 * @package wpcomsh
 */

use Imports\Utils\FileRestorer;
use PHPUnit\Framework\Attributes\DataProvider;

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
	 * WordPress core and the importer's own files are left out of a restore, but only at the site's root:
	 * a plugin's `includes/wp-admin/` folder, like ActivityPub's, is restored.
	 *
	 * @dataProvider provide_exclusion_paths
	 *
	 * @param string $path     The path relative to the site root.
	 * @param bool   $excluded Whether the path is excluded.
	 */
	#[DataProvider( 'provide_exclusion_paths' )]
	public function test_is_file_excluded( $path, $excluded ) {
		$this->assertSame( $excluded, $this->file_restorer->is_file_excluded( $path ) );
	}

	/**
	 * Paths for test_is_file_excluded.
	 *
	 * @return array
	 */
	public static function provide_exclusion_paths() {
		return array(
			array( 'wp-admin/index.php', true ),
			array( 'wp-includes/version.php', true ),
			array( 'wp-config.php', true ),
			array( 'database.sql', true ),
			array( 'wp-content/database/.ht.sqlite', true ),
			array( 'wp-content/mu-plugins/0-sqlite.php', true ),
			array( 'wp-content/plugins/sqlite-database-integration/load.php', true ),
			array( 'wp-content/themes/twentytwentyfive/style.css', true ),
			array( 'wp-content/plugins/activitypub/includes/wp-admin/class-heartbeat.php', false ),
			array( 'wp-content/themes/example/wp-includes/functions.php', false ),
			array( 'wp-content/plugins/example/wp-config.php', false ),
			array( 'wp-content/uploads/2026/12/image.jpg', false ),
		);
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
		wp_mkdir_p( "$root/src/wp-admin" );
		wp_mkdir_p( "$root/src/wp-content/plugins/activitypub/includes/wp-admin" );
		file_put_contents( "$root/src/wp-admin/index.php", 'core' );
		file_put_contents( "$root/src/wp-content/plugins/activitypub/includes/wp-admin/class-heartbeat.php", 'heartbeat' );
		file_put_contents( "$src/linked.txt", 'linked' );
		file_put_contents( "$root/target.txt", 'target' );
		symlink( "$root/target.txt", "$dest/linked.txt" );

		$restorer = new FileRestorer( "$root/src", "$root/dest" );
		$restorer->enqueue_files();
		$this->assertTrue( $restorer->restore_files() );

		$this->assertFileDoesNotExist( "$src/image.jpg" );
		$this->assertSame( 'image', file_get_contents( "$dest/image.jpg" ) );
		$this->assertSame( 'heartbeat', file_get_contents( "$root/dest/wp-content/plugins/activitypub/includes/wp-admin/class-heartbeat.php" ) );
		$this->assertFileDoesNotExist( "$root/dest/wp-admin/index.php" );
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
