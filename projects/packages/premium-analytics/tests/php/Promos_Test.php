<?php
/**
 * Tests for the promos API.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

use PHPUnit\Framework\Attributes\CoversFunction;
use WorDBless\BaseTestCase;

require_once dirname( __DIR__, 2 ) . '/src/promos.php';

/**
 * @covers ::Automattic\Jetpack\PremiumAnalytics\add_promo_modules_to_boot_deps
 * @covers ::Automattic\Jetpack\PremiumAnalytics\configure_promos
 * @covers ::Automattic\Jetpack\PremiumAnalytics\get_available_promos
 * @covers ::Automattic\Jetpack\PremiumAnalytics\inject_promos_script_data
 * @covers ::Automattic\Jetpack\PremiumAnalytics\register_promo
 */
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\add_promo_modules_to_boot_deps' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\configure_promos' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\get_available_promos' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\inject_promos_script_data' )]
#[CoversFunction( 'Automattic\Jetpack\PremiumAnalytics\register_promo' )]
class Promos_Test extends BaseTestCase {

	/**
	 * Promos are offered to a user who can act on them, so these run as an administrator.
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'promo-admin',
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);
	}

	/**
	 * Drop the filters and the registry the fixtures filled.
	 */
	public function tear_down() {
		wp_set_current_user( 0 );
		unset( $_GET['page'], $GLOBALS['current_screen'] );
		remove_all_filters( 'jetpack_admin_js_script_data' );
		remove_all_filters( 'jetpack_show_promotions' );
		remove_filter( 'jetpack-premium-analytics-wp-admin_boot_dependencies', __NAMESPACE__ . '\\add_promo_modules_to_boot_deps' );

		foreach ( array( Promo_Registry::class, Dashboard_Section_Registry::class ) as $registry_class ) {
			$instance = new \ReflectionProperty( $registry_class, 'instance' );
			if ( PHP_VERSION_ID < 80100 ) {
				$instance->setAccessible( true );
			}
			$instance->setValue( null, null );
		}

		remove_all_filters( 'doing_it_wrong_trigger_error' );
		remove_all_actions( 'doing_it_wrong_run' );

		parent::tear_down();
	}

	/**
	 * Registers one promo per args array, each keyed by its `slug`.
	 *
	 * @param array ...$promos Promo arguments, each with a `slug` key.
	 */
	private function register_fixture_promos( array ...$promos ) {
		foreach ( $promos as $args ) {
			$slug = $args['slug'];
			unset( $args['slug'] );
			register_promo( $slug, $args + array( 'title' => 'Try Acme' ) );
		}
	}

	/**
	 * Slugs of the available promos, in order.
	 *
	 * @return string[]
	 */
	private function available_slugs() {
		return array_map(
			static function ( Promo $promo ) {
				return $promo->slug;
			},
			get_available_promos()
		);
	}

	public function test_a_user_without_the_capability_is_offered_nothing() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'settings',
				'is_available' => true,
			)
		);

		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'promo-editor',
					'user_pass'  => 'password',
					'role'       => 'editor',
				)
			)
		);

		$this->assertSame( array(), get_available_promos() );
	}

	public function test_a_promo_can_ask_for_a_capability_of_its_own() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'settings',
				'capability'   => 'edit_posts',
				'is_available' => true,
			)
		);

		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'promo-editor',
					'user_pass'  => 'password',
					'role'       => 'editor',
				)
			)
		);

		$this->assertSame( array( 'acme/offer' ), $this->available_slugs() );
	}

	public function test_no_promos_when_show_promotions_is_false() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'settings',
				'is_available' => true,
			)
		);
		add_filter( 'jetpack_show_promotions', '__return_false' );

		$this->assertSame( array(), get_available_promos() );
	}

	public function test_show_promotions_defaults_to_true() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'settings',
				'is_available' => true,
			)
		);

		$this->assertSame( array( 'acme/offer' ), $this->available_slugs() );
	}

	public function test_a_promo_whose_rule_fails_is_not_returned() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/shown',
				'placement'    => 'settings',
				'is_available' => true,
			),
			array(
				'slug'         => 'acme/hidden',
				'placement'    => 'settings',
				'is_available' => '__return_false',
			),
			array(
				'slug'      => 'acme/ruleless',
				'placement' => 'settings',
			)
		);

		$this->assertSame( array( 'acme/shown' ), $this->available_slugs() );
	}

	public function test_promos_are_sorted_by_order_then_slug() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/late',
				'placement'    => 'settings',
				'order'        => 20,
				'is_available' => true,
			),
			array(
				'slug'         => 'acme/zeta',
				'placement'    => 'settings',
				'order'        => 10,
				'is_available' => true,
			),
			array(
				'slug'         => 'acme/alpha',
				'placement'    => 'settings',
				'order'        => 10,
				'is_available' => true,
			),
			array(
				'slug'         => 'acme/zzz-first',
				'placement'    => 'settings',
				'order'        => 5,
				'is_available' => true,
			)
		);

		$this->assertSame(
			array( 'acme/zzz-first', 'acme/alpha', 'acme/zeta', 'acme/late' ),
			$this->available_slugs()
		);
	}

	/**
	 * Serve the dashboard page.
	 */
	private function open_dashboard() {
		$_GET['page'] = Analytics::MENU_PAGE_SLUG;
		set_current_screen( 'toplevel_page_' . Analytics::MENU_PAGE_SLUG );
	}

	public function test_script_data_carries_the_promos_without_clobbering_siblings() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'settings',
				'is_available' => true,
			)
		);
		$this->open_dashboard();

		$data = inject_promos_script_data( array( 'premium_analytics' => array( 'can_view_stats' => true ) ) );

		$this->assertTrue( $data['premium_analytics']['can_view_stats'] );
		$this->assertCount( 1, $data['premium_analytics']['promos'] );
		$this->assertSame( 'acme/offer', $data['premium_analytics']['promos'][0]['slug'] );
	}

	public function test_section_footer_promo_is_published_with_the_section_slug() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'section-footer',
				'target'       => 'analytics/traffic',
				'is_available' => true,
			)
		);
		$this->open_dashboard();

		$data = inject_promos_script_data( array() );

		$this->assertCount( 1, $data['premium_analytics']['promos'] );
		$this->assertSame( 'traffic', $data['premium_analytics']['promos'][0]['target'] );
	}

	public function test_promo_targeting_an_unregistered_section_is_not_published() {
		$doing_it_wrong = array();
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		add_action(
			'doing_it_wrong_run',
			static function ( $function_name ) use ( &$doing_it_wrong ) {
				$doing_it_wrong[] = $function_name;
			}
		);
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'section-footer',
				'target'       => 'acme/missing',
				'is_available' => true,
			)
		);
		$this->open_dashboard();

		$data = inject_promos_script_data( array() );

		$this->assertSame( array(), $data['premium_analytics']['promos'] );
		$this->assertSame( array( __NAMESPACE__ . '\\inject_promos_script_data' ), $doing_it_wrong );
	}

	public function test_a_promo_for_another_placement_keeps_its_null_target() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'settings',
				'is_available' => true,
			)
		);
		$this->open_dashboard();

		$data = inject_promos_script_data( array() );

		$this->assertNull( $data['premium_analytics']['promos'][0]['target'] );
	}

	public function test_script_data_is_left_alone_off_the_dashboard() {
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'settings',
				'is_available' => true,
			)
		);
		$_GET['page'] = 'jetpack';
		set_current_screen( 'toplevel_page_jetpack' );

		$data = array( 'other' => 1 );

		$this->assertSame( $data, inject_promos_script_data( $data ) );
	}

	public function test_configure_registers_the_injector_at_priority_20() {
		configure_promos();

		$this->assertSame( 20, has_filter( 'jetpack_admin_js_script_data', __NAMESPACE__ . '\\inject_promos_script_data' ) );
	}

	public function test_configure_registers_the_boot_dependency_filter() {
		configure_promos();

		$this->assertNotFalse( has_filter( 'jetpack-premium-analytics-wp-admin_boot_dependencies', __NAMESPACE__ . '\\add_promo_modules_to_boot_deps' ) );
	}

	public function test_boot_dependencies_gain_a_dynamic_import_per_render_module() {
		$this->register_fixture_promos(
			array(
				'slug'          => 'acme/offer',
				'placement'     => 'section-footer',
				'target'        => 'analytics/traffic',
				'render_module' => '@acme/offer-card',
				'is_available'  => true,
			),
			array(
				'slug'         => 'acme/copy-only',
				'placement'    => 'section-footer',
				'target'       => 'analytics/traffic',
				'is_available' => true,
			)
		);

		$boot_dependencies = add_promo_modules_to_boot_deps(
			array(
				array(
					'import' => 'static',
					'id'     => '@jpa/init',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'import' => 'static',
					'id'     => '@jpa/init',
				),
				array(
					'import' => 'dynamic',
					'id'     => '@acme/offer-card',
				),
			),
			$boot_dependencies
		);
	}

	public function test_boot_dependencies_do_not_run_a_promos_availability_rule() {
		$calls = 0;
		$this->register_fixture_promos(
			array(
				'slug'          => 'acme/offer',
				'placement'     => 'section-footer',
				'target'        => 'analytics/traffic',
				'render_module' => '@acme/offer-card',
				'is_available'  => function () use ( &$calls ) {
					++$calls;
					return false;
				},
			)
		);

		$boot_dependencies = add_promo_modules_to_boot_deps( array() );

		$this->assertSame( 0, $calls );
		$this->assertSame( array( '@acme/offer-card' ), array_column( $boot_dependencies, 'id' ) );
	}

	public function test_a_promos_rule_runs_once_however_many_callers_ask() {
		$calls = 0;
		$this->register_fixture_promos(
			array(
				'slug'         => 'acme/offer',
				'placement'    => 'settings',
				'is_available' => function () use ( &$calls ) {
					++$calls;
					return true;
				},
			)
		);

		$first  = $this->available_slugs();
		$second = $this->available_slugs();

		$this->assertSame( 1, $calls );
		$this->assertSame( $first, $second );
	}
}
