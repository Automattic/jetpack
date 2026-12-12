<?php

use PHPUnit\Framework\Attributes\DataProvider;

class Jetpack_Shortcodes_Utils_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Test that the function exists.
	 */
	public function test_jetpack_shortcodes_should_hook_pre_kses_exists() {
		$this->assertTrue( function_exists( 'jetpack_shortcodes_should_hook_pre_kses' ) );
	}

	/**
	 * Test that resetting the cache works.
	 */
	public function test_jetpack_shortcodes_should_hook_pre_kses_reset_cache() {
		add_filter( 'jetpack_is_frontend', '__return_true' );

		// Reset the cache to allow is_frontend to be called again.
		$this->assertFalse( jetpack_shortcodes_should_hook_pre_kses( true ) );

		// Call the function again to check the cache.
		$this->assertFalse( jetpack_shortcodes_should_hook_pre_kses() );

		remove_filter( 'jetpack_is_frontend', '__return_true' );
	}

	/**
	 * Test that result can be overridden by a filter.
	 */
	public function test_jetpack_shortcodes_should_hook_pre_kses_override_filter_applies_correctly() {
		add_filter( 'jetpack_shortcodes_should_hook_pre_kses', '__return_true' );
		$this->assertTrue( jetpack_shortcodes_should_hook_pre_kses() );
		remove_filter( 'jetpack_shortcodes_should_hook_pre_kses', '__return_true' );
	}

	/**
	 * Gets the outside-tags replacement functions, each with a replacement.
	 *
	 * @return array[] The test data.
	 */
	public static function get_outside_tags_functions() {
		return array(
			'preg_replace'          => array( 'jetpack_preg_replace_outside_tags', '[x]' ),
			'preg_replace_callback' => array(
				'jetpack_preg_replace_callback_outside_tags',
				function () {
					return '[x]';
				},
			),
		);
	}

	/**
	 * Test that text the pattern fails on is kept, and the rest is still replaced.
	 *
	 * @dataProvider get_outside_tags_functions
	 *
	 * @param callable        $function    The function to test.
	 * @param string|callable $replacement The replacement or callback.
	 */
	#[DataProvider( 'get_outside_tags_functions' )]
	public function test_outside_tags_keeps_text_on_pcre_error( $function, $replacement ) {
		// Invalid UTF-8 makes a /u pattern fail.
		$this->assertSame( "<p>a\xff b</p><p>[x]</p>", $function( '/b/u', $replacement, "<p>a\xff b</p><p>b</p>" ) );
	}
}
