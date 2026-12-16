<?php
/**
 * Test plans and purchases for the paywall rules APIs.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Current_Plan;

/**
 * Jetpack checks the cached feature list until wpcomsh registers the feature on Atomic.
 *
 * @method static WP_UnitTest_Factory factory()
 */
trait Paywall_Rules_Fixtures {

	/**
	 * @var object|null
	 */
	private $atomic_purchases_override;

	/**
	 * Set the site's plan at the source used by Current_Plan::supports().
	 *
	 * @param bool $eligible Whether the plan includes paywall rules.
	 */
	private function set_eligible( $eligible ) {
		if ( '1' === getenv( 'JETPACK_TEST_WPCOMSH' ) ) {
			$this->reset_paywall_plan();
			$this->atomic_purchases_override = \Patchwork\redefine(
				'Atomic_Persistent_Data::__get',
				function ( $key ) use ( $eligible ) {
					if ( 'WPCOM_PURCHASES' !== $key ) {
						return \Patchwork\relay();
					}
					$purchases = $eligible ? array( array( 'product_slug' => 'business-bundle' ) ) : array();
					return wp_json_encode( $purchases, JSON_UNESCAPED_SLASHES );
				}
			);
			return;
		}

		Current_Plan::update_from_site_record(
			array(
				'plan' => array(
					'product_slug' => $eligible ? 'business-bundle' : 'jetpack_free',
					'features'     => array( 'active' => $eligible ? array( Jetpack_Memberships_Paywall_Rules::PLAN_FEATURE ) : array() ),
				),
			)
		);
	}

	private function reset_paywall_plan() {
		if ( $this->atomic_purchases_override ) {
			\Patchwork\restore( $this->atomic_purchases_override );
			$this->atomic_purchases_override = null;
		}
		Current_Plan::update_from_site_record( array( 'plan' => array() ) );
	}

	/**
	 * Create a newsletter plan.
	 *
	 * @param string $interval Interval.
	 * @param string $currency Currency.
	 * @return int Plan ID.
	 */
	private function create_plan( $interval = '1 month', $currency = 'USD' ) {
		$plan_id = self::factory()->post->create( array( 'post_type' => Jetpack_Memberships::$post_type_plan ) );
		update_post_meta( $plan_id, 'jetpack_memberships_type', Jetpack_Memberships::$type_tier );
		update_post_meta( $plan_id, 'jetpack_memberships_interval', $interval );
		update_post_meta( $plan_id, 'jetpack_memberships_currency', $currency );
		update_post_meta( $plan_id, 'jetpack_memberships_price', 10 );
		return $plan_id;
	}
}
