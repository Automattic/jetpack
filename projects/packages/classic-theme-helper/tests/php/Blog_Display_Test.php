<?php
/**
 * Tests for the Content Options Blog Display excerpt.
 *
 * @package automattic/jetpack-classic-theme-helper
 */

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * @covers ::jetpack_the_content_to_the_excerpt
 * @covers ::jetpack_blog_display_custom_excerpt
 * @covers ::jetpack_the_content_customizer
 */
#[CoversFunction( 'jetpack_the_content_to_the_excerpt' )]
#[CoversFunction( 'jetpack_blog_display_custom_excerpt' )]
#[CoversFunction( 'jetpack_the_content_customizer' )]
class Blog_Display_Test extends BaseTestCase {

	const GATED_TEXT = 'Words only members may read.';

	/**
	 * What the access gates earlier on `the_content` left for the visitor.
	 */
	const GATE_OUTPUT = '<p>Subscribe to keep reading.</p>';

	/**
	 * Load the Blog Display functions for a theme that supports them.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		add_theme_support( 'jetpack-content-options', array( 'blog-display' => 'content' ) );
		update_option( 'jetpack_content_blog_display', 'excerpt' );
		require_once __DIR__ . '/../../src/content-options/blog-display.php';
	}

	/**
	 * Remove the theme support added for these tests.
	 */
	public static function tear_down_after_class() {
		remove_filter( 'the_content', 'jetpack_the_content_to_the_excerpt' );
		delete_option( 'jetpack_content_blog_display' );
		remove_theme_support( 'jetpack-content-options' );
		parent::tear_down_after_class();
	}

	/**
	 * Show the blog index with the given post as the current post.
	 *
	 * @param string $post_content Post content.
	 * @param string $access       Newsletter access level.
	 * @param string $post_excerpt Manual excerpt.
	 */
	private function view_on_blog_index( $post_content, $access = '', $post_excerpt = '' ) {
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Post',
				'post_status'  => 'publish',
				'post_content' => $post_content,
				'post_excerpt' => $post_excerpt,
			)
		);
		if ( '' !== $access ) {
			update_post_meta( $post_id, '_jetpack_newsletter_access', $access );
		}

		$GLOBALS['post']              = get_post( $post_id );
		$GLOBALS['wp_query']->is_home = true;
	}

	/**
	 * Reset the query and current post.
	 */
	public function tear_down() {
		$GLOBALS['wp_query']->is_home = false;
		unset( $GLOBALS['post'] );
		remove_filter( 'post_password_required', '__return_false' );
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_gated_posts
	 *
	 * @param string $post_content Post content.
	 * @param string $access       Newsletter access level.
	 * @param string $rendered     Content the access gates left for the visitor.
	 * @param string $expected     Expected excerpt.
	 * @param string $password     Post password, entered by the visitor.
	 */
	#[DataProvider( 'provide_gated_posts' )]
	public function test_excerpt_of_gated_post_comes_from_gated_content( $post_content, $access, $rendered, $expected, $password = '' ) {
		$this->view_on_blog_index( $post_content, $access );
		if ( '' !== $password ) {
			$GLOBALS['post']->post_password = $password;
			add_filter( 'post_password_required', '__return_false' );
		}

		$this->assertSame( $expected, jetpack_the_content_to_the_excerpt( $rendered ) );
	}

	/**
	 * Data provider for test_excerpt_of_gated_post_comes_from_gated_content().
	 *
	 * @return array
	 */
	public static function provide_gated_posts() {
		$gated_paragraph = '<!-- wp:paragraph --><p>' . self::GATED_TEXT . '</p><!-- /wp:paragraph -->';
		$gate_excerpt    = '<p>Subscribe to keep reading.</p>';
		$long_body       = trim( str_repeat( 'word ', 60 ) );

		return array(
			'subscribers access'     => array( $gated_paragraph, 'subscribers', self::GATE_OUTPUT, $gate_excerpt ),
			'premium content block'  => array(
				'<!-- wp:premium-content/container {"planId":1} --><div class="wp-block-premium-content-container">' . $gated_paragraph . '</div><!-- /wp:premium-content/container -->',
				'',
				self::GATE_OUTPUT,
				$gate_excerpt,
			),
			'paywall block'          => array(
				'<!-- wp:paragraph --><p>A public opening.</p><!-- /wp:paragraph --><!-- wp:jetpack/paywall /-->' . $gated_paragraph,
				'everybody',
				"<p>A public opening.</p>\n" . self::GATE_OUTPUT,
				'<p>A public opening. Subscribe to keep reading.</p>',
			),
			'unlocked password post with restricted access' => array( $gated_paragraph, 'paid_subscribers', self::GATE_OUTPUT, $gate_excerpt, 'secret' ),
			'unlocked password post' => array( '<!-- wp:paragraph --><p>Anyone with the password.</p><!-- /wp:paragraph -->', '', '<p>Anyone with the password.</p>', '<p>Anyone with the password.</p>', 'secret' ),
			'more link'              => array(
				$gated_paragraph,
				'subscribers',
				'<p>Before the more tag. <a href="https://example.com/?p=1#more-1" class="more-link">Continue reading <span class="screen-reader-text">"Post"</span></a></p>',
				'<p>Before the more tag.</p>',
			),
			'image-only content'     => array( $gated_paragraph, 'subscribers', '<figure><img src="a.jpg" alt=""/></figure>', '<p></p>' ),
			'visitor with access'    => array(
				$gated_paragraph,
				'subscribers',
				"<p>$long_body</p>",
				'<p>' . trim( str_repeat( 'word ', 55 ) ) . ' [...]</p>',
			),
		);
	}

	/**
	 * @dataProvider provide_gated_posts_without_rendered_content
	 *
	 * @param string $post_content Post content.
	 * @param string $access       Newsletter access level.
	 * @param string $expected     Expected excerpt.
	 * @param string $password     Post password, entered by the visitor.
	 */
	#[DataProvider( 'provide_gated_posts_without_rendered_content' )]
	public function test_direct_excerpt_of_gated_post_uses_only_public_teaser( $post_content, $access, $expected, $password = '' ) {
		$this->view_on_blog_index( $post_content, $access );
		if ( '' !== $password ) {
			$GLOBALS['post']->post_password = $password;
			add_filter( 'post_password_required', '__return_false' );
		}

		$this->assertSame( $expected, jetpack_blog_display_custom_excerpt() );
	}

	/**
	 * Data provider for test_direct_excerpt_of_gated_post_uses_only_public_teaser().
	 *
	 * @return array
	 */
	public static function provide_gated_posts_without_rendered_content() {
		$gated_paragraph = '<!-- wp:paragraph --><p>' . self::GATED_TEXT . '</p><!-- /wp:paragraph -->';

		return array(
			'subscribers access'     => array( $gated_paragraph, 'subscribers', '' ),
			'paywall teaser'         => array( '<!-- wp:paragraph --><p>A public opening.</p><!-- /wp:paragraph --><!-- wp:jetpack/paywall /-->' . $gated_paragraph, 'everybody', '<p>A public opening.</p>' ),
			'unlocked password post' => array( '<!-- wp:paragraph --><p>Anyone with the password.</p><!-- /wp:paragraph -->', '', '<p>Anyone with the password.</p>', 'secret' ),
			'image-only teaser'      => array( '<!-- wp:image --><figure><img src="a.jpg" alt=""/></figure><!-- /wp:image --><!-- wp:jetpack/paywall /-->' . $gated_paragraph, 'everybody', '' ),
		);
	}

	public function test_customizer_excerpt_of_gated_post_comes_from_gated_content() {
		$this->view_on_blog_index( '<!-- wp:paragraph --><p>' . self::GATED_TEXT . '</p><!-- /wp:paragraph -->', 'subscribers' );

		$this->assertSame(
			'<div class="jetpack-blog-display output-the-content jetpack-the-content">' . self::GATE_OUTPUT . '</div><div class="jetpack-blog-display output-the-content jetpack-the-excerpt"><p>Subscribe to keep reading.</p></div>',
			jetpack_the_content_customizer( self::GATE_OUTPUT )
		);
	}

	public function test_manual_excerpt_of_gated_post_is_shown() {
		$this->view_on_blog_index( '<p>' . self::GATED_TEXT . '</p>', 'subscribers', 'A summary for everyone.' );

		$this->assertSame( '<p>A summary for everyone.</p>', jetpack_the_content_to_the_excerpt( self::GATE_OUTPUT ) );
	}

	public function test_excerpt_of_public_post_shows_its_opening_text() {
		$this->view_on_blog_index( '<!-- wp:paragraph --><p>Anyone may read this opening.</p><!-- /wp:paragraph -->' );

		$this->assertSame( '<p>Anyone may read this opening.</p>', jetpack_the_content_to_the_excerpt( '<p>Full post.</p>' ) );
	}

	public function test_excerpt_filter_runs_after_the_access_gates() {
		// Gated blocks render in do_blocks() at priority 9, after the paywall at 8.
		$this->assertGreaterThan( 9, has_filter( 'the_content', 'jetpack_the_content_to_the_excerpt' ) );
	}
}
