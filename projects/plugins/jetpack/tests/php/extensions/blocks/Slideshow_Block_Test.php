<?php
/**
 * Slideshow block tests.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/slideshow/slideshow.php';

/**
 * @covers ::Automattic\Jetpack\Extensions\Slideshow\load_paginated_slideshow_assets
 */
#[CoversFunction( 'Automattic\Jetpack\Extensions\Slideshow\load_paginated_slideshow_assets' )]
class Slideshow_Block_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Clear the slideshow script between render cases.
	 */
	public function tear_down() {
		wp_dequeue_script( 'jetpack-block-slideshow' );
		wp_deregister_script( 'jetpack-block-slideshow' );
		parent::tear_down();
	}

	/**
	 * @dataProvider blog_posts_cases
	 *
	 * @param bool   $full_content Whether to show full posts.
	 * @param string $content      Rendered block.
	 * @param bool   $expected     Whether to enqueue the slideshow script.
	 */
	#[DataProvider( 'blog_posts_cases' )]
	public function test_blog_posts_slideshow_script( $full_content, $content, $expected ) {
		// Use the source view.js so the test also runs without a webpack build.
		add_filter(
			'jetpack_blocks_directory',
			static function () {
				return 'extensions/blocks/';
			}
		);

		$block = array( 'attrs' => array( 'showFullContent' => $full_content ) );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress uses the registered block name.
		$this->assertSame( $content, apply_filters( 'render_block_a8c/blog-posts', $content, $block ) );
		$this->assertSame( $expected, wp_script_is( 'jetpack-block-slideshow', 'enqueued' ) );
	}

	/**
	 * @return array
	 */
	public static function blog_posts_cases() {
		$paginated = '<div class="wp-block-a8c-blog-posts has-more-button"></div>';
		return array(
			'more full posts' => array( true, $paginated, true ),
			'more excerpts'   => array( false, $paginated, false ),
			'last page'       => array( true, '<div class="wp-block-a8c-blog-posts"></div>', false ),
		);
	}
}
