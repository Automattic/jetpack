<?php
/**
 * Prints the script that talks to the app around the frame.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

/**
 * Inline and first in <head>, so it takes the token out of the address before any other script can read it.
 * Also printed for a refused token, and for a framed page that lost its token, so the app knows to reload.
 */
class View_Token_Frame_Script {
	/**
	 * Whether the script is out.
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * Hooks the script.
	 */
	public static function init(): void {
		add_action( 'wp_head', array( __CLASS__, 'print_script' ), -1000 );
		// Templates without wp_head(), such as some Coming Soon pages.
		add_action( 'wp_footer', array( __CLASS__, 'print_script' ), 1 );
	}

	/**
	 * Clears state, for tests.
	 */
	public static function reset(): void {
		self::$printed = false;
	}

	/**
	 * The state the app gets: valid, missing, or why the token was refused.
	 *
	 * @return string
	 */
	public static function state(): string {
		if ( ! View_Token_Request::has_token() ) {
			return 'missing';
		}
		return View_Token_Request::is_valid() ? 'valid' : View_Token_Request::error_code();
	}

	/**
	 * Lightweight WordPress page context for valid-token previews, used by future click-to-edit / annotation tools.
	 *
	 * @return array{postId: int|null, postType: string|null, isBlockTheme: bool}|null
	 */
	public static function page_context(): ?array {
		if ( ! View_Token_Request::is_valid() ) {
			return null;
		}
		$singular  = function_exists( 'is_singular' ) && is_singular();
		$post_id   = $singular && function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
		$post_type = $post_id > 0 && function_exists( 'get_post_type' ) ? get_post_type( $post_id ) : false;
		return array(
			'postId'       => $post_id > 0 ? $post_id : null,
			'postType'     => is_string( $post_type ) && '' !== $post_type ? $post_type : null,
			'isBlockTheme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
		);
	}

	/**
	 * Prints the script once, on requests with a token or a framed page locked out of the site.
	 */
	public static function print_script(): void {
		if ( self::$printed || ( ! View_Token_Request::has_token() && ! View_Token_Request::is_locked_in_frame() ) ) {
			return;
		}
		self::$printed = true;
		$config        = array(
			'param'        => View_Token_Request::PARAM,
			'state'        => self::state(),
			'expires'      => View_Token_Request::claims()['exp'] ?? null,
			'allowedHosts' => View_Token_Request::frame_ancestors(),
		);
		$wp_context    = self::page_context();
		if ( null !== $wp_context ) {
			$config['wp'] = $wp_context;
		}
		if ( View_Token_Request::is_valid() ) {
			$inspector = View_Token_Request::inspector_script();
			if ( array() !== $inspector ) {
				$config['inspector'] = $inspector;
			}
		}
		$js   = (string) file_get_contents( __DIR__ . '/frame.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$slot = '/* wpcom-view-token-config */ {}';
		if ( false === strpos( $js, $slot ) ) {
			return;
		}
		// Passed in rather than set on window, so nothing on the page can read or replace it first.
		$js = str_replace( $slot, (string) wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ), $js );
		// Through core, so a site with a nonce-based policy can add its nonce with wp_inline_script_attributes.
		wp_print_inline_script_tag( $js, array( 'id' => 'wpcom-view-token-frame' ) );
	}
}
