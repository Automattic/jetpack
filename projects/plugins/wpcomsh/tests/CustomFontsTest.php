<?php
/**
 * Custom Fonts integration tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers ::wpcomsh_custom_fonts_loading_decision
 * @covers ::wpcomsh_custom_fonts_font_file_origin
 * @covers ::wpcomsh_custom_fonts_report_loading_mode
 */
#[CoversFunction( 'wpcomsh_custom_fonts_font_file_origin' )]
#[CoversFunction( 'wpcomsh_custom_fonts_loading_decision' )]
#[CoversFunction( 'wpcomsh_custom_fonts_report_loading_mode' )]
class CustomFontsTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function test_atomic_overrides_the_loading_decision() {
		$this->assertSame(
			array(
				'mode' => 'native',
				'rule' => 'atomic',
			),
			apply_filters( 'jetpack_fonts_loading_decision', array( 'mode' => 'loader' ) )
		);
	}

	/**
	 * @dataProvider font_file_origins
	 * @param string $url      Font stylesheet URL.
	 * @param string $expected Expected font-file origin.
	 */
	#[DataProvider( 'font_file_origins' )]
	public function test_font_file_origin_matches_the_stylesheet_host( $url, $expected ) {
		$this->assertSame(
			$expected,
			apply_filters( 'jetpack_fonts_font_file_origin', 'https://fonts.gstatic.com', $url )
		);
	}

	/**
	 * @return array
	 */
	public static function font_file_origins() {
		return array(
			'proxy'          => array( 'https://fonts-api.wp.com/css?family=Roboto', 'https://fonts.wp.com' ),
			'other provider' => array( 'https://fonts.googleapis.com/css?family=Roboto', 'https://fonts.gstatic.com' ),
			'host substring' => array( 'https://fonts-api.wp.com.example.com/css', 'https://fonts.gstatic.com' ),
			'no host'        => array( '/fonts.css', 'https://fonts.gstatic.com' ),
		);
	}

	/**
	 * @dataProvider loading_modes
	 * @param string $mode Reported font loading mode.
	 */
	#[DataProvider( 'loading_modes' )]
	public function test_loading_mode_is_added_to_existing_atomic_rum_properties( $mode ) {
		$props = array( 'existing' => 'value' );
		$this->assertSame( $props, apply_filters( 'wpcomsh_rum_kv', $props ) );

		do_action( 'jetpack_fonts_loading_mode', $mode );

		$this->assertSame(
			array(
				'existing'             => 'value',
				'font_type'            => 'customizer',
				'font_customizer_mode' => $mode,
			),
			apply_filters( 'wpcomsh_rum_kv', $props )
		);
		$this->assertFalse( apply_filters( 'wpcomsh_rum_kv', false ) );
	}

	/**
	 * @return array
	 */
	public static function loading_modes() {
		return array(
			'native' => array( 'native' ),
			'mixed'  => array( 'mixed' ),
			'loader' => array( 'loader' ),
		);
	}
}
