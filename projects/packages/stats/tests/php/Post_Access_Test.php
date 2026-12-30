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
			'subscriber, retired type'    => array( 'subscriber', 'publish', 'retired_type', false ),
			'editor, retired type'        => array( 'editor', 'publish', 'retired_type', true ),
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

	/**
	 * Data provider for test_can_view_request_stats.
	 *
	 * @return array
	 */
	public static function provide_requests(): array {
		return array(
			'post in the path'   => array( 'stats/post/%d', array(), false ),
			'email in the path'  => array( 'stats//opens//emails//%d/rate', array(), false ),
			'post in the query'  => array( 'stats/utm/utm_source', array( 'post_id' => '%d' ), false ),
			'no post named'      => array( 'stats/top-posts', array( 'max' => '%d' ), true ),
			'homepage, ID 0'     => array( 'stats/utm/utm_source', array( 'post_id' => '0' ), true ),
			'post_id not scalar' => array( 'stats/utm/utm_source', array( 'post_id' => array( '%d' ) ), false ),
			'one of post_ids'    => array( 'stats/views/posts', array( 'post_ids' => '0,%d' ), false ),
		);
	}

	/**
	 * A stats path or its query naming a post the user may not open is refused.
	 *
	 * @dataProvider provide_requests
	 *
	 * @param string $path     The stats path, with %d for the post ID.
	 * @param array  $query    The query params, with %d for the post ID.
	 * @param bool   $expected Whether the stats may be seen.
	 */
	#[DataProvider( 'provide_requests' )]
	public function test_can_view_request_stats( string $path, array $query, bool $expected ) {
		$post_id = $this->post_for( 'subscriber', 'private' );
		array_walk_recursive(
			$query,
			static function ( &$value ) use ( $post_id ) {
				$value = sprintf( $value, $post_id );
			}
		);

		$this->assertSame( $expected, Post_Access::can_view_request_stats( sprintf( $path, $post_id ), $query ) );
	}

	/**
	 * Data provider for test_remove_hidden_posts_drops_page_urls_the_user_may_not_open.
	 *
	 * @return array
	 */
	public static function provide_page_url_readers(): array {
		return array(
			'subscriber' => array( 'subscriber', array( 'home', 'elsewhere', 'public' ), 3 ),
			'editor'     => array( 'editor', array( 'home', 'elsewhere', 'public', 'private', 'pretty' ), 0 ),
		);
	}

	/**
	 * Pages a video played on lose the on-site URLs the user cannot open, including ones that resolve to no post.
	 *
	 * @dataProvider provide_page_url_readers
	 *
	 * @param string   $role    Role of the current user.
	 * @param string[] $kept    Names of the URLs that stay.
	 * @param int      $lookups How many URLs are resolved to a post.
	 */
	#[DataProvider( 'provide_page_url_readers' )]
	public function test_remove_hidden_posts_drops_page_urls_the_user_may_not_open( string $role, array $kept, int $lookups ) {
		$public  = $this->post_for( $role, 'publish' );
		$private = wp_insert_post(
			array(
				'post_title'  => 'Secret',
				'post_status' => 'private',
				'post_author' => get_user_by( 'login', 'post_access_author' )->ID,
			)
		);
		$urls    = array(
			'home'      => home_url( '/' ),
			'elsewhere' => 'https://elsewhere.example/watch/',
			'public'    => home_url( '/?p=' . $public ),
			'private'   => home_url( '/?p=' . $private ),
			'pretty'    => home_url( '/2026/12/09/secret/' ),
		);
		$data    = array(
			'pages'        => array_values( $urls ),
			'pages_detail' => array_map(
				static function ( $url ) {
					return array(
						'url'     => $url,
						'post_id' => null,
					);
				},
				array_values( $urls )
			),
		);

		$resolved = 0;
		$count    = static function ( $url ) use ( &$resolved ) {
			++$resolved;
			return $url;
		};
		add_filter( 'url_to_postid', $count );
		$filtered = Post_Access::remove_hidden_posts( $data );
		remove_filter( 'url_to_postid', $count );
		$expected = array_values( array_intersect_key( $urls, array_flip( $kept ) ) );

		$this->assertSame( $expected, $filtered['pages'] );
		$this->assertSame( $expected, array_column( $filtered['pages_detail'], 'url' ) );
		$this->assertSame( $lookups * 2, $resolved, 'each list resolves only what a non-editor needs' );
	}

	/**
	 * Post lists lose the rows the user may not open, at any depth and in either decoded form.
	 */
	public function test_remove_hidden_posts() {
		$public  = $this->post_for( 'subscriber', 'publish' );
		$private = wp_insert_post(
			array(
				'post_title'  => 'Secret',
				'post_status' => 'private',
				'post_author' => get_user_by( 'login', 'post_access_author' )->ID,
			)
		);
		$rows    = static function ( string $field ) use ( $public, $private ) {
			return array( array( $field => 0 ), array( $field => $private ), array( $field => $public ) );
		};
		$kept    = static function ( string $field ) use ( $public ) {
			return array( array( $field => 0 ), array( $field => $public ) );
		};
		$data    = array(
			'days'      => array(
				'2026-12-01' => array(
					'postviews' => $rows( 'id' ),
					'data'      => $rows( 'post_id' ),
				),
			),
			'data'      => array( array( '2026-12-01', 5 ) ),
			'authors'   => array(
				array(
					'name'  => 'Ana',
					'posts' => $rows( 'id' ),
				),
			),
			'top_posts' => array( 'newsletter' => $rows( 'id' ) ),
			'utm'       => array( 'top_posts' => array( '0' => $rows( 'id' ) ) ),
			'plays'     => $rows( 'post_id' ),
			'posts'     => 3,
			'comments'  => array(
				'most_commented_post' => array(
					'id'   => $private,
					'name' => 'Secret',
				),
			),
		);

		$this->assertSame(
			array(
				'days'      => array(
					'2026-12-01' => array(
						'postviews' => $kept( 'id' ),
						'data'      => $kept( 'post_id' ),
					),
				),
				'data'      => array( array( '2026-12-01', 5 ) ),
				'authors'   => array(
					array(
						'name'  => 'Ana',
						'posts' => $kept( 'id' ),
					),
				),
				'top_posts' => array( 'newsletter' => $kept( 'id' ) ),
				'utm'       => array( 'top_posts' => array( '0' => $kept( 'id' ) ) ),
				'plays'     => $kept( 'post_id' ),
				'posts'     => 3,
				'comments'  => array( 'most_commented_post' => null ),
			),
			Post_Access::remove_hidden_posts( $data )
		);

		$decoded  = json_decode( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );
		$filtered = Post_Access::remove_hidden_posts( $decoded );
		$this->assertSame( wp_json_encode( Post_Access::remove_hidden_posts( $data ), JSON_UNESCAPED_SLASHES ), wp_json_encode( $filtered, JSON_UNESCAPED_SLASHES ) );
		$this->assertCount( 3, $decoded->days->{'2026-12-01'}->postviews, 'the decoded response passed in is left as it was' );
	}
}
