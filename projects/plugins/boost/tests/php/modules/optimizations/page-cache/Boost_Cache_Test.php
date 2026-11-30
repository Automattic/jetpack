<?php

namespace Automattic\Jetpack_Boost\Tests\Modules\Optimizations\Page_Cache;

use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Boost_Cache;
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
	public function test_site_wide_post_transitions_rebuild_the_whole_cache( $post_type, $old_status, $rebuilds ) {
		$cache = $this->createPartialMock( Boost_Cache::class, array( 'rebuild_all' ) );
		$cache->expects( $rebuilds ? $this->once() : $this->never() )->method( 'rebuild_all' );

		// @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal -- The unit suite has no WP_Post; only post_type is read.
		$cache->invalidate_on_post_transition( 'publish', $old_status, (object) array( 'post_type' => $post_type ) );
	}

	/**
	 * @return array[]
	 */
	public static function site_wide_transitions() {
		return array(
			'the Global Styles post core inserts' => array( 'wp_global_styles', 'new', false ),
			'a Global Styles update'              => array( 'wp_global_styles', 'publish', true ),
			'a new template'                      => array( 'wp_template', 'new', true ),
		);
	}
}
