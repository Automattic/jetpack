<?php

namespace Automattic\Jetpack_Boost\Tests\Modules\Optimizations\Page_Cache;

use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Boost_Cache;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Request;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Storage\Storage;
use Brain\Monkey\Filters;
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

	/**
	 * @dataProvider request_hosts
	 */
	#[DataProvider( 'request_hosts' )]
	public function test_only_allowed_hosts_are_written_to_the_cache( $home_url, $request_host, $allowed_hosts, $writes ) {
		Functions\when( 'home_url' )->justReturn( $home_url );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		if ( null !== $allowed_hosts ) {
			Filters\expectApplied( 'jetpack_boost_cache_allowed_hosts' )->andReturn( $allowed_hosts );
		}

		$request = $this->createStub( Request::class );
		$request->method( 'is_cacheable' )->willReturn( true );
		$request->method( 'get_uri' )->willReturn( '/page/' );
		$request->method( 'get_parameters' )->willReturn( array() );
		$storage = $this->createMock( Storage::class );
		$storage->expects( $writes ? $this->once() : $this->never() )->method( 'write' );
		$storage->expects( $writes ? $this->never() : $this->once() )
			->method( 'clear' )
			->with(
				'/page/',
				array(
					'rebuild'    => false,
					'parameters' => array(),
				)
			);

		$cache = ( new \ReflectionClass( Boost_Cache::class ) )->newInstanceWithoutConstructor();
		$cache->init_do_cache();
		$properties = array(
			'request'      => $request,
			'storage'      => $storage,
			'request_host' => $request_host,
		);
		foreach ( $properties as $name => $value ) {
			$property = new \ReflectionProperty( Boost_Cache::class, $name );
			if ( PHP_VERSION_ID < 80100 ) {
				$property->setAccessible( true );
			}
			$property->setValue( $cache, $value );
		}

		$this->assertSame( '<html></html>', $cache->ob_callback( '<html></html>' ) );
	}

	/**
	 * @return array[]
	 */
	public static function request_hosts() {
		return array(
			'the home host'                => array( 'https://example.com/', 'example.com', null, true ),
			'another host'                 => array( 'https://example.com/', 'other.example', null, false ),
			'the home host with its port'  => array( 'http://example.com:8080/', 'example.com:8080', null, true ),
			'the home host without a port' => array( 'http://example.com:8080/', 'example.com', null, false ),
			'an alias added by the filter' => array( 'https://example.com/', 'www.example.com', array( 'example.com', 'WWW.example.com' ), true ),
			'a filter returning no array'  => array( 'https://example.com/', 'example.com', 'example.com', false ),
		);
	}
}
