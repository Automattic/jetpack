<?php
/**
 * The Connection Client class file.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Constants;
use WP_Error;

// `wp_remote_request` returns an array with a particular format.
'@phan-type _WP_Remote_Response_Array = array{headers:\WpOrg\Requests\Utility\CaseInsensitiveDictionary,body:string,response:array{code:int,message:string},cookies:\WP_HTTP_Cookie[],filename:?string,http_response:WP_HTTP_Requests_Response}';

/**
 * The Client class that is used to connect to WordPress.com Jetpack API.
 */
class Client {
	const WPCOM_JSON_API_VERSION = '1.1';

	/**
	 * Makes an authorized remote request using Jetpack_Signature
	 *
	 * @param array             $args the arguments for the remote request.
	 * @param array|string|null $body the request body.
	 * @return array|WP_Error WP HTTP response on success
	 * @phan-return _WP_Remote_Response_Array|WP_Error
	 */
	public static function remote_request( $args, $body = null ) {
		$result = self::sign_remote_request( $args, $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$response = self::_wp_remote_request( $result['url'], $result['request'] );

		self::report_remote_response( $response, $result );

		return $response;
	}

	/**
	 * Sign a remote request, reporting a signing failure to the Error_Handler.
	 *
	 * @param array             $args the arguments for the remote request.
	 * @param array|string|null $body the request body.
	 * @return WP_Error|array{url:string,request:array,auth:array,args:array} The signed request, with the filtered `$args` it was built from.
	 */
	private static function sign_remote_request( $args, $body = null ) {
		if ( isset( $args['url'] ) ) {
			/**
			 * Filters the remote request url.
			 *
			 * @since 1.30.12
			 *
			 * @param string The remote request url.
			 */
			$args['url'] = apply_filters( 'jetpack_remote_request_url', $args['url'] );
		}

		$result = self::build_signed_request( $args, $body );
		if ( is_wp_error( $result ) ) {
			// The request was never made, so it has no response to check. Report the signing
			// failure; attribution comes from the error itself — see
			// `Error_Handler::check_signed_request_for_errors()`.
			// Reporting is best-effort and must never fatal a request running mid-plugin-update:
			// skip it when the already-loaded Error_Handler is a stale version predating this method.
			if ( method_exists( Error_Handler::class, 'check_signed_request_for_errors' ) ) {
				Error_Handler::get_instance()->check_signed_request_for_errors(
					$result,
					empty( $args['url'] ) ? '' : $args['url'],
					empty( $args['method'] ) ? 'POST' : $args['method'],
					self::remote_request_error_type( $args )
				);
			}

			return $result;
		}

		$result['args'] = $args;

		return $result;
	}

	/**
	 * Feed a remote response into the outgoing-request error flow and announce it.
	 *
	 * @param array|WP_Error $response The HTTP response.
	 * @param array          $signed   The signed request, from `sign_remote_request()`.
	 * @phan-param _WP_Remote_Response_Array|WP_Error $response
	 */
	private static function report_remote_response( $response, $signed ) {
		$args = $signed['args'];
		$url  = empty( $args['url'] ) ? '' : $args['url'];

		// Feed failures into the outgoing-request error flow of Error_Handler: any known
		// connection error is stored and surfaced to the user. See the Error_Handler
		// class docblock for the full picture of both error-handling flows.
		Error_Handler::get_instance()->check_api_response_for_errors(
			$response,
			$signed['auth'],
			$url,
			empty( $args['method'] ) ? 'POST' : $args['method'],
			self::remote_request_error_type( $args )
		);

		/**
		 * Fired when the remote request response has been received.
		 *
		 * @since 1.30.8
		 *
		 * @param array|WP_Error The HTTP response.
		 */
		do_action( 'jetpack_received_remote_request_response', $response );
	}

	/**
	 * Which Error_Handler flow a request belongs to: XML-RPC calls (Jetpack_IXR_Client) go through `remote_request()` too.
	 *
	 * The literals match Error_Handler::ERROR_TYPE_XMLRPC / ERROR_TYPE_REST. Referencing the constants
	 * would fatal mid-update against a stale Error_Handler that predates them.
	 *
	 * @param array $args the arguments for the remote request.
	 * @return string
	 */
	private static function remote_request_error_type( $args ) {
		$request_path = (string) wp_parse_url( empty( $args['url'] ) ? '' : $args['url'], PHP_URL_PATH );

		return '/xmlrpc.php' === substr( $request_path, -strlen( '/xmlrpc.php' ) ) ? 'xmlrpc' : 'rest';
	}

	/**
	 * Adds authorization signature to a remote request using Jetpack_Signature
	 *
	 * @param array             $args the arguments for the remote request.
	 * @param array|string|null $body the request body.
	 * @return WP_Error|array{url:string,request:array,auth:array} {
	 *     An array containing URL and request items.
	 *
	 *     @type string $url     The request URL.
	 *     @type array  $request Request arguments.
	 *     @type array  $auth    Authorization data.
	 * }
	 */
	public static function build_signed_request( $args, $body = null ) {
		add_filter(
			'jetpack_constant_default_value',
			__NAMESPACE__ . '\Utils::jetpack_api_constant_filter',
			10,
			2
		);

		$defaults = array(
			'url'           => '',
			'user_id'       => 0,
			'blog_id'       => 0,
			'auth_location' => Constants::get_constant( 'JETPACK_CLIENT__AUTH_LOCATION' ),
			'method'        => 'POST',
			'format'        => 'json',
			'timeout'       => 10,
			'redirection'   => 0,
			'headers'       => array(),
			'stream'        => false,
			'filename'      => null,
			'sslverify'     => true,
		);

		$args = wp_parse_args( $args, $defaults );

		$args['blog_id'] = (int) $args['blog_id'];

		if ( ! self::is_safe_url_path( $args['url'] ) ) {
			return new WP_Error( 'invalid_request_path', 'The request path contains a dot segment, a fragment or whitespace.' );
		}

		if ( 'header' !== $args['auth_location'] ) {
			$args['auth_location'] = 'query_string';
		}

		// Return the specific reason the token could not be loaded instead of a bare `false`.
		// Note the returned `WP_Error` is truthy, so this must not be tested with `! $token`.
		$token = ( new Tokens() )->get_access_token(
			$args['user_id'],
			false, // token_key
			false  // suppress_errors
		);
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		if ( ! $token ) {
			// `get_access_token()` explains itself for every case but one: it returns a bare
			// `false` when the tokens are locked. That lock is one-shot and self-healing.
			return new WP_Error( 'tokens_locked' );
		}

		$method = strtoupper( $args['method'] );

		$timeout = (int) $args['timeout'];

		$redirection = $args['redirection'];
		$stream      = $args['stream'];
		$filename    = $args['filename'];
		$sslverify   = $args['sslverify'];

		$request = compact( 'method', 'body', 'timeout', 'redirection', 'stream', 'filename', 'sslverify' );

		@list( $token_key, $secret ) = explode( '.', $token->secret ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $secret ) {
			return new WP_Error( 'malformed_token' );
		}

		$token_key = sprintf(
			'%s:%d:%d',
			$token_key,
			Constants::get_constant( 'JETPACK__API_VERSION' ),
			$token->external_user_id
		);

		$time_diff         = (int) \Jetpack_Options::get_option( 'time_diff' );
		$jetpack_signature = new \Jetpack_Signature( $token->secret, $time_diff );

		$timestamp = time() + $time_diff;

		if ( function_exists( 'wp_generate_password' ) ) {
			$nonce = wp_generate_password( 10, false );
		} else {
			$nonce = substr( sha1( (string) wp_rand( 0, 1000000 ) ), 0, 10 );
		}

		// Kind of annoying.  Maybe refactor Jetpack_Signature to handle body-hashing.
		if ( $body === null ) {
			$body_hash = '';

		} else {
			// Allow arrays to be used in passing data.
			$body_to_hash = $body;

			if ( $args['format'] === 'jsonl' ) {
				parse_str( $body, $body_to_hash );
			}
			if ( is_array( $body_to_hash ) ) {
				// We cast this to a new variable, because the array form of $body needs to be
				// maintained so it can be passed into the request later on in the code.
				if ( array() !== $body_to_hash ) {
					$body_to_hash = wp_json_encode(
						self::_stringify_data( $body_to_hash ),
						0 // phpcs:ignore Jetpack.Functions.JsonEncodeFlags.ZeroFound -- No `json_encode()` flags because this needs to match whatever is calculating the hash on the other end.
					);
				} else {
					$body_to_hash = '';
				}
			}

			if ( ! is_string( $body_to_hash ) ) {
				return new WP_Error( 'invalid_body', 'Body is malformed.' );
			}
			$body_hash = base64_encode( sha1( $body_to_hash, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		$auth = array(
			'token'     => $token_key,
			'timestamp' => $timestamp,
			'nonce'     => $nonce,
			'body-hash' => $body_hash,
		);

		if ( false !== strpos( $args['url'], 'xmlrpc.php' ) ) {
			$url_args = array(
				'for'           => 'jetpack',
				'wpcom_blog_id' => \Jetpack_Options::get_option( 'id' ),
			);
		} else {
			$url_args = array();
		}

		if ( 'header' !== $args['auth_location'] ) {
			$url_args += $auth;
		}

		$url = self::add_query_args( $url_args, $args['url'] );

		$signature = $jetpack_signature->sign_request( $token_key, $timestamp, $nonce, $body_hash, $method, $url, $body, false );

		if ( is_wp_error( $signature ) ) {
			return $signature;
		}

		// Send an Authorization header so various caches/proxies do the right thing.
		$auth['signature'] = $signature;
		$auth['version']   = Constants::get_constant( 'JETPACK__VERSION' );
		$header_pieces     = array();
		foreach ( $auth as $key => $value ) {
			$header_pieces[] = sprintf( '%s="%s"', $key, $value );
		}
		$request['headers'] = array_merge(
			$args['headers'],
			array(
				'Authorization' => 'X_JETPACK ' . implode( ' ', $header_pieces ),
			)
		);

		if ( 'header' !== $args['auth_location'] ) {
			$url = self::add_query_args( array( 'signature' => $signature ), $url );
		}

		return compact( 'url', 'request', 'auth' );
	}

	/**
	 * Checks that the part of a URL before its query names one resource, so the transport cannot resolve it to another.
	 *
	 * The HTTP transport removes `.` and `..` segments before it sends the request, and the receiving server can decode `%2e` and `%2f` into them.
	 *
	 * @param string $url The URL.
	 * @return bool False when the path holds a dot segment, literal or encoded, a fragment, or whitespace.
	 */
	private static function is_safe_url_path( $url ) {
		$position = strpos( $url, '?' );
		$path     = false === $position ? $url : substr( $url, 0, $position );

		if ( preg_match( '#[\#\s\x00-\x1f\x7f]#', $path ) ) {
			return false;
		}

		return ! preg_match( '#(^|/)\.\.?(/|$)#', rawurldecode( $path ) );
	}

	/**
	 * Adds arguments to the query string of a URL, keeping each existing key and value with the meaning the caller gave it.
	 *
	 * @param array  $args Unencoded scalar arguments to add. They replace existing arguments with the same name.
	 * @param string $url  The URL.
	 * @return string The URL with the arguments added and every key and value encoded.
	 */
	private static function add_query_args( $args, $url ) {
		$fragment = '';
		$position = strpos( $url, '#' );
		if ( false !== $position ) {
			$fragment = substr( $url, $position );
			$url      = substr( $url, 0, $position );
		}

		$params   = array();
		$position = strpos( $url, '?' );
		if ( false !== $position ) {
			parse_str( substr( $url, $position + 1 ), $params );
			$url = substr( $url, 0, $position );
		}

		foreach ( $args as $key => $value ) {
			$params[ $key ] = (string) $value;
		}

		$query = http_build_query( $params, '', '&' );

		return $url . ( '' === $query ? '' : '?' . $query ) . $fragment;
	}

	/**
	 * Wrapper for wp_remote_request().  Turns off SSL verification for certain SSL errors.
	 * This is lame, but many, many, many hosts have misconfigured SSL.
	 *
	 * When Jetpack is registered, the jetpack_fallback_no_verify_ssl_certs option is set to the current time if:
	 * 1. a certificate error is found AND
	 * 2. not verifying the certificate works around the problem.
	 *
	 * The option is checked on each request.
	 *
	 * @internal
	 *
	 * @param string  $url the request URL.
	 * @param array   $args request arguments.
	 * @param boolean $set_fallback whether to allow flagging this request to use a fallback certficate override.
	 * @return array|WP_Error WP HTTP response on success
	 * @phan-return _WP_Remote_Response_Array|WP_Error
	 */
	public static function _wp_remote_request( $url, $args, $set_fallback = false ) { // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
		$fallback = \Jetpack_Options::get_option( 'fallback_no_verify_ssl_certs' );
		if ( false === $fallback ) {
			\Jetpack_Options::update_option( 'fallback_no_verify_ssl_certs', 0 );
		}

		/**
		 * SSL verification (`sslverify`) for the JetpackClient remote request
		 * defaults to off, use this filter to force it on.
		 *
		 * Return `true` to ENABLE SSL verification, return `false`
		 * to DISABLE SSL verification.
		 *
		 * @since 1.7.0
		 * @since-jetpack 3.6.0
		 *
		 * @param bool Whether to force `sslverify` or not.
		 */
		if ( apply_filters( 'jetpack_client_verify_ssl_certs', false ) ) {
			return wp_remote_request( $url, $args );
		}

		if ( (int) $fallback ) {
			// We're flagged to fallback.
			$args['sslverify'] = false;
		}

		$response = wp_remote_request( $url, $args );

		if (
			! $set_fallback                                     // We're not allowed to set the flag on this request, so whatever happens happens.
			||
			isset( $args['sslverify'] ) && ! $args['sslverify'] // No verification - no point in doing it again.
			||
			! is_wp_error( $response )                          // Let it ride.
		) {
			self::set_time_diff( $response, $set_fallback );
			return $response;
		}

		// At this point, we're not flagged to fallback and we are allowed to set the flag on this request.

		$message = $response->get_error_message();

		// Is it an SSL Certificate verification error?
		if (
			false === strpos( $message, '14090086' ) // OpenSSL SSL3 certificate error.
			&&
			false === strpos( $message, '1407E086' ) // OpenSSL SSL2 certificate error.
			&&
			false === strpos( $message, 'error setting certificate verify locations' ) // cURL CA bundle not found.
			&&
			false === strpos( $message, 'Peer certificate cannot be authenticated with' ) // cURL CURLE_SSL_CACERT: CA bundle found, but not helpful
			// Different versions of curl have different error messages
			// this string should catch them all.
			&&
			false === strpos( $message, 'Problem with the SSL CA cert' ) // cURL CURLE_SSL_CACERT_BADFILE: probably access rights.
		) {
			// No, it is not.
			return $response;
		}

		// Redo the request without SSL certificate verification.
		$args['sslverify'] = false;
		$response          = wp_remote_request( $url, $args );

		if ( ! is_wp_error( $response ) ) {
			// The request went through this time, flag for future fallbacks.
			\Jetpack_Options::update_option( 'fallback_no_verify_ssl_certs', time() );
			self::set_time_diff( $response, $set_fallback );
		}

		return $response;
	}

	/**
	 * Sets the time difference for correct signature computation.
	 *
	 * @param array|WP_Error $response Response array from `wp_remote_request`, or WP_Error on error.
	 * @param bool           $force_set whether to force setting the time difference.
	 * @phan-param _WP_Remote_Response_Array|WP_Error $response
	 */
	public static function set_time_diff( &$response, $force_set = false ) {
		$code = wp_remote_retrieve_response_code( $response );

		// Only trust the Date header on some responses.
		if ( 200 != $code && 304 != $code && 400 != $code && 401 != $code ) { // phpcs:ignore  Universal.Operators.StrictComparisons.LooseNotEqual
			return;
		}

		$date = wp_remote_retrieve_header( $response, 'date' );
		if ( ! $date ) {
			return;
		}

		$time = (int) strtotime( $date );
		if ( 0 >= $time ) {
			return;
		}

		$time_diff = $time - time();

		if ( $force_set ) { // During register.
			\Jetpack_Options::update_option( 'time_diff', $time_diff );
		} else { // Otherwise.
			$old_diff = \Jetpack_Options::get_option( 'time_diff' );
			if ( false === $old_diff || abs( $time_diff - (int) $old_diff ) > 10 ) {
				\Jetpack_Options::update_option( 'time_diff', $time_diff );
			}
		}
	}

	/**
	 * Validate and build arguments for a WordPress.com REST API request.
	 *
	 * @param  string $path             REST API path.
	 * @param  string $version          REST API version. Default is `2`.
	 * @param  array  $args             Arguments to {@see WP_Http}. Default is `array()`.
	 * @param  string $base_api_path    REST API root. Default is `wpcom`.
	 *
	 * @return array Validated arguments.
	 */
	public static function validate_args_for_wpcom_json_api_request(
		$path,
		$version = '2',
		$args = array(),
		$base_api_path = 'wpcom'
	) {
		$base_api_path = trim( $base_api_path, '/' );
		$version       = ltrim( $version, 'v' );
		$path          = ltrim( $path, '/' );

		$filtered_args = array_intersect_key(
			$args,
			array(
				'headers'     => 'array',
				'method'      => 'string',
				'format'      => 'string',
				'timeout'     => 'int',
				'redirection' => 'int',
				'stream'      => 'boolean',
				'filename'    => 'string',
				'sslverify'   => 'boolean',
			)
		);

		// Use GET by default whereas `remote_request` uses POST.
		$request_method = isset( $filtered_args['method'] ) ? strtoupper( $filtered_args['method'] ) : 'GET';

		$url = sprintf(
			'%s/%s/v%s/%s',
			Constants::get_constant( 'JETPACK__WPCOM_JSON_API_BASE' ),
			$base_api_path,
			$version,
			$path
		);

		$validated_args = array_merge(
			$filtered_args,
			array(
				'url'    => $url,
				'method' => $request_method,
			)
		);

		return $validated_args;
	}

	/**
	 * Queries the WordPress.com REST API with a user token.
	 *
	 * @param string            $path             REST API path.
	 * @param string            $version          REST API version. Default is `2`.
	 * @param array             $args             Arguments to {@see WP_Http}. Default is `array()`.
	 * @param null|string|array $body             Body passed to {@see WP_Http}. Default is `null`.
	 * @param string            $base_api_path    REST API root. Default is `wpcom`.
	 *
	 * @return array|WP_Error $response Response data, else {@see WP_Error} on failure.
	 * @phan-return _WP_Remote_Response_Array|WP_Error
	 */
	public static function wpcom_json_api_request_as_user(
		$path,
		$version = '2',
		$args = array(),
		$body = null,
		$base_api_path = 'wpcom'
	) {
		$args            = self::validate_args_for_wpcom_json_api_request( $path, $version, $args, $base_api_path );
		$args['user_id'] = get_current_user_id();

		if ( isset( $body ) && ! isset( $args['headers'] ) && in_array( $args['method'], array( 'POST', 'PUT', 'PATCH' ), true ) ) {
			$args['headers'] = array( 'Content-Type' => 'application/json' );
		}

		if ( isset( $body ) && ! is_string( $body ) ) {
			$body = wp_json_encode( $body, JSON_UNESCAPED_SLASHES );
		}

		return self::remote_request( $args, $body );
	}

	/**
	 * Query the WordPress.com REST API using the blog token
	 *
	 * @param string            $path The API endpoint relative path.
	 * @param string            $version The API version.
	 * @param array             $args Request arguments.
	 * @param array|string|null $body Request body.
	 * @param string            $base_api_path (optional) the API base path override, defaults to 'rest'.
	 * @return array|WP_Error $response Data.
	 * @phan-return _WP_Remote_Response_Array|WP_Error
	 */
	public static function wpcom_json_api_request_as_blog(
		$path,
		$version = self::WPCOM_JSON_API_VERSION,
		$args = array(),
		$body = null,
		$base_api_path = 'rest'
	) {
		$validated_args            = self::validate_args_for_wpcom_json_api_request( $path, $version, $args, $base_api_path );
		$validated_args['blog_id'] = (int) \Jetpack_Options::get_option( 'id' );

		// For Simple sites get the response directly without any HTTP requests.
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			add_filter( 'is_jetpack_authorized_for_site', '__return_true' );
			require_lib( 'wpcom-api-direct' );
			return \WPCOM_API_Direct::do_request( $validated_args, $body );
		}

		return self::remote_request( $validated_args, $body );
	}

	/**
	 * Query several WordPress.com REST API endpoints at once using the blog token, sending the GETs in parallel.
	 *
	 * Each request is signed, filtered, proxied and reported like one sent through `wpcom_json_api_request_as_blog()`.
	 *
	 * @since $$next-version$$
	 *
	 * @param array $requests Requests keyed by the caller: `path`, and optionally `version`, `args` and `base_api_path`
	 *                        as `wpcom_json_api_request_as_blog()` takes them. The method is always GET.
	 * @return array Responses (array or WP_Error) keyed like `$requests`.
	 * @phan-param array<array-key,array{path:string,version?:string,args?:array,base_api_path?:string}> $requests
	 * @phan-return array<array-key,_WP_Remote_Response_Array|WP_Error>
	 */
	public static function wpcom_json_api_get_multiple_as_blog( array $requests ) {
		$responses = array();
		$serial    = ! self::supports_parallel_requests();

		$signed = array();
		foreach ( $requests as $key => $request ) {
			$version = $request['version'] ?? self::WPCOM_JSON_API_VERSION;
			$base    = $request['base_api_path'] ?? 'rest';
			$args    = array_merge( $request['args'] ?? array(), array( 'method' => 'GET' ) );

			if ( $serial ) {
				$responses[ $key ] = self::wpcom_json_api_request_as_blog( $request['path'], $version, $args, null, $base );
				continue;
			}

			$validated_args            = self::validate_args_for_wpcom_json_api_request( $request['path'], $version, $args, $base );
			$validated_args['blog_id'] = (int) \Jetpack_Options::get_option( 'id' );

			try {
				$result = self::sign_remote_request( $validated_args );
			} catch ( \Exception $e ) {
				$result = new WP_Error( 'http_request_failed', $e->getMessage() );
			}
			if ( is_wp_error( $result ) ) {
				$responses[ $key ] = $result;
			} else {
				$signed[ $key ] = $result;
			}
		}

		foreach ( self::send_multiple( $signed ) as $key => $response ) {
			self::report_remote_response( $response, $signed[ $key ] );
			$responses[ $key ] = $response;
		}

		// Callers read results by key, but keep the order they asked in too.
		return array_replace( array_intersect_key( $requests, $responses ), $responses );
	}

	/**
	 * Whether `wpcom_json_api_get_multiple_as_blog()` sends its requests in parallel here, rather than one by one.
	 *
	 * @since $$next-version$$
	 *
	 * @return bool
	 */
	public static function supports_parallel_requests() {
		if ( ( defined( 'IS_WPCOM' ) && IS_WPCOM ) || ! class_exists( \WpOrg\Requests\Transport\Curl::class ) ) {
			return false;
		}

		// Hosts disable these individually, and Requests picks cURL on `curl_exec` alone.
		foreach ( array( 'curl_multi_init', 'curl_multi_exec', 'curl_multi_select', 'curl_multi_info_read' ) as $function ) {
			if ( ! function_exists( $function ) ) {
				return false;
			}
		}

		return \WpOrg\Requests\Transport\Curl::test( array( 'ssl' => true ) );
	}

	/**
	 * Send signed requests at once, as `_wp_remote_request()` and `WP_Http::request()` would send each of them.
	 *
	 * @param array $signed Signed requests from `sign_remote_request()`, keyed by the caller.
	 * @return array Responses (array or WP_Error) keyed like `$signed`.
	 * @phan-return array<array-key,_WP_Remote_Response_Array|WP_Error>
	 */
	private static function send_multiple( array $signed ) {
		if ( ! $signed ) {
			return array();
		}

		$fallback = \Jetpack_Options::get_option( 'fallback_no_verify_ssl_certs' );
		if ( false === $fallback ) {
			\Jetpack_Options::update_option( 'fallback_no_verify_ssl_certs', 0 );
		}
		/** This filter is documented in `_wp_remote_request()` above. */
		$force_verify = apply_filters( 'jetpack_client_verify_ssl_certs', false );

		$responses = array();
		$queued    = array();
		foreach ( $signed as $key => $request ) {
			$args = $request['request'];
			if ( ! $force_verify && (int) $fallback ) {
				$args['sslverify'] = false;
			}

			// A filter that throws fails its own request, as it would that request sent alone.
			try {
				$prepared = self::prepare_http_request( $request['url'], $args );
			} catch ( \Exception $e ) {
				$prepared = array( 'response' => new WP_Error( 'http_request_failed', $e->getMessage() ) );
			}
			if ( array_key_exists( 'response', $prepared ) ) {
				$responses[ $key ] = $prepared['response'];
			} elseif ( ! empty( $prepared['serial'] ) ) {
				// Arguments the parallel path cannot honour; the filters run again on this rare path.
				$responses[ $key ] = self::_wp_remote_request( $request['url'], $args );
			} else {
				$queued[ $key ] = $prepared;
			}
		}

		if ( $queued ) {
			mbstring_binary_safe_encoding();
			try {
				$results = \WpOrg\Requests\Requests::request_multiple(
					array_map(
						static function ( $prepared ) {
							return $prepared['request'];
						},
						$queued
					)
				);
			} catch ( \WpOrg\Requests\Exception $e ) {
				// As `WP_Http::request()` does; here every request in the call fails with it.
				$results = array_fill_keys( array_keys( $queued ), $e );
			} finally {
				reset_mbstring_encoding();
			}

			foreach ( $queued as $key => $prepared ) {
				$result = $results[ $key ] ?? null;
				if ( $result instanceof \WpOrg\Requests\Response ) {
					$http_response             = new \WP_HTTP_Requests_Response( $result );
					$response                  = $http_response->to_array();
					$response['http_response'] = $http_response;
				} else {
					$response = new WP_Error( 'http_request_failed', $result instanceof \Exception ? $result->getMessage() : '' );
				}

				// As with the filters before sending, a hook that throws fails only its own request.
				try {
					/** This action is documented in wp-includes/class-wp-http.php */
					do_action( 'http_api_debug', $response, 'response', 'WpOrg\Requests\Requests', $prepared['parsed_args'], $prepared['url'] );
					if ( ! is_wp_error( $response ) ) {
						/** This filter is documented in wp-includes/class-wp-http.php */
						$response = apply_filters( 'http_response', $response, $prepared['parsed_args'], $prepared['url'] );
					}

					self::set_time_diff( $response );
				} catch ( \Exception $e ) {
					$response = new WP_Error( 'http_request_failed', $e->getMessage() );
				}
				$responses[ $key ] = $response;
			}
		}

		return array_replace( array_intersect_key( $signed, $responses ), $responses );
	}

	/**
	 * Run a GET through `WP_Http::request()`'s preparation: its defaults and filters, the URL and
	 * external-request checks, SSL and proxy settings. Mirrors WordPress 7.1 and Requests 2.0.17; diff against them on upgrade.
	 *
	 * @param string $url  The signed request URL.
	 * @param array  $args The signed request arguments.
	 * @return array Either `response` (a short-circuited response or error), or the Requests `request` to send
	 *               with the `url` and `parsed_args` the WordPress HTTP hooks receive.
	 */
	private static function prepare_http_request( $url, array $args ) {
		$defaults = array(
			'method'              => 'GET',
			/** This filter is documented in wp-includes/class-wp-http.php */
			'timeout'             => apply_filters( 'http_request_timeout', 5, $url ),
			/** This filter is documented in wp-includes/class-wp-http.php */
			'redirection'         => apply_filters( 'http_request_redirection_count', 5, $url ),
			/** This filter is documented in wp-includes/class-wp-http.php */
			'httpversion'         => apply_filters( 'http_request_version', '1.0', $url ),
			/** This filter is documented in wp-includes/class-wp-http.php */
			'user-agent'          => apply_filters( 'http_headers_useragent', 'WordPress/' . get_bloginfo( 'version' ) . '; ' . get_bloginfo( 'url' ), $url ),
			/** This filter is documented in wp-includes/class-wp-http.php */
			'reject_unsafe_urls'  => apply_filters( 'http_request_reject_unsafe_urls', false, $url ),
			'blocking'            => true,
			'headers'             => array(),
			'cookies'             => array(),
			'compress'            => false,
			'decompress'          => true,
			'stream'              => false,
			'filename'            => null,
			'sslverify'           => true,
			'sslcertificates'     => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
			'limit_response_size' => null,
		);

		$parsed_args = wp_parse_args( $args, $defaults );
		/** This filter is documented in wp-includes/class-wp-http.php */
		$parsed_args = apply_filters( 'http_request_args', $parsed_args, $url );
		if ( ! isset( $parsed_args['_redirection'] ) ) {
			$parsed_args['_redirection'] = $parsed_args['redirection'];
		}

		/** This filter is documented in wp-includes/class-wp-http.php */
		$pre = apply_filters( 'pre_http_request', false, $parsed_args, $url );
		if ( false !== $pre ) {
			return array( 'response' => $pre );
		}

		if ( $parsed_args['reject_unsafe_urls'] ) {
			$url = wp_http_validate_url( $url );
		}
		if ( $url ) {
			$url = wp_kses_bad_protocol( $url, array( 'http', 'https', 'ssl' ) );
		}

		$error = null;
		if ( empty( $url ) || ! wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			$error = new WP_Error( 'http_request_failed', __( 'A valid URL was not provided.', 'jetpack-connection' ) );
		} elseif ( _wp_http_get_object()->block_request( $url ) ) {
			/* translators: %s: URL to which the HTTP request was blocked. */
			$error = new WP_Error( 'http_request_not_executed', sprintf( __( 'User has blocked requests through HTTP to the URL: %s.', 'jetpack-connection' ), $url ) );
		}
		if ( $error ) {
			/** This action is documented in wp-includes/class-wp-http.php */
			do_action( 'http_api_debug', $error, 'response', 'WpOrg\Requests\Requests', $parsed_args, $url );
			return array( 'response' => $error );
		}

		if ( $parsed_args['stream'] || ! $parsed_args['blocking'] || ! empty( $parsed_args['cookies'] ) ) {
			return array( 'serial' => true );
		}
		if ( ! is_array( $parsed_args['headers'] ) ) {
			$parsed_args['headers'] = \WP_Http::processHeaders( (string) $parsed_args['headers'] )['headers'];
		}

		$hooks   = new \WP_HTTP_Requests_Hooks( $url, $parsed_args );
		$options = array(
			'timeout'   => $parsed_args['timeout'],
			'useragent' => $parsed_args['user-agent'],
			'blocking'  => true,
			'hooks'     => $hooks,
		);
		if ( empty( $parsed_args['redirection'] ) ) {
			$options['follow_redirects'] = false;
		} else {
			$options['redirects'] = $parsed_args['redirection'];
			$hooks->register( 'requests.before_redirect', array( \WP_Http::class, 'browser_redirect_compatibility' ) );
			if ( $parsed_args['reject_unsafe_urls'] ) {
				$hooks->register( 'requests.before_redirect', array( \WP_Http::class, 'validate_redirects' ) );
			}
		}
		if ( isset( $parsed_args['limit_response_size'] ) ) {
			$options['max_bytes'] = $parsed_args['limit_response_size'];
		}
		if ( ! $parsed_args['sslverify'] ) {
			$options['verify']     = false;
			$options['verifyname'] = false;
		} else {
			$options['verify'] = $parsed_args['sslcertificates'];
		}
		/** This filter is documented in wp-includes/class-wp-http.php */
		$options['verify'] = apply_filters( 'https_ssl_verify', $options['verify'], $url );

		$proxy = new \WP_HTTP_Proxy();
		if ( $proxy->is_enabled() && $proxy->send_through_proxy( $url ) ) {
			$options['proxy'] = new \WpOrg\Requests\Proxy\Http( $proxy->host() . ':' . $proxy->port() );
			if ( $proxy->use_authentication() ) {
				$options['proxy']->use_authentication = true;
				$options['proxy']->user               = $proxy->username();
				$options['proxy']->pass               = $proxy->password();
			}
		}

		// cURL's multi path skips `curl.before_send`, where Requests applies the proxy and WordPress fires
		// `http_api_curl`, and the SSL options its single path sets; apply both per handle.
		$verify     = $options['verify'];
		$verifyname = $options['verifyname'] ?? true;
		$hooks->register(
			'curl.before_multi_add',
			static function ( &$handle ) use ( $hooks, $verify, $verifyname ) {
				if ( false === $verify ) {
					curl_setopt( $handle, CURLOPT_SSL_VERIFYHOST, 0 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
					curl_setopt( $handle, CURLOPT_SSL_VERIFYPEER, 0 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
				} elseif ( is_string( $verify ) ) {
					curl_setopt( $handle, CURLOPT_CAINFO, $verify ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
				}
				if ( ! $verifyname ) {
					curl_setopt( $handle, CURLOPT_SSL_VERIFYHOST, 0 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
				}
				$hooks->dispatch( 'curl.before_send', array( &$handle ) );
			}
		);

		// Requests' own multi loop spins on `curl_multi_exec()`; wait on the sockets first, leaving the
		// finished transfers for that loop to collect. Only the last request's hooks see this event.
		$hooks->register(
			'curl.before_multi_exec',
			static function ( &$multihandle ) {
				self::wait_for_multi_handle( $multihandle );
			}
		);

		// Fired by `Requests::request()` but not by `request_multiple()`; Server_Sandbox reroutes here.
		$headers = (array) ( $parsed_args['headers'] ?? array() );
		$data    = array();
		$type    = 'GET';
		$hooks->dispatch( 'requests.before_request', array( &$url, &$headers, &$data, &$type, &$options ) );

		return array(
			'url'         => $url,
			'parsed_args' => $parsed_args,
			'request'     => array(
				'url'     => $url,
				'headers' => $headers,
				'data'    => $data,
				'type'    => $type,
				'options' => $options,
			),
		);
	}

	/**
	 * Run a cURL multi handle until its transfers finish, sleeping on the sockets between bursts.
	 *
	 * @param resource|\CurlMultiHandle $multihandle The multi handle.
	 */
	private static function wait_for_multi_handle( $multihandle ) {
		do {
			do {
				$status = curl_multi_exec( $multihandle, $active ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_multi_exec
			} while ( CURLM_CALL_MULTI_PERFORM === $status );

			// `curl_multi_select()` returns -1 on some builds instead of waiting.
			if ( $active && -1 === curl_multi_select( $multihandle, 1.0 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_multi_select
				usleep( 10000 );
			}
		} while ( $active && CURLM_OK === $status );
	}

	/**
	 * Takes an array or similar structure and recursively turns all values into strings. This is used to
	 * make sure that body hashes are made ith the string version, which is what will be seen after a
	 * server pulls up the data in the $_POST array.
	 *
	 * @param mixed $data the data that needs to be stringified.
	 *
	 * @return array|string
	 */
	public static function _stringify_data( $data ) { // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore

		// Booleans are special, lets just makes them and explicit 1/0 instead of the 0 being an empty string.
		if ( is_bool( $data ) ) {
			return $data ? '1' : '0';
		}

		// Cast objects into arrays.
		if ( is_object( $data ) ) {
			$data = (array) $data;
		}

		// Non arrays at this point should be just converted to strings.
		if ( ! is_array( $data ) ) {
			return (string) $data;
		}

		foreach ( $data as &$value ) {
			$value = self::_stringify_data( $value );
		}

		return $data;
	}
}
