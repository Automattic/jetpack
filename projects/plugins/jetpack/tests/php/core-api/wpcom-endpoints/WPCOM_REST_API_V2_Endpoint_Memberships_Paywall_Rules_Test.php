<?php
/**
 * Tests for the /wpcom/v2/memberships/paywall-rules endpoint.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Current_Plan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once dirname( __DIR__, 2 ) . '/lib/Jetpack_REST_TestCase.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

/**
 * @covers \WPCOM_REST_API_V2_Endpoint_Memberships_Paywall_Rules
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Memberships_Paywall_Rules::class )]
class WPCOM_REST_API_V2_Endpoint_Memberships_Paywall_Rules_Test extends Jetpack_REST_TestCase {

	const ROUTE       = '/wpcom/v2/memberships/paywall-rules';
	const PLAN_FILTER = 'pre_option_' . Current_Plan::PLAN_OPTION;
	const FLAG_FILTER = 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG;

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static $admin_id;

	/**
	 * Editor user ID.
	 *
	 * @var int
	 */
	private static $editor_id;

	/**
	 * Create fixture users.
	 *
	 * @param WP_UnitTest_Factory $factory Fixture factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_id  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$editor_id = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function set_up() {
		add_filter( self::FLAG_FILTER, '__return_true' );
		parent::set_up();
	}

	public function tear_down() {
		remove_all_filters( self::FLAG_FILTER );
		delete_option( Jetpack_Memberships_Paywall_Rules::OPTION );
		remove_all_filters( self::PLAN_FILTER, 20 );
		remove_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		self::set_plan_cache( null );
		parent::tear_down();
	}

	/**
	 * Pin the site's plan features.
	 *
	 * @param bool $eligible Whether the plan includes paywall rules.
	 */
	private static function set_eligible( $eligible ) {
		add_filter(
			self::PLAN_FILTER,
			static function () use ( $eligible ) {
				return array(
					'product_slug' => 'business-bundle',
					'features'     => array( 'active' => $eligible ? array( Jetpack_Memberships_Paywall_Rules::PLAN_FEATURE ) : array() ),
				);
			},
			20
		);
		self::set_plan_cache( null );
	}

	/**
	 * Reset Current_Plan's per-request cache.
	 *
	 * @param array|null $value Value.
	 */
	private static function set_plan_cache( $value ) {
		$property = ( new \ReflectionClass( Current_Plan::class ) )->getProperty( 'active_plan_cache' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, $value );
	}

	/**
	 * Send a PUT with these rules.
	 *
	 * @param array $rules Rules.
	 * @return WP_REST_Response
	 */
	private function put( $rules ) {
		$request = new WP_REST_Request( 'PUT', self::ROUTE );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'rules' => $rules ), JSON_UNESCAPED_SLASHES ) );
		return $this->server->dispatch( $request );
	}

	public static function provide_denied_writes() {
		return array(
			'editor on an eligible plan'          => array( 'editor', true, 403 ),
			'administrator on an ineligible plan' => array( 'admin', false, 403 ),
		);
	}

	/**
	 * @dataProvider provide_denied_writes
	 *
	 * @param string $role     Role.
	 * @param bool   $eligible Plan eligibility.
	 * @param int    $status   Expected status.
	 */
	#[DataProvider( 'provide_denied_writes' )]
	public function test_write_is_denied( $role, $eligible, $status ) {
		wp_set_current_user( 'admin' === $role ? self::$admin_id : self::$editor_id );
		self::set_eligible( $eligible );

		$this->assertSame( $status, $this->put( array( array( 'access' => 'subscribers' ) ) )->get_status() );
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_route_is_missing_while_the_flag_is_off() {
		global $wp_rest_server;
		remove_all_filters( self::FLAG_FILTER );
		$wp_rest_server = new JPTest_Spy_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
		wp_set_current_user( self::$admin_id );

		$this->assertSame( 404, $this->server->dispatch( new WP_REST_Request( 'GET', self::ROUTE ) )->get_status() );
	}

	public function test_admin_reads_rules_left_after_a_downgrade() {
		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, array( array( 'id' => 'kept' ) ) );
		wp_set_current_user( self::$admin_id );
		self::set_eligible( false );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', self::ROUTE ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'kept', $response->get_data()[0]['id'] );
	}

	public function test_eligible_admin_saves_normalized_rules() {
		wp_set_current_user( self::$admin_id );
		self::set_eligible( true );
		$category = self::factory()->category->create();

		$response = $this->put(
			array(
				array(
					'categories' => array(
						'mode'  => 'include',
						'terms' => array( (string) $category ),
					),
					'access'     => 'subscribers',
				),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$rule = Jetpack_Memberships_Paywall_Rules::get()[0];
		$this->assertTrue( wp_is_uuid( $rule['id'], 4 ) );
		$this->assertSame(
			array(
				'post_type'  => 'post',
				'categories' => array(
					'mode'  => 'include',
					'terms' => array( $category ),
				),
				'tags'       => null,
				'access'     => 'subscribers',
				'tier_id'    => 0,
			),
			array_diff_key( $rule, array( 'id' => true ) )
		);
	}

	public static function provide_invalid_rules() {
		return array(
			'unknown access'    => array( array( 'access' => 'paid' ) ),
			'everybody'         => array( array( 'access' => 'everybody' ) ),
			'pages'             => array(
				array(
					'access'    => 'subscribers',
					'post_type' => 'page',
				),
			),
			'unknown term'      => array(
				array(
					'access' => 'subscribers',
					'tags'   => array(
						'mode'  => 'include',
						'terms' => array( 999999 ),
					),
				),
			),
			'negative term ID'  => array(
				array(
					'access'     => 'subscribers',
					'categories' => array(
						'mode'  => 'include',
						'terms' => array( -1 ),
					),
				),
			),
			'empty term list'   => array(
				array(
					'access' => 'subscribers',
					'tags'   => array(
						'mode'  => 'exclude',
						'terms' => array(),
					),
				),
			),
			'unknown mode'      => array(
				array(
					'access' => 'subscribers',
					'tags'   => array(
						'mode'  => 'only',
						'terms' => array( 1 ),
					),
				),
			),
			'unknown tier'      => array(
				array(
					'access'  => 'paid_subscribers',
					'tier_id' => 999999,
				),
			),
			'tier without paid' => array(
				array(
					'access'  => 'subscribers',
					'tier_id' => 1,
				),
			),
		);
	}

	/**
	 * @dataProvider provide_invalid_rules
	 *
	 * @param array $rule Invalid rule.
	 */
	#[DataProvider( 'provide_invalid_rules' )]
	public function test_invalid_rule_is_rejected( $rule ) {
		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		wp_set_current_user( self::$admin_id );
		self::set_eligible( true );

		$response = $this->put( array( $rule ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_paywall_rule', $response->get_data()['code'] );
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_rules_that_are_not_a_list_keep_stored_rules() {
		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, array( array( 'id' => 'kept' ) ) );
		wp_set_current_user( self::$admin_id );
		self::set_eligible( true );
		$request = new WP_REST_Request( 'PUT', self::ROUTE );
		$request->set_body_params( array( 'rules' => '' ) );

		$this->assertSame( 400, $this->server->dispatch( $request )->get_status() );
		$this->assertSame( 'kept', Jetpack_Memberships_Paywall_Rules::get()[0]['id'] );
	}

	public static function provide_tier_intervals() {
		return array(
			'monthly plan' => array( '1 month', 200 ),
			'yearly plan'  => array( '1 year', 400 ),
		);
	}

	/**
	 * @dataProvider provide_tier_intervals
	 *
	 * @param string $interval Plan interval.
	 * @param int    $status   Expected response status.
	 */
	#[DataProvider( 'provide_tier_intervals' )]
	public function test_tier_must_be_a_monthly_plan( $interval, $status ) {
		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		wp_set_current_user( self::$admin_id );
		self::set_eligible( true );
		$tier_id = self::factory()->post->create( array( 'post_type' => Jetpack_Memberships::$post_type_plan ) );
		update_post_meta( $tier_id, 'jetpack_memberships_type', Jetpack_Memberships::$type_tier );
		update_post_meta( $tier_id, 'jetpack_memberships_interval', $interval );

		$response = $this->put(
			array(
				array(
					'access'  => 'paid_subscribers',
					'tier_id' => $tier_id,
				),
			)
		);

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( 200 === $status ? array( $tier_id ) : array(), array_column( Jetpack_Memberships_Paywall_Rules::get(), 'tier_id' ) );
	}
}
