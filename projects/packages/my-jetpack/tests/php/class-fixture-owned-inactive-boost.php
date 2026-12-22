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
	 * Whether the fixture's paid plan has lapsed.
	 *
	 * @var bool
	 */
	public static $expired = false;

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

	/**
	 * {@inheritDoc}
	 *
	 * @param bool $not_expired_after_cutoff Unused.
	 */
	public static function is_paid_plan_expired( $not_expired_after_cutoff = false ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Matches the parent signature.
		return static::$expired;
	}
}
