<?php
/**
 * The AI Editor page, with a build directory a test can point anywhere.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Agent_Teaser_AI_Editor_Page;

/**
 * The AI Editor page, reading its wp-build output from the directory a test points it at, or else from the
 * package's own build directory.
 */
class Test_Agent_Teaser_AI_Editor_Page extends WPCOM_Agent_Teaser_AI_Editor_Page {

	/**
	 * Build directory override, or null for the package's own.
	 *
	 * @var string|null
	 */
	public static $build_dir = null;

	/**
	 * The build directory.
	 *
	 * @return string
	 */
	public static function build_dir() {
		return self::$build_dir ?? parent::build_dir();
	}
}
