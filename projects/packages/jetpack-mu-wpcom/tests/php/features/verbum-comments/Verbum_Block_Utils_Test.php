<?php
/**
 * Tests for Verbum_Block_Utils.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/verbum-comments/assets/class-verbum-block-utils.php';

/**
 * @covers \Verbum_Block_Utils
 */
#[CoversClass( Verbum_Block_Utils::class )]
class Verbum_Block_Utils_Test extends \WorDBless\BaseTestCase {

	/**
	 * Comments reach the filter slashed and must leave it slashed.
	 *
	 * @dataProvider provide_comments
	 *
	 * @param string $content  Unslashed comment.
	 * @param string $expected Unslashed comment after filtering.
	 */
	#[DataProvider( 'provide_comments' )]
	public function test_remove_blocks( $content, $expected ) {
		$this->assertSame( wp_slash( $expected ), Verbum_Block_Utils::remove_blocks( wp_slash( $content ) ) );
	}

	/**
	 * Data provider for test_remove_blocks().
	 *
	 * @return array<string, string[]>
	 */
	public static function provide_comments() {
		$paragraph = '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->';
		$image     = '<!-- wp:image {"id":1} --><img src="a.png"/><!-- /wp:image -->';

		return array(
			'no blocks'                     => array( 'It\'s "plain" text', 'It\'s "plain" text' ),
			'allowed blocks'                => array( "$paragraph text $image", "$paragraph text $image" ),
			'disallowed block'              => array( '<!-- wp:html --><b>x</b><!-- /wp:html -->', '' ),
			'disallowed void block'         => array( '<!-- wp:latest-posts {"postsToShow":5} /-->', '' ),
			'disallowed namespaced block'   => array( '<!-- wp:jetpack/subscriptions /-->', '' ),
			'disallowed after allowed'      => array( "$image<!-- wp:latest-posts /-->", $image ),
			'disallowed inside allowed'     => array(
				"<!-- wp:quote --><blockquote><!-- wp:latest-posts /-->$paragraph</blockquote><!-- /wp:quote -->",
				"<!-- wp:quote --><blockquote>$paragraph</blockquote><!-- /wp:quote -->",
			),
			'allowed inside disallowed'     => array( "<!-- wp:group --><div>$paragraph</div><!-- /wp:group -->", '' ),
			'disallowed without its closer' => array( "$paragraph<!-- wp:html --><b>x</b>", $paragraph ),
		);
	}
}
