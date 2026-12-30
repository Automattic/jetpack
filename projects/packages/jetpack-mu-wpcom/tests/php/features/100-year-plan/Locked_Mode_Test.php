<?php
/**
 * Tests for Locked Mode.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * @covers ::wpcom_lm_remove_post_capabilities
 * @covers ::wpcom_lm_maybe_add_map_meta_cap_filter
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[CoversFunction( 'wpcom_lm_remove_post_capabilities' )]
#[CoversFunction( 'wpcom_lm_maybe_add_map_meta_cap_filter' )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class Locked_Mode_Test extends \WorDBless\BaseTestCase {

	/**
	 * User IDs by role.
	 *
	 * @var array<string, int>
	 */
	private $users = array();

	/**
	 * Object IDs by fixture name, null for capabilities that take no object.
	 *
	 * @var array<string, int|null>
	 */
	private $objects = array();

	/**
	 * Set up an Author, an Editor and an Administrator, each with content, on a 100-Year Plan site.
	 */
	public function set_up() {
		parent::set_up();
		\Brain\Monkey\setUp();
		\Brain\Monkey\Functions\when( 'wpcom_site_has_feature' )->justReturn( true );
		// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath -- Loaded here, not at file scope, so its hooks stay out of other suites' process.
		require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/100-year-plan/locked-mode.php';

		foreach ( array( 'author', 'editor', 'administrator' ) as $role ) {
			$this->users[ $role ] = wp_insert_user(
				array(
					'user_login' => $role,
					'user_pass'  => 'password',
					'role'       => $role,
				)
			);
		}

		$this->objects = array(
			'author post'  => $this->insert_post( 'post', 'publish', 'author' ),
			'author draft' => $this->insert_post( 'post', 'draft', 'author' ),
			'admin page'   => $this->insert_post( 'page', 'publish', 'administrator' ),
			'author user'  => $this->users['author'],
			'none'         => null,
		);
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		\Brain\Monkey\tearDown();
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_locked_capabilities
	 *
	 * @param string $role   Role of the acting user.
	 * @param string $cap    Capability to check.
	 * @param string $object Fixture the capability applies to.
	 */
	#[DataProvider( 'provide_locked_capabilities' )]
	public function test_locked_mode_denies_changes_to_existing_content( $role, $cap, $object ) {
		$this->assertTrue( user_can( $this->users[ $role ], $cap, $this->objects[ $object ] ), 'The fixture should allow this without Locked Mode.' );

		$this->set_locked_mode( true );

		$this->assertFalse( user_can( $this->users[ $role ], $cap, $this->objects[ $object ] ) );
	}

	/**
	 * Meta capabilities that map to a capability Locked Mode removes.
	 *
	 * @return array
	 */
	public static function provide_locked_capabilities() {
		return array(
			'author edits own published post'     => array( 'author', 'edit_post', 'author post' ),
			'author deletes own published post'   => array( 'author', 'delete_post', 'author post' ),
			'author edits own draft'              => array( 'author', 'edit_post', 'author draft' ),
			'author publishes own draft'          => array( 'author', 'publish_post', 'author draft' ),
			'editor edits another user\'s post'   => array( 'editor', 'edit_post', 'author post' ),
			'editor deletes another user\'s post' => array( 'editor', 'delete_post', 'author post' ),
			'editor edits a page'                 => array( 'editor', 'edit_page', 'admin page' ),
			'editor deletes a page'               => array( 'editor', 'delete_page', 'admin page' ),
			'editor edits categories'             => array( 'editor', 'edit_categories', 'none' ),
			'editor deletes tags'                 => array( 'editor', 'delete_post_tags', 'none' ),
			'admin deletes a user'                => array( 'administrator', 'delete_user', 'author user' ),
			'admin removes a user'                => array( 'administrator', 'remove_user', 'author user' ),
		);
	}

	/**
	 * Reading stays allowed, and administrators can still turn Locked Mode off.
	 */
	public function test_locked_mode_keeps_read_access() {
		$this->set_locked_mode( true );

		$this->assertTrue( user_can( $this->users['administrator'], 'manage_options' ) );
		$this->assertTrue( user_can( $this->users['author'], 'read' ) );
		$this->assertTrue( user_can( $this->users['author'], 'read_post', $this->objects['author post'] ) );
	}

	/**
	 * Turns Locked Mode on or off the way the plugin does on load.
	 *
	 * @param bool $enabled Whether Locked Mode is on.
	 */
	private function set_locked_mode( $enabled ) {
		update_option( 'wpcom_locked_mode', $enabled );
		wpcom_lm_maybe_add_map_meta_cap_filter();
	}

	/**
	 * Inserts a post.
	 *
	 * @param string $type   Post type.
	 * @param string $status Post status.
	 * @param string $role   Role of the author.
	 * @return int
	 */
	private function insert_post( $type, $status, $role ) {
		return wp_insert_post(
			array(
				'post_type'   => $type,
				'post_status' => $status,
				'post_title'  => "$status $type",
				'post_author' => $this->users[ $role ],
			)
		);
	}
}
