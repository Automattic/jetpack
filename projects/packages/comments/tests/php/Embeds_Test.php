<?php
/**
 * Tests for Embeds.
 *
 * @package automattic/jetpack-comments
 */

namespace Automattic\Jetpack\Comments;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Comments\Embeds
 */
#[CoversClass( Embeds::class )]
class Embeds_Test extends BaseTestCase {

	/**
	 * Provider requests made during the test.
	 *
	 * @var int
	 */
	private $requests = 0;

	/**
	 * Answer every oEmbed request with a player, counting them, and start a fresh request budget.
	 */
	public function set_up() {
		parent::set_up();

		$this->requests = 0;
		$lookups        = new \ReflectionProperty( Embeds::class, 'lookups' );
		if ( PHP_VERSION_ID < 80100 ) {
			$lookups->setAccessible( true );
		}
		$lookups->setValue( null, 0 );

		add_filter(
			'pre_http_request',
			function () {
				++$this->requests;

				return array(
					'headers'  => array( 'content-type' => 'application/json' ),
					'body'     => wp_json_encode(
						array(
							'type'    => 'video',
							'version' => '1.0',
							'html'    => '<iframe src="https://www.youtube.com/embed/x" width="200" height="100"></iframe>',
						),
						JSON_UNESCAPED_SLASHES
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			}
		);
	}

	/**
	 * A comment holding the given number of embed blocks, each with a URL of its own.
	 *
	 * @param string $prefix Makes each comment's URLs distinct.
	 * @param int    $count  Embed blocks.
	 * @return string
	 */
	private static function embeds( $prefix, $count ) {
		$blocks = '';
		for ( $i = 1; $i <= $count; $i++ ) {
			$blocks .= sprintf( "<!-- wp:embed {\"url\":\"https://www.youtube.com/watch?v=%s%d\"} /-->\n", $prefix, $i );
		}

		return $blocks;
	}

	/**
	 * @dataProvider provide_sanitize_html
	 */
	#[DataProvider( 'provide_sanitize_html' )]
	public function test_sanitize_html( $html, $expected ) {
		$this->assertSame( $expected, Embeds::sanitize_html( $html ) );
	}

	public static function provide_sanitize_html() {
		return array(
			'iframe keeps listed attributes' => array( '<iframe src="https://a.test/v" width="10" onload="x()" style="a"></iframe>', '<iframe src="https://a.test/v" width="10"></iframe>' ),
			'protocol-relative src'          => array( '<img src="//a.test/i.png" alt="a">', '<img alt="a" src="https://a.test/i.png">' ),
			'script is dropped'              => array( '<script src="https://a.test/s.js"></script>', '' ), // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
			'javascript src is dropped'      => array( '<iframe src="javascript:alert(1)"></iframe>', '' ),
			'not a string'                   => array( null, '' ),
		);
	}

	/**
	 * @dataProvider provide_saving_keeps_two_embeds
	 */
	#[DataProvider( 'provide_saving_keeps_two_embeds' )]
	public function test_saving_keeps_two_embeds_and_links_the_rest( $content ) {
		$saved = wp_unslash( Block_Editor::init()->keep_allowed_blocks( wp_slash( $content ) ) );

		$this->assertSame( 2, substr_count( $saved, '<!-- wp:embed ' ) );
		$this->assertStringContainsString( '<a href="https://www.youtube.com/watch?v=save3" rel="nofollow ugc">', $saved );
	}

	public static function provide_saving_keeps_two_embeds() {
		return array(
			'top level'      => array( self::embeds( 'save', 3 ) ),
			'inside a quote' => array( "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . self::embeds( 'save', 3 ) . "</blockquote>\n<!-- /wp:quote -->" ),
		);
	}

	public function test_render_fetches_no_more_than_the_request_budget() {
		$comment = new \WP_Comment( (object) array( 'comment_approved' => '1' ) );

		foreach ( range( 1, 5 ) as $i ) {
			Block_Editor::render( self::embeds( "page$i-", 2 ), $comment );
		}

		$this->assertSame( 3, $this->requests );
	}

	public function test_render_draws_the_player_for_one_embed() {
		$html = Block_Editor::render( self::embeds( 'one', 1 ), new \WP_Comment( (object) array( 'comment_approved' => '1' ) ) );

		$this->assertStringContainsString( '<iframe', $html );
		$this->assertSame( 1, $this->requests );
	}
}
