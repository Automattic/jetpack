<?php
/**
 * Tests for WP.me shortlinks.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers ::wpme_get_shortlink
 */
#[CoversFunction( 'wpme_get_shortlink' )]
class Jetpack_Shortlinks_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function set_up() {
		parent::set_up();

		require_once JETPACK__PLUGIN_DIR . 'modules/shortlinks.php';
		add_filter( 'pre_get_shortlink', 'wpme_get_shortlink_handler', 1, 4 );
		Jetpack_Options::update_option( 'id', 1234 );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->go_to( home_url( '/' ) );
	}

	public function test_static_front_page_query_uses_the_site_shortlink() {
		$this->assertSame( 'https://wp.me/jU', wp_get_shortlink( 0, 'query' ) );
		$this->assertSame( 'https://wp.me/jU', wp_get_shortlink( get_queried_object_id(), 'query' ) );
	}

	/**
	 * @dataProvider translated_front_page_urls
	 * @param string $path Language-specific path or query string.
	 */
	#[DataProvider( 'translated_front_page_urls' )]
	public function test_translated_front_page_keeps_its_page_shortlink( $path ) {
		add_filter( 'page_link', static fn () => home_url( $path ) );

		$this->assertSame( wp_get_shortlink( get_queried_object_id(), 'post' ), wp_get_shortlink( 0, 'query' ) );
	}

	public static function translated_front_page_urls() {
		return array(
			'language directory' => array( '/fr/' ),
			'language parameter' => array( '/?lang=fr' ),
		);
	}
}
