<?php
/**
 * Tests for the plan owner label in the Users list.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-users-plan-owner/wpcom-users-plan-owner.php';

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Owner;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\CoversMethod;
use function Automattic\Jetpack\Jetpack_Mu_Wpcom\wpcom_users_plan_owner_ids;

/**
 * @covers ::Automattic\Jetpack\Jetpack_Mu_Wpcom\wpcom_users_plan_owner_ids
 * @covers ::Automattic\Jetpack\Jetpack_Mu_Wpcom\wpcom_users_is_plan_owner
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Owner::plan_owner_id
 */
#[CoversFunction( 'Automattic\Jetpack\Jetpack_Mu_Wpcom\wpcom_users_plan_owner_ids' )]
#[CoversFunction( 'Automattic\Jetpack\Jetpack_Mu_Wpcom\wpcom_users_is_plan_owner' )]
#[CoversMethod( Expiry_Owner::class, 'plan_owner_id' )]
class WPCOM_Users_Plan_Owner_Test extends \WorDBless\BaseTestCase {

	const SUBSCRIPTION_ID = '26532009';

	const OWNER_WPCOM_ID = 777;

	/**
	 * @var int
	 */
	private $owner_id;

	/**
	 * @var int
	 */
	private $other_admin_id;

	public function set_up() {
		parent::set_up();
		$this->owner_id       = $this->insert_admin( 'plan_owner' );
		$this->other_admin_id = $this->insert_admin( 'other_admin' );
		wp_set_current_user( $this->other_admin_id );

		$GLOBALS['wpcom_get_site_purchases_test_value'] = array(
			(object) array(
				'product_slug'    => 'business-bundle',
				'product_type'    => 'bundle',
				'expiry_date'     => gmdate( 'Y-m-d', time() + YEAR_IN_SECONDS ) . 'T00:00:00+00:00',
				'subscription_id' => self::SUBSCRIPTION_ID,
			),
		);
	}

	public function tear_down() {
		unset( $GLOBALS['wpcom_get_site_purchases_test_value'] );
		delete_transient( $this->owner_cache_key() );
		Constants::clear_constants();
		parent::tear_down();
	}

	public function test_labels_the_atomic_user_linked_to_the_owner_account() {
		update_user_meta( $this->owner_id, 'wpcom_user_id', (string) self::OWNER_WPCOM_ID );
		$this->set_plan_owner( self::OWNER_WPCOM_ID );

		$this->assertSame( array( $this->owner_id ), $this->plan_owner_ids() );
	}

	public function test_labels_the_simple_site_user_who_bought_the_plan() {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->set_plan_owner( $this->owner_id );

		$this->assertSame( array( $this->owner_id ), $this->plan_owner_ids() );
	}

	public function test_labels_no_one_on_a_site_without_a_plan() {
		$GLOBALS['wpcom_get_site_purchases_test_value'] = array();
		update_user_meta( $this->owner_id, 'wpcom_user_id', (string) self::OWNER_WPCOM_ID );
		$this->set_plan_owner( self::OWNER_WPCOM_ID );

		$this->assertSame( array(), $this->plan_owner_ids() );
	}

	private function insert_admin( string $login ): int {
		return wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => 'pass',
				'user_email' => $login . '@example.com',
				'role'       => 'administrator',
			)
		);
	}

	/**
	 * Record who bought the plan the way the lookup would have.
	 *
	 * @param int $wpcom_user_id WordPress.com user ID of the owner.
	 */
	private function set_plan_owner( int $wpcom_user_id ): void {
		set_transient( $this->owner_cache_key(), $wpcom_user_id, HOUR_IN_SECONDS );
	}

	private function owner_cache_key(): string {
		return Expiry_Owner::cache_key( array( 'subscription_id' => self::SUBSCRIPTION_ID ) );
	}

	/**
	 * The listed users the Users screen labels as plan owner.
	 *
	 * @return int[]
	 */
	private function plan_owner_ids(): array {
		return wpcom_users_plan_owner_ids( array( get_userdata( $this->owner_id ), get_userdata( $this->other_admin_id ) ) );
	}
}
