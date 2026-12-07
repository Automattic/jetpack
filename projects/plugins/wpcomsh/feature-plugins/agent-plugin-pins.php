<?php
/**
 * Keeps the plugins a site's own agent runs on at the releases WordPress.com pins.
 *
 * The WordPress.com site agent runtime installs plugins such as Data Machine and Intelligence at
 * pinned releases. Each declares a GitHub Update URI, so core asks the `update_plugins_github.com`
 * filter about it instead of WordPress.org. This answers with WordPress.com's pin, so core's own
 * update check, the Plugins screen, and background auto-updates move the site to it, and a
 * plugin release reaches sites only when WordPress.com pins it. The zip installs only when it
 * has the pinned SHA-256.
 *
 * Only sites with a plugin whose Update URI is on github.com ever fetch the pins.
 *
 * @package wpcomsh
 */

/** Where WordPress.com publishes the pins, and the site transient that caches them. */
const WPCOMSH_AGENT_PLUGIN_PINS_URL       = 'https://public-api.wordpress.com/wpcom/v2/agent-runtime/plugins';
const WPCOMSH_AGENT_PLUGIN_PINS_TRANSIENT = 'wpcomsh_agent_plugin_pins';

/**
 * The pinned releases, keyed by plugin slug, each with its update_uri, version, package, and
 * sha256. Cached for as long as core caches its update check; a failed fetch caches no pins for
 * an hour, so it offers no update and retries later.
 *
 * @return array<string, array{update_uri: string, version: string, package: string, sha256: string}>
 */
function wpcomsh_agent_plugin_pins() {
	$pins = get_site_transient( WPCOMSH_AGENT_PLUGIN_PINS_TRANSIENT );
	if ( is_array( $pins ) ) {
		return $pins;
	}

	$response = wp_remote_get( WPCOMSH_AGENT_PLUGIN_PINS_URL, array( 'timeout' => 10 ) );
	$body     = json_decode( wp_remote_retrieve_body( $response ), true );
	$pins     = array();
	if ( 200 === wp_remote_retrieve_response_code( $response ) && is_array( $body['plugins'] ?? null ) ) {
		foreach ( $body['plugins'] as $slug => $pin ) {
			if ( is_array( $pin ) && is_string( $pin['update_uri'] ?? null ) && is_string( $pin['version'] ?? null ) && is_string( $pin['package'] ?? null ) && is_string( $pin['sha256'] ?? null ) ) {
				$pins[ $slug ] = $pin;
			}
		}
	}

	set_site_transient( WPCOMSH_AGENT_PLUGIN_PINS_TRANSIENT, $pins, $pins ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $pins;
}

/**
 * The pin for a plugin's Update URI, or null when WordPress.com pins no plugin with it.
 *
 * @param string $update_uri The plugin's Update URI header.
 *
 * @return array{update_uri: string, version: string, package: string, sha256: string}|null
 */
function wpcomsh_agent_plugin_pin( $update_uri ) {
	foreach ( wpcomsh_agent_plugin_pins() as $slug => $pin ) {
		if ( $pin['update_uri'] === $update_uri ) {
			return $pin + array( 'slug' => $slug );
		}
	}
	return null;
}

/**
 * Offers a pinned plugin's pinned release. Core compares versions, so a site already on the pin
 * or a newer release is offered nothing.
 *
 * @param array|false $update      The update another filter offered, or false.
 * @param array       $plugin_data The plugin's headers.
 *
 * @return array|false
 */
function wpcomsh_offer_agent_plugin_pin( $update, $plugin_data ) {
	if ( $update ) {
		return $update;
	}
	$pin = wpcomsh_agent_plugin_pin( (string) ( $plugin_data['UpdateURI'] ?? '' ) );
	if ( null === $pin ) {
		return $update;
	}
	return array(
		'slug'    => $pin['slug'],
		'version' => $pin['version'],
		'url'     => (string) ( $plugin_data['PluginURI'] ?? '' ),
		'package' => $pin['package'],
	);
}
add_filter( 'update_plugins_github.com', 'wpcomsh_offer_agent_plugin_pin', 10, 2 );

/**
 * Downloads a pinned plugin's update itself and hands core the zip only when it is the pinned
 * release with the pinned SHA-256. A pinned plugin's update from any other package is refused.
 *
 * @param bool|string|WP_Error $reply      A download another filter already made, or false.
 * @param string               $package    The package URL.
 * @param WP_Upgrader          $upgrader   The upgrader.
 * @param array                $hook_extra The upgrade's details, including `plugin` for a plugin update.
 *
 * @return bool|string|WP_Error
 */
function wpcomsh_verify_agent_plugin_pin( $reply, $package, $upgrader, $hook_extra ) {
	if ( false !== $reply || empty( $hook_extra['plugin'] ) ) {
		return $reply;
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$update_uri = (string) ( get_plugins()[ $hook_extra['plugin'] ]['UpdateURI'] ?? '' );
	if ( 'github.com' !== wp_parse_url( $update_uri, PHP_URL_HOST ) ) {
		return $reply;
	}
	$pin = wpcomsh_agent_plugin_pin( $update_uri );
	if ( null === $pin ) {
		return $reply;
	}
	if ( $package !== $pin['package'] ) {
		return new WP_Error( 'wpcomsh_agent_plugin_unpinned', 'This plugin updates only to the release WordPress.com pins.' );
	}

	$file = download_url( $package, 300 );
	if ( is_wp_error( $file ) ) {
		return $file;
	}
	if ( ! hash_equals( $pin['sha256'], (string) hash_file( 'sha256', $file ) ) ) {
		wp_delete_file( $file );
		return new WP_Error( 'wpcomsh_agent_plugin_checksum', 'The release zip does not have the SHA-256 WordPress.com pins.' );
	}
	return $file;
}
add_filter( 'upgrader_pre_download', 'wpcomsh_verify_agent_plugin_pin', 10, 4 );
