<?php
/**
 * The SignatureTest class file.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Provides unit tests for the methods in the Jetpack_Signature class.
 *
 * @covers \Jetpack_Signature
 */
#[CoversClass( \Jetpack_Signature::class )]
class SignatureTest extends TestCase {
	/**
	 * Tests the Jetpack_Signature->join_with_equal_sign() method.
	 *
	 * @dataProvider join_with_equal_sign_data_provider
	 *
	 * @param string       $name Query string key value.
	 * @param string|array $value Associated value for query string key.
	 * @param string|array $expected_output The expected output of $signature->join_with_equal_sign.
	 */
	#[DataProvider( 'join_with_equal_sign_data_provider' )]
	public function test_join_with_equal_sign( $name, $value, $expected_output ) {
		$signature = new \Jetpack_Signature( 'some-secret', 0 );
		$this->assertEquals( $expected_output, $signature->join_with_equal_sign( $name, $value ) );
	}

	/**
	 * Data provider for test_join_with_equal_sign.
	 *
	 * The test data arrays have the format:
	 *    'name'            => The value that the constant will be set to. Null if the constant will not be set.
	 *    'value'           => The name of the constant.
	 *    'expected_output' => The expected output of $signature->join_with_equal_sign.
	 */
	public static function join_with_equal_sign_data_provider() {
		return array(
			'string_value'                   =>
				array(
					'name'            => 'street',
					'value'           => '1600 Pennsylvania Ave',
					'expected_output' => 'street=1600 Pennsylvania Ave',
				),
			'array_value'                    =>
				array(
					'name'            => 'first_names',
					'value'           => array( 'Michael', 'Jim', 'Pam' ),
					'expected_output' => array( 'first_names[0]=Michael', 'first_names[1]=Jim', 'first_names[2]=Pam' ),
				),
			'associative_array_value'        =>
				array(
					'name'            => 'numbers',
					'value'           => array(
						'one' => 1,
						'two' => 2,
					),
					'expected_output' => array( 'numbers[one]=1', 'numbers[two]=2' ),
				),
			'nested_array_value'             =>
				array(
					'name'            => 'numbers',
					'value'           => array( array( 0, 1 ), array( 2, 3 ), array( 4, 5 ) ),
					'expected_output' => array(
						'numbers[0][0]=0',
						'numbers[0][1]=1',
						'numbers[1][0]=2',
						'numbers[1][1]=3',
						'numbers[2][0]=4',
						'numbers[2][1]=5',
					),
				),
			'nested_associative_array_value' =>
				array(
					'name'            => 'people',
					'value'           => array(
						array(
							'last_name'  => 'Scott',
							'first_name' => 'Michael',
							'city'       => 'Boulder',
						),
						array(
							'first_name' => 'Jim',
							'state'      => 'Texas',
							'last_name'  => 'Halpert',
						),
					),
					// Note: Expected output is sorted.
					'expected_output' => array(
						'people[0][city]=Boulder',
						'people[0][first_name]=Michael',
						'people[0][last_name]=Scott',
						'people[1][first_name]=Jim',
						'people[1][last_name]=Halpert',
						'people[1][state]=Texas',
					),
				),
		);
	}

	/**
	 * Tests the Jetpack_Signature->normalized_query_parameters() method.
	 *
	 * @dataProvider normalized_query_parameters_data_provider
	 *
	 * @param string       $query_string Query string key value.
	 * @param string|array $expected_output The expected output of $signature->normalized_query_parameters.
	 */
	#[DataProvider( 'normalized_query_parameters_data_provider' )]
	public function test_normalized_query_parameters( $query_string, $expected_output ) {
		$signature = new \Jetpack_Signature( 'some-secret', 0 );
		$this->assertEquals( $expected_output, $signature->normalized_query_parameters( $query_string ) );
	}

	/**
	 * Data provider for test_join_with_equal_sign.
	 *
	 * The test data arrays have the format:
	 *    'name'            => The value that the constant will be set to. Null if the constant will not be set.
	 *    'value'           => The name of the constant.
	 *    'expected_output' => The expected output of $signature->normalized_query_parameters().
	 */
	public static function normalized_query_parameters_data_provider() {
		return array(
			'signature_omitted' =>
				array(
					'query_string'    => 'size=10&signature=super-secret',
					'expected_output' => array(
						'size=10',
					),
				),
			'query_key_sort'    =>
				array(
					'query_string'    => 'size=10&highlight_fields%5B0%5D=title&highlight_fields%5B1%5D=content&aggregations%5Btaxonomy_1%5D%5Bterms%5D%5Bfield%5D=taxonomy.xposts.slug_slash_name&aggregations%5Btaxonomy_1%5D%5Bterms%5D%5Bsize%5D=5&fields%5B0%5D=date&fields%5B1%5D=permalink.url.raw&query=journey',
					'expected_output' => array(
						'query=journey',
						// Note that size has been sorted below query.
						'size=10',
						array(
							'aggregations[taxonomy_1][terms][field]=taxonomy.xposts.slug_slash_name',
							'aggregations[taxonomy_1][terms][size]=5',
						),
						array(
							'fields[0]=date',
							'fields[1]=permalink.url.raw',
						),
						// Note that highlight_fields has been sorted below aggregations and fields.
						array(
							'highlight_fields[0]=title',
							'highlight_fields[1]=content',
						),
					),
				),
		);
	}

	/**
	 * Test sanitize_host_post method
	 *
	 * @dataProvider sanitize_host_post_data_provider
	 *
	 * @param mixed  $input the input to the method.
	 * @param string $expected the expected output.
	 * @return void
	 */
	#[DataProvider( 'sanitize_host_post_data_provider' )]
	public function test_sanitize_host_post( $input, $expected ) {
		$signature = new \Jetpack_Signature( 'some-secret', 0 );
		$this->assertSame( $expected, $signature->sanitize_host_post( $input ) );
	}

	/**
	 * Data provider for test_sanitize_host_post
	 *
	 * @return array
	 */
	public static function sanitize_host_post_data_provider() {
		return array(
			array(
				'',
				'',
			),
			array(
				null,
				'',
			),
			array(
				false,
				'',
			),
			array(
				array(),
				'',
			),
			array(
				new stdClass(),
				'',
			),
			array(
				'string',
				'',
			),
			array(
				13,
				'13',
			),
			array(
				'13',
				'13',
			),
			array(
				'65536',
				'',
			),
		);
	}

	/**
	 * Tests the get_current_request_port method.
	 *
	 * Also used by @see self::test_request_port_constants
	 *
	 * @param mixed   $http_x_forwarded_port value of $_SERVER[ 'HTTP_X_FORWARDED_PORT' ].
	 * @param mixed   $server_port value of $_SERVER[ 'SERVER_PORT' ]. Null will unset the value.
	 * @param string  $expeceted The expected output. Null will unset the value.
	 * @param boolean $ssl Whether to consider current request using SSL or not.
	 *
	 * @dataProvider get_request_port_data_provider
	 */
	#[DataProvider( 'get_request_port_data_provider' )]
	public function test_get_request_port( $http_x_forwarded_port, $server_port, $expeceted, $ssl = false ) {

		$original_server = $_SERVER;

		$_SERVER['HTTP_X_FORWARDED_PORT'] = $http_x_forwarded_port;
		$_SERVER['SERVER_PORT']           = $server_port;

		if ( $ssl ) {
			$_SERVER['HTTPS'] = 'on'; // is_ssl will return true.
		}

		if ( $_SERVER['HTTP_X_FORWARDED_PORT'] === null ) {
			unset( $_SERVER['HTTP_X_FORWARDED_PORT'] );
		}

		if ( $_SERVER['SERVER_PORT'] === null ) {
			unset( $_SERVER['SERVER_PORT'] );
		}

		$signature = new \Jetpack_Signature( 'some-secret', 0 );
		$port      = $signature->get_current_request_port();

		$_SERVER = $original_server;

		$this->assertSame( $expeceted, $port );
	}

	/**
	 * Data provider for test_get_request_port
	 *
	 * @return array
	 */
	public static function get_request_port_data_provider() {
		return array(
			array(
				'',
				80,
				'',
			),
			array(
				'',
				'80',
				'',
			),
			array(
				'',
				null,
				'',
			),
			array(
				null,
				null,
				'',
			),
			array(
				'',
				81,
				'81',
			),
			array(
				'',
				'81',
				'81',
			),
			array(
				82,
				'81',
				'82',
			),
			array(
				'82',
				'81',
				'82',
			),
			array(
				82,
				'',
				'82',
			),

			// SSL.
			array(
				'',
				443,
				'',
				true,
			),
			array(
				'',
				'443',
				'',
				true,
			),
			array(
				null,
				'443',
				'',
				true,
			),
			array(
				null,
				null,
				'',
				true,
			),
			array(
				'',
				444,
				'444',
				true,
			),
			array(
				'',
				'444',
				'444',
				true,
			),
			array(
				445,
				'444',
				'445',
				true,
			),
			array(
				'445',
				'444',
				'445',
				true,
			),
			array(
				445,
				'',
				'445',
				true,
			),

			// Invalid values.
			array(
				'',
				'string',
				'',
			),
		);
	}

	/**
	 * Signs a request the way the remote signer does, then verifies it as the incoming request.
	 *
	 * @param string      $signed_url   URL the remote signer signed, without auth parameters.
	 * @param string|null $request_uri  REQUEST_URI received, auth parameters included. Null derives it from $signed_url.
	 * @param array       $server       Extra $_SERVER values.
	 * @param array       $get          $_GET values that differ from the parsed URI.
	 * @param array       $override     Extra sign_current_request() overrides.
	 * @param bool        $slashed      Whether wp_magic_quotes() has run.
	 * @return array{0: string|\WP_Error, 1: string|\WP_Error|null} Expected and computed signatures.
	 */
	private function sign_and_verify( $signed_url, $request_uri = null, $server = array(), $get = array(), $override = array(), $slashed = false ) {
		global $wp_actions;
		$signature = new \Jetpack_Signature( 'blogkey.blogsecret', 0 );
		$auth      = array(
			'token'     => 'blogkey:1:0',
			'timestamp' => (string) time(),
			'nonce'     => 'testnonce1',
		);

		$signed_url = add_query_arg( urlencode_deep( $auth ), $signed_url );
		$expected   = $signature->sign_request( $auth['token'], (int) $auth['timestamp'], $auth['nonce'], '', 'GET', $signed_url, null, false );

		if ( null === $request_uri ) {
			$parsed      = wp_parse_url( $signed_url );
			$request_uri = $parsed['path'] . '?' . $parsed['query'];
		}

		$original_server  = $_SERVER;
		$original_get     = $_GET;
		$original_actions = $wp_actions;

		// PHP builds $_GET from QUERY_STRING with the same parser as parse_str().
		$query = (string) wp_parse_url( $request_uri, PHP_URL_QUERY );

		unset( $_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PORT'] );
		$_SERVER = array_merge(
			$_SERVER,
			array(
				'REQUEST_METHOD' => 'GET',
				'HTTP_HOST'      => 'example.org',
				'SERVER_PORT'    => '80',
				'REQUEST_URI'    => $request_uri,
				'QUERY_STRING'   => $query,
			),
			$server
		);

		parse_str( $query, $_GET );
		$_GET = array_merge( $_GET, $get );

		unset( $wp_actions['sanitize_comment_cookies'] );
		if ( $slashed ) {
			$_SERVER                                = add_magic_quotes( $_SERVER );
			$_GET                                   = add_magic_quotes( $_GET );
			$wp_actions['sanitize_comment_cookies'] = 1;
		}

		$actual = null;
		try {
			$actual = $signature->sign_current_request( array( 'body' => null ) + $override );
		} finally {
			$_SERVER    = $original_server;
			$_GET       = $original_get;
			$wp_actions = $original_actions; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		return array( $expected, $actual );
	}

	/**
	 * Requests signed for the URL they arrive at still verify.
	 *
	 * @dataProvider legitimate_signed_request_data_provider
	 *
	 * @param string $signed_url URL the remote signer signed.
	 * @param array  $server     Extra $_SERVER values.
	 */
	#[DataProvider( 'legitimate_signed_request_data_provider' )]
	public function test_sign_current_request_accepts_legitimate_requests( $signed_url, $server ) {
		list( $expected, $actual ) = $this->sign_and_verify( $signed_url, null, $server );

		$this->assertIsString( $actual );
		$this->assertSame( $expected, $actual );
	}

	/**
	 * Data provider for test_sign_current_request_accepts_legitimate_requests.
	 *
	 * @return array
	 */
	public static function legitimate_signed_request_data_provider() {
		return array(
			'xml-rpc'                 => array( 'http://example.org/xmlrpc.php?for=jetpack', array() ),
			'rest route'              => array( 'http://example.org/?rest_route=%2Fjetpack%2Fv4%2Fsync%2Fstatus&_for=jetpack', array() ),
			'https behind proxy'      => array(
				'https://example.org/?for=jetpack&jetpack=comms',
				array(
					'HTTPS'       => 'on',
					'SERVER_PORT' => '80',
				),
			),
			'custom port'             => array( 'http://example.org:8080/xmlrpc.php?for=jetpack', array( 'SERVER_PORT' => '8080' ) ),
			'forwarded custom port'   => array(
				'https://example.org:8443/xmlrpc.php?for=jetpack',
				array(
					'HTTPS'                 => 'on',
					'SERVER_PORT'           => '80',
					'HTTP_X_FORWARDED_PORT' => '8443',
				),
			),
			'unencoded array keys'    => array( 'http://example.org/?rest_route=%2Fwpcom%2Fv2%2Fposts&ids[0]=1&ids[1]=2&_for=jetpack', array() ),
			'subdirectory and spaces' => array( 'http://example.org/blog/?rest_route=%2Fwp%2Fv2%2Fposts&search=hello%20world&_for=jetpack', array() ),
			'repeated other name'     => array( 'http://example.org/?rest_route=%2Fwp%2Fv2%2Fposts&foo=1&foo=2', array() ),
			'empty pair'              => array( 'http://example.org/?rest_route=%2Fwp%2Fv2%2Fposts&&foo=1', array() ),
			'no other query'          => array( 'http://example.org/xmlrpc.php', array() ),
			'ipv6 host'               => array( 'http://[::1]/xmlrpc.php?for=jetpack', array( 'HTTP_HOST' => '[::1]' ) ),
			'no query string set'     => array( 'http://example.org/xmlrpc.php?for=jetpack', array( 'QUERY_STRING' => null ) ),
		);
	}

	/**
	 * Requests whose Host header, URI or signature parameters could hash a different request than PHP parsed are rejected.
	 *
	 * @dataProvider ambiguous_request_data_provider
	 *
	 * @param string $extra   Query string appended to the received request URI.
	 * @param array  $server  Extra $_SERVER values.
	 * @param string $message Expected error message.
	 */
	#[DataProvider( 'ambiguous_request_data_provider' )]
	public function test_sign_current_request_rejects_ambiguous_requests( $extra, $server, $message ) {
		$auth_query = 'token=blogkey%3A1%3A0&timestamp=' . time() . '&nonce=testnonce1';

		list( , $actual ) = $this->sign_and_verify( 'http://example.org/?rest_route=%2Fjetpack%2Fv4%2Fsync%2Fstatus', '/?rest_route=%2Fjetpack%2Fv4%2Fsync%2Fstatus&' . $auth_query . $extra, $server );

		$this->assertInstanceOf( \WP_Error::class, $actual );
		$this->assertSame( 'invalid_signature', $actual->get_error_code() );
		$this->assertSame( $message, $actual->get_error_message() );
	}

	/**
	 * Data provider for test_sign_current_request_rejects_ambiguous_requests.
	 *
	 * @return array
	 */
	public static function ambiguous_request_data_provider() {
		$uri  = 'The request URI is malformed.';
		$host = 'The request host is malformed.';
		return array(
			'name with a newline'      => array( '&to%0Aken=x', array(), $uri ),
			'fragment'                 => array( '#&token=x', array(), $uri ),
			'backslash in name'        => array( '&f\\or=jetpack', array(), $uri ),
			'double quote'             => array( '&foo="', array(), $uri ),
			'scheme-relative segment'  => array( '&foo=a;//b', array(), $uri ),
			'repeated token'           => array( '&token=blogkey%3A1%3A0', array(), 'The "token" parameter is ambiguous.' ),
			'repeated signature'       => array( '&signature=a&signature=b', array(), 'The "signature" parameter is ambiguous.' ),
			'leading space in name'    => array( '&%20nonce=x', array(), 'The "nonce" parameter is ambiguous.' ),
			'array-valued timestamp'   => array( '&timestamp[]=1', array(), 'The "timestamp" parameter is ambiguous.' ),
			'fragment in host'         => array( '', array( 'HTTP_HOST' => 'example.org#' ), $host ),
			'user info in host'        => array( '', array( 'HTTP_HOST' => 'user@example.org' ), $host ),
			'trailing newline in host' => array( '', array( 'HTTP_HOST' => "example.org\n" ), $host ),
			'missing host'             => array( '', array( 'HTTP_HOST' => '' ), $host ),
			'other query string'       => array( '', array( 'QUERY_STRING' => 'rest_route=%2Fother' ), 'The request URL does not match the query string.' ),
		);
	}

	/**
	 * A signature parameter in `$_GET` that differs from the one in the URI is rejected.
	 */
	public function test_sign_current_request_rejects_get_values_that_differ_from_the_uri() {
		list( , $actual ) = $this->sign_and_verify( 'http://example.org/xmlrpc.php?for=jetpack', null, array(), array( 'nonce' => 'othernonce' ) );

		$this->assertInstanceOf( \WP_Error::class, $actual );
		$this->assertSame( 'The "nonce" parameter does not match the request URL.', $actual->get_error_message() );
	}

	/**
	 * A raw space in the URI is hashed as `%20`, as esc_url_raw() encoded it.
	 */
	public function test_sign_current_request_hashes_raw_space_as_encoded() {
		list( $expected, $actual ) = $this->sign_and_verify(
			'http://example.org/blog/?search=hello%20world',
			'/blog/?search=hello world&token=blogkey%3A1%3A0&timestamp=' . time() . '&nonce=testnonce1'
		);

		$this->assertSame( $expected, $actual );
	}

	/**
	 * A request verifies to a signature computed independently of Jetpack_Signature.
	 */
	public function test_sign_current_request_matches_known_signature() {
		$original_server = $_SERVER;
		$original_get    = $_GET;

		$query   = 'for=jetpack&token=blogkey%3A1%3A0&timestamp=1700000000&nonce=testnonce1';
		$_SERVER = array_merge(
			$_SERVER,
			array(
				'REQUEST_METHOD' => 'GET',
				'HTTP_HOST'      => 'example.org',
				'SERVER_PORT'    => '80',
				'REQUEST_URI'    => '/xmlrpc.php?' . $query,
				'QUERY_STRING'   => $query,
			)
		);
		unset( $_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PORT'] );
		parse_str( $query, $_GET );

		$actual = null;
		try {
			$actual = ( new \Jetpack_Signature( 'blogkey.blogsecret', 1700000000 - time() ) )->sign_current_request( array( 'body' => null ) );
		} finally {
			$_SERVER = $original_server;
			$_GET    = $original_get;
		}

		// HMAC-SHA1 of the newline-joined pieces, computed outside this package.
		$this->assertSame( 'QONTj30uTPYnuLftkHeGIYF5snc=', $actual );
	}

	/**
	 * A query string with the `q=$uri&` prefix some nginx configurations add still verifies.
	 */
	public function test_sign_current_request_accepts_nginx_q_prefix() {
		$request_uri = '/xmlrpc.php?for=jetpack&token=blogkey%3A1%3A0&timestamp=' . time() . '&nonce=testnonce1';

		list( $expected, $actual ) = $this->sign_and_verify(
			'http://example.org/xmlrpc.php?for=jetpack',
			$request_uri,
			array( 'QUERY_STRING' => 'q=/xmlrpc.php&' . explode( '?', $request_uri, 2 )[1] )
		);

		$this->assertSame( $expected, $actual );
	}

	/**
	 * A signature parameter passed as an override isn't compared with `$_GET`.
	 */
	public function test_sign_current_request_skips_overridden_parameters() {
		list( $expected, $actual ) = $this->sign_and_verify( 'http://example.org/xmlrpc.php?for=jetpack', null, array(), array( 'nonce' => 'othernonce' ), array( 'nonce' => 'testnonce1' ) );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * A raw apostrophe verifies whether or not wp_magic_quotes() has slashed the request.
	 *
	 * @dataProvider provide_magic_quotes_states
	 *
	 * @param bool $slashed Whether wp_magic_quotes() has run.
	 */
	#[DataProvider( 'provide_magic_quotes_states' )]
	public function test_sign_current_request_accepts_apostrophe_before_and_after_magic_quotes( $slashed ) {
		$request_uri = "/?search=O'Brien&token=blogkey%3A1%3A0&timestamp=" . time() . '&nonce=testnonce1';

		list( $expected, $actual ) = $this->sign_and_verify( 'http://example.org/?search=O%27Brien', $request_uri, array(), array(), array(), $slashed );

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Data provider for test_sign_current_request_accepts_apostrophe_before_and_after_magic_quotes.
	 *
	 * @return array
	 */
	public static function provide_magic_quotes_states() {
		return array(
			'before' => array( false ),
			'after'  => array( true ),
		);
	}

	/**
	 * The hashed URL must keep the request URI's path and query, without a fragment.
	 *
	 * @dataProvider provide_mismatched_hashed_urls
	 *
	 * @param string $url URL to be hashed.
	 */
	#[DataProvider( 'provide_mismatched_hashed_urls' )]
	public function test_validate_hashed_url_rejects_mismatches( $url ) {
		$validate = \Closure::bind(
			function ( $url ) {
				// @phan-suppress-next-line PhanUndeclaredMethod -- Bound to Jetpack_Signature, where the private method exists.
				return $this->validate_hashed_url( $url, '/xmlrpc.php?for=jetpack', null, array() );
			},
			new \Jetpack_Signature( 'blogkey.blogsecret', 0 ),
			\Jetpack_Signature::class
		);

		$this->assertSame( 'The request URL does not match the request URI.', $validate( $url )->get_error_message() );
	}

	/**
	 * Data provider for test_validate_hashed_url_rejects_mismatches.
	 *
	 * @return array
	 */
	public static function provide_mismatched_hashed_urls() {
		return array(
			'fragment'    => array( 'http://example.org:/xmlrpc.php?for=jetpack#x' ),
			'other path'  => array( 'http://example.org:/other.php?for=jetpack' ),
			'other query' => array( 'http://example.org:/xmlrpc.php?for=other' ),
		);
	}

	/**
	 * The allowed request URI characters stay in step with what esc_url_raw() keeps.
	 */
	public function test_request_uri_pattern_matches_esc_url_raw() {
		$pattern = ( new \ReflectionClassConstant( \Jetpack_Signature::class, 'REQUEST_URI_PATTERN' ) )->getValue();
		$base    = 'http://example.org/';

		for ( $byte = 0; $byte < 128; $byte++ ) {
			$char = chr( $byte );
			$kept = esc_url_raw( $base . 'a' . $char ) === $base . 'a' . strtr(
				$char,
				array(
					'[' => '%5B',
					']' => '%5D',
				)
			);
			if ( '#' === $char ) {
				$kept = false;
			} elseif ( ' ' === $char ) {
				$kept = true;
			}

			$this->assertSame( $kept, (bool) preg_match( $pattern, '/a' . $char ), sprintf( 'Byte %d', $byte ) );
		}
	}

	/**
	 * A `clean_url` filter that forces HTTPS doesn't change the URL of an HTTP request.
	 */
	public function test_sign_current_request_ignores_clean_url_filter() {
		$force_https = static function ( $url ) {
			return str_replace( 'http://', 'https://', $url );
		};
		add_filter( 'clean_url', $force_https );

		$expected = null;
		$actual   = null;
		try {
			list( $expected, $actual ) = $this->sign_and_verify( 'http://example.org/?rest_route=%2Fjetpack%2Fv4%2Fsync%2Fstatus&ids[0]=1' );
		} finally {
			remove_filter( 'clean_url', $force_https );
		}

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Runs isolated tests to check the behavior of constants
	 *
	 * Uses @see self::test_get_request_port
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_request_port_constants() {
		define( 'JETPACK_SIGNATURE__HTTP_PORT', 81 ); // http as integer.
		$this->test_get_request_port( 81, '', '' );
		$this->test_get_request_port( '81', '', '' );
		$this->test_get_request_port( 81, '82', '' );
		$this->test_get_request_port( 82, '81', '82' );
		$this->test_get_request_port( '82', '81', '82' );

		define( 'JETPACK_SIGNATURE__HTTPS_PORT', '444' ); // https as string.
		$this->test_get_request_port( 444, '', '', true );
		$this->test_get_request_port( '444', '', '', true );
		$this->test_get_request_port( 444, '445', '', true );
		$this->test_get_request_port( 445, '444', '445', true );
		$this->test_get_request_port( '445', '444', '445', true );
	}
}
