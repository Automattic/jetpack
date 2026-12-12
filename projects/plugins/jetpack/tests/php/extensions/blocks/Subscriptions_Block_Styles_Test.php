<?php
/**
 * Subscriptions Block style generation tests.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use function Automattic\Jetpack\Extensions\Subscriptions\get_element_styles_from_attributes;

/**
 * Tests for Subscriptions block inline border styles.
 *
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\get_element_styles_from_attributes
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\get_color_from_slug
 */
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\get_element_styles_from_attributes' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\get_color_from_slug' )]
class Subscriptions_Block_Styles_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Register theme and user color palettes for style resolution tests.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'wp_theme_json_data_theme', array( $this, 'filter_theme_palette' ) );
		add_filter( 'wp_theme_json_data_user', array( $this, 'filter_user_palette' ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
	}

	/**
	 * Clear cached theme.json data after hooks are restored.
	 */
	public function tear_down() {
		parent::tear_down();

		WP_Theme_JSON_Resolver::clean_cached_data();
	}

	/**
	 * Supply theme palette colors including slugs shared with core defaults.
	 *
	 * @param WP_Theme_JSON_Data $theme_json Theme JSON data object.
	 * @return WP_Theme_JSON_Data
	 */
	public function filter_theme_palette( $theme_json ) {
		return $theme_json->update_with(
			array(
				'version'  => 3,
				'settings' => array(
					'color' => array(
						'defaultPalette' => false,
						'palette'        => array(
							array(
								'name'  => 'Primary',
								'slug'  => 'primary',
								'color' => '#6d6d6d',
							),
							array(
								'name'  => 'Theme White',
								'slug'  => 'white',
								'color' => '#f5f5f5',
							),
							array(
								'name'  => 'Theme Black',
								'slug'  => 'black',
								'color' => '#1e1e1e',
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Supply user palette override for a theme color slug.
	 *
	 * @param WP_Theme_JSON_Data $theme_json User theme JSON data object.
	 * @return WP_Theme_JSON_Data
	 */
	public function filter_user_palette( $theme_json ) {
		return $theme_json->update_with(
			array(
				'version'  => 3,
				'settings' => array(
					'color' => array(
						'palette' => array(
							array(
								'name'  => 'Custom Black',
								'slug'  => 'black',
								'color' => '#2b2b2b',
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Border color attribute scenarios and expected inline CSS declarations.
	 *
	 * @return array<string, array{0: array, 1: ?string}>
	 */
	public static function provide_border_color_attributes() {
		return array(
			'theme palette slug resolves to hex color'     => array(
				array( 'borderColor' => 'primary' ),
				'border-color: #6d6d6d; border-style: solid;',
			),
			'theme palette override beats core default'    => array(
				array( 'borderColor' => 'white' ),
				'border-color: #f5f5f5; border-style: solid;',
			),
			'user palette override beats theme and core'   => array(
				array( 'borderColor' => 'black' ),
				'border-color: #2b2b2b; border-style: solid;',
			),
			'custom hex border color passes through'       => array(
				array( 'customBorderColor' => '#123456' ),
				'border-color: #123456; border-style: solid;',
			),
			'resolved palette slug beats custom color'     => array(
				array(
					'borderColor'       => 'primary',
					'customBorderColor' => '#abcdef',
				),
				'border-color: #6d6d6d; border-style: solid;',
			),
			'unresolved palette slug omits inline border'  => array(
				array( 'borderColor' => 'nonexistent' ),
				null,
			),
			'unsafe custom border color value is rejected' => array(
				array( 'customBorderColor' => '#123456; position: fixed' ),
				null,
			),
			'html entity delimiter in border color is rejected' => array(
				array( 'customBorderColor' => 'red&#59;position:fixed' ),
				null,
			),
			'unsafe css function in border color is rejected' => array(
				array( 'customBorderColor' => 'url(https://example.com/x)' ),
				null,
			),
		);
	}

	/**
	 * Border color attributes emit resolved inline CSS for both input and submit button.
	 *
	 * @dataProvider provide_border_color_attributes
	 *
	 * @param array       $attributes     Block attributes.
	 * @param string|null $expected_style Expected border declaration, or null when omitted.
	 */
	#[DataProvider( 'provide_border_color_attributes' )]
	public function test_border_color_resolves_in_element_styles( $attributes, $expected_style ) {
		$styles = get_element_styles_from_attributes( $attributes );

		foreach ( array( 'email_field', 'submit_button' ) as $element ) {
			if ( null === $expected_style ) {
				$this->assertStringNotContainsString( 'border-color:', $styles[ $element ], "Element: $element" );
				$this->assertStringNotContainsString( 'border-style: solid;', $styles[ $element ], "Element: $element" );
			} else {
				$this->assertStringContainsString( $expected_style, $styles[ $element ], "Element: $element" );
				$this->assertSame( 1, substr_count( $styles[ $element ], 'border-color:' ), "Element: $element" );
			}
		}
	}
}
