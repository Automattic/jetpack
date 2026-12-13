<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
/**
 * Minimal WP-CLI stand-ins, so tests can call CLI commands outside WP-CLI.
 *
 * @package automattic/jetpack
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable

/**
 * Stand-in for WP_CLI_Command.
 */
class WP_CLI_Command {}

/**
 * Stand-in for WP_CLI that throws on error, like the real one exits.
 */
class WP_CLI {
	/**
	 * Throw instead of exiting.
	 *
	 * @param string|WP_Error $message Message.
	 * @throws RuntimeException Always.
	 */
	public static function error( $message ) {
		throw new RuntimeException( is_wp_error( $message ) ? $message->get_error_message() : $message );
	}

	/**
	 * Ignore output.
	 *
	 * @param string $name Name.
	 * @param array  $args Arguments.
	 */
	public static function __callStatic( $name, $args ) {}
}
