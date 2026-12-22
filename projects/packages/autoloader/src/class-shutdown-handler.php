<?php
/* HEADER */ // phpcs:ignore

/**
 * This class handles the shutdown of the autoloader.
 */
class Shutdown_Handler {

	/**
	 * The Plugins_Handler instance.
	 *
	 * @var Plugins_Handler
	 */
	private $plugins_handler;

	/**
	 * The plugins cached by this autoloader.
	 *
	 * @var string[]
	 */
	private $cached_plugins;

	/**
	 * Indicates whether or not the current plugin should be cached even if nothing shows it as active at shutdown.
	 *
	 * @var bool
	 */
	private $record_unknown;

	/**
	 * Constructor.
	 *
	 * @param Plugins_Handler $plugins_handler The Plugins_Handler instance to use.
	 * @param string[]        $cached_plugins The plugins cached by the autoloaer.
	 * @param bool            $record_unknown Indicates whether or not to cache the current plugin even if nothing shows it as active at shutdown.
	 */
	public function __construct( $plugins_handler, $cached_plugins, $record_unknown ) {
		$this->plugins_handler = $plugins_handler;
		$this->cached_plugins  = $cached_plugins;
		$this->record_unknown  = $record_unknown;
	}

	/**
	 * Handles the shutdown of the autoloader.
	 */
	public function __invoke() {
		// Don't save a broken cache if an error happens during some plugin's initialization.
		if ( ! did_action( 'plugins_loaded' ) ) {
			// Ensure that the cache is emptied to prevent consecutive failures if the cache is to blame.
			if ( ! empty( $this->cached_plugins ) ) {
				$this->plugins_handler->cache_plugins( array() );
			}

			return;
		}

		// Look for plugins again since the list we pulled earlier might not contain
		// plugins that were activated but did not reset the autoloader. This happens
		// when a plugin is in the cache but not "active" when the autoloader loads.
		try {
			$plugins = $this->plugins_handler->get_plugins_to_cache( $this->record_unknown );
		} catch ( \Exception $ex ) {
			// When the package is deleted before shutdown it will throw an exception.
			// In the event this happens we should erase the cache.
			if ( ! empty( $this->cached_plugins ) ) {
				$this->plugins_handler->cache_plugins( array() );
			}
			return;
		}

		// We don't want to waste time saving a cache that hasn't changed, or to undo its deletion. An empty list is still
		// saved when there is no cache: without a persistent object cache, a missing transient costs a query per request.
		if ( $this->cached_plugins === $plugins && ( ! empty( $plugins ) || $this->plugins_handler->has_cache() ) ) {
			return;
		}

		$this->plugins_handler->cache_plugins( $plugins );
	}
}
