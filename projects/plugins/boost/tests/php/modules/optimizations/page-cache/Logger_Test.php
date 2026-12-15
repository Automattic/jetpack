<?php

namespace Automattic\Jetpack_Boost\Tests\Modules\Optimizations\Page_Cache;

use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Logger;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class Logger_Test extends TestCase {
	private $content_dir;

	public function setUp(): void {
		parent::setUp();
		\Brain\Monkey\setUp();
	}

	public function tearDown(): void {
		\Brain\Monkey\tearDown();

		chmod( Logger::LOG_DIRECTORY, 0755 );
		foreach ( array( Logger::LOG_DIRECTORY, $this->content_dir . '/boost-cache', $this->content_dir ) as $dir ) {
			foreach ( glob( $dir . '/*.*' ) as $file ) {
				unlink( $file );
			}
			rmdir( $dir );
		}
		parent::tearDown();
	}

	/**
	 * Load the logger, with its files in a temporary directory. Needs a separate process, to define constants.
	 *
	 * @return Logger
	 */
	private function get_logger() {
		$this->content_dir = sys_get_temp_dir() . '/boost-logger-' . uniqid();
		define( 'WP_CONTENT_DIR', $this->content_dir );
		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', '/nonexistent-abspath/' );
		}
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}
		require_once __DIR__ . '/../../../../../app/modules/optimizations/page-cache/pre-wordpress/class-boost-cache.php';

		return Logger::get_instance();
	}

	private function get_log_file() {
		return glob( Logger::LOG_DIRECTORY . '/log-*.log.php' )[0];
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_log_adds_the_header_to_a_new_file() {
		$logger = $this->get_logger();

		// Removing the log file leaves the logger as it is when the date changes mid-request.
		unlink( $this->get_log_file() );
		$logger->log( 'a <b> & c' );
		$logger->log( 'second line' );

		$contents = file_get_contents( $this->get_log_file() );
		$this->assertStringStartsWith( Logger::LOG_HEADER, $contents );
		$lines = substr( $contents, strlen( Logger::LOG_HEADER ) );
		$this->assertStringNotContainsString( '<', $lines );
		$this->assertStringNotContainsString( '>', $lines );

		$read = Logger::read();
		$this->assertStringContainsString( 'a <b> & c', $read );
		$this->assertStringContainsString( 'second line', $read );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_log_replaces_a_file_without_the_header() {
		$logger = $this->get_logger();

		file_put_contents( $this->get_log_file(), "old line\n" );
		$logger->log( 'new line' );

		$contents = file_get_contents( $this->get_log_file() );
		$this->assertStringStartsWith( Logger::LOG_HEADER, $contents );
		$this->assertStringNotContainsString( 'old line', $contents );
		$this->assertStringContainsString( 'new line', $contents );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_log_skips_the_line_if_the_header_cannot_be_written() {
		$logger = $this->get_logger();

		file_put_contents( $this->get_log_file(), "old line\n" );
		chmod( Logger::LOG_DIRECTORY, 0555 );
		if ( is_writable( Logger::LOG_DIRECTORY ) ) {
			$this->markTestSkipped( 'Needs a user that respects directory permissions.' );
		}
		$logger->log( 'new line' );

		$this->assertSame( "old line\n", file_get_contents( $this->get_log_file() ) );
	}
}
