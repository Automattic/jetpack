<?php
/* HEADER */ // phpcs:ignore

/**
 * This class handles locating and caching all of the active plugins.
 */
class Plugins_Handler {
	/**
	 * The transient key for plugin paths.
	 */
	const TRANSIENT_KEY = 'jetpack_autoloader_plugin_paths';

	/**
	 * The locator for finding plugins in different locations.
	 *
	 * @var Plugin_Locator
	 */
	private $plugin_locator;

	/**
	 * The processor for transforming cached paths.
	 *
	 * @var Path_Processor
	 */
	private $path_processor;

	/**
	 * The constructor.
	 *
	 * @param Plugin_Locator $plugin_locator The locator for finding active plugins.
	 * @param Path_Processor $path_processor The processor for transforming cached paths.
	 */
	public function __construct( $plugin_locator, $path_processor ) {
		$this->plugin_locator = $plugin_locator;
		$this->path_processor = $path_processor;
	}

	/**
	 * Gets all of the active plugins we can find.
	 *
	 * @param bool $record_unknown When true, the current plugin will be marked as active and recorded when unknown.
	 *
	 * @return string[]
	 */
	public function get_active_plugins( $record_unknown ) {
		global $jetpack_autoloader_activating_plugins_paths;

		// How each plugin was found when an autoloader first saw it in the options: true when stored, false when only
		// a filter added it. This is shared because the options and filters can change before shutdown.
		global $jetpack_autoloader_option_plugins_paths;
		$jetpack_autoloader_option_plugins_paths = (array) $jetpack_autoloader_option_plugins_paths;

		// We're going to build a unique list of plugins from a few different sources
		// to find all of our "active" plugins. While we need to return an integer
		// array, we're going to use an associative array internally to reduce
		// the amount of time that we're going to spend checking uniqueness
		// and merging different arrays together to form the output.
		$active_plugins = array();

		// Make sure that plugins which have activated this request are considered as "active" even though
		// they probably won't be present in any option.
		if ( is_array( $jetpack_autoloader_activating_plugins_paths ) ) {
			foreach ( $jetpack_autoloader_activating_plugins_paths as $path ) {
				$active_plugins[ $path ] = $path;
			}
		}

		// These options contain all of the plugins that have been activated, for the site and for the network.
		$options = array( 'active_plugins' => false );
		if ( is_multisite() ) {
			$options['active_sitewide_plugins'] = true;
		}

		$added_by_filter = array();
		foreach ( $options as $option_name => $site_option ) {
			$added   = array();
			$plugins = $this->plugin_locator->find_using_option( $option_name, $site_option, $added );
			foreach ( $plugins as $path ) {
				$active_plugins[ $path ] = $path;
			}

			$added_by_filter                          = array_merge( $added_by_filter, (array) $added );
			$jetpack_autoloader_option_plugins_paths += array_fill_keys( array_diff( $plugins, (array) $added ), true );
		}

		// These actions contain plugins that are being activated/deactivated during this request.
		$plugins = $this->plugin_locator->find_using_request_action( array( 'activate', 'activate-selected', 'deactivate', 'deactivate-selected' ) );
		foreach ( $plugins as $path ) {
			$active_plugins[ $path ] = $path;
		}

		// When the current plugin isn't considered "active" there's a problem.
		// Since we're here, the plugin is active and currently being loaded.
		// We can support this case (mu-plugins and non-standard activation)
		// by adding the current plugin to the active list and marking it
		// as an unknown (activating) plugin. This also has the benefit
		// of causing a reset because the active plugins list has
		// been changed since it was saved in the global.
		$current_plugin = $this->plugin_locator->find_current_plugin();
		if ( $record_unknown && ! in_array( $current_plugin, $active_plugins, true ) ) {
			$active_plugins[ $current_plugin ]             = $current_plugin;
			$jetpack_autoloader_activating_plugins_paths[] = $current_plugin;
		}
		if ( $record_unknown && in_array( $current_plugin, $added_by_filter, true ) ) {
			$jetpack_autoloader_option_plugins_paths += array( $current_plugin => false );
		}

		// Transform the array so that we don't have to worry about the keys interacting with other array types later.
		return array_values( $active_plugins );
	}

	/**
	 * Gets the plugins that the next request needs to find in the cache.
	 *
	 * Those are mu-plugins, plugins loaded by code and plugins that a filter adds to an option or hides from it. Any
	 * other plugin stored in an option must not be cached, or it would still be loaded after its deactivation.
	 *
	 * A plugin that is deactivated after WordPress listed it, but before the first autoloader read the options, looks
	 * like one loaded by code. It is cached until the next request ends.
	 *
	 * @return string[]
	 */
	public function get_plugins_to_cache() {
		global $jetpack_autoloader_activating_plugins_paths, $jetpack_autoloader_option_plugins_paths;

		$plugins = array_merge(
			(array) $jetpack_autoloader_activating_plugins_paths,
			array_keys( (array) $jetpack_autoloader_option_plugins_paths, false, true ),
			$this->plugin_locator->find_added_by_filter( 'active_plugins' ),
			is_multisite() ? $this->plugin_locator->find_added_by_filter( 'active_sitewide_plugins', true ) : array(),
			$this->plugin_locator->find_using_request_action( array( 'activate', 'activate-selected' ) )
		);

		$plugins = array_diff(
			array_unique( $plugins ),
			array_keys( (array) $jetpack_autoloader_option_plugins_paths, true, true ),
			$this->plugin_locator->find_using_request_action( array( 'deactivate', 'deactivate-selected' ) )
		);
		if ( empty( $plugins ) ) {
			return array();
		}

		// A plugin that was unknown when it loaded may have been activated since.
		$plugins = array_diff( $plugins, $this->plugin_locator->find_using_stored_option( 'active_plugins' ) );
		if ( ! empty( $plugins ) && is_multisite() ) {
			$plugins = array_diff( $plugins, $this->plugin_locator->find_using_stored_option( 'active_sitewide_plugins', true ) );
		}

		// The paths should be sorted for easy comparisons with those loaded from the cache.
		sort( $plugins );

		return $plugins;
	}

	/**
	 * Indicates whether or not there is a cached plugin list, even an empty one.
	 *
	 * @return bool
	 */
	public function has_cache() {
		return is_array( get_transient( self::TRANSIENT_KEY ) );
	}

	/**
	 * Gets all of the cached plugins if there are any.
	 *
	 * @return string[]
	 */
	public function get_cached_plugins() {
		$cached = get_transient( self::TRANSIENT_KEY );
		if ( ! is_array( $cached ) || empty( $cached ) ) {
			return array();
		}

		// We need to expand the tokens to an absolute path for this webserver.
		return array_map( array( $this->path_processor, 'untokenize_path_constants' ), $cached );
	}

	/**
	 * Saves the plugin list to the cache.
	 *
	 * @param array $plugins The plugin list to save to the cache.
	 */
	public function cache_plugins( $plugins ) {
		// We store the paths in a tokenized form so that that webservers with different absolute paths don't break.
		$plugins = array_map( array( $this->path_processor, 'tokenize_path_constants' ), $plugins );

		set_transient( self::TRANSIENT_KEY, $plugins );
	}

	/**
	 * Checks to see whether or not the plugin list given has changed when compared to the
	 * shared `$jetpack_autoloader_cached_plugin_paths` global. This allows us to deal
	 * with cases where the active list may change due to filtering..
	 *
	 * @param string[] $plugins The plugins list to check against the global cache.
	 *
	 * @return bool True if the plugins have changed, otherwise false.
	 */
	public function have_plugins_changed( $plugins ) {
		global $jetpack_autoloader_cached_plugin_paths;

		if ( $jetpack_autoloader_cached_plugin_paths !== $plugins ) {
			$jetpack_autoloader_cached_plugin_paths = $plugins;
			return true;
		}

		return false;
	}
}
