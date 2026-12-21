<?php
/**
 * Test file for Automattic\Jetpack\Sync\Modules\Options
 *
 * @package automattic/jetpack-sync
 */

namespace Automattic\Jetpack\Sync;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Class Options_Module_Test
 *
 * @covers Automattic\Jetpack\Sync\Modules\Options
 */
#[CoversClass( Modules\Options::class )]
class Options_Module_Test extends BaseTestCase {

	/**
	 * The Options sync module instance.
	 *
	 * @var Modules\Options
	 */
	private $options_module;

	/**
	 * Runs before every test in this class.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->options_module = new Modules\Options();
		$this->options_module->set_options_whitelist( array( 'test_option' ) );
	}

	/**
	 * Runs after every test in this class.
	 */
	protected function tearDown(): void {
		remove_filter( 'jetpack_sync_options_whitelist', array( $this, 'add_late_sync_option' ) );
		delete_option( 'late_sync_option' );
		parent::tearDown();
	}

	/**
	 * Late sync option whitelist entries should be added to the cached module whitelist.
	 */
	public function test_set_late_default_adds_late_sync_options_whitelist_entries() {
		add_filter( 'jetpack_sync_options_whitelist', array( $this, 'add_late_sync_option' ) );

		$this->assertNotContains( 'late_sync_option', $this->options_module->get_options_whitelist() );

		$this->options_module->set_late_default();

		$this->assertContains( 'late_sync_option', $this->options_module->get_options_whitelist() );

		update_option( 'late_sync_option', 'enabled' );
		$options = $this->options_module->get_all_options();

		$this->assertSame( 'enabled', $options['late_sync_option'] );
	}

	/**
	 * VaultPress settings hold secrets, so they must not sync even when an older plugin whitelists them.
	 *
	 * @dataProvider provide_whitelist_filters
	 *
	 * @param string $filter Whitelist filter name.
	 */
	#[DataProvider( 'provide_whitelist_filters' )]
	public function test_vaultpress_settings_never_sync( $filter ) {
		$allow_vaultpress = static function ( $options ) {
			$options[] = 'vaultpress';
			return $options;
		};
		add_filter( $filter, $allow_vaultpress );
		update_option( 'vaultpress', array( 'secret' => 'test-fixture' ) );

		try {
			$this->options_module->update_options_whitelist();
			$this->options_module->set_late_default();

			$this->assertSame( 'OPTION-DOES-NOT-EXIST', $this->options_module->get_object_by_id( 'option', 'vaultpress' ) );
			$this->assertArrayNotHasKey( 'vaultpress', $this->options_module->get_all_options() );
			$this->assertFalse( $this->options_module->whitelist_options( array( 'vaultpress', 'old', 'new' ) ) );
		} finally {
			remove_filter( $filter, $allow_vaultpress );
			delete_option( 'vaultpress' );
		}
	}

	/**
	 * Filters that add options to the Sync whitelist.
	 *
	 * @return array[]
	 */
	public static function provide_whitelist_filters() {
		return array(
			'shared whitelist' => array( 'jetpack_options_whitelist' ),
			'Sync whitelist'   => array( 'jetpack_sync_options_whitelist' ),
		);
	}

	/**
	 * The protected owner anchor rides the `jetpack_options` row, so a change to it must survive
	 * the gate that rejects updates touching only excluded keys.
	 */
	public function test_a_protected_owner_change_passes_the_option_sync_gate() {
		$this->options_module->update_options_whitelist();

		$before = array( 'id' => 1 );
		$after  = array(
			'id'              => 1,
			'protected_owner' => array(
				'wpcom_user_id' => 4242,
			),
		);

		$args = array( 'jetpack_options', $before, $after );

		$this->assertSame( $args, $this->options_module->whitelist_options( $args ) );
	}

	/**
	 * Adds an option through the sync-specific option whitelist filter.
	 *
	 * @param array $options Option names.
	 * @return array
	 */
	public function add_late_sync_option( array $options ) {
		$options[] = 'late_sync_option';
		return $options;
	}
}
