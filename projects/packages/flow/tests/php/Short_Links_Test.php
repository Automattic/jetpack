<?php
/**
 * Tests for the "Shorten URLs" step.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Integrations;

use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Flow\Catalog;
use Automattic\Jetpack\Flow\Engine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Which links get shorter, and what has to be set up first.
 *
 * @covers \Automattic\Jetpack\Flow\Integrations\Short_Links
 */
#[CoversClass( Short_Links::class )]
class Short_Links_Test extends BaseTestCase {

	/**
	 * Texts where HOME is this site and ID a post, and what becomes of them.
	 *
	 * @return array
	 */
	public static function provide_texts() {
		return array(
			'link in a sentence' => array( 'publish', 'Read (HOME/?p=ID). Bye', 'Read (https://wp.me/pID). Bye' ),
			'several links'      => array( 'publish', 'HOME/?p=ID HOME/ HOME/?p=ID', 'https://wp.me/pID https://wp.me/blog https://wp.me/pID' ),
			'campaign is kept'   => array( 'publish', 'HOME/?p=ID&utm_source=sms', 'HOME/?p=ID&utm_source=sms' ),
			'anchor is kept'     => array( 'publish', 'HOME/?p=ID#reviews', 'HOME/?p=ID#reviews' ),
			'draft'              => array( 'draft', 'HOME/?p=ID', 'HOME/?p=ID' ),
			'other site'         => array( 'publish', 'https://other.example/?p=ID', 'https://other.example/?p=ID' ),
			'not a post'         => array( 'publish', 'HOME/cart/', 'HOME/cart/' ),
		);
	}

	/**
	 * Only whole links to public content of this site change.
	 *
	 * @dataProvider provide_texts
	 * @param string $status   Status of the post.
	 * @param string $text     Text.
	 * @param string $expected Short text.
	 */
	#[DataProvider( 'provide_texts' )]
	public function test_shortens_links_to_this_site( $status, $text, $expected ) {
		require_once __DIR__ . '/stubs/wpme-get-shortlink.php';
		update_option( 'home', 'https://a-rather-long-address.example' );
		$id   = wp_insert_post(
			array(
				'post_title'  => 'x',
				'post_status' => $status,
			)
		);
		$fill = array(
			'HOME' => home_url(),
			'ID'   => (string) $id,
		);

		$step = array(
			'type'   => Short_Links::ACTION,
			'config' => array( 'content' => '{{message}}' ),
		);
		$this->assertSame( array( 'short_text' => strtr( $expected, $fill ) ), Engine::run_step( $step, array( 'message' => strtr( $text, $fill ) ), 1 ) );
	}

	/**
	 * Without Jetpack there is nothing to offer, though a saved flow keeps its step.
	 */
	public function test_hidden_without_jetpack() {
		$this->assertTrue( Catalog::actions()[ Short_Links::ACTION ]['hidden'] );
	}

	/**
	 * The connection comes before the module, which cannot be turned on without it.
	 */
	public function test_what_to_set_up_first() {
		add_filter( 'jetpack_get_available_standalone_modules', static fn() => array( Short_Links::MODULE ) );
		$this->assertSame( 'connection', Short_Links::jetpack_status()['setup'] );

		\Jetpack_Options::update_option( 'id', 1 );
		\Jetpack_Options::update_option( 'blog_token', 'a.b' );
		( new Manager() )->reset_connection_status();
		$this->assertSame( 'module', Short_Links::jetpack_status()['setup'] );

		\Jetpack_Options::update_option( 'active_modules', array( Short_Links::MODULE ) );
		$this->assertSame( array( 'available' => true ), Short_Links::jetpack_status() );

		// The connection status is remembered between tests.
		\Jetpack_Options::delete_option( array( 'id', 'blog_token', 'active_modules' ) );
		( new Manager() )->reset_connection_status();
	}
}
