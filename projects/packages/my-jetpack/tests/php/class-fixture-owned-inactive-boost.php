<?php
/**
 * Product with a fixed state for the abilities tests.
 *
 * @package automattic/jetpack-my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

/**
 * Paid for but not switched on.
 */
class Fixture_Owned_Inactive_Boost extends Products\Boost {
	/**
	 * {@inheritDoc}
	 */
	public static function get_status() {
		return Products::STATUS_INACTIVE;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function is_owned() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function has_paid_plan_for_product() {
		return true;
	}
}
