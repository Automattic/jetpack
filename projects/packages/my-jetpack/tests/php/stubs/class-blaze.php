<?php
/**
 * Stands in for the Blaze package, which My Jetpack doesn't depend on.
 *
 * @package automattic/my-jetpack
 */

namespace Automattic\Jetpack;

/**
 * Answers whether Blaze can run with the reason a test sets.
 */
class Blaze {
	/**
	 * Whether Blaze can run here.
	 *
	 * @return array
	 */
	public static function should_initialize() {
		$reason = $GLOBALS['my_jetpack_test_blaze_reason'];

		return array(
			'can_init' => null === $reason,
			'reason'   => $reason,
		);
	}
}
