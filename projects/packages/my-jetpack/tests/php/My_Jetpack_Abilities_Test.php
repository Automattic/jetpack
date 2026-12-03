<?php
/**
 * Tests for the My Jetpack abilities.
 *
 * @package automattic/jetpack-my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\My_Jetpack\Abilities\My_Jetpack_Abilities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;

require_once __DIR__ . '/class-fixture-active-paid-backup.php';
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
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		parent::tearDown();
		remove_filter( 'my_jetpack_products_classes', array( $this, 'use_fixture_products' ) );
		remove_all_filters( 'jetpack_wp_abilities_enabled' );
		remove_action( 'wp_abilities_api_categories_init', array( My_Jetpack_Abilities::class, 'register_category' ) );
		remove_action( 'wp_abilities_api_init', array( My_Jetpack_Abilities::class, 'register_abilities' ) );
		wp_set_current_user( 0 );
		WorDBless_Users::init()->clear_all_users();
		WorDBless_Options::init()->clear_options();
	}

	/**
	 * Swap three products for fixtures with known states.
	 *
	 * @param array $classes Product classes by slug.
	 * @return array
	 */
	public function use_fixture_products( $classes ) {
		$classes['backup'] = Fixture_Active_Paid_Backup::class;
		$classes['boost']  = Fixture_Owned_Inactive_Boost::class;
		$classes['search'] = Fixture_Unowned_Search::class;
		return $classes;
	}

	/**
	 * Index list-products rows by slug.
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	private function rows_by_slug( $input = array() ) {
		$result = My_Jetpack_Abilities::list_products( $input );
		return array_column( $result['products'], null, 'slug' );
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
		$this->assertSame(
			array(
				'label'       => 'Jetpack',
				'description' => 'Abilities provided by Jetpack.',
			),
			My_Jetpack_Abilities::get_category_definition()
		);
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

	public function test_init_registers_nothing_when_abilities_are_turned_off() {
		add_filter( 'jetpack_wp_abilities_enabled', '__return_false' );

		My_Jetpack_Abilities::init();

		$this->assertFalse( has_action( 'wp_abilities_api_init', array( My_Jetpack_Abilities::class, 'register_abilities' ) ) );
	}

	/**
	 * My Jetpack's own init wires the abilities.
	 *
	 * @runInSeparateProcess
	 */
	#[RunInSeparateProcess]
	public function test_initializer_wires_the_abilities() {
		Initializer::init();

		$this->assertNotFalse( has_action( 'wp_abilities_api_init', array( My_Jetpack_Abilities::class, 'register_abilities' ) ) );
	}

	/**
	 * My Jetpack's init skips the abilities where My Jetpack is off.
	 *
	 * @runInSeparateProcess
	 */
	#[RunInSeparateProcess]
	public function test_initializer_skips_the_abilities_when_my_jetpack_is_off() {
		add_filter( 'jetpack_my_jetpack_should_initialize', '__return_false' );

		Initializer::init();

		$this->assertFalse( has_action( 'wp_abilities_api_init', array( My_Jetpack_Abilities::class, 'register_abilities' ) ) );
	}

	public function test_permission_matches_the_products_route_for_each_role() {
		$expected = array(
			'administrator' => true,
			'editor'        => true,
			'author'        => true,
			'contributor'   => true,
			'subscriber'    => false,
		);
		foreach ( $expected as $role => $allowed ) {
			$this->log_in_as( $role );
			$this->assertSame( $allowed, My_Jetpack_Abilities::can_view_products(), $role );
			$this->assertSame( REST_Products::view_products_permissions_callback(), My_Jetpack_Abilities::can_view_products(), $role );
		}
	}

	public function test_permission_is_denied_when_logged_out() {
		$this->assertFalse( My_Jetpack_Abilities::can_view_products() );
	}

	public function test_lists_each_product_once_with_a_fixed_shape_sorted_by_slug() {
		$result = My_Jetpack_Abilities::list_products();
		$slugs  = array_column( $result['products'], 'slug' );

		$this->assertSame( array( 'products' ), array_keys( $result ) );
		$this->assertSame( array_values( array_unique( $slugs ) ), $slugs, 'The "ai" alias must not list Jetpack AI twice.' );
		$this->assertNotContains( 'ai', $slugs );
		$this->assertContains( 'jetpack-ai', $slugs );
		$sorted = $slugs;
		sort( $sorted );
		$this->assertSame( $sorted, $slugs );
		foreach ( $result['products'] as $row ) {
			$this->assertSame( array( 'slug', 'name', 'status', 'active', 'owned', 'has_paid_plan' ), array_keys( $row ) );
		}
	}

	public function test_reports_state_from_the_product_classes() {
		$rows = $this->rows_by_slug();

		$this->assertSame(
			array(
				'slug'          => 'backup',
				'name'          => Fixture_Active_Paid_Backup::get_name(),
				'status'        => Products::STATUS_ACTIVE,
				'active'        => true,
				'owned'         => true,
				'has_paid_plan' => true,
			),
			$rows['backup']
		);
		$this->assertSame( array( Products::STATUS_INACTIVE, false, true, true ), array( $rows['boost']['status'], $rows['boost']['active'], $rows['boost']['owned'], $rows['boost']['has_paid_plan'] ) );
		$this->assertSame( array( Products::STATUS_NEEDS_PLAN, false, false, false ), array( $rows['search']['status'], $rows['search']['active'], $rows['search']['owned'], $rows['search']['has_paid_plan'] ) );
	}

	public function test_can_upgrade_counts_as_active() {
		Fixture_Active_Paid_Backup::$status = Products::STATUS_CAN_UPGRADE;
		try {
			$this->assertTrue( $this->rows_by_slug()['backup']['active'] );
		} finally {
			Fixture_Active_Paid_Backup::$status = Products::STATUS_ACTIVE;
		}
	}

	public function test_active_filter_keeps_only_active_products() {
		$rows = $this->rows_by_slug( array( 'active' => true ) );

		$this->assertArrayHasKey( 'backup', $rows );
		$this->assertArrayNotHasKey( 'boost', $rows );
		$this->assertArrayNotHasKey( 'search', $rows );
		$this->assertSame( array( true ), array_values( array_unique( array_column( $rows, 'active' ) ) ) );
	}

	public function test_owned_but_inactive_filters_combine() {
		$rows = $this->rows_by_slug(
			array(
				'owned'  => true,
				'active' => false,
			)
		);

		$this->assertArrayHasKey( 'boost', $rows );
		$this->assertArrayNotHasKey( 'backup', $rows );
		$this->assertArrayNotHasKey( 'search', $rows );
	}

	public function test_slug_filter_returns_one_product() {
		$rows = $this->rows_by_slug( array( 'slug' => 'search' ) );

		$this->assertSame( array( 'search' ), array_keys( $rows ) );
	}

	public function test_unknown_slug_returns_an_empty_list() {
		$this->assertSame( array( 'products' => array() ), My_Jetpack_Abilities::list_products( array( 'slug' => 'not-a-product' ) ) );
	}
}
