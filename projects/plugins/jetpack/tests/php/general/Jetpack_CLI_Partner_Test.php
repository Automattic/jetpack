<?php
/**
 * Tests for the WP-CLI commands that hosting partners use.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Connection\Tokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the WP-CLI commands that hosting partners use.
 *
 * @covers \Jetpack_CLI
 */
#[CoversClass( Jetpack_CLI::class )]
class Jetpack_CLI_Partner_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Load the command class with the WP-CLI stand-ins.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! class_exists( 'WP_CLI' ) ) {
			require_once dirname( __DIR__ ) . '/lib/wp-cli-stub.php';
		}
		require_once JETPACK__PLUGIN_DIR . 'class.jetpack-cli.php';
		$GLOBALS['wp_cli_stub_output'] = array();
	}

	/**
	 * The commands that take the partner token.
	 */
	public static function provide_partner_commands() {
		$valid   = '{"access_token":"PARTNERTOKEN"}';
		$invalid = '{"access_token":PARTNERTOKEN';
		return array(
			'cancel'                  => array( 'partner_cancel', 'partner-cancel.sh', $valid, 'from_api' ),
			'provision'               => array( 'partner_provision', 'partner-provision.sh', $valid, 'from_api' ),
			'cancel, invalid JSON'    => array( 'partner_cancel', 'partner-cancel.sh', $invalid, 'missing_access_token' ),
			'provision, invalid JSON' => array( 'partner_provision', 'partner-provision.sh', $invalid, 'missing_access_token' ),
		);
	}

	/**
	 * The commands still work, and name the script that replaces them.
	 *
	 * @dataProvider provide_partner_commands
	 * @param string $command    Command method.
	 * @param string $script     Replacement script.
	 * @param string $token_json Token JSON passed to the command.
	 * @param string $error_code Error the command reports.
	 */
	#[DataProvider( 'provide_partner_commands' )]
	public function test_partner_commands_warn_and_keep_working( $command, $script, $token_json, $error_code ) {
		$this->setExpectedDeprecated( "Jetpack_CLI::$command" );
		Jetpack_Options::update_option( 'id', 1234 );
		add_filter(
			'pre_http_request',
			function () {
				return array(
					'response' => array( 'code' => 400 ),
					'body'     => '{"error":"from_api","message":"Answer"}',
				);
			}
		);

		$output = '';
		try {
			( new Jetpack_CLI() )->$command( array( $token_json ), array() );
		} catch ( RuntimeException $e ) {
			$output = $e->getMessage();
		}
		$output .= wp_json_encode( $GLOBALS['wp_cli_stub_output'], JSON_UNESCAPED_SLASHES );

		$this->assertSame( 'warning', $GLOBALS['wp_cli_stub_output'][0][0] ?? null );
		$this->assertStringContainsString( $script, $GLOBALS['wp_cli_stub_output'][0][1] ?? '' );
		$this->assertStringContainsString( $error_code, $output );
		$this->assertStringNotContainsString( 'PARTNERTOKEN', $output );
	}

	/**
	 * Authorizing a user stores the token without printing it.
	 */
	public function test_authorize_user_does_not_print_the_token() {
		$owner_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		( new Tokens() )->update_user_token( $owner_id, "owner.secret.$owner_id", true );
		Jetpack_Options::update_option( 'id', 1234 );
		wp_set_current_user( $user_id );

		( new Jetpack_CLI() )->authorize_user( array(), array( 'token' => 'SITE.TOKEN' ) );

		$this->assertSame( "SITE.TOKEN.$user_id", Jetpack_Options::get_option( 'user_tokens' )[ $user_id ] );
		$this->assertStringNotContainsString( 'SITE.TOKEN', wp_json_encode( $GLOBALS['wp_cli_stub_output'], JSON_UNESCAPED_SLASHES ) );
	}
}
