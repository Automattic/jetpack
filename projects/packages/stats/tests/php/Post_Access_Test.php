<?php
/**
 * Tests the Post_Access class.
 *
 * @package jetpack-stats
 */

namespace Automattic\Jetpack\Stats;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests who may see a single post's stats.
 *
 * @covers \Automattic\Jetpack\Stats\Post_Access
 */
#[CoversClass( Post_Access::class )]
class Post_Access_Test extends StatsBaseTestCase {

	/**
	 * Register a post type with no public page.
	 */
	public function set_up() {
		parent::set_up();
		register_post_type( 'stats_response', array( 'public' => false ) );
	}

	/**
	 * Remove the post type and the global post.
	 */
	public function tear_down() {
		unregister_post_type( 'stats_response' );
		unset( $GLOBALS['post'] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Insert a post and log in a user with the given role.
	 *
	 * @param string $role        Role of the current user.
	 * @param string $post_status Post status.
	 * @param string $post_type   Post type.
	 * @return int The post ID.
	 */
	private function post_for( string $role, string $post_status, string $post_type = 'post' ): int {
		$author_id = wp_insert_user(
			array(
				'user_login' => 'post_access_author',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		$user_id   = wp_insert_user(
			array(
				'user_login' => 'post_access_' . $role,
				'user_pass'  => 'pass',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );

		return wp_insert_post(
			array(
				'post_title'  => 'Plans',
				'post_status' => $post_status,
				'post_type'   => $post_type,
				'post_author' => $author_id,
			)
		);
	}

	/**
	 * Data provider for test_can_view_post_stats.
	 *
	 * @return array
	 */
	public static function provide_posts(): array {
		return array(
			'subscriber, public post'     => array( 'subscriber', 'publish', 'post', true ),
			'subscriber, private post'    => array( 'subscriber', 'private', 'post', false ),
			'subscriber, draft'           => array( 'subscriber', 'draft', 'post', false ),
			'subscriber, no public page'  => array( 'subscriber', 'publish', 'stats_response', false ),
			'editor, private post'        => array( 'editor', 'private', 'post', true ),
			'administrator, private post' => array( 'administrator', 'private', 'post', true ),
		);
	}

	/**
	 * A post's stats follow who may open the post.
	 *
	 * @dataProvider provide_posts
	 *
	 * @param string $role        Role of the current user.
	 * @param string $post_status Post status.
	 * @param string $post_type   Post type.
	 * @param bool   $expected    Whether the stats may be seen.
	 */
	#[DataProvider( 'provide_posts' )]
	public function test_can_view_post_stats( string $role, string $post_status, string $post_type, bool $expected ) {
		$post_id = $this->post_for( $role, $post_status, $post_type );

		$this->assertSame( $expected, Post_Access::can_view_post_stats( $post_id ) );
	}

	/**
	 * ID 0 is the homepage, not the global post a template is showing.
	 */
	public function test_homepage_ignores_the_global_post() {
		$GLOBALS['post'] = get_post( $this->post_for( 'subscriber', 'private' ) );

		$this->assertTrue( Post_Access::can_view_post_stats( 0 ) );
	}

	/**
	 * A post the site no longer holds keeps its stats.
	 */
	public function test_deleted_post_passes() {
		$post_id = $this->post_for( 'subscriber', 'private' );
		wp_delete_post( $post_id, true );

		$this->assertTrue( Post_Access::can_view_post_stats( $post_id ) );
	}

	/**
	 * Anything that is not a post cannot be opened.
	 */
	public function test_can_open_refuses_a_non_post() {
		$this->assertFalse( Post_Access::can_open( null ) );
	}
}
