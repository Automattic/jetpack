<?php
/**
 * Test WAF runtime target matching
 *
 * @package automattic/jetpack-waf
 */

use Automattic\Jetpack\Waf\Waf_Operators;
use Automattic\Jetpack\Waf\Waf_Request;
use Automattic\Jetpack\Waf\Waf_Runtime;
use Automattic\Jetpack\Waf\Waf_Transforms;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Runtime test suite.
 */
#[AllowMockObjectsWithoutExpectations /* getStubBuilder() (for partial stubs) doesn't exist until PHPUnit 12.5. */]
final class WafRuntimeTargetsTest extends PHPUnit\Framework\TestCase {

	/**
	 * An unknown target is skipped without output.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testUnknownTargetIsSkipped() {
		$runtime = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators() );

		$this->expectOutputString( '' );
		$this->assertSame( array(), $runtime->normalize_targets( array( 'not_a_target' => array() ) ) );
	}

	/**
	 * Test key/value targets  REQUEST_HEADERS, TX, IP, REQUEST_COOKIES, ARGS, ARGS_POST, ARGS_GET, FILES
	 *
	 * @dataProvider provideArrayTargets
	 *
	 * @param callable(WafRuntimeTargetsTest):Waf_Runtime $runtimeFactory             Factory to create a Waf_Runtime instance to use for the test (pre-loaded with items of mocked data).
	 * @param string                                      $target_name                The modsecurity target name being tested, lowercase (examples: 'request_headers', 'tx', 'args', etc).
	 * @param array{0: string, 1: scalar}[]               $expected_names_and_values  Array of key/value tuples, where `key` is the name of one of the three mocked items, and `value` is its value.
	 * @param string                                      $first_name_regex           RegEx pattern that will match only the first item in the list.
	 */
	#[DataProvider( 'provideArrayTargets' )]
	public function testArrayTargets( $runtimeFactory, $target_name, $expected_names_and_values, $first_name_regex ) {
		$runtime = $runtimeFactory( $this );

		$expected_count = count( $expected_names_and_values );
		$expected       = array();
		foreach ( $expected_names_and_values as list( $exp_name, $exp_value ) ) {
			$expected[] = array(
				'name'   => $exp_name,
				'value'  => $exp_value,
				'source' => "$target_name:$exp_name",
			);
		}

		// test getting all values
		$values = $runtime->normalize_targets( array( $target_name => array() ) );
		$this->assertCount( $expected_count, $values, "$target_name 'all' test returned incorrect count" );
		foreach ( $expected as $exp ) {
			$this->assertContains( $exp, $values, "$target_name 'all' test did not contain " . json_encode( $exp, JSON_UNESCAPED_SLASHES ) . ' in ' . json_encode( $values, JSON_UNESCAPED_SLASHES ) );
		}
		// test "only" filter
		$values = $runtime->normalize_targets( array( $target_name => array( 'only' => array( $expected[0]['name'] ) ) ) );
		$this->assertCount( 1, $values, "$target_name 'only' test returned incorrect number of values" );
		$this->assertContains( $expected[0], $values, "$target_name 'only' test did not include value for '{$expected[0]['name']}'" );

		// test "only" filter with regex pattern
		$values = $runtime->normalize_targets( array( $target_name => array( 'only' => array( $first_name_regex ) ) ) );
		$this->assertCount( 1, $values, "$target_name 'only regex' test returned incorrect number of values" );
		$this->assertContains( $expected[0], $values, "$target_name 'only regex' test did not include value for '{$expected[0]['name']}'" );

		// test "except" filter
		$values = $runtime->normalize_targets( array( $target_name => array( 'except' => array( $expected[0]['name'] ) ) ) );
		$this->assertCount( $expected_count - 1, $values, "$target_name 'except' test returned incorrect number of values" );
		foreach ( $expected as $i => $exp ) {
			if ( 0 === $i ) {
				$this->assertNotContains( $exp, $values );
			} else {
				$this->assertContains( $exp, $values );
			}
		}

		// test "except" filter with regex pattern
		$values = $runtime->normalize_targets( array( $target_name => array( 'except' => array( $first_name_regex ) ) ) );
		$this->assertCount( $expected_count - 1, $values, "$target_name 'except regex' test returned incorrect number of values" );
		foreach ( $expected as $i => $exp ) {
			if ( 0 === $i ) {
				$this->assertNotContains( $exp, $values );
			} else {
				$this->assertContains( $exp, $values );
			}
		}

		// test that "except" has higher priority than "only"
		$values = $runtime->normalize_targets(
			array(
				$target_name => array(
					'only'   => array( $expected[0]['name'] ),
					'except' => array( $expected[0]['name'] ),
				),
			)
		);
		$this->assertCount( 0, $values, "$target_name 'only and except' test return more than zero values" );

		// test that "count" works
		$values = $runtime->normalize_targets( array( $target_name => array( 'count' => true ) ) );
		$this->assertCount( 1, $values, "$target_name 'count' test returned more than 1 value" );
		$this->assertContains(
			array(
				'name'   => $target_name,
				'value'  => $expected_count,
				'source' => "&$target_name",
			),
			$values,
			"$target_name 'count' test returned wrong count"
		);
	}

	/**
	 * Test all of the *_NAMES targets for the targets tested by testArrayTargets() above
	 *
	 * @dataProvider provideArrayTargetsNames
	 *
	 * @param callable(WafRuntimeTargetsTest):Waf_Runtime $runtimeFactory      Factory to create a Waf_Runtime instance to use for the test (pre-loaded with items of mocked data).
	 * @param string                                      $target_name        The modsecurity target name being tested, lowercase (examples: 'request_headers_names', 'args_names', etc).
	 * @param string[]                                    $expected_names     Array of names that are expected to be found in the target.
	 * @param string                                      $first_name_regex   RegEx pattern that will match only the first item in the list.
	 */
	#[DataProvider( 'provideArrayTargetsNames' )]
	public function testArrayTargetsNames( $runtimeFactory, $target_name, $expected_names, $first_name_regex ) {
		$runtime = $runtimeFactory( $this );

		$expected_count = count( $expected_names );
		$expected       = array();
		foreach ( $expected_names as $i => $exp_name ) {
			$expected[] = array(
				'name'   => "$i",
				'value'  => $exp_name,
				'source' => "$target_name:$i",
			);
		}

		// test getting all values
		$values = $runtime->normalize_targets( array( $target_name => array() ) );
		$this->assertCount( $expected_count, $values, "$target_name 'all' test returned incorrect count" );
		foreach ( $expected as $exp ) {
			$this->assertContains( $exp, $values );
		}

		// test "only" filter
		$values = $runtime->normalize_targets( array( $target_name => array( 'only' => array( $expected[0]['value'] ) ) ) );
		$this->assertCount( 1, $values );
		$this->assertContains( $expected[0], $values );

		// test "only" filter with regex pattern
		$values = $runtime->normalize_targets( array( $target_name => array( 'only' => array( $first_name_regex ) ) ) );
		$this->assertCount( 1, $values );
		$this->assertContains( $expected[0], $values );

		// test "except" filter
		$values = $runtime->normalize_targets( array( $target_name => array( 'except' => array( $expected[0]['value'] ) ) ) );
		$this->assertCount( $expected_count - 1, $values );
		foreach ( $expected as $i => $exp ) {
			if ( 0 === $i ) {
				$this->assertNotContains( $exp, $values );
			} else {
				$this->assertContains( $exp, $values );
			}
		}

		// test "except" filter with regex pattern
		$values = $runtime->normalize_targets( array( $target_name => array( 'except' => array( $first_name_regex ) ) ) );
		$this->assertCount( $expected_count - 1, $values );
		foreach ( $expected as $i => $exp ) {
			if ( 0 === $i ) {
				$this->assertNotContains( $exp, $values );
			} else {
				$this->assertContains( $exp, $values );
			}
		}

		// test that "except" has higher priority than "only"
		$values = $runtime->normalize_targets(
			array(
				$target_name => array(
					'only'   => array( $expected[0]['value'] ),
					'except' => array( $expected[0]['value'] ),
				),
			)
		);
		$this->assertCount( 0, $values );

		// test that "count" works
		$values = $runtime->normalize_targets( array( $target_name => array( 'count' => true ) ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => $target_name,
				'value'  => $expected_count,
				'source' => "&$target_name",
			),
			$values
		);
	}

	/**
	 * Provide data to test key/value targets suach as ARGS_NAMES, REQUEST_HEADERS_NAMES, etc.
	 */
	public static function provideArrayTargetsNames() {
		// use the same output from provideArrayTargets(), but skip IP and TX
		foreach ( self::provideArrayTargets() as $k => $v ) {
			if ( $k === 'TX' || $k === 'IP' ) {
				continue;
			}

			// Use singular only for matched_var
			$is_singular = ( $k === 'MATCHED_VAR' );
			$key_suffix  = $is_singular ? '_NAME' : '_NAMES';
			$val_suffix  = $is_singular ? '_name' : '_names';

			// change this data item key from ARGS to ARGS_NAMES (or *_NAME for matched_var)
			$names_k = $k . $key_suffix;
			$names_v = $v;

			// change the target name from args to args_names (or *_name for matched_var)
			$names_v[1] .= $val_suffix;

			// change the expected values from a tuple of [name,value] to just an array of `name`
			$expected = array();
			foreach ( $names_v[2] as list( $expected_name ) ) {
				$expected[] = $expected_name;
			}
			$names_v[2] = $expected;
			yield $names_k => $names_v;
		}
	}

	/**
	 * Provide data to test key/value targets such as REQUEST_HEADERS, ARGS, TX, etc.
	 */
	public static function provideArrayTargets() {
		// REQUEST_HEADERS
		$expected       = array(
			array( 'header-a', 'testa' ),
			array( 'header-b', 'testb' ),
			array( 'header-c', 'testc' ),
		);
		$runtimeFactory = function ( $that ) use ( $expected ) {
			$request = $that->mock_request(
				array(
					'headers' => $expected,
				)
			);
			return new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		};
		yield 'REQUEST_HEADERS' => array( $runtimeFactory, 'request_headers', $expected, '/a$/' );

		// TX
		$expected       = array(
			array( 'test_a', 'val_a' ),
			array( 'test_b', 'val_b' ),
			array( 'test_c', 'val_c' ),
		);
		$runtimeFactory = function () use ( $expected ) {
			$runtime = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators() );
			foreach ( $expected as list ( $name, $value ) ) {
				$runtime->set_var( "tx.$name", $value );
			}
			return $runtime;
		};
		yield 'TX' => array( $runtimeFactory, 'tx', $expected, '/_a$/' );

		// IP
		// @phan-suppress-next-line PhanPluginRedundantAssignment -- same value as before but restated for clarity
		$expected       = array(
			array( 'test_a', 'val_a' ),
			array( 'test_b', 'val_b' ),
			array( 'test_c', 'val_c' ),
		);
		$runtimeFactory = function () use ( $expected ) {
			$runtime = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators() );
			foreach ( $expected as list ( $name, $value ) ) {
				$runtime->set_var( "ip.$name", $value );
			}
			return $runtime;
		};
		yield 'IP' => array( $runtimeFactory, 'ip', $expected, '/_a$/' );

		// REQUEST_COOKIES
		$expected       = array(
			array( 'test_a', 'cookie_a' ),
			array( 'test_b', 'cookie_b' ),
			array( 'test_c', 'cookie_c' ),
		);
		$runtimeFactory = function ( $that ) use ( $expected ) {
			$request = $that->mock_request(
				array(
					'cookies' => $expected,
				)
			);
			return new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		};
		yield 'REQUEST_COOKIES' => array( $runtimeFactory, 'request_cookies', $expected, '/_a$/' );

		// ARGS
		$runtimeFactory = function ( $that ) {
			$request = $that->mock_request(
				array(
					'get_vars'  => array(
						array( 'get_var', 'get_val' ),
					),
					'post_vars' => array(
						array( 'post_var', 'post_val' ),
					),
				)
			);
			return new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		};
		$expected       = array(
			array( 'get_var', 'get_val' ),
			array( 'post_var', 'post_val' ),
		);
		yield 'ARGS' => array( $runtimeFactory, 'args', $expected, '/^get_/' );

		// ARGS_GET
		$runtimeFactory = function ( $that ) {
			$request = $that->mock_request(
				array(
					'get_vars' => array(
						array( 'scalar', 'scalar_val' ),
						array( 'array[0]', 'array_val_0' ),
						array( 'array[1]', 'array_val_1' ),
						array( 'assoc[key0]', 'value0' ),
						array( 'assoc[key1][key1a]', 'val1a' ),
					),
				)
			);
			return new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		};
		$expected       = array(
			array( 'scalar', 'scalar_val' ),
			array( 'array[0]', 'array_val_0' ),
			array( 'array[1]', 'array_val_1' ),
			array( 'assoc[key0]', 'value0' ),
			array( 'assoc[key1][key1a]', 'val1a' ),
		);
		yield 'ARGS_GET' => array( $runtimeFactory, 'args_get', $expected, '/^scalar/' );

		// ARGS_POST
		$runtimeFactory = function ( $that ) {
			$request = $that->mock_request(
				array(
					'post_vars' => array(
						array( 'scalar', 'scalar_val' ),
						array( 'array[0]', 'array_val_0' ),
						array( 'array[1]', 'array_val_1' ),
						array( 'assoc[key0]', 'value0' ),
						array( 'assoc[key1][key1a]', 'val1a' ),
					),
				)
			);
			return new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		};
		// @phan-suppress-next-line PhanPluginRedundantAssignment -- same value as before but restated for clarity
		$expected = array(
			array( 'scalar', 'scalar_val' ),
			array( 'array[0]', 'array_val_0' ),
			array( 'array[1]', 'array_val_1' ),
			array( 'assoc[key0]', 'value0' ),
			array( 'assoc[key1][key1a]', 'val1a' ),
		);
		yield 'ARGS_POST' => array( $runtimeFactory, 'args_post', $expected, '/^scalar/' );

		// FILES
		$expected       = array(
			array( 'fileAA', 'file1' ),
			array( 'fileBB', 'file2' ),
			array( 'file[]', 'file3' ),
			array( 'file[]', 'file4' ),
		);
		$runtimeFactory = function ( $that ) use ( $expected ) {
			$mock_files = array_map(
				function ( $item ) {
					return array(
						'name'     => $item[0],
						'filename' => $item[1],
					);
				},
				$expected
			);
			$request    = $that->mock_request(
				array(
					'files' => $mock_files,
				)
			);
			return new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		};
		yield 'FILES' => array( $runtimeFactory, 'files', $expected, '/^file(AA|1)$/' );

		// MATCHED_VARS
		$runtimeFactory = function () {
			$runtime                     = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators() );
			$runtime->matched_vars_names = array(
				'scalar',
				'array[0]',
				'array[1]',
				'assoc[key0]',
				'assoc[key1][key1a]',
			);
			$runtime->matched_var_name   = end( $runtime->matched_vars_names );
			$runtime->matched_vars       = array(
				'scalar_val',
				'array_val_0',
				'array_val_1',
				'value0',
				'val1a',
			);
			$runtime->matched_var        = end( $runtime->matched_vars );
			return $runtime;
		};

		$expected = array(
			array( 'scalar', 'scalar_val' ),
			array( 'array[0]', 'array_val_0' ),
			array( 'array[1]', 'array_val_1' ),
			array( 'assoc[key0]', 'value0' ),
			array( 'assoc[key1][key1a]', 'val1a' ),
		);
		yield 'MATCHED_VARS' => array( $runtimeFactory, 'matched_vars', $expected, '/^scalar/' );

		// MATCHED_VAR
		$expected = array( array( 'assoc[key1][key1a]', 'val1a' ) );
		yield 'MATCHED_VAR' => array( $runtimeFactory, 'matched_var', $expected, '/1a\]?$/' );
	}

	/**
	 * Test using REQUEST_METHOD target
	 */
	public function testNormalizeRequestMethod() {
		$request = $this->mock_request( array( 'method' => 'DELETE' ) );
		$runtime = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		$values  = $runtime->normalize_targets( array( 'request_method' => array() ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => 'request_method',
				'value'  => 'DELETE',
				'source' => 'request_method',
			),
			$values
		);
	}

	/**
	 * Test using REQUEST_PROTOCOL target
	 */
	public function testNormalizeRequestProtocol() {
		$request = $this->mock_request( array( 'protocol' => 'TEST' ) );
		$runtime = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		$values  = $runtime->normalize_targets( array( 'request_protocol' => array() ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => 'request_protocol',
				'value'  => 'TEST',
				'source' => 'request_protocol',
			),
			$values
		);
	}

	/**
	 * Test using REQUEST_URI, REQUEST_URI_RAW, REQUEST_FILENAME, REQUEST_BASENAME, and QUERY_STRING targets
	 */
	public function testNormalizeRequestUri() {
		$request = $this->mock_request( array( 'url' => array( 'https://wordpress.com', '/index.php', '?test=test' ) ) );
		$runtime = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		// test request_uri
		$values = $runtime->normalize_targets( array( 'request_uri' => array() ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => 'request_uri',
				'value'  => '/index.php?test=test',
				'source' => 'request_uri',
			),
			$values
		);
		// test request_uri_raw
		$values = $runtime->normalize_targets( array( 'request_uri_raw' => array() ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => 'request_uri_raw',
				'value'  => 'https://wordpress.com/index.php?test=test',
				'source' => 'request_uri_raw',
			),
			$values
		);
		// test request_filename
		$values = $runtime->normalize_targets( array( 'request_filename' => array() ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => 'request_filename',
				'value'  => '/index.php',
				'source' => 'request_filename',
			),
			$values
		);
		// test request_basename
		$values = $runtime->normalize_targets( array( 'request_basename' => array() ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => 'request_basename',
				'value'  => 'index.php',
				'source' => 'request_basename',
			),
			$values
		);
		// test query_string
		$values = $runtime->normalize_targets( array( 'query_string' => array() ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => 'query_string',
				'value'  => '?test=test',
				'source' => 'query_string',
			),
			$values
		);
	}

	/**
	 * Test using REQUEST_BODY target
	 */
	public function testNormalizeRequestBody() {
		$request = $this->mock_request( array( 'body' => 'test request body' ) );
		$runtime = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		$values  = $runtime->normalize_targets( array( 'request_body' => array() ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => 'request_body',
				'value'  => 'test request body',
				'source' => 'request_body',
			),
			$values
		);
	}

	/**
	 * Test using REQUEST_LINE target
	 */
	public function testNormalizeRequestLine() {
		$request = $this->mock_request(
			array(
				'method'   => 'GET',
				'url'      => array( 'https://wordpress.com', '/index.php', '?test=test' ),
				'protocol' => 'HTTP/1.2',
			)
		);
		$runtime = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators(), $request );
		$values  = $runtime->normalize_targets( array( 'request_line' => array() ) );
		$this->assertCount( 1, $values );
		$this->assertContains(
			array(
				'name'   => 'request_line',
				'value'  => 'GET /index.php?test=test HTTP/1.2',
				'source' => 'request_line',
			),
			$values
		);
	}

	/**
	 * Returned a Waf_Request instance with mocked data.
	 *
	 * @param array $data Key/value assoc. array of mocked data to pre-fill the request with.
	 * @return Waf_Request
	 */
	protected function mock_request( $data ) {
		$method_names = array_map(
			function ( $k ) {
				return "get_$k";
			},
			array_keys( $data )
		);
		$mock         = $this->createPartialMock( Waf_Request::class, $method_names );
		foreach ( $data as $k => $v ) {
			$mock->method( "get_$k" )->willReturn( $v );
		}
		return $mock;
	}
}
