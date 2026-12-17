<?php
/**
 * Tests the logo package
 *
 * @package automattic/jetpack-logo
 */

use Automattic\Jetpack\Assets\Logo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class Logo_Test
 */
class Logo_Test extends TestCase {

	/**
	 * Original registered admin color schemes.
	 *
	 * @var mixed
	 */
	private $admin_color_schemes;

	/**
	 * Original admin menu.
	 *
	 * @var mixed
	 */
	private $admin_menu;

	/**
	 * Original WordPress version.
	 *
	 * @var mixed
	 */
	private $wp_version;

	/**
	 * Save the registered admin color schemes before each test.
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->admin_color_schemes = $GLOBALS['_wp_admin_css_colors'] ?? null;
		$this->admin_menu          = $GLOBALS['menu'] ?? null;
		$this->wp_version          = $GLOBALS['wp_version'] ?? null;
	}

	/**
	 * Restore the registered admin color schemes after each test.
	 */
	protected function tearDown(): void {
		if ( null === $this->admin_color_schemes ) {
			unset( $GLOBALS['_wp_admin_css_colors'] );
		} else {
			$GLOBALS['_wp_admin_css_colors'] = $this->admin_color_schemes;
		}

		if ( null === $this->admin_menu ) {
			unset( $GLOBALS['menu'] );
		} else {
			$GLOBALS['menu'] = $this->admin_menu;
		}

		if ( null === $this->wp_version ) {
			unset( $GLOBALS['wp_version'] );
		} else {
			$GLOBALS['wp_version'] = $this->wp_version;
		}

		parent::tearDown();
	}

	/**
	 * Ensure the rendered logo has all the CSS classes needed for styling.
	 */
	public function test_constructor_default_logo() {
		$logo        = new Logo();
		$logo_render = $logo->render();
		$this->assertStringContainsString( '<svg xmlns="http://www.w3.org/2000/svg"', $logo_render );
		$this->assertStringContainsString( 'class="jetpack-logo"', $logo_render );
		$this->assertStringContainsString( 'class="jetpack-logo__icon-circle"', $logo_render );
		$this->assertEquals( 2, preg_match_all( '/class="jetpack-logo__icon-triangle"/', $logo_render ) );
		$this->assertStringContainsString( 'class="jetpack-logo__text"', $logo_render );
	}

	/**
	 * Ensure get_base64_logo retains its white default color.
	 */
	public function test_get_base64_logo_default_color() {
		$logo   = new Logo();
		$result = $logo->get_base64_logo();
		$this->assertStringStartsWith( 'data:image/svg+xml;base64,', $result );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a generated SVG for assertions.
		$decoded = base64_decode( substr( $result, strlen( 'data:image/svg+xml;base64,' ) ) );
		$this->assertStringContainsString( '#ffffff', $decoded );
	}

	/**
	 * Ensure get_base64_logo respects a custom color argument.
	 */
	public function test_get_base64_logo_custom_color() {
		$logo   = new Logo();
		$result = $logo->get_base64_logo( '#a7aaad' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a generated SVG for assertions.
		$decoded = base64_decode( substr( $result, strlen( 'data:image/svg+xml;base64,' ) ) );
		$this->assertStringContainsString( '#a7aaad', $decoded );
		$this->assertStringNotContainsString( '#ffffff', $decoded );
	}

	/**
	 * Ensure the admin menu logo uses the same base color as WordPress's SVG painter.
	 */
	public function test_get_base64_admin_menu_logo_uses_registered_scheme_color() {
		$GLOBALS['_wp_admin_css_colors'] = array(
			'coffee' => (object) array(
				'icon_colors' => array( 'base' => '#c7a589' ),
			),
			'modern' => (object) array(
				'icon_colors' => array( 'base' => '#f0f0f1' ),
			),
		);

		$logo   = new Logo();
		$result = $logo->get_base64_admin_menu_logo( 'coffee' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a generated SVG for assertions.
		$decoded = base64_decode( substr( $result, strlen( 'data:image/svg+xml;base64,' ) ) );
		$this->assertStringContainsString( '#c7a589', $decoded );
		$this->assertStringNotContainsString( '#f0f0f1', $decoded );
	}

	/**
	 * Ensure the admin menu logo uses WordPress's default base color without a registered scheme.
	 */
	public function test_get_base64_admin_menu_logo_default_color() {
		$GLOBALS['_wp_admin_css_colors'] = array();

		$logo   = new Logo();
		$result = $logo->get_base64_admin_menu_logo();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a generated SVG for assertions.
		$decoded = base64_decode( substr( $result, strlen( 'data:image/svg+xml;base64,' ) ) );
		$this->assertStringContainsString( '#a7aaad', $decoded );
	}

	/**
	 * Ensure only WordPress 7.2 and later, pre-releases included, get the core-size menu icon.
	 *
	 * @dataProvider provide_wp_versions_for_admin_menu_logo
	 *
	 * @param string|null $wp_version       WordPress version, or null when it is not set.
	 * @param string      $expected_viewbox The viewBox the menu icon should use.
	 */
	#[DataProvider( 'provide_wp_versions_for_admin_menu_logo' )]
	public function test_get_base64_admin_menu_logo_size_follows_wp_version( $wp_version, $expected_viewbox ) {
		$GLOBALS['_wp_admin_css_colors'] = array(
			'modern' => (object) array(
				'icon_colors' => array( 'base' => '#f3f1f1' ),
			),
		);
		if ( null === $wp_version ) {
			unset( $GLOBALS['wp_version'] );
		} else {
			$GLOBALS['wp_version'] = $wp_version;
		}

		$result = ( new Logo() )->get_base64_admin_menu_logo( 'modern' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a generated SVG for assertions.
		$decoded = base64_decode( substr( $result, strlen( 'data:image/svg+xml;base64,' ) ) );
		$this->assertStringContainsString( 'viewBox="' . $expected_viewbox . '"', $decoded );
		$this->assertStringContainsString( 'fill="#f3f1f1"', $decoded );
	}

	/**
	 * WordPress versions and the menu icon viewBox each should get.
	 *
	 * @return array
	 */
	public static function provide_wp_versions_for_admin_menu_logo() {
		return array(
			'7.1'           => array( '7.1.2', '-4 -5 41 41' ),
			'7.2 alpha'     => array( '7.2-alpha-61234-src', '-4 -5 41 41' ),
			'no version'    => array( null, '-4 -5 41 41' ),
			'7.2 beta'      => array( '7.2-beta1', '0 0 24 24' ),
			'7.2 beta src'  => array( '7.2-beta3-61500-src', '0 0 24 24' ),
			'7.2 RC'        => array( '7.2-RC1', '0 0 24 24' ),
			'7.2'           => array( '7.2', '0 0 24 24' ),
			'7.2 minor'     => array( '7.2.1', '0 0 24 24' ),
			'later release' => array( '7.3', '0 0 24 24' ),
		);
	}

	/**
	 * Ensure the menu icon is refreshed after WordPress registers admin color schemes.
	 */
	public function test_set_admin_menu_logo_uses_registered_scheme_color() {
		$GLOBALS['_wp_admin_css_colors'] = array(
			'modern' => (object) array(
				'icon_colors' => array( 'base' => '#f3f1f1' ),
			),
		);
		$GLOBALS['menu']                 = array(
			3 => array( 'Jetpack', 'jetpack_admin_page', 'jetpack', 'Jetpack', '', '', 'old-icon' ),
			4 => array( 'Other', 'manage_options', 'other', 'Other', '', '', 'other-icon' ),
		);

		Logo::set_admin_menu_logo();

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a generated SVG for assertions.
		$decoded = base64_decode( substr( $GLOBALS['menu'][3][6], strlen( 'data:image/svg+xml;base64,' ) ) );
		$this->assertStringContainsString( '#f3f1f1', $decoded );
		$this->assertSame( 'other-icon', $GLOBALS['menu'][4][6] );
	}
}
