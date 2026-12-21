<?php
/**
 * WordPress Agent teaser: the "AI Editor" item under Appearance, and the page it opens, for Free
 * sites in the experiment. Paid sites get the real item from the Big Sky plugin, which does not load here.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

require_once __DIR__ . '/../../common/class-wpcom-wp-build-page.php';

/**
 * Registers the AI Editor page and its wp-build assets.
 */
class WPCOM_Agent_Teaser_AI_Editor_Page extends WPCOM_WP_Build_Page {

	/**
	 * Admin page slug, which stays in the page URL.
	 */
	const MENU_SLUG = 'wpcom-ai-editor';

	/**
	 * As declared in routes/wpcom-agent-teaser-ai-editor/package.json.
	 */
	const WP_BUILD_PAGE = 'wpcom-agent-teaser-ai-editor';

	/**
	 * Appearance.
	 */
	const PARENT_SLUG = 'themes.php';

	/**
	 * Global the page's boot script reads get_initial_state() from.
	 */
	const INITIAL_STATE_VAR = 'wpcomAgentTeaserAiEditorInitialState';

	/**
	 * The page records its view and upgrade clicks in Tracks.
	 */
	const ENQUEUE_TRACKS = true;

	/**
	 * The upgrade link's `source`, for purchases started from the page.
	 */
	const SOURCE = 'agent-discovery-ai-editor';

	/**
	 * The `$pagenow` displaced by alias_screen_id().
	 *
	 * @var string|null
	 */
	private static $displaced_pagenow = null;

	/**
	 * Whether the page registers: on a wp-admin request, with the page built, for a user in the treatment.
	 *
	 * The Appearance item is itself a touchpoint, so the experiment, checked last, assigns an eligible administrator
	 * on a wp-admin request whether or not it renders the menu. Only admin-ajax.php, admin-post.php and
	 * async-upload.php are left out, as none loads a page: admin-post.php handles a form and redirects, and the other
	 * two run in the background, often many times a visit.
	 *
	 * @return bool
	 */
	public static function should_register() {
		return is_admin()
			&& ! wp_doing_ajax()
			&& ! in_array( $GLOBALS['pagenow'] ?? '', array( 'admin-post.php', 'async-upload.php' ), true )
			&& static::has_build()
			&& \WPCOM_Agent_Teaser::is_treatment();
	}

	/**
	 * Whether the current request targets this page: on themes.php, where core links its menu item, or on
	 * admin.php, which core also serves it on.
	 *
	 * @return bool
	 */
	public static function is_page_request() {
		if ( ! is_admin() || ! in_array( $GLOBALS['pagenow'] ?? '', array( static::PARENT_SLUG, 'admin.php' ), true ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check; no form data is processed.
		return isset( $_GET['page'] ) && static::MENU_SLUG === sanitize_text_field( wp_unslash( $_GET['page'] ) );
	}

	/**
	 * Make wp-build's enqueue check pass on the menu item's address. The check also wants the request on
	 * admin.php, where Jetpack serves its pages, and core links an Appearance item to themes.php, so `$pagenow`
	 * is aliased for the same pass as the screen ID.
	 *
	 * @return void
	 */
	public static function alias_screen_id() {
		parent::alias_screen_id();

		if ( static::owns_page() && static::PARENT_SLUG === ( $GLOBALS['pagenow'] ?? '' ) ) {
			self::$displaced_pagenow = $GLOBALS['pagenow'];
			$GLOBALS['pagenow']      = 'admin.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back in restore_screen_id().
		}
	}

	/**
	 * Put back the `$pagenow` displaced by alias_screen_id().
	 *
	 * @return void
	 */
	public static function restore_screen_id() {
		parent::restore_screen_id();

		if ( null !== self::$displaced_pagenow ) {
			$GLOBALS['pagenow']      = self::$displaced_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The request's own value.
			self::$displaced_pagenow = null;
		}
	}

	/**
	 * The page's own address, as its menu item links to it.
	 *
	 * @return string
	 */
	public static function get_page_url() {
		return admin_url( static::PARENT_SLUG . '?page=' . static::MENU_SLUG );
	}

	/**
	 * Boot the page. The redirect for a visit it can't serve is hooked ahead of the page's own checks, so it
	 * holds when the page does not register.
	 *
	 * @return void
	 */
	public static function init() {
		if ( static::is_page_request() ) {
			// WordPress 7.2 answers an unregistered page on wp_admin_page_not_found and never reaches admin_page_access_denied.
			add_action( 'wp_admin_page_not_found', array( static::class, 'redirect_to_site_editor' ) );
			add_action( 'admin_page_access_denied', array( static::class, 'redirect_to_site_editor' ) );
		}

		parent::init();
	}

	/**
	 * Sends a visit the page can't serve (the site upgraded or the experiment ended, then Back, history or the
	 * upgrade's cancel_to) to the Site Editor instead of core's "not allowed" screen.
	 *
	 * @return never
	 */
	public static function redirect_to_site_editor() {
		wp_safe_redirect( admin_url( 'site-editor.php' ) );
		exit;
	}

	/**
	 * The page title.
	 *
	 * @return string
	 */
	public static function get_page_title() {
		return __( 'AI Editor', 'jetpack-mu-wpcom' );
	}

	/**
	 * The menu entry's label.
	 *
	 * @return string
	 */
	public static function get_menu_title() {
		return __( 'AI Editor', 'jetpack-mu-wpcom' );
	}

	/**
	 * The state the page's boot script reads: the upgrade link, and the teaser's video, poster and tour links.
	 *
	 * @return array{upgradeUrl: string, videoUrl: string, posterUrl: string, tourUrl: string}
	 */
	public static function get_initial_state() {
		$content = \WPCOM_Agent_Teaser::get_content();

		return array(
			'upgradeUrl' => \WPCOM_Agent_Teaser::get_upgrade_url(
				self::SOURCE,
				\WPCOM_Agent_Teaser::get_site_editor_return_url(),
				static::get_page_url()
			),
			'videoUrl'   => $content['video_url'],
			'posterUrl'  => $content['poster_url'],
			'tourUrl'    => $content['tour_url'],
		);
	}

	/**
	 * Directly above Editor, where paid sites have the real item, or last without one. Core registers Editor as
	 * `site-editor.php`, or `site-editor.php?p=/pattern` on a classic theme.
	 *
	 * @return int|null
	 */
	public static function get_menu_position() {
		global $submenu;

		// Every row counts, as add_submenu_page() counts them, even one without a slug.
		foreach ( array_values( $submenu[ static::PARENT_SLUG ] ?? array() ) as $index => $item ) {
			if ( str_starts_with( (string) ( $item[2] ?? '' ), 'site-editor.php' ) ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * Keep the page out of the Jetpack admin shell: it is not a Jetpack dashboard.
	 *
	 * @param array $members Member definitions keyed by admin page slug.
	 * @return array
	 */
	public static function add_admin_shell_member( $members ) {
		return $members;
	}
}

add_action( 'init', array( WPCOM_Agent_Teaser_AI_Editor_Page::class, 'init' ) );
