<?php
/**
 * FileExtractor Test file.
 *
 * @package wpcomsh
 */

use Imports\Utils\FileExtractor;

/**
 * FileExtractorTest Class.
 */
class FileExtractorTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Tests that a ZIP is extracted intact while the archive is consumed, so a restore
	 * never holds the archive and a full extracted copy at the same time.
	 */
	public function test_extract_zip_consumes_archive() {
		$dir   = get_temp_dir() . uniqid( 'wpcomsh-extract-' );
		$files = array(
			'wp-content/uploads/large.bin'   => random_bytes( 17 * MB_IN_BYTES ),
			'wp-content/plugins/a/a.php'     => '<?php // a',
			'wp-content/database/.ht.sqlite' => random_bytes( 1024 ),
			'wp-content/uploads/last.txt'    => 'last',
		);
		mkdir( $dir );
		$zip = new ZipArchive();
		$zip->open( $dir . '/archive.zip', ZipArchive::CREATE );
		foreach ( $files as $name => $content ) {
			$zip->addFromString( $name, $content );
		}
		$zip->close();

		$result    = FileExtractor::extract( $dir . '/archive.zip', $dir . '/dest' );
		$extracted = array();
		foreach ( array_keys( $files ) as $name ) {
			$extracted[ $name ] = file_get_contents( $dir . '/dest/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		$archive_size = filesize( $dir . '/archive.zip' );
		$this->rmdir( $dir );
		$this->delete_folders( $dir );

		$this->assertTrue( $result );
		$this->assertSame( $files, $extracted );
		$this->assertSame( 0, $archive_size );
	}

	/**
	 * Tests that a ZIP64 archive, whose entry offsets live in the ZIP64 extra field, is extracted
	 * and consumed, and that an archive without a central directory is reported as unreadable.
	 */
	public function test_extract_zip64_and_invalid_archives() {
		$dir = get_temp_dir() . uniqid( 'wpcomsh-extract-' );
		mkdir( $dir );
		copy( __DIR__ . '/fixtures/zip64-offsets.zip', $dir . '/zip64.zip' );
		file_put_contents( $dir . '/invalid.zip', 'not a zip archive' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$zip64   = FileExtractor::extract( $dir . '/zip64.zip', $dir . '/dest' );
		$invalid = FileExtractor::extract( $dir . '/invalid.zip', $dir . '/dest-invalid' );
		$content = file_get_contents( $dir . '/dest/wp-content/plugins/b/b.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$size    = filesize( $dir . '/zip64.zip' );
		$this->rmdir( $dir );
		$this->delete_folders( $dir );

		$this->assertTrue( $zip64 );
		$this->assertSame( "<?php // b\n", $content );
		$this->assertSame( 0, $size );
		$this->assertSame( 'zipfile_open_failure', $invalid->get_error_code() );
	}

	/**
	 * Tests that an extraction failure reports the underlying reason.
	 */
	public function test_extract_zip_failure_includes_reason() {
		$dir = get_temp_dir() . uniqid( 'wpcomsh-extract-' );
		mkdir( $dir . '/dest', 0777, true );
		// A regular file where the archive needs a directory makes extraction fail.
		file_put_contents( $dir . '/dest/blocked', 'not a directory' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$zip = new ZipArchive();
		$zip->open( $dir . '/archive.zip', ZipArchive::CREATE );
		$zip->addFromString( 'blocked/file.txt', 'content' );
		$zip->close();

		$result = @FileExtractor::extract( $dir . '/archive.zip', $dir . '/dest' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$this->rmdir( $dir );
		$this->delete_folders( $dir );

		$this->assertStringStartsWith( 'The ZIP file could not be extracted. (ZipArchive: ', $result->get_error_message() );
	}
}
