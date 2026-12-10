<?php
/**
 * Tests for the site user endpoint.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/class.wpcom-json-api-site-user-endpoint.php';

/**
 * Tests the permission checks for updating a user.
 *
 * @covers \WPCOM_JSON_API_Site_User_Endpoint
 */
#[AllowMockObjectsWithoutExpectations /* Partial stubs require PHPUnit 12.5. */]
#[CoversClass( WPCOM_JSON_API_Site_User_Endpoint::class )]
class WPCOM_JSON_API_Site_User_Endpoint_Test extends WP_UnitTestCase {
	use WP_UnitTestCase_Fix;

	/** Reset the current user. */
	public function tear_down() {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Create a user with known names.
	 *
	 * @param string $role The user's role.
	 * @return int User ID.
	 */
	private function create_user( $role ) {
		return self::factory()->user->create(
			array(
				'role'         => $role,
				'first_name'   => 'Original',
				'last_name'    => 'Original',
				'display_name' => 'Original',
			)
		);
	}

	/**
	 * Update a user through the endpoint.
	 *
	 * @param int   $user_id The user to update.
	 * @param array $input   The request body.
	 * @return object|WP_Error
	 */
	private function update_user( $user_id, $input ) {
		$endpoint = $this->createPartialMock( WPCOM_JSON_API_Site_User_Endpoint::class, array( 'input', 'get_user' ) );
		$endpoint->method( 'input' )->willReturn( $input );
		$endpoint->method( 'get_user' )->willReturnCallback( 'get_userdata' );

		return $endpoint->update_user( $user_id, get_current_blog_id() );
	}

	/**
	 * Assert that an update is refused and changes nothing.
	 *
	 * @param int   $user_id The user to update.
	 * @param array $input   The request body.
	 */
	private function assert_update_refused( $user_id, $input ) {
		$roles  = get_userdata( $user_id )->roles;
		$result = $this->update_user( $user_id, $input );

		$this->assertWPError( $result );
		$this->assertSame( 403, $result->get_error_data() );

		$user = get_userdata( $user_id );
		$this->assertSame( 'Original', $user->first_name );
		$this->assertSame( 'Original', $user->last_name );
		$this->assertSame( 'Original', $user->display_name );
		$this->assertSame( $roles, $user->roles );
	}

	/**
	 * Request bodies that change a name.
	 *
	 * @return array
	 */
	public static function provide_name_changes() {
		return array(
			'first name'    => array( array( 'first_name' => 'Changed' ) ),
			'last name'     => array( array( 'last_name' => 'Changed' ) ),
			'name'          => array( array( 'name' => 'Changed' ) ),
			'display name'  => array( array( 'display_name' => 'Changed' ) ),
			'name and role' => array(
				array(
					'name'  => 'Changed',
					'roles' => array( 'author' ),
				),
			),
		);
	}

	/**
	 * A site admin on multisite can't rename other members.
	 *
	 * @dataProvider provide_name_changes
	 * @param array $input The request body.
	 */
	#[DataProvider( 'provide_name_changes' )]
	public function test_multisite_site_admin_cannot_rename_members( $input ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Only multisite reserves editing other users for network admins.' );
		}

		$member      = $this->create_user( 'editor' );
		$super_admin = $this->create_user( 'administrator' );
		grant_super_admin( $super_admin );
		wp_set_current_user( $this->create_user( 'administrator' ) );

		$this->assert_update_refused( $member, $input );
		$this->assert_update_refused( $super_admin, $input );
	}

	/** Site admins can change roles, on single sites and multisite. */
	public function test_site_admin_can_change_roles() {
		$member = $this->create_user( 'editor' );
		wp_set_current_user( $this->create_user( 'administrator' ) );

		$this->assertNotWPError( $this->update_user( $member, array( 'roles' => array( 'author' ) ) ) );
		$this->assertSame( array( 'author' ), get_userdata( $member )->roles );
	}

	/** Admins can rename themselves. */
	public function test_admin_can_rename_themselves() {
		$admin = $this->create_user( 'administrator' );
		wp_set_current_user( $admin );

		$this->assertNotWPError( $this->update_user( $admin, array( 'name' => 'Changed' ) ) );
		$this->assertSame( 'Changed', get_userdata( $admin )->display_name );
	}

	/** Admins on single sites and super admins on multisite can rename members. */
	public function test_user_editors_can_rename_members() {
		$member = $this->create_user( 'editor' );
		$admin  = $this->create_user( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		wp_set_current_user( $admin );

		$this->assertNotWPError( $this->update_user( $member, array( 'name' => 'Changed' ) ) );
		$this->assertSame( 'Changed', get_userdata( $member )->display_name );
	}

	/** A plugin can protect a user from role changes. */
	public function test_role_change_respects_promote_user() {
		$member = $this->create_user( 'editor' );
		wp_set_current_user( $this->create_user( 'administrator' ) );
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( $member ) {
				return 'promote_user' === $cap && $member === (int) $args[0] ? array( 'do_not_allow' ) : $caps;
			},
			10,
			4
		);

		$this->assert_update_refused( $member, array( 'roles' => array( 'author' ) ) );
	}

	/** On single sites, changing a role also needs permission to edit the user. */
	public function test_single_site_role_change_requires_edit_user() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Site admins on multisite change roles without being able to edit users.' );
		}

		$member   = $this->create_user( 'editor' );
		$promoter = $this->create_user( 'subscriber' );
		get_userdata( $promoter )->add_cap( 'promote_users' );
		wp_set_current_user( $promoter );

		$this->assert_update_refused( $member, array( 'roles' => array( 'author' ) ) );
	}
}
