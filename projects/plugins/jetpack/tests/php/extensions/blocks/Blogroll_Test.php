<?php
/**
 * Blogroll block tests.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Extensions\Blogroll;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/blogroll/blogroll.php';

/**
 * Blogroll block tests.
 */
class Blogroll_Test extends \WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Markup of a blogroll item.
	 *
	 * @param array $attrs Block attributes.
	 * @return string
	 */
	private static function item( $attrs ) {
		return '<!-- wp:jetpack/blogroll-item ' . serialize_block_attributes( $attrs ) . ' --><div class="wp-block-jetpack-blogroll-item"></div><!-- /wp:jetpack/blogroll-item -->';
	}

	/**
	 * Markup of a blogroll block.
	 *
	 * @param string $items Inner blocks markup.
	 * @return string
	 */
	private static function blogroll( $items ) {
		return '<!-- wp:jetpack/blogroll --><div class="wp-block-jetpack-blogroll">' . $items . '</div><!-- /wp:jetpack/blogroll -->';
	}

	/**
	 * The OPML lists every valid feed once, also from nested blogrolls.
	 */
	public function test_get_opml() {
		$feed    = self::item(
			array(
				'name'     => '<em>Feed</em> & Co',
				'url'      => 'https://feed.example/',
				'feed_url' => 'https://feed.example/feed/',
			)
		);
		$no_feed = self::item(
			array(
				'name' => 'No feed',
				'url'  => 'https://nofeed.example/',
			)
		);
		$bad     = self::item(
			array(
				'name'     => 'Bad feed',
				'url'      => 'https://bad.example/',
				'feed_url' => 'javascript:alert(1)',
			)
		);
		$no_site = self::item(
			array(
				'name'     => 'No site',
				'feed_url' => 'https://nosite.example/feed',
			)
		);
		$no_base = self::item( array( 'feed_url' => '/feed/' ) ) . self::item( array( 'feed_url' => '//nobase.example/feed' ) );
		$array   = self::item( array( 'feed_url' => array( 'https://array.example/feed' ) ) );
		$odd     = self::item(
			array(
				'name'     => array( 'Odd' ),
				'url'      => '/about/',
				'feed_url' => 'https://odd.example/feed',
			)
		);
		$nested  = self::item(
			array(
				'name'     => 'Nested',
				'url'      => 'https://nested.example/',
				'feed_url' => 'https://nested.example/rss',
			)
		);
		$dupe    = self::item(
			array(
				'name'     => 'Duplicate',
				'url'      => 'https://feed.example/',
				'feed_url' => 'http://feed.example/feed',
			)
		);
		$post    = self::factory()->post->create_and_get(
			array(
				'post_title'   => 'Sites I read',
				'post_content' => wp_slash(
					self::blogroll( $feed . $no_feed . $bad . $no_site . $no_base . $array . $odd ) . '<!-- wp:group --><div class="wp-block-group">' . self::blogroll( $nested . $dupe ) . '</div><!-- /wp:group -->'
				),
			)
		);

		$span_title = function ( $title ) {
			return '<span class="icon"></span>' . $title;
		};
		add_filter( 'the_title', $span_title );
		$opml = simplexml_load_string( Blogroll\get_opml( $post ) );
		remove_filter( 'the_title', $span_title );

		$this->assertNotFalse( $opml );
		$this->assertSame( 'Sites I read', (string) $opml->head->title );

		$outlines = array();
		foreach ( $opml->body->outline as $outline ) {
			$outlines[] = array(
				'type'    => (string) $outline['type'],
				'text'    => (string) $outline['text'],
				'xmlUrl'  => (string) $outline['xmlUrl'],
				'htmlUrl' => isset( $outline['htmlUrl'] ) ? (string) $outline['htmlUrl'] : null,
			);
		}

		$this->assertSame(
			array(
				array(
					'type'    => 'rss',
					'text'    => 'Feed & Co',
					'xmlUrl'  => 'https://feed.example/feed/',
					'htmlUrl' => 'https://feed.example/',
				),
				array(
					'type'    => 'rss',
					'text'    => 'No site',
					'xmlUrl'  => 'https://nosite.example/feed',
					'htmlUrl' => null,
				),
				array(
					'type'    => 'rss',
					'text'    => '',
					'xmlUrl'  => 'https://odd.example/feed',
					'htmlUrl' => null,
				),
				array(
					'type'    => 'rss',
					'text'    => 'Nested',
					'xmlUrl'  => 'https://nested.example/rss',
					'htmlUrl' => 'https://nested.example/',
				),
			),
			$outlines
		);
	}

	/**
	 * A blogroll in a synced pattern is published, and a pattern that includes itself ends.
	 */
	public function test_synced_pattern() {
		$pattern_id = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		wp_update_post(
			array(
				'ID'           => $pattern_id,
				'post_content' => wp_slash(
					self::blogroll( self::item( array( 'feed_url' => 'https://feed.example/feed/' ) ) ) . '<!-- wp:block {"ref":' . $pattern_id . '} /-->'
				),
			)
		);
		$post = self::factory()->post->create_and_get( array( 'post_content' => '<!-- wp:block {"ref":' . $pattern_id . '} /-->' ) );

		$this->assertTrue( Blogroll\has_opml( $post ) );
		$this->assertSame( array( 'https://feed.example/feed' ), array_keys( Blogroll\get_opml_items( parse_blocks( $post->post_content ) ) ) );
	}

	/**
	 * `?opml` on a static front page still resolves to that page.
	 */
	public function test_static_front_page() {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => wp_slash( self::blogroll( self::item( array( 'feed_url' => 'https://feed.example/feed/' ) ) ) ),
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );

		$this->go_to( add_query_arg( 'opml', '', home_url( '/' ) ) );

		$this->assertSame( $page, Blogroll\get_opml_post()->ID ?? null );
	}

	/**
	 * Only a public post with a blogroll publishes OPML.
	 *
	 * @dataProvider provide_posts
	 *
	 * @param array $args     Post arguments.
	 * @param bool  $expected Whether the post publishes OPML.
	 */
	#[DataProvider( 'provide_posts' )]
	public function test_has_opml( $args, $expected ) {
		$post = self::factory()->post->create_and_get( $args );

		$this->assertSame( $expected, Blogroll\has_opml( $post ) );
	}

	/**
	 * Posts with and without an OPML file.
	 *
	 * @return array
	 */
	public static function provide_posts() {
		$content = self::blogroll( self::item( array( 'feed_url' => 'https://feed.example/feed/' ) ) );

		return array(
			'published with blogroll' => array( array( 'post_content' => $content ), true ),
			'blogroll without feeds'  => array( array( 'post_content' => self::blogroll( self::item( array( 'name' => 'No feed' ) ) ) ), false ),
			'without blogroll'        => array( array( 'post_content' => '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->' ), false ),
			'draft'                   => array(
				array(
					'post_content' => $content,
					'post_status'  => 'draft',
				),
				false,
			),
			'password protected'      => array(
				array(
					'post_content'  => $content,
					'post_password' => 'secret',
				),
				false,
			),
		);
	}

	/**
	 * Gated blogrolls stay out of the OPML, as add_paywall() hides them from visitors.
	 *
	 * @dataProvider provide_gated_posts
	 *
	 * @param string $access   Newsletter access level, or an empty string for none.
	 * @param string $content  Post content, where PATTERN_ID stands for a synced pattern holding a blogroll and a Paywall.
	 * @param array  $expected Feed URL keys in the OPML.
	 */
	#[DataProvider( 'provide_gated_posts' )]
	public function test_gated_content( $access, $content, $expected ) {
		require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
		// Cached by post ID, which can repeat across tests and bring an earlier post's access level.
		\Jetpack_Memberships::clear_post_access_level_cache();
		add_filter( 'the_content', 'Automattic\Jetpack\Extensions\Subscriptions\add_paywall', 8 );

		$pattern_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => wp_slash( self::blogroll( self::item( array( 'feed_url' => 'https://pattern.example/feed' ) ) ) . '<!-- wp:jetpack/paywall /-->' ),
			)
		);
		$post       = self::factory()->post->create_and_get( array( 'post_content' => wp_slash( str_replace( 'PATTERN_ID', (string) $pattern_id, $content ) ) ) );
		if ( $access ) {
			update_post_meta( $post->ID, \Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $access );
		}

		$this->assertSame( $expected, array_keys( Blogroll\get_opml_items( Blogroll\get_public_blocks( $post ) ) ) );
	}

	/**
	 * Posts with gated blogrolls.
	 *
	 * @return array
	 */
	public static function provide_gated_posts() {
		$public = self::blogroll( self::item( array( 'feed_url' => 'https://public.example/feed' ) ) );
		$gated  = self::blogroll( self::item( array( 'feed_url' => 'https://gated.example/feed' ) ) );

		return array(
			'everybody'         => array( 'everybody', $public, array( 'https://public.example/feed' ) ),
			'subscribers'       => array( 'subscribers', $public, array() ),
			'paid subscribers'  => array( 'paid_subscribers', $public, array() ),
			'below the paywall' => array( '', $public . '<!-- wp:jetpack/paywall /-->' . $gated, array( 'https://public.example/feed' ) ),
			'below a paywall in a synced pattern, with another in the post' => array( '', $public . '<!-- wp:block {"ref":PATTERN_ID} /-->' . $gated . '<!-- wp:jetpack/paywall /-->', array( 'https://public.example/feed' ) ),
			'subscriber view'   => array(
				'',
				'<!-- wp:premium-content/container --><div><!-- wp:premium-content/subscriber-view --><div>' . $gated . '</div><!-- /wp:premium-content/subscriber-view --><!-- wp:premium-content/logged-out-view --><div>' . $public . '</div><!-- /wp:premium-content/logged-out-view --></div><!-- /wp:premium-content/container -->',
				array( 'https://public.example/feed' ),
			),
		);
	}

	/**
	 * The discovery link is printed on a post with a blogroll only.
	 */
	public function test_print_opml_link() {
		$with    = self::factory()->post->create( array( 'post_content' => self::blogroll( self::item( array( 'feed_url' => 'https://feed.example/feed/' ) ) ) ) );
		$without = self::factory()->post->create( array( 'post_content' => 'Hi' ) );

		$this->go_to( get_permalink( $with ) );
		$link = self::print_opml_link();

		$this->assertStringContainsString( 'rel="blogroll" type="text/x-opml"', $link );
		$this->assertStringContainsString( esc_url( add_query_arg( 'opml', '', get_permalink( $with ) ) ), $link );

		$this->go_to( get_permalink( $without ) );
		$this->assertSame( '', self::print_opml_link() );
	}

	/**
	 * The following list takes the public feeds of every blogroll on the site, each feed once.
	 */
	public function test_add_following() {
		// @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal -- Another filter callback may return anything.
		$this->assertSame( array(), Blogroll\add_following( 'not a list' ) );

		$blogroll = static function ( $name ) {
			return self::blogroll(
				self::item(
					array(
						'name'     => $name,
						'url'      => "https://$name.example/",
						'feed_url' => "https://$name.example/feed/",
					)
				)
			);
		};

		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'links',
				'post_content' => $blogroll( 'page' ),
			)
		);
		$post    = self::factory()->post->create( array( 'post_content' => $blogroll( 'page' ) . $blogroll( 'post' ) ) );
		$pattern = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => $blogroll( 'pattern' ),
			)
		);
		self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":' . $pattern . '} /-->' ) );
		self::factory()->post->create(
			array(
				'post_status'  => 'private',
				'post_content' => $blogroll( 'private' ),
			)
		);
		self::factory()->post->create(
			array(
				'post_password' => 'secret',
				'post_content'  => $blogroll( 'password' ),
			)
		);

		$this->assertEqualsCanonicalizing(
			array( 'https://page.example/feed/', 'https://post.example/feed/', 'https://pattern.example/feed/' ),
			wp_list_pluck( Blogroll\add_following( array() ), 'xmlUrl' )
		);

		// A visitor who has entered the password of a post gets the same list as everyone.
		require_once ABSPATH . WPINC . '/class-phpass.php';
		$hasher                                 = new PasswordHash( 8, true );
		$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = $hasher->HashPassword( 'secret' );
		$this->assertCount( 3, Blogroll\add_following( array() ) );
		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] );

		// A blogroll that is no longer public is dropped although its post is still cached.
		wp_update_post(
			array(
				'ID'            => $post,
				'post_content'  => 'Hi',
				'post_password' => 'secret',
			)
		);
		$this->assertEqualsCanonicalizing(
			array( 'https://page.example/feed/', 'https://pattern.example/feed/' ),
			wp_list_pluck( Blogroll\add_following( array() ), 'xmlUrl' )
		);

		// Another plugin can keep a post's blogroll out of the list.
		$exclude = static function ( $listed, $post ) use ( $page ) {
			return $post->ID === $page ? false : $listed;
		};
		add_filter( 'jetpack_blogroll_in_following', $exclude, 10, 2 );
		$this->assertSame(
			array( 'https://pattern.example/feed/' ),
			wp_list_pluck( Blogroll\add_following( array() ), 'xmlUrl' )
		);
		remove_filter( 'jetpack_blogroll_in_following', $exclude );
	}

	/**
	 * Output of print_opml_link().
	 *
	 * @return string
	 */
	private static function print_opml_link() {
		ob_start();
		Blogroll\print_opml_link();
		return (string) ob_get_clean();
	}

	/**
	 * Outside single posts and pages, the WordPress.com subscribe form's `source` is the home URL.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_wpcom_form_source() {
		define( 'IS_WPCOM', true );
		// load_assets() reads an unqualified FEATURE_NAME, which only resolves to a global constant another block defines.
		define( 'FEATURE_NAME', 'blogroll' );
		$GLOBALS['wp']->request = 'category/news';

		$form = new WP_HTML_Tag_Processor( Blogroll\load_assets( array(), '' ) );
		$form->next_tag(
			array(
				'tag_name'     => 'input',
				'match_offset' => 2,
			)
		);
		$this->assertSame( 'source', $form->get_attribute( 'name' ) );
		$this->assertSame( 'http://example.org/', $form->get_attribute( 'value' ) );
	}
}
