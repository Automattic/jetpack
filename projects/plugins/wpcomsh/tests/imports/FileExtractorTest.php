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
	 * Temporary working directory.
	 *
	 * @var string
	 */
	private $tmp_dir;

	/**
	 * Sets up the test environment before each test.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->tmp_dir = get_temp_dir() . 'wpcomsh-file-extractor-' . wp_generate_password( 8, false );
		mkdir( $this->tmp_dir );
	}

	/**
	 * Removes the temporary directory after each test.
	 */
	protected function tearDown(): void {
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $this->tmp_dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iterator as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
		}
		rmdir( $this->tmp_dir );
		parent::tearDown();
	}

	/**
	 * Tests that an extraction failure reports the underlying reason.
	 */
	public function test_extract_zip_failure_includes_reason() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			$this->markTestSkipped( 'ZipArchive is not available.' );
		}

		$zip_file = $this->tmp_dir . '/archive.zip';
		$zip      = new ZipArchive();
		$zip->open( $zip_file, ZipArchive::CREATE );
		$zip->addFromString( 'blocked/file.txt', 'content' );
		$zip->close();

		// A regular file where the archive needs a directory makes extraction fail.
		$destination = $this->tmp_dir . '/dest';
		mkdir( $destination );
		file_put_contents( $destination . '/blocked', 'not a directory' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$result = @FileExtractor::extract( $zip_file, $destination ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$this->assertWPError( $result );
		$this->assertSame( 'zipfile_extract_failure', $result->get_error_code() );
		$this->assertStringStartsWith( 'The ZIP file could not be extracted.', $result->get_error_message() );
		$this->assertStringContainsString( '(ZipArchive: ', $result->get_error_message() );
	}
}
