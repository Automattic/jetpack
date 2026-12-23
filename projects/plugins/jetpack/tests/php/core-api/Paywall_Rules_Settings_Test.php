<?php
/**
 * Paywall rules in Newsletter settings.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Status\Cache as Status_Cache;
use PHPUnit\Framework\Attributes\DataProvider;

require_once dirname( __DIR__ ) . '/lib/Jetpack_REST_TestCase.php';
require_once dirname( __DIR__ ) . '/lib/trait-paywall-rules-fixtures.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

class Paywall_Rules_Settings_Test extends Jetpack_REST_TestCase {
	use Paywall_Rules_Fixtures;

	const FLAG   = 'jetpack_feature_flag_enabled_newsletter-paywall-rules';
	const RULE   = array(
		'name'   => 'News \ Today',
		'access' => 'subscribers',
	);
	const OPTION = 'jetpack_paywall_rules';

	/**
	 * @var bool
	 */
	private $shadow_site = false;

	public function set_up() {
		parent::set_up();
		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1.4' );
		}
		add_filter( self::FLAG, '__return_true' );
		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->set_eligible( true );
	}

	public function tear_down() {
		$this->reset_paywall_plan();
		parent::tear_down();
	}

	public function test_card_offers_only_monthly_tiers_and_preserves_them_after_downgrade() {
		$monthly = $this->create_plan();
		$this->create_plan( '1 year' );
		$script = array( 'newsletter' => array( 'setupPaymentPlansUrl' => 'plans' ) );
		Status_Cache::set( 'is_woa_site', true );
		try {
			$data = apply_filters( 'jetpack_admin_js_script_data', $script )['newsletter']['paywallRules'];
			$this->assertTrue( $data['canEdit'] );
			$this->assertSame( array( $monthly ), array_column( $data['tiers'], 'id' ) );

			$this->set_eligible( false );
			$data['canEdit'] = false;
			$this->assertSame( $data, apply_filters( 'jetpack_admin_js_script_data', $script )['newsletter']['paywallRules'] );

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
			$this->assertArrayNotHasKey( 'paywallRules', apply_filters( 'jetpack_admin_js_script_data', $script )['newsletter'] );
		} finally {
			Status_Cache::clear();
		}
	}

	public static function apis() {
		return array(
			'Simple'  => array( 'v1.4' ),
			'Jetpack' => array( 'v4' ),
		);
	}

	/**
	 * @param string     $api     Settings API.
	 * @param array|null $input   POST body or null for GET.
	 * @param int        $status  Expected HTTP status.
	 * @param string     $type    Content type.
	 * @param string     $route   Jetpack settings route.
	 * @return array Settings or serialized error.
	 */
	private function request( $api, $input = null, $status = 200, $type = 'application/json', $route = '/jetpack/v4/settings' ) {
		$method = null === $input ? 'GET' : 'POST';
		$body   = null === $input ? '' : wp_json_encode( $input, JSON_UNESCAPED_SLASHES );

		if ( 'v4' === $api ) {
			$request = new WP_REST_Request( $method, $route );
			$request->set_header( 'content-type', $type );
			$request->set_body( $body );
			if ( null !== $input && 'application/json' !== $type ) {
				$request->set_body_params( $input );
			}
			$result = $this->server->dispatch( $request );
			$this->assertSame( $status, $result->get_status(), $result->get_data()['message'] ?? '' );
			return $result->get_data();
		}

		$json                = clone WPCOM_JSON_API::init();
		$json->method        = $method;
		$json->content_type  = $type;
		$json->post_body     = $body;
		$json->token_details = array( 'blog_id' => get_current_blog_id() );
		$endpoint            = $this->settings_endpoint( $json );
		$endpoint->api       = $json;
		if ( ! $this->shadow_site ) {
			add_filter( 'is_jetpack_site', '__return_false', PHP_INT_MAX );
		}
		$result = $json->process_request( $endpoint, array( '/sites/%s/settings', get_current_blog_id() ) );
		if ( is_wp_error( $result ) ) {
			$error = WPCOM_JSON_API::serializable_error( $result );
			$this->assertSame( $status, $error['status_code'], $result->get_error_message() );
			return $error['errors'];
		}
		$this->assertSame( 200, $status );
		return $result[ 'GET' === $method ? 'settings' : 'updated' ];
	}

	private function settings_endpoint( WPCOM_JSON_API $json ): WPCOM_JSON_API_Site_Settings_V1_4_Endpoint {
		foreach ( array_column( $json->endpoints, $json->method ) as $endpoint ) {
			if ( $endpoint instanceof WPCOM_JSON_API_Site_Settings_V1_4_Endpoint ) {
				return clone $endpoint;
			}
		}
		$this->fail( 'The v1.4 settings endpoint was not registered.' );
	}

	private function payload( $rules, $revision = null ) {
		return array(
			self::OPTION => array(
				'revision' => $revision ?? Jetpack_Memberships_Paywall_Rules::revision(),
				'rules'    => $rules,
			),
		);
	}

	/**
	 * @dataProvider apis
	 */
	#[DataProvider( 'apis' )]
	public function test_unreadable_rules_leave_other_settings_available( $api ) {
		add_filter( 'pre_option_' . self::OPTION, static fn() => new WP_Error( 'paywall_rules_unavailable' ) );
		$settings = $this->request( $api );
		$this->assertArrayNotHasKey( self::OPTION, $settings );
		$this->assertArrayHasKey( 'jetpack_subscribe_overlay_enabled', $settings );
	}

	public function test_settings_use_one_revision_during_an_overlapping_save() {
		$rules = $this->conflicting_rules();
		$reads = array( $rules, array(), array( self::RULE ) );
		add_filter(
			'pre_option_' . self::OPTION,
			static function () use ( &$reads ) {
				return array_shift( $reads ) ?? array();
			},
			1
		);

		$state = $this->request( 'v4' )[ self::OPTION ];
		$this->assertSame( $rules, $state['rules'] );
		$this->assertSame( md5( maybe_serialize( $rules ) ), $state['revision'] );
		$this->assertSame( array( array( 0, 1 ) ), $state['conflicts'] );
	}

	/**
	 * @dataProvider apis
	 */
	#[DataProvider( 'apis' )]
	public function test_read_save_and_reject_stale_revision( $api ) {
		$first = $this->request( $api )[ self::OPTION ];
		$this->assertSame( array(), $first['rules'] );
		$this->assertSame( array(), $first['conflicts'] );
		$input = $this->payload( array( self::RULE, self::RULE ), $first['revision'] );
		$saved = $this->request( $api, $input )[ self::OPTION ];
		$this->assertNotSame( $first['revision'], $saved['revision'] );
		$this->assertSame( self::RULE['name'], $saved['rules'][0]['name'] );
		$this->assertSame( $saved, $this->request( $api )[ self::OPTION ] );

		$this->assertSame( $saved, $this->request( $api, $this->payload( $saved['rules'] ) )[ self::OPTION ] );
		$edited            = array_reverse( $saved['rules'] );
		$edited[0]['name'] = 'Renamed';
		$this->assertSame( $edited, $this->request( $api, $this->payload( $edited ) )[ self::OPTION ]['rules'] );
		wp_cache_set( self::OPTION, maybe_serialize( $first['rules'] ), 'options' );
		$error = $this->request( $api, $input, 409 );
		$this->assertSame( 'paywall_rules_changed', $error['code'] ?? $error['error'] );
		$this->assertSame( $edited, $this->request( $api )[ self::OPTION ]['rules'] );
	}

	/**
	 * @dataProvider apis
	 */
	#[DataProvider( 'apis' )]
	public function test_downgrade_allows_only_removal( $api ) {
		$saved = $this->request( $api, $this->payload( array( self::RULE, self::RULE ) ) )[ self::OPTION ];
		$this->set_eligible( false );
		$this->assertSame( $saved, $this->request( $api )[ self::OPTION ] );
		$rules             = $saved['rules'];
		$edited            = $rules;
		$edited[0]['name'] = 'Edited';
		foreach ( array( array_merge( $rules, array( self::RULE ) ), $edited, array_reverse( $rules ) ) as $change ) {
			$error = $this->request( $api, $this->payload( $change ), 403 );
			$this->assertSame( 'paywall_rules_plan_required', $error['code'] ?? $error['error'] );
			$this->assertSame( $rules, Jetpack_Memberships_Paywall_Rules::get() );
		}
		$kept = array( $rules[1] );
		$this->assertSame( $kept, $this->request( $api, $this->payload( $kept ) )[ self::OPTION ]['rules'] );
		$this->assertSame( array(), $this->request( $api, $this->payload( array() ) )[ self::OPTION ]['rules'] );
	}

	/**
	 * @dataProvider apis
	 */
	#[DataProvider( 'apis' )]
	public function test_invalid_or_mixed_update_changes_nothing( $api ) {
		$saved              = $this->request( $api, $this->payload( array( self::RULE ) ) )[ self::OPTION ];
		$clear              = $this->payload( array() );
		$rule               = self::RULE;
		$rule['categories'] = array(
			'mode'  => 'include',
			'terms' => (object) array( self::factory()->category->create() ),
		);
		$ordinary           = 'jetpack_subscribe_overlay_enabled';
		update_option( $ordinary, 0 );
		$invalid = array(
			$clear + array( $ordinary => true ),
			$clear + array( 'unsupported' => true ),
			array( self::OPTION => null ),
			array( self::OPTION => array( 'rules' => array() ) ),
			array( self::OPTION => array( 'revision' => $saved['revision'] ) ),
			array( self::OPTION => $clear[ self::OPTION ] + array( 'extra' => 1 ) ),
			$this->payload( array(), 1 ),
			$this->payload( (object) array() ),
			$this->payload( array( $rule ) ),
		);
		foreach ( $invalid as $input ) {
			$error = $this->request( $api, $input, 400 );
			$this->assertSame( 'invalid_paywall_rules_request', $error['code'] ?? $error['error'] );
		}
		$this->request( $api, $clear, 400, 'application/x-www-form-urlencoded' );
		$this->assertSame( 0, (int) get_option( $ordinary ) );
		$this->assertSame( $saved, $this->request( $api )[ self::OPTION ] );
	}

	/**
	 * @dataProvider apis
	 */
	#[DataProvider( 'apis' )]
	public function test_flag_off_leaves_other_newsletter_settings_available( $api ) {
		add_filter( self::FLAG, '__return_false', PHP_INT_MAX );
		$this->assertArrayNotHasKey( self::OPTION, $this->request( $api ) );
		$error = $this->request( $api, $this->payload( array( self::RULE ) ), 404 );
		$this->assertSame( 'paywall_rules_disabled', $error['code'] ?? $error['error'] );
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
		$this->request( $api, array( 'jetpack_subscribe_overlay_enabled' => true ) );
		$this->assertTrue( (bool) $this->request( $api )['jetpack_subscribe_overlay_enabled'] );
	}

	/**
	 * @dataProvider apis
	 */
	#[DataProvider( 'apis' )]
	public function test_editor_with_module_access_cannot_manage_rules( $api ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return 'jetpack_configure_modules' === $cap ? array( 'edit_posts' ) : $caps;
			},
			PHP_INT_MAX,
			2
		);
		$this->assertTrue( current_user_can( 'jetpack_configure_modules' ) );
		$this->assertFalse( current_user_can( 'manage_options' ) );
		if ( 'v4' === $api ) {
			$this->assertArrayNotHasKey( self::OPTION, $this->request( $api ) );
		} else {
			$this->assertSame( 'Forbidden', $this->request( $api, null, 403 )['error'] );
		}
		$this->request( $api, $this->payload( array( self::RULE ) ), 403 );
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_shadow_settings_cannot_read_or_write_rules() {
		$this->shadow_site = true;
		add_filter( 'is_jetpack_site', '__return_true', PHP_INT_MAX );
		$this->assertArrayNotHasKey( self::OPTION, $this->request( 'v1.4' ) );
		$this->request( 'v1.4', $this->payload( array( self::RULE ) ), 404 );
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_only_post_can_save_rules_on_the_settings_collection() {
		foreach ( array( 'PUT', 'PATCH' ) as $method ) {
			$request = new WP_REST_Request( $method, '/jetpack/v4/settings' );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $this->payload( array( self::RULE ) ), JSON_UNESCAPED_SLASHES ) );
			$response = $this->server->dispatch( $request );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'invalid_paywall_rules_request', $response->get_data()['code'] );
		}
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	public function test_module_routes_cannot_write_rules() {
		foreach ( array( '/jetpack/v4/settings/subscriptions', '/jetpack/v4/module/subscriptions' ) as $route ) {
			$this->request( 'v4', $this->payload( array( self::RULE ) ), 400, 'application/json', $route );
		}
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	private function conflicting_rules() {
		self::factory()->post->create();
		$rules = array();
		foreach ( array( 'USD', 'EUR' ) as $currency ) {
			$rules[] = array(
				'name'    => $currency,
				'access'  => 'paid_subscribers',
				'tier_id' => $this->create_plan( '1 month', $currency ),
			);
		}
		return $rules;
	}

	/**
	 * @dataProvider apis
	 */
	#[DataProvider( 'apis' )]
	public function test_conflict_returns_both_rule_indexes( $api ) {
		$error = $this->request( $api, $this->payload( $this->conflicting_rules() ), 400 );
		$this->assertSame( 'paywall_rules_currency_conflict', $error['code'] ?? $error['error'] );
		$this->assertSame( array( 0, 1 ), $error['data']['rules'] );
		$this->assertSame( array(), Jetpack_Memberships_Paywall_Rules::get() );
	}

	/**
	 * @dataProvider apis
	 */
	#[DataProvider( 'apis' )]
	public function test_change_that_opens_posts_needs_confirmation( $api ) {
		$saved  = $this->request( $api, $this->payload( array( self::RULE ) ) )[ self::OPTION ]['rules'];
		$opened = self::factory()->post->create();
		$this->set_eligible( false );

		$removal = $this->payload( array() );
		$error   = $this->request( $api, $removal, 428 );
		$this->assertSame( 'paywall_rules_confirm', $error['code'] ?? $error['error'] );
		$this->assertSame( 1, $error['data']['count'] );
		$this->assertSame( $saved, Jetpack_Memberships_Paywall_Rules::get() );

		// Another post joins before the administrator confirms.
		$late                               = self::factory()->post->create();
		$removal[ self::OPTION ]['confirm'] = $error['data']['confirm'];
		$error                              = $this->request( $api, $removal, 428 );
		$this->assertSame( 2, $error['data']['count'] );
		$list = get_transient( Jetpack_Memberships_Paywall_Rules_Posts::TRANSIENT_PREFIX . $error['data']['confirm'] );
		$this->assertSame( array( $late, $opened ), $list['ids'] );

		$removal[ self::OPTION ]['confirm'] = $error['data']['confirm'];
		$this->assertSame( array(), $this->request( $api, $removal )[ self::OPTION ]['rules'] );
	}
}
