<?php
/**
 * Tests for the share request handler.
 *
 * @package automattic/jetpack
 */

declare( strict_types = 1 );

use Automattic\Jetpack\Extensions\Sharing_Button_Block\Share_Pinterest_Block;
use Automattic\Jetpack\SEO\Content_Gate;
use PHPUnit\Framework\Attributes\DataProvider;

require_once \Automattic\Jetpack\Sharing_Likes\Modules::path( 'sharedaddy/sharing-service.php' ); // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath -- Modules::path() returns an absolute path.
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/sharing-button/sharing-button.php';

/**
 * Tests what ?share= requests pass on to other sites for public and gated posts.
 */
class Sharing_Process_Requests_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const BODY = 'The hidden opening sentence of the post body.';

	/**
	 * Enabled custom service ID.
	 *
	 * @var string
	 */
	private $service_id;

	/**
	 * Create a post with no manual excerpt, so the custom service falls back to the body.
	 *
	 * @param array $postarr Extra post fields.
	 * @return WP_Post
	 */
	private static function create_post( array $postarr = array() ) {
		return self::factory()->post->create_and_get(
			$postarr + array(
				'post_content' => self::BODY,
				'post_excerpt' => '',
			)
		);
	}

	/**
	 * Set up a logged-out visitor and an enabled custom service using %post_excerpt%.
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user( 0 );
		$sharer           = new Sharing_Service();
		$this->service_id = $sharer->new_service( 'Example', 'https://share.example/?text=%post_excerpt%', 'https://share.example/icon.png' )->get_id();
		$sharer->set_blog_services( array( $this->service_id ), array() );

		// Throwing stops the handler before it sends headers and dies.
		add_filter(
			'wp_redirect',
			/**
			 * @param string $location Redirect location.
			 * @return never
			 */
			function ( $location ) {
				throw new RuntimeException( $location );
			}
		);
	}

	/**
	 * Remove the request state and options the tests add.
	 */
	public function tear_down() {
		unset( $_GET['share'] );
		delete_option( 'sharing-options' );
		delete_option( 'sharing-services' );
		parent::tear_down();
	}

	public function test_public_post_shares_its_opening_text() {
		$post = self::create_post();

		$this->assertSame( 'https://share.example/?text=' . rawurlencode( self::BODY ), $this->share( $post ) );
	}

	public function test_password_protected_post_is_not_shared_without_the_password() {
		$post = self::create_post( array( 'post_password' => 'secret' ) );

		$this->assertNull( $this->share( $post ) );
	}

	/**
	 * @dataProvider provide_gated_posts
	 *
	 * @param array  $postarr  Post fields and meta that gate the body.
	 * @param string $expected Share text the custom service receives.
	 */
	#[DataProvider( 'provide_gated_posts' )]
	public function test_gated_post_shares_only_its_public_text( array $postarr, $expected ) {
		$post = self::create_post( $postarr );
		add_filter( 'post_password_required', '__return_false' );

		$this->assertSame( 'https://share.example/?text=' . $expected, $this->share( $post ) );
	}

	/**
	 * Posts whose body is withheld from anonymous readers; password posts are shared once unlocked.
	 *
	 * @return array<string, array{array, string}>
	 */
	public static function provide_gated_posts() {
		return array(
			'unlocked password' => array( array( 'post_password' => 'secret' ), '' ),
			'subscribers only'  => array( array( 'meta_input' => array( Content_Gate::META_NEWSLETTER_ACCESS => 'subscribers' ) ), '' ),
			'paywall teaser'    => array( array( 'post_content' => 'Free intro.<!-- wp:jetpack/paywall /-->Paid body' ), 'Free%20intro.' ),
		);
	}

	public function test_gated_post_still_shares_its_manual_excerpt() {
		$post = self::create_post(
			array(
				'post_excerpt' => 'A public teaser.',
				'meta_input'   => array( Content_Gate::META_NEWSLETTER_ACCESS => 'subscribers' ),
			)
		);

		$this->assertSame( 'https://share.example/?text=A%20public%20teaser.', $this->share( $post ) );
	}

	/**
	 * @dataProvider provide_pinterest_sources
	 *
	 * @param string $source Pinterest sharing source class.
	 */
	#[DataProvider( 'provide_pinterest_sources' )]
	public function test_pinterest_shares_body_image_only_for_ungated_posts( $source ) {
		$image   = 'https://example.com/body.jpg';
		$content = '<img src="' . $image . '" width="1200" height="800" />';
		$service = new $source( 'pinterest', array() );

		$public = self::create_post( array( 'post_content' => $content ) );
		$gated  = self::create_post(
			array(
				'post_content' => $content,
				'meta_input'   => array( Content_Gate::META_NEWSLETTER_ACCESS => 'subscribers' ),
			)
		);

		$this->assertStringContainsString( rawurlencode( $image ), $service->get_external_url( $public ) );
		$this->assertStringNotContainsString( rawurlencode( $image ), $service->get_external_url( $gated ) );
	}

	/**
	 * Pinterest sharing sources of the Sharing module and the Sharing Buttons block.
	 *
	 * @return array<string, array{string}>
	 */
	public static function provide_pinterest_sources() {
		return array(
			'Sharing module'        => array( Share_Pinterest::class ),
			'Sharing Buttons block' => array( Share_Pinterest_Block::class ),
		);
	}

	/**
	 * Request the post with ?share= and return where the handler redirects, or null if it does not.
	 *
	 * @param WP_Post $post Post to share.
	 * @return string|null Redirect location.
	 */
	private function share( WP_Post $post ) {
		$this->go_to( add_query_arg( 'share', $this->service_id, get_permalink( $post ) ) );
		$_GET['share'] = $this->service_id;

		try {
			sharing_process_requests();
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		}

		return null;
	}
}
