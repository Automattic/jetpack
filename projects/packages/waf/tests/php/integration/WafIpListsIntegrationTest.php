<?php
/**
 * IP list integration tests.
 *
 * @package automattic/jetpack-waf
 */

use Automattic\Jetpack\Waf\Waf_Constants;
use Automattic\Jetpack\Waf\Waf_Operators;
use Automattic\Jetpack\Waf\Waf_Rules_Manager;
use Automattic\Jetpack\Waf\Waf_Runner;
use Automattic\Jetpack\Waf\Waf_Runtime;
use Automattic\Jetpack\Waf\Waf_Transforms;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Integration tests for the IP lists in the rules the firewall generates.
 */
final class WafIpListsIntegrationTest extends WorDBless\BaseTestCase {

	/**
	 * The original `$_SERVER`.
	 *
	 * @var array
	 */
	private $server;

	/**
	 * Save the request.
	 */
	protected function set_up() {
		parent::set_up();
		$this->server = $_SERVER;
	}

	/**
	 * Restore the request.
	 */
	protected function tear_down() {
		$_SERVER = $this->server;
		parent::tear_down();
	}

	/**
	 * An IPv4-mapped visitor gets the same result whichever kind of entry the lists hold.
	 *
	 * @dataProvider provideLists
	 *
	 * @param string $allow        The allow list.
	 * @param string $block        The block list.
	 * @param bool   $should_block Whether the visitor is blocked.
	 */
	#[DataProvider( 'provideLists' )]
	public function testTheAllowListComesFirstForMappedAddresses( $allow, $block, $should_block ) {
		$_SERVER['REMOTE_ADDR'] = '::ffff:192.0.2.5';
		Waf_Constants::initialize_constants();
		update_option( Waf_Rules_Manager::AUTOMATIC_RULES_ENABLED_OPTION_NAME, false );
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME, $allow );
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_ENABLED_OPTION_NAME, true );
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME, $block );
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_ENABLED_OPTION_NAME, true );
		Waf_Rules_Manager::generate_ip_rules();
		Waf_Rules_Manager::generate_rules();

		$waf = $this->getMockBuilder( Waf_Runtime::class )
			->setConstructorArgs( array( new Waf_Transforms(), new Waf_Operators() ) )
			->onlyMethods( array( 'block' ) )
			->getMock();
		$waf->expects( $should_block ? $this->once() : $this->never() )->method( 'block' );

		// The generated rules read `$waf`.
		include Waf_Runner::get_waf_file_path( JETPACK_WAF_ENTRYPOINT );
	}

	/**
	 * Data provider for testTheAllowListComesFirstForMappedAddresses.
	 *
	 * @return array
	 */
	public static function provideLists() {
		return array(
			'allowed address in a blocked range' => array( '192.0.2.5', '192.0.2.0-192.0.2.255', false ),
			'allowed CIDR in a blocked range'    => array( '192.0.2.5/32', '192.0.2.0-192.0.2.255', false ),
			'allowed range in a blocked CIDR'    => array( '192.0.2.5-192.0.2.10', '192.0.2.0/24', false ),
			'allowed mapped address in a CIDR'   => array( '::ffff:192.0.2.5', '192.0.2.0/24', false ),
			'only another address is allowed'    => array( '192.0.2.6', '192.0.2.0-192.0.2.255', true ),
			'blocked address'                    => array( '', '192.0.2.5', true ),
			'blocked CIDR'                       => array( '', '192.0.2.0/24', true ),
		);
	}
}
