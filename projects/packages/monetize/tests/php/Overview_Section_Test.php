<?php
/**
 * Tests for the Overview section.
 *
 * @package automattic/jetpack-monetize
 */

namespace Automattic\Jetpack\Monetize\Sections;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Status\Cache;
use Closure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Monetize\Sections\Overview
 */
#[CoversClass( Overview::class )]
class Overview_Section_Test extends BaseTestCase {

	/**
	 * Start from no cached plan.
	 */
	public function set_up() {
		parent::set_up();
		self::reset_plan_cache();
	}

	/**
	 * Forget the host and the plan.
	 */
	public function tear_down() {
		Constants::clear_constants();
		Cache::clear();
		delete_option( Current_Plan::PLAN_OPTION );
		self::reset_plan_cache();
		parent::tear_down();
	}

	/**
	 * Empty Current_Plan's per-request cache, which outlives the option.
	 */
	private static function reset_plan_cache() {
		$reset = Closure::bind(
			/** @phan-closure-scope \Automattic\Jetpack\Current_Plan */
			static function () {
				// An empty array is a cache miss for Current_Plan::get().
				self::$active_plan_cache = array();
			},
			null,
			Current_Plan::class
		);
		$reset();
	}

	/**
	 * A host, a plan, and whether the referral card should be eligible, or null for no card.
	 *
	 * @return array[]
	 */
	public static function provide_plans() {
		$simple = array( 'IS_WPCOM' => true );
		$woa    = array(
			'ATOMIC_SITE_ID'       => 1,
			'ATOMIC_CLIENT_ID'     => 2,
			'WPCOMSH__PLUGIN_FILE' => 'wpcomsh.php',
		);

		return array(
			'self-hosted'              => array( array(), 'business-bundle', null ),
			'WoA without a WPCOM user' => array( $woa, 'business-bundle', null ),
			'Simple, free'             => array( $simple, 'free_plan', false ),
			'Simple, monthly'          => array( $simple, 'personal-bundle-monthly', false ),
			'Simple, no plan stored'   => array( $simple, null, false ),
			'Simple, a Jetpack plan'   => array( $simple, 'jetpack_creator_yearly', false ),
			'Simple, annual'           => array( $simple, 'personal-bundle', true ),
			'Simple, two-year'         => array( $simple, 'business-bundle-2y', true ),
		);
	}

	/**
	 * @dataProvider provide_plans
	 *
	 * @param array       $constants Host constants to set.
	 * @param string|null $slug      The stored plan, or null for none.
	 * @param bool|null   $eligible  Whether referrals are offered, or null for no card.
	 */
	#[DataProvider( 'provide_plans' )]
	public function test_referral_is_offered_on_paid_annual_wpcom_plans( $constants, $slug, $eligible ) {
		foreach ( $constants as $name => $value ) {
			Constants::set_constant( $name, $value );
		}
		if ( null !== $slug ) {
			update_option( Current_Plan::PLAN_OPTION, array( 'product_slug' => $slug ) );
		}

		$state = ( new Overview() )->get_state();

		if ( null === $eligible ) {
			$this->assertArrayNotHasKey( 'referral', $state );
			return;
		}
		$this->assertSame( $eligible, $state['referral']['eligible'] );
	}
}
