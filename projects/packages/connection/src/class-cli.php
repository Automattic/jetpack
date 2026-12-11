<?php
/**
 * WP-CLI commands for the Jetpack connection.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use WP_CLI;
use WP_CLI_Command;

if ( ! class_exists( 'WP_CLI_Command' ) ) {
	return;
}

/**
 * Inspect the site's Jetpack connection.
 */
class CLI extends WP_CLI_Command {
	/**
	 * Print, as JSON, what the site tells WordPress.com about itself when it registers.
	 *
	 * For Automattic's hosting platforms, such as WordPress VIP, that register the site from outside: pass the output on unchanged, as its fields can change between releases. It holds no secrets or user data, and changes nothing on the site.
	 *
	 * ## OPTIONS
	 *
	 * [--plugin=<slug>]
	 * : The plugin using the connection that the site registers for.
	 * ---
	 * default: jetpack
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp jetpack-connection registration-data
	 *     wp jetpack-connection registration-data --url=https://example.com/blog/ --plugin=jetpack-backup
	 *
	 * @subcommand registration-data
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function registration_data( $args, $assoc_args ) {
		$slug    = $assoc_args['plugin'] ?? 'jetpack';
		$plugins = Plugin_Storage::get_all();

		if ( ! is_array( $plugins ) || ! isset( $plugins[ $slug ] ) ) {
			WP_CLI::error( sprintf( '%s is not a plugin using the Jetpack connection on this site.', $slug ) );
		}

		$json = wp_json_encode( ( new Manager( $slug ) )->get_registration_site_data(), JSON_UNESCAPED_SLASHES );

		if ( false === $json ) {
			WP_CLI::error( 'The registration data could not be encoded as JSON.' );
		}

		WP_CLI::line( $json );
	}
}
