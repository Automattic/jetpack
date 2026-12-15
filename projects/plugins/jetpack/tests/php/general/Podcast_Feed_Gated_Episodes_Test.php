<?php

use Automattic\Jetpack\Podcast\Feed\Customize_Feed;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The podcast feed query against a real database, where its SQL pages the episodes.
 */
class Podcast_Feed_Gated_Episodes_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * The `$pagenow` global before the test.
	 *
	 * @var string|null
	 */
	private $pagenow;

	/**
	 * Save `$pagenow`, which go_to() unsets.
	 */
	public function set_up() {
		parent::set_up();
		$this->pagenow = $GLOBALS['pagenow'] ?? null;
	}

	/**
	 * Restore `$pagenow`: later suites, such as the admin menu endpoint's, read it.
	 */
	public function tear_down() {
		$GLOBALS['pagenow'] = $this->pagenow;
		parent::tear_down();
	}

	/**
	 * Newer gated episodes don't take the places of older public ones on the feed's page.
	 *
	 * @dataProvider provide_gates
	 *
	 * @param array  $args Gated post args.
	 * @param string $meta_key   Meta key set on the gated posts.
	 * @param string $meta_value Its value.
	 */
	#[DataProvider( 'provide_gates' )]
	public function test_feed_page_holds_only_public_episodes( $args, $meta_key, $meta_value ) {
		// init() registers once per process, but the test case resets hooks after every test.
		add_action( 'pre_get_posts', array( Customize_Feed::class, 'apply_feed_limit' ), PHP_INT_MAX );
		add_filter( 'posts_where', array( Customize_Feed::class, 'constrain_feed_query' ), 10, 2 );
		add_filter( 'the_posts', array( Customize_Feed::class, 'filter_posts_with_enclosure' ), 10, 2 );
		$category_id = self::factory()->category->create();
		update_option( 'podcasting_category_id', $category_id );
		update_option( 'podcasting_feed_limit', 2 );

		$public = array();
		foreach ( array( 'public', 'public', 'gated', 'gated' ) as $i => $kind ) {
			$post_id = self::factory()->post->create(
				array_merge(
					array(
						'post_category' => array( $category_id ),
						'post_date'     => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * ( 4 - $i ) ),
					),
					'gated' === $kind ? $args : array()
				)
			);
			add_post_meta( $post_id, 'enclosure', "https://example.com/ep-$post_id.mp3\n12345\naudio/mpeg" );
			if ( 'gated' === $kind ) {
				update_post_meta( $post_id, $meta_key, $meta_value );
			} else {
				$public[] = $post_id;
			}
		}

		$this->go_to(
			add_query_arg(
				array(
					'feed' => 'rss2',
					'cat'  => $category_id,
				),
				home_url( '/' )
			)
		);

		$this->assertEqualsCanonicalizing( $public, wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	/**
	 * An episode whose audio sits outside its Paid Content block stays in the feed.
	 *
	 * @dataProvider provide_paid_content_episodes
	 *
	 * @param string $content Episode content.
	 * @param bool   $listed  Whether the episode is in the feed.
	 */
	#[DataProvider( 'provide_paid_content_episodes' )]
	public function test_feed_keeps_episodes_whose_audio_is_outside_paid_content( $content, $listed ) {
		add_action( 'pre_get_posts', array( Customize_Feed::class, 'apply_feed_limit' ), PHP_INT_MAX );
		add_filter( 'posts_where', array( Customize_Feed::class, 'constrain_feed_query' ), 10, 2 );
		add_filter( 'the_posts', array( Customize_Feed::class, 'filter_posts_with_enclosure' ), 10, 2 );
		$category_id = self::factory()->category->create();
		update_option( 'podcasting_category_id', $category_id );

		$post_id = self::factory()->post->create(
			array(
				'post_category' => array( $category_id ),
				'post_content'  => $content,
			)
		);
		add_post_meta( $post_id, 'enclosure', "https://example.com/episode.mp3\n12345\naudio/mpeg" );
		// The Paid Content block sets this when the post is saved.
		update_post_meta( $post_id, '_jetpack_memberships_contains_paid_content', '1' );

		$this->go_to(
			add_query_arg(
				array(
					'feed' => 'rss2',
					'cat'  => $category_id,
				),
				home_url( '/' )
			)
		);

		$this->assertSame( $listed ? array( $post_id ) : array(), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	/**
	 * Data provider for test_feed_keeps_episodes_whose_audio_is_outside_paid_content().
	 *
	 * @return array
	 */
	public static function provide_paid_content_episodes() {
		$audio = '<!-- wp:audio --><figure class="wp-block-audio"><audio controls src="https://example.com/episode.mp3"></audio></figure><!-- /wp:audio -->';
		$paid  = '<!-- wp:premium-content/container --><div class="wp-block-premium-content-container"><!-- wp:premium-content/subscriber-view --><div class="wp-block-premium-content-subscriber-view">%s</div><!-- /wp:premium-content/subscriber-view --></div><!-- /wp:premium-content/container -->';

		return array(
			'audio outside paid content' => array( $audio . sprintf( $paid, '<!-- wp:paragraph --><p>Paid notes.</p><!-- /wp:paragraph -->' ), true ),
			'audio inside paid content'  => array( sprintf( $paid, $audio ), false ),
		);
	}

	/**
	 * Data provider for test_feed_page_holds_only_public_episodes().
	 *
	 * @return array
	 */
	public static function provide_gates() {
		return array(
			'subscribers access' => array( array(), '_jetpack_newsletter_access', 'subscribers' ),
			'paid content flag'  => array( array(), '_jetpack_memberships_contains_paid_content', '1' ),
			'paywall block'      => array( array( 'post_content' => 'Teaser<!-- wp:jetpack/paywall /-->Body' ), 'unrelated', '1' ),
			'password'           => array( array( 'post_password' => 'secret' ), 'unrelated', '1' ),
		);
	}
}
