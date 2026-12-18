<?php
/**
 * Runtime test suite.
 *
 * @package automattic/jetpack-waf
 */

use Automattic\Jetpack\IP\Utils as IP_Utils;
use Automattic\Jetpack\Waf\Waf_Operators;
use Automattic\Jetpack\Waf\Waf_Runtime;
use Automattic\Jetpack\Waf\Waf_Transforms;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Runtime test suite.
 */
final class WafRuntimeTest extends PHPUnit\Framework\TestCase {
	/**
	 * Instance of the Runtime class
	 *
	 * @var Waf_Runtime
	 */
	private $runtime;

	/**
	 * Test setup
	 *
	 * @before
	 */
	#[Before]
	protected function before() {
		$this->runtime = new Waf_Runtime( new Waf_Transforms(), new Waf_Operators() );
	}

	/**
	 * Test removing rule by id
	 */
	public function testRemovingRuleById() {
		$this->runtime->flag_rule_for_removal( 'id', '111' );
		$this->assertTrue( $this->runtime->rule_removed( '111', array() ) );
		$this->assertFalse( $this->runtime->rule_removed( '222', array() ) );
	}

	/**
	 * Test removing rule by tag
	 */
	public function testRemovingRuleByTag() {
		$this->runtime->flag_rule_for_removal( 'tag', 'abc' );
		$this->assertTrue( $this->runtime->rule_removed( '111', array( 'abc' ) ) );
		$this->assertTrue( $this->runtime->rule_removed( '111', array( 'abc', 'def' ) ) );
		$this->assertTrue( $this->runtime->rule_removed( '111', array( '789', 'abc', 'def' ) ) );
		$this->assertFalse( $this->runtime->rule_removed( '111', array() ) );
		$this->assertFalse( $this->runtime->rule_removed( '111', array( 'abcdef' ) ) );
	}

	/**
	 * Test removing target rule by id
	 */
	public function testRemovingTargetByRuleId() {
		$this->runtime->flag_target_for_removal( 'id', '111', 'args' );
		$this->assertEquals(
			array( 'auth_type' => array() ),
			$this->runtime->update_targets(
				array(
					'args'      => array(),
					'auth_type' => array(),
				),
				'111',
				array()
			),
			'Did not remove target'
		);
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array(),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array(),
					'auth_type' => array(),
				),
				'222',
				array()
			),
			'Incorrectly removed target of non-matching rule'
		);
	}

	/**
	 * Test removing targed prop by rule id
	 */
	public function testRemovingTargetPropByRuleId() {
		$this->runtime->flag_target_for_removal( 'id', '111', 'args', 'p' );
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array( 'except' => array( 'p' ) ),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array(),
					'auth_type' => array(),
				),
				'111',
				array()
			),
			'Did not create except list for removed prop'
		);
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array( 'except' => array( 'o', 'p' ) ),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array( 'except' => array( 'o' ) ),
					'auth_type' => array(),
				),
				'111',
				array()
			),
			'Did not add prop to existing except list'
		);
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array(
					'only'   => array( 'z' ),
					'except' => array( 'o', 'p' ),
				),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array(
						'only'   => array( 'z' ),
						'except' => array( 'o' ),
					),
					'auth_type' => array(),
				),
				'111',
				array()
			)
		);
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array(),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array(),
					'auth_type' => array(),
				),
				'222',
				array()
			),
			'Incorrectly updated target of non-matching rule'
		);
	}

	/**
	 * Test removing targed by rule tag
	 */
	public function testRemovingTargetByRuleTag() {
		$this->runtime->flag_target_for_removal( 'tag', 'abc', 'args' );
		$this->assertEquals(
			array( 'auth_type' => array() ),
			$this->runtime->update_targets(
				array(
					'args'      => array(),
					'auth_type' => array(),
				),
				'111',
				array( 'abc' )
			),
			'Did not remove target'
		);
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array(),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array(),
					'auth_type' => array(),
				),
				'222',
				array( 'def' )
			),
			'Incorrectly removed target of non-matching rule'
		);
	}

	/**
	 * Test removing targed prop by rule tag
	 */
	public function testRemovingTargetPropByRuleTag() {
		$this->runtime->flag_target_for_removal( 'tag', 'abc', 'args', 'p' );
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array( 'except' => array( 'p' ) ),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array(),
					'auth_type' => array(),
				),
				'111',
				array( 'abc' )
			),
			'Did not create except list for removed prop'
		);
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array( 'except' => array( 'o', 'p' ) ),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array( 'except' => array( 'o' ) ),
					'auth_type' => array(),
				),
				'222',
				array( 'abc' )
			),
			'Did not add prop to existing except list'
		);
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array(
					'only'   => array( 'z' ),
					'except' => array( 'o', 'p' ),
				),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array(
						'only'   => array( 'z' ),
						'except' => array( 'o' ),
					),
					'auth_type' => array(),
				),
				'333',
				array( 'abc' )
			)
		);
		$this->assertEquals(
			array(
				'auth_type' => array(),
				'args'      => array(),
			),
			$this->runtime->update_targets(
				array(
					'args'      => array(),
					'auth_type' => array(),
				),
				'444',
				array( 'def' )
			),
			'Incorrectly updated target of non-matching rule'
		);
	}

	/**
	 * Test vars
	 */
	public function testVars() {
		$this->assertSame( '', $this->runtime->get_var( 'abc' ) );
		$this->runtime->set_var( 'abc', '123' );
		$this->assertSame( '123', $this->runtime->get_var( 'abc' ) );
		$this->runtime->inc_var( 'abc', 3 );
		$this->assertEquals( 126, $this->runtime->get_var( 'abc' ) );
		$this->runtime->dec_var( 'abc', 10 );
		$this->assertEquals( 116, $this->runtime->get_var( 'abc' ) );
		$this->runtime->inc_var( 'def', 2 );
		$this->assertSame( 2.0, $this->runtime->get_var( 'def' ) );
		$this->runtime->unset_var( 'abc' );
		$this->assertSame( '', $this->runtime->get_var( 'abc' ) );
	}

	/**
	 * Test the sanitize output method catches odd cases
	 */
	public function testSanitizeOutput() {
		$bad_output = 'a=<svg/onload%0c=alert%601%60>';
		$result     = $this->runtime->sanitize_output( $bad_output );

		$this->assertSame( 'a=&lt;svg\/onload\b=alert`1`&gt;', $result );
	}

	/**
	 * Test reset_matched_vars() method
	 */
	public function testResetMatchedVars() {
		$this->runtime->matched_vars       = array( 'var1', 'var2', 'var3' );
		$this->runtime->matched_vars_names = array( 'name1', 'name2', 'name3' );
		$this->runtime->matched_var        = 'value1';
		$this->runtime->matched_var_name   = 'name1';
		$this->runtime->reset_matched_vars();
		$this->assertEmpty( $this->runtime->matched_vars );
		$this->assertEmpty( $this->runtime->matched_vars_names );
		$this->assertEmpty( $this->runtime->matched_var );
		$this->assertEmpty( $this->runtime->matched_var_name );
	}

	/**
	 * Test that reset_matched_vars() invalidates the metadata cache.
	 *
	 * If the cache is not cleared, meta() returns stale matched-variable data
	 * after a reset, potentially allowing a WAF bypass.
	 */
	public function testResetMatchedVarsInvalidatesMetadataCache() {
		// Step 1: Simulate Rule A matching on a benign value.
		$this->runtime->matched_var        = 'safe-string';
		$this->runtime->matched_var_name   = 'ARGS:safe_param';
		$this->runtime->matched_vars       = array( 'safe-string' );
		$this->runtime->matched_vars_names = array( 'ARGS:safe_param' );

		// Populate the metadata cache by reading matched_var values.
		$cached_var        = $this->runtime->meta( 'matched_var' );
		$cached_vars       = $this->runtime->meta( 'matched_vars' );
		$cached_var_name   = $this->runtime->meta( 'matched_var_name' );
		$cached_vars_names = $this->runtime->meta( 'matched_vars_names' );

		// Sanity check: cache has the initial values.
		$this->assertSame( array( 'ARGS:safe_param' => 'safe-string' ), $cached_var );
		$this->assertSame( array( 'ARGS:safe_param' => 'safe-string' ), $cached_vars );
		$this->assertSame( array( 'ARGS:safe_param' ), $cached_var_name );
		$this->assertSame( array( 'ARGS:safe_param' ), $cached_vars_names );

		// Step 2: Reset matched vars (e.g. between rule chains).
		$this->runtime->reset_matched_vars();

		// Step 3: Simulate Rule B matching on a malicious value.
		$this->runtime->matched_var        = '<script>alert(1)</script>';
		$this->runtime->matched_var_name   = 'ARGS:evil_param';
		$this->runtime->matched_vars       = array( '<script>alert(1)</script>' );
		$this->runtime->matched_vars_names = array( 'ARGS:evil_param' );

		// Step 4: meta() must return the NEW values, not the stale cached ones.
		$new_var        = $this->runtime->meta( 'matched_var' );
		$new_vars       = $this->runtime->meta( 'matched_vars' );
		$new_var_name   = $this->runtime->meta( 'matched_var_name' );
		$new_vars_names = $this->runtime->meta( 'matched_vars_names' );

		$this->assertSame(
			array( 'ARGS:evil_param' => '<script>alert(1)</script>' ),
			$new_var,
			'meta("matched_var") returned stale cached data after reset_matched_vars()'
		);
		$this->assertSame(
			array( 'ARGS:evil_param' => '<script>alert(1)</script>' ),
			$new_vars,
			'meta("matched_vars") returned stale cached data after reset_matched_vars()'
		);
		$this->assertSame(
			array( 'ARGS:evil_param' ),
			$new_var_name,
			'meta("matched_var_name") returned stale cached data after reset_matched_vars()'
		);
		$this->assertSame(
			array( 'ARGS:evil_param' ),
			$new_vars_names,
			'meta("matched_vars_names") returned stale cached data after reset_matched_vars()'
		);
	}

	/**
	 * Blocking an IP from the block list must not fatal when WordPress is absent.
	 *
	 * The unit bootstrap leaves ABSPATH undefined, which is what standalone mode looks like.
	 *
	 * Global state must not be preserved: other tests define JETPACK_WAF_MODE in the parent
	 * process, and PHPUnit 9 exports the parent's constants into the child by default.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testBlockOnIpBlockListDoesNotRequireWordPress() {
		$this->assertFalse( defined( 'ABSPATH' ), 'This test is only meaningful without WordPress loaded.' );

		$_SERVER['REMOTE_ADDR'] = '10.0.0.1';

		$log = $this->block_in_silent_mode( '-1', 'ip block list' );

		$this->assertStringContainsString( 'Jetpack WAF Blocked Request', $log, 'The request should still be blocked and logged.' );
	}

	/**
	 * The rule ID is escaped like the reason before it is output.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testBlockEscapesRuleId() {
		$log = $this->block_in_silent_mode( '<b>1</b>', 'reason' );

		$this->assertStringContainsString( '&lt;b&gt;1&lt;\/b&gt;', $log );
		$this->assertStringNotContainsString( '<b>', $log );
	}

	/**
	 * Integer rule IDs keep their type in the shared block log.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testBlockKeepsIntegerRuleIdInBlocklog() {
		define( 'JETPACK_WAF_SHARE_DATA', true );
		$blocklog = sys_get_temp_dir() . '/waf-blocklog.php';
		if ( file_exists( $blocklog ) ) {
			unlink( $blocklog );
		}

		$this->block_in_silent_mode( 100003, 'reason' );
		$contents = (string) file_get_contents( $blocklog );
		unlink( $blocklog );

		$this->assertStringContainsString( '{"rule_id":100003,', $contents );
	}

	/**
	 * Test matching the request IP against single addresses, CIDR ranges and hyphenated ranges.
	 *
	 * @dataProvider provideIpListEntries
	 *
	 * @param bool   $expect Whether the entry should match.
	 * @param string $ip     The request's address.
	 * @param string $entry  The list entry.
	 */
	#[DataProvider( 'provideIpListEntries' )]
	public function testIsIpInArray( $expect, $ip, $entry ) {
		$prior_server           = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = $ip;

		$result = $this->runtime->is_ip_in_array( array( '198.51.100.1', $entry ) );

		$_SERVER = $prior_server;
		$this->assertSame( $expect, $result );
	}

	/**
	 * Test that the IPv4 form of a mapped address is only compared with IPv4 bounds.
	 *
	 * Uses an IP package stand-in, so this must run before the real class is loaded.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testIpv4FormIsOnlyComparedWithIpv4Bounds() {
		$fixture = __DIR__ . '/fixtures/class-ip-utils-byte-order.php';
		$this->assertFalse( class_exists( IP_Utils::class, false ), 'The stand-in must be loaded first.' );
		require_once $fixture;
		$this->assertSame( realpath( $fixture ), realpath( ( new ReflectionClass( IP_Utils::class ) )->getFileName() ) );

		// The stand-in compares bytes only, so the range check in the WAF is what keeps the two apart.
		$this->assertTrue( IP_Utils::ip_address_is_in_range( '192.0.2.5', 'c000:204::', 'c000:206::' ) );
		$_SERVER['REMOTE_ADDR'] = '::ffff:192.0.2.5';
		$this->assertFalse( $this->runtime->is_ip_in_array( array( 'c000:204::-c000:206::' ) ) );
	}

	/**
	 * Test that only a string can be found in a list.
	 */
	public function testIsIpInListOnlyMatchesStrings() {
		$list = array( '192.0.2.0/24', '192.0.2.1-192.0.2.9', '192.0.2.5' );
		$this->assertTrue( Waf_Runtime::is_ip_in_list( '192.0.2.5', $list ) );
		$this->assertFalse( Waf_Runtime::is_ip_in_list( null, $list ) );
		$this->assertFalse( Waf_Runtime::is_ip_in_list( array( '192.0.2.5' ), $list ) );
	}

	/**
	 * Data provider for testIsIpInArray.
	 *
	 * @return array
	 */
	public static function provideIpListEntries() {
		return array(
			'mapped, IPv4 address'                      => array( true, '::ffff:192.0.2.5', '192.0.2.5' ),
			'mapped, another IPv4 address'              => array( false, '::ffff:192.0.2.5', '192.0.2.6' ),
			'mapped, same mapped address'               => array( true, '::ffff:192.0.2.5', '::ffff:192.0.2.5' ),
			'mapped, mapped address spelled in hex'     => array( true, '::ffff:192.0.2.5', '::FFFF:c000:0205' ),
			'mapped in hex, IPv4 address'               => array( true, '::ffff:c000:205', '192.0.2.5' ),
			'mapped in uppercase, IPv4 address'         => array( true, '::FFFF:192.0.2.5', '192.0.2.5' ),
			'mapped and uncompressed, IPv4 address'     => array( true, '0:0:0:0:0:ffff:c000:205', '192.0.2.5' ),
			'mapped, IPv4 CIDR'                         => array( true, '::ffff:192.0.2.5', '192.0.2.0/24' ),
			'mapped in hex, IPv4 CIDR'                  => array( true, '::ffff:c000:205', '192.0.2.0/24' ),
			'mapped, another IPv4 CIDR'                 => array( false, '::ffff:192.0.2.5', '198.51.100.0/24' ),
			'mapped, mapped CIDR'                       => array( true, '::ffff:192.0.2.5', '::ffff:192.0.2.0/120' ),
			'mapped, IPv6 CIDR that includes it'        => array( true, '::ffff:192.0.2.5', '::/0' ),
			'mapped, IPv4 range'                        => array( true, '::ffff:192.0.2.5', '192.0.2.1-192.0.2.10' ),
			'mapped, mapped range'                      => array( true, '::ffff:192.0.2.5', '::ffff:192.0.2.1-::ffff:192.0.2.10' ),
			'mapped, IPv6 range'                        => array( false, '::ffff:192.0.2.5', '::-ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff' ),
			'mapped, IPv6 range around its IPv4 bytes'  => array( false, '::ffff:192.0.2.5', 'c000:204::-c000:206::' ),

			'just below the mapped block, IPv4 address' => array( false, '::fffe:c000:205', '192.0.2.5' ),
			'just below the mapped block, IPv4 CIDR'    => array( false, '::fffe:c000:205', '192.0.2.0/24' ),
			'just above the mapped block, IPv4 CIDR'    => array( false, '::1:0:c000:205', '0.0.0.0/0' ),
			'6to4, IPv4 address'                        => array( false, '2002:c000:205::', '192.0.2.5' ),
			'NAT64, IPv4 CIDR'                          => array( false, '64:ff9b::192.0.2.5', '192.0.2.0/24' ),
			'IPv4-compatible, IPv4 address'             => array( false, '::192.0.2.5', '192.0.2.5' ),

			'IPv4, same address'                        => array( true, '192.0.2.5', '192.0.2.5' ),
			'IPv4, CIDR'                                => array( true, '192.0.2.5', '192.0.2.0/24' ),
			'IPv4, mapped address'                      => array( false, '192.0.2.5', '::ffff:192.0.2.5' ),
			'IPv4, mapped CIDR'                         => array( false, '192.0.2.5', '::ffff:192.0.2.0/120' ),
			'IPv6, same address'                        => array( true, '2001:db8::5', '2001:db8::5' ),
			'IPv6, same address spelled differently'    => array( false, '2001:db8::5', '2001:DB8:0::5' ),
			'IPv6, CIDR'                                => array( true, '2001:db8::5', '2001:db8::/32' ),
		);
	}

	/**
	 * Block in silent mode and return what was written to the error log.
	 *
	 * @param int|string $rule_id Rule ID.
	 * @param string     $reason  Reason.
	 *
	 * @return string
	 */
	private function block_in_silent_mode( $rule_id, $reason ) {
		$tmp_dir   = sys_get_temp_dir();
		$log_file  = tempnam( $tmp_dir, 'waf-block-log-' );
		$prior_log = ini_get( 'error_log' );

		define( 'JETPACK_WAF_DIR', $tmp_dir );
		define( 'JETPACK_WAF_WPCONFIG', $tmp_dir . '/wp-config-does-not-exist.php' );
		define( 'JETPACK_WAF_MODE', 'silent' );

		ini_set( 'error_log', $log_file ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Captures the block log so it does not pollute the test output.

		try {
			$this->runtime->block( 'block', $rule_id, $reason );
			return (string) file_get_contents( $log_file );
		} finally {
			ini_set( 'error_log', $prior_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the value captured above.
			unlink( $log_file );
		}
	}
}
