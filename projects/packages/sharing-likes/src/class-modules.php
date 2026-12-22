<?php
/**
 * Loads the reader engagement modules (Sharing, Likes, Comment Likes, Comments, Gravatar Hovercards) from this package.
 *
 * @package automattic/jetpack-sharing-likes
 */

namespace Automattic\Jetpack\Sharing_Likes;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Modules as Jetpack_Modules;

/**
 * The module code lives here so any plugin bundling this package can run it.
 *
 * The Jetpack plugin keeps a header-only `modules/<slug>.php` for each, which calls load().
 * A standalone plugin, such as Jetpack Social, calls init_standalone() instead.
 */
final class Modules {

	/**
	 * Module slug => whether it needs a site connection to work.
	 */
	const MODULES = array(
		'sharedaddy'          => false,
		'likes'               => true,
		'comment-likes'       => true,
		'comments'            => true,
		'gravatar-hovercards' => false,
	);

	/**
	 * Whether init_standalone() already ran in this request.
	 *
	 * @var bool
	 */
	private static $standalone = false;

	/**
	 * Load one module's code. Safe to call more than once.
	 *
	 * @param string $slug Module slug, a key of MODULES.
	 */
	public static function load( string $slug ): void {
		if ( isset( self::MODULES[ $slug ] ) ) {
			require_once self::path( $slug . '.php' ); // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath -- Modules::path() returns an absolute path.
		}
	}

	/**
	 * Absolute path to a file under this package's `modules/` folder.
	 *
	 * @param string $relative Path relative to `modules/`, such as `sharedaddy/sharing-service.php`.
	 */
	public static function path( string $relative ): string {
		return dirname( __DIR__ ) . '/modules/' . ltrim( $relative, '/' );
	}

	/**
	 * URL of a file under this package's `modules/` folder.
	 *
	 * @param string $relative Path relative to `modules/`, such as `sharedaddy/amp-sharing.css`.
	 */
	public static function url( string $relative ): string {
		return plugins_url( 'modules/' . ltrim( $relative, '/' ), self::package_file() );
	}

	/**
	 * The file get_file_url_for_environment() resolves module asset paths against.
	 */
	public static function package_file(): string {
		return dirname( __DIR__ ) . '/composer.json';
	}

	/**
	 * Register the modules with a standalone plugin and load the active ones when Jetpack is absent.
	 */
	public static function init_standalone(): void {
		if ( self::$standalone ) {
			return;
		}
		self::$standalone = true;

		add_filter( 'jetpack_get_available_standalone_modules', array( __CLASS__, 'add_standalone_modules' ) );
		add_action( 'init', array( __CLASS__, 'register_social_logos' ) );

		// Priority 100 matches when the Jetpack plugin loads its own modules.
		if ( did_action( 'plugins_loaded' ) ) {
			self::maybe_load_standalone();
		} else {
			add_action( 'plugins_loaded', array( __CLASS__, 'maybe_load_standalone' ), 100 );
		}
	}

	/**
	 * Load the active modules, unless the Jetpack plugin is here to do it.
	 *
	 * @internal Public only so init_standalone() can hook it.
	 */
	public static function maybe_load_standalone(): void {
		if ( class_exists( 'Jetpack', false ) ) {
			return;
		}

		$modules   = new Jetpack_Modules();
		$connected = ( new Connection_Manager() )->is_connected();

		foreach ( self::MODULES as $slug => $requires_connection ) {
			if ( $requires_connection && ! $connected ) {
				continue;
			}
			if ( $modules->is_active( $slug ) ) {
				self::load( $slug );
			}
		}
	}

	/**
	 * Register the icon font the sharing buttons use, which the Jetpack plugin registers otherwise.
	 *
	 * @internal Public only so init_standalone() can hook it.
	 */
	public static function register_social_logos(): void {
		if ( wp_style_is( 'social-logos', 'registered' ) ) {
			return;
		}
		wp_register_style(
			'social-logos',
			plugins_url( 'build/social-logos/social-logos.css', self::package_file() ),
			array(),
			Initializer::PACKAGE_VERSION
		);
	}

	/**
	 * Add the modules to those a standalone plugin can switch on.
	 *
	 * @internal Public only so init_standalone() can hook it.
	 *
	 * @param string[] $modules Module slugs.
	 * @return string[]
	 */
	public static function add_standalone_modules( $modules ) {
		return array_values( array_unique( array_merge( (array) $modules, array_keys( self::MODULES ) ) ) );
	}
}
