<?php
/*
 * This file may be called before WordPress is fully initialized. See the README file for info.
 */

namespace Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Storage;

use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Boost_Cache_Error;
use Automattic\Jetpack_Boost\Modules\Optimizations\Page_Cache\Pre_WordPress\Boost_Cache_Utils;

/**
 * Storage for runs with no request host, such as WP-CLI and system cron: pages live in the home URL's host folder.
 */
class Home_Storage implements Storage {

	/**
	 * @var File_Storage|false|null - The home host's storage, false when the home URL has no host, or null until it is known.
	 */
	private $storage = null;

	/**
	 * Returns the home host's storage, once WordPress can tell the home URL.
	 *
	 * @return File_Storage|false
	 */
	private function get_storage() {
		if ( null === $this->storage ) {
			// The drop-in can create this before link-template.php loads, so wait for home_url() rather than remembering its absence.
			if ( ! function_exists( 'home_url' ) ) {
				return false;
			}
			$home_host     = Boost_Cache_Utils::get_home_host();
			$this->storage = false === $home_host ? false : new File_Storage( $home_host );
		}

		return $this->storage;
	}

	public function write( $request_uri, $parameters, $data ) {
		$storage = $this->get_storage();
		if ( false === $storage ) {
			return new Boost_Cache_Error( 'no-home-host', 'Not caching without the home URL\'s host' );
		}

		return $storage->write( $request_uri, $parameters, $data );
	}

	public function read( $request_uri, $parameters ) {
		$storage = $this->get_storage();
		return false === $storage ? false : $storage->read( $request_uri, $parameters );
	}

	public function reset_rebuild_file( $request_uri, $parameters ) {
		$storage = $this->get_storage();
		return false === $storage ? false : $storage->reset_rebuild_file( $request_uri, $parameters );
	}

	public function clear( $path, $args = array() ) {
		$storage = $this->get_storage();
		if ( false !== $storage ) {
			$storage->clear( $path, $args );
		}
	}

	/**
	 * Garbage collect expired files in every host's folder, since only runs with no request host reach the other hosts' files.
	 *
	 * @param int $cache_ttl If file is is created before this specified number of seconds, it will be deleted.
	 */
	public function garbage_collect( $cache_ttl = JETPACK_BOOST_CACHE_DURATION ) {
		return ( new File_Storage( '' ) )->garbage_collect( $cache_ttl );
	}
}
