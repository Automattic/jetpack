<?php
/**
 * Tests for paywall rules and the post access resolver.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/paywall/paywall.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/access-check.php';

use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service as Service;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Jetpack_Token_Subscription_Service;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers Jetpack_Memberships_Paywall_Rules
 * @covers Jetpack_Memberships
 * @covers \Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service
 * @covers ::Automattic\Jetpack\Extensions\Premium_Content\check_subscription_plan_access
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\filter_activitypub_attachments
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\render_for_website
 */
#[CoversClass( Jetpack_Memberships_Paywall_Rules::class )]
#[CoversClass( Jetpack_Memberships::class )]
#[CoversClass( Service::class )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Premium_Content\check_subscription_plan_access' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\filter_activitypub_attachments' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\render_for_website' )]
class Jetpack_Memberships_Paywall_Rules_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Term IDs by name, created per test.
	 *
	 * @var int[]
	 */
	private $terms = array();

	public function set_up() {
		parent::set_up();
		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		add_filter( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG, '__return_true' );
		$news        = self::factory()->category->create( array( 'name' => 'News' ) );
		$this->terms = array(
			'news'  => $news,
			'local' => self::factory()->category->create(
				array(
					'name'   => 'Local',
					'parent' => $news,
				)
			),
			'other' => self::factory()->category->create( array( 'name' => 'Other' ) ),
			'free'  => self::factory()->tag->create( array( 'name' => 'Free' ) ),
			'hot'   => self::factory()->tag->create( array( 'name' => 'Hot' ) ),
		);
	}

	public function tear_down() {
		delete_option( Jetpack_Memberships_Paywall_Rules::OPTION );
		remove_all_filters( 'jetpack_is_connection_ready' );
		remove_all_filters( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG );
		parent::tear_down();
	}

	/**
	 * Store rules, filling in defaults and turning term names into IDs.
	 *
	 * @param array[] $rules Partial rules.
	 */
	private function set_rules( array $rules ) {
		foreach ( $rules as $index => $rule ) {
			foreach ( array( 'categories', 'tags' ) as $key ) {
				if ( isset( $rule[ $key ] ) ) {
					$rule[ $key ]['terms'] = array_map(
						function ( $name ) {
							return $this->terms[ $name ];
						},
						$rule[ $key ]['terms']
					);
				}
			}
			$rules[ $index ] = $rule + array(
				'id'         => 'r' . $index,
				'post_type'  => 'post',
				'categories' => null,
				'tags'       => null,
				'access'     => Service::POST_ACCESS_LEVEL_SUBSCRIBERS,
				'tier_id'    => 0,
			);
		}
		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, $rules );
	}

	/**
	 * Create a post with terms, a saved access level and optionally the hand mark.
	 *
	 * @param string[] $terms   Term names.
	 * @param array    $meta    Post meta.
	 * @param string   $content Post content.
	 * @return int
	 */
	private function create_post( array $terms = array(), array $meta = array(), $content = '' ) {
		$post_id = self::factory()->post->create( array( 'post_content' => $content ) );
		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			$ids = array();
			foreach ( $terms as $name ) {
				if ( get_term( $this->terms[ $name ] )->taxonomy === $taxonomy ) {
					$ids[] = $this->terms[ $name ];
				}
			}
			wp_set_object_terms( $post_id, $ids, $taxonomy );
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
		}
		Jetpack_Memberships::clear_post_access_level_cache();
		return $post_id;
	}

	/**
	 * Create a monthly newsletter plan.
	 *
	 * @param float  $price    Price.
	 * @param string $currency Currency.
	 * @return int Plan ID.
	 */
	private function create_plan( $price, $currency = 'USD' ) {
		$plan_id = self::factory()->post->create( array( 'post_type' => Jetpack_Memberships::$post_type_plan ) );
		update_post_meta( $plan_id, 'jetpack_memberships_type', Jetpack_Memberships::$type_tier );
		update_post_meta( $plan_id, 'jetpack_memberships_price', $price );
		update_post_meta( $plan_id, 'jetpack_memberships_currency', $currency );
		update_post_meta( $plan_id, 'jetpack_memberships_interval', '1 month' );
		return $plan_id;
	}

	public static function provide_matching() {
		$include_news  = array(
			'mode'  => 'include',
			'terms' => array( 'news' ),
		);
		$exclude_free  = array(
			'mode'  => 'exclude',
			'terms' => array( 'free' ),
		);
		$include_hot   = array(
			'mode'  => 'include',
			'terms' => array( 'hot' ),
		);
		$include_other = array(
			'mode'  => 'include',
			'terms' => array( 'other', 'news' ),
		);
		return array(
			'no lists covers every post'           => array( array(), array( 'other' ), true ),
			'included category'                    => array( array( 'categories' => $include_news ), array( 'news' ), true ),
			'category outside the include list'    => array( array( 'categories' => $include_news ), array( 'other' ), false ),
			'sub-category of an included category' => array( array( 'categories' => $include_news ), array( 'local' ), true ),
			'any listed term matches'              => array( array( 'categories' => $include_other ), array( 'other' ), true ),
			'excluded tag'                         => array( array( 'tags' => $exclude_free ), array( 'news', 'free' ), false ),
			'exclude-only covers other posts'      => array( array( 'tags' => $exclude_free ), array( 'news' ), true ),
			'include both needs both'              => array(
				array(
					'categories' => $include_news,
					'tags'       => $include_hot,
				),
				array( 'news' ),
				false,
			),
			'include both with both'               => array(
				array(
					'categories' => $include_news,
					'tags'       => $include_hot,
				),
				array( 'news', 'hot' ),
				true,
			),
			'include category, exclude tag'        => array(
				array(
					'categories' => $include_news,
					'tags'       => $exclude_free,
				),
				array( 'news', 'free' ),
				false,
			),
		);
	}

	/**
	 * @dataProvider provide_matching
	 *
	 * @param array    $rule       Rule lists.
	 * @param string[] $post_terms Post term names.
	 * @param bool     $covered    Whether the rule covers the post.
	 */
	#[DataProvider( 'provide_matching' )]
	public function test_matching( $rule, $post_terms, $covered ) {
		$this->set_rules( array( $rule ) );
		$access = Jetpack_Memberships::get_post_access( $this->create_post( $post_terms ) );

		$this->assertSame( $covered ? 'r0' : null, $access['rule_id'] );
		$this->assertSame( $covered ? Service::POST_ACCESS_LEVEL_SUBSCRIBERS : Service::POST_ACCESS_LEVEL_EVERYBODY, $access['access_level'] );
	}

	public function test_rules_skip_pages() {
		$this->set_rules( array( array() ) );
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertSame( Service::POST_ACCESS_LEVEL_EVERYBODY, Jetpack_Memberships::get_post_access_level( $page_id ) );
	}

	public function test_hand_mark_wins_over_rule() {
		$this->set_rules( array( array( 'access' => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS ) ) );
		$post_id = $this->create_post(
			array( 'news' ),
			array(
				Jetpack_Memberships::$post_access_level_meta_name => Service::POST_ACCESS_LEVEL_EVERYBODY,
				Jetpack_Memberships::$post_access_set_by_hand_meta_name => true,
			)
		);

		$this->assertSame(
			array(
				'access_level' => Service::POST_ACCESS_LEVEL_EVERYBODY,
				'tier_id'      => 0,
				'rule_id'      => null,
				'conflict'     => false,
			),
			Jetpack_Memberships::get_post_access( $post_id )
		);
	}

	public function test_rule_wins_over_unmarked_saved_setting() {
		$tier_id = $this->create_plan( 10 );
		$this->set_rules( array( array() ) );
		$post_id = $this->create_post(
			array( 'news' ),
			array(
				Jetpack_Memberships::$post_access_level_meta_name => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
				Jetpack_Memberships::$post_access_tier_meta_name  => $tier_id,
			)
		);

		$access = Jetpack_Memberships::get_post_access( $post_id );

		$this->assertSame( Service::POST_ACCESS_LEVEL_SUBSCRIBERS, $access['access_level'] );
		$this->assertSame( 0, $access['tier_id'] );
		$this->assertNull( Jetpack_Memberships::get_post_tier( $post_id ) );
	}

	public function test_rules_are_ignored_while_the_flag_is_off() {
		remove_all_filters( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG );
		$this->set_rules( array( array() ) );
		$post_id = $this->create_post( array( 'news' ), array( Jetpack_Memberships::$post_access_level_meta_name => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS ) );

		$this->assertSame( Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS, Jetpack_Memberships::get_post_access_level( $post_id ) );
	}

	public function test_saved_setting_applies_without_a_covering_rule() {
		$tier_id = $this->create_plan( 10 );
		$this->set_rules(
			array(
				array(
					'categories' => array(
						'mode'  => 'include',
						'terms' => array( 'other' ),
					),
				),
			)
		);
		$post_id = $this->create_post(
			array( 'news' ),
			array(
				Jetpack_Memberships::$post_access_level_meta_name => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
				Jetpack_Memberships::$post_access_tier_meta_name  => $tier_id,
			)
		);

		$this->assertSame(
			array(
				'access_level' => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
				'tier_id'      => $tier_id,
				'rule_id'      => null,
				'conflict'     => false,
			),
			Jetpack_Memberships::get_post_access( $post_id )
		);
	}

	public function test_strictest_rule_wins() {
		$cheap     = $this->create_plan( 5 );
		$expensive = $this->create_plan( 20 );
		$paid      = Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS;
		$this->set_rules(
			array(
				array( 'id' => 'subscribers' ),
				array(
					'id'      => 'cheap',
					'access'  => $paid,
					'tier_id' => $cheap,
				),
				array(
					'id'     => 'all_paid',
					'access' => $paid,
				),
				array(
					'id'      => 'expensive',
					'access'  => $paid,
					'tier_id' => $expensive,
				),
			)
		);

		$this->assertSame(
			array(
				'access_level' => $paid,
				'tier_id'      => $expensive,
				'rule_id'      => 'expensive',
				'conflict'     => false,
			),
			Jetpack_Memberships::get_post_access( $this->create_post( array( 'news' ) ) )
		);
	}

	/**
	 * Store a USD rule on News and a EUR rule on Hot.
	 *
	 * @return int[] Plan IDs.
	 */
	private function set_mixed_currency_rules() {
		$plans = array( $this->create_plan( 10 ), $this->create_plan( 20, 'EUR' ) );
		$this->set_rules(
			array(
				array(
					'categories' => array(
						'mode'  => 'include',
						'terms' => array( 'news' ),
					),
					'access'     => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
					'tier_id'    => $plans[0],
				),
				array(
					'tags'    => array(
						'mode'  => 'include',
						'terms' => array( 'hot' ),
					),
					'access'  => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
					'tier_id' => $plans[1],
				),
			)
		);
		return $plans;
	}

	/**
	 * @param int $tier Newsletter plan ID.
	 */
	private function set_tier_rule( $tier ) {
		$this->set_rules(
			array(
				array(
					'access'  => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
					'tier_id' => $tier,
				),
			)
		);
	}

	private function set_news_rule() {
		$this->set_rules(
			array(
				array(
					'categories' => array(
						'mode'  => 'include',
						'terms' => array( 'news' ),
					),
				),
			)
		);
	}

	/**
	 * @param array $products Active subscriptions keyed by product ID.
	 */
	private function use_subscriber( array $products ) {
		$service = new class( $products ) extends Jetpack_Token_Subscription_Service {
			/**
			 * Subscriptions by product ID.
			 *
			 * @var array
			 */
			private $products;

			public function __construct( $products ) {
				$this->products = $products;
			}

			public function get_token_payload() {
				return array(
					'blog_sub'      => 'active',
					'subscriptions' => $this->products,
				);
			}
		};
		add_filter(
			'earn_premium_content_subscription_service',
			static function () use ( $service ) {
				return $service;
			},
			PHP_INT_MAX
		);
	}

	public function test_no_newsletter_plans_does_not_downgrade_a_paid_rule_for_free_subscribers() {
		$this->use_subscriber( array() );
		$this->set_rules( array( array( 'access' => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS ) ) );
		$this->assertFalse( Jetpack_Memberships::user_can_view_post( $this->create_post() ) );

		remove_all_filters( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG );
		$manual = $this->create_post( array(), array( Jetpack_Memberships::$post_access_level_meta_name => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS ) );
		$this->assertTrue( Jetpack_Memberships::user_can_view_post( $manual ) );
	}

	public static function provide_tier_checks() {
		return array(
			'lower tier'          => array( 5, false ),
			'equal tier'          => array( 10, true ),
			'higher tier'         => array( 20, true ),
			'comp'                => array( 5, true, 'comp' ),
			'annual subscription' => array( 90, true, 'annual' ),
			'deleted tier'        => array( 20, false, 'deleted' ),
			'missing price'       => array( 20, false, 'price' ),
			'missing product'     => array( 20, false, 'product_id' ),
			'missing currency'    => array( 20, false, 'currency' ),
		);
	}

	/**
	 * @dataProvider provide_tier_checks
	 * @param int    $price    Subscription price.
	 * @param bool   $expected Whether the reader can open the post.
	 * @param string $case     Plan or subscription variation.
	 */
	#[DataProvider( 'provide_tier_checks' )]
	public function test_named_rule_tier_outside_the_loop( $price, $expected, $case = '' ) {
		$tier = $this->create_plan( 10 );
		$held = $this->create_plan( $price );
		update_post_meta( $tier, 'jetpack_memberships_product_id', 100 );
		update_post_meta( $held, 'jetpack_memberships_product_id', 101 );
		$this->set_tier_rule( $tier );
		if ( 'annual' === $case ) {
			update_post_meta( $held, 'jetpack_memberships_interval', '1 year' );
			update_post_meta( $held, 'jetpack_memberships_tier', $tier );
		} elseif ( 'deleted' === $case ) {
			wp_delete_post( $tier, true );
		} elseif ( in_array( $case, array( 'price', 'currency', 'product_id' ), true ) ) {
			delete_post_meta( $tier, 'jetpack_memberships_' . $case );
		}
		$this->use_subscriber(
			array(
				101 => array(
					'end_date' => time() + HOUR_IN_SECONDS,
					'is_comp'  => 'comp' === $case,
				),
			)
		);
		$post_id = $this->create_post( array(), array( Jetpack_Memberships::$post_access_tier_meta_name => $held ) );
		$this->assertSame( $expected, Jetpack_Memberships::user_has_subscription_access( $post_id ) );
	}

	public function test_newsletter_rule_does_not_change_paid_status_or_a_separate_block_purchase() {
		$tier  = $this->create_plan( 10 );
		$lower = $this->create_plan( 5 );
		$block = $this->create_plan( 50 );
		delete_post_meta( $block, 'jetpack_memberships_type' );
		update_post_meta( $tier, 'jetpack_memberships_product_id', 100 );
		update_post_meta( $lower, 'jetpack_memberships_product_id', 101 );
		update_post_meta( $block, 'jetpack_memberships_product_id', 102 );
		$subscription = array( 'end_date' => time() + HOUR_IN_SECONDS );
		$this->use_subscriber(
			array(
				101 => $subscription,
				102 => $subscription,
			)
		);
		$this->set_tier_rule( $tier );
		$post_id = $this->create_post();
		$this->go_to( get_permalink( $post_id ) );
		wp_set_current_user( self::factory()->user->create() );

		$this->assertTrue( Jetpack_Memberships::user_is_paid_subscriber() );
		$this->assertTrue( \Automattic\Jetpack\Extensions\Premium_Content\visitor_can_access_plan_ids( array( $block ), $post_id ) );
		$this->assertFalse( Jetpack_Memberships::user_can_view_post( $post_id ) );
	}

	public function test_tagging_a_post_into_a_currency_conflict_locks_it_for_paying_readers() {
		$plans    = $this->set_mixed_currency_rules();
		$post_id  = $this->create_post( array( 'news' ) );
		$products = array();
		foreach ( $plans as $index => $plan_id ) {
			update_post_meta( $plan_id, 'jetpack_memberships_product_id', 100 + $index );
			$products[ 100 + $index ] = array( 'end_date' => time() + HOUR_IN_SECONDS );
		}
		$this->use_subscriber( $products );

		$this->assertTrue( Jetpack_Memberships::user_can_view_post( $post_id ) );

		wp_set_object_terms( $post_id, array( $this->terms['hot'] ), 'post_tag' );
		Jetpack_Memberships_Paywall_Rules::flush();

		$this->assertTrue( Jetpack_Memberships::get_post_access( $post_id )['conflict'] );
		$this->assertFalse( Jetpack_Memberships::user_can_view_post( $post_id ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertTrue( Jetpack_Memberships::user_can_view_post( $post_id ) );
		$this->assertNull( Jetpack_Memberships::get_post_tier( $post_id ) );
		$this->assertFalse( Jetpack_Memberships::user_has_subscription_access( $post_id ) );
		$GLOBALS['wp_query']->is_feed = true;
		$this->assertFalse( Jetpack_Memberships::user_can_view_post( $post_id ) );
	}

	public function test_subscription_modals_are_hidden_on_rule_and_paywall_posts() {
		require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions/subscribe-modal/class-jetpack-subscribe-modal.php';
		require_once JETPACK__PLUGIN_DIR . 'modules/comments/subscription-modal-on-comment/class-jetpack-subscription-modal-on-comment.php';
		$this->set_news_rule();
		$posts = array(
			$this->create_post()                  => true,
			$this->create_post( array( 'news' ) ) => false,
			$this->create_post( array(), array(), '<!-- wp:jetpack/paywall /-->' ) => false,
		);
		foreach ( $posts as $id => $visible ) {
			$this->go_to( get_permalink( $id ) );
			$this->assertSame( $visible, Jetpack_Subscribe_Modal::init()->should_user_see_modal() );
			$this->assertSame( $visible, Jetpack_Subscription_Modal_On_Comment::init()->should_user_see_modal() );
		}
	}

	public function test_subscribe_form_does_not_inherit_the_last_loop_post_on_the_blog_index() {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		$tier = $this->create_plan( 10 );
		$this->set_tier_rule( $tier );
		$post_id = $this->create_post();
		$this->go_to( get_permalink( $post_id ) );
		$this->assertStringContainsString( 'name="tier_id" value="' . $tier . '"', \Automattic\Jetpack\Extensions\Subscriptions\render_block( array() ) );

		$this->go_to( home_url() );
		$GLOBALS['post'] = get_post( $post_id );
		$this->assertStringNotContainsString( 'name="tier_id"', \Automattic\Jetpack\Extensions\Subscriptions\render_block( array() ) );
	}

	public function test_subscribe_form_keeps_the_saved_tier_inside_an_archive_loop_with_rules_off() {
		remove_all_filters( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG );
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		$tier = $this->create_plan( 10 );
		$this->create_post(
			array(),
			array(
				Jetpack_Memberships::$post_access_level_meta_name => Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
				Jetpack_Memberships::$post_access_tier_meta_name => $tier,
			)
		);
		$this->go_to( home_url() );
		the_post();
		$this->assertStringContainsString( 'name="tier_id" value="' . $tier . '"', \Automattic\Jetpack\Extensions\Subscriptions\render_block( array() ) );
	}

	public function test_rule_withholds_body_from_link_preview_and_enclosures_from_feeds() {
		require_once JETPACK__PLUGIN_DIR . 'functions.opengraph.php';
		$this->set_rules( array( array() ) );
		$post_id = self::factory()->post->create(
			array(
				'post_excerpt' => '',
				'post_content' => 'Private text.<img src="https://example.org/private.jpg" />',
			)
		);
		add_post_meta( $post_id, 'enclosure', "https://example.org/private.mp3\n12345\naudio/mpeg" );
		$this->go_to( get_permalink( $post_id ) );
		ob_start();
		jetpack_og_tags();
		rss_enclosure();
		atom_enclosure();
		$output = ob_get_clean();
		$this->assertStringContainsString( 'og:title', $output );
		$this->assertStringNotContainsString( 'Private text', $output );
		$this->assertStringNotContainsString( 'private.jpg', $output );
		$this->assertStringNotContainsString( 'private.mp3', $output );
	}

	public function test_feed_withholds_the_rule_locked_body_without_a_saved_mark() {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		\Automattic\Jetpack\Extensions\Subscriptions\register_block();
		$post_id = $this->create_post( array( 'news' ), array(), 'Private feed text.' );
		$this->set_news_rule();
		$this->go_to( get_feed_link( 'rss2' ) );
		$this->assertTrue( have_posts() );
		the_post();
		$this->assertSame( $post_id, get_the_ID() );
		$this->assertStringNotContainsString( 'Private feed text.', get_the_content_feed( 'rss2' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, Jetpack_Memberships::$post_access_level_meta_name ) );
		$this->assertFalse( (bool) get_post_meta( $post_id, '_jetpack_memberships_contains_paywalled_content', true ) );
	}

	public function test_activitypub_only_keeps_the_featured_image_on_locked_posts_even_for_editors() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->set_news_rule();
		$image = array(
			'type' => 'Image',
			'url'  => 'https://example.org/private.jpg',
		);
		$body  = '<img src="' . $image['url'] . '" />';
		$post  = get_post( $this->create_post( array(), array(), $body ) );
		$this->assertSame( array( $image ), apply_filters( 'activitypub_attachments', array( $image ), $post ) );

		$post = get_post( $this->create_post( array(), array(), '<!-- wp:jetpack/paywall /-->' . $body ) );
		$this->assertSame( array(), apply_filters( 'activitypub_attachments', array( $image ), $post ) );

		$post = get_post( $this->create_post( array( 'news' ), array(), $body ) );
		$id   = self::factory()->attachment->create_upload_object( __DIR__ . '/../../jetpack-icon.jpg', $post->ID );
		set_post_thumbnail( $post, $id );
		$featured = array(
			'type' => 'Image',
			'url'  => get_the_post_thumbnail_url( $post, 'large' ),
		);
		$this->assertNotEmpty( $featured['url'] );
		$this->assertSame( array( $featured ), apply_filters( 'activitypub_attachments', array( $image, $featured ), $post ) );
	}

	public static function provide_conflicting_posts() {
		return array(
			'covered by both rules'               => array( array( 'news', 'hot' ), null, array( array( 0, 1 ) ) ),
			'in a sub-category of the first rule' => array( array( 'local', 'hot' ), null, array( array( 0, 1 ) ) ),
			'covered by one rule'                 => array( array( 'news' ), null, array() ),
			'set by hand, so it ignores rules'    => array( array( 'news', 'hot' ), true, array() ),
			'hand mark switched off, rules apply' => array( array( 'news', 'hot' ), false, array( array( 0, 1 ) ) ),
		);
	}

	/**
	 * @dataProvider provide_conflicting_posts
	 *
	 * @param string[]  $terms     Post term names.
	 * @param bool|null $hand_mark Hand mark to store, or null for none.
	 * @param array[]   $expected  Expected pairs of rule positions.
	 */
	#[DataProvider( 'provide_conflicting_posts' )]
	public function test_conflicts_need_a_post_both_rules_cover( $terms, $hand_mark, $expected ) {
		$this->set_mixed_currency_rules();
		$post_id = $this->create_post( $terms, null === $hand_mark ? array() : array( Jetpack_Memberships::$post_access_set_by_hand_meta_name => $hand_mark ) );

		$this->assertSame( $expected, Jetpack_Memberships_Paywall_Rules::conflicts( Jetpack_Memberships_Paywall_Rules::get() ) );
		$this->assertSame( array() !== $expected, Jetpack_Memberships::get_post_access( $post_id )['conflict'] );
	}

	public function test_a_rule_whose_plan_is_gone_never_conflicts() {
		$plans = $this->set_mixed_currency_rules();
		wp_delete_post( $plans[1], true );
		$access = Jetpack_Memberships::get_post_access( $this->create_post( array( 'news', 'hot' ) ) );

		$this->assertSame( 'r0', $access['rule_id'] );
		$this->assertFalse( $access['conflict'] );
	}

	public function test_paywall_block_still_upgrades_everybody_to_subscribers() {
		$post_id = $this->create_post(
			array(),
			array(
				Jetpack_Memberships::$post_access_level_meta_name => Service::POST_ACCESS_LEVEL_EVERYBODY,
				Jetpack_Memberships::$post_access_set_by_hand_meta_name => true,
			),
			'<!-- wp:paragraph --><p>Free</p><!-- /wp:paragraph --><!-- wp:jetpack/paywall /-->'
		);

		$this->assertSame( Service::POST_ACCESS_LEVEL_SUBSCRIBERS, Jetpack_Memberships::get_post_access_level( $post_id ) );
	}

	public function test_rule_change_clears_cached_access() {
		$post_id = $this->create_post( array( 'news' ) );
		$this->assertSame( Service::POST_ACCESS_LEVEL_EVERYBODY, Jetpack_Memberships::get_post_access_level( $post_id ) );

		$this->set_rules( array( array() ) );

		$this->assertSame( Service::POST_ACCESS_LEVEL_SUBSCRIBERS, Jetpack_Memberships::get_post_access_level( $post_id ) );
	}

	public function test_matching_primed_posts_runs_no_queries() {
		global $wpdb;
		$this->set_news_rule();
		$post_ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$post_ids[] = $this->create_post( array( 'news', 'hot' ) );
		}
		wp_cache_flush();
		$query = new WP_Query(
			array(
				'post__in'  => $post_ids,
				'post_type' => 'post',
			)
		);
		$this->assertCount( 5, $query->posts );
		Jetpack_Memberships::get_post_access_level( $post_ids[0] );

		$queries = $wpdb->num_queries;
		foreach ( array_slice( $post_ids, 1 ) as $post_id ) {
			Jetpack_Memberships::get_post_access_level( $post_id );
		}

		$this->assertSame( $queries, $wpdb->num_queries );
	}

	public static function provide_term_deletion() {
		return array(
			'other terms stay listed'           => array( 'include', array( 'news', 'other' ), 'news', array( 'other' ) ),
			'last included term removes rule'   => array( 'include', array( 'news' ), 'news', false ),
			'last excluded term drops the list' => array( 'exclude', array( 'news' ), 'news', null ),
		);
	}

	/**
	 * @dataProvider provide_term_deletion
	 *
	 * @param string              $mode     List mode.
	 * @param string[]            $listed   Listed term names.
	 * @param string              $deleted  Deleted term name.
	 * @param string[]|null|false $expected Remaining term names, null for no list, false for no rule.
	 */
	#[DataProvider( 'provide_term_deletion' )]
	public function test_term_deletion( $mode, $listed, $deleted, $expected ) {
		$this->set_rules(
			array(
				array(
					'categories' => array(
						'mode'  => $mode,
						'terms' => $listed,
					),
					'tags'       => array(
						'mode'  => 'include',
						'terms' => array( 'hot' ),
					),
				),
			)
		);

		wp_delete_term( $this->terms[ $deleted ], 'category' );
		$rules = Jetpack_Memberships_Paywall_Rules::get();

		if ( false === $expected ) {
			$this->assertSame( array(), $rules );
			return;
		}
		$this->assertSame( array( $this->terms['hot'] ), $rules[0]['tags']['terms'] );
		$this->assertSame(
			null === $expected ? null : array(
				'mode'  => $mode,
				'terms' => array_map(
					function ( $name ) {
						return $this->terms[ $name ];
					},
					$expected
				),
			),
			$rules[0]['categories']
		);
	}
}
