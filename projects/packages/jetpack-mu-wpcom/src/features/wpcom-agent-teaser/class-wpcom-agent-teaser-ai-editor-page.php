<?php
/**
 * WordPress Agent teaser: the "AI Editor" item under Appearance, and the page it opens, for Free
 * sites in the experiment. Paid sites get the real item from the Big Sky plugin, which does not load here.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

require_once __DIR__ . '/../../common/class-wpcom-wp-build-page.php';
// The audience helper lives in the AI Launchpad feature, which a different loader method loads.
require_once __DIR__ . '/../ai-launchpad/helpers.php';

/**
 * Registers the AI Editor page and its wp-build assets.
 */
class WPCOM_Agent_Teaser_AI_Editor_Page extends WPCOM_WP_Build_Page {

	/**
	 * Admin page slug. With wp-build's `-wp-admin` suffix on the page name, the page's scripts load on its
	 * address under Appearance too: wp-build's other check wants the request on admin.php.
	 */
	const MENU_SLUG = 'wpcom-agent-teaser-ai-editor-wp-admin';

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
	 * Whether the page registers: on a wp-admin request, with the page built, for a user in the treatment.
	 *
	 * The Appearance item is itself a touchpoint, so the experiment, checked last, assigns an eligible administrator
	 * on any wp-admin page load. admin-ajax.php and admin-post.php load no page, so they are left out.
	 *
	 * @return bool
	 */
	public static function should_register() {
		return is_admin()
			&& ! wp_doing_ajax()
			&& 'admin-post.php' !== ( $GLOBALS['pagenow'] ?? '' )
			&& static::has_build()
			&& \WPCOM_Agent_Teaser::is_treatment();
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
	 * The state the page's boot script reads: the arm its Tracks events record and whether an Automattician records them, the
	 * upgrade link, and the teaser's video, poster and tour links.
	 *
	 * @return array{variation: string, isA11n: bool, upgradeUrl: string, videoUrl: string, posterUrl: string, tourUrl: string}
	 */
	public static function get_initial_state() {
		$content = \WPCOM_Agent_Teaser::get_content();

		return array(
			'variation'  => \WPCOM_Agent_Teaser::TREATMENT,
			'isA11n'     => wpcom_ai_launchpad_is_a11n(),
			'upgradeUrl' => \WPCOM_Agent_Teaser::get_upgrade_url(
				'agent-discovery-ai-editor',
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

		// By row, as add_submenu_page() counts them, not by the submenu's own keys.
		foreach ( array_values( $submenu[ static::PARENT_SLUG ] ?? array() ) as $index => $item ) {
			if ( str_starts_with( $item[2], 'site-editor.php' ) ) {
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
