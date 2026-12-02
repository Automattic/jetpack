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
