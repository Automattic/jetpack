<?php
/**
 * Tests for the posts a paywall rule covers and the ones a rule change opens.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships-paywall-rules-posts.php';

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers Jetpack_Memberships_Paywall_Rules_Posts
 */
#[CoversClass( Jetpack_Memberships_Paywall_Rules_Posts::class )]
class Jetpack_Memberships_Paywall_Rules_Posts_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const FLAG_FILTER = 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG;
	const SUBSCRIBERS = array( 'access' => 'subscribers' );
	const PAID        = array( 'access' => 'paid_subscribers' );
	const GOLD        = self::PAID + array( 'tier_id' => 'gold' );
	const SILVER      = self::PAID + array( 'tier_id' => 'silver' );
	const IN_NEWS     = array(
		'categories' => array(
			'mode'  => 'include',
			'terms' => array( 'news' ),
		),
	);
	const NOT_FREE    = array(
		'tags' => array(
			'mode'  => 'exclude',
			'terms' => array( 'free' ),
		),
	);

	/**
	 * Term and plan IDs by name.
	 *
	 * @var int[]
	 */
	private $ids = array();

	public function set_up() {
		parent::set_up();
		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		add_filter( self::FLAG_FILTER, '__return_true' );
		$news      = self::factory()->category->create( array( 'name' => 'News' ) );
		$this->ids = array(
			'news'          => $news,
			'local'         => self::factory()->category->create(
				array(
					'name'   => 'Local',
					'parent' => $news,
				)
			),
			'free'          => self::factory()->tag->create( array( 'name' => 'Free' ) ),
			'silver'        => $this->create_plan( 5, '1 month' ),
			'gold'          => $this->create_plan( 10, '1 month' ),
			'silver yearly' => $this->create_plan( 120, '1 year' ),
			'gold yearly'   => $this->create_plan( 100, '1 year' ),
		);
		update_post_meta( $this->ids['silver yearly'], 'jetpack_memberships_tier', $this->ids['silver'] );
		update_post_meta( $this->ids['gold yearly'], 'jetpack_memberships_tier', $this->ids['gold'] );
	}

	public function tear_down() {
		unset( $_GET['paywall_rule'], $_GET['paywall_opened'] );
		delete_option( Jetpack_Memberships_Paywall_Rules::OPTION );
		remove_all_filters( 'jetpack_is_connection_ready' );
		remove_all_filters( self::FLAG_FILTER );
		parent::tear_down();
	}

	private function create_plan( $price, $interval ) {
		$plan_id = self::factory()->post->create( array( 'post_type' => Jetpack_Memberships::$post_type_plan ) );
		update_post_meta( $plan_id, 'jetpack_memberships_type', Jetpack_Memberships::$type_tier );
		update_post_meta( $plan_id, 'jetpack_memberships_price', $price );
		update_post_meta( $plan_id, 'jetpack_memberships_product_id', $plan_id );
		update_post_meta( $plan_id, 'jetpack_memberships_currency', 'USD' );
		update_post_meta( $plan_id, 'jetpack_memberships_interval', $interval );
		return $plan_id;
	}

	/**
	 * Fill in rule defaults and turn names into IDs.
	 *
	 * @param array[] $rules Partial rules.
	 * @return array[]
	 */
	private function rules( $rules ) {
		foreach ( $rules as $index => $rule ) {
			foreach ( array( 'categories', 'tags' ) as $list ) {
				if ( isset( $rule[ $list ] ) ) {
					$rule[ $list ]['terms'] = array_map( fn( $name ) => $this->ids[ $name ], $rule[ $list ]['terms'] );
				}
			}
			$rules[ $index ] = array(
				'id'         => $rule['id'] ?? 'r' . $index,
				'name'       => 'Rule ' . $index,
				'post_type'  => 'post',
				'categories' => $rule['categories'] ?? null,
				'tags'       => $rule['tags'] ?? null,
				'access'     => $rule['access'],
				'tier_id'    => is_string( $rule['tier_id'] ?? 0 ) ? $this->ids[ $rule['tier_id'] ] : $rule['tier_id'] ?? 0,
			);
		}
		return $rules;
	}

	/**
	 * Create a post in News.
	 *
	 * @param array $post Post fields, with `terms`, `level`, `tier` and `manual` for its terms and saved access.
	 * @return int
	 */
	private function create_post( $post = array() ) {
		$post_id = self::factory()->post->create( $post );
		foreach ( $post['terms'] ?? array( 'news' ) as $name ) {
			$term = get_term( $this->ids[ $name ] );
			wp_set_object_terms( $post_id, array( $term->term_id ), $term->taxonomy, 'post_tag' === $term->taxonomy );
		}
		if ( isset( $post['level'] ) ) {
			update_post_meta( $post_id, Jetpack_Memberships::$post_access_level_meta_name, $post['level'] );
		}
		if ( isset( $post['tier'] ) ) {
			update_post_meta( $post_id, Jetpack_Memberships::$post_access_tier_meta_name, $this->ids[ $post['tier'] ] );
		}
		if ( isset( $post['manual'] ) ) {
			update_post_meta( $post_id, Jetpack_Memberships::$post_access_set_by_hand_meta_name, true );
		}
		return $post_id;
	}

	public static function provide_changes() {
		$paid_post   = array( 'level' => 'paid_subscribers' );
		$silver_post = $paid_post + array( 'tier' => 'silver' );
		return array(
			'removing the only rule'                      => array( array( self::PAID ), array(), array(), true ),
			'removing a rule over a stricter one'         => array( array( self::PAID, self::SUBSCRIBERS ), array( self::PAID ), array(), false ),
			'removing the stricter of two rules'          => array( array( self::PAID, self::SUBSCRIBERS ), array( self::SUBSCRIBERS ), array(), true ),
			'removing a rule from an equally strict post' => array( array( self::PAID ), array(), $paid_post, false ),
			'lower audience'                              => array( array( self::PAID ), array( self::SUBSCRIBERS ), array(), true ),
			'higher audience'                             => array( array( self::SUBSCRIBERS ), array( self::PAID ), array(), false ),
			'new rule on a public post'                   => array( array(), array( self::SUBSCRIBERS ), array(), false ),
			'new rule below the saved setting'            => array( array(), array( self::SUBSCRIBERS ), $paid_post, true ),
			'new paid rule over a saved plan'             => array( array(), array( self::PAID ), $silver_post, true ),
			'new rule below a manual choice'              => array( array(), array( self::SUBSCRIBERS ), $paid_post + array( 'manual' => true ), false ),
			'cheaper plan'                                => array( array( self::GOLD ), array( self::SILVER ), array(), true ),
			'pricier plan with a cheaper yearly price'    => array( array( self::SILVER ), array( self::GOLD ), array(), true ),
			'narrower categories'                         => array( array( self::PAID ), array( self::PAID + self::IN_NEWS ), array( 'terms' => array( 'free' ) ), true ),
			'categories that still cover a sub-category'  => array( array( self::PAID ), array( self::PAID + self::IN_NEWS ), array( 'terms' => array( 'local' ) ), false ),
			'new exclusion on an excluded post'           => array( array( self::PAID ), array( self::PAID + self::NOT_FREE ), array( 'terms' => array( 'news', 'free' ) ), true ),
			'new exclusion on another post'               => array( array( self::PAID ), array( self::PAID + self::NOT_FREE ), array(), false ),
			'scheduled post'                              => array(
				array( self::PAID ),
				array(),
				array(
					'post_date'   => '2099-01-01 00:00:00',
					'post_status' => 'future',
				),
				true,
			),
			'draft'                                       => array( array( self::PAID ), array(), array( 'post_status' => 'draft' ), false ),
			'Paywall block keeps the post to subscribers' => array( array( self::SUBSCRIBERS ), array(), array( 'post_content' => '<!-- wp:jetpack/paywall /-->' ), false ),
			'renamed rule'                                => array( array( self::PAID ), array( self::PAID + array( 'id' => 'new' ) ), array(), false ),
		);
	}

	public static function provide_broken_plans() {
		return array(
			'no plans, paid rule to subscribers' => array( 'delete every plan', array( self::PAID ), array( self::SUBSCRIBERS ), array(), true ),
			'no plans, subscribers rule removed from a paid post' => array( 'delete every plan', array( self::SUBSCRIBERS ), array(), array( 'level' => 'paid_subscribers' ), false ),
			'deleted plan, rule to all paid'     => array( 'delete gold', array( self::GOLD ), array( self::PAID ), array(), true ),
			'plan without a price, rule removed' => array( 'unprice gold', array( self::GOLD ), array(), array( 'level' => 'paid_subscribers' ), true ),
			'one of two rules in currency conflict removed' => array( 'gold in EUR', array( self::GOLD, self::SILVER ), array( self::SILVER ), array(), true ),
			'separate purchase counts only for the saved plan' => array(
				'sell a separate plan',
				array( self::GOLD ),
				array(),
				array(
					'level' => 'paid_subscribers',
					'tier'  => 'gold',
				),
				true,
			),
		);
	}

	/**
	 * @dataProvider provide_broken_plans
	 *
	 * @param string  $change What happens to the site's plans.
	 * @param array[] $old    Stored rules.
	 * @param array[] $new    Rules that replace them.
	 * @param array   $post   Post fields for create_post().
	 * @param bool    $opened Whether more people can read the post.
	 */
	#[DataProvider( 'provide_broken_plans' )]
	public function test_opened_follows_the_fallbacks_for_unusual_plans( $change, $old, $new, $post, $opened ) {
		$post_id = $this->create_post( $post );
		$old     = $this->rules( $old );
		$new     = $this->rules( $new );
		switch ( $change ) {
			case 'delete every plan':
				foreach ( array( 'silver', 'gold', 'silver yearly', 'gold yearly' ) as $plan ) {
					wp_delete_post( $this->ids[ $plan ], true );
				}
				break;
			case 'delete gold':
				wp_delete_post( $this->ids['gold'], true );
				break;
			case 'unprice gold':
				delete_post_meta( $this->ids['gold'], 'jetpack_memberships_price' );
				break;
			case 'gold in EUR':
				update_post_meta( $this->ids['gold'], 'jetpack_memberships_currency', 'EUR' );
				break;
			case 'sell a separate plan':
				delete_post_meta( $this->create_plan( 50, '1 month' ), 'jetpack_memberships_type' );
		}
		$this->assertSame( $opened ? array( $post_id ) : array(), array_keys( Jetpack_Memberships_Paywall_Rules_Posts::opened( $old, $new ) ) );
	}

	/**
	 * @dataProvider provide_changes
	 *
	 * @param array[] $old    Stored rules.
	 * @param array[] $new    Rules that replace them.
	 * @param array   $post   Post fields for create_post().
	 * @param bool    $opened Whether more people can read the post.
	 */
	#[DataProvider( 'provide_changes' )]
	public function test_opened_lists_posts_whose_audience_grows( $old, $new, $post, $opened ) {
		$post_id = $this->create_post( $post );
		$this->assertSame(
			$opened ? array( $post_id ) : array(),
			array_keys( Jetpack_Memberships_Paywall_Rules_Posts::opened( $this->rules( $old ), $this->rules( $new ) ) )
		);
	}

	/**
	 * Run the Posts screen's main query.
	 *
	 * @return int[] Post IDs.
	 */
	private function posts_screen() {
		global $wp_the_query, $wp_query;
		do_action( 'load-edit.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core hook.
		$wp_the_query = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_query     = $wp_the_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return wp_list_pluck( $wp_the_query->query( array( 'post_type' => 'post' ) ), 'ID' );
	}

	public function test_posts_screen_lists_the_posts_of_a_rule() {
		$covered  = $this->create_post( array( 'terms' => array( 'local' ) ) );
		$excluded = $this->create_post( array( 'terms' => array( 'news', 'free' ) ) );
		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, $this->rules( array( self::PAID + self::IN_NEWS + self::NOT_FREE ) ) );
		$_GET['paywall_rule'] = 'r0';

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertContains( $excluded, $this->posts_screen() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( $covered ), $this->posts_screen() );
	}

	public function test_posts_screen_lists_opened_posts_until_the_list_expires() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$opened = $this->create_post();
		$this->create_post();
		Jetpack_Memberships_Paywall_Rules_Posts::remember( 'abc', array( $opened ) );
		$_GET['paywall_opened'] = 'abc';
		$this->assertSame( array( $opened ), $this->posts_screen() );

		$_GET['paywall_opened'] = 'expired';
		$this->assertSame( array(), $this->posts_screen() );
	}
}
