<?php
/**
 * The Jetpack Connection manager class file.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\A8c_Mc_Stats;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Heartbeat;
use Automattic\Jetpack\Identity_Crisis;
use Automattic\Jetpack\Partner;
use Automattic\Jetpack\Roles;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;
use Automattic\Jetpack\Terms_Of_Service;
use Automattic\Jetpack\Tracking;
use IXR_Error;
use Jetpack_IXR_Client;
use Jetpack_Options;
use Jetpack_XMLRPC_Server;
use WP_Error;
use WP_User;

/**
 * The Jetpack Connection Manager class that is used as a single gateway between WordPress.com
 * and Jetpack.
 */
class Manager {
	/**
	 * Prefix of the transient holding the cached WordPress.com site record. The blog ID is
	 * appended so a reconnect to a different site cannot read the previous site's record.
	 *
	 * @since 9.0.0
	 *
	 * @var string
	 */
	const SITE_DATA_TRANSIENT_PREFIX = 'jetpack_site_data_';

	/**
	 * Per-site user option that carries an unusable owner across a Restore relink, which clears the stored errors.
	 *
	 * @since 9.18.0
	 *
	 * @var string
	 */
	const RELINK_OWNER_UNUSABLE_META = 'jetpack_relink_owner_unusable';

	/**
	 * Why `has_protected_owner()` answered false, and what would change it.
	 *
	 * `RE_EVALUATE` is the race: the gate said false, and by the time the state was classified the
	 * owner matched after all. It is not a problem to report, it is an instruction to ask again.
	 *
	 * @since 9.4.0
	 */
	const PO_STATE_NOT_ELIGIBLE               = 'NOT_ELIGIBLE';
	const PO_STATE_NEEDS_CONNECT_TO_ESTABLISH = 'NEEDS_CONNECT_TO_ESTABLISH';
	const PO_STATE_CAN_ESTABLISH              = 'CAN_ESTABLISH';
	const PO_STATE_NEEDS_OWNER_RECONNECT      = 'NEEDS_OWNER_RECONNECT';
	const PO_STATE_NEEDS_DIFFERENT_OWNER      = 'NEEDS_DIFFERENT_OWNER';
	const PO_STATE_RE_EVALUATE                = 'RE_EVALUATE';

	/**
	 * A copy of the raw POST data for signature verification purposes.
	 *
	 * @var string
	 */
	protected $raw_post_data;

	/**
	 * Verification data needs to be stored to properly verify everything.
	 *
	 * @var Object
	 */
	private $xmlrpc_verification = null;

	/**
	 * Plugin management object.
	 *
	 * @var Plugin
	 */
	private $plugin = null;

	/**
	 * Error handler object.
	 *
	 * @var Error_Handler
	 */
	public $error_handler = null;

	/**
	 * Jetpack_XMLRPC_Server object
	 *
	 * @var Jetpack_XMLRPC_Server
	 */
	public $xmlrpc_server = null;

	/**
	 * Holds extra parameters that will be sent along in the register request body.
	 *
	 * Use Manager::add_register_request_param to add values to this array.
	 *
	 * @since 1.26.0
	 * @var array
	 */
	private static $extra_register_params = array();

	/**
	 * We store ID's of users already disconnected to prevent multiple disconnect requests.
	 *
	 * @var array
	 */
	private static $disconnected_users = array();

	/**
	 * Connected users' roles before their first change this request, by blog ID and user ID.
	 *
	 * @var array
	 */
	private static $user_roles_before = array();

	/**
	 * Cached connection status.
	 *
	 * @var bool|null True if the site is connected, false if not, null if not determined yet.
	 */
	private static $is_connected = null;

	/**
	 * Memoized user ID of the connection owner.
	 * If undefined or invalid, set to 0.
	 *
	 * @var null|int
	 */
	private static $connection_owner_id = null;

	/**
	 * Tracks whether connection status invalidation hooks have been added.
	 *
	 * @var bool
	 */
	private static $connection_invalidators_added = false;

	/**
	 * The raw HTTP response of the registration request currently being processed.
	 *
	 * @var array|WP_Error|null
	 */
	private $last_register_response = null;

	/**
	 * Initialize the object.
	 * Make sure to call the "Configure" first.
	 *
	 * @param string $plugin_slug Slug of the plugin using the connection (optional, but encouraged).
	 *
	 * @see \Automattic\Jetpack\Config
	 */
	public function __construct( $plugin_slug = null ) {
		if ( $plugin_slug && is_string( $plugin_slug ) ) {
			$this->set_plugin_instance( new Plugin( $plugin_slug ) );
		}
	}

	/**
	 * Initializes required listeners. This is done separately from the constructors
	 * because some objects sometimes need to instantiate separate objects of this class.
	 *
	 * @todo Implement a proper nonce verification.
	 */
	public static function configure() {
		$manager = new self();

		add_filter(
			'jetpack_constant_default_value',
			__NAMESPACE__ . '\Utils::jetpack_api_constant_filter',
			10,
			2
		);

		$manager->setup_xmlrpc_handlers(
			null,
			$manager->has_connected_owner(),
			$manager->verify_xml_rpc_signature()
		);

		$manager->error_handler = Error_Handler::get_instance();

		if ( $manager->is_connected() ) {
			add_filter( 'xmlrpc_methods', array( $manager, 'public_xmlrpc_methods' ) );
			add_filter( 'shutdown', array( Package_Version_Tracker::class, 'update_on_shutdown' ) );
		}

		// This runs on priority 11 - at least one api method in the connection package is set to override a previously
		// existing method from the Jetpack plugin. Running later than Jetpack's api init ensures the override is successful.
		add_action( 'rest_api_init', array( $manager, 'initialize_rest_api_registration_connector' ), 11 );

		( new Nonce_Handler() )->init_schedule();

		add_action( 'plugins_loaded', __NAMESPACE__ . '\Plugin_Storage::configure', 100 );

		add_filter( 'map_meta_cap', array( $manager, 'jetpack_connection_custom_caps' ), 1, 4 );

		Heartbeat::init();
		add_filter( 'jetpack_heartbeat_stats_array', array( $manager, 'add_stats_to_heartbeat' ) );
		add_action( 'jetpack_verify_signature_error', array( $manager, 'track_xmlrpc_error' ) );

		if ( defined( 'WP_CLI' ) && \WP_CLI ) {
			\WP_CLI::add_command( 'jetpack-connection', CLI::class );
		}

		Webhooks::init( $manager );

		add_action( 'pre_update_jetpack_option_user_tokens', array( $manager, 'unbind_wpcom_user_ids_for_new_tokens' ), 10, 2 );
		add_action( 'jetpack_user_authorized', array( $manager, 'reconcile_protected_owner' ) );

		// While the owner still exists, so get_connection_owner_id() still finds them.
		add_action( 'delete_user', array( $manager, 'maybe_replace_removed_owner' ), 9, 1 );
		add_action( 'remove_user_from_blog', array( $manager, 'maybe_replace_removed_owner' ), 8, 1 );

		// Unlink user before deleting the user from WP.com.
		add_action( 'deleted_user', array( $manager, 'disconnect_user_force' ), 9, 1 );
		add_action( 'remove_user_from_blog', array( $manager, 'disconnect_user_force' ), 9, 1 );

		add_action( 'update_user_meta', array( $manager, 'remember_user_role' ), 10, 3 );

		// Add hooks for cleaning up account mismatch transients
		$user_account_status = new User_Account_Status();
		add_action( 'delete_user', array( $user_account_status, 'clean_account_mismatch_transients' ), 9, 1 );
		add_action( 'remove_user_from_blog', array( $user_account_status, 'clean_account_mismatch_transients' ), 9, 1 );
		add_action( 'user_register', array( $user_account_status, 'clean_account_mismatch_transients' ), 9, 1 );
		add_action( 'profile_update', array( $user_account_status, 'clean_account_mismatch_transients' ), 9, 1 );

		$manager->add_connection_status_invalidation_hooks();

		// Set up package version hook.
		add_filter( 'jetpack_package_versions', __NAMESPACE__ . '\Package_Version::send_package_version_to_tracker' );

		if ( defined( 'JETPACK__SANDBOX_DOMAIN' ) && JETPACK__SANDBOX_DOMAIN ) {
			( new Server_Sandbox() )->init();
		}

		// Initialize connection notices.
		new Connection_Notice();

		// Initialize token locks.
		new Tokens_Locks();

		// Initial Partner management.
		Partner::init();

		// WP 7.0+ Connectors screen card.
		Jetpack_Connector::init();

		// Site Health integration.
		Site_Health::init();
	}

	/**
	 * Adds hooks to invalidate the memoized connection status.
	 */
	private function add_connection_status_invalidation_hooks() {
		if ( self::$connection_invalidators_added ) {
			return;
		}

		// Force is_connected() to recompute after important actions.
		add_action( 'jetpack_site_registered', array( $this, 'reset_connection_status' ) );
		add_action( 'jetpack_site_disconnected', array( $this, 'reset_connection_status' ) );
		// Deletion doesn't fire `pre_update_jetpack_option_*`; see the action's docblock in `Tokens::delete_all()`.
		add_action( 'jetpack_connection_tokens_deleted', array( $this, 'reset_connection_status' ) );
		add_action( 'jetpack_sync_register_user', array( $this, 'reset_connection_status' ) );
		add_action( 'pre_update_jetpack_option_id', array( $this, 'reset_connection_status' ) );
		add_action( 'pre_update_jetpack_option_blog_token', array( $this, 'reset_connection_status' ) );
		add_action( 'pre_update_jetpack_option_user_token', array( $this, 'reset_connection_status' ) );
		add_action( 'pre_update_jetpack_option_user_tokens', array( $this, 'reset_connection_status' ) );
		add_action( 'pre_update_jetpack_option_master_user', array( $this, 'reset_connection_status' ) );
		// phpcs:ignore WPCUT.SwitchBlog.SwitchBlog -- wpcom flags **every** use of switch_blog, apparently expecting valid instances to ignore or suppress the sniff.
		add_action( 'switch_blog', array( $this, 'reset_connection_status' ) );
		add_action( 'jetpack_external_storage_provider_registered', array( $this, 'reset_connection_status' ), 10, 0 );

		self::$connection_invalidators_added = true;
	}

	/**
	 * Sets up the XMLRPC request handlers.
	 *
	 * @since 1.25.0 Deprecate $is_active param.
	 * @since 2.8.4 Deprecate $request_params param.
	 *
	 * @param array|null            $deprecated Deprecated. Not used.
	 * @param bool                  $has_connected_owner Whether the site has a connected owner.
	 * @param bool                  $is_signed whether the signature check has been successful.
	 * @param Jetpack_XMLRPC_Server $xmlrpc_server (optional) an instance of the server to use instead of instantiating a new one.
	 */
	public function setup_xmlrpc_handlers(
		$deprecated,
		$has_connected_owner,
		$is_signed,
		?Jetpack_XMLRPC_Server $xmlrpc_server = null
	) {
		add_filter( 'xmlrpc_blog_options', array( $this, 'xmlrpc_options' ), 1000, 2 );
		if ( $deprecated !== null ) {
			_deprecated_argument( __METHOD__, '2.8.4' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- We are using the 'for' request param to early return unless it's 'jetpack'.
		if ( ! isset( $_GET['for'] ) || 'jetpack' !== $_GET['for'] ) {
			return false;
		}

		// Alternate XML-RPC, via ?for=jetpack&jetpack=comms.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This just determines whether to handle the request as an XML-RPC request. The actual XML-RPC endpoints do the appropriate nonce checking where applicable. Plus we make sure to clear all cookies via require_jetpack_authentication called later in method.
		if ( isset( $_GET['jetpack'] ) && 'comms' === $_GET['jetpack'] ) {
			if ( ! Constants::is_defined( 'XMLRPC_REQUEST' ) ) {
				// Use the real constant here for WordPress' sake.
				define( 'XMLRPC_REQUEST', true );
			}

			add_action( 'template_redirect', array( $this, 'alternate_xmlrpc' ) );

			add_filter( 'xmlrpc_methods', array( $this, 'remove_non_jetpack_xmlrpc_methods' ), 1000 );
		}

		if ( ! Constants::get_constant( 'XMLRPC_REQUEST' ) ) {
			return false;
		}

		// Display errors can cause the XML to be not well formed.
		// This only affects Jetpack XML-RPC endpoints received from WordPress.com servers.
		// All other XML-RPC requests are unaffected.
		@ini_set( 'display_errors', false ); // phpcs:ignore

		if ( $xmlrpc_server ) {
			$this->xmlrpc_server = $xmlrpc_server;
		} else {
			$this->xmlrpc_server = new Jetpack_XMLRPC_Server();
		}

		$this->require_jetpack_authentication();

		if ( $is_signed ) {
			// If the site is connected either at a site or user level and the request is signed, expose the methods.
			// The callback is responsible to determine whether the request is signed with blog or user token and act accordingly.
			// The actual API methods.
			$callback = array( $this->xmlrpc_server, 'xmlrpc_methods' );

			// Hack to preserve $HTTP_RAW_POST_DATA.
			add_filter( 'xmlrpc_methods', array( $this, 'xmlrpc_methods' ) );

		} elseif ( $has_connected_owner ) {
			// The jetpack.authorize method should be available for unauthenticated users on a site with an
			// active Jetpack connection, so that additional users can link their account.
			$callback = array( $this->xmlrpc_server, 'authorize_xmlrpc_methods' );
		} else {
			// Any other unsigned request should expose the bootstrap methods.
			$callback = array( $this->xmlrpc_server, 'bootstrap_xmlrpc_methods' );
			new XMLRPC_Connector( $this );
		}

		add_filter( 'xmlrpc_methods', $callback );

		// Now that no one can authenticate, and we're whitelisting all XML-RPC methods, force enable_xmlrpc on.
		add_filter( 'pre_option_enable_xmlrpc', '__return_true' );
		return true;
	}

	/**
	 * Initializes the REST API connector on the init hook.
	 */
	public function initialize_rest_api_registration_connector() {
		new REST_Connector( $this );
	}

	/**
	 * Since a lot of hosts use a hammer approach to "protecting" WordPress sites,
	 * and just blanket block all requests to /xmlrpc.php, or apply other overly-sensitive
	 * security/firewall policies, we provide our own alternate XML RPC API endpoint
	 * which is accessible via a different URI. Most of the below is copied directly
	 * from /xmlrpc.php so that we're replicating it as closely as possible.
	 *
	 * @todo Tighten $wp_xmlrpc_server_class a bit to make sure it doesn't do bad things.
	 *
	 * @return never
	 */
	public function alternate_xmlrpc() {
		// Some browser-embedded clients send cookies. We don't want them.
		$_COOKIE = array();

		include_once ABSPATH . 'wp-admin/includes/admin.php';
		include_once ABSPATH . WPINC . '/class-IXR.php';
		include_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

		/**
		 * Filters the class used for handling XML-RPC requests.
		 *
		 * @since 1.7.0
		 * @since-jetpack 3.1.0
		 *
		 * @param string $class The name of the XML-RPC server class.
		 */
		$wp_xmlrpc_server_class = apply_filters( 'wp_xmlrpc_server_class', 'wp_xmlrpc_server' );
		$wp_xmlrpc_server       = new $wp_xmlrpc_server_class();

		// Fire off the request.
		nocache_headers();
		$wp_xmlrpc_server->serve_request();

		exit( 0 );
	}

	/**
	 * Removes all XML-RPC methods that are not `jetpack.*`.
	 * Only used in our alternate XML-RPC endpoint, where we want to
	 * ensure that Core and other plugins' methods are not exposed.
	 *
	 * @param array $methods a list of registered WordPress XMLRPC methods.
	 * @return array filtered $methods
	 */
	public function remove_non_jetpack_xmlrpc_methods( $methods ) {
		$jetpack_methods = array();

		foreach ( $methods as $method => $callback ) {
			if ( str_starts_with( $method, 'jetpack.' ) ) {
				$jetpack_methods[ $method ] = $callback;
			}
		}

		return $jetpack_methods;
	}

	/**
	 * Removes all other authentication methods not to allow other
	 * methods to validate unauthenticated requests.
	 */
	public function require_jetpack_authentication() {
		// Don't let anyone authenticate.
		$_COOKIE = array();
		remove_all_filters( 'authenticate' );
		remove_all_actions( 'wp_login_failed' );

		if ( $this->is_connected() ) {
			// Allow Jetpack authentication.
			add_filter( 'authenticate', array( $this, 'authenticate_jetpack' ), 10, 3 );
		}
	}

	/**
	 * Authenticates XML-RPC and other requests from the Jetpack Server
	 *
	 * @param WP_User|mixed $user user object if authenticated.
	 * @param string        $username username.
	 * @param string        $password password string.
	 * @return WP_User|mixed authenticated user or error.
	 */
	public function authenticate_jetpack( $user, $username, $password ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		if ( $user instanceof \WP_User ) {
			return $user;
		}

		$token_details = $this->verify_xml_rpc_signature();

		if ( ! $token_details ) {
			return $user;
		}

		if ( 'user' !== $token_details['type'] ) {
			return $user;
		}

		if ( ! $token_details['user_id'] ) {
			return $user;
		}

		nocache_headers();

		return new \WP_User( $token_details['user_id'] );
	}

	/**
	 * Verifies the signature of the current request.
	 *
	 * @return false|array
	 */
	public function verify_xml_rpc_signature() {
		if ( $this->xmlrpc_verification === null ) {
			$this->xmlrpc_verification = $this->internal_verify_xml_rpc_signature();

			if ( is_wp_error( $this->xmlrpc_verification ) ) {
				/**
				 * Action for logging XMLRPC signature verification errors. This data is sensitive.
				 *
				 * @since 1.7.0
				 * @since-jetpack 7.5.0
				 *
				 * @param WP_Error $signature_verification_error The verification error
				 */
				do_action( 'jetpack_verify_signature_error', $this->xmlrpc_verification );

				Error_Handler::get_instance()->report_error( $this->xmlrpc_verification );

			}
		}

		return is_wp_error( $this->xmlrpc_verification ) ? false : $this->xmlrpc_verification;
	}

	/**
	 * Verifies the signature of the current request.
	 *
	 * This function has side effects and should not be used. Instead,
	 * use the memoized version `->verify_xml_rpc_signature()`.
	 *
	 * @internal
	 * @todo Refactor to use proper nonce verification.
	 */
	private function internal_verify_xml_rpc_signature() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// It's not for us.
		if ( ! isset( $_GET['token'] ) || empty( $_GET['signature'] ) ) {
			return false;
		}

		// Skip XML-RPC signature verification for OAuth authorization flow.
		// OAuth uses GET requests without body-hash and has its own
		// signature verification in Authorize_Json_Api class.
		if ( isset( $_GET['action'] ) && $_GET['action'] === 'jetpack_json_api_authorization' ) {
			return false;
		}

		$signature_details = array(
			'token'     => isset( $_GET['token'] ) ? wp_unslash( $_GET['token'] ) : '',
			'timestamp' => isset( $_GET['timestamp'] ) ? wp_unslash( $_GET['timestamp'] ) : '',
			'nonce'     => isset( $_GET['nonce'] ) ? wp_unslash( $_GET['nonce'] ) : '',
			'body_hash' => isset( $_GET['body-hash'] ) ? wp_unslash( $_GET['body-hash'] ) : '',
			'method'    => isset( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( $_SERVER['REQUEST_METHOD'] ) : null,
			'url'       => wp_unslash( ( $_SERVER['HTTP_HOST'] ?? null ) . ( $_SERVER['REQUEST_URI'] ?? null ) ), // Temp - will get real signature URL later.
			'signature' => isset( $_GET['signature'] ) ? wp_unslash( $_GET['signature'] ) : '',
		);

		// Transport of the incoming request being verified. This signature-verification path
		// serves both XML-RPC requests and signed REST requests (REST_Authentication funnels
		// REST authentication into verify_xml_rpc_signature()), so the stored error type is
		// derived from the actual request context rather than hardcoded.
		$error_type      = $this->get_current_request_transport();
		$error_direction = 'incoming'; // Matches Error_Handler::DIRECTION_INCOMING — see build_connection_error_data() for why the constant is not referenced.

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		@list( $token_key, $version, $user_id ) = explode( ':', wp_unslash( $_GET['token'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$jetpack_api_version = Constants::get_constant( 'JETPACK__API_VERSION' );

		if (
			empty( $token_key )
				|| empty( $version )
				|| (string) $jetpack_api_version !== $version
		) {
			return new \WP_Error( 'malformed_token', 'Malformed token in request', $this->build_connection_error_data( $signature_details, $error_type, $error_direction ) );
		}

		if ( '0' === $user_id ) {
			$token_type = 'blog';
			$user_id    = 0;
		} else {
			$token_type = 'user';
			if ( empty( $user_id ) || ! ctype_digit( $user_id ) ) {
				return new \WP_Error(
					'malformed_user_id',
					'Malformed user_id in request',
					$this->build_connection_error_data( $signature_details, $error_type, $error_direction )
				);
			}
			$user_id = (int) $user_id;

			$user = new \WP_User( $user_id );
			if ( ! $user->exists() ) {
				return new \WP_Error(
					'unknown_user',
					sprintf( 'User %d does not exist', $user_id ),
					$this->build_connection_error_data( $signature_details, $error_type, $error_direction )
				);
			}
		}

		$token = $this->get_tokens()->get_access_token( $user_id, $token_key, false );
		if ( is_wp_error( $token ) ) {
			$token->add_data( $this->build_connection_error_data( $signature_details, $error_type, $error_direction ) );
			return $token;
		} elseif ( ! $token ) {
			// `get_access_token()` explains itself for every case but one: it returns a bare
			// `false` when the tokens are locked (Tokens::is_locked()). The lock is
			// one-shot and self-healing.
			return new \WP_Error(
				'tokens_locked',
				sprintf( 'Tokens are locked; %s:%s:%d could not be verified', $token_key, $version, $user_id ),
				$this->build_connection_error_data( $signature_details, $error_type, $error_direction )
			);
		}

		$jetpack_signature = new \Jetpack_Signature( $token->secret, (int) \Jetpack_Options::get_option( 'time_diff' ) );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Used to verify a cryptographic signature of the post data. Also a nonce is verified later in the function.
		if ( isset( $_POST['_jetpack_is_multipart'] ) ) {
			$post_data   = $_POST; // We need all of $_POST in order to verify a cryptographic signature of the post data.
			$file_hashes = array();
			foreach ( $post_data as $post_data_key => $post_data_value ) {
				if ( ! str_starts_with( $post_data_key, '_jetpack_file_hmac_' ) ) {
					continue;
				}
				$post_data_key                 = substr( $post_data_key, strlen( '_jetpack_file_hmac_' ) );
				$file_hashes[ $post_data_key ] = $post_data_value;
			}

			foreach ( $file_hashes as $post_data_key => $post_data_value ) {
				unset( $post_data[ "_jetpack_file_hmac_{$post_data_key}" ] );
				$post_data[ $post_data_key ] = $post_data_value;
			}

			ksort( $post_data );

			$body = http_build_query( stripslashes_deep( $post_data ) );
		} elseif ( $this->raw_post_data === null ) {
			$body = file_get_contents( 'php://input' );
		} else {
			$body = null;
		}
		// phpcs:enable

		$signature = $jetpack_signature->sign_current_request(
			array( 'body' => $body === null ? $this->raw_post_data : $body )
		);

		if ( null !== $jetpack_signature->current_request_url ) {
			$signature_details['url'] = $jetpack_signature->current_request_url;
		}

		// This path currently can't ever be true, unless a new path is added resulting
		// in $signature 'false', null or an empty string. Leaving for additional security.
		if ( ! $signature ) {
			return new \WP_Error(
				'could_not_sign',
				'Unknown signature error',
				$this->build_connection_error_data( $signature_details, $error_type, $error_direction )
			);
		} elseif ( is_wp_error( $signature ) ) {
			// Jetpack_Signature errors carry their own signature_details (or, for some codes,
			// no data at all) but never a type or direction; normalize them into the standard
			// error data shape so Error_Handler can attribute and store them.
			$signature_error_data = $signature->get_error_data();
			if ( isset( $signature_error_data['signature_details'] ) && is_array( $signature_error_data['signature_details'] ) ) {
				$signature_details = array_merge( $signature_details, $signature_error_data['signature_details'] );
			}
			$signature->add_data( $this->build_connection_error_data( $signature_details, $error_type, $error_direction ) );
			return $signature;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$timestamp = (int) $_GET['timestamp'];
		$nonce     = wp_unslash( (string) $_GET['nonce'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WP Core doesn't sanitize nonces either.
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Use up the nonce regardless of whether the signature matches.
		if ( ! ( new Nonce_Handler() )->add( $timestamp, $nonce ) ) {
			return new \WP_Error(
				'invalid_nonce',
				'Could not add nonce',
				$this->build_connection_error_data( $signature_details, $error_type, $error_direction )
			);
		}

		// Be careful about what you do with this debugging data.
		// If a malicious requester has access to the expected signature,
		// bad things might be possible.
		$signature_details['expected'] = $signature;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! hash_equals( $signature, wp_unslash( $_GET['signature'] ) ) ) {
			return new \WP_Error(
				'signature_mismatch',
				'Signature mismatch',
				$this->build_connection_error_data( $signature_details, $error_type, $error_direction )
			);
		}

		/**
		 * Action for additional token checking.
		 *
		 * @since 1.7.0
		 * @since-jetpack 7.7.0
		 *
		 * @param array $post_data request data.
		 * @param array $token_data token data.
		 */
		return apply_filters(
			'jetpack_signature_check_token',
			array(
				'type'      => $token_type,
				'token_key' => $token_key,
				'user_id'   => $token->external_user_id,
			),
			$token,
			$this->raw_post_data
		);
	}

	/**
	 * Determines the transport of the incoming request currently being verified.
	 *
	 * @since 8.9.0
	 *
	 * @return string Error_Handler::ERROR_TYPE_XMLRPC or Error_Handler::ERROR_TYPE_REST.
	 */
	private function get_current_request_transport() {
		$is_xmlrpc = defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST;

		// XMLRPC_REQUEST covers both /xmlrpc.php and the alternate XML-RPC endpoint, which
		// defines the constant itself (see setup_xmlrpc_handlers). Outside those, signed REST
		// requests are detected via the REST dispatch state. Anything else (e.g. signed
		// requests verified on the 'authenticate' filter for regular URLs) keeps the historic
		// XML-RPC label rather than guessing at a transport.
		$is_rest = ! $is_xmlrpc && ( function_exists( 'wp_is_rest_endpoint' ) ? wp_is_rest_endpoint() : ( defined( 'REST_REQUEST' ) && REST_REQUEST ) );

		// Signature verification can run before REST dispatch is set up: REST_Authentication
		// hooks `determine_current_user`, which any plugin can trigger early (e.g. by calling
		// wp_get_current_user() on plugins_loaded), before the REST_REQUEST constant exists.
		// In that window, recognize REST requests by their URL: the REST prefix in the path,
		// or the rest_route query argument used by sites without pretty permalinks.
		if ( ! $is_xmlrpc && ! $is_rest ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only used to classify the request transport.
			$has_rest_route_arg = isset( $_GET['rest_route'] );
			$request_path       = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed for path comparison only.
			$is_rest            = $has_rest_route_arg || false !== strpos( $request_path, '/' . rest_get_url_prefix() . '/' );
		}

		// The literals match Error_Handler::ERROR_TYPE_REST / ERROR_TYPE_XMLRPC — see
		// build_connection_error_data() for why the constants are not referenced.
		return $is_rest ? 'rest' : 'xmlrpc';
	}

	/**
	 * Builds the standardized connection error data attached to signature-verification errors.
	 *
	 * Wraps `Error_Handler::build_connection_error_data()`, falling back to the legacy
	 * error-data shape when the loaded Error_Handler predates that method: during a plugin
	 * update, an older version of the class can already be in memory while this file is the
	 * new one, and a mid-update request must never fatal. For the same reason, code in this
	 * class must not reference Error_Handler constants introduced along with that method
	 * ('xmlrpc', 'rest', 'local_state', 'incoming', 'outgoing') — use the literal values.
	 *
	 * @since 8.10.0
	 *
	 * @param array  $signature_details Details of the request signature being verified.
	 * @param string $error_type        The transport of the request: 'xmlrpc' or 'rest'.
	 * @param string $error_direction   The direction of the request: 'incoming' or 'outgoing'.
	 * @return array Error data for `WP_Error`.
	 */
	private function build_connection_error_data( $signature_details, $error_type, $error_direction ) {
		if ( ! method_exists( Error_Handler::class, 'build_connection_error_data' ) ) {
			return compact( 'signature_details', 'error_type' );
		}
		return Error_Handler::build_connection_error_data( $signature_details, $error_type, $error_direction );
	}

	/**
	 * Returns true if the current site is connected to WordPress.com and has the minimum requirements to enable Jetpack UI.
	 *
	 * This method is deprecated since version 1.25.0 of this package. Please use has_connected_owner instead.
	 *
	 * Since this method has a wide spread use, we decided not to throw any deprecation warnings for now.
	 *
	 * @deprecated 1.25.0
	 * @see Manager::has_connected_owner
	 * @return bool is the site connected?
	 */
	public function is_active() {
		return (bool) $this->get_tokens()->get_access_token( true );
	}

	/**
	 * Obtains an instance of the Tokens class.
	 *
	 * @return Tokens the Tokens object
	 */
	public function get_tokens() {
		return new Tokens();
	}

	/**
	 * Returns true if the site has both a token and a blog id, which indicates a site has been registered.
	 *
	 * @access public
	 * @deprecated 1.12.1 Use is_connected instead
	 * @see Manager::is_connected
	 *
	 * @return bool
	 */
	public function is_registered() {
		_deprecated_function( __METHOD__, '1.12.1' );
		return $this->is_connected();
	}

	/**
	 * Returns true if the site has both a token and a blog id, which indicates a site has been connected.
	 *
	 * @access public
	 * @since 1.21.1
	 *
	 * @return bool
	 */
	public function is_connected() {
		if ( self::$is_connected === null ) {
			if ( ! self::$connection_invalidators_added ) {
				$this->add_connection_status_invalidation_hooks();
			}

			$has_blog_id = (bool) \Jetpack_Options::get_option( 'id' );
			if ( $has_blog_id ) {
				self::$is_connected = (bool) $this->get_tokens()->get_access_token();
			} else {
				// Short-circuit, no need to check for tokens if there's no blog ID.
				self::$is_connected = false;
			}
		}
		return self::$is_connected;
	}

	/**
	 * Resets the memoized connection status.
	 * This will force the connection status to be recomputed on the next check.
	 *
	 * @since 5.0.0
	 */
	public function reset_connection_status() {
		self::$is_connected        = null;
		self::$connection_owner_id = null;
	}

	/**
	 * Returns true if the site has at least one connected administrator.
	 *
	 * @access public
	 * @since 1.21.1
	 *
	 * @return bool
	 */
	public function has_connected_admin() {
		return (bool) count( $this->get_connected_users( 'manage_options' ) );
	}

	/**
	 * Returns true if the site has any connected user.
	 *
	 * @access public
	 * @since 1.21.1
	 *
	 * @return bool
	 */
	public function has_connected_user() {
		return (bool) count( $this->get_connected_users( 'any', 1 ) );
	}

	/**
	 * Returns an array of users that have user tokens for communicating with wpcom.
	 * Able to select by specific capability.
	 *
	 * @since 9.9.1 Added $limit parameter.
	 *
	 * @param string   $capability The capability of the user.
	 * @param int|null $limit How many connected users to get before returning.
	 * @return WP_User[] Array of WP_User objects if found.
	 */
	public function get_connected_users( $capability = 'any', $limit = null ) {
		$connected_users = array();
		$user_tokens     = $this->get_tokens()->get_user_tokens();

		if ( ! is_array( $user_tokens ) || empty( $user_tokens ) ) {
			return $connected_users;
		}
		$connected_user_ids = array_keys( $user_tokens );

		if ( ! empty( $connected_user_ids ) ) {
			foreach ( $connected_user_ids as $id ) {
				// Check for capability.
				if ( 'any' !== $capability && ! user_can( $id, $capability ) ) {
					continue;
				}

				$user_data = get_userdata( $id );
				if ( $user_data instanceof \WP_User ) {
					$connected_users[] = $user_data;
					if ( $limit && count( $connected_users ) >= $limit ) {
						return $connected_users;
					}
				}
			}
		}

		return $connected_users;
	}

	/**
	 * The connected administrators other than the owner, who are the users update_connection_owner() accepts as a new owner.
	 *
	 * @since 9.24.0
	 *
	 * @return WP_User[]
	 */
	public function get_owner_candidates() {
		$admin_cap = ( new Roles() )->translate_role_to_cap( 'administrator' );
		if ( ! $admin_cap ) {
			return array();
		}

		$owner_id = (int) $this->get_connection_owner_id();

		return array_values(
			array_filter(
				$this->get_connected_users( $admin_cap ),
				function ( $user ) use ( $owner_id ) {
					return (int) $user->ID !== $owner_id;
				}
			)
		);
	}

	/**
	 * Returns true if the site has a connected Blog owner (master_user).
	 *
	 * @access public
	 * @since 1.21.1
	 *
	 * @return bool
	 */
	public function has_connected_owner() {
		return (bool) $this->get_connection_owner_id();
	}

	/**
	 * Returns true if the site is connected only at a site level.
	 *
	 * Note that we are explicitly checking for the existence of the master_user option in order to account for cases where we don't have any user tokens (user-level connection) but the master_user option is set, which could be the result of a problematic user connection.
	 *
	 * @access public
	 * @since 1.25.0
	 * @deprecated 1.27.0
	 *
	 * @return bool
	 */
	public function is_userless() {
		_deprecated_function( __METHOD__, '1.27.0', 'Automattic\\Jetpack\\Connection\\Manager::is_site_connection' );
		return $this->is_site_connection();
	}

	/**
	 * Returns true if the site is connected only at a site level.
	 *
	 * Note that we are explicitly checking for the existence of the master_user option in order to account for cases where we don't have any user tokens (user-level connection) but the master_user option is set, which could be the result of a problematic user connection.
	 *
	 * @access public
	 * @since 1.27.0
	 *
	 * @return bool
	 */
	public function is_site_connection() {
		return $this->is_connected() && ! $this->has_connected_user() && ! \Jetpack_Options::get_option( 'master_user' );
	}

	/**
	 * Checks to see if the connection owner of the site is missing.
	 *
	 * @return bool
	 */
	public function is_missing_connection_owner() {
		$connection_owner = $this->get_connection_owner_id();
		if ( ! get_user_by( 'id', $connection_owner ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Returns true if the user with the specified identifier is connected to
	 * WordPress.com.
	 *
	 * @param int $user_id the user identifier. Default is the current user.
	 * @return bool Boolean is the user connected?
	 */
	public function is_user_connected( $user_id = false ) {
		$user_id = false === $user_id ? get_current_user_id() : absint( $user_id );
		if ( ! $user_id ) {
			return false;
		}

		return (bool) $this->get_tokens()->get_access_token( $user_id );
	}

	/**
	 * Returns the local user ID of the connection owner.
	 *
	 * @return bool|int Returns the ID of the connection owner or False if no connection owner found.
	 */
	public function get_connection_owner_id() {
		// Check if the memoized value is available.
		if ( null === self::$connection_owner_id ) {
			$owner                     = $this->get_connection_owner();
			self::$connection_owner_id = $owner instanceof \WP_User ? $owner->ID : 0;
		}

		// If the ID is set to 0, there's no valid connection owner.
		return self::$connection_owner_id > 0 ? self::$connection_owner_id : false;
	}

	/**
	 * Get the wpcom user data of the current|specified connected user.
	 *
	 * Fetches the data from the WordPress.com `jetpack-wpcom-user-data` REST endpoint
	 * with a signed request as the connected user. Routing this through
	 * Client::remote_request() (rather than the legacy `wpcom.getUser` XML-RPC method)
	 * ensures any connection errors are captured by the Error_Handler.
	 *
	 * @since 8.8.1 Fetch the data over REST instead of the `wpcom.getUser` XML-RPC method.
	 *
	 * @param int|null $user_id the user identifier.
	 * @return bool|array An array with the WPCOM user data on success, false otherwise.
	 */
	public function get_connected_user_data( $user_id = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Check if the user is connected and return false otherwise.
		if ( ! $this->is_user_connected( $user_id ) ) {
			return false;
		}

		$transient_key    = "jetpack_connected_user_data_$user_id";
		$cached_user_data = get_transient( $transient_key );

		if ( 'error' === $cached_user_data ) {
			return false;
		}

		if ( $cached_user_data ) {
			return $cached_user_data;
		}

		$blog_id = (int) \Jetpack_Options::get_option( 'id' );

		// Build a signed request as the connected user. We can't use
		// Client::wpcom_json_api_request_as_user() because it always signs as the
		// current user, whereas this method may be called for an arbitrary $user_id.
		$args            = Client::validate_args_for_wpcom_json_api_request(
			"/sites/{$blog_id}/jetpack-wpcom-user-data",
			'2',
			array( 'method' => 'GET' )
		);
		$args['user_id'] = $user_id;

		$response = Client::remote_request( $args );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			// Cache errors briefly so a failing remote request doesn't result in
			// a blocking request on every call, e.g. on each admin page
			// load via Initial_State::set_connection_script_data().
			set_transient( $transient_key, 'error', 5 * MINUTE_IN_SECONDS );

			return false;
		}

		$user_data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $user_data ) || empty( $user_data ) ) {
			set_transient( $transient_key, 'error', 5 * MINUTE_IN_SECONDS );

			return false;
		}

		set_transient( $transient_key, $user_data, DAY_IN_SECONDS );

		return $user_data;
	}

	/**
	 * Returns the WordPress.com user ID of a connected user.
	 *
	 * Answers only for a user who currently holds a token: the binding outlives any one token, so
	 * connectedness is checked here rather than inferred from a row existing. Resolving an unbound
	 * user costs a blocking request to WordPress.com, so this is not safe to call per row.
	 *
	 * @since 9.2.0
	 *
	 * @param int|false $user_id The local user identifier. Default is the current user.
	 * @return int The WordPress.com user ID, or 0 if it could not be determined.
	 */
	public function resolve_wpcom_user_id( $user_id = false ) {
		$user_id = $user_id ? absint( $user_id ) : get_current_user_id();

		// The binding outlives the token, unlike the transient behind `get_connected_user_data()`,
		// so connectedness is checked here rather than left to the lookup below.
		if ( ! $user_id || ! $this->is_user_connected( $user_id ) ) {
			return 0;
		}

		$bound = Utils::get_wpcom_user_id( $user_id );

		if ( $bound ) {
			return $bound;
		}

		$user_data = $this->get_connected_user_data( $user_id );

		// Callers must read 0 as "unknown", never as "no match": a failed lookup lands here too.
		if ( empty( $user_data['ID'] ) ) {
			return 0;
		}

		Utils::set_wpcom_user_id( $user_id, (int) $user_data['ID'] );

		return (int) $user_data['ID'];
	}

	/**
	 * Drop the stored WordPress.com identity of any user whose token is new: the bound user ID, the
	 * saved Tracks ID, and the cached user data either would be re-resolved from.
	 *
	 * Every path that changes a user's token writes the `user_tokens` option, so this covers
	 * authorize, remote connect and the REST endpoint alike. A token that is added or replaced can
	 * name a different WordPress.com account, so any binding it would answer with is unverified. A
	 * token merely removed leaves the binding correct, and other subsystems store their own meaning
	 * in the same meta, so removals are left alone.
	 *
	 * @internal Hooked on `pre_update_jetpack_option_user_tokens`, which fires before the write.
	 * @since 9.2.0
	 * @since 9.19.0 Also drops the saved Tracks ID and the cached user data.
	 *
	 * @param string $name  The option name.
	 * @param mixed  $value The tokens about to be written.
	 */
	public function unbind_wpcom_user_ids_for_new_tokens( $name, $value ) {
		if ( ! is_array( $value ) ) {
			return;
		}

		// A site disconnect deletes the option outright, so the first write back has nothing to
		// diff against — treat that as every token being new rather than skipping the check.
		$previous = \Jetpack_Options::get_option( 'user_tokens' );
		$previous = is_array( $previous ) ? $previous : array();

		// Iterating the incoming tokens covers a token being added as well as replaced, and skips
		// removal for free: a user absent from the new set is never visited.
		foreach ( $value as $user_id => $token ) {
			if ( ( $previous[ $user_id ] ?? null ) !== $token ) {
				$this->unbind_wpcom_user_id( $user_id );
			}
		}
	}

	/**
	 * Drop what the site remembers of the WordPress.com account a user's previous token named.
	 *
	 * @since $$next-version$$
	 *
	 * @param int $user_id The local user ID.
	 */
	public function unbind_wpcom_user_id( $user_id ) {
		Utils::delete_wpcom_user_id( $user_id );
		delete_user_meta( $user_id, 'jetpack_tracks_wpcom_id' );
		// Otherwise both IDs can be re-resolved from the previous account's cached data.
		delete_transient( "jetpack_connected_user_data_$user_id" );
	}

	/**
	 * Drop the cached WordPress.com site record.
	 *
	 * A caller that fetched the record by another route holds something newer than the cache can,
	 * and `jetpack_site_data_fetched` fires on a cached read too. The cached copy has to go, or it
	 * keeps announcing the older record and undoes what that caller stored.
	 *
	 * @since 9.0.0
	 *
	 * @return void
	 */
	public static function delete_cached_site_data() {
		$site_id = \Jetpack_Options::get_option( 'id' );

		if ( $site_id ) {
			delete_transient( self::SITE_DATA_TRANSIENT_PREFIX . $site_id );
		}
	}

	/**
	 * Fetch the site's own record from the WordPress.com `/sites/%d` endpoint.
	 *
	 * The result is cached briefly. Every plugin that bundles this package serves this route, and
	 * the Jetpack dashboard requests it on mount, so an uncached read means a blocking round trip
	 * per render.
	 *
	 * @since 8.10.0
	 *
	 * @return object|WP_Error The decoded site record, or an error describing the failure.
	 */
	public function get_connected_site_data() {
		$site_id = \Jetpack_Options::get_option( 'id' );

		if ( ! $site_id ) {
			return new WP_Error( 'site_id_missing', '', array( 'api_error_code' => 'site_id_missing' ) );
		}

		$sandbox_secret = null;

		// An array cookie (`store_sandbox[]=`) carries no secret to send, and `filter_var()` turns
		// it into `false`.
		if ( isset( $_COOKIE['store_sandbox'] ) && is_string( $_COOKIE['store_sandbox'] ) ) {
			// Keep only RFC 6265 cookie-octets so the value cannot break out of the Cookie header.
			$sandbox_secret = preg_replace( '/[^\x21-\x7E]|[";,\\\\]/', '', filter_var( wp_unslash( $_COOKIE['store_sandbox'] ) ) );

			// An empty cookie, or one the sanitizer strips to nothing, is not a sandbox secret.
			// Counting it as one opts the request out of the cache with no sandbox to reach.
			if ( '' === $sandbox_secret ) {
				$sandbox_secret = null;
			}
		}

		// A sandboxed request must neither read the shared cache nor seed it with sandbox data.
		$sandboxed     = null !== $sandbox_secret;
		$transient_key = self::SITE_DATA_TRANSIENT_PREFIX . $site_id;

		// WordPress.com itself requests this route right after a purchase, for the side effect of
		// the `jetpack_site_data_fetched` consumers storing the new plan. Those requests arrive
		// signed with a connection token, which no browser request carries. A cached read would
		// hand that refresh the pre-purchase record and turn it into a no-op, so a signed request
		// always reads from WordPress.com and replaces the cache with the record it fetched.
		$signed = Rest_Authentication::is_signed_with_blog_token() || Rest_Authentication::is_signed_with_user_token();

		$result = ( $sandboxed || $signed ) ? false : get_transient( $transient_key );

		// Only the array shape stored below can be served. A `pre_transient_*` filter or a damaged
		// object cache entry can hand back anything, and a non-array would throw on
		// `$result['body']` for every request until the entry expired, so it reads as a miss.
		if ( ! is_array( $result ) ) {
			$result = $this->fetch_connected_site_data( $site_id, $sandbox_secret );

			// A signed read that failed must not replace a still-usable cached record with the failure.
			if ( ! $sandboxed && ! ( $signed && isset( $result['error'] ) ) ) {
				// Failures expire sooner so an outage recovers without waiting out a full success window.
				set_transient(
					$transient_key,
					$result,
					isset( $result['error'] ) ? 2 * MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS
				);
			}
		}

		if ( isset( $result['error'] ) ) {
			return new WP_Error( 'site_data_fetch_failed', '', $result['error'] );
		}

		/**
		 * Fires after the site record was served, whether it was fetched or read from the cache.
		 *
		 * Consumers that cache anything derived from the record, such as the current plan,
		 * can refresh it here.
		 *
		 * This fires on a cached read too, so a consumer stays in step with every request that
		 * serves the record rather than only the ones that reached WordPress.com.
		 *
		 * The record is passed as an array rather than the object this method returns, so that a
		 * listener cannot mutate the instance that becomes the REST response.
		 *
		 * @since 9.0.0
		 *
		 * @param array $record The decoded site record from the WordPress.com `/sites/%d` endpoint.
		 */
		do_action( 'jetpack_site_data_fetched', json_decode( $result['body'], true ) );

		return json_decode( $result['body'] );
	}

	/**
	 * Request the site record from WordPress.com.
	 *
	 * Returns a cacheable array rather than the decoded record so that both outcomes survive a
	 * round trip through a transient.
	 *
	 * @since 9.0.0
	 *
	 * @param int         $site_id        The WordPress.com blog ID.
	 * @param string|null $sandbox_secret Sanitized store sandbox cookie value, or null when not sandboxed.
	 * @return array Either `array( 'body' => string )` or `array( 'error' => array )`.
	 */
	private function fetch_connected_site_data( $site_id, $sandbox_secret ) {
		$args = array( 'headers' => array() );

		// Allow use a store sandbox. Internal ref: PCYsg-IA-p2.
		if ( null !== $sandbox_secret ) {
			$args['headers']['Cookie'] = "store_sandbox=$sandbox_secret;";
		}

		$response = Client::wpcom_json_api_request_as_blog( sprintf( '/sites/%d', $site_id ) . '?force=wpcom', '1.1', $args );
		$body     = wp_remote_retrieve_body( $response );
		$data     = $body ? json_decode( $body ) : null;

		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			$error_info = array(
				'api_error_code' => null,
				'api_http_code'  => wp_remote_retrieve_response_code( $response ),
			);

			if ( is_wp_error( $response ) ) {
				$error_info['api_error_code'] = $response->get_error_code() ? wp_strip_all_tags( $response->get_error_code() ) : null;
			} elseif ( $data && ! empty( $data->error ) ) {
				$error_info['api_error_code'] = is_string( $data->error ) ? wp_strip_all_tags( $data->error ) : null;
			}

			return array( 'error' => $error_info );
		}

		if ( ! is_object( $data ) ) {
			return array(
				'error' => array(
					'api_error_code' => 'invalid_body',
					'api_http_code'  => 200,
				),
			);
		}

		return array( 'body' => $body );
	}

	/**
	 * Returns a user object of the connection owner.
	 *
	 * @return WP_User|false False if no connection owner found.
	 */
	public function get_connection_owner() {
		$user_id = \Jetpack_Options::get_option( 'master_user' );
		if ( ! $user_id ) {
			return false;
		}

		// Make sure user is connected.
		$user_token = $this->get_tokens()->get_access_token( $user_id );

		$connection_owner = false;

		if ( $user_token && is_object( $user_token ) && isset( $user_token->external_user_id ) ) {
			$connection_owner = get_userdata( $user_token->external_user_id );
		}

		// Reporting is best-effort and must never fatal a request running mid-plugin-update:
		// skip it when the already-loaded Error_Handler is a stale version predating the factory.
		if ( $connection_owner === false && method_exists( Error_Handler::class, 'build_connection_wp_error' ) ) {
			Error_Handler::get_instance()->report_error(
				Error_Handler::build_connection_wp_error(
					'invalid_connection_owner',
					'Invalid connection owner',
					array( 'token' => '' ),
					'local_state', // Error_Handler::ERROR_TYPE_LOCAL_STATE.
					'', // Local-state errors describe the site's database, not a request, so they have no direction.
					array(
						'user_id'        => $user_id,
						'has_user_token' => (bool) $user_token,
					)
				),
				false,
				true
			);
		}

		if ( $connection_owner && $this->is_connection_owner_not_admin() && method_exists( Error_Handler::class, 'build_connection_wp_error' ) ) {
			Error_Handler::get_instance()->report_error(
				Error_Handler::build_connection_wp_error(
					'connection_owner_not_admin',
					'Connection owner is not an administrator',
					array( 'token' => '' ),
					'local_state', // Error_Handler::ERROR_TYPE_LOCAL_STATE.
					'',
					array( 'user_id' => $connection_owner->ID )
				),
				false,
				true
			);
		}

		return $connection_owner;
	}

	/**
	 * Whether the recorded connection owner still exists but is no longer an administrator.
	 *
	 * @since 9.20.0
	 *
	 * @return bool
	 */
	public function is_connection_owner_not_admin() {
		$owner = get_userdata( (int) \Jetpack_Options::get_option( 'master_user' ) );

		return $owner instanceof \WP_User && ! user_can( $owner, ( new Roles() )->translate_role_to_cap( 'administrator' ) );
	}

	/**
	 * Returns true if the provided user is the Jetpack connection owner.
	 * If user ID is not specified, the current user will be used.
	 *
	 * @param int|bool $user_id the user identifier. False for current user.
	 * @return bool True the user the connection owner, false otherwise.
	 */
	public function is_connection_owner( $user_id = false ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		return ( (int) $user_id ) === $this->get_connection_owner_id();
	}

	/**
	 * Determines whether the connection ownership can be transferred to another user.
	 *
	 * The default Jetpack connection uses a transferable ownership model; a set protected owner
	 * anchor locks it. This is the single chokepoint used both when deciding which
	 * connection-error CTA to surface and when performing an ownership change.
	 *
	 * @since 8.8.0
	 * @since 9.3.0 A locked protected owner anchor makes ownership non-transferable.
	 * @since 9.11.0 The `jetpack_connection_ownership_transferable` filter is deprecated.
	 *
	 * @return bool True if ownership can be transferred, false if it is locked.
	 */
	public function is_ownership_transferable() {
		// Keyed on the anchor, never on has_protected_owner(): an owner who does not match the
		// anchor is exactly when ownership must stay locked.
		if ( Protected_Owner::is_locked() ) {
			return false;
		}

		/**
		 * Filters whether the Jetpack connection ownership can be transferred.
		 *
		 * Return `false` to lock ownership on a site without a protected owner anchor. The
		 * anchored owner may still transfer ownership despite this deprecated filter.
		 *
		 * @since 8.8.0
		 * @deprecated 9.11.0 The protected owner anchor is the only supported ownership lock.
		 *
		 * @param bool $transferable Whether ownership can be transferred. Default true.
		 */
		return (bool) apply_filters_deprecated( 'jetpack_connection_ownership_transferable', array( true ), 'package-9.11.0', '', __( 'The protected owner anchor is the only ownership lock.', 'jetpack-connection' ) );
	}

	/**
	 * Whether a protected owner is required right now.
	 *
	 * Evaluated at the moment of the request, not as a standing declaration: a consumer may
	 * legitimately answer false while it is installed and active — running in test mode, say —
	 * and true only at the lifecycle moment that binds something to the owner's identity.
	 *
	 * @since 9.3.0
	 *
	 * @return bool True if a protected owner is required at this moment. Default false.
	 */
	public function requires_protected_owner() {
		/**
		 * Filters whether a protected owner is required at this moment.
		 *
		 * Return `true` at the point a feature is about to bind to the connection owner's
		 * identity. Answering false at other times is expected and supported.
		 *
		 * @since 9.3.0
		 *
		 * @param bool $required Whether a protected owner is required. Default false.
		 */
		return (bool) apply_filters( 'jetpack_connection_requires_protected_owner', false );
	}

	/**
	 * Whether the connection owner is the protected owner the anchor names.
	 *
	 * This is the question consumers gate on before binding anything to the owner's identity.
	 *
	 * Reads the binding of the current owner rather than searching for whoever holds the anchored
	 * ID, so a row on any other user cannot affect the answer. Requiring the owner to hold a live
	 * token on top of that is what keeps a row written by another subsystem from ever satisfying
	 * this: both halves are load-bearing, and there are tests for each.
	 *
	 * @since 9.3.0
	 *
	 * @return bool
	 */
	public function has_protected_owner() {
		$anchor = Protected_Owner::get_locked();

		if ( ! $anchor ) {
			return false;
		}

		$owner_id = $this->get_connection_owner_id();

		if ( ! $owner_id ) {
			return false;
		}

		return $this->resolve_wpcom_user_id( $owner_id ) === (int) $anchor['wpcom_user_id'];
	}

	/**
	 * Classify why `has_protected_owner()` answered false, and what would change it.
	 *
	 * Deliberately inspects only what the gate inspects — the anchor and the current connection
	 * owner — so the two can never disagree about the same site. Anything needing a user search or
	 * a reachability probe is a different question and is not answered here.
	 *
	 * `is_current_user_the_po` is a hint for copy, not a gate.
	 *
	 * @since 9.4.0
	 *
	 * @return array{status: string, is_current_user_the_po: bool}
	 */
	public function resolve_protected_owner_state() {
		$anchor     = Protected_Owner::get_locked();
		$current_id = get_current_user_id();

		$is_current_user_the_po = $this->current_user_holds_anchor();

		if ( ! $anchor ) {
			$roles = new Roles();

			if ( ! current_user_can( 'jetpack_connect' ) || ! current_user_can( $roles->translate_role_to_cap( 'administrator' ) ) ) {
				// Eligibility is being an admin, not holding the master slot.
				$status = self::PO_STATE_NOT_ELIGIBLE;
			} elseif ( ! $this->is_user_connected( $current_id ) ) {
				// A WordPress.com identity has to exist before it can be confirmed and locked.
				$status = self::PO_STATE_NEEDS_CONNECT_TO_ESTABLISH;
			} else {
				$status = self::PO_STATE_CAN_ESTABLISH;
			}
		} else {
			$owner_id       = $this->get_connection_owner_id();
			$owner_wpcom_id = $owner_id ? $this->resolve_wpcom_user_id( $owner_id ) : 0;

			if ( ! $owner_wpcom_id ) {
				// A zero is "could not determine", never "does not match", so an owner whose
				// identity cannot be confirmed is reported as needing to reconnect, not replaced.
				$status = self::PO_STATE_NEEDS_OWNER_RECONNECT;
			} elseif ( $owner_wpcom_id !== (int) $anchor['wpcom_user_id'] ) {
				// Legitimate, not broken: the first admin to connect takes a vacant master slot,
				// so an agency can hold it while the protected owner is away.
				$status = self::PO_STATE_NEEDS_DIFFERENT_OWNER;
			} else {
				$status = self::PO_STATE_RE_EVALUATE;
			}
		}

		return array(
			'status'                 => $status,
			'is_current_user_the_po' => $is_current_user_the_po,
		);
	}

	/**
	 * Reconcile this site's protected owner against WordPress.com, which is the owner of record.
	 *
	 * Runs at connect, when the site has a fresh user token and an answer is cheap, and only once
	 * something is anchored: a site with no protected owner asks nothing and behaves as it did
	 * before this existed. One answer settles the rest — whether an owner still exists, whether
	 * the anchor names them, and whether the user connecting is them — so the anchor, the binding
	 * and the master slot are decided together rather than from two calls that could disagree.
	 *
	 * Only an answer moves anything. Unreachable, refused, unimplemented and malformed leave the
	 * anchor exactly as it was: it was confirmed once, and a request that never arrived is no
	 * evidence against it.
	 *
	 * @internal Hooked on `jetpack_user_authorized`.
	 * @since 9.8.0
	 *
	 * @return bool Whether WordPress.com confirmed the anchored identity.
	 */
	public function reconcile_protected_owner() {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return false;
		}

		$anchor = Protected_Owner::get();

		// Nothing anchored is nothing to reconcile, and a site with no protected owner must behave
		// exactly as it did before this existed — including making no request. Such a site reaches
		// an owner through the claim instead, which is where confirming belongs.
		if ( ! $anchor ) {
			return false;
		}

		$record = $this->query_protected_owner_record( (int) $anchor['wpcom_user_id'] );

		// Silence is not an answer. Unreachable, refused and unimplemented leave the anchor exactly
		// as it was: it was confirmed once, and a request that never arrived is no evidence against
		// it. Dropping a good lock because WordPress.com had a bad minute costs a merchant their
		// payouts until the owner happens to connect again.
		if ( ! is_array( $record ) || ! isset( $record['has_owner'] ) ) {
			return false;
		}

		// WordPress.com no longer has an owner of record, so neither does this site. Support
		// clearing it at that end is how a wrongly anchored site recovers.
		if ( ! $record['has_owner'] ) {
			Protected_Owner::clear();

			return false;
		}

		$caller_wpcom_user_id = (int) ( $record['caller_wpcom_user_id'] ?? 0 );

		// The identity is disclosed only to the owner it names, so this is the one branch that can
		// learn it — and what it settles is which account the anchor should name, since
		// WordPress.com may have moved the owner since this site last asked.
		if ( ! empty( $record['is_caller'] ) ) {
			return $this->adopt_protected_owner( $user_id, $caller_wpcom_user_id, $anchor );
		}

		// Connecting cleared this, and it is the caller's own identity rather than the owner's, so
		// it is written whoever they are. Nothing is anchored on this path, so an early write
		// cannot strand a half-finished lock.
		if ( $caller_wpcom_user_id ) {
			Utils::set_wpcom_user_id( $user_id, $caller_wpcom_user_id );
		}

		// Somebody else is connecting. WordPress.com confirms the anchored identity rather than
		// naming the owner, so the answer is the same whoever asks.
		if ( empty( $record['matches'] ) ) {
			Protected_Owner::clear();

			return false;
		}

		return true;
	}

	/**
	 * Take WordPress.com's word that the connecting user owns this site.
	 *
	 * @since 9.8.0
	 *
	 * @param int        $user_id       The connecting local user.
	 * @param int        $wpcom_user_id The connecting user's WordPress.com identity, which this
	 *                                  branch has just been told is the owner of record.
	 * @param array|null $anchor        What this site has anchored, if anything.
	 * @return bool Whether the anchor now names that identity.
	 */
	private function adopt_protected_owner( $user_id, $wpcom_user_id, $anchor ) {
		// An owner without an identity is a malformed answer, and trusting it would lock the site
		// to nobody.
		if ( ! $wpcom_user_id ) {
			return false;
		}

		// Anchored before the binding, so a failed write leaves nothing behind for a later
		// connection to build on. Re-pointing only moves the cached local ID, so it is right only
		// while the anchored identity is the one WordPress.com just confirmed.
		if ( $anchor && (int) $anchor['wpcom_user_id'] === $wpcom_user_id ) {
			Protected_Owner::repoint( $user_id );
		} elseif ( ! Protected_Owner::set( $wpcom_user_id, $user_id ) ) {
			return false;
		}

		// Connecting clears the binding, so this writes back the one the answer just confirmed.
		Utils::set_wpcom_user_id( $user_id, $wpcom_user_id );

		// Eligibility for the master slot is being an administrator here, which the owner of record
		// need not be.
		if ( user_can( $user_id, ( new Roles() )->translate_role_to_cap( 'administrator' ) )
			&& (int) \Jetpack_Options::get_option( 'master_user' ) !== $user_id ) {
			\Jetpack_Options::update_option( 'master_user', $user_id );
		}

		return true;
	}

	/**
	 * Ask WordPress.com whether it still holds the anchored identity as this site's owner.
	 *
	 * Split from `reconcile_protected_owner()` so the decision it drives can be exercised without a
	 * network, which is the half worth testing: every branch of it changes whether a site gates a
	 * live feature. The anchored ID is sent so the answer confirms rather than discloses.
	 *
	 * @since 9.8.0
	 *
	 * @param int $anchored_wpcom_user_id The WordPress.com identity this site has anchored.
	 * @return array|null The record, or null when WordPress.com could not answer.
	 */
	protected function query_protected_owner_record( $anchored_wpcom_user_id ) {
		return $this->request_protected_owner_record(
			'/reconcile',
			array( 'anchored_wpcom_user_id' => (int) $anchored_wpcom_user_id )
		);
	}

	/**
	 * Claim this site's protected ownership for the current user with WordPress.com.
	 *
	 * Split from `set_protected_owner()` so the decision it drives can be exercised without a
	 * network. The identity travels in the signature rather than the payload, so nothing is sent.
	 *
	 * @since 9.8.0
	 *
	 * @return array|null The record, or null when WordPress.com could not answer.
	 */
	protected function assert_protected_owner_record() {
		return $this->request_protected_owner_record();
	}

	/**
	 * Give up this site's protected ownership with WordPress.com.
	 *
	 * Split from `release_protected_owner()` so the decision it drives can be exercised without a
	 * network. The identity travels in the signature rather than the payload, so WordPress.com
	 * decides whether the caller is the owner it holds.
	 *
	 * @since 9.9.0
	 *
	 * @return array|null The record, or null when WordPress.com could not answer.
	 */
	protected function relinquish_protected_owner_record() {
		return $this->request_protected_owner_record( '/release' );
	}

	/**
	 * Call this site's protected-owner resource on WordPress.com, signed as the current user.
	 *
	 * @since 9.8.1
	 *
	 * @param string     $route The route below the resource, empty for the resource itself.
	 * @param array|null $body  The request body, or null to send none.
	 * @return array|null The record, or null when WordPress.com could not answer.
	 */
	private function request_protected_owner_record( $route = '', $body = null ) {
		$path = sprintf(
			'/sites/%d/jetpack-protected-owner%s',
			(int) \Jetpack_Options::get_option( 'id' ),
			$route
		);

		$response = Client::wpcom_json_api_request_as_user( $path, '2', array( 'method' => 'POST' ), $body );

		// Anything but a 200 is silence rather than an answer: unreachable, refused, or a
		// WordPress.com that does not implement the route. Every caller fails closed on null.
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$record = json_decode( wp_remote_retrieve_body( $response ), true );

		return is_array( $record ) ? $record : null;
	}

	/**
	 * Record a user as the protected owner and promote them to connection owner.
	 *
	 * Gated on `jetpack_connect` rather than on a role: a host can narrow that capability and
	 * multisite does. It is false while the package is unconfigured, so a caller that has not
	 * registered the connection's capabilities is refused rather than trusted.
	 *
	 * @since 9.3.0
	 * @since 9.6.0 No longer takes how the owner was confirmed.
	 * @since 9.8.0 WordPress.com records the owner before anything is anchored here.
	 *
	 * @param int $user_id The local user to anchor.
	 * @return true|WP_Error True on success, WP_Error otherwise.
	 */
	public function set_protected_owner( $user_id ) {
		// Authorization precedes validation, so an unauthorized caller cannot use the argument
		// errors below to learn which users are administrators or hold a token.
		if ( ! current_user_can( 'jetpack_connect' ) ) {
			return new WP_Error(
				'protected_owner_forbidden',
				__( 'You do not have permission to manage the protected owner.', 'jetpack-connection' ),
				array( 'status' => 403 )
			);
		}

		$user_id = absint( $user_id );
		$roles   = new Roles();

		if ( ! user_can( $user_id, $roles->translate_role_to_cap( 'administrator' ) ) ) {
			return new WP_Error(
				'protected_owner_not_admin',
				__( 'The protected owner must be an administrator.', 'jetpack-connection' ),
				array( 'status' => 400 )
			);
		}

		// The claim is signed as the current user, so it can only ever anchor the current user.
		// Anchoring somebody else would be an owner assignment they never agreed to.
		if ( $user_id !== get_current_user_id() ) {
			return new WP_Error(
				'protected_owner_not_self',
				__( 'A protected owner can only be recorded by the user confirming it.', 'jetpack-connection' ),
				array( 'status' => 400 )
			);
		}

		// A stored binding that already disagrees with the anchor is enough to refuse. WordPress.com
		// is still asked when this user has no binding, because that answer is what names them.
		if ( $this->local_anchor_names_someone_else( (int) Utils::get_wpcom_user_id( $user_id ) ) ) {
			return $this->protected_owner_claimed_by_other();
		}

		// WordPress.com is asked before anything is written here. It owns the record, so a claim it
		// has not accepted must not leave a locked anchor behind on this site.
		$record = $this->assert_protected_owner_record();

		// Fail closed: unreachable, refused, or a WordPress.com that does not implement the call.
		// A site that cannot get an answer must not end up protecting anybody on its own say-so.
		if ( ! is_array( $record ) || empty( $record['status'] ) ) {
			return new WP_Error(
				'protected_owner_unconfirmed',
				__( 'Could not reach WordPress.com to confirm the protected owner.', 'jetpack-connection' ),
				array( 'status' => 503 )
			);
		}

		// Somebody else already holds this site. Beyond support there is no way past this, which is
		// the point: an owner that could be overwritten by the next claimant protects nobody.
		if ( 'locked_to_other' === $record['status'] ) {
			return $this->protected_owner_claimed_by_other();
		}

		// Only an accepted claim is anchored: any other verdict is refused, even one carrying an ID.
		if ( ! in_array( $record['status'], array( 'recorded', 'already_yours' ), true ) || empty( $record['wpcom_user_id'] ) ) {
			return new WP_Error(
				'protected_owner_not_verified',
				__( 'Could not confirm the protected owner with WordPress.com.', 'jetpack-connection' ),
				array( 'status' => 400 )
			);
		}

		// A `recorded` answer must not replace an anchor that already names a different account.
		if ( $this->local_anchor_names_someone_else( (int) $record['wpcom_user_id'] ) ) {
			return $this->protected_owner_claimed_by_other();
		}

		// Store the binding the anchor will be compared against, so the gate reads local state from
		// here on. Routed through the deduping writer, which clears the ID off any previous holder.
		Utils::set_wpcom_user_id( $user_id, (int) $record['wpcom_user_id'] );

		if ( ! Protected_Owner::set( (int) $record['wpcom_user_id'], $user_id ) ) {
			return new WP_Error(
				'protected_owner_not_stored',
				__( 'Could not store the protected owner.', 'jetpack-connection' ),
				array( 'status' => 500 )
			);
		}

		// Written directly rather than through update_connection_owner(): that round-trips to
		// WordPress.com first, and its ownership-change guard will refuse the anchor just set here.
		\Jetpack_Options::update_option( 'master_user', $user_id );

		return true;
	}

	/**
	 * Release the protected owner, leaving ownership open to any connected administrator.
	 *
	 * WordPress.com holds the record, so it is cleared there first. An anchor dropped only here
	 * would leave WordPress.com refusing every later claim as `locked_to_other`, locking the site
	 * to nobody rather than unlocking it.
	 *
	 * Leaves `master_user` alone: releasing the lock does not change who the owner is.
	 *
	 * @since 9.9.0
	 *
	 * @return true|WP_Error True on success, WP_Error otherwise.
	 */
	public function release_protected_owner() {
		// Authorization precedes everything else, so an unauthorized caller cannot use the
		// refusals below to learn whether this site is protected or by whom.
		if ( ! current_user_can( 'jetpack_connect' ) ) {
			return new WP_Error(
				'protected_owner_forbidden',
				__( 'You do not have permission to manage the protected owner.', 'jetpack-connection' ),
				array( 'status' => 403 )
			);
		}

		// Nothing anchored is already released, so repeating the call is not an error. It can also
		// be an anchor lost while WordPress.com kept its record, which this site cannot tell apart
		// and cannot recover from alone — hence a warning rather than silence.
		$anchor = Protected_Owner::get_locked();

		if ( ! $anchor ) {
			wp_trigger_error(
				__METHOD__,
				'Released with no protected owner on record. If WordPress.com still holds one, this site can no longer claim it back.',
				E_USER_WARNING
			);

			return true;
		}

		// A local hint that spares an obvious refusal a round trip. WordPress.com is asked anyway
		// whenever this passes, and its answer is the one that decides.
		if ( ! $this->current_user_holds_anchor() ) {
			return $this->protected_owner_release_refused();
		}

		$record = $this->relinquish_protected_owner_record();

		// Fail closed: unreachable, refused, or a WordPress.com that does not implement the call.
		// Clearing on silence would unlock a site WordPress.com still holds.
		if ( ! is_array( $record ) || empty( $record['status'] ) ) {
			return new WP_Error(
				'protected_owner_unreleased',
				__( 'Could not reach WordPress.com to release the protected owner.', 'jetpack-connection' ),
				array( 'status' => 503 )
			);
		}

		if ( 'not_owner' === $record['status'] ) {
			return $this->protected_owner_release_refused();
		}

		// `no_owner` is WordPress.com reporting it holds nothing to release, which is the state
		// this call asks for, so the stale anchor here clears alongside an accepted release.
		if ( ! in_array( $record['status'], array( 'released', 'no_owner' ), true ) ) {
			return new WP_Error(
				'protected_owner_not_released',
				__( 'Could not release the protected owner with WordPress.com.', 'jetpack-connection' ),
				array( 'status' => 400 )
			);
		}

		$cleared = $this->clear_protected_owner();

		// WordPress.com has already let go, so a local delete that failed is unfinished cleanup
		// rather than a release that did not happen. Retrying is what fixes it: reconcile only
		// runs when somebody authorizes, and WordPress.com now answers this call with `no_owner`.
		if ( is_wp_error( $cleared ) && 'protected_owner_not_cleared' === $cleared->get_error_code() ) {
			return new WP_Error(
				'protected_owner_not_cleared',
				__( 'Ownership was released with WordPress.com, but this site could not finish clearing it. Try again.', 'jetpack-connection' ),
				array( 'status' => 500 )
			);
		}

		return $cleared;
	}

	/**
	 * The refusal for a caller who is not the owner WordPress.com holds.
	 *
	 * @since 9.9.0
	 *
	 * @return WP_Error
	 */
	private function protected_owner_release_refused() {
		return new WP_Error(
			'protected_owner_not_owner',
			__( 'Only the confirmed owner can release ownership of this site.', 'jetpack-connection' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Whether a WordPress.com user id would replace the stored anchor.
	 *
	 * Zero means this user is not named yet, so it is not a conflict.
	 *
	 * @since 9.9.0
	 *
	 * @param int $wpcom_user_id WordPress.com user the claim would anchor.
	 * @return bool
	 */
	private function local_anchor_names_someone_else( $wpcom_user_id ) {
		$anchor = Protected_Owner::get_locked();

		return $anchor && $wpcom_user_id && (int) $anchor['wpcom_user_id'] !== (int) $wpcom_user_id;
	}

	/**
	 * The support path for a site a different account already protects.
	 *
	 * @since 9.9.0
	 *
	 * @return WP_Error
	 */
	private function protected_owner_claimed_by_other() {
		return new WP_Error(
			'protected_owner_claimed_by_other',
			__( 'This site is already protected by a different WordPress.com account. Contact support.', 'jetpack-connection' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Drop the protected owner anchor, unlocking ownership.
	 *
	 * Gated on `jetpack_connect` like establishing one, releasing a lock being the more
	 * consequential half. The `@internal` tag is documentation; the capability is enforcement.
	 *
	 * @internal Recovery and support flows only. Consumers must not call this.
	 * @since 9.3.0
	 *
	 * @return true|WP_Error True once no anchor is set, WP_Error otherwise.
	 */
	public function clear_protected_owner() {
		if ( ! current_user_can( 'jetpack_connect' ) ) {
			return new WP_Error(
				'protected_owner_forbidden',
				__( 'You do not have permission to manage the protected owner.', 'jetpack-connection' ),
				array( 'status' => 403 )
			);
		}

		Protected_Owner::clear();

		// Asked of the outcome rather than of `delete_option()`, which also reports false for an
		// anchor that was already absent — the state the caller asked for.
		if ( Protected_Owner::get() ) {
			return new WP_Error(
				'protected_owner_not_cleared',
				__( 'Could not clear the protected owner.', 'jetpack-connection' ),
				array( 'status' => 500 )
			);
		}

		return true;
	}

	/**
	 * Connects the user with a specified ID to a WordPress.com user using the
	 * remote login flow.
	 *
	 * @access public
	 *
	 * @param int|null    $user_id (optional) the user identifier, defaults to current user.
	 * @param string|null $redirect_url the URL to redirect the user to for processing, defaults to
	 *                             admin_url().
	 * @return WP_Error only in case of a failed user lookup.
	 */
	public function connect_user( $user_id = null, $redirect_url = null ) {
		$user = null;
		if ( null === $user_id ) {
			$user = wp_get_current_user();
		} else {
			$user = get_user_by( 'ID', $user_id );
		}

		if ( empty( $user ) ) {
			return new \WP_Error( 'user_not_found', 'Attempting to connect a non-existent user.' );
		}

		if ( null === $redirect_url ) {
			$redirect_url = admin_url();
		}

		// Using wp_redirect intentionally because we're redirecting outside.
		wp_redirect( $this->get_authorization_url( $user, $redirect_url ) ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit( 0 );
	}

	/**
	 * Force user disconnect.
	 *
	 * @param int  $user_id Local (external) user ID.
	 * @param bool $disconnect_all_users Whether to disconnect all users before disconnecting the primary user.
	 *
	 * @return bool
	 */
	public function disconnect_user_force( $user_id, $disconnect_all_users = false ) {
		if ( ! (int) $user_id ) {
			// Missing user ID.
			return false;
		}
		// If we are disconnecting the primary user we may need to disconnect all other users first
		if ( $user_id === $this->get_connection_owner_id() && $disconnect_all_users && ! $this->disconnect_all_users_except_primary() ) {
			return false;
		}

		return $this->disconnect_user( $user_id, true, true );
	}

	/**
	 * Disconnects all users except the primary user.
	 *
	 * @return bool
	 */
	public function disconnect_all_users_except_primary() {

		$all_connected_users = $this->get_connected_users();

		foreach ( $all_connected_users as $user ) {
			// Skip the primary.
			if ( $user->ID === $this->get_connection_owner_id() ) {
				continue;
			}
			$disconnected = $this->disconnect_user( $user->ID, false, true );
			// If we fail to disconnect any user, we should not proceed with disconnecting the primary user.
			if ( ! $disconnected ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Unlinks the current user from the linked WordPress.com user.
	 *
	 * @access public
	 * @static
	 *
	 * @todo Refactor to properly load the XMLRPC client independently.
	 *
	 * @param int|null $user_id the user identifier.
	 * @param bool     $can_overwrite_primary_user Allow for the primary user to be disconnected.
	 * @param bool     $force_disconnect_locally Disconnect user locally even if we were unable to disconnect them from WP.com.
	 * @return bool Whether the disconnection of the user was successful.
	 */
	public function disconnect_user( $user_id = null, $can_overwrite_primary_user = false, $force_disconnect_locally = false ) {
		$user_id         = empty( $user_id ) ? get_current_user_id() : (int) $user_id;
		$is_primary_user = Jetpack_Options::get_option( 'master_user' ) === $user_id;

		if ( $is_primary_user && ! $can_overwrite_primary_user ) {
			return false;
		}

		if ( in_array( $user_id, self::$disconnected_users, true ) ) {
			// The user is already disconnected.
			return false;
		}

		// Attempt to disconnect the user from WordPress.com.
		$is_disconnected_from_wpcom = $this->unlink_user_from_wpcom( $user_id );

		$is_disconnected_locally = false;
		if ( $is_disconnected_from_wpcom || $force_disconnect_locally ) {
			// Get the WordPress.com email before disconnecting the user
			$wpcom_user_data = $this->get_connected_user_data( $user_id );
			$wpcom_email     = $wpcom_user_data['email'] ?? null;

			// Disconnect the user locally.
			$is_disconnected_locally = $this->get_tokens()->disconnect_user( $user_id );

			if ( $is_disconnected_locally ) {
				// Delete cached connected user data.
				$transient_key = "jetpack_connected_user_data_$user_id";
				delete_transient( $transient_key );

				// Clean up account mismatch transients for this user
				if ( $wpcom_email ) {
					$user_account_status = new User_Account_Status();
					$user_account_status->clean_account_mismatch_transients( $wpcom_email );
				}

				/**
				 * Fires after the current user has been unlinked from WordPress.com.
				 *
				 * @since 1.7.0
				 * @since-jetpack 4.1.0
				 *
				 * @param int $user_id The current user's ID.
				 */
				do_action( 'jetpack_unlinked_user', $user_id );

				if ( $is_primary_user ) {
					Jetpack_Options::delete_option( 'master_user' );

					// Clear the memoized connection owner ID since it changed
					self::$connection_owner_id = null;
				}
			}
		}

		self::$disconnected_users[] = $user_id;

		return $is_disconnected_from_wpcom && $is_disconnected_locally;
	}

	/**
	 * Request to wpcom for a user to be unlinked from their WordPress.com account
	 *
	 * @param int $user_id The user identifier.
	 *
	 * @return bool Whether the disconnection of the user was successful.
	 */
	public function unlink_user_from_wpcom( $user_id ) {
		// Attempt to disconnect the user from WordPress.com.
		$xml = new Jetpack_IXR_Client();

		$xml->query( 'jetpack.unlink_user', $user_id );
		if ( $xml->isError() ) {
			return false;
		}

		return (bool) $xml->getResponse();
	}

	/**
	 * Update the connection owner.
	 *
	 * @since 1.29.0
	 * @since 9.3.0 Refused while ownership is locked.
	 * @since 9.9.0 The anchored owner passes the lock, and moving the site off them
	 *                         releases the anchor.
	 * @since 9.24.0 Added the `$signer_id` parameter.
	 *
	 * @param int      $new_owner_id The ID of the user to become the connection owner.
	 * @param int|null $signer_id    The user whose token signs the change, 0 for the blog token. Defaults to the current user.
	 *
	 * @return true|WP_Error True if owner successfully changed, WP_Error otherwise.
	 */
	public function update_connection_owner( $new_owner_id, $signer_id = null ) {
		$signer_id = null === $signer_id ? null : (int) $signer_id;

		// Answered before the arguments are validated: no candidate is valid while ownership is
		// locked, and an argument error would suggest a retry that cannot work.
		// The anchored owner may still move it. The local check is only a hint: WordPress.com decides,
		// marking a switch `po_signed` only when the signing token belongs to the owner of record.
		$may_move_locked = null === $signer_id && $this->is_user_connected( get_current_user_id() ) && $this->current_user_holds_anchor();
		if ( ! $this->is_ownership_transferable() && ! $may_move_locked ) {
			return new WP_Error(
				'ownership_locked',
				__( 'The connection owner is locked on this site.', 'jetpack-connection' ),
				array( 'status' => 403 )
			);
		}

		$roles = new Roles();
		if ( ! user_can( $new_owner_id, $roles->translate_role_to_cap( 'administrator' ) ) ) {
			return new WP_Error(
				'new_owner_not_admin',
				__( 'New owner is not admin', 'jetpack-connection' ),
				array( 'status' => 400 )
			);
		}

		$old_owner_id = $this->get_connection_owner_id();

		if ( $old_owner_id === $new_owner_id ) {
			return new WP_Error(
				'new_owner_is_existing_owner',
				__( 'New owner is same as existing owner', 'jetpack-connection' ),
				array( 'status' => 400 )
			);
		}

		if ( ! $this->is_user_connected( $new_owner_id ) ) {
			return new WP_Error(
				'new_owner_not_connected',
				__( 'New owner is not connected', 'jetpack-connection' ),
				array( 'status' => 400 )
			);
		}

		// Notify WPCOM about the connection owner change.
		$owner_updated_wpcom = $this->update_connection_owner_wpcom( $new_owner_id, $signer_id );

		if ( $owner_updated_wpcom ) {
			// Update the connection owner in Jetpack only if they were successfully updated on WPCOM.
			// This will ensure consistency with WPCOM.
			\Jetpack_Options::update_option( 'master_user', $new_owner_id );

			// Clear the memoized connection owner ID since it changed
			self::$connection_owner_id = null;

			$this->release_anchor_after_transfer( $new_owner_id, $owner_updated_wpcom );

			// Track it. A change the site signs wasn't made by a user, so it's recorded for the new owner.
			if ( 0 === $signer_id ) {
				( new Tracking() )->record_user_event( 'set_connection_owner_success', array( 'automatic' => true ), get_userdata( $new_owner_id ) );
			} else {
				( new Tracking() )->record_user_event( 'set_connection_owner_success' );
			}

			return true;
		}
		return new WP_Error(
			'error_setting_new_owner',
			__( 'Could not confirm new owner.', 'jetpack-connection' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Whether the current user may change the connection owner, connecting first if they aren't.
	 *
	 * Ignores the user's connection, which each screen checks: connecting gives a locked site back
	 * to its protected owner. Atomic is refused only here until CONNECT-599, and VIP because its
	 * Connection Pilot manages the owner.
	 *
	 * @since 9.20.0
	 *
	 * @return bool
	 */
	public function current_user_may_change_owner() {
		$host = new Host();

		return current_user_can( 'jetpack_connect' )
			&& ! $host->is_woa_site()
			&& ! $host->is_vip_site()
			&& ( $this->is_ownership_transferable() || $this->current_user_holds_anchor() );
	}

	/**
	 * Whether the current user's stored binding is the identity a locked anchor names.
	 *
	 * This user's own binding, never a search for whoever holds the anchored ID, which would hand
	 * the site to the first match, and never a network call. It says nothing about the connection.
	 *
	 * @return bool
	 */
	private function current_user_holds_anchor() {
		$anchor  = Protected_Owner::get_locked();
		$user_id = get_current_user_id();

		return $anchor && $user_id && Utils::get_wpcom_user_id( $user_id ) === (int) $anchor['wpcom_user_id'];
	}

	/**
	 * Drop the anchor once the site has left the owner it names.
	 *
	 * Do not make this clear more eagerly. An anchor dropped while WordPress.com kept its own
	 * locks the site to nobody, and `reconcile_protected_owner()` returns before asking when
	 * there is no local anchor left to repair it with. The reverse mistake costs nothing.
	 *
	 * @since 9.9.0
	 *
	 * @param int        $new_owner_id The local user who now holds the connection.
	 * @param true|array $accepted     What WordPress.com answered the switch with: a report of
	 *                                 what it did where available, otherwise a bare `true`.
	 */
	private function release_anchor_after_transfer( $new_owner_id, $accepted ) {
		$anchor = Protected_Owner::get_locked();

		if ( ! $anchor ) {
			return;
		}

		// WordPress.com resolves the new owner itself and knows what it kept, so where it reports
		// what it did, that report is the whole answer.
		if ( is_array( $accepted ) ) {
			if ( ! empty( $accepted['released'] ) ) {
				Protected_Owner::clear();
			}

			return;
		}

		// A bare `true` says only that the switch happened, leaving who the site went to as the
		// best guess available. A zero is "could not determine", which covers the owner taking the
		// site back — the case WordPress.com keeps its record for.
		$new_owner_wpcom_id = $this->resolve_wpcom_user_id( $new_owner_id );

		if ( $new_owner_wpcom_id && $new_owner_wpcom_id !== (int) $anchor['wpcom_user_id'] ) {
			Protected_Owner::clear();
		}
	}

	/**
	 * Request to WPCOM to update the connection owner.
	 *
	 * @since 1.29.0
	 * @since 9.9.0 Returns what WordPress.com answered rather than casting it, so a
	 *                         report of what the switch did can be read. Still falsy on failure.
	 *
	 * @since 9.24.0 Added the `$signer_id` parameter.
	 *
	 * @param int      $new_owner_id The ID of the user to become the connection owner.
	 * @param int|null $signer_id    The user whose token signs the request, 0 for the blog token. Defaults to the current user.
	 *
	 * @return bool|array False if the transfer failed, otherwise what WordPress.com answered:
	 *                    `true`, or a non-empty report such as `array( 'released' => bool )`.
	 */
	public function update_connection_owner_wpcom( $new_owner_id, $signer_id = null ) {
		// Notify WPCOM about the connection owner change.
		$xml = new Jetpack_IXR_Client(
			array(
				'user_id' => null === $signer_id ? get_current_user_id() : (int) $signer_id,
			)
		);
		$xml->query(
			'jetpack.switchBlogOwner',
			array(
				'new_blog_owner' => $new_owner_id,
			)
		);
		if ( $xml->isError() ) {
			return false;
		}

		$response = $xml->getResponse();

		// An array is the switch reporting what it did, and an empty one reports nothing rather
		// than refusing — a bare `true` by another name. Only a falsy non-array is a refusal.
		if ( is_array( $response ) ) {
			return empty( $response ) ? true : $response;
		}

		return (bool) $response;
	}

	/**
	 * Returns the requested Jetpack API URL.
	 *
	 * @param string $relative_url the relative API path.
	 * @return string API URL.
	 */
	public function api_url( $relative_url ) {
		$api_base    = Constants::get_constant( 'JETPACK__API_BASE' );
		$api_version = '/' . Constants::get_constant( 'JETPACK__API_VERSION' ) . '/';

		/**
		 * Filters the API URL that Jetpack uses for server communication.
		 *
		 * @since 1.7.0
		 * @since-jetpack 8.0.0
		 *
		 * @param string $url the generated URL.
		 * @param string $relative_url the relative URL that was passed as an argument.
		 * @param string $api_base the API base string that is being used.
		 * @param string $api_version the API version string that is being used.
		 */
		return apply_filters(
			'jetpack_api_url',
			rtrim( $api_base . $relative_url, '/\\' ) . $api_version,
			$relative_url,
			$api_base,
			$api_version
		);
	}

	/**
	 * Returns the Jetpack XMLRPC WordPress.com API endpoint URL.
	 *
	 * @return string XMLRPC API URL.
	 */
	public function xmlrpc_api_url() {
		$base = preg_replace(
			'#(https?://[^?/]+)(/?.*)?$#',
			'\\1',
			Constants::get_constant( 'JETPACK__API_BASE' )
		);
		return untrailingslashit( $base ) . '/xmlrpc.php';
	}

	/**
	 * Attempts Jetpack registration which sets up the site for connection. Should
	 * remain public because the call to action comes from the current site, not from
	 * WordPress.com.
	 *
	 * Always attempts: the retry gate and the offline mode check live in
	 * `try_registration()`, so unattended callers must go through that instead.
	 *
	 * @param string $api_endpoint (optional) an API endpoint to use, defaults to 'register'.
	 * @return true|WP_Error The error object.
	 */
	public function register( $api_endpoint = 'register' ) {
		$this->last_register_response = null;

		$result = $this->do_register( $api_endpoint );

		if ( is_wp_error( $result ) ) {
			Registration_Failure::record(
				$result,
				$this->last_register_response,
				$this->get_plugin_slug()
			);
		} else {
			Registration_Failure::clear();
		}

		$this->last_register_response = null;

		return $result;
	}

	/**
	 * Get what the site tells WordPress.com about itself when it registers, so a host can also register it from outside.
	 *
	 * Unlike `do_register()`, it holds no secrets or user data, deletes no tokens and sends nothing.
	 * `active_connected_plugins` is a `WP_Error` until `Plugin_Storage` is configured, on `plugins_loaded` at priority 100.
	 *
	 * @since $$next-version$$
	 *
	 * @return array
	 */
	public function get_registration_site_data() {
		$gmt_offset = get_option( 'gmt_offset' );

		/* This action is documented in src/class-package-version-tracker.php */
		$package_versions = apply_filters( 'jetpack_package_versions', array() );

		return array(
			'siteurl'                  => Urls::site_url(),
			'home'                     => Urls::home_url(),
			'gmt_offset'               => $gmt_offset ? $gmt_offset : 0,
			'timezone_string'          => (string) get_option( 'timezone_string' ),
			'site_name'                => (string) get_option( 'blogname' ),
			'site_lang'                => get_locale(),
			'site_created'             => $this->get_assumed_site_creation_date(),
			'jetpack_version'          => Constants::get_constant( 'JETPACK__VERSION' ),
			'ABSPATH'                  => Constants::get_constant( 'ABSPATH' ),
			'connect_plugin'           => $this->get_plugin_slug(),
			'package_versions'         => $package_versions,
			'active_connected_plugins' => Plugin_Storage::get_all(),
		);
	}

	/**
	 * Perform the registration request and store the resulting connection data.
	 *
	 * @see Manager::register()
	 *
	 * @param string $api_endpoint An API endpoint to use.
	 * @return true|WP_Error The error object.
	 */
	private function do_register( $api_endpoint ) {
		// Clean-up leftover tokens just in-case.
		// This fixes an edge case that was preventing users to register when the blog token was missing but
		// there were still leftover user tokens present.
		$this->delete_all_connection_tokens( true );

		add_action( 'pre_update_jetpack_option_register', array( '\\Jetpack_Options', 'delete_option' ) );
		$secrets = ( new Secrets() )->generate( 'register', get_current_user_id(), 600 );

		if ( false === $secrets ) {
			return new WP_Error( 'cannot_save_secrets', __( 'Jetpack experienced an issue trying to save options (cannot_save_secrets). We suggest that you contact your hosting provider, and ask them for help checking that the options table is writable on your site.', 'jetpack-connection' ) );
		}

		if (
			empty( $secrets['secret_1'] ) ||
			empty( $secrets['secret_2'] ) ||
			empty( $secrets['exp'] )
		) {
			return new \WP_Error( 'missing_secrets' );
		}

		// Better to try (and fail) to set a higher timeout than this system
		// supports than to have register fail for more users than it should.
		$timeout = $this->set_min_time_limit( 60 ) / 2;

		$stats_options = get_option( 'stats_options' );
		$stats_id      = $stats_options['blog_id'] ?? null;

		$site_data = $this->get_registration_site_data();

		/**
		 * Filters the request body for additional property addition.
		 *
		 * @since 1.7.0
		 * @since-jetpack 7.7.0
		 *
		 * @param array $post_data request data.
		 * @param Array $token_data token data.
		 */
		$body = apply_filters(
			'jetpack_register_request_body',
			array_merge(
				$site_data,
				array(
					'secret_1'           => $secrets['secret_1'],
					'secret_2'           => $secrets['secret_2'],
					'timeout'            => $timeout,
					'stats_id'           => $stats_id,
					'state'              => get_current_user_id(),
					'current_user_email' => wp_get_current_user()->user_email,
				),
				self::$extra_register_params
			)
		);

		$args = array(
			'method'  => 'POST',
			'body'    => $body,
			'headers' => array(
				'Accept' => 'application/json',
			),
			'timeout' => $timeout,
		);

		$args['body'] = static::apply_activation_source_to_args( $args['body'] );

		// TODO: fix URLs for bad hosts.
		$response = Client::_wp_remote_request(
			$this->api_url( $api_endpoint ),
			$args,
			true
		);

		// Kept so that ::register() can read response headers such as `Retry-After`
		// when recording the failure.
		$this->last_register_response = $response;

		// Make sure the response is valid and does not contain any Jetpack errors.
		$registration_details = $this->validate_remote_register_response( $response );

		if ( is_wp_error( $registration_details ) ) {
			return $registration_details;
		} elseif ( ! $registration_details ) {
			return new \WP_Error(
				'unknown_error',
				'Unknown error registering your Jetpack site.',
				wp_remote_retrieve_response_code( $response )
			);
		}

		if ( empty( $registration_details->jetpack_secret ) || ! is_string( $registration_details->jetpack_secret ) ) {
			return new \WP_Error(
				'jetpack_secret',
				'Unable to validate registration of your Jetpack site.',
				wp_remote_retrieve_response_code( $response )
			);
		}

		if ( isset( $registration_details->jetpack_public ) ) {
			$jetpack_public = (int) $registration_details->jetpack_public;
		} else {
			$jetpack_public = false;
		}

		Jetpack_Options::update_options(
			array(
				'id'     => (int) $registration_details->jetpack_id,
				'public' => $jetpack_public,
			)
		);

		update_option( Package_Version_Tracker::PACKAGE_VERSION_OPTION, $site_data['package_versions'] );

		$this->get_tokens()->update_blog_token( (string) $registration_details->jetpack_secret );

		if ( ! Jetpack_Options::get_option( 'id' ) || ! $this->get_tokens()->get_access_token() ) {
			return new WP_Error(
				'connection_data_save_failed',
				'Failed to save connection data in the database'
			);
		}

		$alternate_authorization_url = $registration_details->alternate_authorization_url ?? '';

		add_filter(
			'jetpack_register_site_rest_response',
			function ( $response ) use ( $alternate_authorization_url ) {
				$response['alternateAuthorizeUrl'] = $alternate_authorization_url;
				return $response;
			}
		);

		/**
		 * Fires when a site is registered on WordPress.com.
		 *
		 * @since 1.7.0
		 * @since-jetpack 3.7.0
		 *
		 * @param int $json->jetpack_id Jetpack Blog ID.
		 * @param string $json->jetpack_secret Jetpack Blog Token.
		 * @param int|bool $jetpack_public Is the site public.
		 */
		do_action(
			'jetpack_site_registered',
			$registration_details->jetpack_id,
			$registration_details->jetpack_secret,
			$jetpack_public
		);

		if ( isset( $registration_details->token ) ) {
			/**
			 * Fires when a user token is sent along with the registration data.
			 *
			 * @since 1.7.0
			 * @since-jetpack 7.6.0
			 *
			 * @param object $token the administrator token for the newly registered site.
			 */
			do_action( 'jetpack_site_registered_user_token', $registration_details->token );
		}

		return true;
	}

	/**
	 * Attempts Jetpack registration.
	 *
	 * Automatic attempts are skipped in offline mode and held back while a previous
	 * failure still stands. Pass `$force` for attempts a user or partner explicitly
	 * asked for - those are never held back.
	 *
	 * @see Registration_Failure
	 *
	 * @since 9.11.0 Added the `$force` parameter, the offline mode check, and the retry backoff.
	 *
	 * @param bool $tos_agree Whether the user agreed to TOS.
	 * @param bool $force     Whether this attempt was explicitly requested by a user.
	 *
	 * @return true|WP_Error
	 */
	public function try_registration( $tos_agree = true, $force = false ) {
		if ( ! $force ) {
			if ( ( new Status() )->is_offline_mode() ) {
				return new WP_Error(
					'offline_mode',
					__( 'Site is in offline mode; WordPress.com registration is not attempted.', 'jetpack-connection' ),
					array( 'status' => 400 )
				);
			}

			$suppressed_error = Registration_Failure::get_suppressed_error();

			if ( $suppressed_error ) {
				Registration_Failure::record_suppressed_attempt(
					$suppressed_error,
					$this->get_plugin_slug()
				);

				return $suppressed_error;
			}
		}

		if ( $tos_agree ) {
			$terms_of_service = new Terms_Of_Service();
			$terms_of_service->agree();
		}

		/**
		 * Action fired when the user attempts the registration.
		 *
		 * @since 1.26.0
		 */
		$pre_register = apply_filters( 'jetpack_pre_register', null );

		if ( is_wp_error( $pre_register ) ) {
			return $pre_register;
		}

		$tracking_data = array();
		if ( isset( self::$extra_register_params['from'] ) ) {
			$tracking_data['from'] = self::$extra_register_params['from'];
		}

		if ( null !== $this->get_plugin_slug() ) {
			$tracking_data['plugin_slug'] = $this->get_plugin_slug();
		}

		$tracking = new Tracking();
		$tracking->record_user_event( 'jpc_register_begin', $tracking_data );

		add_filter( 'jetpack_register_request_body', array( Utils::class, 'filter_register_request_body' ) );

		$result = $this->register();

		remove_filter( 'jetpack_register_request_body', array( Utils::class, 'filter_register_request_body' ) );

		// If there was an error with registration and the site was not registered, record this so we can show a message.
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * Get the reason the last registration attempt failed, if it still stands.
	 *
	 * Lets consuming plugins tell the user why the site is not connected - for
	 * example that WordPress.com cannot reach a site on a private address - instead
	 * of leaving the connection silently unavailable.
	 *
	 * @since 9.11.0
	 *
	 * @return array|null Failure details, or null if the last attempt did not fail or the site is connected.
	 */
	public function get_registration_failure() {
		if ( $this->is_connected() ) {
			return null;
		}

		return Registration_Failure::get();
	}

	/**
	 * Forget the last registration failure, so the next automatic attempt is not
	 * held back by it.
	 *
	 * For consumers that trigger registration through code that cannot pass the
	 * `$force` flag to `try_registration()`.
	 *
	 * @since 9.11.0
	 *
	 * @return void
	 */
	public function clear_registration_failure() {
		Registration_Failure::clear();
	}

	/**
	 * Get the slug of the plugin this connection is for, if any.
	 *
	 * @return string|null
	 */
	private function get_plugin_slug() {
		return $this->get_plugin() ? $this->get_plugin()->get_slug() : null;
	}

	/**
	 * Adds a parameter to the register request body
	 *
	 * @since 1.26.0
	 *
	 * @param string $name The name of the parameter to be added.
	 * @param string $value The value of the parameter to be added.
	 *
	 * @throws \InvalidArgumentException If supplied arguments are not strings.
	 * @return void
	 */
	public function add_register_request_param( $name, $value ) {
		if ( ! is_string( $name ) || ! is_string( $value ) ) {
			throw new \InvalidArgumentException( 'name and value must be strings' );
		}
		self::$extra_register_params[ $name ] = $value;
	}

	/**
	 * Whether PHP's XML extension, which the XML-RPC connection needs, is available.
	 *
	 * @since 9.14.0
	 *
	 * @return bool
	 */
	protected function is_xml_extension_available() {
		return function_exists( 'xml_parser_create' );
	}

	/**
	 * The error for an HTTP status that means WordPress.com cannot take a registration request right now.
	 *
	 * @param int|string $code The HTTP status code.
	 * @return WP_Error|null
	 */
	private static function get_register_status_error( $code ) {
		if ( 5 === (int) ( (int) $code / 100 ) ) {
			return new \WP_Error( 'wpcom_5??', $code );
		}
		if ( 408 === (int) $code ) {
			return new \WP_Error( 'wpcom_408', $code );
		}
		return null;
	}

	/**
	 * Takes the response from the Jetpack register new site endpoint and
	 * verifies it worked properly.
	 *
	 * @since 1.7.0
	 * @since-jetpack 2.6.0
	 *
	 * @param mixed $response the response object, or the error object.
	 * @return string|WP_Error A JSON object on success or WP_Error on failures
	 **/
	protected function validate_remote_register_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'register_http_request_failed',
				$response->get_error_message()
			);
		}

		$code   = wp_remote_retrieve_response_code( $response );
		$entity = wp_remote_retrieve_body( $response );

		if ( $entity ) {
			$registration_response = json_decode( $entity );
		} else {
			$registration_response = false;
		}

		$status_error = self::get_register_status_error( $code );
		if ( $status_error ) {
			return $status_error;
		} elseif ( ! empty( $registration_response->error ) ) {
			// WordPress.com can't parse the site's XML-RPC reply without PHP's XML extension; name that cause.
			if ( 'xml_rpc-32700' === $registration_response->error && ! $this->is_xml_extension_available() ) {
				return new \WP_Error(
					'xml_extension_missing',
					__( "PHP's XML extension is not available. Jetpack requires the XML extension to communicate with WordPress.com. Please contact your hosting provider to enable PHP's XML extension.", 'jetpack-connection' ),
					$code
				);
			}

			return new \WP_Error(
				(string) $registration_response->error,
				isset( $registration_response->error_description ) ? (string) $registration_response->error_description : '',
				$code
			);
		} elseif ( 200 !== $code ) {
			return new \WP_Error( 'wpcom_bad_response', $code );
		}

		// Jetpack ID error block.
		if ( empty( $registration_response->jetpack_id ) ) {
			return new \WP_Error(
				'jetpack_id',
				/* translators: %s is an error message string */
				sprintf( __( 'Error Details: Jetpack ID is empty. Do not publicly post this error message! %s', 'jetpack-connection' ), $entity ),
				$entity
			);
		} elseif ( ! is_scalar( $registration_response->jetpack_id ) ) {
			return new \WP_Error(
				'jetpack_id',
				/* translators: %s is an error message string */
				sprintf( __( 'Error Details: Jetpack ID is not a scalar. Do not publicly post this error message! %s', 'jetpack-connection' ), $entity ),
				$entity
			);
		} elseif ( preg_match( '/[^0-9]/', $registration_response->jetpack_id ) ) {
			return new \WP_Error(
				'jetpack_id',
				/* translators: %s is an error message string */
				sprintf( __( 'Error Details: Jetpack ID begins with a numeral. Do not publicly post this error message! %s', 'jetpack-connection' ), $entity ),
				$entity
			);
		}

		return $registration_response;
	}

	/**
	 * Adds a used nonce to a list of known nonces.
	 *
	 * @param int    $timestamp the current request timestamp.
	 * @param string $nonce the nonce value.
	 * @return bool whether the nonce is unique or not.
	 *
	 * @deprecated since 1.24.0
	 * @see Nonce_Handler::add()
	 */
	public function add_nonce( $timestamp, $nonce ) {
		_deprecated_function( __METHOD__, '1.24.0', 'Automattic\\Jetpack\\Connection\\Nonce_Handler::add' );
		return ( new Nonce_Handler() )->add( $timestamp, $nonce );
	}

	/**
	 * Cleans nonces that were saved when calling ::add_nonce.
	 *
	 * @todo Properly prepare the query before executing it.
	 *
	 * @param bool $all whether to clean even non-expired nonces.
	 *
	 * @deprecated since 1.24.0
	 * @see Nonce_Handler::clean_all()
	 */
	public function clean_nonces( $all = false ) {
		_deprecated_function( __METHOD__, '1.24.0', 'Automattic\\Jetpack\\Connection\\Nonce_Handler::clean_all' );
		( new Nonce_Handler() )->clean_all( $all ? PHP_INT_MAX : ( time() - Nonce_Handler::LIFETIME ) );
	}

	/**
	 * Sets the Connection custom capabilities.
	 *
	 * @param string[] $caps    Array of the user's capabilities.
	 * @param string   $cap     Capability name.
	 * @param int      $user_id The user ID.
	 * @param array    $args    Adds the context to the cap. Typically the object ID.
	 */
	public function jetpack_connection_custom_caps( $caps, $cap, $user_id, $args ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		switch ( $cap ) {
			case 'jetpack_connect':
			case 'jetpack_reconnect':
				$is_offline_mode = ( new Status() )->is_offline_mode();
				if ( $is_offline_mode ) {
					$caps = array( 'do_not_allow' );
					break;
				}
				// Pass through. If it's not offline mode, these should match disconnect.
				// Let users disconnect if it's offline mode, just in case things glitch.
			case 'jetpack_disconnect':
				/**
				 * Filters the jetpack_disconnect capability.
				 *
				 * @since 1.14.2
				 *
				 * @param array An array containing the capability name.
				 */
				$caps = apply_filters( 'jetpack_disconnect_cap', array( 'manage_options' ) );
				break;
			case 'jetpack_connect_user':
				$is_offline_mode = ( new Status() )->is_offline_mode();
				if ( $is_offline_mode ) {
					$caps = array( 'do_not_allow' );
					break;
				}
				// With site connections in mind, non-admin users can connect their account only if a connection owner exists.
				$caps = $this->has_connected_owner() ? array( 'read' ) : array( 'manage_options' );
				break;
			case 'jetpack_unlink_user':
				$is_offline_mode = ( new Status() )->is_offline_mode();
				if ( $is_offline_mode ) {
					$caps = array( 'do_not_allow' );
					break;
				}

				// Non-admins can always disconnect
				$caps = array( 'read' );
				break;
		}
		return $caps;
	}

	/**
	 * Builds the timeout limit for queries talking with the wpcom servers.
	 *
	 * Based on local php max_execution_time in php.ini
	 *
	 * @since 1.7.0
	 * @since-jetpack 5.4.0
	 * @return int
	 **/
	public function get_max_execution_time() {
		$timeout = (int) ini_get( 'max_execution_time' );

		// Ensure exec time set in php.ini.
		if ( ! $timeout ) {
			$timeout = 30;
		}
		return $timeout;
	}

	/**
	 * Sets a minimum request timeout, and returns the current timeout
	 *
	 * @since 1.7.0
	 * @since-jetpack 5.4.0
	 * @param int $min_timeout the minimum timeout value.
	 **/
	public function set_min_time_limit( $min_timeout ) {
		$timeout = $this->get_max_execution_time();
		if ( $timeout < $min_timeout ) {
			$timeout = $min_timeout;
			set_time_limit( $timeout );
		}
		return $timeout;
	}

	/**
	 * Get our assumed site creation date.
	 * Calculated based on the earlier date of either:
	 * - Earliest admin user registration date.
	 * - Earliest date of post of any post type.
	 *
	 * @since 1.7.0
	 * @since-jetpack 7.2.0
	 *
	 * @return string Assumed site creation date and time.
	 */
	public function get_assumed_site_creation_date() {
		$cached_date = get_transient( 'jetpack_assumed_site_creation_date' );
		if ( ! empty( $cached_date ) ) {
			return $cached_date;
		}

		/**
		 * We don't use the 'ID' field, but need it to overcome a WP caching bug: https://core.trac.wordpress.org/ticket/62003
		 *
		 * @todo Remote the 'ID' field from users fetching when the issue is fixed and Jetpack-supported WP versions move beyond it.
		 */
		$earliest_registered_users  = get_users(
			array(
				'role'    => 'administrator',
				'orderby' => 'user_registered',
				'order'   => 'ASC',
				'fields'  => array( 'ID', 'user_registered' ),
				'number'  => 1,
			)
		);
		$earliest_registration_date = $earliest_registered_users[0]->user_registered;

		$earliest_posts = get_posts(
			array(
				'posts_per_page' => 1,
				'post_type'      => 'any',
				'post_status'    => 'any',
				'orderby'        => 'date',
				'order'          => 'ASC',
			)
		);

		// If there are no posts at all, we'll count only on user registration date.
		if ( $earliest_posts ) {
			$earliest_post_date = $earliest_posts[0]->post_date;
		} else {
			$earliest_post_date = PHP_INT_MAX;
		}

		$assumed_date = min( $earliest_registration_date, $earliest_post_date );
		set_transient( 'jetpack_assumed_site_creation_date', $assumed_date );

		return $assumed_date;
	}

	/**
	 * Adds the activation source string as a parameter to passed arguments.
	 *
	 * @todo Refactor to use rawurlencode() instead of urlencode().
	 *
	 * @param array $args arguments that need to have the source added.
	 * @return array $amended arguments.
	 */
	public static function apply_activation_source_to_args( $args ) {
		$activation_source = get_option( 'jetpack_activation_source' );

		if ( ! empty( $activation_source[0] ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.urlencode_urlencode
			$args['_as'] = urlencode( $activation_source[0] );
		}

		if ( ! empty( $activation_source[1] ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.urlencode_urlencode
			$args['_ak'] = urlencode( $activation_source[1] );
		}

		return $args;
	}

	/**
	 * Generates two secret tokens and the end of life timestamp for them.
	 *
	 * @param string   $action  The action name.
	 * @param int|bool $user_id The user identifier.
	 * @param int      $exp     Expiration time in seconds.
	 */
	public function generate_secrets( $action, $user_id = false, $exp = 600 ) {
		return ( new Secrets() )->generate( $action, $user_id, $exp );
	}

	/**
	 * Returns two secret tokens and the end of life timestamp for them.
	 *
	 * @deprecated 1.24.0 Use Automattic\Jetpack\Connection\Secrets->get() instead.
	 *
	 * @param string $action  The action name.
	 * @param int    $user_id The user identifier.
	 * @return string|array an array of secrets or an error string.
	 */
	public function get_secrets( $action, $user_id ) {
		_deprecated_function( __METHOD__, '1.24.0', 'Automattic\\Jetpack\\Connection\\Secrets->get' );
		return ( new Secrets() )->get( $action, $user_id );
	}

	/**
	 * Deletes secret tokens in case they, for example, have expired.
	 *
	 * @deprecated 1.24.0 Use Automattic\Jetpack\Connection\Secrets->delete() instead.
	 *
	 * @param string $action  The action name.
	 * @param int    $user_id The user identifier.
	 */
	public function delete_secrets( $action, $user_id ) {
		_deprecated_function( __METHOD__, '1.24.0', 'Automattic\\Jetpack\\Connection\\Secrets->delete' );
		( new Secrets() )->delete( $action, $user_id );
	}

	/**
	 * Deletes all connection tokens and transients from the local Jetpack site.
	 * If the plugin object has been provided in the constructor, the function first checks
	 * whether it's the only active connection.
	 * If there are any other connections, the function will do nothing and return `false`
	 * (unless `$ignore_connected_plugins` is set to `true`).
	 *
	 * @param bool $ignore_connected_plugins Delete the tokens even if there are other connected plugins.
	 *
	 * @return bool True if disconnected successfully, false otherwise.
	 */
	public function delete_all_connection_tokens( $ignore_connected_plugins = false ) {
		// refuse to delete if we're not the last Jetpack plugin installed.
		if ( ! $ignore_connected_plugins && null !== $this->plugin && ! $this->plugin->is_only() ) {
			return false;
		}

		/**
		 * Fires upon the disconnect attempt.
		 * Return `false` to prevent the disconnect.
		 *
		 * @since 1.14.2
		 */
		if ( ! apply_filters( 'jetpack_connection_delete_all_tokens', true ) ) {
			return false;
		}

		// The protected owner anchor is a local cache of a record WordPress.com owns. Dropping it
		// here keeps a disconnected site from carrying a lock that names a user who no longer holds
		// a token; the anchor is re-established from WordPress.com when the owner reconnects.
		\Jetpack_Options::delete_option(
			array(
				'master_user',
				'protected_owner',
				'time_diff',
				'fallback_no_verify_ssl_certs',
			)
		);

		// Clear the memoized connection owner ID since it changed
		self::$connection_owner_id = null;

		( new Secrets() )->delete_all();
		$this->get_tokens()->delete_all();

		// Delete cached connected user data.
		$transient_key = 'jetpack_connected_user_data_' . get_current_user_id();
		delete_transient( $transient_key );

		// Delete the cached site record, which a later connection must not serve.
		self::delete_cached_site_data();

		// Delete all XML-RPC errors.
		Error_Handler::get_instance()->delete_all_errors();

		return true;
	}

	/**
	 * Tells WordPress.com to disconnect the site and clear all tokens from cached site.
	 * If the plugin object has been provided in the constructor, the function first check
	 * whether it's the only active connection.
	 * If there are any other connections, the function will do nothing and return `false`
	 * (unless `$ignore_connected_plugins` is set to `true`).
	 *
	 * @param bool $ignore_connected_plugins Delete the tokens even if there are other connected plugins.
	 *
	 * @return bool True if disconnected successfully, false otherwise.
	 */
	public function disconnect_site_wpcom( $ignore_connected_plugins = false ) {
		if ( ! $ignore_connected_plugins && null !== $this->plugin && ! $this->plugin->is_only() ) {
			return false;
		}

		if ( ( new Status() )->is_offline_mode() && ! apply_filters( 'jetpack_connection_disconnect_site_wpcom_offline_mode', false ) ) {
			// Prevent potential disconnect of the live site by removing WPCOM tokens.
			return false;
		}

		/**
		 * Fires upon the disconnect attempt.
		 * Return `false` to prevent the disconnect.
		 *
		 * @since 1.14.2
		 */
		if ( ! apply_filters( 'jetpack_connection_disconnect_site_wpcom', true, $this ) ) {
			return false;
		}

		$xml = new Jetpack_IXR_Client();
		$xml->query( 'jetpack.deregister', get_current_user_id() );

		return true;
	}

	/**
	 * Disconnect the plugin and remove the tokens.
	 * This function will automatically perform "soft" or "hard" disconnect depending on whether other plugins are using the connection.
	 * This is a proxy method to simplify the Connection package API.
	 *
	 * @see Manager::disconnect_site()
	 *
	 * @param boolean $disconnect_wpcom Should disconnect_site_wpcom be called.
	 * @param bool    $ignore_connected_plugins Delete the tokens even if there are other connected plugins.
	 * @return bool
	 */
	public function remove_connection( $disconnect_wpcom = true, $ignore_connected_plugins = false ) {

		$this->disconnect_site( $disconnect_wpcom, $ignore_connected_plugins );

		return true;
	}

	/**
	 * Completely clearing up the connection, and initiating reconnect.
	 *
	 * @return true|WP_Error True if reconnected successfully, a `WP_Error` object otherwise.
	 */
	public function reconnect() {
		( new Tracking() )->record_user_event( 'restore_connection_reconnect' );

		// Check the registration endpoint before discarding the current connection.
		// A HEAD to this POST endpoint can answer 404 or 405, so only errors registration would also hit fail it.
		$response = Client::_wp_remote_request(
			$this->api_url( 'register' ),
			array(
				'method'  => 'HEAD',
				'timeout' => 15,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'register_http_request_failed', $response->get_error_message() );
		}
		$code         = wp_remote_retrieve_response_code( $response );
		$status_error = self::get_register_status_error( $code );
		if ( $status_error ) {
			return $status_error;
		}
		// Registration would also fail on a rate limit or a reply without a status.
		if ( ! $code || 429 === (int) $code ) {
			return new WP_Error( 'wpcom_bad_response', $code );
		}

		$this->disconnect_site_wpcom( true );

		return $this->register();
	}

	/**
	 * Validate the tokens, and refresh the invalid ones.
	 *
	 * Branches on the current user's tokens, not the owner's: a user with no token goes to authorize().
	 * If both tokens are healthy but the owner has an error, only the current user is relinked.
	 *
	 * @since 9.18.0 Relink only the current user when the owner's connection is broken and both tokens are healthy.
	 * @since 9.8.1 When token validation is inconclusive, check the blog token on its own instead of assuming both are broken.
	 *
	 * @return string|bool|WP_Error True if connection restored or string indicating what's to be done next. A `WP_Error` object or false otherwise.
	 */
	public function restore() {
		// If this is a site connection we need to trigger a full reconnection as our only secure means of
		// communication with WPCOM, aka the blog token, is compromised.
		if ( $this->is_site_connection() ) {
			return $this->reconnect();
		}

		$validate_tokens_response = $this->get_tokens()->validate();

		if ( is_array( $validate_tokens_response ) &&
			isset( $validate_tokens_response['blog_token']['is_healthy'] ) &&
			isset( $validate_tokens_response['user_token']['is_healthy'] ) ) {
			$blog_token_healthy = $validate_tokens_response['blog_token']['is_healthy'];
			$user_token_healthy = $validate_tokens_response['user_token']['is_healthy'];
		} else {
			// The paired health check could not run (a token is missing locally — e.g. a
			// deleted owner token — or the request failed): no evidence the blog token is
			// broken, and it's the one credential reconnect() would revoke for every user,
			// so check it on its own before that teardown.
			$blog_token_healthy = true === $this->get_tokens()->validate_blog_token();
			$user_token_healthy = false; // Unknown, treated as unhealthy.
		}

		// Both healthy, but the owner is recorded as broken: relink only this user, not the whole site.
		if ( $blog_token_healthy && $user_token_healthy && $this->can_relink_as_owner() ) {
			$this->remember_unusable_owner();
			return ( true === $this->refresh_user_token() ) ? 'authorize' : false;
		}

		// Tokens are both valid, or both invalid. We can't fix the problem we don't see, so the full reconnection is needed.
		if ( $blog_token_healthy === $user_token_healthy ) {
			$result = $this->reconnect();
			return ( true === $result ) ? 'authorize' : $result;
		}

		if ( ! $blog_token_healthy ) {
			return $this->refresh_blog_token();
		}

		if ( ! $user_token_healthy ) {
			$this->remember_unusable_owner();
			return ( true === $this->refresh_user_token() ) ? 'authorize' : false;
		}

		return false;
	}

	/**
	 * Whether relinking the current user would repair a recorded broken connection owner.
	 *
	 * True when the owner has a recorded error and relinking would make the current user the owner.
	 * Anyone else would only be linked, so unlinking them would fix nothing.
	 *
	 * @since 9.18.0
	 *
	 * @return bool
	 */
	private function can_relink_as_owner() {
		return $this->has_owner_connection_error() && $this->can_take_owner_slot();
	}

	/**
	 * Responds to a WordPress.com call to register the current site.
	 * Should be changed to protected.
	 *
	 * @param array $registration_data Array of [ secret_1, user_id ].
	 */
	public function handle_registration( array $registration_data ) {
		list( $registration_secret_1, $registration_user_id ) = $registration_data;
		if ( empty( $registration_user_id ) ) {
			return new \WP_Error( 'registration_state_invalid', __( 'Invalid Registration State', 'jetpack-connection' ), 400 );
		}

		return ( new Secrets() )->verify( 'register', $registration_secret_1, (int) $registration_user_id );
	}

	/**
	 * Perform the API request to validate the blog and user tokens.
	 *
	 * @deprecated 1.24.0 Use Automattic\Jetpack\Connection\Tokens->validate_tokens() instead.
	 *
	 * @param int|null $user_id ID of the user we need to validate token for. Current user's ID by default.
	 *
	 * @return array|false|WP_Error The API response: `array( 'blog_token_is_healthy' => true|false, 'user_token_is_healthy' => true|false )`.
	 */
	public function validate_tokens( $user_id = null ) {
		_deprecated_function( __METHOD__, '1.24.0', 'Automattic\\Jetpack\\Connection\\Tokens->validate' );
		return $this->get_tokens()->validate( $user_id );
	}

	/**
	 * Verify a Previously Generated Secret.
	 *
	 * @deprecated 1.24.0 Use Automattic\Jetpack\Connection\Secrets->verify() instead.
	 *
	 * @param string $action   The type of secret to verify.
	 * @param string $secret_1 The secret string to compare to what is stored.
	 * @param int    $user_id  The user ID of the owner of the secret.
	 * @return \WP_Error|string WP_Error on failure, secret_2 on success.
	 */
	public function verify_secrets( $action, $secret_1, $user_id ) {
		_deprecated_function( __METHOD__, '1.24.0', 'Automattic\\Jetpack\\Connection\\Secrets->verify' );
		return ( new Secrets() )->verify( $action, $secret_1, $user_id );
	}

	/**
	 * Responds to a WordPress.com call to authorize the current user.
	 * Should be changed to protected.
	 */
	public function handle_authorization() {
	}

	/**
	 * Obtains the auth token.
	 *
	 * @param array $data The request data.
	 * @return object|\WP_Error Returns the auth token on success.
	 *                          Returns a \WP_Error on failure.
	 */
	public function get_token( $data ) {
		return $this->get_tokens()->get( $data, $this->api_url( 'token' ) );
	}

	/**
	 * Builds a URL to the Jetpack connection auth page.
	 *
	 * @since 2.7.6 Added optional $from and $raw parameters.
	 *
	 * @param WP_User|null $user     (optional) defaults to the current logged in user.
	 * @param string|null  $redirect (optional) a redirect URL to use instead of the default.
	 * @param bool|string  $from     If not false, adds 'from=$from' param to the connect URL.
	 * @param bool         $raw If true, URL will not be escaped.
	 *
	 * @return string Connect URL.
	 */
	public function get_authorization_url( $user = null, $redirect = null, $from = false, $raw = false ) {
		if ( empty( $user ) ) {
			$user = wp_get_current_user();
		}

		$roles       = new Roles();
		$role        = $roles->translate_user_to_role( $user );
		$signed_role = $this->get_tokens()->sign_role( $role );

		/**
		 * Filter the URL of the first time the user gets redirected back to your site for connection
		 * data processing.
		 *
		 * @since 1.7.0
		 * @since-jetpack 8.0.0
		 *
		 * @param string $redirect_url Defaults to the site admin URL.
		 */
		$processing_url = apply_filters( 'jetpack_connect_processing_url', admin_url( 'admin.php' ) );

		/**
		 * Filter the URL to redirect the user back to when the authorization process
		 * is complete.
		 *
		 * @since 1.7.0
		 * @since-jetpack 8.0.0
		 *
		 * @param string $redirect_url Defaults to the site URL.
		 */
		$redirect = apply_filters( 'jetpack_connect_redirect_url', $redirect );

		$secrets = ( new Secrets() )->generate( 'authorize', $user->ID, 2 * HOUR_IN_SECONDS );

		/**
		 * Filter the type of authorization.
		 * 'calypso' completes authorization on wordpress.com/jetpack/connect
		 * while 'jetpack' ( or any other value ) completes the authorization at jetpack.wordpress.com.
		 *
		 * @since 1.7.0
		 * @since-jetpack 4.3.3
		 *
		 * @param string $auth_type Defaults to 'calypso', can also be 'jetpack'.
		 */
		$auth_type = apply_filters( 'jetpack_auth_type', 'calypso' );

		$body_args = array(
			'response_type'         => 'code',
			'client_id'             => \Jetpack_Options::get_option( 'id' ),
			'redirect_uri'          => add_query_arg(
				array(
					'handler'  => 'jetpack-connection-webhooks',
					'action'   => 'authorize',
					'_wpnonce' => wp_create_nonce( "jetpack-authorize_{$role}_{$redirect}" ),
					'redirect' => $redirect ? rawurlencode( $redirect ) : false,
				),
				esc_url( $processing_url )
			),
			'state'                 => $user->ID,
			'scope'                 => $signed_role,
			'user_email'            => $user->user_email,
			'user_login'            => $user->user_login,
			'is_active'             => $this->has_connected_owner(), // TODO Deprecate this.
			'jp_version'            => (string) Constants::get_constant( 'JETPACK__VERSION' ),
			'auth_type'             => $auth_type,
			'secret'                => $secrets['secret_1'],
			'blogname'              => get_option( 'blogname' ),
			'site_url'              => Urls::site_url(),
			'home_url'              => Urls::home_url(),
			'site_icon'             => get_site_icon_url(),
			'site_lang'             => get_locale(),
			'site_created'          => $this->get_assumed_site_creation_date(),
			'allow_site_connection' => ! $this->has_connected_owner(),
			'calypso_env'           => ( new Host() )->get_calypso_env(),
			'source'                => ( new Host() )->get_source_query(),
		);

		// Include the slugs of every plugin currently using the Jetpack connection so wpcom
		// knows which integrations the site is authorizing on behalf of. `Plugin_Storage::get_all()`
		// returns a `WP_Error` when called before `plugins_loaded`; in that case we silently skip.
		$active_plugins = Plugin_Storage::get_all();
		if ( is_array( $active_plugins ) && ! empty( $active_plugins ) ) {
			$body_args['plugins'] = implode( ',', array_keys( $active_plugins ) );
		}

		// Signal to Calypso that the site already has a connection owner so the
		// authorize page can show secondary-connection content where appropriate.
		if ( $this->has_connected_owner() ) {
			$body_args['has_connected_owner'] = true;
		}

		/**
		 * Filters the user connection request data for additional property addition.
		 *
		 * @since 1.7.0
		 * @since-jetpack 8.0.0
		 *
		 * @param array $request_data request data.
		 */
		$body = apply_filters( 'jetpack_connect_request_body', $body_args );

		$body = static::apply_activation_source_to_args( urlencode_deep( $body ) );

		$api_url = $this->api_url( 'authorize' );

		$url = add_query_arg( $body, $api_url );

		if ( is_network_admin() ) {
			$url = add_query_arg( 'is_multisite', network_admin_url( 'admin.php?page=jetpack-settings' ), $url );
		}

		if ( $from ) {
			$url = add_query_arg( 'from', $from, $url );
		}

		if ( $raw ) {
			$url = esc_url_raw( $url );
		}

		/**
		 * Filter the URL used when connecting a user to a WordPress.com account.
		 *
		 * @since 2.0.0
		 * @since 2.7.6 Added $raw parameter.
		 *
		 * @param string $url Connection URL.
		 * @param bool   $raw If true, URL will not be escaped.
		 */
		return apply_filters( 'jetpack_build_authorize_url', $url, $raw );
	}

	/**
	 * Authorizes the user by obtaining and storing the user token.
	 *
	 * When ownership is transferable, the token request claims the owner slot, and a `connection_owner`
	 * answer from WordPress.com decides the owner. Without an answer, a user with `jetpack_connect`
	 * takes a vacant slot, unless a lock protects a recorded owner (see can_fill_unconnected_owner_slot()).
	 * Anyone else is linked as a secondary user.
	 *
	 * @since 9.8.1 Only a user with `jetpack_connect` can take a vacant connection owner slot.
	 * @since 9.18.0 Claim the owner slot, let WordPress.com's answer decide the owner, and stop replacing a locked owner with an unusable token.
	 *
	 * @param array $data The request data.
	 * @return string|\WP_Error 'authorized' when the user is now the connection owner, 'linked'
	 *                          when connected as a secondary user, or a \WP_Error on failure.
	 */
	public function authorize( $data = array() ) {
		/**
		 * Action fired when user authorization starts.
		 *
		 * @since 1.7.0
		 * @since-jetpack 8.0.0
		 */
		do_action( 'jetpack_authorize_starting' );

		$roles = new Roles();
		$role  = $roles->translate_current_user_to_role();

		if ( ! $role ) {
			return new \WP_Error( 'no_role', 'Invalid request.', 400 );
		}

		$cap = $roles->translate_role_to_cap( $role );
		if ( ! $cap ) {
			return new \WP_Error( 'no_cap', 'Invalid request.', 400 );
		}

		// The role passes on its name alone; check the capability `Tokens::get()` will require before WordPress.com issues a token.
		if ( ! current_user_can( $cap ) ) {
			return new \WP_Error( 'current_user_cannot', 'The current user lacks the capability required for their role.', 400 );
		}

		if ( ! empty( $data['error'] ) ) {
			return new \WP_Error( $data['error'], 'Error included in the request.', 400 );
		}

		if ( ! isset( $data['state'] ) ) {
			return new \WP_Error( 'no_state', 'Request must include state.', 400 );
		}

		if ( ! ctype_digit( $data['state'] ) ) {
			return new \WP_Error( $data['error'], 'State must be an integer.', 400 );
		}

		$current_user_id = get_current_user_id();
		if ( $current_user_id !== (int) $data['state'] ) {
			return new \WP_Error( 'wrong_state', 'State does not match current user.', 400 );
		}

		if ( empty( $data['code'] ) ) {
			return new \WP_Error( 'no_code', 'Request must include an authorization code.', 400 );
		}

		// Only a user who may manage the site connection can own it; others link as secondary users.
		$can_manage_connection = current_user_can( 'jetpack_connect' );
		$recorded_owner_id     = (int) \Jetpack_Options::get_option( 'master_user' );

		// A locked site never claims, so WordPress.com leaves the owner to the site's own rule.
		$send_owner_claim = $can_manage_connection && $this->is_ownership_transferable();
		$owner_claim      = $send_owner_claim ? array(
			'owner_claim'          => 1,
			// Read before the token write, which clears the stored errors this reads.
			'local_owner_unusable' => $this->is_owner_slot_unusable() ? 1 : 0,
		) : array();

		$token_details = null;
		$token         = $this->get_tokens()->get(
			$data,
			$this->api_url( 'token' ),
			$owner_claim,
			$token_details
		);

		if ( is_wp_error( $token ) ) {
			$code = $token->get_error_code();
			if ( empty( $code ) ) {
				$code = 'invalid_token';
			}
			return new \WP_Error( $code, $token->get_error_message(), 400 );
		}

		if ( ! $token ) {
			return new \WP_Error( 'no_token', 'Error generating token.', 400 );
		}

		// WordPress.com answers only a claim it doesn't block; without an answer, fall back to the vacant-slot rule.
		$wpcom_answer        = $send_owner_claim && is_array( $token_details ) && isset( $token_details['connection_owner'] ) ? (bool) $token_details['connection_owner'] : null;
		$wpcom_decided       = null !== $wpcom_answer;
		$is_connection_owner = $wpcom_decided
			? $wpcom_answer
			: $can_manage_connection && ! $this->has_connected_owner() && $this->can_fill_unconnected_owner_slot( $current_user_id );
		$owner_changed       = $is_connection_owner && $recorded_owner_id && $recorded_owner_id !== $current_user_id;

		$this->get_tokens()->update_user_token( $current_user_id, sprintf( '%s.%d', $token, $current_user_id ), $is_connection_owner );

		// Kept until the token request succeeds, so a failed one can retry with it. update_user_token() returns no usable result.
		delete_user_option( $current_user_id, self::RELINK_OWNER_UNUSABLE_META );

		if ( $owner_changed ) {
			// The owner changed under the memoized ID.
			$this->reset_connection_status();
		}

		// Delete cached connected user data, so a cached failure from the
		// previous (broken) token doesn't linger after reconnecting.
		delete_transient( "jetpack_connected_user_data_$current_user_id" );

		/**
		 * Fires after user has successfully received an auth token.
		 *
		 * @since 1.7.0
		 * @since-jetpack 3.9.0
		 */
		do_action( 'jetpack_user_authorized' );

		if ( ! $is_connection_owner ) {
			/**
			 * Action fired when a secondary user has been authorized.
			 *
			 * @since 1.7.0
			 * @since-jetpack 8.0.0
			 */
			do_action( 'jetpack_authorize_ending_linked' );
			return 'linked';
		}

		/**
		 * Action fired when the master user has been authorized.
		 *
		 * @since 1.7.0
		 * @since-jetpack 8.0.0
		 *
		 * @param array $data The request data.
		 */
		do_action( 'jetpack_authorize_ending_authorized', $data );

		\Jetpack_Options::delete_raw_option( 'jetpack_last_connect_url_check' );

		( new Nonce_Handler() )->reschedule();

		return 'authorized';
	}

	/**
	 * Whether this site has no usable connection owner: none recorded, a missing or malformed token, a token WordPress.com rejected, or an owner who is no longer an administrator.
	 *
	 * WordPress.com can't see a missing owner or a token the site holds but can't use, so the owner claim reports it.
	 *
	 * @since 9.18.0
	 *
	 * @param int|null $user_id The authorizing user's ID, whose remembered state counts. Defaults to the current user.
	 * @return bool
	 */
	private function is_owner_slot_unusable( $user_id = null ) {
		return ! $this->has_connected_owner()
			|| $this->has_owner_token_rejection()
			|| $this->is_connection_owner_not_admin()
			|| $this->is_unusable_owner_remembered( $user_id );
	}

	/**
	 * Whether connecting or relinking this user would make them the connection owner.
	 *
	 * The one rule behind the owner-error notice, Restore's relink and the connect prompt, so their promises match authorize().
	 * Where WordPress.com answers the claim, it can still refuse one for a blog with a protected owner there.
	 *
	 * @since 9.18.0
	 *
	 * @param int|null $user_id The user's ID. Defaults to the current user.
	 * @return bool
	 */
	public function can_take_owner_slot( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;

		if ( $user_id <= 0 || ! user_can( $user_id, 'jetpack_connect' ) ) {
			return false;
		}

		$owner_id = (int) \Jetpack_Options::get_option( 'master_user' );

		// No owner, the owner themselves, or a deleted owner: authorize()'s fallback gives them the slot.
		if ( $owner_id <= 0 || $owner_id === $user_id || ! get_userdata( $owner_id ) ) {
			return true;
		}

		if ( ! $this->is_ownership_transferable() ) {
			return false;
		}

		// WordPress.com ignores claims on Atomic and from non-administrator codes, leaving only the local fallback.
		$wpcom_answers = ! ( new Host() )->is_woa_site()
			&& 'administrator' === ( new Roles() )->translate_user_to_role( get_userdata( $user_id ) );

		return $wpcom_answers ? $this->is_owner_slot_unusable( $user_id ) : ! $this->has_connected_owner();
	}

	/**
	 * Records for the current user that the owner is unusable, before a Restore relink clears the evidence.
	 *
	 * Unlinking deletes every stored error, so authorize() would otherwise report a usable owner.
	 * The record is tied to the owner's token, so the owner reconnecting voids every user's record at once.
	 *
	 * @since 9.18.0
	 */
	private function remember_unusable_owner() {
		$user_id = get_current_user_id();

		// The evidence alone, so a remembered record can't renew itself.
		if ( $user_id && ( ! $this->has_connected_owner() || $this->has_owner_token_rejection() ) ) {
			update_user_option(
				$user_id,
				self::RELINK_OWNER_UNUSABLE_META,
				array(
					'owner' => (int) \Jetpack_Options::get_option( 'master_user' ),
					'token' => $this->get_owner_token_hash(),
					'time'  => time(),
				)
			);
		}
	}

	/**
	 * A hash of the connection owner's stored token, or an empty string when there is none.
	 *
	 * @since 9.18.0
	 *
	 * @return string
	 */
	private function get_owner_token_hash() {
		$owner_id = (int) \Jetpack_Options::get_option( 'master_user' );
		$tokens   = $this->get_tokens()->get_user_tokens();

		return $owner_id > 0 && is_array( $tokens ) && ! empty( $tokens[ $owner_id ] ) && is_string( $tokens[ $owner_id ] )
			? wp_hash( $tokens[ $owner_id ] )
			: '';
	}

	/**
	 * Whether remember_unusable_owner() recorded the current owner and owner token within the last hour.
	 *
	 * @since 9.18.0
	 *
	 * @param int|null $user_id The user's ID. Defaults to the current user.
	 * @return bool
	 */
	private function is_unusable_owner_remembered( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		$record  = $user_id > 0 ? get_user_option( self::RELINK_OWNER_UNUSABLE_META, $user_id ) : null;

		return is_array( $record )
			&& isset( $record['owner'] )
			&& isset( $record['token'] )
			&& isset( $record['time'] )
			&& (int) $record['owner'] === (int) \Jetpack_Options::get_option( 'master_user' )
			&& hash_equals( $this->get_owner_token_hash(), (string) $record['token'] )
			&& time() - (int) $record['time'] <= HOUR_IN_SECONDS;
	}

	/**
	 * Whether WordPress.com has rejected the owner's token on a request this site signed.
	 *
	 * @since 9.18.0
	 *
	 * @return bool
	 */
	private function has_owner_token_rejection() {
		// A partial update can load this class alongside an Error_Handler that predates the method.
		return method_exists( Error_Handler::class, 'has_owner_token_rejection' )
			&& Error_Handler::get_instance()->has_owner_token_rejection();
	}

	/**
	 * Whether the authorizing user may fill an owner slot that has no connected owner.
	 *
	 * A recorded owner whose token is missing or malformed is not a connected owner, but a lock must
	 * still protect them. A deleted owner can never reconnect, so their slot counts as vacant.
	 *
	 * @since 9.18.0
	 *
	 * @param int $user_id The authorizing user's ID.
	 * @return bool
	 */
	private function can_fill_unconnected_owner_slot( $user_id ) {
		$recorded_owner_id = (int) \Jetpack_Options::get_option( 'master_user' );

		return ! $recorded_owner_id
			|| $recorded_owner_id === $user_id
			|| ! get_userdata( $recorded_owner_id )
			|| $this->is_ownership_transferable();
	}

	/**
	 * Whether an error on record says the connection owner's own connection is broken.
	 *
	 * Covers what has_connected_owner() cannot see: a token that is present but rejected by WordPress.com.
	 *
	 * @since 9.18.0
	 *
	 * @return bool
	 */
	private function has_owner_connection_error() {
		// A partial update can load this class alongside an Error_Handler that predates the method.
		return method_exists( Error_Handler::class, 'has_owner_connection_error' )
			&& Error_Handler::get_instance()->has_owner_connection_error();
	}

	/**
	 * Disconnects from the Jetpack servers.
	 * Forgets all connection details and tells the Jetpack servers to do the same.
	 *
	 * @param boolean $disconnect_wpcom Should disconnect_site_wpcom be called.
	 * @param bool    $ignore_connected_plugins Delete the tokens even if there are other connected plugins.
	 */
	public function disconnect_site( $disconnect_wpcom = true, $ignore_connected_plugins = true ) {
		if ( ! $ignore_connected_plugins && null !== $this->plugin && ! $this->plugin->is_only() ) {
			return false;
		}

		wp_clear_scheduled_hook( 'jetpack_clean_nonces' );

		( new Nonce_Handler() )->clean_all();

		Heartbeat::init()->deactivate();

		/**
		 * Fires before a site is disconnected.
		 *
		 * @since 1.36.3
		 */
		do_action( 'jetpack_site_before_disconnected' );

		// If the site is in an IDC because sync is not allowed,
		// let's make sure to not disconnect the production site.
		if ( $disconnect_wpcom ) {
			$tracking = new Tracking();
			$tracking->record_user_event( 'disconnect_site', array() );

			$this->disconnect_site_wpcom( $ignore_connected_plugins );
		}

		$this->delete_all_connection_tokens( $ignore_connected_plugins );

		// Remove tracked package versions, since they depend on the Jetpack Connection.
		delete_option( Package_Version_Tracker::PACKAGE_VERSION_OPTION );

		// A failure recorded before the site got connected some other way (a migration, a restore) no longer applies.
		Registration_Failure::clear();

		$jetpack_unique_connection = \Jetpack_Options::get_option( 'unique_connection' );
		if ( $jetpack_unique_connection ) {
			// Check then record unique disconnection if site has never been disconnected previously.
			if ( - 1 === $jetpack_unique_connection['disconnected'] ) {
				$jetpack_unique_connection['disconnected'] = 1;
			} else {
				if ( 0 === $jetpack_unique_connection['disconnected'] ) {
					$a8c_mc_stats_instance = new A8c_Mc_Stats();
					$a8c_mc_stats_instance->add( 'connections', 'unique-disconnect' );
					$a8c_mc_stats_instance->do_server_side_stats();
				}
				// increment number of times disconnected.
				$jetpack_unique_connection['disconnected'] += 1;
			}

			\Jetpack_Options::update_option( 'unique_connection', $jetpack_unique_connection );
		}

		/**
		 * Fires when a site is disconnected.
		 *
		 * @since 1.30.1
		 */
		do_action( 'jetpack_site_disconnected' );
	}

	/**
	 * The Base64 Encoding of the SHA1 Hash of the Input.
	 *
	 * @param string $text The string to hash.
	 * @return string
	 */
	public function sha1_base64( $text ) {
		return base64_encode( sha1( $text, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * This function mirrors Jetpack_Data::is_usable_domain() in the WPCOM codebase.
	 *
	 * @param string $domain The domain to check.
	 *
	 * @return bool|WP_Error
	 */
	public function is_usable_domain( $domain ) {

		// If it's empty, just fail out.
		if ( ! $domain ) {
			return new \WP_Error(
				'fail_domain_empty',
				/* translators: %1$s is a domain name. */
				sprintf( __( 'Domain `%1$s` just failed is_usable_domain check as it is empty.', 'jetpack-connection' ), $domain )
			);
		}

		/**
		 * Skips the usuable domain check when connecting a site.
		 *
		 * Allows site administrators with domains that fail gethostname-based checks to pass the request to WP.com
		 *
		 * @since 1.7.0
		 * @since-jetpack 4.1.0
		 *
		 * @param bool If the check should be skipped. Default false.
		 */
		if ( apply_filters( 'jetpack_skip_usuable_domain_check', false ) ) {
			return true;
		}

		// None of the explicit localhosts.
		$forbidden_domains = array(
			'wordpress.com',
			'localhost',
			'localhost.localdomain',
			'local.wordpress.test',         // VVV pattern.
			'local.wordpress-trunk.test',   // VVV pattern.
			'src.wordpress-develop.test',   // VVV pattern.
			'build.wordpress-develop.test', // VVV pattern.
		);
		if ( in_array( $domain, $forbidden_domains, true ) ) {
			return new \WP_Error(
				'fail_domain_forbidden',
				sprintf(
					/* translators: %1$s is a domain name. */
					__(
						'Domain `%1$s` just failed is_usable_domain check as it is in the forbidden array.',
						'jetpack-connection'
					),
					$domain
				)
			);
		}

		// No .test or .local domains.
		if ( preg_match( '#\.(test|local)$#i', $domain ) ) {
			return new \WP_Error(
				'fail_domain_tld',
				sprintf(
					/* translators: %1$s is a domain name. */
					__(
						'Domain `%1$s` just failed is_usable_domain check as it uses an invalid top level domain.',
						'jetpack-connection'
					),
					$domain
				)
			);
		}

		// No WPCOM subdomains.
		if ( preg_match( '#\.WordPress\.com$#i', $domain ) ) {
			return new \WP_Error(
				'fail_subdomain_wpcom',
				sprintf(
					/* translators: %1$s is a domain name. */
					__(
						'Domain `%1$s` just failed is_usable_domain check as it is a subdomain of WordPress.com.',
						'jetpack-connection'
					),
					$domain
				)
			);
		}

		// If PHP was compiled without support for the Filter module (very edge case).
		if ( ! function_exists( 'filter_var' ) ) {
			// Just pass back true for now, and let wpcom sort it out.
			return true;
		}

		$domain = preg_replace( '#^https?://#', '', untrailingslashit( $domain ) );

		if ( filter_var( $domain, FILTER_VALIDATE_IP )
			&& ! \Automattic\Jetpack\IP\Utils::ip_is_public( $domain )
		) {
			return new \WP_Error(
				'fail_ip_forbidden',
				sprintf(
					/* translators: %1$s is a domain name. */
					__(
						'IP address `%1$s` just failed is_usable_domain check as it is not a public IP address.',
						'jetpack-connection'
					),
					$domain
				)
			);
		}

		return true;
	}

	/**
	 * Gets the requested token.
	 *
	 * @deprecated 1.24.0 Use Automattic\Jetpack\Connection\Tokens->get_access_token() instead.
	 *
	 * @param int|false    $user_id   false: Return the Blog Token. int: Return that user's User Token.
	 * @param string|false $token_key If provided, check that the token matches the provided input.
	 * @param bool|true    $suppress_errors If true, return a falsy value when the token isn't found; When false, return a descriptive WP_Error when the token isn't found.
	 *
	 * @return object|false
	 *
	 * @see $this->get_tokens()->get_access_token()
	 */
	public function get_access_token( $user_id = false, $token_key = false, $suppress_errors = true ) {
		_deprecated_function( __METHOD__, '1.24.0', 'Automattic\\Jetpack\\Connection\\Tokens->get_access_token' );
		return $this->get_tokens()->get_access_token( $user_id, $token_key, $suppress_errors );
	}

	/**
	 * In some setups, $HTTP_RAW_POST_DATA can be emptied during some IXR_Server paths
	 * since it is passed by reference to various methods.
	 * Capture it here so we can verify the signature later.
	 *
	 * @param array $methods an array of available XMLRPC methods.
	 * @return array the same array, since this method doesn't add or remove anything.
	 */
	public function xmlrpc_methods( $methods ) {
		$this->raw_post_data = $GLOBALS['HTTP_RAW_POST_DATA'] ?? null;
		return $methods;
	}

	/**
	 * Resets the raw post data parameter for testing purposes.
	 */
	public function reset_raw_post_data() {
		$this->raw_post_data = null;
	}

	/**
	 * Registering an additional method.
	 *
	 * @param array $methods an array of available XMLRPC methods.
	 * @return array the amended array in case the method is added.
	 */
	public function public_xmlrpc_methods( $methods ) {
		if ( array_key_exists( 'wp.getOptions', $methods ) ) {
			$methods['wp.getOptions'] = array( $this, 'jetpack_get_options' );
		}
		return $methods;
	}

	/**
	 * Handles a getOptions XMLRPC method call.
	 *
	 * @param array $args method call arguments.
	 * @return array|IXR_Error An amended XMLRPC server options array.
	 */
	public function jetpack_get_options( $args ) {
		global $wp_xmlrpc_server;

		$wp_xmlrpc_server->escape( $args );

		$username = $args[1];
		$password = $args[2];

		$user = $wp_xmlrpc_server->login( $username, $password );
		if ( ! $user ) {
			return $wp_xmlrpc_server->error;
		}

		$options   = array();
		$user_data = $this->get_connected_user_data();
		if ( is_array( $user_data ) ) {
			$options['jetpack_user_id']         = array(
				'desc'     => __( 'The WP.com user ID of the connected user', 'jetpack-connection' ),
				'readonly' => true,
				'value'    => $user_data['ID'],
			);
			$options['jetpack_user_login']      = array(
				'desc'     => __( 'The WP.com username of the connected user', 'jetpack-connection' ),
				'readonly' => true,
				'value'    => $user_data['login'],
			);
			$options['jetpack_user_email']      = array(
				'desc'     => __( 'The WP.com user email of the connected user', 'jetpack-connection' ),
				'readonly' => true,
				'value'    => $user_data['email'],
			);
			$options['jetpack_user_site_count'] = array(
				'desc'     => __( 'The number of sites of the connected WP.com user', 'jetpack-connection' ),
				'readonly' => true,
				'value'    => $user_data['site_count'],
			);
		}
		$wp_xmlrpc_server->blog_options = array_merge( $wp_xmlrpc_server->blog_options, $options );
		$args                           = stripslashes_deep( $args );
		return $wp_xmlrpc_server->wp_getOptions( $args );
	}

	/**
	 * Adds Jetpack-specific options to the output of the XMLRPC options method.
	 *
	 * @param array $options standard Core options.
	 * @return array amended options.
	 */
	public function xmlrpc_options( $options ) {
		$jetpack_client_id = false;
		if ( $this->is_connected() ) {
			$jetpack_client_id = \Jetpack_Options::get_option( 'id' );
		}
		$options['jetpack_version'] = array(
			'desc'     => __( 'Jetpack Plugin Version', 'jetpack-connection' ),
			'readonly' => true,
			'value'    => Constants::get_constant( 'JETPACK__VERSION' ),
		);

		$options['jetpack_client_id'] = array(
			'desc'     => __( 'The Client ID/WP.com Blog ID of this site', 'jetpack-connection' ),
			'readonly' => true,
			'value'    => $jetpack_client_id,
		);
		return $options;
	}

	/**
	 * Resets the saved authentication state in between testing requests.
	 */
	public function reset_saved_auth_state() {
		$this->xmlrpc_verification = null;
	}

	/**
	 * Sign a user role with the master access token.
	 * If not specified, will default to the current user.
	 *
	 * @access public
	 *
	 * @param string $role    User role.
	 * @param int    $user_id ID of the user.
	 * @return string Signed user role.
	 */
	public function sign_role( $role, $user_id = null ) {
		return $this->get_tokens()->sign_role( $role, $user_id );
	}

	/**
	 * Remembers a connected user's role before its first change this request, and schedules sending the changes.
	 *
	 * Runs before the capabilities meta is written, while get_userdata() still reads the old roles.
	 *
	 * @internal Hooked on `update_user_meta`.
	 * @since 9.24.0
	 *
	 * @param int    $meta_id  The meta ID.
	 * @param int    $user_id  The user whose meta is about to change.
	 * @param string $meta_key The meta key.
	 */
	public function remember_user_role( $meta_id, $user_id, $meta_key ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		global $wpdb;

		$blog_id = get_current_blog_id();
		$user_id = (int) $user_id;
		if ( $wpdb->get_blog_prefix() . 'capabilities' !== $meta_key || isset( self::$user_roles_before[ $blog_id ][ $user_id ] ) ) {
			return;
		}

		// A staging copy in Safe Mode still holds production's tokens, so it must not speak for production.
		$status = new Status();
		if ( $status->is_offline_mode() || $status->in_safe_mode() || ! $this->is_user_connected( $user_id ) ) {
			return;
		}

		self::$user_roles_before[ $blog_id ][ $user_id ] = (string) ( new Roles() )->translate_user_to_role( get_userdata( $user_id ) );

		// Queued before XMLRPC_Async_Call sends its calls at the default priority, and the handover follows them.
		if ( ! has_action( 'shutdown', array( $this, 'send_user_role_changes' ) ) ) {
			add_action( 'shutdown', array( $this, 'send_user_role_changes' ), 9 );
			add_action( 'shutdown', array( $this, 'maybe_replace_demoted_owner' ), 11 );
		}
	}

	/**
	 * Sends WordPress.com the role of each connected user whose role changed this request, signed with the blog token so it does not matter who changed it.
	 *
	 * Compared once the request is done, so a role taken away and given back, or a second role, sends nothing.
	 *
	 * @internal Hooked on `shutdown` by remember_user_role().
	 * @since 9.24.0
	 */
	public function send_user_role_changes() {
		foreach ( self::$user_roles_before as $blog_id => $roles_before ) {
			$switched = get_current_blog_id() !== $blog_id && switch_to_blog( $blog_id );

			foreach ( $roles_before as $user_id => $role_before ) {
				$user = get_userdata( $user_id );
				// A user left with no Jetpack role is sent as an empty role, which WordPress.com accepts.
				$role        = $user ? (string) ( new Roles() )->translate_user_to_role( $user ) : $role_before;
				$signed_role = $role === $role_before ? false : $this->sign_role( $role, $user_id );

				if ( $signed_role ) {
					XMLRPC_Async_Call::add_call( 'jetpack.updateRole', 0, $user_id, $signed_role );
				} else {
					unset( self::$user_roles_before[ $blog_id ][ $user_id ] );
				}
			}

			if ( $switched ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Hands the connection on where its owner's role was sent this request and they are no longer an administrator.
	 *
	 * Where it can't be handed on, the `connection_owner_not_admin` error tells the other administrators.
	 *
	 * @internal Hooked on `shutdown` by remember_user_role().
	 * @since 9.24.0
	 */
	public function maybe_replace_demoted_owner() {
		foreach ( self::$user_roles_before as $blog_id => $sent_roles ) {
			$switched = get_current_blog_id() !== $blog_id && switch_to_blog( $blog_id );

			if ( isset( $sent_roles[ (int) $this->get_connection_owner_id() ] ) && $this->is_connection_owner_not_admin() ) {
				$this->maybe_transfer_owner_to_another_admin();
			}

			if ( $switched ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Hands the connection on when its owner is deleted or removed from the site, before disconnect_user_force() unlinks them.
	 *
	 * @internal Hooked on `delete_user` and `remove_user_from_blog`.
	 * @since $$next-version$$
	 *
	 * @param int $user_id The user being deleted or removed.
	 */
	public function maybe_replace_removed_owner( $user_id ) {
		if ( (int) $user_id !== (int) $this->get_connection_owner_id() ) {
			return;
		}

		$status = new Status();
		if ( $status->is_offline_mode() || $status->in_safe_mode() ) {
			return;
		}

		$this->maybe_transfer_owner_to_another_admin();
	}

	/**
	 * Hands the connection to the connected administrator with the lowest user ID other than its owner, as Sync used to pick.
	 *
	 * Where ownership is locked, the site is on VIP, nobody can take over, or the switch is refused, the owner stays.
	 *
	 * @since 9.24.0
	 */
	public function maybe_transfer_owner_to_another_admin() {
		// A protected owner locks ownership to the current owner, whatever their role or connection.
		if ( ! $this->is_ownership_transferable() || ( new Host() )->is_vip_site() ) {
			return;
		}

		$admin_ids = wp_list_pluck( $this->get_owner_candidates(), 'ID' );
		if ( ! $admin_ids ) {
			return;
		}

		// Signed by the site, so it does not matter who made the change.
		$this->update_connection_owner( min( $admin_ids ), 0 );
	}

	/**
	 * Set the plugin instance.
	 *
	 * @param Plugin $plugin_instance The plugin instance.
	 *
	 * @return $this
	 */
	public function set_plugin_instance( Plugin $plugin_instance ) {
		$this->plugin = $plugin_instance;

		return $this;
	}

	/**
	 * Retrieve the plugin management object.
	 *
	 * @return Plugin|null
	 */
	public function get_plugin() {
		return $this->plugin;
	}

	/**
	 * Get all connected plugins information, excluding those disconnected by user.
	 * WARNING: the method cannot be called until Plugin_Storage::configure is called, which happens on plugins_loaded
	 * Even if you don't use Jetpack Config, it may be introduced later by other plugins,
	 * so please make sure not to run the method too early in the code.
	 *
	 * @return array|WP_Error
	 */
	public function get_connected_plugins() {
		$maybe_plugins = Plugin_Storage::get_all();

		if ( $maybe_plugins instanceof WP_Error ) {
			return $maybe_plugins;
		}

		return $maybe_plugins;
	}

	/**
	 * Force plugin disconnect. After its called, the plugin will not be allowed to use the connection.
	 * Note: this method does not remove any access tokens.
	 *
	 * @deprecated since 1.39.0
	 * @return bool
	 */
	public function disable_plugin() {
		return null;
	}

	/**
	 * Force plugin reconnect after user-initiated disconnect.
	 * After its called, the plugin will be allowed to use the connection again.
	 * Note: this method does not initialize access tokens.
	 *
	 * @deprecated since 1.39.0.
	 * @return bool
	 */
	public function enable_plugin() {
		return null;
	}

	/**
	 * Whether the plugin is allowed to use the connection, or it's been disconnected by user.
	 * If no plugin slug was passed into the constructor, always returns true.
	 *
	 * @deprecated 1.42.0 This method no longer has a purpose after the removal of the soft disconnect feature.
	 *
	 * @return bool
	 */
	public function is_plugin_enabled() {
		return true;
	}

	/**
	 * Perform the API request to refresh the blog token.
	 * Note that we are making this request on behalf of the Jetpack master user,
	 * given they were (most probably) the ones that registered the site at the first place.
	 *
	 * @return WP_Error|bool The result of updating the blog_token option.
	 */
	public function refresh_blog_token() {
		( new Tracking() )->record_user_event( 'restore_connection_refresh_blog_token' );

		$blog_id = \Jetpack_Options::get_option( 'id' );
		if ( ! $blog_id ) {
			return new WP_Error( 'site_not_registered', 'Site not registered.' );
		}

		$url     = sprintf(
			'%s/%s/v%s/%s',
			Constants::get_constant( 'JETPACK__WPCOM_JSON_API_BASE' ),
			'wpcom',
			'2',
			'sites/' . $blog_id . '/jetpack-refresh-blog-token'
		);
		$method  = 'POST';
		$user_id = get_current_user_id();

		$response = Client::remote_request( compact( 'url', 'method', 'user_id' ) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'refresh_blog_token_http_request_failed', $response->get_error_message() );
		}

		$code   = wp_remote_retrieve_response_code( $response );
		$entity = wp_remote_retrieve_body( $response );

		if ( $entity ) {
			$json = json_decode( $entity );
		} else {
			$json = false;
		}

		if ( 200 !== $code ) {
			if ( empty( $json->code ) ) {
				return new WP_Error( 'unknown', '', $code );
			}

			/* translators: Error description string. */
			$error_description = isset( $json->message ) ? sprintf( __( 'Error Details: %s', 'jetpack-connection' ), (string) $json->message ) : '';

			return new WP_Error( (string) $json->code, $error_description, $code );
		}

		if ( empty( $json->jetpack_secret ) || ! is_scalar( $json->jetpack_secret ) ) {
			return new WP_Error( 'jetpack_secret', '', $code );
		}

		Error_Handler::get_instance()->delete_all_errors();

		return $this->get_tokens()->update_blog_token( (string) $json->jetpack_secret );
	}

	/**
	 * Disconnect the user from WP.com, and initiate the reconnect process.
	 *
	 * @since 9.8.0 Added the `$force` parameter.
	 *
	 * @param bool $force Whether to remove the local token even if WordPress.com does not confirm the unlink.
	 *                    When false, only the current user's own token is refreshed, never the owner's,
	 *                    and only over a healthy blog token.
	 * @return true|string|WP_Error True when forced. Otherwise 'authorize' when the user should authorize again, a `WP_Error` object on failure.
	 */
	public function refresh_user_token( $force = true ) {
		$user_id = get_current_user_id();

		if ( ! $force ) {
			// Unlinking the owner would leave the site without one.
			if ( ! $user_id || $this->is_site_connection() || $this->get_connection_owner_id() === $user_id ) {
				return new WP_Error(
					'restore_requires_administrator',
					__( 'An administrator needs to restore the Jetpack connection.', 'jetpack-connection' ),
					array( 'status' => 403 )
				);
			}

			// Relinking goes over the blog token, so it must work before anything is unlinked.
			$blog_token_health = $this->get_tokens()->validate_blog_token();

			if ( is_wp_error( $blog_token_health ) ) {
				return new WP_Error(
					'restore_check_failed',
					__( 'The site connection could not be checked. Please try again shortly.', 'jetpack-connection' ),
					array( 'status' => 503 )
				);
			}

			if ( true !== $blog_token_health ) {
				return new WP_Error(
					'restore_requires_administrator',
					__( 'The site connection is broken. An administrator needs to restore it before you can reconnect your account.', 'jetpack-connection' ),
					array( 'status' => 409 )
				);
			}
		}

		// A forced refresh unlinks even without a stored token, as it always has.
		if ( $force || $this->is_user_connected( $user_id ) ) {
			( new Tracking() )->record_user_event( 'restore_connection_refresh_user_token' );

			// Unforced, the local token only goes once WordPress.com has unlinked it.
			$unlinked = $this->disconnect_user( $force ? null : $user_id, $force, $force );

			if ( ! $force && ! $unlinked ) {
				return new WP_Error(
					'restore_unlink_failed',
					__( 'Your account could not be disconnected from WordPress.com. Please try again.', 'jetpack-connection' ),
					array( 'status' => 502 )
				);
			}
		}

		return $force ? true : 'authorize';
	}

	/**
	 * Fetches a signed token.
	 *
	 * @deprecated 1.24.0 Use Automattic\Jetpack\Connection\Tokens->get_signed_token() instead.
	 *
	 * @param object $token the token.
	 * @return WP_Error|string a signed token
	 */
	public function get_signed_token( $token ) {
		_deprecated_function( __METHOD__, '1.24.0', 'Automattic\\Jetpack\\Connection\\Tokens->get_signed_token' );
		return $this->get_tokens()->get_signed_token( $token );
	}

	/**
	 * If the site-level connection is active, add the list of plugins using connection to the heartbeat (except Jetpack itself)
	 *
	 * @since 6.11.0 Add the list of Jetpack package versions to the heartbeat.
	 * @since 8.7.4 Add the missing connection owner and XML-RPC error stats to the heartbeat.
	 * @since 8.7.9 Add the site environment stats (WordPress/PHP versions, etc.) to the heartbeat.
	 *
	 * @param array $stats The Heartbeat stats array.
	 * @return array $stats
	 */
	public function add_stats_to_heartbeat( $stats ) {

		if ( ! $this->is_connected() ) {
			return $stats;
		}

		$active_plugins_using_connection = Plugin_Storage::get_all();
		foreach ( array_keys( $active_plugins_using_connection ) as $plugin_slug ) {
			if ( 'jetpack' !== $plugin_slug ) {
				$stats_group             = isset( $active_plugins_using_connection['jetpack'] ) ? 'combined-connection' : 'standalone-connection';
				$stats[ $stats_group ][] = $plugin_slug;
			}
		}

		$stats['jetpack_package_versions'] = apply_filters( 'jetpack_package_versions', array() );

		$stats['identitycrisis'] = Identity_Crisis::check_identity_crisis() ? 'yes' : 'no';

		// Missing the connection owner?
		$stats['missing-owner'] = $this->is_missing_connection_owner();

		$xmlrpc_errors = \Jetpack_Options::get_option( 'xmlrpc_errors', array() );
		if ( $xmlrpc_errors ) {
			$stats['xmlrpc-errors'] = implode( ',', array_keys( $xmlrpc_errors ) );
			\Jetpack_Options::delete_option( 'xmlrpc_errors' );
		}

		// Site environment stats (WordPress/PHP versions, site configuration, etc.).
		$stats = array_merge( $stats, Heartbeat::get_environment_stats() );

		return $stats;
	}

	/**
	 * Records a failed XML-RPC signature verification so it can be reported in the heartbeat.
	 *
	 * We don't want to expose a detailed error message about why a request failed
	 * signature verification, as doing so could leak information. Instead, we track
	 * that the error occurred via a Jetpack option and send that data back in the
	 * heartbeat. All this does is record the error code, but it's enough to find trends.
	 *
	 * @since 8.7.4
	 *
	 * @param \WP_Error $xmlrpc_error The error produced during signature validation.
	 * @return void
	 */
	public function track_xmlrpc_error( $xmlrpc_error ) {
		$code = is_wp_error( $xmlrpc_error )
			? $xmlrpc_error->get_error_code()
			: 'should-not-happen';

		$xmlrpc_errors = \Jetpack_Options::get_option( 'xmlrpc_errors', array() );
		if ( isset( $xmlrpc_errors[ $code ] ) && $xmlrpc_errors[ $code ] ) {
			// No need to update the option if we already have this code stored.
			return;
		}
		$xmlrpc_errors[ $code ] = true;

		\Jetpack_Options::update_option( 'xmlrpc_errors', $xmlrpc_errors, false );
	}

	/**
	 * Get the WPCOM or self-hosted site ID.
	 *
	 * @param bool $quiet Return null instead of an error.
	 *
	 * @return int|WP_Error|null
	 */
	public static function get_site_id( $quiet = false ) {
		$is_wpcom = ( defined( 'IS_WPCOM' ) && IS_WPCOM );
		$site_id  = $is_wpcom ? get_current_blog_id() : \Jetpack_Options::get_option( 'id' );
		if ( ! $site_id ) {
			return $quiet
				? null
				: new \WP_Error(
					'unavailable_site_id',
					__( 'Sorry, something is wrong with your Jetpack connection.', 'jetpack-connection' ),
					403
				);
		}
		return (int) $site_id;
	}

	/**
	 * Check if Jetpack is ready for uninstall cleanup.
	 *
	 * @param string $current_plugin_slug The current plugin's slug.
	 *
	 * @return bool
	 */
	public static function is_ready_for_cleanup( $current_plugin_slug ) {
		$active_plugins = get_option( Plugin_Storage::ACTIVE_PLUGINS_OPTION_NAME );

		return empty( $active_plugins ) || ! is_array( $active_plugins )
			|| ( count( $active_plugins ) === 1 && array_key_exists( $current_plugin_slug, $active_plugins ) );
	}
}
