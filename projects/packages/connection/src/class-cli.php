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
 * Inspect and apply the site's Jetpack connection.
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

	/**
	 * Apply a connection the host wrote to external storage, as registering and authorizing the site would.
	 *
	 * Run it after writing the tokens. It reads them from storage, and acts only when they are the ones written and differ from the ones it last applied. It prints a JSON object whose `result` is one of:
	 *
	 * - `applied`: it ran the steps for the site (`site`), the owner (`owner`), or both.
	 * - `unchanged`: these tokens were already applied.
	 * - `not_visible_yet`: storage doesn't serve what was written yet; `options` names what differs. Retry.
	 * - `owner_missing`: the owner in storage, `user_id`, doesn't exist or isn't an administrator.
	 * - `storage_unavailable`: no available storage serves `option`.
	 *
	 * It exits with 0 for `applied` and `unchanged`, and with 1 otherwise.
	 *
	 * ## OPTIONS
	 *
	 * --blog-id=<id>
	 * : The blog ID written to storage.
	 *
	 * --blog-token-key=<key>
	 * : The key of the blog token written to storage: the part before the first dot.
	 *
	 * [--owner-token-key=<key>]
	 * : The key of the connection owner's token written to storage. Leave it out when none was written.
	 *
	 * ## EXAMPLES
	 *
	 *     wp jetpack-connection apply-stored-connection --blog-id=12345 --blog-token-key=AbC123 --owner-token-key=dEf456
	 *
	 * @subcommand apply-stored-connection
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function apply_stored_connection( $args, $assoc_args ) {
		$blog_id = (int) $assoc_args['blog-id'];

		if ( $blog_id < 1 ) {
			WP_CLI::error( 'The blog ID must be a positive integer.' );
		}

		$blog_token_key  = (string) $assoc_args['blog-token-key'];
		$owner_token_key = isset( $assoc_args['owner-token-key'] ) ? (string) $assoc_args['owner-token-key'] : null;

		foreach ( array_filter( array( $blog_token_key, $owner_token_key ), 'is_string' ) as $key ) {
			if ( '' === $key || false !== strpos( $key, '.' ) ) {
				WP_CLI::error( 'Pass each token key alone, the part of the token before the first dot, and never a token.' );
			}
		}

		$result = ( new Stored_Connection() )->apply( $blog_id, $blog_token_key, $owner_token_key );

		WP_CLI::line( (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES ) );

		if ( ! in_array( $result['result'], array( Stored_Connection::APPLIED, Stored_Connection::UNCHANGED ), true ) ) {
			WP_CLI::halt( 1 );
		}
	}
}
