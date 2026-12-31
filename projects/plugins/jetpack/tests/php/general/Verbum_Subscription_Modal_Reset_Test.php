<?php
/**
 * Tests the one-time reset of the commenter subscription pop-up option.
 *
 * @package jetpack
 */

use Automattic\Jetpack\Status\Cache as Status_Cache;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @covers \Jetpack
 */
#[CoversClass( Jetpack::class )]
class Verbum_Subscription_Modal_Reset_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function tear_down() {
		Status_Cache::clear();
		parent::tear_down();
	}

	public function test_runs_on_jetpack_update() {
		$this->assertSame( 10, has_action( 'updating_jetpack_version', array( 'Jetpack', 'reset_verbum_subscription_modal_option' ) ) );
	}

	public function test_self_hosted_clears_stale_value_once() {
		Status_Cache::set( 'is_woa_site', false );
		update_option( 'jetpack_verbum_subscription_modal', 1 );

		Jetpack::reset_verbum_subscription_modal_option();
		$this->assertFalse( get_option( 'jetpack_verbum_subscription_modal' ) );

		update_option( 'jetpack_verbum_subscription_modal', 1 );
		Jetpack::reset_verbum_subscription_modal_option();
		$this->assertSame( 1, get_option( 'jetpack_verbum_subscription_modal' ) );
	}

	public function test_atomic_keeps_saved_value() {
		Status_Cache::set( 'is_woa_site', true );
		update_option( 'jetpack_verbum_subscription_modal', 1 );

		Jetpack::reset_verbum_subscription_modal_option();

		$this->assertSame( 1, get_option( 'jetpack_verbum_subscription_modal' ) );
	}
}
