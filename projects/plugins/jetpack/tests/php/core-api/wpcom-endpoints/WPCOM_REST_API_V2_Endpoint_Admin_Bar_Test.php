<?php
/**
 * Tests for /wpcom/v2/admin-bar endpoint.
 */

use PHPUnit\Framework\Attributes\CoversClass;
use WpOrg\Requests\Requests;

require_once dirname( __DIR__, 2 ) . '/lib/Jetpack_REST_TestCase.php';

/**
 * Class WPCOM_REST_API_V2_Endpoint_Admin_Bar_Test
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_Admin_Bar
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Admin_Bar::class )]
class WPCOM_REST_API_V2_Endpoint_Admin_Bar_Test extends Jetpack_REST_TestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static $user_id = 0;

	/**
	 * Create shared database fixtures.
	 *
	 * @param WP_UnitTest_Factory $factory Fixture factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		static::$user_id = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Setup the environment for a test.
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user( static::$user_id );
		add_action( 'admin_bar_menu', array( $this, 'add_stats_node' ), 100 );
	}

	/**
	 * Reset the environment after a test.
	 */
	public function tear_down() {
		remove_action( 'admin_bar_menu', array( $this, 'add_stats_node' ), 100 );
		parent::tear_down();
	}

	/**
	 * Adds a Stats sparkline node, as the Stats admin bar does.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar The admin bar.
	 */
	public function add_stats_node( $wp_admin_bar ) {
		$wp_admin_bar->add_menu(
			array(
				'id'   => 'stats',
				'href' => admin_url( 'admin.php?page=stats' ),
				'meta' => array(
					'jetpack_stats_chart' => array(
						'days' => 7,
						'url'  => 'https://example.org/traffic',
					),
				),
			)
		);
	}

	/**
	 * The omnibar reads the Stats sparkline node, with its link and the meta that picks its chart, from this endpoint.
	 */
	public function test_returns_the_stats_node_with_its_meta() {
		$response = $this->server->dispatch( new WP_REST_Request( Requests::GET, '/wpcom/v2/admin-bar' ) );

		$this->assertSame( 200, $response->get_status() );
		$nodes = array_column( json_decode( wp_json_encode( $response->get_data()['nodes'], JSON_UNESCAPED_SLASHES ), true ), null, 'id' );
		$this->assertSame(
			array(
				'days' => 7,
				'url'  => 'https://example.org/traffic',
			),
			$nodes['stats']['meta']['jetpack_stats_chart']
		);
	}

	/**
	 * A role below administrator gets its admin bar. Whether that user sees the Stats node is the Stats admin bar's own check, covered in the stats-admin package.
	 */
	public function test_returns_the_admin_bar_to_a_role_below_administrator() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$response = $this->server->dispatch( new WP_REST_Request( Requests::GET, '/wpcom/v2/admin-bar' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 'stats', wp_list_pluck( $response->get_data()['nodes'], 'id' ) );
	}

	/**
	 * A plugin that adds a menu page outside admin_menu leaves $menu set and $submenu null in a REST request.
	 */
	public function test_returns_the_command_palette_node_when_the_submenu_global_is_not_set() {
		global $menu, $submenu;
		$old_menu    = $menu;
		$old_submenu = $submenu;
		$menu        = array( array( 'Tools', 'read', 'tools.php' ) );
		$submenu     = null;
		// Earlier tests leave the script enqueued, which would add the node even if this request skipped enqueueing it.
		wp_dequeue_script( 'wp-core-commands' );

		$response = $this->server->dispatch( new WP_REST_Request( Requests::GET, '/wpcom/v2/admin-bar' ) );
		$menu     = $old_menu;
		$submenu  = $old_submenu;

		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 'command-palette', wp_list_pluck( $response->get_data()['nodes'], 'id' ) );
	}

	/**
	 * Being logged in is not enough: a user with no role on the site gets no admin bar for it.
	 */
	public function test_refuses_a_user_with_no_role_on_the_site() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => '' ) ) );

		$response = $this->server->dispatch( new WP_REST_Request( Requests::GET, '/wpcom/v2/admin-bar' ) );

		$this->assertSame( 403, $response->get_status() );
	}
}
