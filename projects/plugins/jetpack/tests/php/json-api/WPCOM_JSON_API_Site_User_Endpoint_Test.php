<?php
/**
 * Tests for the site user endpoint.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/class.wpcom-json-api-site-user-endpoint.php';

/**
 * Tests the permission checks for updating a user.
 *
 * @covers \WPCOM_JSON_API_Site_User_Endpoint
 */
#[CoversClass( WPCOM_JSON_API_Site_User_Endpoint::class )]
class WPCOM_JSON_API_Site_User_Endpoint_Test extends WP_UnitTestCase {
	use WP_UnitTestCase_Fix;

	/**
	 * The API's request state before the test.
	 *
	 * @var array
	 */
	private $api_state;

	/** Save the API's request state. */
	public function set_up() {
		parent::set_up();

		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1' );
		}

		$api             = WPCOM_JSON_API::init();
		$this->api_state = array(
			'method'       => $api->method,
			'post_body'    => $api->post_body,
			'content_type' => $api->content_type,
		);
	}

	/** Restore the API's request state and the current user. */
	public function tear_down() {
		foreach ( $this->api_state as $name => $value ) {
			WPCOM_JSON_API::init()->$name = $value;
		}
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
	 * Create a user who can change roles but not edit other users.
	 *
	 * @return int User ID.
	 */
	private function create_role_manager() {
		if ( is_multisite() ) {
			return $this->create_user( 'administrator' );
		}

		$user_id = $this->create_user( 'subscriber' );
		$user    = get_userdata( $user_id );
		$user->add_cap( 'list_users' );
		$user->add_cap( 'promote_users' );
		return $user_id;
	}

	/**
	 * Update a user through the endpoint.
	 *
	 * @param int   $user_id The user to update.
	 * @param array $input   The request body.
	 * @return object|WP_Error
	 */
	private function update_user( $user_id, $input ) {
		$path     = '/sites/%s/users/%d';
		$endpoint = new WPCOM_JSON_API_Site_User_Endpoint(
			array(
				'stat'            => 'sites:1:user',
				'method'          => 'POST',
				'path'            => $path,
				'request_format'  => WPCOM_JSON_API_Site_User_Endpoint::$user_format,
				'response_format' => WPCOM_JSON_API_Site_User_Endpoint::$user_format,
			)
		);

		$endpoint->api->method       = 'POST';
		$endpoint->api->post_body    = wp_json_encode( $input, JSON_UNESCAPED_SLASHES );
		$endpoint->api->content_type = 'application/json';

		// @phan-suppress-next-line PhanTypeMismatchArgument -- The router passes the ID in the path as a string.
		return $endpoint->callback( $path, get_current_blog_id(), (string) $user_id );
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
			'name and role' => array(
				array(
					'name'  => 'Changed',
					'roles' => array( 'author' ),
				),
			),
		);
	}

	/**
	 * Changing a name requires permission to edit the user.
	 *
	 * @dataProvider provide_name_changes
	 * @param array $input The request body.
	 */
	#[DataProvider( 'provide_name_changes' )]
	public function test_name_change_requires_edit_user( $input ) {
		$member      = $this->create_user( 'editor' );
		$super_admin = $this->create_user( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( $super_admin );
		}
		wp_set_current_user( $this->create_role_manager() );

		$this->assert_update_refused( $member, $input );
		$this->assert_update_refused( $super_admin, $input );
	}

	/** Changing only a role doesn't require permission to edit the user. */
	public function test_role_change_does_not_require_edit_user() {
		$member = $this->create_user( 'editor' );
		wp_set_current_user( $this->create_role_manager() );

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

	/**
	 * Capabilities a plugin can deny for one user, and a request each should block.
	 *
	 * @return array
	 */
	public static function provide_protected_capabilities() {
		return array(
			'promote_user' => array( 'promote_user', array( 'roles' => array( 'author' ) ) ),
			'edit_user'    => array( 'edit_user', array( 'name' => 'Changed' ) ),
		);
	}

	/**
	 * A plugin can protect one user by comparing the ID strictly.
	 *
	 * @dataProvider provide_protected_capabilities
	 * @param string $denied_cap The capability to deny.
	 * @param array  $input      The request body.
	 */
	#[DataProvider( 'provide_protected_capabilities' )]
	public function test_update_respects_map_meta_cap( $denied_cap, $input ) {
		$member = $this->create_user( 'editor' );
		$admin  = $this->create_user( 'administrator' );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		wp_set_current_user( $admin );
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( $denied_cap, $member ) {
				return $denied_cap === $cap && isset( $args[0] ) && $member === $args[0] ? array( 'do_not_allow' ) : $caps;
			},
			10,
			4
		);

		$this->assert_update_refused( $member, $input );
	}
}
