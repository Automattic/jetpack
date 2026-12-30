<?php
/**
 * CLI handler for Jetpack Waf.
 *
 * @package automattic/jetpack-waf
 */

namespace Automattic\Jetpack\Waf;

use WP_CLI;
use WP_CLI_Command;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Set up the WAF, change its mode, or generate its rules.
 */
class CLI extends WP_CLI_Command {
	/**
	 * Stop before changing anything from a site that doesn't own the shared files.
	 *
	 * @return void
	 * @throws WP_CLI\ExitException If the command needs the main site.
	 */
	private function check_site() {
		if ( ! Waf_Multisite::can_write_files() ) {
			WP_CLI::error( Waf_Multisite::get_site_error() );
		}
	}

	/**
	 * View or set the current mode of the WAF.
	 * ## OPTIONS
	 *
	 * [<mode>]
	 * : The new mode to be set.
	 * ---
	 * options:
	 *   - silent
	 *   - normal
	 * ---
	 *
	 * @param array $args Arguments passed to CLI.
	 * @return void|null
	 * @throws WP_CLI\ExitException If there is an error switching the mode.
	 */
	public function mode( $args ) {
		if ( count( $args ) > 1 ) {

			return WP_CLI::error( __( 'Only one mode may be specified.', 'jetpack-waf' ) );
		}
		if ( count( $args ) === 1 ) {
			if ( ! Waf_Runner::is_allowed_mode( $args[0] ) ) {

				return WP_CLI::error(
					sprintf(
						/* translators: %1$s is the mode that was actually found. Also note that the expected "silent" and "normal" are hard-coded strings and must therefore stay the same in any translation. */
						__( 'Invalid mode: %1$s. Expected "silent" or "normal".', 'jetpack-waf' ),
						$args[0]
					)
				);
			}

			$this->check_site();
			update_option( Waf_Runner::MODE_OPTION_NAME, $args[0] );

			try {
				( new Waf_Standalone_Bootstrap() )->generate();
			} catch ( \Exception $e ) {
				WP_CLI::warning(
					sprintf(
						/* translators: %1$s is the unexpected error message. */
						__( 'Unable to generate waf bootstrap - standalone mode may not work properly: %1$s', 'jetpack-waf' ),
						$e->getMessage()
					)
				);
			}

			return WP_CLI::success(
				sprintf(
					/* translators: %1$s is the name of the mode that was just switched to. */
					__( 'Jetpack WAF mode switched to "%1$s".', 'jetpack-waf' ),
					get_option( Waf_Runner::MODE_OPTION_NAME )
				)
			);
		}
		WP_CLI::line(
			sprintf(
				/* translators: %1$s is the name of the mode that the waf is currently running in. */
				__( 'Jetpack WAF is running in "%1$s" mode.', 'jetpack-waf' ),
				get_option( Waf_Runner::MODE_OPTION_NAME )
			)
		);
	}

	/**
	 * Turn on the firewall module and set up the WAF to run.
	 * ## OPTIONS
	 *
	 * <mode>
	 * : The new mode to be set.
	 * ---
	 * options:
	 *   - silent
	 *   - normal
	 * ---
	 *
	 * @param array $args Arguments passed to CLI.
	 * @return void|null
	 * @throws WP_CLI\ExitException If there is an error switching the mode.
	 */
	public function setup( $args ) {
		// Check the mode before anything below turns the firewall on.
		if ( empty( $args[0] ) || ! Waf_Runner::is_allowed_mode( $args[0] ) ) {
			return WP_CLI::error( __( 'Specify a mode for the firewall: "silent" or "normal".', 'jetpack-waf' ) );
		}

		$this->check_site();

		// Let is_allowed_mode know we are running from the CLI
		define( 'WAF_CLI_MODE', $args[0] );

		// Turn the module on first: its activation hook resets the mode to "normal".
		$was_set_up = Waf_Runner::is_enabled() || get_option( Waf_Runner::MODE_OPTION_NAME );
		Waf_Runner::enable();
		// Turning the module off runs its teardown, so only undo a first-time setup.
		$roll_back = ! $was_set_up && Waf_Runner::is_enabled();

		// Set the mode and generate the bootstrap
		$this->mode( array( $args[0] ) );

		try {
			// Add relevant options and generate the rules.php file
			Waf_Runner::activate();
		} catch ( \Exception $e ) {
			if ( $roll_back ) {
				Waf_Runner::disable();
			}

			return WP_CLI::error(
				sprintf(
					/* translators: %1$s is the unexpected error message. */
					__( 'Jetpack WAF rules file failed to generate: %1$s', 'jetpack-waf' ),
					$e->getMessage()
				)
			);
		}

		if ( ! Waf_Runner::is_enabled() ) {
			WP_CLI::warning( __( 'The firewall module could not be turned on, so the firewall will not run inside WordPress. Check that the site is connected and its plan includes the firewall.', 'jetpack-waf' ) );
		}

		return WP_CLI::success( __( 'Jetpack WAF has successfully been set up.', 'jetpack-waf' ) );
	}

	/**
	 * Turn off the firewall module, delete the WAF options, and empty the rules file.
	 *
	 * @return void|null
	 * @throws WP_CLI\ExitException If deactivating has failures.
	 */
	public function teardown() {
		$this->check_site();

		// Turn the module off too, or the Protect page keeps reporting the firewall as on.
		Waf_Runner::disable();

		try {
			Waf_Runner::deactivate();
		} catch ( \Exception $e ) {
			WP_CLI::error( __( 'Jetpack WAF failed to fully deactivate.', 'jetpack-waf' ) );
		}

		if ( Waf_Runner::is_enabled() ) {
			WP_CLI::warning( __( 'The firewall module is still active, so Jetpack will keep showing the firewall as on. A plugin or filter on this site is keeping it active.', 'jetpack-waf' ) );
		}

		return WP_CLI::success( __( 'Jetpack WAF has been deactivated.', 'jetpack-waf' ) );
	}

	/**
	 * Generate the rules.php file with latest rules for the WAF.
	 *
	 * @return void|null
	 * @throws WP_CLI\ExitException If there is an error switching the mode.
	 */
	public function generate_rules() {
		$this->check_site();

		try {
			Waf_Constants::define_entrypoint();
			if ( ! Waf_Multisite::is_shared() ) {
				Waf_Rules_Manager::generate_automatic_rules();
				Waf_Rules_Manager::generate_rules();
			} elseif ( Waf_Multisite::is_firewall_off() ) {
				return WP_CLI::error( __( 'Turn on the main site’s firewall first.', 'jetpack-waf' ) );
			} else {
				Waf_Rules_Manager::generate_all();
			}
		} catch ( \Exception $e ) {

			return WP_CLI::error(
				sprintf(
					/* translators: %1$s is the unexpected error message. */
					__( 'Jetpack WAF rules file failed to generate: %1$s', 'jetpack-waf' ),
					$e->getMessage()
				)
			);
		}

		return WP_CLI::success(
			sprintf(
				/* translators: %1$s is the name of the mode that was just switched to. */
				__( 'Jetpack WAF rules successfully created to: "%1$s".', 'jetpack-waf' ),
				Waf_Runner::get_waf_file_path( JETPACK_WAF_ENTRYPOINT )
			)
		);
	}
}
