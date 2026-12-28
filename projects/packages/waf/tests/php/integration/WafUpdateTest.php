<?php
/**
 * Update tests.
 *
 * @package automattic/jetpack-waf
 */

use Automattic\Jetpack\Waf\Waf_Initializer;
use Automattic\Jetpack\Waf\Waf_Runner;
use PHPUnit\Framework\Attributes\DataProvider;

if ( ! class_exists( 'WP_Upgrader' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
}

/**
 * Integration tests for the firewall update process.
 */
final class WafUpdateTest extends WorDBless\BaseTestCase {

	/**
	 * Remove the old log a test left behind.
	 */
	public function tearDown(): void {
		$old_log = Waf_Runner::get_waf_file_path( 'waf-blocklog' );
		if ( is_dir( dirname( $old_log ) ) ) {
			chmod( dirname( $old_log ), 0755 );
		}
		if ( is_file( $old_log ) ) {
			unlink( $old_log );
		}
		parent::tearDown();
	}

	/**
	 * This test ensures that when the update function is called with empty fields,
	 * it does not emit warnings or update the option indicating an update is needed.
	 */
	public function test_update_waf_after_plugin_upgrade_does_not_emit_warnings_or_update_option_when_fields_are_empty() {
		// WorDBless apparently has an issue with me storing false, so I'll just use a string instead to make sure this works and the option is not updated.
		$broken_value = 'something-broken';
		update_option( Waf_Initializer::NEEDS_UPDATE_OPTION_NAME, $broken_value );

		Waf_Initializer::update_waf_after_plugin_upgrade( $this->createStub( 'WP_Upgrader' ), array() );
		$this->assertSame( $broken_value, get_option( Waf_Initializer::NEEDS_UPDATE_OPTION_NAME, null ), 'The update need option should still be the broken value.' );
	}

	/**
	 * A log from an earlier version is public, so the first request removes it, even with the firewall off.
	 */
	public function test_init_deletes_the_log_from_earlier_versions() {
		$old_log = Waf_Runner::get_waf_file_path( 'waf-blocklog' );
		wp_mkdir_p( dirname( $old_log ) );
		file_put_contents( $old_log, '{"request_uri":"/?key=secret"}' );

		Waf_Initializer::init();

		$this->assertFileDoesNotExist( $old_log );
	}

	/**
	 * In a folder PHP can't write to, the old log is emptied once and then left alone.
	 */
	public function test_init_empties_an_old_log_it_cannot_delete_only_once() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Root can delete files from a read-only folder.' );
		}
		$old_log = Waf_Runner::get_waf_file_path( 'waf-blocklog' );
		wp_mkdir_p( dirname( $old_log ) );
		file_put_contents( $old_log, '{"request_uri":"/?key=secret"}' );
		chmod( dirname( $old_log ), 0555 );

		Waf_Initializer::init();
		clearstatcache();
		$this->assertSame( 0, filesize( $old_log ) );

		touch( $old_log, 1000000000 );
		Waf_Initializer::init();
		clearstatcache();
		$this->assertSame( 1000000000, filemtime( $old_log ) );
	}

	/**
	 * Site Health warns while the old log holds data, and not once the cleanup has emptied it.
	 *
	 * @dataProvider provide_old_logs
	 *
	 * @param string|null $contents The old log's contents, or null for no file.
	 * @param bool        $warns    Whether Site Health should warn.
	 */
	#[DataProvider( 'provide_old_logs' )]
	public function test_site_health_warns_while_the_old_log_holds_data( $contents, $warns ) {
		Waf_Initializer::init();
		$old_log = Waf_Runner::get_waf_file_path( 'waf-blocklog' );
		wp_mkdir_p( dirname( $old_log ) );
		if ( null !== $contents ) {
			file_put_contents( $old_log, $contents ); // As if the cleanup in init() had failed.
		}

		$tests = apply_filters( 'site_status_tests', array( 'direct' => array() ) );

		$this->assertSame( $warns, isset( $tests['direct']['jetpack_waf_old_log'] ) );
		if ( $warns ) {
			$result = call_user_func( $tests['direct']['jetpack_waf_old_log']['test'] );
			$this->assertSame( 'critical', $result['status'] );
			$this->assertStringContainsString( esc_html( $old_log ), $result['description'] );
		}
	}

	/**
	 * Old logs and whether Site Health should warn about them.
	 *
	 * @return array
	 */
	public static function provide_old_logs() {
		return array(
			'old log with data' => array( '{"request_uri":"/?key=secret"}', true ),
			'emptied old log'   => array( '', false ),
			'no old log'        => array( null, false ),
		);
	}

	/**
	 * Directories from earlier versions get their protection too, not only new ones.
	 */
	public function test_existing_directory_is_protected() {
		$htaccess = Waf_Runner::get_waf_file_path( '.htaccess' );
		wp_mkdir_p( dirname( $htaccess ) );
		file_put_contents( $htaccess, '' ); // As a failed write leaves it.

		Waf_Runner::initialize_filesystem();

		$this->assertStringContainsString( 'Require all denied', file_get_contents( $htaccess ) );
	}
}
