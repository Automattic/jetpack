<?php
/**
 * Rules validator tests.
 *
 * @package automattic/jetpack-waf
 */

use Automattic\Jetpack\Waf\Waf_Rules_Validator;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Rules validator test suite.
 */
final class WafRulesValidatorTest extends PHPUnit\Framework\TestCase {

	/**
	 * Rules in the shapes the rules compiler emits are accepted.
	 */
	public function testAcceptsCompiledRules() {
		$this->assertTrue( Waf_Rules_Validator::is_valid( file_get_contents( __DIR__ . '/fixtures/automatic-rules-sample.txt' ) ) );
		$this->assertTrue( Waf_Rules_Validator::is_valid( "<?php\n" ) );
	}

	/**
	 * Rules containing anything outside the compiler's shapes are rejected.
	 *
	 * @dataProvider provideRejectedRules
	 *
	 * @param mixed $rules Rules body.
	 */
	#[DataProvider( 'provideRejectedRules' )]
	public function testRejects( $rules ) {
		$this->assertFalse( Waf_Rules_Validator::is_valid( $rules ) );
	}

	/**
	 * Rules bodies that must be rejected.
	 */
	public static function provideRejectedRules() {
		$header = "<?php\n\$rule = (object) array( 'id' => 1, 'reason' => '', 'tags' => array() );\n";
		$catch  = "try { } catch ( \\Throwable \$t ) {\n%s\n}\n";

		return array(
			'not a string'                 => array( array( 'data' ) ),
			'no open tag'                  => array( "\$waf->set_var('a','b');" ),
			'inline html'                  => array( "<?php\n?>\n<b>hi</b>" ),
			'syntax error'                 => array( $header . 'if ( true ) {' ),
			'other function'               => array( $header . "update_option('a','b');" ),
			'string callable'              => array( $header . "'update_option'('a','b');" ),
			'binary string callable'       => array( $header . "b'update_option'('a','b');" ),
			'comment'                      => array( $header . "\$rule = (#[A] function () { update_option('a','b'); })(\n'a');" ),
			'compile error'                => array( $header . 'class A { static const X = 1; }' ),
			'variable call'                => array( $header . "\$rule('a');" ),
			'call on call result'          => array( $header . "htmlentities('a')('b');" ),
			'other waf method'             => array( $header . '$waf->is_ip_in_array(array());' ),
			'dynamic method name'          => array( $header . "\$waf->{'is_ip_in_array'}(array());" ),
			'dynamic property name'        => array( $header . "\$waf->{'request'};" ),
			'redirect'                     => array( $header . "\$waf->redirect(\$rule->id,'https://example.org/');" ),
			'method on other variable'     => array( $header . "\$rule->block('block',1,'x',403);" ),
			'other variable'               => array( $header . "\$_GET['a'];" ),
			'reassign waf'                 => array( $header . '$waf = $rule;' ),
			'object creation'              => array( $header . '$rule = new \\ArrayObject();' ),
			'include'                      => array( $header . "include 'x.php';" ),
			'backticks'                    => array( $header . '`id`;' ),
			'interpolated string'          => array( $header . "\$waf->set_var('a',\"{\$rule->id}\");" ),
			'other catch type'             => array( $header . 'try { } catch ( \\Error $t ) { }' ),
			'error_log with destination'   => array( $header . sprintf( $catch, "error_log( 'Rule ' . \$rule->id . ' failed: ' . \$t, 3, 'x.php' );" ) ),
			'error_log with other message' => array( $header . sprintf( $catch, "error_log( 'x' );" ) ),
		);
	}
}
