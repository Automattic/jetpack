<?php

namespace Automattic\Jetpack_Boost\Tests\Modules\Optimizations\Page_Cache;

use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Boost_Cache;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Request;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class Boost_Cache_Test extends TestCase {

	public function setUp(): void {
		parent::setUp();
		\Brain\Monkey\setUp();

		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			define( 'WP_CONTENT_DIR', '/tmp/wordpress/wp-content' );
		}
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}
		require_once __DIR__ . '/../../../../../app/modules/optimizations/page-cache/pre-wordpress/class-boost-cache.php';
	}

	public function tearDown(): void {
		\Brain\Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @dataProvider site_wide_transitions
	 */
	#[DataProvider( 'site_wide_transitions' )]
	public function test_site_wide_post_transitions_rebuild_only_when_styles_can_change( $post_type, $old_status, $post_content, $rebuilds ) {
		$cache = $this->createPartialMock( Boost_Cache::class, array( 'rebuild_all' ) );
		$cache->expects( $rebuilds ? $this->once() : $this->never() )->method( 'rebuild_all' );

		$post = (object) array(
			'post_type'    => $post_type,
			'post_content' => $post_content,
		);
		// @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal -- The unit suite has no WP_Post; only post_type and post_content are read.
		$cache->invalidate_on_post_transition( 'publish', $old_status, $post );
	}

	public function test_held_comment_clears_both_scheme_copies_for_its_author() {
		$parameters = array(
			'cookies' => array( 'comment_author_x' => 'Ann' ),
			'get'     => array(),
			'ssl'     => true,
		);
		$schemes    = array();
		$request    = $this->createStub( Request::class );
		$request->method( 'get_parameters' )->willReturn( $parameters );
		$cache = $this->createPartialMock( Boost_Cache::class, array( 'delete_page' ) );
		$cache->expects( $this->exactly( 2 ) )
			->method( 'delete_page' )
			->with(
				'https://example.test/post/',
				$this->callback(
					function ( $cleared ) use ( &$schemes, $parameters ) {
						$schemes[] = $cleared['ssl'];
						unset( $cleared['ssl'], $parameters['ssl'] );
						return $cleared === $parameters;
					}
				)
			);
		$property = new \ReflectionProperty( Boost_Cache::class, 'request' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( $cache, $request );
		Functions\when( 'get_post' )->justReturn( (object) array( 'ID' => 7 ) );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );

		$cache->rebuild_on_comment_post( 3, 0, array( 'comment_post_ID' => 7 ) );
		sort( $schemes );
		$this->assertSame( array( false, true ), $schemes );
	}

	/**
	 * @return array[]
	 */
	public static function site_wide_transitions() {
		$empty_styles = '{"version": 3, "isGlobalStylesUserThemeJSON": true }';
		$real_styles  = '{"version": 3, "isGlobalStylesUserThemeJSON": true, "styles": {"color": {"background": "#000"}} }';

		return array(
			'the Global Styles post core inserts'      => array( 'wp_global_styles', 'new', $empty_styles, false ),
			'a Global Styles insert with styles'       => array( 'wp_global_styles', 'new', $real_styles, true ),
			'a Global Styles insert with invalid JSON' => array( 'wp_global_styles', 'new', '{"version": 3,', true ),
			'a Global Styles update'                   => array( 'wp_global_styles', 'publish', $empty_styles, true ),
			'a new template'                           => array( 'wp_template', 'new', '', true ),
		);
	}

	public function test_post_deletes_reach_the_site_wide_rebuild() {
		$cache = ( new \ReflectionClass( Boost_Cache::class ) )->newInstanceWithoutConstructor();
		$cache->init_actions();

		$this->assertNotFalse( has_action( 'deleted_post', array( $cache, 'rebuild_on_site_wide_post_delete' ) ) );
	}

	/**
	 * @dataProvider deleted_posts
	 */
	#[DataProvider( 'deleted_posts' )]
	public function test_deleting_a_site_wide_post_rebuilds_the_whole_cache( $post_type, $rebuilds ) {
		$cache = $this->createPartialMock( Boost_Cache::class, array( 'rebuild_all' ) );
		$cache->expects( $rebuilds ? $this->once() : $this->never() )->method( 'rebuild_all' );

		// @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal -- The unit suite has no WP_Post; only post_type is read.
		$cache->rebuild_on_site_wide_post_delete( 1, (object) array( 'post_type' => $post_type ) );
	}

	/**
	 * @return array[]
	 */
	public static function deleted_posts() {
		return array(
			'Global Styles'   => array( 'wp_global_styles', true ),
			'a template part' => array( 'wp_template_part', true ),
			'a post'          => array( 'post', false ),
		);
	}
}
