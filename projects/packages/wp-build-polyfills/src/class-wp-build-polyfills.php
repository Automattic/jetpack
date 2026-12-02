<?php
/**
 * Polyfill registration for Core packages missing or incomplete in the WordPress versions Jetpack supports.
 *
 * On WordPress 7.0, wp-private-apis replaces Core's copy, whose allowlist rejects packages the dashboards
 * bundle. @wordpress/widget-primitives fills in for Core before 7.2 and replaces Core's copy from 7.2.
 *
 * @package automattic/jetpack-wp-build-polyfills
 */

namespace Automattic\Jetpack\WP_Build_Polyfills;

/**
 * Registers polyfill scripts and modules for WordPress Core packages.
 */
class WP_Build_Polyfills {

	/**
	 * Available polyfill handles for classic scripts.
	 */
	const SCRIPT_HANDLES = array( 'wp-private-apis' );

	/**
	 * Available polyfill module IDs.
	 */
	const MODULE_IDS = array( '@wordpress/widget-primitives' );

	/**
	 * Minimum Gutenberg plugin version known to ship a private-apis allowlist
	 * that includes the dashboard packages used by this package's current build.
	 */
	const GUTENBERG_PRIVATE_APIS_MIN_VERSION = '23.5.0';

	/**
	 * Minimum Gutenberg plugin version whose widget-primitives script module ships
	 * every export our bundles import at module scope: `HostLink` for
	 * widget-dashboard >= 0.8.0 (Gutenberg PR #82952, 24.1.0), `useWidgetActions`
	 * for Premium Analytics (widget-primitives 0.9.0, first released in 24.2.0), and
	 * `useWidgetIdentity` for Premium Analytics (Gutenberg PR #85729, 24.4.0).
	 */
	const GUTENBERG_WIDGET_PRIMITIVES_MIN_VERSION = '24.4.0';

	/**
	 * Global holding the bundled package version each polyfilled module was registered from.
	 *
	 * Shared across the package copies the active plugins bundle, so a newer copy can replace
	 * an older registration and an older copy leaves a newer one alone.
	 */
	const MODULE_VERSIONS_GLOBAL = 'jetpack_wp_build_polyfills_module_versions';

	/**
	 * Tracks which polyfills have been requested and by which consumers.
	 *
	 * Keys are polyfill handles/module IDs, values are arrays of consumer names.
	 *
	 * @var array<string, string[]>
	 */
	private static $requested = array();

	/**
	 * Whether registration has already run, or been hooked to wp_default_scripts.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * The WordPress version below which force-replacements are applied.
	 * When multiple consumers call register() with different thresholds,
	 * the highest threshold wins (most conservative approach).
	 *
	 * @var string
	 */
	private static $wp_version_threshold = '7.0';

	/**
	 * Overrides the build directory. Test seam, null in production.
	 *
	 * @var string|null
	 */
	private static $build_dir_override = null;

	/**
	 * Register polyfill scripts and modules.
	 *
	 * Call this early (e.g. during plugin load) — it hooks into wp_default_scripts
	 * at priority 20 so Core (default) and Gutenberg (priority 10) register first.
	 *
	 * When multiple consumers call this method with different thresholds, the
	 * highest threshold wins (most conservative — polyfills active on more versions).
	 * Handles not in SCRIPT_HANDLES or MODULE_IDS are ignored, including ones earlier versions polyfilled.
	 *
	 * Every call also arms WP_Build_Admin_Frame for the request, which keeps the boot
	 * single-page layout in step with the wp-admin frame on every wp-build page.
	 * Each call adds the site-data preload filter for its supplied wp-build pages.
	 *
	 * @param string      $consumer             A unique identifier for the consumer (e.g. plugin slug).
	 * @param string[]    $polyfills            List of polyfill handles/module IDs to register.
	 *                                          Use class constants SCRIPT_HANDLES and MODULE_IDS for reference.
	 * @param string|null $wp_version_threshold The WordPress version below which force-replacements
	 *                                          are applied. Null leaves the shared threshold unchanged.
	 * @param array[]     $pages                wp-build pages, each with a 'slug' and an optional 'prefix'
	 *                                          matching wpPlugin.name (defaults to 'gutenberg').
	 */
	public static function register( $consumer, $polyfills, $wp_version_threshold = null, $pages = array() ) {
		WP_Build_Admin_Frame::register();

		foreach ( $pages as $page ) {
			if ( ! is_array( $page ) || ! isset( $page['slug'] ) || ! is_string( $page['slug'] ) || '' === $page['slug'] ) {
				continue;
			}
			add_filter( self::page_filter( $page, 'wp_admin_preload_paths' ), array( __CLASS__, 'add_site_data_preload' ) );
		}

		$added = array();
		foreach ( $polyfills as $handle ) {
			if ( ! in_array( $handle, self::SCRIPT_HANDLES, true ) && ! in_array( $handle, self::MODULE_IDS, true ) ) {
				continue;
			}

			if ( ! isset( self::$requested[ $handle ] ) ) {
				self::$requested[ $handle ] = array();
				$added[]                    = $handle;
			}
			if ( ! in_array( $consumer, self::$requested[ $handle ], true ) ) {
				self::$requested[ $handle ][] = $consumer;
			}
		}

		$raised = null !== $wp_version_threshold && version_compare( $wp_version_threshold, self::$wp_version_threshold, '>' );
		if ( $raised ) {
			self::$wp_version_threshold = $wp_version_threshold;
		}

		$package_root = dirname( __DIR__ );
		$build_dir    = self::$build_dir_override ?? $package_root . '/build';
		$base_file    = $package_root . '/composer.json';

		if ( self::$hooked ) {
			// Registration already ran, so apply this call's new polyfills and raised threshold to it.
			if ( ( $raised || $added ) && did_action( 'wp_default_scripts' ) ) {
				self::register_scripts( wp_scripts(), $build_dir, $base_file, self::$wp_version_threshold );
				self::register_modules( $build_dir, $base_file, $added );
			}
			return;
		}
		self::$hooked = true;

		// `wp_default_scripts` fires when `wp_scripts()` creates the WP_Scripts singleton, and again on
		// `init` if it was created before then. Once it has fired (common on admin requests by
		// `admin_menu`), a hook added now may never run, so register synchronously instead.
		if ( did_action( 'wp_default_scripts' ) ) {
			self::register_scripts( wp_scripts(), $build_dir, $base_file, self::$wp_version_threshold );
			self::register_modules( $build_dir, $base_file );
			return;
		}

		add_action(
			'wp_default_scripts',
			function ( $scripts ) use ( $build_dir, $base_file ) {
				self::register_scripts( $scripts, $build_dir, $base_file, self::$wp_version_threshold );
				self::register_modules( $build_dir, $base_file );
			},
			20
		);
	}

	/**
	 * Construct a wp-build page's filter name.
	 *
	 * @param array  $page   Page slug and optional plugin prefix.
	 * @param string $suffix Filter suffix.
	 * @return string Filter name.
	 */
	private static function page_filter( $page, $suffix ) {
		$prefix = $page['prefix'] ?? 'gutenberg';
		if ( '' === $prefix ) {
			$prefix = 'gutenberg';
		}
		return str_replace( '-', '_', $prefix . '_' . $page['slug'] ) . '_' . $suffix;
	}

	/**
	 * Add the site-data request used by WordPress 7.1.
	 *
	 * @since 0.8.0
	 * @param array $paths REST API paths to preload.
	 * @return array REST API paths to preload.
	 */
	public static function add_site_data_preload( $paths ) {
		// Keep site data preloaded until no supported WordPress uses the 7.1 field list.
		// https://github.com/WordPress/gutenberg/pull/86185 keeps routes available after failure but does not change the list.
		$path = '/?_fields=description,gmt_offset,home,image_max_bit_depth,image_sizes,image_size_threshold,image_strip_meta,name,site_icon,site_icon_url,site_logo,timezone_string,url,page_for_posts,page_on_front,show_on_front';
		if ( ! in_array( $path, $paths, true ) ) {
			$paths[] = $path;
		}
		return $paths;
	}

	/**
	 * Get the map of requested polyfills and their consumers.
	 *
	 * @return array<string, string[]> Keys are polyfill handles/module IDs, values are consumer names.
	 */
	public static function get_consumers() {
		return self::$requested;
	}

	/**
	 * Register polyfill classic scripts.
	 *
	 * @param \WP_Scripts $scripts               The WP_Scripts instance.
	 * @param string      $build_dir             Absolute path to the build directory.
	 * @param string      $base_file             File path for plugins_url() computation.
	 * @param string      $wp_version_threshold  WP version below which force-replacements apply.
	 */
	private static function register_scripts( $scripts, $build_dir, $base_file, $wp_version_threshold ) {
		// Force-replace only when Core's bundled scripts are incomplete and
		// Gutenberg cannot be trusted to provide a compatible implementation.
		$gutenberg_version = defined( 'GUTENBERG_VERSION' ) ? GUTENBERG_VERSION : null;

		$polyfills = array(
			'wp-private-apis' => array(
				'path'                  => 'private-apis',
				'force_threshold'       => '7.1',
				'gutenberg_min_version' => self::GUTENBERG_PRIVATE_APIS_MIN_VERSION,
				// WP 7.0's private-apis allowlist rejects @wordpress/widget-dashboard,
				// which Premium Analytics bundles. Active Gutenberg is only a safe
				// substitute once its allowlist includes the dashboard packages too.
			),
		);

		foreach ( $polyfills as $handle => $data ) {
			if ( ! isset( self::$requested[ $handle ] ) ) {
				continue;
			}

			$asset_file = $build_dir . '/scripts/' . $data['path'] . '/index.asset.php';

			if ( ! file_exists( $asset_file ) ) {
				continue;
			}

			$src = plugins_url( 'build/scripts/' . $data['path'] . '/index.js', $base_file );

			// Already ours from an earlier register() call; replacing it would drop anything attached since.
			$registered = $scripts->query( $handle, 'registered' );
			if ( $registered && $src === $registered->src ) {
				continue;
			}

			$force_threshold = $data['force_threshold'];
			if ( version_compare( $wp_version_threshold, $force_threshold, '>' ) ) {
				$force_threshold = $wp_version_threshold;
			}

			$force = ! self::is_gutenberg_version_safe( $data['gutenberg_min_version'], $gutenberg_version )
				&& version_compare( $GLOBALS['wp_version'] ?? '0', $force_threshold, '<' );

			if ( ! $force && $scripts->query( $handle, 'registered' ) ) {
				continue;
			}

			// Deregister first when forcing replacement of an existing registration.
			// `remove()` drops everything Core set up alongside the src — notably
			// `$args` (Core registers package scripts with `1`, i.e. in the footer)
			// and the registered translations. Both are restored after `add()` so
			// the replacement is a drop-in for the registration it displaces.
			$replaced = null;
			if ( $force && $scripts->query( $handle, 'registered' ) ) {
				$replaced = $scripts->registered[ $handle ];
				$scripts->remove( $handle );
			}

			$asset = require $asset_file;

			$scripts->add(
				$handle,
				$src,
				$asset['dependencies'],
				$asset['version'],
				// Match Core's `wp_default_packages_scripts()`, which registers every
				// `wp-*` package script in the footer.
				null !== $replaced ? $replaced->args : 1
			);

			if ( null !== $replaced && null !== $replaced->textdomain ) {
				$scripts->set_translations( $handle, $replaced->textdomain, $replaced->translations_path );
			} elseif ( in_array( 'wp-i18n', $asset['dependencies'], true ) ) {
				// Same rule Core applies when registering its own package scripts.
				// Translations resolve via `{locale}-{handle}.json`, which is keyed
				// by handle, so the polyfill's own src path does not break the lookup.
				$scripts->set_translations( $handle );
			}
		}
	}

	/**
	 * Check whether the active Gutenberg plugin can satisfy a forced script.
	 *
	 * @param string|null $minimum_version   Minimum Gutenberg version required for the script, or null when any active Gutenberg is sufficient.
	 * @param string|null $gutenberg_version Active Gutenberg version, or null when Gutenberg is inactive.
	 * @return bool True when Gutenberg is active and new enough.
	 */
	private static function is_gutenberg_version_safe( $minimum_version, $gutenberg_version ) {
		if ( null === $gutenberg_version ) {
			return false;
		}

		if ( null === $minimum_version ) {
			return true;
		}

		return version_compare( $gutenberg_version, $minimum_version, '>=' );
	}

	/**
	 * Register polyfill script modules.
	 *
	 * Calls to wp_register_script_module() silently ignore duplicate registrations (first wins), so an
	 * already registered module is left alone unless it is known to be too old for this package's
	 * current build: Gutenberg's copy below the minimum version, another plugin's copy of this
	 * package bundling an older package version, or Core's own copy of a module the bundled build
	 * must serve. Those are replaced.
	 *
	 * @param string        $build_dir  Absolute path to the build directory.
	 * @param string        $base_file  File path for plugins_url() computation.
	 * @param string[]|null $module_ids Only these requested module IDs, or null for all of them.
	 */
	private static function register_modules( $build_dir, $base_file, $module_ids = null ) {
		if ( ! function_exists( 'wp_register_script_module' ) ) {
			return;
		}

		$gutenberg_version = defined( 'GUTENBERG_VERSION' ) ? GUTENBERG_VERSION : null;

		if ( ! isset( $GLOBALS[ self::MODULE_VERSIONS_GLOBAL ] ) || ! is_array( $GLOBALS[ self::MODULE_VERSIONS_GLOBAL ] ) ) {
			$GLOBALS[ self::MODULE_VERSIONS_GLOBAL ] = array();
		}
		$registered_versions = &$GLOBALS[ self::MODULE_VERSIONS_GLOBAL ];

		$modules = array(
			'widget-primitives' => array(
				// Gutenberg re-registers Core's script modules with its own copies, and
				// older ones lack exports the dashboard imports at module scope. The
				// replacement only adds exports, so Gutenberg's own consumers keep working.
				'gutenberg_min_version' => self::GUTENBERG_WIDGET_PRIMITIVES_MIN_VERSION,
				// Outside a supported Gutenberg the newest bundled copy wins, over Core's
				// registration as well as over another plugin's older copy.
				'newest_copy_wins'      => true,
			),
		);

		foreach ( $modules as $name => $data ) {
			$module_id = '@wordpress/' . $name;

			if ( ! isset( self::$requested[ $module_id ] ) ) {
				continue;
			}

			if ( null !== $module_ids && ! in_array( $module_id, $module_ids, true ) ) {
				continue;
			}

			$asset_file = $build_dir . '/modules/' . $name . '/index.asset.php';

			if ( ! file_exists( $asset_file ) ) {
				continue;
			}

			$asset = require $asset_file;

			$gutenberg_too_old = isset( $data['gutenberg_min_version'] )
				&& null !== $gutenberg_version
				&& ! self::is_gutenberg_version_safe( $data['gutenberg_min_version'], $gutenberg_version );

			// Builds without `package_version` predate it and count as older than any that does.
			$version = $asset['package_version'] ?? null;
			$replace = $gutenberg_too_old;
			$record  = false;

			if ( ! empty( $data['newest_copy_wins'] ) ) {
				// From WP 7.2 Core ships its own copy, built from Gutenberg's wp/X branch and so
				// behind the bundled one: 7.2 carries 0.10.0, which has no `useWidgetIdentity`.
				// Only Core's is displaced, by its src; nothing exposes the version behind another.
				$registered = wp_script_modules()->get_registered( $module_id );
				$is_core    = null !== $registered && str_starts_with( $registered['src'], includes_url() );

				if ( ! $is_core && array_key_exists( $module_id, $registered_versions ) ) {
					$current = $registered_versions[ $module_id ];
					if ( null === $version || ( null !== $current && version_compare( $version, $current, '<=' ) ) ) {
						continue;
					}
					$replace = true;
					$record  = true;
				} else {
					// A copy released before this check records its version even where Core had
					// already won the ID, so a recorded version cannot stand against Core's copy.
					$record  = $gutenberg_too_old || ( null === $gutenberg_version && ( null === $registered || $is_core ) );
					$replace = $record;
				}
			}

			if ( $replace ) {
				wp_deregister_script_module( $module_id );
			}

			wp_register_script_module(
				$module_id,
				plugins_url( 'build/modules/' . $name . '/index.js', $base_file ),
				$asset['module_dependencies'] ?? array(),
				$asset['version']
			);

			if ( $record ) {
				$registered_versions[ $module_id ] = $version;
			}
		}
	}
}
