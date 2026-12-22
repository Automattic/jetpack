<?php
/**
 * Tests for the Protect dashboard's threat formatter.
 *
 * @package automattic/jetpack-protect
 */

namespace Automattic\Jetpack\Protect;

use Automattic\Jetpack\Protect_Models\Status_Model;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Protect\Dashboard_Threats
 */
#[CoversClass( Dashboard_Threats::class )]
class Dashboard_Threats_Test extends BaseTestCase {
	use Plugin_Cache;

	/**
	 * Start each test with no plugins installed.
	 */
	public function set_up() {
		parent::set_up();
		self::seed_plugin_cache();
	}

	/**
	 * Forget the fixes and plugins each test records.
	 */
	public function tear_down() {
		delete_option( Dashboard_Threats::RESOLVED_OPTION );
		self::clear_plugin_cache();
		parent::tear_down();
	}

	/**
	 * Threats, and the part of the formatted threat each one decides.
	 *
	 * @return array[]
	 */
	public static function provider_format() {
		$fixable = (object) array( 'fixer' => 'update' );
		$update  = (object) array(
			'fixer'  => 'update',
			'target' => '2.3.0',
		);

		return array(
			'plugin type is pluralized'      => array(
				array( 'extension' => (object) array( 'type' => 'plugin' ) ),
				array( 'extension', 'type' ),
				'plugins',
			),
			'theme type is pluralized'       => array(
				array( 'extension' => (object) array( 'type' => 'theme' ) ),
				array( 'extension', 'type' ),
				'themes',
			),
			'core type is kept'              => array(
				array( 'extension' => (object) array( 'type' => 'core' ) ),
				array( 'extension', 'type' ),
				'core',
			),
			'original id is kept'            => array(
				array(
					'id'          => 225665206,
					'original_id' => 448027905,
				),
				array( 'originalId' ),
				448027905,
			),
			'no extension is null'           => array(
				array(),
				array( 'extension' ),
				null,
			),
			'no table is no database row'    => array(
				array(),
				array( 'database' ),
				null,
			),
			'nested database row key'        => array(
				array(
					'table'   => 'wp_options',
					'details' => (object) array(
						'table'     => 'wp_options',
						'pk_column' => 'option_id',
						'pk_value'  => '472',
					),
				),
				array( 'database', 'pkValue' ),
				'472',
			),
			'flat database row key'          => array(
				array(
					'table'     => 'wp_options',
					'pk_column' => 'option_id',
					'value'     => '472',
					'details'   => (object) array( 'option_name' => '_wpc_uinfo' ),
				),
				array( 'database', 'pkValue' ),
				'472',
			),
			'empty fixable is false'         => array(
				array( 'fixable' => array() ),
				array( 'fixable' ),
				false,
			),
			'populated fixable is unchanged' => array(
				array( 'fixable' => $fixable ),
				array( 'fixable' ),
				$fixable,
			),
			'fixed version takes precedence' => array(
				array(
					'fixed_in' => '2.1.0',
					'fixer'    => $update,
				),
				array( 'fixedIn' ),
				'2.1.0',
			),
			'archived update target'         => array(
				array(
					'status'  => 'fixed',
					'fixable' => false,
					'fixer'   => $update,
				),
				array( 'fixedIn' ),
				'2.3.0',
			),
			'archived zero update target'    => array(
				array(
					'status'  => 'fixed',
					'fixable' => false,
					'fixer'   => (object) array(
						'fixer'  => 'update',
						'target' => '0',
					),
				),
				array( 'fixedIn' ),
				null,
			),
			'context drops the marks'        => array(
				array(
					'context' => (object) array(
						'4'     => 'echo 1;',
						'marks' => (object) array(),
					),
				),
				array( 'context' ),
				array(
					array(
						'line' => 4,
						'code' => 'echo 1;',
					),
				),
			),
			'vulnerability fields are kept'  => array(
				array(
					'vulnerabilities' => array(
						(object) array(
							'title'    => 'XSS',
							'fixed_in' => '1.2',
							'source'   => 'https://example.com/v',
						),
					),
				),
				array( 'vulnerabilities', 0 ),
				array(
					'id'     => null,
					'title'  => 'XSS',
					'source' => 'https://example.com/v',
				),
			),
		);
	}

	/**
	 * Icons in the plugin update check, and the one a threat should show.
	 *
	 * @return array[]
	 */
	public static function provider_icon() {
		return array(
			'svg is preferred'      => array(
				array(
					'1x'  => 'https://ps.w.org/a/icon-128.png',
					'svg' => 'https://ps.w.org/a/icon.svg',
				),
				'https://ps.w.org/a/icon.svg',
			),
			'2x is preferred to 1x' => array(
				array(
					'1x' => 'https://ps.w.org/a/icon-128.png',
					'2x' => 'https://ps.w.org/a/icon-256.png',
				),
				'https://ps.w.org/a/icon-256.png',
			),
			'no icons give null'    => array( array(), null ),
		);
	}

	/**
	 * Test that a plugin threat carries its WordPress.org icon.
	 *
	 * @dataProvider provider_icon
	 * @param array       $icons    The plugin's icons in the update check.
	 * @param string|null $expected The expected icon.
	 */
	#[DataProvider( 'provider_icon' )]
	public function test_plugin_icon( $icons, $expected ) {
		set_site_transient(
			'update_plugins',
			(object) array(
				'response'  => array(),
				'no_update' => array(
					'other/other.php' => (object) array(
						'slug'  => 'other',
						'icons' => array( '1x' => 'https://ps.w.org/other/icon.png' ),
					),
					'a/a.php'         => (object) array(
						'slug'  => 'a',
						'icons' => $icons,
					),
				),
			)
		);

		$threat = Dashboard_Threats::format(
			(object) array(
				'extension' => (object) array(
					'slug' => 'a',
					'type' => 'plugin',
				),
			)
		);

		$this->assertSame( $expected, $threat['extension']['icon'] );
	}

	/**
	 * Whether the plugin is active, and the state a threat in it reports.
	 *
	 * @return array[]
	 */
	public static function provider_plugin_state() {
		return array(
			'active plugin'   => array( true, 'active' ),
			'inactive plugin' => array( false, 'inactive' ),
		);
	}

	/**
	 * Test that a plugin threat says whether the plugin is active.
	 *
	 * @dataProvider provider_plugin_state
	 * @param bool   $is_active Whether the plugin is active.
	 * @param string $expected  The expected state.
	 */
	#[DataProvider( 'provider_plugin_state' )]
	public function test_plugin_state( $is_active, $expected ) {
		self::seed_plugin_cache( array( 'protect-state-test.php' ) );
		update_option( 'active_plugins', $is_active ? array( 'protect-state-test.php' ) : array() );

		$threat = Dashboard_Threats::format(
			(object) array(
				'extension' => (object) array(
					'slug' => 'protect-state-test',
					'type' => 'plugin',
				),
			)
		);

		$this->assertSame( $expected, $threat['extension']['state'] );
	}

	/**
	 * A threat's status, and whether it offers to delete the inactive plugin it's in.
	 *
	 * @return array[]
	 */
	public static function provider_delete_action() {
		return array(
			'current threat offers delete' => array( 'current', true ),
			'ignored threat offers delete' => array( 'ignored', true ),
			'fixed threat does not'        => array( 'fixed', false ),
		);
	}

	/**
	 * Test that only a threat that still applies offers to delete its plugin.
	 *
	 * @dataProvider provider_delete_action
	 * @param string $status   The threat's status.
	 * @param bool   $expected Whether Delete is offered.
	 */
	#[DataProvider( 'provider_delete_action' )]
	public function test_delete_action( $status, $expected ) {
		self::seed_plugin_cache( array( 'protect-state-test.php' ) );
		update_option( 'active_plugins', array() );
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'admin',
					'user_pass'  => 'pass',
					'role'       => 'administrator',
				)
			)
		);

		$threat = Dashboard_Threats::format(
			(object) array(
				'status'    => $status,
				'extension' => (object) array(
					'slug' => 'protect-state-test',
					'type' => 'plugin',
				),
			)
		);
		wp_set_current_user( 0 );

		$this->assertSame( $expected, ! empty( $threat['extension']['actions']['delete'] ) );
	}

	/**
	 * Test format().
	 *
	 * @dataProvider provider_format
	 * @param array    $threat   The threat's properties.
	 * @param string[] $path     Keys leading to the value under test.
	 * @param mixed    $expected The expected value.
	 */
	#[DataProvider( 'provider_format' )]
	public function test_format( $threat, $path, $expected ) {
		$actual = Dashboard_Threats::format( (object) $threat );
		foreach ( $path as $key ) {
			$this->assertArrayHasKey( $key, $actual );
			$actual = $actual[ $key ];
		}

		$this->assertSame( $expected, $actual );
	}

	/**
	 * Scan's fixer extras, and the JSON the dashboard gets for them.
	 *
	 * @return array[]
	 */
	public static function provider_format_fixable_extras() {
		return array(
			'keys are camelCased'        => array( (object) array( 'is_dotorg' => false ), '{"isDotorg":false}' ),
			'every word is camelCased'   => array( (object) array( 'is_bulk_fixable' => false ), '{"isBulkFixable":false}' ),
			'empty extras are an object' => array( array(), '{}' ),
		);
	}

	/**
	 * Test that format() camelCases the fixer's extras and keeps them a JSON object.
	 *
	 * @dataProvider provider_format_fixable_extras
	 * @param mixed  $extras   Scan's extras.
	 * @param string $expected The extras as JSON.
	 */
	#[DataProvider( 'provider_format_fixable_extras' )]
	public function test_format_fixable_extras( $extras, $expected ) {
		$threat = Dashboard_Threats::format(
			(object) array(
				'fixable' => (object) array(
					'fixer'  => 'delete',
					'extras' => $extras,
				),
			)
		);

		$this->assertSame( $expected, wp_json_encode( $threat['fixable']['extras'], JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Inputs for format_all(), and the ids of the threats it should return.
	 *
	 * @return array[]
	 */
	public static function provider_format_all() {
		return array(
			'a Traversable is walked'         => array(
				new \ArrayIterator( array( (object) array( 'id' => 1 ), (object) array( 'id' => 2 ) ) ),
				array( 1, 2 ),
			),
			'a non-iterable gives no threats' => array( null, array() ),
		);
	}

	/**
	 * Test format_all().
	 *
	 * @dataProvider provider_format_all
	 * @param mixed $threats  The threats to format.
	 * @param int[] $expected The ids of the formatted threats.
	 */
	#[DataProvider( 'provider_format_all' )]
	public function test_format_all( $threats, $expected ) {
		$this->assertSame( $expected, array_column( Dashboard_Threats::format_all( $threats ), 'id' ) );
	}

	/**
	 * When Scan last scanned, relative to the delete, and which threats stay open and which records are kept.
	 *
	 * @return array[]
	 */
	public static function provider_without_resolved() {
		return array(
			'hidden until Scan scans again'          => array( -HOUR_IN_SECONDS, array( '2' ), array( '1' ) ),
			'shown again when a later scan finds it' => array( HOUR_IN_SECONDS, array( '1', '2' ), array() ),
		);
	}

	/**
	 * Test that a resolved threat is hidden only until Scan's next scan.
	 *
	 * @dataProvider provider_without_resolved
	 * @param int      $scanned       Seconds from the delete to Scan's last scan.
	 * @param string[] $expected_open Ids left open.
	 * @param string[] $expected_kept Ids still recorded.
	 */
	#[DataProvider( 'provider_without_resolved' )]
	public function test_without_resolved( $scanned, $expected_open, $expected_kept ) {
		Dashboard_Threats::resolve( array( 'id' => '1' ) );
		$threats = array( (object) array( 'id' => '1' ), (object) array( 'id' => '2' ) );

		$open = Dashboard_Threats::without_resolved( $threats, gmdate( 'c', time() + $scanned ) );

		$this->assertSame( $expected_open, array_column( $open, 'id' ) );
		$this->assertSame( $expected_kept, array_map( 'strval', array_keys( Dashboard_Threats::get_resolved() ) ) );
	}

	/**
	 * Test that a scan that failed after the delete keeps the threat hidden.
	 */
	public function test_without_resolved_ignores_a_failed_scan() {
		Dashboard_Threats::resolve( array( 'id' => '1' ) );
		$status = new Status_Model(
			array(
				'last_checked'     => gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS ),
				'last_scan_failed' => true,
			)
		);

		$open = Dashboard_Threats::without_resolved( array( (object) array( 'id' => '1' ) ), Dashboard_Threats::get_scanned_at( $status ) );

		$this->assertSame( array(), $open );
		$this->assertSame( array( '1' ), array_map( 'strval', array_keys( Dashboard_Threats::get_resolved() ) ) );
	}
}
