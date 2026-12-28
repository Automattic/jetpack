<?php
/**
 * Sidebar Open Preservation file.
 *
 * @package automattic/jetpack-agents-manager
 */

namespace Automattic\Jetpack\Agents_Manager;

/**
 * Preserves the Agents Manager sidebar-open body classes across full wp-admin
 * navigations so the next page load can pre-apply them server-side (avoiding a
 * flicker before the React app boots).
 *
 * The open state comes from Open_State_Store::get_cached(), and the pre-render only
 * runs when the Agents Manager app is actually loading on this request — so the
 * pre-rendered shell is always reconciled by the app that mounts to manage it,
 * never left orphaned.
 *
 * The server can know the persisted "open && docked" preference, but not the
 * live viewport width or the editor's fullscreen mode. So a tiny synchronous
 * gate script is printed on `in_admin_header` (before the content paints) to
 * re-evaluate the real dock gates and strip the pre-rendered classes when the
 * chat will actually float — pre-paint, so there is no flash.
 */
class Sidebar_Open_Preservation {
	/**
	 * Class instance.
	 *
	 * @var Sidebar_Open_Preservation
	 */
	private static $instance;

	/**
	 * Body class marking the docked sidebar shell.
	 *
	 * @var string
	 */
	private const SIDEBAR_CONTAINER_CLASS = 'agents-manager-sidebar-container';

	/**
	 * Body class marking the sidebar as open.
	 *
	 * @var string
	 */
	private const SIDEBAR_OPEN_CLASS = 'agents-manager-sidebar-container--sidebar-open';

	/**
	 * Creates instance.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
	}

	/**
	 * Sidebar_Open_Preservation constructor.
	 */
	public function __construct() {
		// Run last so our class sits at the end of the `admin_body_class` list. Otherwise
		// a later filter could append its class without a leading space and glue it onto
		// ours, breaking the CSS selector that pre-opens the sidebar.
		add_filter( 'admin_body_class', array( $this, 'add_preopen_body_classes' ), PHP_INT_MAX );

		// Reconcile the pre-rendered shell against the live dock gates before
		// the page content paints.
		add_action( 'in_admin_header', array( $this, 'print_sidebar_docking_gate_script' ) );
	}

	/**
	 * Inject pre-open assistant classes in initial admin body markup.
	 *
	 * @param string $classes Existing admin body classes.
	 * @return string
	 */
	public function add_preopen_body_classes( string $classes ): string {
		if ( ! $this->should_pre_render_docked_shell() ) {
			return $classes;
		}

		$body_classes_with_sidebar_classes = implode(
			' ',
			array_filter(
				array(
					$classes,
					self::SIDEBAR_CONTAINER_CLASS,
					self::SIDEBAR_OPEN_CLASS,
				)
			)
		);

		return ' ' . $body_classes_with_sidebar_classes . ' ';
	}

	/**
	 * Print the synchronous sidebar-docking reconciliation script.
	 *
	 * Only emitted when the docked shell was pre-rendered. Because we optimistically
	 * inject the docked sidebar body classes, this script reconciles the gates that
	 * the React hook applies and removes those classes so the chat floats instead.
	 *
	 * The script lives in src/js/sidebar-docking-gate.ts and is inlined (not
	 * referenced via `src`) on purpose: it must run render-blocking before paint,
	 * and a same- or cross-origin fetch would add latency to that blocking window.
	 * Reading the bundled file and printing it inline keeps it a real, lintable JS
	 * file with zero request cost.
	 *
	 * @return void
	 */
	public function print_sidebar_docking_gate_script() {
		if ( ! $this->should_pre_render_docked_shell() ) {
			return;
		}

		global $wp_filesystem;

		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$script_path = __DIR__ . '/../build/sidebar-docking-gate.js';

		if ( empty( $wp_filesystem ) || ! $wp_filesystem->exists( $script_path ) ) {
			return;
		}

		$script = $wp_filesystem->get_contents( $script_path );
		if ( ! is_string( $script ) || '' === $script ) {
			return;
		}

		wp_print_inline_script_tag( $script );
	}

	/**
	 * Whether the docked-open shell should be pre-rendered on this request.
	 *
	 * True only when the app is loading (so it will take over the shell once
	 * mounted) and the cached state is both open and docked — the only state
	 * that reshapes the admin layout. A cold session (no cache), a closed
	 * sidebar, or a floating (undocked) chat all pre-render nothing.
	 *
	 * @return bool
	 */
	private function should_pre_render_docked_shell(): bool {
		if ( ! $this->should_preserve_sidebar_open_state() ) {
			return false;
		}

		$state = Open_State_Store::get_cached();

		return $state && true === $state['agents_manager_open'] && true === $state['agents_manager_docked'];
	}

	/**
	 * Whether sidebar open preservation should run for this request.
	 *
	 * Gated on the same decision that loads the app (its active variant), so the
	 * pre-rendered shell only appears where the app will mount to reconcile it.
	 *
	 * @return bool
	 */
	private function should_preserve_sidebar_open_state(): bool {
		$variant = Agents_Manager::get_active_variant();
		if ( null === $variant ) {
			return false;
		}

		/**
		 * Filters whether the open sidebar is pre-rendered for the active variant.
		 *
		 * An integration whose variant mounts no app to reconcile the pre-rendered shell returns false.
		 *
		 * @since $$next-version$$
		 *
		 * @param bool   $should_pre_render Whether to pre-render the open sidebar. Default true.
		 * @param string $variant           The active variant.
		 */
		return (bool) apply_filters( 'agents_manager_should_pre_render_sidebar', true, $variant );
	}
}
