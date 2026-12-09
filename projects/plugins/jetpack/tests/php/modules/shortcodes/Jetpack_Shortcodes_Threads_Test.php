<?php
/**
 * Jetpack_Shortcodes_Threads_Test class
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for the Threads oEmbed provider.
 *
 * @coversNothing
 */
#[CoversNothing]
class Jetpack_Shortcodes_Threads_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Post URLs the provider must match.
	 *
	 * @return array
	 */
	public static function provide_threads_urls() {
		return array(
			'threads.com post' => array( 'https://www.threads.com/@meta/post/DDzbnVKx57R' ),
			'threads.net post' => array( 'https://www.threads.net/@meta/post/DDzbnVKx57R' ),
			'no www'           => array( 'https://threads.com/@meta/post/DDzbnVKx57R' ),
			'short link'       => array( 'https://www.threads.com/t/DDzbnVKx57R' ),
		);
	}

	/**
	 * Threads post URLs resolve to Meta's oEmbed endpoint.
	 *
	 * @dataProvider provide_threads_urls
	 * @param string $url Threads post URL.
	 */
	#[DataProvider( 'provide_threads_urls' )]
	public function test_threads_url_has_oembed_provider( $url ) {
		$this->assertStringStartsWith(
			'https://graph.threads.com/v1.0/oembed',
			_wp_oembed_get_object()->get_provider( $url, array( 'discover' => false ) )
		);
	}

	/**
	 * Threads profile URLs are not embeddable.
	 */
	public function test_threads_profile_url_has_no_oembed_provider() {
		$this->assertFalse( _wp_oembed_get_object()->get_provider( 'https://www.threads.com/@meta', array( 'discover' => false ) ) );
	}
}
