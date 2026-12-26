<?php
/**
 * Custom CSS sanitization tests
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

use Automattic\Jetpack\Jetpack_Mu_Wpcom;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/custom-css/custom-css/preprocessors.php';
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/custom-css/custom-css.php';

/**
 * Tests for sanitizing Custom CSS.
 */
class Custom_CSS_Sanitize_Test extends \WorDBless\BaseTestCase {

	public function test_sanitize_css_preserves_text_selection_properties() {
		$declarations = '-webkit-touch-callout: none; -webkit-user-select: none; -khtml-user-select: none; -moz-user-select: none; -ms-user-select: none; user-select: none;';
		$sanitized    = Jetpack_Custom_CSS_Enhancements::sanitize_css(
			"body { $declarations unknown-property: none; }",
			array( 'force' => true )
		);

		$this->assertSame( "body { $declarations }", trim( preg_replace( '/\s+/', ' ', $sanitized ) ) );
	}
}
