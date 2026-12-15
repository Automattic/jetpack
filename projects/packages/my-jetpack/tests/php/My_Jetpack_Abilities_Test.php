<?php
/**
 * Tests for the My Jetpack abilities.
 *
 * @package automattic/jetpack-my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Connection\Abilities\Connection_Abilities;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\My_Jetpack\Abilities\My_Jetpack_Abilities;
use Automattic\Jetpack\Status\Cache as Status_Cache;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;
use WP_Error;

require_once __DIR__ . '/class-fixture-active-free-backup.php';
require_once __DIR__ . '/class-fixture-owned-inactive-boost.php';
require_once __DIR__ . '/class-fixture-unowned-search.php';

/**
 * Unit tests for My_Jetpack_Abilities.
 *
 * @covers \Automattic\Jetpack\My_Jetpack\Abilities\My_Jetpack_Abilities
 */
#[CoversClass( My_Jetpack_Abilities::class )]
class My_Jetpack_Abilities_Test extends TestCase {

	const SLUG = 'jetpack-my-jetpack/list-products';

	/**
	 * Setting up the test.
	 */
	public function setUp(): void {
		parent::setUp();
		add_filter( 'my_jetpack_products_classes', array( $this, 'use_fixture_products' ) );
		Wpcom_Products::reset_purchases_cache();
		Product::reset_site_features_cache();
		Status_Cache::clear();
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		parent::tearDown();
		Fixture_Active_Free_Backup::$status    = Products::STATUS_ACTIVE;
		Fixture_Owned_Inactive_Boost::$expired = false;
		remove_all_filters( 'jetpack_my_jetpack_should_initialize' );
		remove_all_filters( 'my_jetpack_products_classes' );
		remove_all_filters( 'jetpack_offline_mode' );
		remove_all_filters( 'pre_http_request' );
		remove_action( 'wp_abilities_api_categories_init', array( My_Jetpack_Abilities::class, 'register_category' ) );
		remove_action( 'wp_abilities_api_init', array( My_Jetpack_Abilities::class, 'register_abilities' ) );
		Wpcom_Products::reset_purchases_cache();
		Product::reset_site_features_cache();
		Status_Cache::clear();
		wp_set_current_user( 0 );
		WorDBless_Users::init()->clear_all_users();
		WorDBless_Options::init()->clear_options();
		( new Connection_Manager() )->reset_connection_status();
		Constants::clear_single_constant( 'JETPACK__WPCOM_JSON_API_BASE' );
	}

	/**
	 * Replace the product registry with three fixtures, out of slug order.
	 *
	 * @return array
	 */
	public function use_fixture_products() {
		return array(
			'search' => Fixture_Unowned_Search::class,
			'backup' => Fixture_Active_Free_Backup::class,
			'boost'  => Fixture_Owned_Inactive_Boost::class,
		);
	}

	/**
	 * Slugs list-products returns for an input.
	 *
	 * @param array $input Ability input.
	 * @return string[]
	 */
	private function listed_slugs( $input = array() ) {
		return array_column( My_Jetpack_Abilities::list_products( $input )['products'], 'slug' );
	}

	/**
	 * Create a user with a role and log them in.
	 *
	 * @param string $role Role name.
	 */
	private function log_in_as( $role ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'abilities_' . $role,
				'user_pass'  => 'pw',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );
	}

	public function test_registers_only_list_products_in_the_shared_jetpack_category() {
		$this->assertSame( 'jetpack', My_Jetpack_Abilities::get_category_slug() );
		$this->assertSame( Connection_Abilities::get_category_definition(), My_Jetpack_Abilities::get_category_definition() );
		$this->assertSame( array( self::SLUG ), array_keys( My_Jetpack_Abilities::get_abilities() ) );
	}

	public function test_spec_is_a_public_read_only_tool() {
		$spec = My_Jetpack_Abilities::get_abilities()[ self::SLUG ];

		$this->assertArrayNotHasKey( 'category', $spec );
		$this->assertSame(
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
			$spec['meta']['annotations']
		);
		$this->assertTrue( $spec['meta']['public'] );
		$this->assertTrue( $spec['meta']['show_in_rest'] );
		$this->assertSame(
			array(
				'public' => true,
				'type'   => 'tool',
			),
			$spec['meta']['mcp']
		);
		$this->assertFalse( $spec['input_schema']['additionalProperties'] );
	}

	public function test_init_hooks_registration_by_default() {
		My_Jetpack_Abilities::init();

		$this->assertNotFalse( has_action( 'wp_abilities_api_categories_init', array( My_Jetpack_Abilities::class, 'register_category' ) ) );
		$this->assertNotFalse( has_action( 'wp_abilities_api_init', array( My_Jetpack_Abilities::class, 'register_abilities' ) ) );
	}

	/**
	 * @dataProvider permission_cases
	 *
	 * @param string|null $role    Role to log in as, or null for logged out.
	 * @param bool        $offline Whether the site is in offline mode.
	 * @param bool        $allowed Expected permission.
	 */
	#[DataProvider( 'permission_cases' )]
	public function test_permission_matches_who_can_open_my_jetpack( $role, $offline, $allowed ) {
		if ( $role ) {
			$this->log_in_as( $role );
		}
		if ( $offline ) {
			add_filter( 'jetpack_offline_mode', '__return_true' );
		}

		$this->assertSame( $allowed, My_Jetpack_Abilities::can_view_products() );
	}

	/**
	 * Role, offline mode, expected permission.
	 *
	 * @return array
	 */
	public static function permission_cases() {
		return array(
			'administrator'         => array( 'administrator', false, true ),
			'editor'                => array( 'editor', false, true ),
			'author'                => array( 'author', false, true ),
			'contributor'           => array( 'contributor', false, true ),
			'subscriber'            => array( 'subscriber', false, false ),
			'logged out'            => array( null, false, false ),
			'administrator offline' => array( 'administrator', true, true ),
			'editor offline'        => array( 'editor', true, false ),
		);
	}

	public function test_permission_is_denied_where_my_jetpack_is_turned_off() {
		$this->log_in_as( 'administrator' );
		add_filter( 'jetpack_my_jetpack_should_initialize', '__return_false' );

		$this->assertFalse( My_Jetpack_Abilities::can_view_products() );
	}

	public function test_lists_a_product_once_when_two_registry_keys_share_its_class() {
		$ai_only = static function ( $classes ) {
			return array_intersect_key( $classes, array_flip( array( 'ai', 'jetpack-ai' ) ) );
		};
		remove_filter( 'my_jetpack_products_classes', array( $this, 'use_fixture_products' ) );
		add_filter( 'my_jetpack_products_classes', $ai_only );

		$this->assertSame( array( 'jetpack-ai' ), $this->listed_slugs() );
	}

	public function test_reports_state_from_the_product_classes() {
		$rows = array_column( My_Jetpack_Abilities::list_products()['products'], null, 'slug' );

		$this->assertSame(
			array(
				'slug'          => 'backup',
				'name'          => Fixture_Active_Free_Backup::get_name(),
				'status'        => Products::STATUS_ACTIVE,
				'active'        => true,
				'owned'         => true,
				'has_paid_plan' => false,
			),
			$rows['backup']
		);
		$this->assertSame( array( Products::STATUS_INACTIVE, false, true, true ), array( $rows['boost']['status'], $rows['boost']['active'], $rows['boost']['owned'], $rows['boost']['has_paid_plan'] ) );
		$this->assertSame( array( Products::STATUS_NEEDS_PLAN, false, false, false ), array( $rows['search']['status'], $rows['search']['active'], $rows['search']['owned'], $rows['search']['has_paid_plan'] ) );
	}

	/**
	 * @dataProvider status_cases
	 *
	 * @param string $status Product status.
	 * @param bool   $active Expected `active`.
	 */
	#[DataProvider( 'status_cases' )]
	public function test_active_matches_what_my_jetpack_shows_as_running( $status, $active ) {
		Fixture_Active_Free_Backup::$status = $status;

		$this->assertSame( $active, My_Jetpack_Abilities::list_products( array( 'slug' => 'backup' ) )['products'][0]['active'] );
	}

	/**
	 * Status, expected `active`.
	 *
	 * @return array
	 */
	public static function status_cases() {
		return array(
			'active'                => array( Products::STATUS_ACTIVE, true ),
			'can_upgrade'           => array( Products::STATUS_CAN_UPGRADE, true ),
			'needs attention warn'  => array( Products::STATUS_NEEDS_ATTENTION__WARNING, true ),
			'needs attention error' => array( Products::STATUS_NEEDS_ATTENTION__ERROR, true ),
			'expiring'              => array( Products::STATUS_EXPIRING_SOON, true ),
			'expired'               => array( Products::STATUS_EXPIRED, false ),
			'site connection error' => array( Products::STATUS_SITE_CONNECTION_ERROR, false ),
			'inactive'              => array( Products::STATUS_INACTIVE, false ),
			'module disabled'       => array( Products::STATUS_MODULE_DISABLED, false ),
			'plugin absent, plan'   => array( Products::STATUS_PLUGIN_ABSENT_WITH_PLAN, false ),
		);
	}

	public function test_a_lapsed_plan_is_not_reported_as_paid() {
		Fixture_Owned_Inactive_Boost::$expired = true;

		$this->assertFalse( My_Jetpack_Abilities::list_products( array( 'slug' => 'boost' ) )['products'][0]['has_paid_plan'] );
	}

	/**
	 * @dataProvider filter_cases
	 *
	 * @param array    $input    Ability input.
	 * @param string[] $expected Slugs listed.
	 */
	#[DataProvider( 'filter_cases' )]
	public function test_filters( $input, $expected ) {
		$this->assertSame( $expected, $this->listed_slugs( $input ) );
	}

	/**
	 * Ability input, slugs listed.
	 *
	 * @return array
	 */
	public static function filter_cases() {
		return array(
			'active'              => array( array( 'active' => true ), array( 'backup' ) ),
			'not active'          => array( array( 'active' => false ), array( 'boost', 'search' ) ),
			'owned, not active'   => array(
				array(
					'owned'  => true,
					'active' => false,
				),
				array( 'boost' ),
			),
			'not owned'           => array( array( 'owned' => false ), array( 'search' ) ),
			'one slug'            => array( array( 'slug' => 'search' ), array( 'search' ) ),
			'unknown slug'        => array( array( 'slug' => 'not-a-product' ), array() ),
			'filter left default' => array( array(), array( 'backup', 'boost', 'search' ) ),
		);
	}

	/**
	 * @dataProvider string_boolean_cases
	 *
	 * @param array    $input    Ability input as a query string sends it.
	 * @param string[] $expected Slugs listed.
	 */
	#[DataProvider( 'string_boolean_cases' )]
	public function test_filters_accept_booleans_sent_as_strings( $input, $expected ) {
		$this->log_in_as( 'administrator' );
		global $wp_current_filter;
		try {
			$wp_current_filter[] = 'wp_abilities_api_categories_init';
			My_Jetpack_Abilities::register_category();
			array_pop( $wp_current_filter );
			$wp_current_filter[] = 'wp_abilities_api_init';
			My_Jetpack_Abilities::register_abilities();
			array_pop( $wp_current_filter );

			$result = wp_get_ability( self::SLUG )->execute( $input );
		} finally {
			$wp_current_filter = array_diff( $wp_current_filter, array( 'wp_abilities_api_categories_init', 'wp_abilities_api_init' ) );
			wp_unregister_ability( self::SLUG );
			wp_unregister_ability_category( My_Jetpack_Abilities::CATEGORY_SLUG );
		}

		$this->assertIsArray( $result );
		$this->assertSame( $expected, array_column( $result['products'], 'slug' ) );
	}

	/**
	 * Ability input, slugs listed.
	 *
	 * @return array
	 */
	public static function string_boolean_cases() {
		return array(
			'active=false'            => array( array( 'active' => 'false' ), array( 'boost', 'search' ) ),
			'owned=1 and active=0'    => array(
				array(
					'owned'  => '1',
					'active' => '0',
				),
				array( 'boost' ),
			),
			'owned=true, active=true' => array(
				array(
					'owned'  => 'true',
					'active' => 'true',
				),
				array( 'backup' ),
			),
		);
	}

	/**
	 * Connect the site and fail WordPress.com requests whose URL contains a string.
	 *
	 * @param string      $failing_path Part of the URL to fail, such as /upgrades.
	 * @param string|null $bad_body     Answer 200 with this body instead of failing the request.
	 */
	private function connect_and_fail_requests_to( $failing_path, $bad_body = null ) {
		( new Tokens() )->update_blog_token( 'test.test' );
		Jetpack_Options::update_option( 'id', 123 );
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( $failing_path, $bad_body ) {
				if ( false !== strpos( $url, $failing_path ) && null === $bad_body ) {
					return new WP_Error( 'http_request_failed', 'Simulated WPCOM failure.' );
				}
				if ( false !== strpos( $url, $failing_path ) ) {
					return array(
						'response' => array( 'code' => 200 ),
						'body'     => $bad_body,
					);
				}
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => false !== strpos( $url, '/features' ) ? '{"active":[],"available":{}}' : '[]',
				);
			},
			10,
			3
		);
	}

	/**
	 * @dataProvider failing_lookups
	 *
	 * @param string      $failing_path WordPress.com path that fails.
	 * @param string|null $bad_body     Body of a 200 answer that can't be used, or null for a failed request.
	 */
	#[DataProvider( 'failing_lookups' )]
	public function test_returns_an_error_when_wordpress_com_plans_cannot_be_read( $failing_path, $bad_body ) {
		$this->connect_and_fail_requests_to( $failing_path, $bad_body );

		$result = My_Jetpack_Abilities::list_products();

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jetpack_my_jetpack_plans_data_unavailable', $result->get_error_code() );
		$this->assertSame( array( 'status' => 503 ), $result->get_error_data() );
	}

	/**
	 * WordPress.com path that fails, and how.
	 *
	 * @return array
	 */
	public static function failing_lookups() {
		return array(
			'purchases unreachable' => array( '/upgrades', null ),
			'features unreachable'  => array( '/features', null ),
			'purchases unreadable'  => array( '/upgrades', '{"error":"unknown"}' ),
			'features unreadable'   => array( '/features', '{"active":null,"available":null}' ),
		);
	}

	public function test_an_unknown_slug_skips_the_wordpress_com_lookup() {
		$this->connect_and_fail_requests_to( '/' );

		$this->assertSame( array( 'products' => array() ), My_Jetpack_Abilities::list_products( array( 'slug' => 'not-a-product' ) ) );
	}
}
