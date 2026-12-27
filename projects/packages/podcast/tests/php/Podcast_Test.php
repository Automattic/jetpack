<?php
/**
 * Tests for the Podcast loader class.
 *
 * @package automattic/jetpack-podcast
 */

namespace Automattic\Jetpack\Podcast\Tests;

use Automattic\Jetpack\Podcast\Podcast;
use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;
use WP_Term;

/**
 * @covers \Automattic\Jetpack\Podcast\Podcast
 */
#[CoversClass( Podcast::class )]
class Podcast_Test extends BaseTestCase {

	protected function tearDown(): void {
		unset( $_SERVER['A8C_PROXIED_REQUEST'] );
		remove_all_filters( 'jetpack_posts_to_podcast' );
		wp_set_current_user( 0 );
		WorDBless_Users::init()->clear_all_users();
		WorDBless_Options::init()->clear_options();
		wp_cache_flush();
		parent::tearDown();
	}

	/**
	 * `init()` wires the full package on any host without erroring.
	 */
	public function test_init_wires_cleanly_on_non_wpcom_host() {
		Podcast::init();
		$this->expectNotToPerformAssertions();
	}

	/**
	 * `PACKAGE_VERSION` is exposed for the changelogger version-constants
	 * mapping declared in `composer.json`.
	 */
	public function test_package_version_constant_is_defined() {
		$this->assertNotEmpty( Podcast::PACKAGE_VERSION );
	}

	public function test_add_episode_post_state_marks_only_podcast_category_posts() {
		if ( ! taxonomy_exists( 'category' ) ) {
			register_taxonomy( 'category', 'post', array( 'hierarchical' => true ) );
		}
		$category_id = 42;
		$term        = new WP_Term(
			(object) array(
				'term_id'          => $category_id,
				'name'             => 'Podcast',
				'slug'             => 'podcast',
				'taxonomy'         => 'category',
				'term_taxonomy_id' => $category_id,
			)
		);
		// WorDBless has no term tables, so prime the caches `has_category()` reads.
		wp_cache_set( $category_id, $term, 'terms' );
		$in_category = wp_insert_post( array( 'post_title' => 'Episode' ) );
		$outside     = wp_insert_post( array( 'post_title' => 'Other' ) );
		wp_cache_set( $in_category, array( $category_id ), 'category_relationships' );
		wp_cache_set( $outside, array(), 'category_relationships' );

		$this->assertSame( array(), Podcast::add_episode_post_state( array(), get_post( $in_category ) ) );

		update_option( 'podcasting_category_id', $category_id );

		$this->assertArrayHasKey( 'jetpack_podcast_episode', Podcast::add_episode_post_state( array(), get_post( $in_category ) ) );
		$this->assertSame( array(), Podcast::add_episode_post_state( array(), get_post( $outside ) ) );

		delete_option( 'podcasting_category_id' );
		update_option( 'podcasting_archive', 'podcast' );
		$terms_filter = static function ( $terms, $query ) use ( $term ) {
			if ( isset( $query->query_vars['slug'][0] ) && 'podcast' === $query->query_vars['slug'][0] ) {
				return array( $term );
			}
			return $terms;
		};
		add_filter( 'terms_pre_query', $terms_filter, 10, 2 );

		try {
			$this->assertArrayHasKey( 'jetpack_podcast_episode', Podcast::add_episode_post_state( array(), get_post( $in_category ) ) );
			$this->assertSame( array(), Podcast::add_episode_post_state( array(), get_post( $outside ) ) );
		} finally {
			remove_filter( 'terms_pre_query', $terms_filter, 10 );
			delete_option( 'podcasting_archive' );
		}
	}

	/**
	 * Posts to Podcast should be public for connected users without requiring
	 * the request to come through the A8C proxy.
	 */
	public function test_posts_to_podcast_is_enabled_for_connected_user_without_proxied_request() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'posts_to_podcast_connected_user',
				'user_pass'  => 'password',
			)
		);
		wp_set_current_user( $user_id );
		\Jetpack_Options::update_option(
			'user_tokens',
			array(
				$user_id => 'token.secret.' . $user_id,
			)
		);

		$_SERVER['A8C_PROXIED_REQUEST'] = '0';

		$this->assertTrue( Podcast::is_posts_to_podcast_enabled() );
	}
}
