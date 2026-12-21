<?php
/**
 * Tests for the post title links in the legacy Stats HTML.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversFunction;

require_once JETPACK__PLUGIN_DIR . 'modules/stats.php';

/**
 * Tests for stats_convert_post_titles().
 *
 * @covers ::stats_convert_post_titles
 */
#[CoversFunction( 'stats_convert_post_titles' )]
class Stats_Convert_Post_Titles_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * A user with unfiltered_html can save markup in a post title.
	 */
	public function test_post_title_markup_is_escaped() {
		kses_remove_filters();
		$post_id = self::factory()->post->create( array( 'post_title' => '<img src=x onerror=alert(1)>' ) );

		$html = stats_convert_post_titles( "<span class='post-{$post_id}-link'>{$post_id}</span>" );

		$this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;', $html );
	}
}
