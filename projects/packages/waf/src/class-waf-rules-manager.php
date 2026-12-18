<?php
/**
 * Class for generating and working with firewall rule files.
 *
 * @since 0.9.0
 *
 * @package automattic/jetpack-waf
 */

namespace Automattic\Jetpack\Waf;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\IP\Utils as IP_Utils;
use Jetpack_Options;
use WP_Error;

/**
 * Class for generating and working with firewall rule files.
 */
class Waf_Rules_Manager {

	const RULES_VERSION = '1.0.0';

	// WAF Options
	const VERSION_OPTION_NAME                      = 'jetpack_waf_rules_version';
	const AUTOMATIC_RULES_ENABLED_OPTION_NAME      = 'jetpack_waf_automatic_rules';
	const IP_ALLOW_LIST_OPTION_NAME                = 'jetpack_waf_ip_allow_list';
	const IP_ALLOW_LIST_ENABLED_OPTION_NAME        = 'jetpack_waf_ip_allow_list_enabled';
	const IP_BLOCK_LIST_OPTION_NAME                = 'jetpack_waf_ip_block_list';
	const IP_BLOCK_LIST_ENABLED_OPTION_NAME        = 'jetpack_waf_ip_block_list_enabled';
	const RULE_LAST_UPDATED_OPTION_NAME            = 'jetpack_waf_last_updated_timestamp';
	const AUTOMATIC_RULES_LAST_UPDATED_OPTION_NAME = 'jetpack_waf_automatic_rules_last_updated_timestamp';

	/**
	 * IP Lists Enabled Option Name
	 *
	 * @deprecated 0.17.0 Use Waf_Rules_Manager::IP_ALLOW_LIST_ENABLED_OPTION_NAME and Waf_Rules_Manager::IP_BLOCK_LIST_ENABLED_OPTION_NAME instead.
	 */
	const IP_LISTS_ENABLED_OPTION_NAME = 'jetpack_waf_ip_list';

	// Rule Files
	const AUTOMATIC_RULES_FILE = '/rules/automatic-rules.php';
	const IP_ALLOW_RULES_FILE  = '/rules/allow-ip.php';
	const IP_BLOCK_RULES_FILE  = '/rules/block-ip.php';

	/**
	 * Rules Entrypoint File
	 *
	 * @deprecated 0.22.0 Use JETPACK_WAF_ENTRYPOINT instead.
	 */
	const RULES_ENTRYPOINT_FILE = '/rules/rules.php';

	/**
	 * Whether automatic rules are enabled.
	 *
	 * @return bool
	 */
	public static function automatic_rules_enabled() {
		return (bool) get_option( self::AUTOMATIC_RULES_ENABLED_OPTION_NAME );
	}

	/**
	 * Whether IP allow list is enabled.
	 *
	 * @return bool
	 */
	public static function ip_allow_list_enabled() {
		return (bool) get_option( self::IP_ALLOW_LIST_ENABLED_OPTION_NAME );
	}

	/**
	 * Whether IP block list is enabled.
	 *
	 * @return bool
	 */
	public static function ip_block_list_enabled() {
		return (bool) get_option( self::IP_BLOCK_LIST_ENABLED_OPTION_NAME );
	}

	/**
	 * The first error from a rebuild after an option change, on multisite.
	 *
	 * @var WP_Error|null
	 */
	private static $rebuild_error = null;

	/**
	 * Register WordPress hooks for the WAF rules.
	 *
	 * @return void
	 */
	public static function add_hooks() {
		// Re-activate the WAF any time an option is added or updated.
		add_action( 'add_option_' . self::AUTOMATIC_RULES_ENABLED_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		add_action( 'update_option_' . self::AUTOMATIC_RULES_ENABLED_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		add_action( 'add_option_' . self::IP_ALLOW_LIST_ENABLED_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		add_action( 'update_option_' . self::IP_ALLOW_LIST_ENABLED_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		add_action( 'add_option_' . self::IP_ALLOW_LIST_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		add_action( 'update_option_' . self::IP_ALLOW_LIST_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		add_action( 'add_option_' . self::IP_BLOCK_LIST_ENABLED_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		add_action( 'update_option_' . self::IP_BLOCK_LIST_ENABLED_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		add_action( 'add_option_' . self::IP_BLOCK_LIST_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		add_action( 'update_option_' . self::IP_BLOCK_LIST_OPTION_NAME, array( static::class, 'reactivate_on_rules_option_change' ), 10, 0 );
		// Register the cron job.
		add_action( 'jetpack_waf_rules_update_cron', array( static::class, 'update_rules_cron' ) );
	}

	/**
	 * Schedule the cron job to update the WAF rules.
	 *
	 * @return bool|WP_Error True if the event is scheduled, WP_Error on failure.
	 */
	public static function schedule_rules_cron() {
		if ( ! wp_next_scheduled( 'jetpack_waf_rules_update_cron' ) ) {
			return wp_schedule_event( time(), 'twicedaily', 'jetpack_waf_rules_update_cron', array(), true );
		}

		return true;
	}

	/**
	 * Tries periodically to update the rules using our API.
	 *
	 * @return bool|WP_Error True if rules update is successful, WP_Error on failure.
	 */
	public static function update_rules_cron() {
		if ( ! Waf_Multisite::can_write_files() ) {
			return true;
		}

		try {
			if ( Waf_Multisite::is_shared() && Waf_Multisite::is_firewall_off() ) {
				return true;
			}
			self::generate_all();
		} catch ( Waf_Exception $e ) {
			return $e->get_wp_error();
		}

		update_option( self::RULE_LAST_UPDATED_OPTION_NAME, time() );
		return true;
	}

	/**
	 * Generate every rules file.
	 *
	 * A failed rules request doesn't stop the IP lists from being written; its error is thrown afterwards.
	 *
	 * @since 0.33.1
	 *
	 * @throws Waf_Exception If a file can't be written or the rules request fails.
	 * @return void
	 */
	public static function generate_all() {
		$api_error = null;
		try {
			self::generate_automatic_rules();
		} catch ( Waf_Exception $e ) {
			if ( $e instanceof File_System_Exception ) {
				throw $e;
			}
			$api_error = $e;
		}

		self::generate_ip_rules();
		self::generate_rules( ! $api_error );

		if ( $api_error ) {
			throw $api_error;
		}
	}

	/**
	 * Re-activate the WAF any time an option is added or updated.
	 *
	 * @return bool|WP_Error True if re-activation is successful, WP_Error on failure.
	 */
	public static function reactivate_on_rules_option_change() {
		if ( ! Waf_Multisite::can_write_files() ) {
			return true;
		}

		try {
			if ( Waf_Multisite::is_shared() && Waf_Multisite::is_firewall_off() ) {
				return true;
			}
			Waf_Runner::activate();
		} catch ( Waf_Exception $e ) {
			$error = $e->get_wp_error();
			if ( Waf_Multisite::is_shared() ) {
				self::$rebuild_error ??= $error;
			}
			return $error;
		}

		return true;
	}

	/**
	 * Take the error from the last rebuild after an option change, so a save can report it.
	 *
	 * @since 0.33.1
	 *
	 * @return WP_Error|null Always null on a single site.
	 */
	public static function take_rebuild_error() {
		$error               = self::$rebuild_error;
		self::$rebuild_error = null;

		return $error;
	}

	/**
	 * Updates the rule set if rules version has changed
	 *
	 * @throws Waf_Exception If the firewall mode is invalid.
	 * @throws Waf_Exception If the rules update fails.
	 *
	 * @return void
	 */
	public static function update_rules_if_changed() {
		$version = get_option( self::VERSION_OPTION_NAME );
		if ( self::RULES_VERSION !== $version ) {
			self::generate_all();

			update_option( self::VERSION_OPTION_NAME, self::RULES_VERSION );
		}
	}

	/**
	 * Retrieve rules from the API
	 *
	 * @throws Waf_Exception       If site is not registered.
	 * @throws Rules_API_Exception If API did not respond 200.
	 * @throws Rules_API_Exception If data is missing from response.
	 * @throws Rules_API_Exception If the rules use anything the rules compiler does not emit.
	 *
	 * @return array
	 */
	public static function get_rules_from_api() {
		$blog_id = Jetpack_Options::get_option( 'id' );
		if ( ! $blog_id ) {
			throw new Waf_Exception( 'Site is not registered' );
		}

		// So that an older Connection package, which can skip certificate checks, still verifies the rules download.
		add_filter( 'jetpack_client_verify_ssl_certs', '__return_true', 999 );

		$response = Client::wpcom_json_api_request_as_blog(
			sprintf( '/sites/%s/waf-rules', $blog_id ),
			'2',
			array(),
			null,
			'wpcom'
		);

		remove_filter( 'jetpack_client_verify_ssl_certs', '__return_true', 999 );

		$response_code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $response_code ) {
			throw new Rules_API_Exception( 'API connection failed.', (int) $response_code );
		}

		$rules_json = wp_remote_retrieve_body( $response );
		$rules      = json_decode( $rules_json, true );

		if ( empty( $rules['data'] ) ) {
			throw new Rules_API_Exception( 'Data missing from response.' );
		}

		if ( ! Waf_Rules_Validator::is_valid( $rules['data'] ) ) {
			throw new Rules_API_Exception( 'Rules in response failed validation.' );
		}

		return $rules['data'];
	}

	/**
	 * Wraps a require statement in a file_exists check.
	 *
	 * @param string $required_file The file to check if exists and require.
	 * @param string $return_code   The PHP code to execute if the file require returns true. Defaults to 'return;'.
	 *
	 * @return string The wrapped require statement.
	 */
	private static function wrap_require( $required_file, $return_code = 'return;' ) {
		return "if ( file_exists( '$required_file' ) ) { if ( require( '$required_file' ) ) { $return_code } }";
	}

	/**
	 * Generates the rules.php script
	 *
	 * @global \WP_Filesystem_Base $wp_filesystem WordPress filesystem abstraction.
	 *
	 * @param bool $can_add_automatic_rules Whether to start loading the automatic rules if the file doesn't already.
	 *
	 * @throws File_System_Exception If file writing fails initializing rule files.
	 * @throws File_System_Exception If file writing fails writing to the rules entrypoint file.
	 *
	 * @return void
	 */
	public static function generate_rules( $can_add_automatic_rules = true ) {
		Waf_Multisite::check_file_access();

		global $wp_filesystem;
		Waf_Runner::initialize_filesystem();
		Waf_Constants::define_entrypoint();

		$rules                = "<?php\n";
		$entrypoint_file_path = Waf_Runner::get_waf_file_path( JETPACK_WAF_ENTRYPOINT );
		$automatic_rules      = self::wrap_require( Waf_Runner::get_waf_file_path( self::AUTOMATIC_RULES_FILE ) );
		if ( ! $can_add_automatic_rules ) {
			$can_add_automatic_rules = false !== strpos( (string) $wp_filesystem->get_contents( $entrypoint_file_path ), $automatic_rules );
		}

		// Ensure that the folder exists
		if ( ! $wp_filesystem->is_dir( dirname( $entrypoint_file_path ) ) ) {
			$wp_filesystem->mkdir( dirname( $entrypoint_file_path ) );
		}

		// Ensure all potentially required rule files exist
		$rule_files = array( JETPACK_WAF_ENTRYPOINT, self::AUTOMATIC_RULES_FILE, self::IP_ALLOW_RULES_FILE, self::IP_BLOCK_RULES_FILE );
		foreach ( $rule_files as $rule_file ) {
			$rule_file = Waf_Runner::get_waf_file_path( $rule_file );
			if ( ! $wp_filesystem->is_file( $rule_file ) ) {
				if ( ! $wp_filesystem->put_contents( $rule_file, "<?php\n" ) ) {
					throw new File_System_Exception( 'Failed writing rules file to: ' . $rule_file );
				}
			}
		}

		// Add IP allow list
		if ( self::ip_allow_list_enabled() ) {
			$rules .= self::wrap_require( Waf_Runner::get_waf_file_path( self::IP_ALLOW_RULES_FILE ) ) . "\n";
		}

		// Add IP block list
		if ( self::ip_block_list_enabled() ) {
			$rules .= self::wrap_require( Waf_Runner::get_waf_file_path( self::IP_BLOCK_RULES_FILE ), "return \$waf->block( 'block', -1, 'ip block list' );" ) . "\n";
		}

		// Add automatic rules
		if ( $can_add_automatic_rules && self::automatic_rules_enabled() ) {
			$rules .= $automatic_rules . "\n";
		}

		// Update the rules file
		if ( ! $wp_filesystem->put_contents( $entrypoint_file_path, $rules ) ) {
			throw new File_System_Exception( 'Failed writing rules file to: ' . $entrypoint_file_path );
		}
	}

	/**
	 * Generates the automatic-rules.php script
	 *
	 * @global \WP_Filesystem_Base $wp_filesystem WordPress filesystem abstraction.
	 *
	 * @throws Waf_Exception         If rules cannot be fetched from the API.
	 * @throws File_System_Exception If file writing fails.
	 *
	 * @return void
	 */
	public static function generate_automatic_rules() {
		Waf_Multisite::check_file_access();

		global $wp_filesystem;
		Waf_Runner::initialize_filesystem();

		$automatic_rules_file_path = Waf_Runner::get_waf_file_path( self::AUTOMATIC_RULES_FILE );

		// Ensure that the folder exists.
		if ( ! $wp_filesystem->is_dir( dirname( $automatic_rules_file_path ) ) ) {
			$wp_filesystem->mkdir( dirname( $automatic_rules_file_path ) );
		}

		try {
			$rules = self::get_rules_from_api();
		} catch ( Waf_Exception $e ) {
			// Do not throw API exceptions for users who do not have access
			if ( 401 !== $e->getCode() ) {
				throw $e;
			}
		}

		// If there are no rules available, don't overwrite the existing file.
		if ( empty( $rules ) ) {
			return;
		}

		if ( ! $wp_filesystem->put_contents( $automatic_rules_file_path, $rules ) ) {
			throw new File_System_Exception( 'Failed writing automatic rules file to: ' . $automatic_rules_file_path );
		}

		update_option( self::AUTOMATIC_RULES_LAST_UPDATED_OPTION_NAME, time() );
	}

	/**
	 * Generates the rules.php script
	 *
	 * @global \WP_Filesystem_Base $wp_filesystem WordPress filesystem abstraction.
	 *
	 * @throws File_System_Exception If writing to IP allow list file fails.
	 * @throws File_System_Exception If writing to IP block list file fails.
	 *
	 * @return void
	 */
	public static function generate_ip_rules() {
		Waf_Multisite::check_file_access();

		global $wp_filesystem;
		Waf_Runner::initialize_filesystem();

		$allow_ip_file_path = Waf_Runner::get_waf_file_path( self::IP_ALLOW_RULES_FILE );
		$block_ip_file_path = Waf_Runner::get_waf_file_path( self::IP_BLOCK_RULES_FILE );

		// Ensure that the folders exists.
		if ( ! $wp_filesystem->is_dir( dirname( $allow_ip_file_path ) ) ) {
			$wp_filesystem->mkdir( dirname( $allow_ip_file_path ) );
		}
		if ( ! $wp_filesystem->is_dir( dirname( $block_ip_file_path ) ) ) {
			$wp_filesystem->mkdir( dirname( $block_ip_file_path ) );
		}

		$allow_list = IP_Utils::get_ip_addresses_from_string( get_option( self::IP_ALLOW_LIST_OPTION_NAME ) );
		$block_list = IP_Utils::get_ip_addresses_from_string( get_option( self::IP_BLOCK_LIST_OPTION_NAME ) );

		if ( ! $wp_filesystem->put_contents( $allow_ip_file_path, self::get_list_file( 'waf_allow_list', $allow_list ) ) ) {
			throw new File_System_Exception( 'Failed writing allow list file to: ' . $allow_ip_file_path );
		}

		if ( ! $wp_filesystem->put_contents( $block_ip_file_path, self::get_list_file( 'waf_block_list', $block_list ) ) ) {
			throw new File_System_Exception( 'Failed writing block list file to: ' . $block_ip_file_path );
		}
	}

	/**
	 * Empty the shared IP lists that exist, without changing which files are loaded.
	 *
	 * @since 0.33.1
	 *
	 * @throws File_System_Exception If a list can't be emptied.
	 * @return void
	 */
	public static function empty_ip_rules() {
		Waf_Multisite::check_file_access();
		Waf_Constants::define_waf_directory();

		global $wp_filesystem;
		$files = array(
			self::IP_ALLOW_RULES_FILE => 'waf_allow_list',
			self::IP_BLOCK_RULES_FILE => 'waf_block_list',
		);
		foreach ( $files as $file => $variable ) {
			$path  = Waf_Runner::get_waf_file_path( $file );
			$empty = self::get_list_file( $variable, array() );
			if ( ! is_file( $path ) || file_get_contents( $path ) === $empty ) {
				continue;
			}

			Waf_Runner::initialize_filesystem();
			if ( ! $wp_filesystem->put_contents( $path, $empty ) ) {
				throw new File_System_Exception( 'Failed emptying list file: ' . $path );
			}
		}
	}

	/**
	 * The code for a file that checks an IP list.
	 *
	 * @param string   $variable Variable name.
	 * @param string[] $list     IP addresses.
	 * @return string
	 */
	private static function get_list_file( $variable, $list ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- It generates PHP.
		return "<?php\n\$$variable = " . var_export( $list, true ) . ";\nreturn \$waf->is_ip_in_array( \$$variable );\n";
	}
}
