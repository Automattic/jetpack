<?php
/**
 * Tests for the Debug_Data class.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Status\Cache as StatusCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;

/**
 * Tests for the Debug_Data class.
 *
 * @covers \Automattic\Jetpack\Connection\Debug_Data
 */
#[CoversClass( Debug_Data::class )]
class Debug_Data_Test extends TestCase {

	/**
	 * Keep the connection tests the section runs from reaching the network.
	 */
	public function setUp(): void {
		parent::setUp();

		add_filter(
			'pre_http_request',
			static function () {
				return new \WP_Error( 'http_request_blocked', 'Blocked in tests.' );
			}
		);
	}

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		parent::tearDown();

		StatusCache::clear();
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'debug_information' );
		remove_all_filters( 'jetpack_connection_debug_data' );
		remove_all_actions( 'jetpack_connection_tests_loaded' );
		Error_Handler::get_instance()->delete_all_errors();
		WorDBless_Options::init()->clear_options();
		( new Manager() )->reset_connection_status();
	}

	/**
	 * Tests that the section is added, and left to an older Jetpack plugin that adds its own.
	 */
	public function test_add_section_defers_to_legacy_jetpack() {
		$this->assertArrayHasKey( 'jetpack', Debug_Data::add_section( array() ) );

		// @phan-suppress-next-line PhanUndeclaredClassInCallable -- The class ships with older Jetpack plugins only.
		add_filter( 'debug_information', Debug_Data::LEGACY_CALLBACK );

		$this->assertSame( array(), Debug_Data::add_section( array() ) );
	}

	/**
	 * Tests that a token is reported by its key only, never its secret.
	 */
	public function test_get_fields_reports_token_key_only() {
		\Jetpack_Options::update_option( 'blog_token', 'blogkey.blogsecret' );
		\Jetpack_Options::update_option( 'id', 12345 );

		$fields = Debug_Data::get_fields();

		$this->assertSame( 'blogkey', $fields['blog_token']['value'] );
		$this->assertStringNotContainsString( 'blogsecret', wp_json_encode( $fields, JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Tests that a saved legacy SSL fallback flag is reported as not applied and due to be reset to 0.
	 */
	public function test_get_fields_reports_the_legacy_ssl_fallback_flag_as_not_applied() {
		\Jetpack_Options::update_option( 'fallback_no_verify_ssl_certs', 1700000000 );

		$fields = Debug_Data::get_fields();

		$this->assertSame( 'Saved, not applied: reset to 0 on the next request to WordPress.com', $fields['ssl_cert']['value'] );
	}

	/**
	 * Tests that failing tests sharing a name are all listed, and one with a non-scalar name is skipped.
	 */
	public function test_get_fields_lists_each_failing_test() {
		add_action(
			'jetpack_connection_tests_loaded',
			static function ( $tests ) {
				$tests->add_test( static fn() => Connection_Health_Test_Base::failing_test( array( 'short_description' => 'First.' ) ), 'test__first' );
				$tests->add_test( static fn() => Connection_Health_Test_Base::failing_test( array( 'short_description' => 'Second.' ) ), 'test__second' );
				$tests->add_test(
					static fn() => Connection_Health_Test_Base::failing_test(
						array(
							'name'              => array( 'bad' ),
							'short_description' => 'Bad.',
						)
					),
					'test__bad'
				);
			}
		);

		$value = Debug_Data::get_fields()['cxn_tests']['value'];

		$this->assertSame( 'First.', $value['unnamed_test'] );
		$this->assertSame( 'Second.', $value['unnamed_test (2)'] );
		$this->assertNotContains( 'Bad.', $value );
	}

	/**
	 * Tests that the fields a filter returns are used, unless they are not an array.
	 *
	 * @dataProvider provide_filtered_fields
	 *
	 * @param mixed $filtered     What the filter returns.
	 * @param bool  $expect_extra  Whether the filter's field should be reported.
	 */
	#[DataProvider( 'provide_filtered_fields' )]
	public function test_get_fields_applies_filter( $filtered, $expect_extra ) {
		add_filter(
			'jetpack_connection_debug_data',
			static function () use ( $filtered ) {
				return $filtered;
			}
		);

		$fields = Debug_Data::get_fields();

		$this->assertSame( $expect_extra, isset( $fields['extra'] ) );
		$this->assertArrayHasKey( 'cxn_tests', $fields );
	}

	/**
	 * Data provider for test_get_fields_applies_filter.
	 *
	 * @return array
	 */
	public static function provide_filtered_fields() {
		return array(
			'array'     => array(
				array(
					'extra' => array(
						'label'   => 'Extra',
						'value'   => 'yes',
						'private' => false,
					),
				),
				true,
			),
			'non-array' => array( 'not an array', false ),
		);
	}
}
