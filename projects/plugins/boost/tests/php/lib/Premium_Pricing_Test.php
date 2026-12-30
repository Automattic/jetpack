<?php

namespace Automattic\Jetpack_Boost\Tests\Lib;

use Automattic\Jetpack\My_Jetpack\Wpcom_Products;
use Automattic\Jetpack_Boost\Lib\Premium_Pricing;
use Automattic\Jetpack_Boost\Tests\Base_TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @covers \Automattic\Jetpack_Boost\Lib\Premium_Pricing
 */
#[CoversClass( Premium_Pricing::class )]
class Premium_Pricing_Test extends Base_TestCase {
	public function test_preserves_coupon_and_introductory_billing_terms() {
		\Patchwork\redefine(
			Wpcom_Products::class . '::get_product_pricing',
			static function () {
				return array(
					'full_price'            => 120,
					'discount_price'        => 5,
					'currency_code'         => 'USD',
					'coupon_discount'       => 50,
					'is_introductory_offer' => true,
					'introductory_offer'    => (object) array(
						'interval_unit'                  => 'month',
						'interval_count'                 => 1,
						'transition_after_renewal_count' => 5,
						'reason'                         => (object) array( 'code' => 'already_used' ),
					),
				);
			}
		);

		$pricing = Premium_Pricing::get_yearly_pricing();
		$this->assertSame( 50, $pricing['couponDiscount'] );
		$this->assertSame(
			array(
				'intervalUnit'                => 'month',
				'intervalCount'               => 1,
				'transitionAfterRenewalCount' => 5,
				'reason'                      => true,
			),
			$pricing['introductoryOffer']
		);
	}
}
