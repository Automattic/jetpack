<?php
/**
 * Tests for the Protect firewall abilities.
 *
 * @package automattic/jetpack-protect
 */

namespace Automattic\Jetpack\Protect;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Protect\Abilities\Firewall_Abilities;
use Automattic\Jetpack\Protect_Status\Plan;
use Automattic\Jetpack\Waf\Waf_Rules_Manager;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_Error;

/**
 * @covers \Automattic\Jetpack\Protect\Abilities\Firewall_Abilities
 */
#[CoversClass( Firewall_Abilities::class )]
class Firewall_Abilities_Test extends BaseTestCase {

	/**
	 * Modules the test site offers.
	 *
	 * @var string[]
	 */
	private $available = array( 'waf', 'protect' );

	/**
	 * The $_SERVER to restore.
	 *
	 * @var array
	 */
	private $server;

	/**
	 * Register the abilities and log in an administrator visiting from a known address.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'Abilities API not available.' );
		}
		$this->server           = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		// A host the firewall doesn't run on, so saving skips the rules rebuild, which needs a registered site.
		Constants::set_constant( 'WPCOM_IS_VIP_ENV', true );
		add_filter( 'jetpack_get_available_standalone_modules', array( $this, 'available_modules' ) );

		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		$wp_current_filter[] = 'wp_abilities_api_categories_init';
		Firewall_Abilities::register_category();
		array_pop( $wp_current_filter );
		Firewall_Abilities::register_abilities();
		array_pop( $wp_current_filter );

		self::login();
	}

	/**
	 * Unregister the abilities and drop what each test stored.
	 */
	public function tear_down() {
		foreach ( array_keys( Firewall_Abilities::get_abilities() ) as $slug ) {
			if ( wp_has_ability( $slug ) ) {
				wp_unregister_ability( $slug );
			}
		}
		if ( wp_has_ability_category( 'jetpack-protect' ) ) {
			wp_unregister_ability_category( 'jetpack-protect' );
		}
		$_SERVER = $this->server;
		remove_all_filters( 'jetpack_get_available_standalone_modules' );
		remove_all_actions( 'wp_abilities_api_categories_init' );
		remove_all_actions( 'wp_abilities_api_init' );
		foreach ( Settings::WAF_OPTIONS as $option ) {
			delete_option( $option );
		}
		delete_option( Waf_Rules_Manager::AUTOMATIC_RULES_LAST_UPDATED_OPTION_NAME );
		delete_option( Current_Plan::SITE_PRODUCTS_OPTION );
		Jetpack_Options::delete_option( 'active_modules' );
		wp_set_current_user( 0 );
		Plan::has_required_plan( true );
		// The connection status is a static memo, and reading the plan caches it as disconnected.
		( new Connection_Manager() )->reset_connection_status();
		Constants::clear_constants();
		parent::tear_down();
	}

	/**
	 * Filter callback: the modules this test site offers.
	 *
	 * @return string[]
	 */
	public function available_modules() {
		return $this->available;
	}

	/**
	 * Log in a new user with a role.
	 *
	 * @param string $role The role.
	 */
	private static function login( $role = 'administrator' ) {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'firewall_' . $role . wp_generate_password( 6, false ),
					'user_pass'  => 'pass',
					'role'       => $role,
				)
			)
		);
	}

	/**
	 * Run an ability through the Abilities API, which checks the input against its schema.
	 *
	 * @param string     $name  The ability's name, after `jetpack-protect/`.
	 * @param array|null $input The input.
	 * @return mixed
	 */
	private static function call_ability( $name, $input = null ) {
		return wp_get_ability( 'jetpack-protect/' . $name )->execute( $input );
	}

	public function test_lists_are_reported_as_stored() {
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME, "198.51.100.1, 198.51.100.0/24;\n bad" );
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_ENABLED_OPTION_NAME, '1' );
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME, implode( ' ', array_map( fn( $i ) => "192.0.2.$i", range( 1, 201 ) ) ) );
		Jetpack_Options::update_option( 'active_modules', array( 'waf' ) );

		$result = self::call_ability( 'get-firewall' );

		$this->assertSame(
			array(
				'available' => true,
				'active'    => true,
			),
			$result['waf_module']
		);
		$this->assertSame(
			array(
				'enabled'   => true,
				'entries'   => 3,
				'addresses' => array( '198.51.100.1', '198.51.100.0/24', 'bad' ),
				'truncated' => false,
			),
			$result['ip_block_list']
		);
		$this->assertFalse( $result['ip_allow_list']['enabled'] );
		$this->assertSame( 201, $result['ip_allow_list']['entries'] );
		$this->assertCount( Firewall_Abilities::MAX_LIST_ENTRIES, $result['ip_allow_list']['addresses'] );
		$this->assertTrue( $result['ip_allow_list']['truncated'] );
		$this->assertFalse( $result['automatic_rules']['available'] );
		$this->assertSame( array( 'last_30_days', 'all_time' ), array_keys( $result['blocked_requests'] ) );
	}

	public function test_entries_are_added_and_removed_without_replacing_the_list() {
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME, '198.51.100.1,198.51.100.2' );
		$input = array(
			'ip_block_list' => array(
				'add'    => array( '198.51.100.3', '198.51.100.1' ),
				'remove' => array( '198.51.100.2' ),
			),
		);

		$first  = self::call_ability( 'update-firewall', $input );
		$second = self::call_ability( 'update-firewall', $input );

		$this->assertSame( array( 'ip_block_list.entries' ), $first['changed'] );
		$this->assertSame( array( '198.51.100.1', '198.51.100.3' ), $first['ip_block_list']['addresses'] );
		$this->assertSame( array(), $second['changed'] );
		$this->assertSame( "198.51.100.1\n198.51.100.3", get_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME ) );
	}

	public function test_added_entries_are_saved_as_the_firewall_matches_them() {
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME, '2001:db8::1' );

		self::call_ability( 'update-firewall', array( 'ip_block_list' => array( 'add' => array( '2001:DB8:0::1', '2001:0db8::2', '0.0.0.0/1', '2000::/4' ) ) ) );

		$this->assertSame( "2001:db8::1\n2001:db8::2\n0.0.0.0/1\n2000::/4", get_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME ) );
	}

	public function test_an_entry_the_firewall_ignores_can_still_be_removed() {
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME, '192.0.2.1 typo' );

		$result = self::call_ability( 'update-firewall', array( 'ip_allow_list' => array( 'remove' => array( 'typo' ) ) ) );

		$this->assertSame( array( '192.0.2.1' ), $result['ip_allow_list']['addresses'] );
	}

	/**
	 * A refused change saves nothing, including the other changes sent with it.
	 *
	 * @dataProvider provide_refused_changes
	 *
	 * @param array  $input  The input.
	 * @param string $code   The error code.
	 * @param int    $status The HTTP status.
	 */
	#[DataProvider( 'provide_refused_changes' )]
	public function test_refused_change_saves_nothing( $input, $code, $status ) {
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME, '198.51.100.1' );

		$result = self::call_ability( 'update-firewall', $input );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
		$this->assertFalse( ( new Modules() )->is_active( 'protect' ) );
		$this->assertSame( '198.51.100.1', get_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME ) );
	}

	/**
	 * Data provider for test_refused_change_saves_nothing.
	 *
	 * @return array
	 */
	public static function provide_refused_changes() {
		$with = static function ( $change ) {
			return array( 'protect_module' => array( 'active' => true ) ) + $change;
		};

		return array(
			'not an IP address'           => array( $with( array( 'ip_block_list' => array( 'add' => array( 'example.com' ) ) ) ), 'jetpack_protect_invalid_ip_entry', 400 ),
			'two addresses in one entry'  => array( $with( array( 'ip_allow_list' => array( 'add' => array( '192.0.2.1 192.0.2.2' ) ) ) ), 'jetpack_protect_invalid_ip_entry', 400 ),
			'added and removed at once'   => array(
				$with(
					array(
						'ip_block_list' => array(
							'add'    => array( '198.51.100.9' ),
							'remove' => array( '198.51.100.9' ),
						),
					)
				),
				'jetpack_protect_conflicting_ip_changes',
				400,
			),
			'every IPv4 address'          => array( $with( array( 'ip_block_list' => array( 'add' => array( '0.0.0.0/0' ) ) ) ), 'jetpack_protect_ip_entry_too_broad', 400 ),
			'every IPv6 address, allowed' => array( $with( array( 'ip_allow_list' => array( 'add' => array( '::-ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff' ) ) ) ), 'jetpack_protect_ip_entry_too_broad', 400 ),
			'every public IPv6 address'   => array( $with( array( 'ip_block_list' => array( 'add' => array( '2000::/3' ) ) ) ), 'jetpack_protect_ip_entry_too_broad', 400 ),
			'a block holding them all'    => array( $with( array( 'ip_block_list' => array( 'add' => array( '::/1' ) ) ) ), 'jetpack_protect_ip_entry_too_broad', 400 ),
			'blocks the caller'           => array( $with( array( 'ip_block_list' => array( 'add' => array( '203.0.113.0/24' ) ) ) ), 'jetpack_protect_self_lockout', 409 ),
			'automatic rules, no Scan'    => array( $with( array( 'automatic_rules' => array( 'enabled' => true ) ) ), 'jetpack_protect_scan_plan_required', 403 ),
			'nothing to change'           => array( array(), 'jetpack_protect_missing_change', 400 ),
			'empty groups change nothing' => array( array( 'ip_block_list' => array() ), 'jetpack_protect_missing_change', 400 ),
		);
	}

	/**
	 * Turning on a block list that already covers the caller is refused only once it would take effect.
	 *
	 * @dataProvider provide_block_list_switches
	 *
	 * @param string[] $active  Active modules.
	 * @param string   $enabled Whether the block list is on.
	 * @param array    $input   The input.
	 * @param bool     $refused Whether it is refused.
	 * @param string   $allowed The allow list, on when not empty.
	 */
	#[DataProvider( 'provide_block_list_switches' )]
	public function test_turning_on_a_block_list_that_covers_the_caller( $active, $enabled, $input, $refused, $allowed = '' ) {
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME, '203.0.113.7' );
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_ENABLED_OPTION_NAME, $enabled );
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME, $allowed );
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_ENABLED_OPTION_NAME, $allowed ? '1' : '' );
		Jetpack_Options::update_option( 'active_modules', $active );

		$result = self::call_ability( 'update-firewall', $input );

		if ( $refused ) {
			$this->assertSame( 'jetpack_protect_self_lockout', $result->get_error_code() );
		} else {
			$this->assertNotInstanceOf( WP_Error::class, $result );
		}
	}

	/**
	 * Data provider for test_turning_on_a_block_list_that_covers_the_caller.
	 *
	 * @return array
	 */
	public static function provide_block_list_switches() {
		$list = array( 'ip_block_list' => array( 'enabled' => true ) );
		$waf  = array( 'waf_module' => array( 'active' => true ) );

		return array(
			'list on, firewall on'         => array( array( 'waf' ), '', $list, true ),
			'firewall on, list on'         => array( array(), '1', $waf, true ),
			'list on, firewall stays off'  => array( array(), '', $list, false ),
			'firewall on, list stays off'  => array( array(), '', $waf, false ),
			'list already on, nothing new' => array( array( 'waf' ), '1', $list, false ),
			'firewall on, caller allowed'  => array( array(), '1', $waf, false, '203.0.113.7' ),
		);
	}

	/**
	 * Changing an allow list that lets a blocked caller through is refused only when it would stop doing so.
	 *
	 * @dataProvider provide_allow_list_changes
	 *
	 * @param array $input   The input.
	 * @param bool  $refused Whether it is refused.
	 */
	#[DataProvider( 'provide_allow_list_changes' )]
	public function test_changing_the_allow_list_that_lets_the_caller_through( $input, $refused ) {
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME, '203.0.113.0/24' );
		update_option( Waf_Rules_Manager::IP_BLOCK_LIST_ENABLED_OPTION_NAME, '1' );
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME, "203.0.113.7\n192.0.2.1" );
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_ENABLED_OPTION_NAME, '1' );
		Jetpack_Options::update_option( 'active_modules', array( 'waf' ) );

		$result = self::call_ability( 'update-firewall', $input );

		if ( $refused ) {
			$this->assertSame( 'jetpack_protect_self_lockout', $result->get_error_code() );
			$this->assertSame( "203.0.113.7\n192.0.2.1", get_option( Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME ) );
			$this->assertTrue( (bool) get_option( Waf_Rules_Manager::IP_ALLOW_LIST_ENABLED_OPTION_NAME ) );
		} else {
			$this->assertNotInstanceOf( WP_Error::class, $result );
		}
	}

	/**
	 * Data provider for test_changing_the_allow_list_that_lets_the_caller_through.
	 *
	 * @return array
	 */
	public static function provide_allow_list_changes() {
		return array(
			'allow list off'                 => array( array( 'ip_allow_list' => array( 'enabled' => false ) ), true ),
			'caller removed'                 => array( array( 'ip_allow_list' => array( 'remove' => array( '203.0.113.7' ) ) ), true ),
			'another entry removed'          => array( array( 'ip_allow_list' => array( 'remove' => array( '192.0.2.1' ) ) ), false ),
			'allow list off, firewall too'   => array(
				array(
					'ip_allow_list' => array( 'enabled' => false ),
					'waf_module'    => array( 'active' => false ),
				),
				false,
			),
			'allow list off, block list too' => array(
				array(
					'ip_allow_list' => array( 'enabled' => false ),
					'ip_block_list' => array( 'enabled' => false ),
				),
				false,
			),
		);
	}

	public function test_only_firewall_settings_are_refused_where_the_firewall_cant_run() {
		$this->available = array( 'protect' );

		$block = self::call_ability( 'update-firewall', array( 'ip_block_list' => array( 'add' => array( '198.51.100.1' ) ) ) );
		$allow = self::call_ability( 'update-firewall', array( 'ip_allow_list' => array( 'add' => array( '192.0.2.1' ) ) ) );

		$this->assertSame( 'jetpack_protect_firewall_unavailable', $block->get_error_code() );
		$this->assertSame( array( 'ip_allow_list.entries' ), $allow['changed'] );
	}

	public function test_switches_read_the_string_false_as_off() {
		Firewall_Abilities::update_firewall(
			array(
				'waf_module'     => array( 'active' => 'true' ),
				'protect_module' => array( 'active' => 'true' ),
				'ip_allow_list'  => array( 'enabled' => 'true' ),
			)
		);
		$off = Firewall_Abilities::update_firewall(
			array(
				'waf_module'     => array( 'active' => 'false' ),
				'protect_module' => array( 'active' => 'false' ),
				'ip_allow_list'  => array( 'enabled' => 'false' ),
			)
		);

		$this->assertSame( array( 'waf_module.active', 'protect_module.active', 'ip_allow_list.enabled' ), $off['changed'] );
		$this->assertSame( array(), Jetpack_Options::get_option( 'active_modules', array() ) );
		$this->assertFalse( (bool) get_option( Waf_Rules_Manager::IP_ALLOW_LIST_ENABLED_OPTION_NAME ) );
	}

	public function test_automatic_rules_turn_on_with_a_scan_plan() {
		update_option( Current_Plan::SITE_PRODUCTS_OPTION, array( array( 'product_slug' => 'jetpack_scan' ) ) );
		Plan::has_required_plan( true );

		$result = self::call_ability( 'update-firewall', array( 'automatic_rules' => array( 'enabled' => true ) ) );

		$this->assertSame( array( 'automatic_rules.enabled' ), $result['changed'] );
		$this->assertTrue( $result['automatic_rules']['enabled'] );
	}

	public function test_automatic_rules_whose_file_is_gone_are_reported_off() {
		update_option( Waf_Rules_Manager::AUTOMATIC_RULES_ENABLED_OPTION_NAME, '1' );
		update_option( Waf_Rules_Manager::AUTOMATIC_RULES_LAST_UPDATED_OPTION_NAME, time() );

		$rules = self::call_ability( 'get-firewall' )['automatic_rules'];

		$this->assertFalse( $rules['available'] );
		$this->assertFalse( $rules['enabled'] );
	}

	public function test_only_administrators_can_use_the_firewall_abilities() {
		self::login( 'editor' );

		$this->assertInstanceOf( WP_Error::class, self::call_ability( 'get-firewall' ) );
		$this->assertInstanceOf( WP_Error::class, self::call_ability( 'update-firewall', array( 'protect_module' => array( 'active' => true ) ) ) );
		$this->assertFalse( ( new Modules() )->is_active( 'protect' ) );
	}

	public function test_the_update_is_destructive_so_owners_can_allow_reads_alone() {
		$annotations = wp_get_ability( 'jetpack-protect/update-firewall' )->get_meta()['annotations'];

		$this->assertTrue( $annotations['destructive'] );
		$this->assertTrue( $annotations['idempotent'] );
	}
}
