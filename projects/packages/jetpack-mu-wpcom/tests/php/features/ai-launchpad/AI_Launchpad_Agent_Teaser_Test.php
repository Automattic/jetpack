<?php
/**
 * Tests for the WordPress Agent teaser offer on the Site Setup page.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Constants;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/ai-launchpad/class-ai-launchpad-agent-teaser.php';
//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/launchpad/launchpad.php';
//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/ai-launchpad/helpers.php';
// Loaded up front: the file registers the routes on rest_api_init as it loads.
//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/ai-launchpad/class-ai-launchpad-rest.php';
//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/expiry-notices/expiry-notices.php';
require_once __DIR__ . '/fixtures/trait-seeds-ai-output.php';
require_once __DIR__ . '/fixtures/trait-uses-block-theme.php';
require_once __DIR__ . '/../wpcom-agent-teaser/fixtures/trait-test-helpers.php';

/**
 * Test class for AI_Launchpad_Agent_Teaser.
 *
 * Each test runs in its own process: Brain Monkey defines get_user_attribute(), and the
 * WordPress Agent teaser class is loaded only by the tests that have the feature.
 *
 * @covers \AI_Launchpad_Agent_Teaser
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[CoversClass( AI_Launchpad_Agent_Teaser::class )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class AI_Launchpad_Agent_Teaser_Test extends \WorDBless\BaseTestCase {

	use AI_Launchpad_Seeds_AI_Output;
	use AI_Launchpad_Uses_Block_Theme;
	use WPCOM_Agent_Teaser_Test_Helpers;

	/**
	 * The override filter of the teaser's experiment, which it reads for every administrator.
	 */
	const OVERRIDE_FILTER = 'wpcom_agent_teaser_override_is_treatment';

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		\Brain\Monkey\setUp();
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		$this->restore_theme_directories();
		Constants::clear_constants();
		unset( $GLOBALS['wpcom_get_site_purchases_test_value'] );
		\Brain\Monkey\tearDown();
		parent::tear_down();
	}

	/**
	 * Stubs a user in the teaser's experiment, with the given parts replaced.
	 *
	 * The default is an administrator, with the WordPress Agent teaser feature loaded, in the treatment
	 * and with no dismissal.
	 *
	 * @param array $overrides Any of: feature, is_treatment, preferences, role. A false feature leaves the
	 *                         teaser class unloaded. Null preferences leave get_user_attribute() undefined.
	 */
	private function stub_user( array $overrides = array() ) {
		$state = array_merge(
			array(
				'feature'      => true,
				'is_treatment' => true,
				'preferences'  => array(),
				'role'         => 'administrator',
			),
			$overrides
		);

		if ( $state['feature'] ) {
			//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
			require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-agent-teaser/class-wpcom-agent-teaser.php';
		}

		$this->log_in_as( $state['role'] );
		$user_id = get_current_user_id();

		add_filter(
			self::OVERRIDE_FILTER,
			static function () use ( $state ) {
				return $state['is_treatment'];
			}
		);

		if ( null !== $state['preferences'] ) {
			Functions\when( 'get_user_attribute' )->alias(
				static function ( $id, $key ) use ( $user_id, $state ) {
					return $user_id === $id && 'calypso_preferences' === $key ? $state['preferences'] : false;
				}
			);
		}
	}

	/**
	 * Whether the teaser resolved the user's variation: for an administrator it always reads the override filter.
	 *
	 * @return bool
	 */
	private function variation_was_resolved() {
		return did_filter( self::OVERRIDE_FILTER ) > 0;
	}

	/**
	 * Makes the site one the experiment is for, so that only ExPlat decides: a Free Simple site, not staging and
	 * not agency-managed, that has never had the agent and uses a block theme.
	 */
	private function stub_eligible_site() {
		Constants::set_constant( 'IS_WPCOM', true );
		$GLOBALS['wpcom_get_site_purchases_test_value'] = array();
		Functions\when( 'big_sky_is_enabled' )->justReturn( false );
		$this->use_block_theme();
	}

	/**
	 * Registers the routes over a tailored list, so the read is the list's.
	 */
	private function show_the_list() {
		Functions\when( 'wpcom_ai_launchpad_is_eligible' )->justReturn( true );
		wpcom_register_default_launchpad_checklists();
		do_action( 'rest_api_init' );
		$this->seed_ai_output( array(), 'write' );
	}

	/**
	 * Reads GET /wpcom/v2/ai-launchpad.
	 *
	 * @param array $query The read's query parameters. Site Setup's reads ask for the agent offer.
	 * @return WP_REST_Response
	 */
	private function get_launchpad( array $query = array( 'agent_teaser' => '1' ) ) {
		$request = new WP_REST_Request( 'GET', '/wpcom/v2/ai-launchpad' );
		$request->set_query_params( $query );

		return rest_do_request( $request );
	}

	/**
	 * A user in the treatment gets the offer, with the banner's picture and an upgrade that starts
	 * from Site Setup, lands in the paid plans' AI Editor (the Site Editor in easy mode with the agent
	 * open), and goes back to Site Setup when abandoned.
	 */
	public function test_treatment_gets_the_offer() {
		$this->stub_user();

		$offer   = AI_Launchpad_Agent_Teaser::get_offer();
		$content = WPCOM_Agent_Teaser::get_content();

		$this->assertSame( array( 'variation', 'image_url', 'upgrade_url', 'video_url', 'tour_url' ), array_keys( $offer ) );
		$this->assertSame( 'wp_agent_promotion', $offer['variation'] );
		$this->assertSame( $content['poster_url'], $offer['image_url'] );
		$this->assertSame( $content['video_url'], $offer['video_url'] );
		$this->assertSame( $content['tour_url'], $offer['tour_url'] );

		$query = self::query_of( $offer['upgrade_url'] );
		$this->assertSame( 'agent-discovery-site-setup', $query['source'] );
		$this->assertSame( admin_url( 'site-editor.php?canvas=edit&easy-mode=true&ai-open=true' ), $query['redirect_to'] );
		$this->assertSame( admin_url( 'admin.php?page=site-setup-wp-admin' ), $query['cancel_to'] );
	}

	/**
	 * A user in control gets no offer.
	 */
	public function test_control_gets_no_offer() {
		$this->stub_user( array( 'is_treatment' => false ) );

		$this->assertNull( AI_Launchpad_Agent_Teaser::get_offer() );
	}

	/**
	 * A user who dismissed the banner gets no offer, and is never assigned to the experiment.
	 */
	public function test_dismissed_user_gets_no_offer() {
		$this->stub_user( array( 'preferences' => array( 'agent-discovery-site-setup-dismissed' => '2026-12-14T10:00:00.000Z' ) ) );

		$this->assertNull( AI_Launchpad_Agent_Teaser::get_offer() );
		$this->assertFalse( $this->variation_was_resolved() );
	}

	/**
	 * Without a way to read the user's dismissal, the banner stays hidden, and the user is never assigned.
	 */
	public function test_unreadable_preferences_give_no_offer() {
		$this->stub_user( array( 'preferences' => null ) );
		$this->assertFalse( function_exists( 'get_user_attribute' ) );

		$this->assertNull( AI_Launchpad_Agent_Teaser::get_offer() );
		$this->assertFalse( $this->variation_was_resolved() );
	}

	/**
	 * Where the WordPress Agent teaser feature isn't loaded, there is no offer, and the feature stays unloaded.
	 */
	public function test_missing_teaser_feature_gives_no_offer() {
		$this->stub_user( array( 'feature' => false ) );
		$this->assertFalse( class_exists( 'WPCOM_Agent_Teaser', false ) );

		$this->assertNull( AI_Launchpad_Agent_Teaser::get_offer() );
		$this->assertFalse( class_exists( 'WPCOM_Agent_Teaser', false ) );
	}

	/**
	 * The wizard's read carries no offer and assigns no one; once the list shows, its read carries the offer.
	 */
	public function test_rest_data_carries_the_offer_only_once_the_list_shows() {
		$this->stub_user();
		Functions\when( 'wpcom_ai_launchpad_is_eligible' )->justReturn( true );
		wpcom_register_default_launchpad_checklists();
		do_action( 'rest_api_init' );

		$wizard_data = $this->get_launchpad()->get_data();

		$this->assertNull( $wizard_data['ai_output'] );
		$this->assertArrayHasKey( 'agent_teaser', $wizard_data );
		$this->assertNull( $wizard_data['agent_teaser'] );
		$this->assertFalse( $this->variation_was_resolved() );

		$this->seed_ai_output( array(), 'write' );
		$list_data = $this->get_launchpad()->get_data();

		$this->assertSame( 'wp_agent_promotion', $list_data['agent_teaser']['variation'] );
		$this->assertSame( AI_Launchpad_Agent_Teaser::get_offer(), $list_data['agent_teaser'] );
	}

	/**
	 * An editor can read the list, but the offer is for administrators: the read carries no offer and
	 * assigns no one.
	 */
	public function test_editor_reading_the_list_gets_no_offer() {
		$this->stub_user( array( 'role' => 'editor' ) );
		$this->show_the_list();

		$data = $this->get_launchpad()->get_data();

		$this->assertNotNull( $data['ai_output'] );
		$this->assertArrayHasKey( 'agent_teaser', $data );
		$this->assertNull( $data['agent_teaser'] );
		$this->assertFalse( $this->variation_was_resolved() );
	}

	/**
	 * Only a read that asks for the agent offer computes it and enters the user in the experiment: Site Setup's
	 * reads ask, and other readers of the endpoint, such as the Dashboard's site Overview, show no banner.
	 *
	 * @param array $query    The read's query parameters.
	 * @param bool  $is_asked Whether the read asks for the offer.
	 * @dataProvider reads
	 */
	#[DataProvider( 'reads' )]
	public function test_only_a_read_that_asks_assigns( $query, $is_asked ) {
		$this->stub_user( array( 'is_treatment' => null ) );
		$this->stub_eligible_site();
		$this->show_the_list();
		Functions\expect( 'ExPlat\assign_current_user' )->times( $is_asked ? 1 : 0 )->andReturn( 'wp_agent_promotion' );

		$offer = $this->get_launchpad( $query )->get_data()['agent_teaser'];

		$this->assertSame( $is_asked ? 'wp_agent_promotion' : null, $offer['variation'] ?? null );
	}

	/**
	 * Data provider for test_only_a_read_that_asks_assigns.
	 *
	 * @return array
	 */
	public static function reads() {
		return array(
			'Site Setup, which asks'  => array( array( 'agent_teaser' => '1' ), true ),
			'another reader'          => array( array(), false ),
			'a read that asks not to' => array( array( 'agent_teaser' => '0' ), false ),
		);
	}

	/**
	 * A malformed marker is refused as the route's other boolean parameter is, before anyone is assigned.
	 *
	 * @param array $query The read's query parameters.
	 * @dataProvider malformed_reads
	 */
	#[DataProvider( 'malformed_reads' )]
	public function test_malformed_parameters_are_refused( $query ) {
		$this->stub_user( array( 'is_treatment' => null ) );
		$this->stub_eligible_site();
		$this->show_the_list();
		Functions\expect( 'ExPlat\assign_current_user' )->never();

		$response = $this->get_launchpad( $query );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
	}

	/**
	 * Data provider for test_malformed_parameters_are_refused.
	 *
	 * @return array
	 */
	public static function malformed_reads() {
		return array(
			'the agent offer marker' => array( array( 'agent_teaser' => 'yes' ) ),
			'the all-tasks aid'      => array( array( 'all_tasks' => 'yes' ) ),
		);
	}
}
