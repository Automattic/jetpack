<?php
/* HEADER */ // phpcs:ignore

/**
 * This class scans the WordPress installation to find active plugins.
 */
class Plugin_Locator {

	/**
	 * The path processor for finding plugin paths.
	 *
	 * @var Path_Processor
	 */
	private $path_processor;

	/**
	 * The constructor.
	 *
	 * @param Path_Processor $path_processor The Path_Processor instance.
	 */
	public function __construct( $path_processor ) {
		$this->path_processor = $path_processor;
	}

	/**
	 * Finds the path to the current plugin.
	 *
	 * @return string $path The path to the current plugin.
	 *
	 * @throws \RuntimeException If the current plugin does not have an autoloader.
	 */
	public function find_current_plugin() {
		// Escape from `vendor/__DIR__` to root plugin directory.
		$plugin_directory = dirname( __DIR__, 2 );

		// Use the path processor to ensure that this is an autoloader we're referencing.
		$path = $this->path_processor->find_directory_with_autoloader( $plugin_directory, array() );
		if ( false === $path ) {
			throw new \RuntimeException( 'Failed to locate plugin ' . $plugin_directory );
		}

		return $path;
	}

	/**
	 * Checks a given option for plugin paths.
	 *
	 * @param string        $option_name The option that we want to check for plugin information.
	 * @param bool          $site_option Indicates whether or not we want to check the site option.
	 * @param string[]|null $added       Set to the paths among the result that only a filter adds to the option.
	 *
	 * @return array $plugin_paths The list of absolute paths we've found.
	 */
	public function find_using_option( $option_name, $site_option = false, &$added = null ) {
		list( $raw, $stored ) = $this->read_option( $option_name, $site_option );
		$added                = $this->convert_plugins_to_paths( $this->get_added_plugins( $raw, $stored, $site_option ) );

		return $this->convert_plugins_to_paths( $raw );
	}

	/**
	 * Checks a given option for the paths of plugins that only a filter adds, without resolving the other paths.
	 *
	 * @param string $option_name The option that we want to check for plugin information.
	 * @param bool   $site_option Indicates whether or not we want to check the site option.
	 *
	 * @return array $plugin_paths The list of absolute paths we've found.
	 */
	public function find_added_by_filter( $option_name, $site_option = false ) {
		list( $raw, $stored ) = $this->read_option( $option_name, $site_option );

		return $this->convert_plugins_to_paths( $this->get_added_plugins( $raw, $stored, $site_option ) );
	}

	/**
	 * Checks a given option for plugin paths, leaving out those that only a filter adds or that a filter removes.
	 *
	 * @param string $option_name  The option that we want to check for plugin information.
	 * @param bool   $site_option  Indicates whether or not we want to check the site option.
	 *
	 * @return array $plugin_paths The list of absolute paths we've found.
	 */
	public function find_using_stored_option( $option_name, $site_option = false ) {
		list( $raw, $stored ) = $this->read_option( $option_name, $site_option );

		return $this->convert_plugins_to_paths( $site_option ? array_intersect_key( $stored, $raw ) : array_intersect( $stored, $raw ) );
	}

	/**
	 * Gets the plugins that are in an option's filtered value but not in the stored one.
	 *
	 * @param array $raw         The filtered value.
	 * @param array $stored      The stored value.
	 * @param bool  $site_option Indicates whether or not the values are from the site option.
	 *
	 * @return array
	 */
	private function get_added_plugins( $raw, $stored, $site_option ) {
		if ( $raw === $stored ) {
			return array();
		}

		return $site_option ? array_diff_key( $raw, $stored ) : array_diff( $raw, $stored );
	}

	/**
	 * Reads an option with and without filters. The site option has the plugins as keys, the other one as values.
	 *
	 * @param string $option_name The option to read.
	 * @param bool   $site_option Indicates whether or not to read the site option.
	 *
	 * @return array[] The filtered value, then the stored value.
	 */
	private function read_option( $option_name, $site_option ) {
		// Do not reorder: a plugin that another request deactivates in between must not look like one that a filter adds.
		$stored = $this->get_cached_option( $option_name, $site_option );
		$raw    = $site_option ? get_site_option( $option_name ) : get_option( $option_name );

		// Reading the option has cached it if it was not cached before.
		$stored = maybe_unserialize( false === $stored ? $this->get_cached_option( $option_name, $site_option ) : $stored );

		return array( is_array( $raw ) ? $raw : array(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Gets an option from the object cache, where no filter has changed it.
	 *
	 * @param string $option_name The option to get.
	 * @param bool   $site_option Indicates whether or not to get the site option.
	 *
	 * @return mixed The value, which may be serialized, or false if it is not cached.
	 */
	private function get_cached_option( $option_name, $site_option ) {
		if ( $site_option ) {
			return wp_cache_get( get_current_network_id() . ':' . $option_name, 'site-options' );
		}

		$options = wp_cache_get( 'alloptions', 'options' );
		if ( ! is_array( $options ) ) {
			// A network does not cache its options while installing, such as in wp-activate.php.
			$options = wp_load_alloptions();
		}

		return $options[ $option_name ] ?? wp_cache_get( $option_name, 'options' );
	}

	/**
	 * Checks for plugins in the `action` request parameter.
	 *
	 * @param string[] $allowed_actions The actions that we're allowed to return plugins for.
	 *
	 * @return array $plugin_paths The list of absolute paths we've found.
	 */
	public function find_using_request_action( $allowed_actions ) {
		/**
		 * Note: we're not actually checking the nonce here because it's too early
		 * in the execution. The pluggable functions are not yet loaded to give
		 * plugins a chance to plug their versions. Therefore we're doing the bare
		 * minimum: checking whether the nonce exists and it's in the right place.
		 * The request will fail later if the nonce doesn't pass the check.
		 */
		if ( empty( $_REQUEST['_wpnonce'] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated just below.
		$action = isset( $_REQUEST['action'] ) ? wp_unslash( $_REQUEST['action'] ) : false;
		if ( ! in_array( $action, $allowed_actions, true ) ) {
			return array();
		}

		$plugin_slugs = array();
		switch ( $action ) {
			case 'activate':
			case 'deactivate':
				if ( empty( $_REQUEST['plugin'] ) ) {
					break;
				}

				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by convert_plugins_to_paths.
				$plugin_slugs[] = wp_unslash( $_REQUEST['plugin'] );
				break;

			case 'activate-selected':
			case 'deactivate-selected':
				if ( empty( $_REQUEST['checked'] ) ) {
					break;
				}

				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by convert_plugins_to_paths.
				$plugin_slugs = wp_unslash( $_REQUEST['checked'] );
				break;
		}

		return $this->convert_plugins_to_paths( $plugin_slugs, true );
	}

	/**
	 * Given an array of plugin slugs or paths, this will convert them to absolute paths and filter
	 * out the plugins that are not directory plugins. Note that array keys will also be included
	 * if they are plugin paths!
	 *
	 * @param string[] $plugins Plugin paths or slugs to filter.
	 * @param bool     $safe_mode Reject plugins in unsafe paths.
	 *
	 * @return string[]
	 */
	private function convert_plugins_to_paths( $plugins, $safe_mode = false ) {
		if ( ! is_array( $plugins ) || empty( $plugins ) ) {
			return array();
		}

		// We're going to look for plugins in the standard directories.
		$path_constants = array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR );

		$plugin_paths = array();
		foreach ( $plugins as $key => $value ) {
			$path = $this->path_processor->find_directory_with_autoloader( $key, $path_constants, $safe_mode );
			if ( $path ) {
				$plugin_paths[] = $path;
			}

			$path = $this->path_processor->find_directory_with_autoloader( $value, $path_constants, $safe_mode );
			if ( $path ) {
				$plugin_paths[] = $path;
			}
		}

		return $plugin_paths;
	}
}
