<?php
/**
 * Jetpack AI module seed tests.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Class JetpackAiModuleSeedTest.
 */
class JetpackAiModuleSeedTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Run the seed as a WoA site inside the window, unless told otherwise.
	 *
	 * @param int $site_id   Atomic site ID.
	 * @param int $client_id Atomic client ID.
	 */
	private function seed( $site_id = 152227154, $client_id = WPCOMSH_WPCOM_ATOMIC_CLIENT_ID ) {
		wpcomsh_seed_jetpack_ai_module( $client_id, $site_id );
	}

	/**
	 * Load the stand-in, or skip when the real Jetpack is loaded.
	 */
	private function load_jetpack() {
		if ( ! Jetpack_Stand_In::load() ) {
			$this->markTestSkipped( 'The Jetpack plugin is already loaded.' );
		}
	}

	/**
	 * @param int $site_id Atomic site ID.
	 *
	 * @dataProvider provide_window_edges
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[DataProvider( 'provide_window_edges' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_activates_the_module_at_the_window_edges( $site_id ) {
		$this->load_jetpack();

		$this->seed( $site_id );

		// The defaults for the last two arguments would exit the request.
		$this->assertSame( array( array( 'ai', false, false ) ), Jetpack_Stand_In::$activate_calls );
		$this->assertTrue( (bool) get_option( 'wpcomsh_jetpack_ai_module_seeded' ) );
	}

	/**
	 * Literal IDs, so that an accidental change to the window fails.
	 *
	 * @return array
	 */
	public static function provide_window_edges(): array {
		return array(
			'first site' => array( 152102830 ),
			'last site'  => array( 152227154 ),
		);
	}

	/**
	 * @param int $site_id   Atomic site ID.
	 * @param int $client_id Atomic client ID.
	 *
	 * @dataProvider provide_skipped_sites
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[DataProvider( 'provide_skipped_sites' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_skips_sites_outside_the_rollout( $site_id, $client_id ) {
		$this->load_jetpack();

		$this->seed( $site_id, $client_id );

		$this->assertSame( array(), Jetpack_Stand_In::$activate_calls );
		$this->assertFalse( get_option( 'wpcomsh_jetpack_ai_module_seeded' ) );
	}

	/**
	 * Sites that must not be seeded.
	 *
	 * @return array
	 */
	public static function provide_skipped_sites(): array {
		return array(
			'transferred before the module existed' => array( 152102829, WPCOMSH_WPCOM_ATOMIC_CLIENT_ID ),
			'transferred after the cutoff'          => array( 152227155, WPCOMSH_WPCOM_ATOMIC_CLIENT_ID ),
			'another WP Cloud client'               => array( 152227154, 32 ),
			'unknown site ID'                       => array( 0, WPCOMSH_WPCOM_ATOMIC_CLIENT_ID ),
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_records_an_already_active_module_without_activating() {
		$this->load_jetpack();
		Jetpack_Stand_In::$saved = array( 'ai' );

		$this->seed();

		$this->assertSame( array(), Jetpack_Stand_In::$activate_calls );
		$this->assertTrue( (bool) get_option( 'wpcomsh_jetpack_ai_module_seeded' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_leaves_a_later_deactivation_alone() {
		$this->load_jetpack();
		update_option( 'wpcomsh_jetpack_ai_module_seeded', true );

		$this->seed();

		$this->assertSame( array(), Jetpack_Stand_In::$activate_calls );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_retries_later_while_disconnected() {
		$this->load_jetpack();
		Jetpack_Stand_In::$connection_ready = false;

		$this->seed();

		$this->assertSame( array(), Jetpack_Stand_In::$activate_calls );
		$this->assertFalse( get_option( 'wpcomsh_jetpack_ai_module_seeded' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_records_a_reported_activation_that_a_filter_hides() {
		$this->load_jetpack();
		add_filter( 'jetpack_active_modules', static fn( $modules ) => array_diff( $modules, array( 'ai' ) ) );

		// Twice: the hidden module must not be retried.
		for ( $i = 0; $i < 2; $i++ ) {
			$this->seed();
		}

		$this->assertCount( 1, Jetpack_Stand_In::$activate_calls );
		$this->assertTrue( (bool) get_option( 'wpcomsh_jetpack_ai_module_seeded' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_retries_later_when_activation_fails() {
		$this->load_jetpack();
		Jetpack_Stand_In::$can_activate = false;

		$this->seed();

		$this->assertCount( 1, Jetpack_Stand_In::$activate_calls );
		$this->assertFalse( get_option( 'wpcomsh_jetpack_ai_module_seeded' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_retries_later_while_jetpack_is_not_loaded() {
		if ( class_exists( 'Jetpack' ) ) {
			$this->markTestSkipped( 'The Jetpack plugin is already loaded.' );
		}

		$this->seed();

		$this->assertFalse( get_option( 'wpcomsh_jetpack_ai_module_seeded' ) );
	}

	public function test_is_hooked_early_on_init() {
		$this->assertSame( 0, has_action( 'init', 'wpcomsh_seed_jetpack_ai_module' ) );
	}
}
