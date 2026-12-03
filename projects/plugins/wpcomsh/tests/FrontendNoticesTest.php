<?php
/**
 * Frontend Notices Test file.
 *
 * @package wpcomsh
 */

/**
 * Class FrontendNoticesTest.
 */
class FrontendNoticesTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Test should display gift notice when plan expired.
	 */
	public function test_should_display_gift_notice_when_plan_expired() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle',
			'expiry_date'  => ( new DateTime() )->sub( new DateInterval( 'P1D' ) )->format( 'c' ),
			'auto_renew'   => false,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertTrue( $gifting_banner->should_display_expiring_plan_notice() );
	}

	/**
	 * Test should display gift notice when monthly plan expiring under 5 days.
	 */
	public function test_should_display_gift_notice_when_monthly_plan_expiring_under_5_days() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle-monthly',
			'expiry_date'  => ( new DateTime() )->add( new DateInterval( 'P4D' ) )->format( 'c' ),
			'auto_renew'   => false,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertTrue( $gifting_banner->should_display_expiring_plan_notice() );
	}

	/**
	 * Test should not display gift notice when monthly plan expiring more than 5 days out.
	 */
	public function test_should_not_display_gift_notice_when_monthly_plan_expiring_more_than_5_days_out() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle-monthly',
			'expiry_date'  => ( new DateTime() )->add( new DateInterval( 'P6D' ) )->format( 'c' ),
			'auto_renew'   => false,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertFalse( $gifting_banner->should_display_expiring_plan_notice() );
	}

	/**
	 * Test should display gift notice when annual plan expiring under 54 days.
	 */
	public function test_should_display_gift_notice_when_annual_plan_expiring_under_54_days() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle',
			'expiry_date'  => ( new DateTime() )->add( new DateInterval( 'P53D' ) )->format( 'c' ),
			'auto_renew'   => false,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertTrue( $gifting_banner->should_display_expiring_plan_notice() );
	}

	/**
	 * Test should not display gift notice when annual plan expiring more than 54 days out.
	 */
	public function test_should_not_display_gift_notice_when_annual_plan_expiring_more_than_54_days_out() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle',
			'expiry_date'  => ( new DateTime() )->add( new DateInterval( 'P55D' ) )->format( 'c' ),
			'auto_renew'   => false,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertFalse( $gifting_banner->should_display_expiring_plan_notice() );
	}

	/**
	 * Test should not display gift notice when plan unknown.
	 */
	public function test_should_not_display_gift_notice_when_plan_unknown() {
		$business_plan_purchase = array(
			'product_slug' => 'unknown',
			'expiry_date'  => ( new DateTime() )->sub( new DateInterval( 'P1D' ) )->format( 'c' ),
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertFalse( $gifting_banner->should_display_expiring_plan_notice() );
	}

	/**
	 * Test should not display gift notice when plan auto renew on and gifting toggle has not been set.
	 */
	public function test_should_not_display_gift_notice_when_plan_auto_renew_on() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle',
			'expiry_date'  => ( new DateTime() )->sub( new DateInterval( 'P1D' ) )->format( 'c' ),
			'auto_renew'   => true,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertFalse( $gifting_banner->should_display_expiring_plan_notice() );
	}

	/**
	 * Test should display gift notice when gifting toggle it true.
	 */
	public function test_should_display_gift_notice_when_option_true() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle',
			'expiry_date'  => ( new DateTime() )->sub( new DateInterval( 'P1D' ) )->format( 'c' ),
			'auto_renew'   => true,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		add_option( 'wpcom_gifting_subscription', true );
		$this->assertTrue( $gifting_banner->should_display_expiring_plan_notice() );
		delete_option( 'wpcom_gifting_subscription' );
	}

	/**
	 * Test should not display gift notice when gifting option disabled.
	 */
	public function test_should_not_display_gift_notice_when_gifting_option_disabled() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle',
			'expiry_date'  => ( new DateTime() )->sub( new DateInterval( 'P1D' ) )->format( 'c' ),
			'auto_renew'   => false,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertTrue( $gifting_banner->should_display_expiring_plan_notice() );

		add_option( 'wpcom_gifting_subscription', false );
		$this->assertFalse( $gifting_banner->should_display_expiring_plan_notice() );
		delete_option( 'wpcom_gifting_subscription' );
	}

	/**
	 * Test should not display gift notice on a site WordPress.com hides its promotions on.
	 */
	public function test_should_not_display_gift_notice_when_promotions_hidden() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle',
			'expiry_date'  => ( new DateTime() )->sub( new DateInterval( 'P1D' ) )->format( 'c' ),
			'auto_renew'   => false,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertTrue( $gifting_banner->should_display_expiring_plan_notice() );

		Atomic_Persistent_Data::set( 'site_sticker_hide-wpcom-promotions', true );
		$this->assertFalse( $gifting_banner->should_display_expiring_plan_notice() );
		Atomic_Persistent_Data::delete( 'site_sticker_hide-wpcom-promotions' );
	}

	/**
	 * Test should not display gift notice when no purchases.
	 */
	public function test_should_not_display_gift_notice_when_no_purchases() {
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array(), JSON_UNESCAPED_SLASHES ) );
		$gifting_banner = new Gifting_Banner();
		$this->assertFalse( $gifting_banner->should_display_expiring_plan_notice() );
	}

	/**
	 * The expiry banner from jetpack-mu-wpcom is due for an admin of a site
	 * whose plan has lapsed; a visitor never gets it, so the gifting banner
	 * stays theirs.
	 */
	public function test_gifting_banner_stands_down_for_the_expiry_banner() {
		$business_plan_purchase = array(
			'product_slug' => 'business-bundle',
			'expiry_date'  => ( new DateTime() )->sub( new DateInterval( 'P1D' ) )->format( 'c' ),
			'auto_renew'   => false,
		);
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $business_plan_purchase ), JSON_UNESCAPED_SLASHES ) );

		wp_set_current_user( 0 );
		$this->flush_expiry_notice_memos();
		$gifting_banner = new Gifting_Banner();
		$gifting_banner->init();
		$this->assertNotFalse( has_action( 'wp_head', array( $gifting_banner, 'inject_gifting_banner_wpcomsh' ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->flush_expiry_notice_memos();
		$gifting_banner = new Gifting_Banner();
		$gifting_banner->init();
		$this->assertFalse( has_action( 'wp_head', array( $gifting_banner, 'inject_gifting_banner_wpcomsh' ) ) );

		Atomic_Persistent_Data::delete( 'WPCOM_PURCHASES' );
	}

	/**
	 * The expiry notices answer once per request; the test changes the user
	 * between two answers.
	 */
	private function flush_expiry_notice_memos(): void {
		wpcom_expiry_notices_eligible_state( true );
	}
}
