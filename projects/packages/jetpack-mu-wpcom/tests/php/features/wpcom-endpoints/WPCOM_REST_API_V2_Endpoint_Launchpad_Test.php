<?php
/**
 * Test class for WPCOM_REST_API_V2_Endpoint_Launchpad.
 *
 * @package automattic/jetpack-mu-wpcom
 */

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-endpoints/class-wpcom-rest-api-v2-endpoint-launchpad.php';
//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/launchpad/launchpad.php';

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WpOrg\Requests\Requests;

/**
 * Test class for WPCOM_REST_API_V2_Endpoint_Launchpad.
 *
 * @covers \WPCOM_REST_API_V2_Endpoint_Launchpad
 */
#[CoversClass( WPCOM_REST_API_V2_Endpoint_Launchpad::class )]
class WPCOM_REST_API_V2_Endpoint_Launchpad_Test extends \WorDBless\BaseTestCase {
	/**
	 * Admin user ID.
	 *
	 * @var int
	 */
	public $admin_id;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		\Brain\Monkey\setUp();

		$this->admin_id = wp_insert_user(
			array(
				'user_login' => 'dummy_user',
				'user_pass'  => 'dummy_pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( 0 );
		wpcom_register_default_launchpad_checklists();
		do_action( 'rest_api_init' );
	}

	/**
	 * Reverting the testing environment to its original state.
	 */
	public function tear_down() {
		\Brain\Monkey\tearDown();
	}

	/**
	 * Test get_data.
	 */
	public function test_get_data() {
		wp_set_current_user( $this->admin_id );

		$request = new WP_REST_Request( Requests::GET, '/wpcom/v2/launchpad' );
		$result  = rest_do_request( $request );

		$this->assertEquals( 200, $result->get_status() );

		$this->assertFalse( $result->get_data()['site_intent'] );
		$this->assertFalse( $result->get_data()['launchpad_screen'] );
		$this->assertEmpty( $result->get_data()['checklist_statuses'] );
		$this->assertIsArray( $result->get_data()['checklist_statuses'] );
		$this->assertFalse( $result->get_data()['is_dismissed'] );
	}

	/**
	 * A retired flow slug has no checklist, but clients still pass it explicitly
	 * from stale site options. It must degrade to a complete, well-typed empty
	 * response rather than a 400, so a strict client schema still decodes it.
	 */
	public function test_get_data_accepts_retired_checklist_slug() {
		wp_set_current_user( $this->admin_id );

		$request = new WP_REST_Request( Requests::GET, '/wpcom/v2/launchpad' );
		$request->set_param( 'checklist_slug', 'start-writing' );
		$result = rest_do_request( $request );
		$data   = $result->get_data();

		$this->assertEquals( 200, $result->get_status() );
		$this->assertSame( array(), $data['checklist'] );
		// is_enabled is a required boolean in the client type, never null.
		$this->assertFalse( $data['is_enabled'] );
		$this->assertFalse( $data['is_dismissed'] );
		$this->assertFalse( $data['is_dismissible'] );
	}

	/**
	 * Retired slugs are read-only compatibility. Dismissing one is a mutation and
	 * must be rejected, so no dismissal is persisted for a checklist that is gone.
	 */
	public function test_dismissing_a_retired_checklist_slug_is_rejected() {
		wp_set_current_user( $this->admin_id );

		$result = $this->call_launchpad_api(
			Requests::POST,
			array(
				'is_checklist_dismissed' => array(
					'slug'         => 'start-writing',
					'is_dismissed' => true,
				),
			)
		);

		$this->assertEquals( 400, $result->get_status() );
	}

	/**
	 * Test that dismissing a checklist without a slug is rejected.
	 */
	public function test_dismissing_without_a_slug_is_rejected() {
		wp_set_current_user( $this->admin_id );

		$result = $this->call_launchpad_api(
			Requests::POST,
			array( 'is_checklist_dismissed' => array( 'is_dismissed' => true ) )
		);

		$this->assertEquals( 400, $result->get_status() );
	}

	/**
	 * Test can_access.
	 */
	public function test_can_access() {
		// GET.
		$request = new WP_REST_Request( Requests::GET, '/wpcom/v2/launchpad' );
		$result  = rest_do_request( $request );

		$this->assertSame( 401, $result->get_status() );

		// POST.
		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/launchpad' );
		$result  = rest_do_request( $request );

		$this->assertSame( 401, $result->get_status() );
	}

	/**
	 * Test updating checklist dismissed state.
	 */
	public function test_update_checklist_dismissed_state() {
		wp_set_current_user( $this->admin_id );

		$values = array(
			'slug'         => 'intent-build',
			'is_dismissed' => true,
		);
		$data   = array( 'is_checklist_dismissed' => $values );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/launchpad' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );

		$this->assertFalse( wpcom_launchpad_is_task_list_dismissed( 'intent-build' ) );

		$result = rest_do_request( $request );

		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( array( 'updated' => array() ), $result->get_data() );
		$this->assertTrue( wpcom_launchpad_is_task_list_dismissed( 'intent-build' ) );
	}

	/**
	 * Test return not dismissed task list when the date is in the future.
	 */
	public function test_update_checklist_set_temporary_dismissed_when_date_is_in_the_future() {
		wp_set_current_user( $this->admin_id );

		$values = array(
			'slug'       => 'intent-build',
			'dismiss_by' => '+ 1 day',
		);

		$data    = array( 'is_checklist_dismissed' => $values );
		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/launchpad' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );
		$result = rest_do_request( $request );
		$this->assertSame( 200, $result->get_status(), 'assert status code' );
		$this->assertTrue( wpcom_launchpad_is_task_list_dismissed( 'intent-build' ), 'assert the dismiss state' );
	}

	/**
	 * Test return not dismissed task list when the date is in the future.
	 */
	public function test_update_checklist_doesnt_set_temporary_dismiss_with_invalid_args() {
		wp_set_current_user( $this->admin_id );

		$values = array(
			'slug'       => 'intent-build',
			'dismiss_by' => '+1 century',
		);

		$data    = array( 'is_checklist_dismissed' => $values );
		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/launchpad' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );
		$result = rest_do_request( $request );
		$this->assertSame( 400, $result->get_status(), 'assert status code' );
	}

	/**
	 * Test updating checklist_statuses.
	 */
	public function test_update_checklist_statuses() {
		wp_set_current_user( $this->admin_id );

		$values = array(
			'domain_upsell_deferred' => true,
			'site_launched'          => false,
		);
		$data   = array( 'checklist_statuses' => $values );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/launchpad' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );

		$this->assertFalse( get_option( 'launchpad_checklist_tasks_statuses' ) );

		$result = rest_do_request( $request );

		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( array( 'updated' => array( 'checklist_statuses' => $values ) ), $result->get_data() );

		// The API returns the requested true|false value, but we only store true values.
		$option_value = get_option( 'launchpad_checklist_tasks_statuses' );
		$this->assertIsArray( $option_value );
		foreach ( $values as $task_id => $task_status ) {
			if ( $task_status ) {
				$this->assertTrue( isset( $option_value[ $task_id ] ), "Task ID $task_id has been stored" );
				$this->assertTrue( $option_value[ $task_id ] );
			} else {
				$this->assertFalse( isset( $option_value[ $task_id ] ) );
			}
		}

		// Mark all tasks as incomplete.
		$values = array(
			'domain_upsell_deferred' => false,
			'site_launched'          => false,
		);
		$data   = array( 'checklist_statuses' => $values );

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/launchpad' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );

		$result = rest_do_request( $request );

		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( array( 'updated' => array( 'checklist_statuses' => $values ) ), $result->get_data() );

		// Expect the option to have been deleted.
		$option_value = get_option( 'launchpad_checklist_tasks_statuses' );
		$this->assertFalse( $option_value );

		// Invalid parameter.
		$request->set_body( wp_json_encode( array( 'checklist_statuses' => array( 'wrong_key' => true ) ), JSON_UNESCAPED_SLASHES ) );
		$result = rest_do_request( $request );

		$this->assertSame( 400, $result->get_status() );
		$this->assertSame( 'rest_invalid_param', $result->get_data()['code'] );
	}

	/**
	 * Test updating multiple options.
	 */
	public function test_update_multiple_options() {
		wp_set_current_user( $this->admin_id );

		$data = array(
			'launchpad_screen'   => 'off',
			'checklist_statuses' => array(
				'site_launched' => true,
			),
		);

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/launchpad' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );

		$this->assertFalse( get_option( 'launchpad_screen' ) );

		$result = rest_do_request( $request );

		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( 'off', get_option( 'launchpad_screen' ) );
		$this->assertSame( $data, $result->get_data()['updated'] );
		$this->assertSame( array( 'site_launched' => true ), get_option( 'launchpad_checklist_tasks_statuses' ) );
	}

	/**
	 * Test setting checklist as skipped.
	 */
	public function test_set_checklist_as_skipped() {
		wp_set_current_user( $this->admin_id );

		$data = array(
			'launchpad_screen' => 'skipped',
		);

		$request = new WP_REST_Request( Requests::POST, '/wpcom/v2/launchpad' );
		$request->set_header( 'content_type', 'application/json' );
		$request->set_body( wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );

		$result = rest_do_request( $request );

		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( 'skipped', get_option( 'launchpad_screen' ) );
	}

	/**
	 * Provide test cases for {@see test_update_rejects_undeclared_keys()}.
	 *
	 * @return array[]
	 */
	public static function provide_undeclared_keys_test_cases() {
		return array(
			'Core option'                 => array( 'admin_email', 'attacker@example.com' ),
			'Array option'                => array( 'active_plugins', array( 'evil/evil.php' ) ),
			'Launchpad option, not a key' => array( 'launchpad_checklist_tasks_statuses', array( 'site_launched' => true ) ),
			'Read-only response key'      => array( 'site_intent', 'build' ),
		);
	}

	/**
	 * A key the route doesn't declare must not be written as a site option.
	 *
	 * @dataProvider provide_undeclared_keys_test_cases()
	 * @param string $key   The undeclared key to send.
	 * @param mixed  $value The value to send for it.
	 */
	#[DataProvider( 'provide_undeclared_keys_test_cases' )]
	public function test_update_rejects_undeclared_keys( $key, $value ) {
		wp_set_current_user( $this->admin_id );

		$initial_value = get_option( $key );

		$result = $this->call_launchpad_api( Requests::POST, array( $key => $value ) );

		$this->assertSame( 400, $result->get_status() );
		$this->assertSame( 'rest_invalid_param', $result->get_data()['code'] );
		$this->assertSame( $initial_value, get_option( $key ) );
	}

	/**
	 * An undeclared key rejects the whole request, so the declared keys sent
	 * alongside it are not applied either.
	 */
	public function test_update_with_undeclared_key_changes_nothing() {
		wp_set_current_user( $this->admin_id );

		$result = $this->call_launchpad_api(
			Requests::POST,
			array(
				'launchpad_screen'   => 'off',
				'checklist_statuses' => array( 'site_launched' => true ),
				'admin_email'        => 'attacker@example.com',
			)
		);

		$this->assertSame( 400, $result->get_status() );
		$this->assertFalse( get_option( 'launchpad_screen' ) );
		$this->assertFalse( get_option( 'launchpad_checklist_tasks_statuses' ) );
		$this->assertNotSame( 'attacker@example.com', get_option( 'admin_email' ) );
	}

	/**
	 * Provide test cases for {@see test_update_with_scalar_body_updates_nothing()}.
	 *
	 * @return array[]
	 */
	public static function provide_scalar_body_test_cases() {
		return array(
			'String'  => array( 'abc' ),
			'Integer' => array( 5 ),
			'True'    => array( true ),
			'False'   => array( false ),
		);
	}

	/**
	 * A JSON body that is not an object has no keys to update.
	 *
	 * @dataProvider provide_scalar_body_test_cases()
	 * @param mixed $body The scalar to send as the JSON body.
	 */
	#[DataProvider( 'provide_scalar_body_test_cases' )]
	public function test_update_with_scalar_body_updates_nothing( $body ) {
		wp_set_current_user( $this->admin_id );

		// WP_REST_Request::sanitize_params() raises a foreach warning on a scalar JSON body before the handler runs.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		set_error_handler( '__return_true', E_WARNING );
		try {
			$result = $this->call_launchpad_api( Requests::POST, $body );
			$this->assertSame( 200, $result->get_status() );
			$this->assertSame( array( 'updated' => array() ), $result->get_data() );
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * Provide test cases for {@see test_set_hide_fse_next_steps_modal()}.
	 *
	 * @return array[]
	 */
	public static function provide_hide_fse_next_steps_modal_test_cases() {
		return array(
			// Flag value to pass, initial option, expected option.
			'Empty option and false flag'     => array( false, false, false ),
			'Empty sub-option and false flag' => array(
				false,
				array( 'test_test_test' => 1 ),
				array( 'test_test_test' => 1 ),
			),
			'True sub-option and false flag'  => array(
				false,
				array( 'hide_fse_next_steps_modal' => true ),
				false,
			),
			'True sub-option with other value and false flag' => array(
				false,
				array(
					'test_test_test'            => 2,
					'hide_fse_next_steps_modal' => true,
				),
				array(
					'test_test_test' => 2,
				),
			),
			'Empty option and true flag'      => array(
				true,
				false,
				array(
					'hide_fse_next_steps_modal' => true,
				),
			),
			'Empty sub-option and true flag'  => array(
				true,
				array( 'test_test_test' => 1 ),
				array(
					'test_test_test'            => 1,
					'hide_fse_next_steps_modal' => true,
				),
			),
			'True sub-option and true flag'   => array(
				true,
				array( 'hide_fse_next_steps_modal' => true ),
				array( 'hide_fse_next_steps_modal' => true ),
			),
			'True sub-option with other value and true flag' => array(
				true,
				array(
					'test_test_test'            => 2,
					'hide_fse_next_steps_modal' => true,
				),
				array(
					'test_test_test'            => 2,
					'hide_fse_next_steps_modal' => true,
				),
			),
		);
	}

	/**
	 * Test updates to the `hide_fse_next_steps_modal` setting.
	 *
	 * @dataProvider provide_hide_fse_next_steps_modal_test_cases()
	 * @param bool  $flag_in_api The value of hide_fse_next_steps_modal to send.
	 * @param mixed $initial_option_value The initial value for the wpcom_launchpad_config option.
	 * @param mixed $expected_option_value The expected value for the wpcom_launchpad_config option.
	 */
	#[DataProvider( 'provide_hide_fse_next_steps_modal_test_cases' )]
	public function test_set_hide_fse_next_steps_modal( $flag_in_api, $initial_option_value, $expected_option_value ) {
		wp_set_current_user( $this->admin_id );

		$data = array(
			'hide_fse_next_steps_modal' => $flag_in_api,
		);

		delete_option( 'wpcom_launchpad_config' );

		if ( false !== $initial_option_value ) {
			$this->assertTrue( update_option( 'wpcom_launchpad_config', $initial_option_value ) );
		}

		$result = $this->call_launchpad_api( Requests::POST, $data );

		$this->assertSame( 200, $result->get_status() );
		$this->assertSame( $data, $result->get_data()['updated'] );

		$this->assertSame( $flag_in_api, wpcom_launchpad_is_fse_next_steps_modal_hidden() );

		$this->assertSame( $expected_option_value, get_option( 'wpcom_launchpad_config' ) );
	}

	/**
	 * Provide test cases for {@see test_get_tasklist_using_goals()}.
	 *
	 * @return array[]
	 */
	public static function provide_get_tasklist_using_goals_test_cases() {
		return array(
			'Write goal gets write task list' => array(
				array( 'write' ),
				array( 'write' ),
				'write',
			),
			'Sell goal gets sell task list'   => array(
				array( 'promote', 'sell-physical' ),
				array(),
				'sell',
			),
			'Newsletter goal gets newsletter task list if feature is enabled' => array(
				array( 'newsletter' ),
				array( 'newsletter' ),
				'intent-newsletter-goal',
			),
			'Newsletter goal gets default task list if feature is disabled' => array(
				array( 'newsletter' ),
				array(),
				'build',
			),
			'Too many goals ( >= 3 ) and we just return the default tasklist' => array(
				array( 'newsletter', 'sell-digital', 'sell-physical', 'promote', 'write' ),
				array(),
				'build',
			),
		);
	}

	/**
	 * Tests calling the /wpcom/v2/launchpad endpoint with the use_goals flag set to true.
	 *
	 * @dataProvider provide_get_tasklist_using_goals_test_cases()
	 * @param array $site_goals List of goals that the user selected during onboarding.
	 * @param mixed $enable_checklist_for_goals Flags used to enable/disable a specific tasklist (usually set by a client-side feature flag or experiment).
	 * @param mixed $expected_tasklist_slug Slug for the tasklist we expect to be returned (e.g. wpcom_launchpad_get_task_list_definitions()).
	 */
	#[DataProvider( 'provide_get_tasklist_using_goals_test_cases' )]
	public function test_get_tasklist_using_goals( $site_goals, $enable_checklist_for_goals, $expected_tasklist_slug ) {
		\Brain\Monkey\Functions\when( 'get_blog_count_for_user' )->justReturn( 1 );
		\Mockery::mock( 'alias:Email_Verification' )->shouldReceive( 'is_email_unverified' )->andReturn( true );

		wp_set_current_user( $this->admin_id );
		update_option( 'site_goals', $site_goals );

		$data = array(
			'checklist_slug'             => 'design-first', // This should get ignored, due to the use_goals flag.
			'launchpad_context'          => 'customer-home',
			'use_goals'                  => true,
			'enable_checklist_for_goals' => $enable_checklist_for_goals,
		);

		$result = $this->call_launchpad_api( Requests::GET, $data );

		$this->assertEquals( 200, $result->get_status() );

		$this->assertIsArray( $result->get_data()['checklist'] );
		$actual_task_ids = array_column( $result->get_data()['checklist'], 'id' );

		// This is a bit of a hack, but we're using a follow up request to get the expected task IDs,
		// as if we had asked for a specific tasklist slug rather than using a specific goal.
		$result = $this->call_launchpad_api(
			Requests::GET,
			array(
				'checklist_slug'    => $expected_tasklist_slug,
				'use_goals'         => false,
				'launchpad_context' => 'customer-home',
			)
		);
		$this->assertEquals( 200, $result->get_status() );
		$this->assertIsArray( $result->get_data()['checklist'] );
		$expected_task_ids = array_column( $result->get_data()['checklist'], 'id' );

		$this->assertEquals( $expected_task_ids, $actual_task_ids );
	}

	/**
	 * Tests calling the /wpcom/v2/launchpad endpoint with the use_goals flag explicitly set to false.
	 */
	public function test_get_tasklist_when_use_goals_is_false() {
		wp_set_current_user( $this->admin_id );
		update_option( 'site_goals', array( 'write' ) );

		$data = array(
			'checklist_slug'    => 'post-migration',
			'launchpad_context' => 'customer-home',
			'use_goals'         => 'false',
		);

		$result = $this->call_launchpad_api( Requests::GET, $data );

		$this->assertEquals( 200, $result->get_status() );
		$this->assertIsArray( $result->get_data()['checklist'] );
		$this->assertEquals( 'Site migration', $result->get_data()['title'] );
	}

	/**
	 * Tests that the intent-free-newsletter task list includes import tasks.
	 */
	public function test_intent_free_newsletter_includes_import_tasks() {
		\Brain\Monkey\Functions\when( 'get_blog_count_for_user' )->justReturn( 1 );
		\Mockery::mock( 'alias:Email_Verification' )->shouldReceive( 'is_email_unverified' )->andReturn( true );

		wp_set_current_user( $this->admin_id );
		update_option( 'site_goals', array( 'import-subscribers' ) );

		$data = array(
			'checklist_slug'    => 'intent-free-newsletter',
			'launchpad_context' => 'customer-home',
		);

		$result = $this->call_launchpad_api( Requests::GET, $data );

		$this->assertEquals( 200, $result->get_status() );
		$this->assertIsArray( $result->get_data()['checklist'] );

		$task_ids = array_column( $result->get_data()['checklist'], 'id' );

		// Verify that import tasks are included
		$this->assertContains( 'migrate_content', $task_ids, 'migrate_content task should be in intent-free-newsletter task list' );
		$this->assertContains( 'subscribers_added', $task_ids, 'subscribers_added task should be in intent-free-newsletter task list' );

		// Verify the order: migrate_content should come before subscribers_added
		$migrate_index     = array_search( 'migrate_content', $task_ids, true );
		$subscribers_index = array_search( 'subscribers_added', $task_ids, true );
		$this->assertLessThan( $subscribers_index, $migrate_index, 'migrate_content should come before subscribers_added' );
	}

	/**
	 * Helper function to create a new WP_REST_Request and call the Launchpad REST API.
	 *
	 * @param string     $method The HTTP method to use.
	 * @param null|array $body The body to send in the request.
	 * @return WP_REST_Response The response.
	 */
	protected function call_launchpad_api( $method, $body ) {
		$request = new WP_REST_Request( $method, '/wpcom/v2/launchpad' );
		$request->set_header( 'content_type', 'application/json' );

		if ( null !== $body ) {
			$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES ) );
		}

		return rest_do_request( $request );
	}
}
