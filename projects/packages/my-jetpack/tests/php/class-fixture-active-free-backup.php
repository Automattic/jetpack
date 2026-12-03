<?php
/**
 * Product with a fixed state for the abilities tests.
 *
 * @package automattic/jetpack-my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

/**
 * Active and owned, on a free plan.
 */
class Fixture_Active_Free_Backup extends Products\Backup {
	/**
	 * Status the fixture reports.
	 *
	 * @var string
	 */
	public static $status = Products::STATUS_ACTIVE;

	/**
	 * {@inheritDoc}
	 */
	public static function get_status() {
		return static::$status;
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
		return false;
	}
}
