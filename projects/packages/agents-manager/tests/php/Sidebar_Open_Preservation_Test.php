<?php
/**
 * Sidebar_Open_Preservation Tests File
 *
 * @package automattic/jetpack-agents-manager
 */

namespace Automattic\Jetpack\Agents_Manager;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/../../src/class-sidebar-open-preservation.php';

/**
 * Class Sidebar_Open_Preservation_Test
 *
 * @covers \Automattic\Jetpack\Agents_Manager\Sidebar_Open_Preservation
 */
#[CoversClass( Sidebar_Open_Preservation::class )]
class Sidebar_Open_Preservation_Test extends \WorDBless\BaseTestCase {

	const SIDEBAR_CONTAINER_CLASS = 'agents-manager-sidebar-container';
	const SIDEBAR_OPEN_CLASS      = 'agents-manager-sidebar-container--sidebar-open';

	/**
	 * The Sidebar_Open_Preservation instance.
	 *
	 * @var Sidebar_Open_Preservation
	 */
	private $preservation;

	/**
	 * The current test user ID.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Whether a test replaced the $wp_filesystem global and it must be restored.
	 *
	 * @var bool
	 */
	private $stubbed_filesystem = false;

	/**
	 * The $wp_filesystem global captured before a test stubbed it out.
	 *
	 * @var mixed
	 */
	private $previous_filesystem;

	/**
	 * Set up test fixtures.
	 */
	public function set_up() {
		parent::set_up();

		$this->preservation = new Sidebar_Open_Preservation();

		$this->user_id = wp_insert_user(
			array(
				'user_login' => 'preservation_tester',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $this->user_id );

		// The pre-render only runs for connected users now, so seed the tokens.
		\Jetpack_Options::update_option( 'user_tokens', array( $this->user_id => 'test.token.' . $this->user_id ) );
		\Jetpack_Options::update_option( 'id', 12345 );
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tear_down() {
		// Remove the hooks added by the constructor.
		remove_filter( 'admin_body_class', array( $this->preservation, 'add_preopen_body_classes' ), PHP_INT_MAX );
		remove_action( 'in_admin_header', array( $this->preservation, 'print_sidebar_docking_gate_script' ) );

		// Clean up filters tests may add.
		remove_all_filters( 'agents_manager_should_load' );
		remove_all_filters( 'agents_manager_variant' );
		remove_all_filters( 'agents_manager_should_pre_render_sidebar' );

		// Restore any filesystem global a test stubbed out.
		if ( $this->stubbed_filesystem ) {
			$GLOBALS['wp_filesystem']  = $this->previous_filesystem;
			$this->stubbed_filesystem  = false;
			$this->previous_filesystem = null;
		}

		// Clear the cached open state.
		delete_transient( 'agents_manager_open_state_' . $this->user_id );

		// Restore admin/screen context.
		if ( function_exists( 'set_current_screen' ) ) {
			set_current_screen( 'front' );
		}
		unset( $GLOBALS['current_screen'], $GLOBALS['pagenow'] );

		parent::tear_down();
	}

	/**
	 * Put the request into the "should preserve" state: admin context with the app
	 * loading a connected (non-disconnected) variant.
	 */
	private function enable_preservation() {
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'dashboard' );
		add_filter( 'agents_manager_should_load', '__return_true' );
	}

	/**
	 * Replace the $wp_filesystem global with a stub whose get_contents() returns
	 * the given script, so the print method can be exercised without the built JS
	 * bundle on disk. The stub also asserts both filesystem calls receive the
	 * expected built-bundle path. The original global is restored in tear_down().
	 *
	 * @param string $contents      Script the stub's get_contents() should return.
	 * @param string $expected_path Path both exists() and get_contents() must be called with.
	 */
	private function stub_filesystem( string $contents, string $expected_path ) {
		$this->previous_filesystem = $GLOBALS['wp_filesystem'] ?? null;
		$this->stubbed_filesystem  = true;

		$GLOBALS['wp_filesystem'] = new class( $contents, $expected_path ) {
			/**
			 * Canned file contents.
			 *
			 * @var string
			 */
			private $contents;

			/**
			 * Path the filesystem methods are expected to be called with.
			 *
			 * @var string
			 */
			private $expected_path;

			/**
			 * @param string $contents      Canned file contents.
			 * @param string $expected_path Expected path for filesystem calls.
			 */
			public function __construct( string $contents, string $expected_path ) {
				$this->contents      = $contents;
				$this->expected_path = $expected_path;
			}

			/**
			 * @param string $file Path under test; asserted against the expected path.
			 * @return bool
			 */
			public function exists( $file ) {
				Assert::assertSame( $this->expected_path, $file, 'exists() must be called with the built gate script path.' );
				return true;
			}

			/**
			 * @param string $file Path under test; asserted against the expected path.
			 * @return string
			 */
			public function get_contents( $file ) {
				Assert::assertSame( $this->expected_path, $file, 'get_contents() must be called with the built gate script path.' );
				return $this->contents;
			}
		};
	}

	/**
	 * Cache a sidebar state for the current user.
	 *
	 * @param bool $open   Whether the sidebar is open.
	 * @param bool $docked Whether the sidebar is docked. Defaults to true.
	 */
	private function cache_open_state( bool $open, bool $docked = true ) {
		set_transient(
			'agents_manager_open_state_' . $this->user_id,
			array(
				'agents_manager_open'   => $open,
				'agents_manager_docked' => $docked,
			)
		);
	}

	/**
	 * Tests that init() creates a single shared instance.
	 */
	public function test_init_creates_singleton_instance() {
		$reflection = new \ReflectionClass( Sidebar_Open_Preservation::class );
		$property   = $reflection->getProperty( 'instance' );
		if ( PHP_VERSION_ID < 80500 ) {
			$property->setAccessible( true );
		}

		// Reset any instance leaked from another test.
		$property->setValue( null, null );

		Sidebar_Open_Preservation::init();
		$first = $property->getValue();
		$this->assertInstanceOf( Sidebar_Open_Preservation::class, $first );

		Sidebar_Open_Preservation::init();
		$second = $property->getValue();

		$this->assertSame( $first, $second, 'init() should not replace an existing instance.' );

		// Clean up the hooks added by the instance created here.
		remove_filter( 'admin_body_class', array( $first, 'add_preopen_body_classes' ), PHP_INT_MAX );
		remove_action( 'in_admin_header', array( $first, 'print_sidebar_docking_gate_script' ) );
		$property->setValue( null, null );
	}

	/**
	 * Tests that the constructor registers the body class filter last.
	 */
	public function test_constructor_registers_hook_last() {
		// Registered at `PHP_INT_MAX` so our class is always appended last and cannot be
		// glued onto a class added by a later `admin_body_class` filter.
		$this->assertSame(
			PHP_INT_MAX,
			has_filter( 'admin_body_class', array( $this->preservation, 'add_preopen_body_classes' ) ),
			'The pre-open body class filter must run last.'
		);
	}

	/**
	 * Tests that the constructor registers the early docking-gate script hook.
	 */
	public function test_constructor_registers_docking_gate_script_hook() {
		$this->assertNotFalse(
			has_action( 'in_admin_header', array( $this->preservation, 'print_sidebar_docking_gate_script' ) ),
			'The docking gate script must be hooked into the admin header.'
		);
	}

	/**
	 * Tests that the docking-gate script is printed when the
	 * docked-open shell is pre-rendered.
	 */
	public function test_print_docking_gate_script_outputs_when_pre_rendering() {
		$this->enable_preservation();
		$this->cache_open_state( true );

		// Inject a stub filesystem so the test does not depend on the built JS
		// bundle (absent in PHP-only CI runs) and can assert that exactly what
		// get_contents() returns is what gets inlined. The stub also asserts the
		// filesystem is read from the built bundle path (mirrors the path the
		// production method builds from the src directory).
		$gate_script   = '/* gate */ document.body.classList.remove( "agents-manager-sidebar-container", "agents-manager-sidebar-container--sidebar-open" );';
		$expected_path = dirname( __DIR__, 2 ) . '/src/../build/sidebar-docking-gate.js';
		$this->stub_filesystem( $gate_script, $expected_path );

		ob_start();
		$this->preservation->print_sidebar_docking_gate_script();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<script', $output );
		$this->assertStringContainsString( $gate_script, $output );
	}

	/**
	 * Tests that the docking-gate script is not printed when nothing is pre-rendered.
	 */
	public function test_print_docking_gate_script_noop_when_not_pre_rendering() {
		$this->enable_preservation();
		$this->cache_open_state( false );

		ob_start();
		$this->preservation->print_sidebar_docking_gate_script();
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	/**
	 * Tests that our pre-open class survives a misbehaving later filter that appends
	 * a class without a leading space. Because our filter runs last, our class lands
	 * at the very end of the list as a clean, standalone token.
	 *
	 * @see https://developer.wordpress.org/reference/hooks/admin_body_class/#comment-1012
	 */
	public function test_add_preopen_body_classes_runs_last_and_survives_concatenation() {
		$this->enable_preservation();
		$this->cache_open_state( true );

		// Mimic the real-world bug: a filter at the default priority that appends a
		// class without a leading space (e.g. `legacy-color-modern`).
		add_filter(
			'admin_body_class',
			static function ( $classes ) {
				return $classes . 'legacy-color-modern';
			}
		);

		$result = apply_filters( 'admin_body_class', 'foo' );
		$tokens = preg_split( '/\s+/', trim( $result ) );

		// Our open class is present as a clean, standalone token (not glued onto another).
		$this->assertContains( self::SIDEBAR_OPEN_CLASS, $tokens );
		// And it is the final token, confirming our filter ran last.
		$this->assertSame( self::SIDEBAR_OPEN_CLASS, end( $tokens ) );

		remove_all_filters( 'admin_body_class' );
	}

	/**
	 * Tests that body classes are unchanged on the site frontend.
	 */
	public function test_add_preopen_body_classes_unchanged_on_frontend() {
		// Not admin, even though the cached state says the sidebar is open.
		$this->cache_open_state( true );

		$this->assertFalse( is_admin() );
		$this->assertSame( 'foo bar', $this->preservation->add_preopen_body_classes( 'foo bar' ) );
	}

	/**
	 * Tests that body classes are unchanged when the app is not loading (no variant).
	 */
	public function test_add_preopen_body_classes_unchanged_when_app_inactive() {
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'dashboard' );
		$this->cache_open_state( true );
		$filtered = did_filter( 'agents_manager_should_pre_render_sidebar' );

		// No integration requests the shell, so there is no active variant.
		$this->assertSame( 'foo bar', $this->preservation->add_preopen_body_classes( 'foo bar' ) );
		// Without a variant the pre-render filter is not applied at all.
		$this->assertSame( $filtered, did_filter( 'agents_manager_should_pre_render_sidebar' ) );
	}

	/**
	 * Tests that preservation runs for any active variant (the gate is purely
	 * "is the app loading on this request?").
	 */
	public function test_add_preopen_body_classes_runs_for_any_active_variant() {
		$this->enable_preservation();
		$this->cache_open_state( true );

		add_filter(
			'agents_manager_variant',
			static function () {
				return 'gutenberg-disconnected';
			}
		);

		$result = $this->preservation->add_preopen_body_classes( 'foo bar' );

		$this->assertStringContainsString( self::SIDEBAR_OPEN_CLASS, $result );
	}

	/**
	 * Tests that preservation runs for a variant an integration forces without enabling the
	 * app, unless the integration turns it off.
	 */
	public function test_add_preopen_body_classes_runs_for_a_forced_variant_by_default() {
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'dashboard' );
		$this->cache_open_state( true );

		add_filter(
			'agents_manager_variant',
			static function () {
				return 'gutenberg-teaser';
			}
		);

		$this->assertStringContainsString( self::SIDEBAR_OPEN_CLASS, $this->preservation->add_preopen_body_classes( 'foo bar' ) );
	}

	/**
	 * Tests that the pre-render filter is handed the active variant.
	 */
	public function test_pre_render_filter_receives_the_active_variant() {
		$this->enable_preservation();
		$this->cache_open_state( true );

		add_filter(
			'agents_manager_variant',
			static function () {
				return 'gutenberg-disconnected';
			}
		);
		$received = array();
		add_filter(
			'agents_manager_should_pre_render_sidebar',
			static function ( $should_pre_render, $variant ) use ( &$received ) {
				$received[] = $variant;
				return $should_pre_render;
			},
			10,
			2
		);

		$this->preservation->add_preopen_body_classes( 'foo bar' );

		$this->assertSame( array( 'gutenberg-disconnected' ), $received );
	}

	/**
	 * Tests that an integration whose variant mounts no app can turn the pre-render off: no
	 * body classes and no docking-gate script.
	 */
	public function test_pre_render_can_be_turned_off() {
		$this->enable_preservation();
		$this->cache_open_state( true );

		$this->stub_filesystem( '/* gate */', dirname( __DIR__, 2 ) . '/src/../build/sidebar-docking-gate.js' );

		add_filter( 'agents_manager_should_pre_render_sidebar', '__return_false' );

		$this->assertSame( 'foo bar', $this->preservation->add_preopen_body_classes( 'foo bar' ) );

		ob_start();
		$this->preservation->print_sidebar_docking_gate_script();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Tests that body classes are unchanged when there is no cached state.
	 */
	public function test_add_preopen_body_classes_unchanged_when_state_uncached() {
		$this->enable_preservation();
		delete_transient( 'agents_manager_open_state_' . $this->user_id );

		$this->assertSame( 'foo bar', $this->preservation->add_preopen_body_classes( 'foo bar' ) );
	}

	/**
	 * Tests that body classes are unchanged when the cached state is closed.
	 */
	public function test_add_preopen_body_classes_unchanged_when_closed() {
		$this->enable_preservation();
		$this->cache_open_state( false );

		$this->assertSame( 'foo bar', $this->preservation->add_preopen_body_classes( 'foo bar' ) );
	}

	/**
	 * Tests that body classes are unchanged when the sidebar is open but undocked
	 * (floating). The docked-sidebar classes would wrongly reshape the layout.
	 */
	public function test_add_preopen_body_classes_unchanged_when_open_but_undocked() {
		$this->enable_preservation();
		$this->cache_open_state( true, false );

		$this->assertSame( 'foo bar', $this->preservation->add_preopen_body_classes( 'foo bar' ) );
	}

	/**
	 * Tests that the sidebar-open classes are appended when the cached state is open.
	 */
	public function test_add_preopen_body_classes_appends_classes_when_open() {
		$this->enable_preservation();
		$this->cache_open_state( true );

		$result = $this->preservation->add_preopen_body_classes( 'foo bar' );

		$this->assertStringContainsString( 'foo bar', $result );
		$this->assertStringContainsString( self::SIDEBAR_CONTAINER_CLASS, $result );
		$this->assertStringContainsString( self::SIDEBAR_OPEN_CLASS, $result );
	}

	/**
	 * Persist a Gutenberg fullscreen-mode preference for the current user.
	 *
	 * @param string $scope      Preference scope (e.g. 'core/edit-post').
	 * @param bool   $fullscreen Whether fullscreen mode is on.
	 */
	private function set_fullscreen_preference( string $scope, bool $fullscreen ) {
		global $wpdb;
		update_user_meta(
			$this->user_id,
			$wpdb->get_blog_prefix() . 'persisted_preferences',
			array( $scope => array( 'fullscreenMode' => $fullscreen ) )
		);
	}

	/**
	 * Tests that the docked shell is still pre-rendered on an editor screen when
	 * fullscreen mode is off. Fullscreen gating now lives in the JS gate, which
	 * removes the optimistically-injected classes at runtime, so PHP injects them
	 * unconditionally and prints the reconciliation script.
	 */
	public function test_pre_renders_on_non_fullscreen_editor() {
		$this->enable_preservation();
		$this->cache_open_state( true );
		$GLOBALS['pagenow'] = 'post.php';
		$this->set_fullscreen_preference( 'core/edit-post', false );

		$result = $this->preservation->add_preopen_body_classes( 'foo bar' );
		$this->assertStringContainsString( self::SIDEBAR_CONTAINER_CLASS, $result );
		$this->assertStringContainsString( self::SIDEBAR_OPEN_CLASS, $result );

		$gate_script   = '/* gate */';
		$expected_path = dirname( __DIR__, 2 ) . '/src/../build/sidebar-docking-gate.js';
		$this->stub_filesystem( $gate_script, $expected_path );

		ob_start();
		$this->preservation->print_sidebar_docking_gate_script();
		$this->assertStringContainsString( $gate_script, ob_get_clean() );
	}

	/**
	 * Tests that the shell is still pre-rendered on an editor screen when
	 * fullscreen mode is on (the default), where the chat docks.
	 */
	public function test_pre_renders_on_fullscreen_editor() {
		$this->enable_preservation();
		$this->cache_open_state( true );
		$GLOBALS['pagenow'] = 'site-editor.php';
		$this->set_fullscreen_preference( 'core/edit-site', true );

		$result = $this->preservation->add_preopen_body_classes( 'foo bar' );

		$this->assertStringContainsString( self::SIDEBAR_OPEN_CLASS, $result );
	}
}
