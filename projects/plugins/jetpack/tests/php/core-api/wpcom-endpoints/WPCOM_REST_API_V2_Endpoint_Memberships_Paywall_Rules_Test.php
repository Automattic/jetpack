<?php
/**
 * Tests for the /wpcom/v2/memberships/paywall-rules endpoint.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once dirname( __DIR__, 2 ) . '/lib/Jetpack_REST_TestCase.php';
require_once dirname( __DIR__, 2 ) . '/lib/trait-paywall-rules-fixtures.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

/**
 * @covers \WPCOM_REST_API_V2_Endpoint_Memberships_Paywall_Rules
 * @covers \Jetpack_Memberships_Paywall_Rules
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Memberships_Paywall_Rules::class )]
#[CoversClass( Jetpack_Memberships_Paywall_Rules::class )]
class WPCOM_REST_API_V2_Endpoint_Memberships_Paywall_Rules_Test extends Jetpack_REST_TestCase {
	use Paywall_Rules_Fixtures;

	const ROUTE       = '/wpcom/v2/memberships/paywall-rules';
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
		remove_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		$this->reset_paywall_plan();
		parent::tear_down();
	}

	/**
	 * Send a PUT with these rules, naming the ones that have no name.
	 *
	 * @param mixed       $rules    Rules.
	 * @param string|null $revision Revision being replaced, or null for the current one.
	 * @param string      $confirm  Confirmation value.
	 * @return WP_REST_Response
	 */
	private function put( $rules, $revision = null, $confirm = '' ) {
		if ( is_array( $rules ) ) {
			foreach ( $rules as $index => $rule ) {
				$rules[ $index ] = $rule + array( 'name' => 'Rule ' . $index );
			}
		}
		$request = new WP_REST_Request( 'PUT', self::ROUTE );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'revision' => $revision ?? Jetpack_Memberships_Paywall_Rules::revision(),
					'rules'    => $rules,
					'confirm'  => $confirm,
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		return $this->server->dispatch( $request );
	}

	/**
	 * Act as an administrator of a connected site.
	 *
	 * @param bool $eligible Whether the plan includes paywall rules.
	 */
	private function act_as_admin( $eligible = true ) {
		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		wp_set_current_user( self::$admin_id );
		$this->set_eligible( $eligible );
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
		$this->set_eligible( $eligible );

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
		$this->set_eligible( false );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', self::ROUTE ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'kept', $response->get_data()['rules'][0]['id'] );
	}

	public function test_downgraded_admin_can_only_remove_rules() {
		$this->act_as_admin();
		$rules = $this->put( array( array( 'access' => 'subscribers' ), array( 'access' => 'subscribers' ) ) )->get_data()['rules'];
		$this->set_eligible( false );

		$this->assertSame( 403, $this->put( array( array( 'name' => 'Renamed' ) + $rules[0], $rules[1] ) )->get_status() );
		$this->assertSame( 403, $this->put( array_reverse( $rules ) )->get_status() );
		$this->assertSame( $rules, Jetpack_Memberships_Paywall_Rules::get() );

		$this->assertSame( 200, $this->put( array( $rules[1] ) )->get_status() );
		$this->assertSame( array( $rules[1] ), Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_stale_save_is_rejected() {
		$this->act_as_admin();
		$first = $this->put( array( array( 'access' => 'subscribers' ) ) )->get_data();
		$this->assertSame( 200, $this->put( array(), $first['revision'] )->get_status() );

		wp_cache_set( Jetpack_Memberships_Paywall_Rules::OPTION, maybe_serialize( $first['rules'] ), 'options' );
		$response = $this->put( $first['rules'], $first['revision'] );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	public static function failed_reads() {
		return array(
			'revision check'             => array( 1, 503, false ),
			'revision check before save' => array( 2, 503, false ),
			'update_option'              => array( 3, 500, false ),
			'write verification'         => array( 4, 503, true ),
		);
	}

	/**
	 * @dataProvider failed_reads
	 */
	#[DataProvider( 'failed_reads' )]
	public function test_failed_read_during_save( $fail_at, $status, $committed ) {
		$this->act_as_admin();
		$before = $this->put( array( array( 'access' => 'subscribers' ) ) )->get_data();
		$cancel = static function ( $sql ) use ( &$fail_at ) {
			if ( str_starts_with( $sql, 'SELECT option_value' ) && str_contains( $sql, Jetpack_Memberships_Paywall_Rules::OPTION ) && 0 === --$fail_at ) {
				return '';
			}
			return $sql;
		};
		$using  = (bool) wp_using_ext_object_cache( true );
		add_filter( 'query', $cancel );
		try {
			$this->assertSame( $status, $this->put( array(), $before['revision'] )->get_status() );
		} finally {
			remove_filter( 'query', $cancel );
			wp_using_ext_object_cache( $using );
		}
		$this->assertSame( $committed ? array() : $before['rules'], Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_failed_read_is_not_an_empty_rule_list() {
		global $wpdb;
		$this->act_as_admin();
		$fail     = static fn( $sql ) => str_starts_with( $sql, 'SELECT option_value' ) && str_contains( $sql, Jetpack_Memberships_Paywall_Rules::OPTION ) ? 'SELECT invalid_column' : $sql;
		$using    = (bool) wp_using_ext_object_cache( true );
		$suppress = $wpdb->suppress_errors();
		try {
			$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
			add_filter( 'query', $fail );
			$response = $this->server->dispatch( new WP_REST_Request( 'GET', self::ROUTE ) );
			$this->assertSame( 503, $response->get_status() );
			$this->assertSame( 'paywall_rules_unavailable', $response->get_data()['code'] );
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppress );
			wp_using_ext_object_cache( $using );
		}
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_failed_write_is_reported() {
		$this->act_as_admin();
		$keep_old = static function ( $value, $old ) {
			return $old;
		};
		add_filter( 'pre_update_option_' . Jetpack_Memberships_Paywall_Rules::OPTION, $keep_old, 10, 2 );

		$response = $this->put( array( array( 'access' => 'subscribers' ) ) );
		remove_filter( 'pre_update_option_' . Jetpack_Memberships_Paywall_Rules::OPTION, $keep_old );

		$this->assertSame( 500, $response->get_status() );
	}

	public function test_unchanged_rule_stays_after_its_plan_is_gone() {
		$this->act_as_admin();
		$plan_id = $this->create_plan();
		$rules   = $this->put(
			array(
				array(
					'access'  => 'paid_subscribers',
					'tier_id' => $plan_id,
				),
			)
		)->get_data()['rules'];
		wp_delete_post( $plan_id, true );

		$this->assertSame( 200, $this->put( array( $rules[0], array( 'access' => 'subscribers' ) ) )->get_status() );
		$this->assertSame( 400, $this->put( array( array( 'name' => 'Renamed' ) + $rules[0] ) )->get_status() );
	}

	public function test_rules_in_different_currencies_cannot_cover_the_same_post() {
		$this->act_as_admin();
		$category = self::factory()->category->create();
		$tag      = self::factory()->tag->create();
		$post_id  = self::factory()->post->create( array( 'post_category' => array( $category ) ) );
		$rules    = array(
			array(
				'name'       => 'Dollars',
				'categories' => array(
					'mode'  => 'include',
					'terms' => array( $category ),
				),
				'access'     => 'paid_subscribers',
				'tier_id'    => $this->create_plan(),
			),
			array(
				'name'    => 'Euros',
				'tags'    => array(
					'mode'  => 'include',
					'terms' => array( $tag ),
				),
				'access'  => 'paid_subscribers',
				'tier_id' => $this->create_plan( '1 month', 'EUR' ),
			),
		);
		$saved    = $this->put( $rules );
		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( array(), $saved->get_data()['conflicts'] );

		wp_set_object_terms( $post_id, array( $tag ), 'post_tag' );
		$stored = $this->server->dispatch( new WP_REST_Request( 'GET', self::ROUTE ) )->get_data();
		$this->assertSame( array( array( 0, 1 ) ), $stored['conflicts'] );

		$renamed = array( array( 'name' => 'US dollars' ) + $stored['rules'][0], $stored['rules'][1], array( 'access' => 'subscribers' ) );
		$this->assertSame( 200, $this->put( $renamed )->get_status() );

		$response = $this->put( $rules );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'paywall_rules_currency_conflict', $response->get_data()['code'] );
		$this->assertSame( array( 0, 1 ), $response->get_data()['data']['rules'] );
		$this->assertCount( 3, Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_eligible_admin_saves_normalized_rules() {
		wp_set_current_user( self::$admin_id );
		$this->set_eligible( true );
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
				'name'       => 'Rule 0',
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
			'blank name'        => array(
				array(
					'name'   => ' ',
					'access' => 'subscribers',
				),
			),
			'name too long'     => array(
				array(
					'name'   => str_repeat( 'é', 201 ),
					'access' => 'subscribers',
				),
			),
			'paid, no plans'    => array( array( 'access' => 'paid_subscribers' ) ),
			'unknown access'    => array( array( 'access' => 'paid' ) ),
			'everybody'         => array( array( 'access' => 'everybody' ) ),
			'fractional tier'   => array(
				array(
					'access'  => 'subscribers',
					'tier_id' => 0.5,
				),
			),
			'tier rounds to 0'  => array(
				array(
					'access'  => 'subscribers',
					'tier_id' => '1e-400',
				),
			),
			'empty filter'      => array(
				array(
					'access'     => 'subscribers',
					'categories' => (object) array(),
				),
			),
			'false filter'      => array(
				array(
					'access' => 'subscribers',
					'tags'   => false,
				),
			),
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
		$this->act_as_admin();

		$response = $this->put( array( $rule ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_paywall_rule', $response->get_data()['code'] );
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	public static function provide_invalid_terms() {
		return array(
			'fractional ID'   => array( 'categories', static fn( $id ) => array( $id . '.00000000000000001' ) ),
			'ID with a NUL'   => array( 'tags', static fn( $id ) => array( $id . "\0" ) ),
			'category object' => array( 'categories', static fn( $id ) => (object) array( $id ) ),
			'tag object'      => array( 'tags', static fn( $id ) => (object) array( $id ) ),
		);
	}

	/**
	 * @dataProvider provide_invalid_terms
	 *
	 * @param string   $key   Rule filter.
	 * @param callable $terms Make invalid terms from an existing term ID.
	 */
	#[DataProvider( 'provide_invalid_terms' )]
	public function test_invalid_terms_cannot_select_an_existing_term( $key, $terms ) {
		$this->act_as_admin();
		$stored = $this->put( array( array( 'access' => 'subscribers' ) ) )->get_data();
		$id     = 'categories' === $key ? self::factory()->category->create() : self::factory()->tag->create();
		$rule   = array(
			'access' => 'subscribers',
			$key     => array(
				'mode'  => 'include',
				'terms' => $terms( $id ),
			),
		);

		$this->assertSame( 400, $this->put( array( $rule ) )->get_status() );
		$this->assertSame( $stored['rules'], Jetpack_Memberships_Paywall_Rules::get() );
		$this->assertSame( $stored['revision'], Jetpack_Memberships_Paywall_Rules::revision() );
	}

	public static function provide_invalid_rule_lists() {
		$rule = array(
			'name'   => 'Replacement',
			'access' => 'subscribers',
		);
		return array(
			'empty string' => array( '' ),
			'empty object' => array( (object) array() ),
			'named key'    => array( (object) array( 'r1' => $rule ) ),
			'numeric key'  => array( (object) array( $rule ) ),
		);
	}

	/**
	 * @dataProvider provide_invalid_rule_lists
	 *
	 * @param mixed $rules Invalid rules value.
	 */
	#[DataProvider( 'provide_invalid_rule_lists' )]
	public function test_rules_that_are_not_a_list_keep_stored_rules( $rules ) {
		$this->act_as_admin();
		$stored = $this->put( array( array( 'access' => 'subscribers' ) ) )->get_data();

		$this->assertSame( 400, $this->put( $rules, $stored['revision'] )->get_status() );
		$this->assertSame( $stored['rules'], Jetpack_Memberships_Paywall_Rules::get() );
		$this->assertSame( $stored['revision'], Jetpack_Memberships_Paywall_Rules::revision() );
	}

	public function test_internal_request_can_save_a_rule_list() {
		$this->act_as_admin();
		$request = new WP_REST_Request( 'PUT', self::ROUTE );
		$request->set_body_params(
			array(
				'revision' => Jetpack_Memberships_Paywall_Rules::revision(),
				'rules'    => array(
					array(
						'name'   => 'News',
						'access' => 'subscribers',
					),
				),
			)
		);

		$this->assertSame( 200, $this->server->dispatch( $request )->get_status() );
		$this->assertSame( 'News', Jetpack_Memberships_Paywall_Rules::get()[0]['name'] );
	}

	public static function provide_paid_rules() {
		return array(
			'monthly plan as the tier'     => array( '1 month', true, 200 ),
			'yearly plan as the tier'      => array( '1 year', true, 400 ),
			'any plan, only a yearly plan' => array( '1 year', false, 200 ),
		);
	}

	/**
	 * @dataProvider provide_paid_rules
	 *
	 * @param string $interval Plan interval.
	 * @param bool   $named    Whether the rule names the plan.
	 * @param int    $status   Expected response status.
	 */
	#[DataProvider( 'provide_paid_rules' )]
	public function test_paid_rule_needs_a_matching_plan( $interval, $named, $status ) {
		$this->act_as_admin();
		$plan_id = $this->create_plan( $interval );

		$response = $this->put(
			array(
				array(
					'access'  => 'paid_subscribers',
					'tier_id' => $named ? (string) $plan_id : 0,
				),
			)
		);

		$this->assertSame( $status, $response->get_status() );
		$this->assertCount( 200 === $status ? 1 : 0, Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_confirmation_covers_only_the_change_that_was_reviewed() {
		$this->act_as_admin();
		$this->create_plan();
		$paid = array( array( 'access' => 'paid_subscribers' ) );
		$this->assertSame( 200, $this->put( $paid )->get_status() );
		self::factory()->post->create();

		// The new rule has no ID yet, so every request gives it another one.
		$subscribers = array( array( 'access' => 'subscribers' ) );
		$error       = $this->put( $subscribers );
		$this->assertSame( 428, $error->get_status() );
		$confirm = $error->get_data()['data']['confirm'];

		$this->assertSame( 428, $this->put( array(), null, $confirm )->get_status() );
		$this->assertSame( 200, $this->put( $subscribers, null, $confirm )->get_status() );
	}

	public function test_confirmation_is_asked_again_when_the_audience_changes() {
		$this->act_as_admin();
		$this->create_plan();
		$category = self::factory()->category->create();
		$post_id  = self::factory()->post->create( array( 'post_category' => array( $category ) ) );
		$fallback = array(
			'access'     => 'subscribers',
			'categories' => array(
				'mode'  => 'include',
				'terms' => array( $category ),
			),
		);
		$rules    = $this->put( array( array( 'access' => 'paid_subscribers' ), $fallback ) )->get_data()['rules'];
		$keep     = array( $rules[1] );
		$confirm  = $this->put( $keep )->get_data()['data']['confirm'];

		// The post leaves the other rule, so the same removal now makes it public.
		wp_set_object_terms( $post_id, array(), 'category' );
		$this->assertSame( 428, $this->put( $keep, null, $confirm )->get_status() );
	}

	public function test_failed_post_lookup_does_not_save() {
		global $wpdb;
		$this->act_as_admin();
		$rules  = $this->put( array( array( 'access' => 'subscribers' ) ) )->get_data()['rules'];
		$break  = static fn( $sql ) => str_contains( $sql, "post_status = 'future'" ) ? 'SELECT broken' : $sql;
		$errors = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		try {
			$this->assertSame( 503, $this->put( array() )->get_status() );
		} finally {
			remove_filter( 'query', $break );
			$wpdb->suppress_errors( $errors );
		}
		$this->assertSame( $rules, Jetpack_Memberships_Paywall_Rules::get() );
	}
}
