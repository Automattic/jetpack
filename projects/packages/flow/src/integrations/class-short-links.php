<?php
/**
 * Shortens links to this site with Jetpack's WP.me Shortlinks.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Integrations;

use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Flow\Catalog;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Status;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * A wp.me link holds the IDs of a site and a post, so only links to this site's own content can be shortened.
 */
class Short_Links {

	const ACTION = 'shorten_urls';

	const MODULE = 'shortlinks';

	/**
	 * Whether the action can be used, and what to set up first, as keys of the action.
	 *
	 * @return array{available:bool,requires?:string,hidden?:bool,needs?:string,setup?:string,module?:string}
	 */
	public static function status() {
		if ( ! class_exists( 'Jetpack' ) ) {
			return array(
				'available' => false,
				'requires'  => 'jetpack',
				'hidden'    => 'missing' === Catalog::plugin_status( Catalog::plugins()['jetpack']['file'] ),
			);
		}
		return self::jetpack_status();
	}

	/**
	 * What to set up in an active Jetpack, one thing at a time.
	 *
	 * @return array See status().
	 */
	public static function jetpack_status() {
		if ( ( new Status() )->is_offline_mode() ) {
			return array(
				'available' => false,
				'needs'     => __( 'Jetpack, which is in Offline Mode', 'jetpack-flow-pkg' ),
			);
		}
		// The module cannot be turned on before the site is connected.
		if ( ! ( new Manager() )->is_connected() ) {
			return array(
				'available' => false,
				'needs'     => __( 'Jetpack to be connected to WordPress.com', 'jetpack-flow-pkg' ),
				'setup'     => 'connection',
			);
		}
		if ( ! ( new Modules() )->is_active( self::MODULE ) ) {
			return array(
				'available' => false,
				'needs'     => __( 'WP.me Shortlinks, a feature of Jetpack that is off', 'jetpack-flow-pkg' ),
				'setup'     => 'module',
				'module'    => self::MODULE,
			);
		}
		return array( 'available' => true );
	}

	/**
	 * Shorten every link in a text that leads to this site's content. Other links stay as they are.
	 *
	 * @param string $text Text.
	 * @return array{short_text:string}|\WP_Error
	 */
	public static function shorten( $text ) {
		if ( ! function_exists( 'wpme_get_shortlink' ) ) {
			return new \WP_Error( 'shortlinks_off', __( 'WP.me Shortlinks is not active in Jetpack.', 'jetpack-flow-pkg' ) );
		}
		$short = preg_replace_callback(
			'~https?://[^\s<>"\'“”‘’«»]+~iu',
			static function ( $found ) {
				// A full stop or bracket after a link belongs to the sentence.
				$url = rtrim( $found[0], '.,;:!?)]}*' );
				return self::short_url( $url ) . substr( $found[0], strlen( $url ) );
			},
			$text
		);
		return array( 'short_text' => $short ?? $text );
	}

	/**
	 * The wp.me link for a URL.
	 *
	 * @param string $url URL.
	 * @return string The same URL when it has no shorter one.
	 */
	private static function short_url( $url ) {
		if ( self::bare( $url ) === self::bare( home_url() ) ) {
			$short = wpme_get_shortlink( 0, 'blog' );
		} else {
			$id = url_to_postid( $url );
			// Anything extra, such as a campaign or an anchor, would be lost.
			$is_whole = $id && in_array( self::bare( $url ), array( self::bare( get_permalink( $id ) ), self::bare( home_url( "?p=$id" ) ), self::bare( home_url( "?page_id=$id" ) ) ), true );
			// Without slugs, so that the link keeps working when the slug changes.
			$short = $is_whole && is_post_publicly_viewable( $id ) ? wpme_get_shortlink( $id, 'post', false ) : '';
		}
		return '' !== $short && strlen( $short ) < strlen( $url ) ? $short : $url;
	}

	/**
	 * A URL without the parts that can differ between links to the same page.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function bare( $url ) {
		$bare = (string) preg_replace( '~^https?://(www\.)?~i', '', $url );
		return untrailingslashit( str_replace( '/?', '?', $bare ) );
	}
}
