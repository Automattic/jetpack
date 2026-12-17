<?php
/**
 * Product with a fixed state for the abilities tests.
 *
 * @package automattic/jetpack-my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

/**
 * Not owned and needing a plan.
 */
class Fixture_Unowned_Search extends Products\Search {
	/**
	 * {@inheritDoc}
	 */
	public static function get_status() {
		return Products::STATUS_NEEDS_PLAN;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function is_owned() {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function has_paid_plan_for_product() {
		return false;
	}
}
