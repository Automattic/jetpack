<?php
/**
 * Tests for services WordPress.com runs: what is paid, and sharing through Jetpack Social.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Flow\Catalog;
use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Publicize\Abilities\Social_Abilities;
use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/stubs/class-social-abilities.php';

/**
 * Plan checks and Social.
 *
 * @covers \Automattic\Jetpack\Flow\Connections\Plan
 * @covers \Automattic\Jetpack\Flow\Connections\Social
 * @covers \Automattic\Jetpack\Flow\Connections\Integrations
 */
#[CoversClass( Plan::class )]
#[CoversClass( Social::class )]
#[CoversClass( Integrations::class )]
class Plan_Test extends BaseTestCase {

	/**
	 * Start on the free plan with two social accounts.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function set_up_accounts() {
		$this->set_features( array() );
		Social_Abilities::$shares      = array();
		Social_Abilities::$connections = array(
			'connections' => array(
				array( 'connection_id' => 11 ),
				array( 'connection_id' => 22 ),
			),
		);
	}

	/**
	 * Store a plan as WordPress.com sends it.
	 *
	 * @param string[] $features Active features.
	 */
	private function set_features( $features ) {
		Current_Plan::update_from_site_record(
			array(
				'plan' => array(
					'product_slug' => 'jetpack_free',
					'features'     => array( 'active' => $features ),
				),
			)
		);
	}

	/**
	 * The same line Jetpack Social draws: sharing is free, other WordPress.com services are not, site-run ones never are.
	 */
	public function test_catalog_marks_only_paid_wpcom_actions() {
		$required = array_column( Catalog::for_rest()['actions'], 'plan_required', 'id' );
		$this->assertFalse( $required['social_share'] );
		$this->assertFalse( $required['whatsapp_send_message'] );
		$this->assertTrue( $required['google_sheet'] );

		$this->set_features( array( Plan::SOCIAL_PAID ) );
		$this->assertFalse( array_column( Catalog::for_rest()['actions'], 'plan_required', 'id' )['google_sheet'] );
	}

	/**
	 * A flow saved while on the paid plan must stop using paid services once the plan ends.
	 */
	public function test_paid_action_is_blocked_when_it_runs() {
		$result = Engine::run_action( 'google_sheet', array( 'title' => 'Leads' ), array() );
		$this->assertSame( 'plan_required', $result->get_error_code() );

		$this->set_features( array( Plan::SOCIAL_PAID ) );
		$result = Engine::run_action( 'google_sheet', array( 'title' => 'Leads' ), array() );
		$this->assertNotSame( 'plan_required', $result->get_error_code() );
	}

	/**
	 * Choosing one account must leave out the others, and a visitor's text must not choose it.
	 */
	public function test_share_goes_only_to_the_chosen_account() {
		$config = array(
			'post_id' => '{{post_id}}',
			'message' => 'New: {{title}}',
		);
		$tokens = array(
			'post_id' => 5,
			'title'   => 'Hello',
		);

		$this->assertTrue( Engine::run_action( 'social_share', $config, $tokens ) );
		$this->assertTrue( Engine::run_action( 'social_share', $config + array( 'connection_id' => '22' ), $tokens ) );

		$this->assertSame(
			array(
				'post_id'             => 5,
				'message'             => 'New: Hello',
				'skipped_connections' => array(),
			),
			Social_Abilities::$shares[0]
		);
		$this->assertSame( array( 11 ), Social_Abilities::$shares[1]['skipped_connections'] );
	}

	/**
	 * A removed account must fail the step, not fall back to sharing everywhere.
	 */
	public function test_share_to_a_removed_account_fails() {
		$result = Engine::run_action( 'social_share', array( 'connection_id' => '99' ), array() );

		$this->assertSame( 'connection_missing', $result->get_error_code() );
		$this->assertSame( array(), Social_Abilities::$shares );
	}

	/**
	 * WordPress.com services must be listed, with what to do first when no WordPress.com account is connected.
	 */
	public function test_wpcom_services_say_what_to_do_first() {
		$services = array_column( Connections_Controller::list_integrations()->get_data(), null, 'id' );

		$this->assertStringContainsString( 'my-jetpack', $services['google_drive']['setup']['url'] );
		$this->assertStringContainsString( 'plugin-install.php', $services['social']['setup']['url'] );
		$this->assertSame( 'missing', $services['social']['setup']['plugin']['status'] );
		$this->assertArrayNotHasKey( 'setup', $services['telegram'] );
	}

	/**
	 * Only a service with one account may be disconnected here; Social accounts are removed one at a time in its own list.
	 */
	public function test_only_google_can_be_disconnected() {
		$request       = new \WP_REST_Request( 'DELETE' );
		$request['id'] = 'social';

		$this->assertSame( 'not_found', Connections_Controller::disconnect_integration( $request )->get_error_code() );
	}
}
