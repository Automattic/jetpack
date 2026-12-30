<?php
/**
 * Post type restriction test cases for Classic and Inline Search.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Search;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Search_Post_Type_Restriction test cases
 */
class Search_Post_Type_Restriction_Test extends TestCase {

	/**
	 * Register a non-public post type and force search handling.
	 */
	protected function setUp(): void {
		parent::setUp();

		register_post_type( 'private_responses', array( 'public' => false ) );
		add_filter( 'jetpack_search_should_handle_query', '__return_true' );
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		unset( $_GET['post_type'] );
		unregister_post_type( 'private_responses' );
		remove_filter( 'jetpack_search_should_handle_query', '__return_true' );

		parent::tearDown();
	}

	/**
	 * Requested `post_type` values and the query var they should produce.
	 *
	 * @return array
	 */
	public static function provide_requested_post_types() {
		return array(
			'searchable type'       => array( 'page', array( 'page' ) ),
			'non-public type'       => array( 'private_responses', array() ),
			'mixed list'            => array( 'page,private_responses', array( 'page' ) ),
			'array with non-public' => array( array( 'private_responses', 'post' ), array( 'post' ) ),
		);
	}

	/**
	 * Only searchable post types from the request are put on the query.
	 *
	 * @dataProvider provide_requested_post_types
	 *
	 * @param string|array $requested Raw `post_type` request value.
	 * @param string|array $expected  Expected `post_type` query var.
	 */
	#[DataProvider( 'provide_requested_post_types' )]
	public function test_maybe_add_post_type_as_var_keeps_only_searchable_types( $requested, $expected ) {
		$_GET['post_type'] = $requested;
		$query             = new \WP_Query();
		$query->parse_query( array( 's' => 'hello' ) );

		Classic_Search::instance()->maybe_add_post_type_as_var( $query );

		$this->assertSame( $expected, $query->get( 'post_type' ) );
	}

	/**
	 * Search classes under test.
	 *
	 * @return array
	 */
	public static function provide_search_classes() {
		return array(
			'classic' => array( Classic_Search::class ),
			'inline'  => array( Inline_Search::class ),
		);
	}

	/**
	 * A query that Search refuses to run must not fall through to the core query.
	 *
	 * @dataProvider provide_search_classes
	 *
	 * @param string $search_class Search class name.
	 */
	#[DataProvider( 'provide_search_classes' )]
	public function test_blocked_query_returns_no_posts_instead_of_core_query( $search_class ) {
		$query = new \WP_Query();
		$query->parse_query(
			array(
				's'              => 'hello',
				'post_type'      => 'private_responses',
				'posts_per_page' => 10,
			)
		);

		$posts = $search_class::instance( 0 )->filter__posts_pre_query( null, $query );

		$this->assertSame( array(), $posts );
		$this->assertTrue( $query->is_404() );
	}
}
