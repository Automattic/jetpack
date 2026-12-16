<?php
/**
 * Tests for paywall rules and the post access resolver.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service as Service;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Jetpack_Token_Subscription_Service;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers Jetpack_Memberships_Paywall_Rules
 * @covers Jetpack_Memberships
 */
#[CoversClass( Jetpack_Memberships_Paywall_Rules::class )]
#[CoversClass( Jetpack_Memberships::class )]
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

	public function test_tagging_a_post_into_a_currency_conflict_locks_it_for_paying_readers() {
		$plans    = $this->set_mixed_currency_rules();
		$post_id  = $this->create_post( array( 'news' ) );
		$products = array();
		foreach ( $plans as $index => $plan_id ) {
			update_post_meta( $plan_id, 'jetpack_memberships_product_id', 100 + $index );
			$products[ 100 + $index ] = array( 'end_date' => time() + HOUR_IN_SECONDS );
		}
		$service       = new class( $products ) extends Jetpack_Token_Subscription_Service {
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
		$paying_reader = static function () use ( $service ) {
			return $service;
		};
		add_filter( 'earn_premium_content_subscription_service', $paying_reader );

		$this->assertTrue( Jetpack_Memberships::user_can_view_post( $post_id ) );

		wp_set_object_terms( $post_id, array( $this->terms['hot'] ), 'post_tag' );
		Jetpack_Memberships_Paywall_Rules::flush();

		$this->assertTrue( Jetpack_Memberships::get_post_access( $post_id )['conflict'] );
		$this->assertFalse( Jetpack_Memberships::user_can_view_post( $post_id ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertTrue( Jetpack_Memberships::user_can_view_post( $post_id ) );

		wp_set_current_user( 0 );
		remove_filter( 'earn_premium_content_subscription_service', $paying_reader );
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
