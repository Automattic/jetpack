<?php
/**
 * Test file for Automattic\Jetpack\Sync\Modules\Users
 *
 * @package automattic/jetpack-sync
 */

namespace Automattic\Jetpack\Sync;

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Class Users_Module_Test
 *
 * @covers Automattic\Jetpack\Sync\Modules\Users
 */
#[CoversClass( Modules\Users::class )]
class Users_Module_Test extends BaseTestCase {

	/**
	 * Runs after every test in this class.
	 */
	protected function tearDown(): void {
		remove_role( 'shop_manager' );
		remove_role( 'customer' );
		parent::tearDown();
	}

	/**
	 * A custom role syncs when it has a user level; the core-role fallback would hide a failure to detect it.
	 */
	public function test_synced_users_include_custom_roles_with_a_user_level() {
		add_role(
			'shop_manager',
			'Shop manager',
			array(
				'read'    => true,
				'level_9' => true,
			)
		);
		add_role( 'customer', 'Customer', array( 'read' => true ) );

		// Role names are LIKE-escaped (shop\_manager).
		$sql = str_replace( '\\', '', Modules\Users::get_synced_user_meta_sql() );

		$this->assertStringContainsString( '"shop_manager"', $sql );
		$this->assertStringNotContainsString( '"customer"', $sql );
	}
}
