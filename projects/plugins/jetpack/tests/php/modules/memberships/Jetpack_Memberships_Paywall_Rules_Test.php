<?php
/**
 * Tests for paywall rules and the post access resolver.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/paywall/paywall.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service as Service;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Jetpack_Token_Subscription_Service;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * @covers Jetpack_Memberships_Paywall_Rules
 * @covers Jetpack_Memberships
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\register_manual_access_meta
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\register_paywall_access
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\register_access_preview_route
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\editor_paywall_rule
 */
#[CoversClass( Jetpack_Memberships_Paywall_Rules::class )]
#[CoversClass( Jetpack_Memberships::class )]
#[CoversFunction( 'Automattic\\Jetpack\\Extensions\\Subscriptions\\register_manual_access_meta' )]
#[CoversFunction( 'Automattic\\Jetpack\\Extensions\\Subscriptions\\register_paywall_access' )]
#[CoversFunction( 'Automattic\\Jetpack\\Extensions\\Subscriptions\\register_access_preview_route' )]
#[CoversFunction( 'Automattic\\Jetpack\\Extensions\\Subscriptions\\editor_paywall_rule' )]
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
		// Rebuilding the REST server does not clear fields registered by a previous test.
		unset( $GLOBALS['wp_rest_additional_fields']['post']['jetpack_newsletter_access'] );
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

	private function register_editor_access() {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		\Automattic\Jetpack\Extensions\Subscriptions\register_block();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		global $wp_rest_server;
		$wp_rest_server = null;
		rest_get_server();
	}

	public function test_editor_reads_the_rule_without_saving_it() {
		$this->register_editor_access();
		$this->set_rules( array( array( 'name' => 'Members' ) ) );
		$id      = $this->create_post();
		$route   = '/wp/v2/posts/' . $id;
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_body_params( array( 'title' => 'New title' ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$access = $response->get_data()['jetpack_newsletter_access'];
		$this->assertSame( 'subscribers', $access['effective']['access_level'] );
		$this->assertSame( 'Members', $access['rule']['name'] );
		$this->assertArrayNotHasKey( 'categories', $access['rule'] );
		$this->assertFalse( metadata_exists( 'post', $id, '_jetpack_newsletter_access' ) );
		$this->assertFalse( metadata_exists( 'post', $id, '_jetpack_newsletter_access_manual' ) );

		foreach ( array( true, false ) as $manual ) {
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_param(
				'meta',
				array(
					'_jetpack_newsletter_access'        => 'everybody',
					'_jetpack_newsletter_tier_id'       => 0,
					'_jetpack_newsletter_access_manual' => $manual,
				)
			);
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$access = $response->get_data()['jetpack_newsletter_access'];
			$this->assertSame( $manual ? 'everybody' : 'subscribers', $access['effective']['access_level'] );
			$this->assertSame( 'Members', $access['rule']['name'] );
		}
		$this->assertSame( 'everybody', get_post_meta( $id, '_jetpack_newsletter_access', true ) );
		$this->assertArrayNotHasKey( 'jetpack_newsletter_access', rest_do_request( $route )->get_data() );
	}

	public function test_preview_checks_unsaved_terms_only_for_post_editors() {
		$this->register_editor_access();
		$this->set_rules(
			array(
				array(
					'name'       => 'News',
					'categories' => array(
						'mode'  => 'include',
						'terms' => array( 'news' ),
					),
					'tags'       => array(
						'mode'  => 'exclude',
						'terms' => array( 'free' ),
					),
				),
			)
		);
		$id      = $this->create_post();
		$request = new WP_REST_Request( 'POST', "/wpcom/v2/newsletter-access/$id/preview" );
		$request->set_param( 'categories', array( $this->terms['local'] ) );
		$request->set_param( 'tags', array() );
		$this->assertSame( 'News', rest_do_request( $request )->get_data()['rule']['name'] );
		$this->assertNull( Jetpack_Memberships_Paywall_Rules::match( $id ) );
		$request->set_param( 'tags', array( $this->terms['free'] ) );
		$this->assertNull( rest_do_request( $request )->get_data()['rule'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );
	}

	public function test_editor_omits_the_rule_field_and_denies_previews_when_the_flag_is_off() {
		remove_all_filters( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG );
		$this->register_editor_access();
		$id      = $this->create_post();
		$request = new WP_REST_Request( 'GET', "/wp/v2/posts/$id" );
		$request->set_param( 'context', 'edit' );

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayNotHasKey( 'jetpack_newsletter_access', $response->get_data() );

		$preview = new WP_REST_Request( 'POST', "/wpcom/v2/newsletter-access/$id/preview" );
		$preview->set_param( 'categories', array() );
		$preview->set_param( 'tags', array() );
		$this->assertSame( 403, rest_do_request( $preview )->get_status() );
	}

	public function test_preview_works_when_the_flag_turns_on_after_routes_register() {
		remove_all_filters( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG );
		$this->register_editor_access();
		add_filter( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG, '__return_true' );
		$this->set_rules( array( array( 'name' => 'Members' ) ) );
		$id      = $this->create_post();
		$request = new WP_REST_Request( 'POST', "/wpcom/v2/newsletter-access/$id/preview" );
		$request->set_param( 'categories', array() );
		$request->set_param( 'tags', array() );

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Members', $response->get_data()['rule']['name'] );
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

	/**
	 * Check the resolver and both access checks for a signed-out reader.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $level   Expected access.
	 * @param int    $tier    Expected plan ID.
	 */
	private function assert_access( $post_id, $level, $tier = 0 ) {
		$access = Jetpack_Memberships::get_post_access( $post_id );
		$this->assertSame( $level, $access['access_level'] );
		$this->assertSame( $tier, $access['tier_id'] );
		$this->assertSame( Service::POST_ACCESS_LEVEL_EVERYBODY === $level, Jetpack_Memberships::user_can_view_post( $post_id ) );
		$this->assertSame( Service::POST_ACCESS_LEVEL_EVERYBODY === $level, Jetpack_Memberships::user_has_subscription_access( $post_id ) );
	}

	public function test_rule_change_clears_cached_access() {
		$post_id = $this->create_post( array( 'news' ) );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		$purges = did_action( 'edge_cache_purge_domain' );

		$this->set_rules( array( array() ) );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		$this->set_rules( array() );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		$this->set_rules( array( array() ) );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		delete_option( Jetpack_Memberships_Paywall_Rules::OPTION );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		$this->assertSame( $purges + 4, did_action( 'edge_cache_purge_domain' ) );
	}

	public function test_earlier_writer_cannot_restore_stale_rules_after_a_later_save() {
		$option  = Jetpack_Memberships_Paywall_Rules::OPTION;
		$post_id = $this->create_post();
		add_option( $option, array(), '', false );
		add_action(
			'update_option_' . $option,
			static function ( $old, $new ) use ( $option ) {
				if ( $new ) {
					update_option( $option, array(), false );
					// The first request finishes its cache write after the second request commits.
					wp_cache_set( $option, maybe_serialize( $new ), 'options' );
				}
			},
			1,
			2
		);

		$this->set_rules( array( array() ) );
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
	}

	public static function provide_delayed_reads() {
		return array(
			'previously public' => array( false ),
			'previously absent' => array( true ),
		);
	}

	/**
	 * @dataProvider provide_delayed_reads
	 *
	 * @param bool $missing Whether the reader found no option.
	 */
	#[DataProvider( 'provide_delayed_reads' )]
	public function test_delayed_cache_fill_cannot_reopen_a_restricted_post( $missing ) {
		$option  = Jetpack_Memberships_Paywall_Rules::OPTION;
		$post_id = $this->create_post();
		// The initial value can be null, which would read the setting instead of restoring it.
		$using = (bool) wp_using_ext_object_cache( true );
		try {
			if ( ! $missing ) {
				add_option( $option, array(), '', false );
			}
			$this->set_rules( array( array() ) );
			if ( $missing ) {
				$absent            = (array) wp_cache_get( 'notoptions', 'options' );
				$absent[ $option ] = true;
				wp_cache_set( 'notoptions', $absent, 'options' );
			} else {
				$this->assertTrue( wp_cache_add( $option, maybe_serialize( array() ), 'options' ) );
			}

			$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
			$events = did_action( 'jetpack_paywall_access_changed' );
			$this->set_rules( array() );
			$this->assertSame( $events + 1, did_action( 'jetpack_paywall_access_changed' ) );
			$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		} finally {
			wp_using_ext_object_cache( $using );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_failed_lookup_protects_posts_until_the_next_request() {
		$post   = $this->create_post( array(), array( Jetpack_Memberships::$post_access_tier_meta_name => $this->create_plan( 10 ) ) );
		$manual = $this->create_post( array(), array( Jetpack_Memberships::$post_access_set_by_hand_meta_name => true ) );
		$page   = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$other  = $this->create_post();
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->set_rules( array( array() ) );
		add_filter( 'earn_premium_content_subscription_service', static fn() => new Jetpack_Token_Subscription_Service() );

		if ( ! function_exists( 'batcache_cancel' ) ) {
			// phpcs:ignore Squiz.PHP.InnerFunctions.NotAllowed -- Isolated optional-plugin stub.
			function batcache_cancel() {
				$GLOBALS['batcache']->cancel = true;
			}
		}
		$GLOBALS['batcache'] = (object) array( 'cancel' => false );

		$cancel = static fn( $sql ) => str_starts_with( $sql, 'SELECT option_value' ) && str_contains( $sql, Jetpack_Memberships_Paywall_Rules::OPTION ) ? '' : $sql;
		$using  = (bool) wp_using_ext_object_cache( true );
		add_filter( 'query', $cancel );
		try {
			$this->assert_access( $post, Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS );
			$this->assertTrue( Jetpack_Memberships::get_post_access( $post )['conflict'] );
			$this->assertNull( Jetpack_Memberships::get_post_tier( $post ) );
			$this->assertTrue( DONOTCACHEPAGE );
			$this->assertTrue( $GLOBALS['batcache']->cancel );
			$this->assert_access( $manual, Service::POST_ACCESS_LEVEL_EVERYBODY );
			$this->assert_access( $page, Service::POST_ACCESS_LEVEL_EVERYBODY );
			wp_set_current_user( $editor );
			$this->assertTrue( Jetpack_Memberships::user_can_view_post( $post ) );
			$this->assertFalse( Jetpack_Memberships::user_has_subscription_access( $post ) );
		} finally {
			wp_set_current_user( 0 );
			remove_filter( 'query', $cancel );
			wp_using_ext_object_cache( $using );
		}

		$this->assertTrue( Jetpack_Memberships::get_post_access( $other )['conflict'] );
		Jetpack_Memberships_Paywall_Rules::flush();
		$this->assert_access( $post, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
	}

	private function set_term_rule( $list, $name ) {
		$include = array(
			'mode'  => 'include',
			'terms' => array( $name ),
		);
		$this->set_rules( array( array( $list => $include ) ) );
	}

	public function test_unreadable_rules_still_purge_on_term_changes() {
		$post = $this->create_post();
		$this->set_term_rule( 'tags', 'hot' );
		$stored = Jetpack_Memberships_Paywall_Rules::get();
		$fail   = static fn() => new WP_Error( 'paywall_rules_unavailable' );
		$filter = 'pre_option_' . Jetpack_Memberships_Paywall_Rules::OPTION;
		add_filter( $filter, $fail );
		$events = did_action( 'jetpack_paywall_access_changed' );
		wp_set_object_terms( $post, array( $this->terms['hot'] ), 'post_tag' );
		$this->assertGreaterThan( $events, did_action( 'jetpack_paywall_access_changed' ) );
		wp_delete_term( $this->terms['hot'], 'post_tag' );
		remove_filter( $filter, $fail );
		$this->assertSame( $stored, Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_simple_uses_the_host_option_value_with_a_persistent_cache() {
		$option = Jetpack_Memberships_Paywall_Rules::OPTION;
		add_option( $option, array(), '', false );
		$rules = array( array( 'id' => 'from-host' ) );
		add_filter( 'option_' . $option, static fn() => $rules );
		$using = (bool) wp_using_ext_object_cache( true );
		Constants::set_constant( 'IS_WPCOM', true );
		try {
			$this->assertSame( $rules, Jetpack_Memberships_Paywall_Rules::get() );
		} finally {
			Constants::clear_single_constant( 'IS_WPCOM' );
			wp_using_ext_object_cache( $using );
		}
	}

	public function test_sync_removal_without_taxonomy_invalidates_the_post() {
		$this->set_rules( array( array() ) );
		$post_id = $this->create_post();
		$events  = did_action( 'jetpack_paywall_access_changed' );
		do_action( 'deleted_term_relationships', $post_id, array( $this->terms['news'] ) );
		$this->assertSame( $events + 1, did_action( 'jetpack_paywall_access_changed' ) );
	}

	public function test_term_change_uses_rules_enabled_by_another_request() {
		$plans  = $this->set_mixed_currency_rules();
		$filter = 'pre_option_' . Jetpack_Memberships_Paywall_Rules::OPTION;
		// Expose the new rules without firing this request's option hooks.
		add_filter( $filter, '__return_empty_array' );
		$post_id = $this->create_post( array( 'local' ) );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		remove_filter( $filter, '__return_empty_array' );

		$purges = did_action( 'edge_cache_purge_domain' );
		wp_add_object_terms( $post_id, $this->terms['news'], 'category' );
		$this->assertSame( $purges + 1, did_action( 'edge_cache_purge_domain' ) );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS, $plans[0] );
	}

	public static function provide_term_changes() {
		return array(
			'category' => array( 'categories', 'category', 'news' ),
			'tag'      => array( 'tags', 'post_tag', 'hot' ),
		);
	}

	/**
	 * @dataProvider provide_term_changes
	 *
	 * @param string $list     Rule list.
	 * @param string $taxonomy Taxonomy slug.
	 * @param string $name     Term name.
	 */
	#[DataProvider( 'provide_term_changes' )]
	public function test_term_changes_refresh_access( $list, $taxonomy, $name ) {
		$this->set_term_rule( $list, $name );
		$post_id = $this->create_post();
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );

		$events = new MockAction();
		add_action( 'jetpack_paywall_access_changed', array( $events, 'action' ), 10, 2 );
		$purges = did_action( 'edge_cache_purge_domain' );
		if ( 'category' === $taxonomy ) {
			wp_add_object_terms( $post_id, $this->terms['hot'], 'post_tag' );
		} else {
			wp_update_term( $this->terms['news'], 'category', array( 'name' => 'Renamed' ) );
			wp_add_object_terms( $post_id, self::factory()->category->create(), 'category' );
		}
		$this->assertSame( $purges, did_action( 'edge_cache_purge_domain' ) );

		$unrelated = $this->terms[ 'category' === $taxonomy ? 'other' : 'free' ];
		wp_add_object_terms( $post_id, array( $unrelated ), $taxonomy );
		wp_remove_object_terms( $post_id, array( $unrelated ), $taxonomy );
		$this->assertSame( $purges + 2, did_action( 'edge_cache_purge_domain' ) );

		$terms = array( $this->terms[ $name ] );
		wp_set_object_terms( $post_id, $terms, $taxonomy );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		wp_set_object_terms( $post_id, $terms, $taxonomy );
		wp_add_object_terms( $post_id, $terms, $taxonomy );
		$this->assertSame( $purges + 3, did_action( 'edge_cache_purge_domain' ) );
		wp_remove_object_terms( $post_id, $terms, $taxonomy );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		$this->assertSame( array_fill( 0, 4, array( get_current_blog_id(), $post_id ) ), $events->get_args() );
		$this->assertSame( $purges + 4, did_action( 'edge_cache_purge_domain' ) );
	}

	public static function provide_post_statuses() {
		return array(
			'published' => array( 'publish', 1 ),
			'draft'     => array( 'draft', 0 ),
		);
	}

	/**
	 * @dataProvider provide_post_statuses
	 *
	 * @param string $status Post status.
	 * @param int    $purges Expected access change events.
	 */
	#[DataProvider( 'provide_post_statuses' )]
	public function test_later_term_error_does_not_hide_an_added_restriction( $status, $purges ) {
		$this->set_term_rule( 'categories', 'news' );
		$post_id = self::factory()->post->create( array( 'post_status' => $status ) );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		$events = did_action( 'jetpack_paywall_access_changed' );
		add_filter( 'pre_insert_term', static fn() => new WP_Error( 'blocked' ) );
		$result = wp_add_object_terms( $post_id, array( $this->terms['local'], 'Blocked' ), 'category' );
		$this->assertWPError( $result );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		$this->assertSame( $events + $purges, did_action( 'jetpack_paywall_access_changed' ) );
	}

	public function test_moving_a_category_refreshes_inherited_access() {
		$this->set_term_rule( 'categories', 'other' );
		$purges = did_action( 'edge_cache_purge_domain' );
		wp_update_term( $this->terms['news'], 'category', array( 'name' => 'Renamed' ) );
		$parent = self::factory()->category->create( array( 'parent' => $this->terms['other'] ) );
		$this->assertSame( $purges + 2, did_action( 'edge_cache_purge_domain' ) );

		$post_id = $this->create_post( array( 'local' ) );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		$purges = did_action( 'edge_cache_purge_domain' );
		wp_update_term( $this->terms['news'], 'category', array( 'parent' => $parent ) );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		wp_update_term( $this->terms['news'], 'category', array( 'parent' => 0 ) );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		$this->assertSame( $purges + 2, did_action( 'edge_cache_purge_domain' ) );
	}

	public function test_setting_and_clearing_an_override_refreshes_access() {
		$tier = $this->create_plan( 10 );
		$this->set_rules( array( array() ) );
		$post_id = $this->create_post();
		$manual  = Jetpack_Memberships::$post_access_set_by_hand_meta_name;
		$level   = Jetpack_Memberships::$post_access_level_meta_name;
		$plan    = Jetpack_Memberships::$post_access_tier_meta_name;

		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		update_post_meta( $post_id, $manual, true );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		update_post_meta( $post_id, $level, Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS );
		update_post_meta( $post_id, $plan, $tier );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS, $tier );
		delete_post_meta( $post_id, $plan );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS );
		update_post_meta( $post_id, $level, Service::POST_ACCESS_LEVEL_EVERYBODY );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		delete_post_meta( $post_id, $manual );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		update_post_meta( $post_id, $manual, true );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );

		$events = new MockAction();
		add_action( 'jetpack_paywall_access_changed', array( $events, 'action' ), 10, 2 );
		delete_post_meta_by_key( $manual );
		$this->assertSame( array( array( get_current_blog_id(), 0 ) ), $events->get_args() );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
	}

	public static function provide_paywall_edits() {
		return array(
			'post'           => array( false ),
			'synced pattern' => array( true ),
		);
	}

	/**
	 * @dataProvider provide_paywall_edits
	 *
	 * @param bool $pattern Whether to edit a referenced pattern.
	 */
	#[DataProvider( 'provide_paywall_edits' )]
	public function test_paywall_block_edit_refreshes_access( $pattern ) {
		$pattern_id = $pattern ? self::factory()->post->create( array( 'post_type' => 'wp_block' ) ) : 0;
		$post_id    = $this->create_post( array(), array(), $pattern ? "<!-- wp:block {\"ref\":$pattern_id} /-->" : '' );
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_EVERYBODY );
		wp_update_post(
			array(
				'ID'           => $pattern ? $pattern_id : $post_id,
				'post_content' => '<!-- wp:jetpack/paywall /-->',
			)
		);
		$this->assert_access( $post_id, Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
	}

	public function test_inactive_rules_do_not_purge_pages() {
		$purges = did_action( 'edge_cache_purge_domain' );
		$this->set_rules( array() );
		$this->create_post( array( 'news' ) );
		self::factory()->category->create();
		remove_all_filters( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG );
		$this->set_mixed_currency_rules();
		wp_update_term( $this->terms['news'], 'category', array( 'name' => 'Renamed' ) );
		$this->create_post( array( 'hot' ), array( Jetpack_Memberships::$post_access_set_by_hand_meta_name => true ) );
		$this->assertSame( $purges, did_action( 'edge_cache_purge_domain' ) );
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

	public static function provide_delete_warnings() {
		$include_news = array(
			'mode'  => 'include',
			'terms' => array( 'news' ),
		);
		$exclude_news = array( 'mode' => 'exclude' ) + $include_news;
		$exclude_free = array(
			'mode'  => 'exclude',
			'terms' => array( 'free' ),
		);
		$include_free = array( 'mode' => 'include' ) + $exclude_free;
		$news_covers  = array( 'news', 'local' );
		return array(
			'include category'                 => array( array( 'categories' => $include_news ), 'category', $news_covers, 'keep its remaining categories. Posts it covered only through what you delete may become public.', 'will be removed. Posts protected only by this rule may become public.' ),
			'include category with tag filter' => array(
				array(
					'categories' => $include_news,
					'tags'       => $include_free,
				),
				'category',
				$news_covers,
				'keep its remaining categories. Posts it covered only through what you delete may become public.',
				'will be removed. Posts protected only by this rule may become public.',
			),
			'exclude category'                 => array( array( 'categories' => $exclude_news ), 'category', $news_covers, 'keep its remaining excluded categories. Posts it excluded only through what you delete may become restricted.', 'apply to all posts, except' ),
			'exclude category with tag filter' => array(
				array(
					'categories' => $exclude_news,
					'tags'       => $include_free,
				),
				'category',
				$news_covers,
				'keep its remaining excluded categories. Posts it excluded only through what you delete may become restricted.',
				'match its tag filter',
			),
			'include tag'                      => array( array( 'tags' => $include_free ), 'post_tag', array( 'free' ), 'keep its remaining tags. Posts it covered only through what you delete may become public.', 'will be removed. Posts protected only by this rule may become public.' ),
			'exclude tag'                      => array( array( 'tags' => $exclude_free ), 'post_tag', array( 'free' ), 'keep its remaining excluded tags. Posts it excluded only through what you delete may become restricted.', 'apply to all posts, except' ),
			'exclude tag with category filter' => array(
				array(
					'categories' => $include_news,
					'tags'       => $exclude_free,
				),
				'post_tag',
				array( 'free' ),
				'keep its remaining excluded tags. Posts it excluded only through what you delete may become restricted.',
				'match its category filter',
			),
		);
	}

	/**
	 * Load a term screen and return what the delete warning script receives.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $hook     Admin page.
	 * @return array Empty if the script isn't loaded.
	 */
	private function get_delete_warning_data( $taxonomy, $hook = 'edit-tags.php' ) {
		$handle = 'jetpack-paywall-rules-term-delete';
		wp_deregister_script( $handle );
		set_current_screen( 'edit-' . $taxonomy );
		Jetpack_Memberships_Paywall_Rules::enqueue_term_delete_warning( $hook );
		$enqueued = wp_script_is( $handle );
		$script   = $enqueued ? implode( '', wp_scripts()->get_data( $handle, 'before' ) ) : '';
		wp_dequeue_script( $handle );
		set_current_screen( 'front' );
		return $enqueued ? json_decode( preg_replace( '/^.*? = (.*);$/s', '$1', $script ), true ) : array();
	}

	/**
	 * @dataProvider provide_delete_warnings
	 *
	 * @param array    $lists    Rule lists.
	 * @param string   $taxonomy Screen taxonomy.
	 * @param string[] $covered  Term names covered by the list.
	 * @param string   $kept     Part of the warning when other terms remain.
	 * @param string   $emptied  Part of the warning when none remain.
	 */
	#[DataProvider( 'provide_delete_warnings' )]
	public function test_delete_warning_describes_the_outcome( $lists, $taxonomy, $covered, $kept, $emptied ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->set_rules( array( array( 'name' => 'A &lt; B' ) + $lists ) );

		$rules = $this->get_delete_warning_data( $taxonomy )['rules'];

		$this->assertCount( 1, $rules );
		$this->assertSame(
			array(
				array(
					'id'     => $this->terms[ $covered[0] ],
					'covers' => array_map( fn( $name ) => $this->terms[ $name ], $covered ),
				),
			),
			$rules[0]['terms']
		);
		$this->assertStringContainsString( $kept, $rules[0]['kept'] );
		$this->assertStringContainsString( $emptied, $rules[0]['emptied'] );
		$this->assertStringContainsString( '“A < B”', $rules[0]['emptied'] );
	}

	public function test_delete_warning_lists_rules_that_can_be_removed_first() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->set_rules(
			array_map(
				static fn( $mode ) => array(
					'name' => $mode,
					'tags' => array(
						'mode'  => $mode,
						'terms' => array( 'free' ),
					),
				),
				array( 'exclude', 'include' )
			)
		);

		$emptied = array_column( $this->get_delete_warning_data( 'post_tag' )['rules'], 'emptied' );

		$this->assertStringContainsString( '“include”', $emptied[0] );
		$this->assertStringContainsString( '“exclude”', $emptied[1] );
	}

	public function test_delete_warning_loads_only_when_a_rule_can_change() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$include_hot = array(
			'mode'  => 'include',
			'terms' => array( 'hot' ),
		);
		$this->set_rules(
			array(
				array(
					'name' => 'Hot posts',
					'tags' => $include_hot,
				),
			)
		);
		$stored = Jetpack_Memberships_Paywall_Rules::get();

		$this->assertSame( array(), $this->get_delete_warning_data( 'category' ) );
		$this->assertSame( array(), $this->get_delete_warning_data( 'post_tag', 'edit.php' ) );
		$this->assertCount( 1, $this->get_delete_warning_data( 'post_tag', 'term.php' )['rules'] );

		$stored[0]['tags']['terms'][] = PHP_INT_MAX;
		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, $stored );
		$rule = $this->get_delete_warning_data( 'post_tag' )['rules'][0];
		$this->assertSame( array( $this->terms['hot'] ), array_column( $rule['terms'], 'id' ) );
		$this->assertStringContainsString( 'will no longer match any posts', $rule['emptied'] );

		$fail = static fn() => new WP_Error( 'paywall_rules_unavailable' );
		add_filter( 'pre_option_' . Jetpack_Memberships_Paywall_Rules::OPTION, $fail );
		$this->assertNull( $this->get_delete_warning_data( 'post_tag' )['rules'] );
		remove_filter( 'pre_option_' . Jetpack_Memberships_Paywall_Rules::OPTION, $fail );

		remove_all_filters( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG );
		$this->assertSame( array(), $this->get_delete_warning_data( 'post_tag' ) );
	}
}
