<?php
/**
 * Unit tests for Jetpack Forms Abilities
 *
 * @package automattic/jetpack-forms
 * @phan-file-suppress PhanPluginUnreachableCode -- markTestSkipped throws but Phan doesn't know that
 * @phan-file-suppress PhanPluginDuplicateAdjacentStatement -- Intentional for idempotency test
 */

namespace Automattic\Jetpack\Forms\Abilities;

use Automattic\Jetpack\Forms\ContactForm\Contact_Form;
use Automattic\Jetpack\Forms\ContactForm\Contact_Form_Plugin;
use Automattic\Jetpack\Forms\ContactForm\Response_Export_Link;
use Automattic\Jetpack\Forms\ContactForm\Utility;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/../contact-form/class-utility.php';

/**
 * Unit tests for Forms Abilities registration and execution.
 *
 * To run this test, you can use the following command: (from the projects/packages/forms directory)
 *
 * composer test-php tests/php/abilities/Forms_Abilities_Test.php
 */
class Forms_Abilities_Test extends BaseTestCase {

	/**
	 * Fields of the forms most tests start from, as `type:label`.
	 */
	const FIELDS = array( 'name:Name', 'email:Email' );

	/**
	 * The contact-form attribute each update-form setting is stored in.
	 */
	const SETTING_ATTRIBUTES = array(
		'notification_email' => 'to',
		'redirect_url'       => 'customThankyouRedirect',
	);

	/**
	 * The current user id.
	 *
	 * @var int
	 */
	private static $user_id;

	/**
	 * The current user id without permissions.
	 *
	 * @var int
	 */
	private static $subscriber_user_id;

	/**
	 * A user id that can edit forms but not manage the site.
	 *
	 * @var int
	 */
	private static $editor_user_id;

	/**
	 * Setting up the test.
	 */
	public function setUp(): void {
		parent::setUp();
		global $wp_rest_server;

		Contact_Form_Plugin::init();

		// Register the jetpack_form post type and initialize REST routes
		// so rest_do_request() can dispatch to /wp/v2/jetpack-forms.
		Contact_Form::register_post_type();
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		// WorDBless keeps posts as this filter gets them, before core unslashes them.
		add_filter( 'wp_insert_post_data', 'wp_unslash', 9 );

		self::$user_id = wp_insert_user(
			array(
				'user_login' => 'test_admin',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( self::$user_id );

		self::$subscriber_user_id = wp_insert_user(
			array(
				'user_login' => 'test_subscriber',
				'user_pass'  => '123',
				'role'       => 'subscriber',
			)
		);

		self::$editor_user_id = wp_insert_user(
			array(
				'user_login' => 'test_editor',
				'user_pass'  => '123',
				'role'       => 'editor',
			)
		);
	}

	/**
	 * Tearing down the test.
	 */
	public function tearDown(): void {
		remove_filter( 'wp_insert_post_data', 'wp_unslash', 9 );
		parent::tearDown();
	}

	/**
	 * Insert a Jetpack form post for fixture purposes.
	 *
	 * @param string $title   Post title.
	 * @param string $content Post content (typically block markup).
	 * @param string $status  Post status.
	 * @return int Inserted post ID.
	 */
	private static function make_form( string $title, string $content = '', string $status = 'publish' ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => Contact_Form::POST_TYPE,
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => $status,
			)
		);
	}

	/**
	 * Simulates the `wp_abilities_api_categories_init` action.
	 */
	private function simulate_doing_wp_abilities_categories_init_action() {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_categories_init';
	}

	/**
	 * Simulates the `wp_abilities_api_init` action.
	 */
	private function simulate_doing_wp_abilities_init_action() {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
	}

	/**
	 * Forms abilities shipped before the `jetpack_wp_abilities_enabled` gate
	 * existed; init() must register them even when the filter returns false,
	 * otherwise the previously-public get-responses / update-response /
	 * get-status-counts abilities would silently disappear.
	 */
	public function test_init_registers_abilities_even_when_rollout_filter_is_disabled() {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			$this->markTestSkipped( 'Abilities API query functions not available' );
			return;
		}

		add_filter( 'jetpack_wp_abilities_enabled', '__return_false' );

		try {
			Forms_Abilities::init();

			if ( ! did_action( 'wp_abilities_api_categories_init' ) ) {
				do_action( 'wp_abilities_api_categories_init' );
			}
			if ( ! did_action( 'wp_abilities_api_init' ) ) {
				do_action( 'wp_abilities_api_init' );
			}

			$this->assertTrue(
				wp_has_ability( 'jetpack-forms/get-responses' ),
				'Pre-existing forms abilities must register regardless of the rollout filter.'
			);
		} finally {
			remove_filter( 'jetpack_wp_abilities_enabled', '__return_false' );
		}
	}

	/**
	 * Test that abilities are initialized.
	 */
	public function test_abilities_initialization() {
		Forms_Abilities::init();

		// Trigger the Abilities API init hooks if not already fired
		if ( ! did_action( 'wp_abilities_api_categories_init' ) ) {
			do_action( 'wp_abilities_api_categories_init' );
		}
		if ( ! did_action( 'wp_abilities_api_init' ) ) {
			do_action( 'wp_abilities_api_init' );
		}

		// If Abilities API is available, verify abilities are registered
		if ( function_exists( 'wp_get_abilities' ) ) {
			$abilities       = wp_get_abilities();
			$forms_abilities = array_filter(
				$abilities,
				function ( $ability ) {
					return str_starts_with( $ability->get_name(), 'jetpack-forms/' );
				}
			);

			$this->assertGreaterThan( 0, count( $forms_abilities ), 'At least one Jetpack Forms ability should be registered' );
		} else {
			// Abilities API not available - abilities should still be registered via wp_register_ability
			// We can't verify without wp_get_abilities, but initialization should not fail
			$this->assertTrue( true, 'Abilities initialization completed (Abilities API query functions not available)' );
		}
	}

	/**
	 * Test that all expected abilities are registered.
	 */
	public function test_all_abilities_registered() {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			$this->markTestSkipped( 'Abilities API query functions not available' );
			return;
		}

		$this->simulate_doing_wp_abilities_categories_init_action();
		Forms_Abilities::register_category();

		$this->simulate_doing_wp_abilities_init_action();
		Forms_Abilities::register_abilities();

		$abilities       = wp_get_abilities();
		$forms_abilities = array_filter(
			$abilities,
			function ( $ability ) {
				return str_starts_with( $ability->get_name(), 'jetpack-forms/' );
			}
		);

		$expected_abilities = array(
			'jetpack-forms/list-forms',
			'jetpack-forms/get-form',
			'jetpack-forms/create-form',
			'jetpack-forms/update-form',
			'jetpack-forms/delete-form',
			'jetpack-forms/get-responses',
			'jetpack-forms/update-response',
			'jetpack-forms/bulk-update-responses',
			'jetpack-forms/get-status-counts',
			'jetpack-forms/export-responses',
		);

		foreach ( $expected_abilities as $ability_name ) {
			$found = false;
			foreach ( $forms_abilities as $ability ) {
				if ( $ability->get_name() === $ability_name ) {
					$found = true;
					break;
				}
			}
			$this->assertTrue( $found, "Ability {$ability_name} should be registered" );
		}
	}

	/**
	 * Test ability execution - get form responses (empty list is okay).
	 */
	public function test_get_form_responses_ability() {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Abilities API functions not available' );
			return;
		}

		$this->simulate_doing_wp_abilities_categories_init_action();
		Forms_Abilities::register_category();

		$this->simulate_doing_wp_abilities_init_action();
		Forms_Abilities::register_abilities();

		wp_set_current_user( self::$user_id );

		$ability = wp_get_ability( 'jetpack-forms/get-responses' );
		$this->assertNotNull( $ability, 'get-responses ability should exist' );

		$result = $ability->execute(
			array(
				'per_page' => 10,
				'page'     => 1,
			)
		);

		$this->assertNotInstanceOf( \WP_Error::class, $result, 'get-responses should not return WP_Error' );
		$this->assertIsArray( $result, 'get-responses should return an array' );
	}

	/**
	 * Test ability execution - get status counts.
	 */
	public function test_get_status_counts_ability() {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Abilities API functions not available' );
			return;
		}

		$this->simulate_doing_wp_abilities_categories_init_action();
		Forms_Abilities::register_category();

		$this->simulate_doing_wp_abilities_init_action();
		Forms_Abilities::register_abilities();

		wp_set_current_user( self::$user_id );

		$ability = wp_get_ability( 'jetpack-forms/get-status-counts' );
		$this->assertNotNull( $ability, 'get-status-counts ability should exist' );

		$result = $ability->execute( array() );

		$this->assertNotInstanceOf( \WP_Error::class, $result, 'get-status-counts should not return WP_Error' );
		$this->assertIsArray( $result, 'get-status-counts should return an array' );
		$this->assertArrayHasKey( 'inbox', $result, 'Status counts should include inbox' );
		$this->assertArrayHasKey( 'spam', $result, 'Status counts should include spam' );
		$this->assertArrayHasKey( 'trash', $result, 'Status counts should include trash' );
	}

	/**
	 * Test permission checks - can_edit_pages.
	 */
	public function test_permission_check_can_edit_pages() {
		// Test with admin user
		wp_set_current_user( self::$user_id );
		$this->assertTrue( Forms_Abilities::can_edit_pages(), 'Admin user should have edit_pages capability' );

		// Test with subscriber user
		wp_set_current_user( self::$subscriber_user_id );
		$this->assertFalse( Forms_Abilities::can_edit_pages(), 'Subscriber user should not have edit_pages capability' );
	}

	/**
	 * Test ability callback - update_form_response with missing ID.
	 */
	public function test_update_form_response_missing_id() {
		$result = Forms_Abilities::update_form_response( array() );

		$this->assertInstanceOf( \WP_Error::class, $result, 'Should return WP_Error when ID is missing' );
		$this->assertEquals( 'missing_id', $result->get_error_code() );
	}

	/**
	 * Test that abilities handle Abilities API not being available gracefully.
	 */
	public function test_abilities_handle_missing_abilities_api() {
		// The init should not cause fatal errors even if Abilities API is not available
		Forms_Abilities::init();

		// If wp_abilities_api_init hasn't fired, trigger it
		if ( ! did_action( 'wp_abilities_api_init' ) ) {
			do_action( 'wp_abilities_api_init' );
		}

		// Should complete without errors
		$this->assertTrue( true, 'Abilities initialization should handle missing Abilities API gracefully' );
	}

	/**
	 * Test that register_abilities can be called multiple times safely.
	 */
	public function test_register_abilities_idempotent() {
		$this->simulate_doing_wp_abilities_categories_init_action();
		Forms_Abilities::register_category();

		$this->simulate_doing_wp_abilities_init_action();
		Forms_Abilities::register_abilities();

		// Call register_abilities multiple times
		Forms_Abilities::register_abilities();
		Forms_Abilities::register_abilities();

		// Should not cause errors
		$this->assertTrue( true, 'register_abilities should be idempotent' );
	}

	/**
	 * Test that ability category is registered.
	 */
	public function test_ability_category_registered() {
		if ( ! function_exists( 'wp_has_ability_category' ) ) {
			$this->markTestSkipped( 'Abilities API category functions not available' );
			return;
		}

		$this->simulate_doing_wp_abilities_categories_init_action();
		Forms_Abilities::register_category();

		$this->assertTrue(
			wp_has_ability_category( Forms_Abilities::CATEGORY_SLUG ),
			'Jetpack Forms ability category should be registered'
		);
	}

	/**
	 * Test get_form_responses callback directly.
	 */
	public function test_get_form_responses_callback() {
		wp_set_current_user( self::$user_id );

		$result = Forms_Abilities::get_form_responses( array( 'per_page' => 5 ) );

		$this->assertIsArray( $result, 'get_form_responses should return an array' );
	}

	/**
	 * Test get_status_counts callback directly.
	 */
	public function test_get_status_counts_callback() {
		wp_set_current_user( self::$user_id );

		$result = Forms_Abilities::get_status_counts( array() );

		$this->assertIsArray( $result, 'get_status_counts should return an array' );
		$this->assertArrayHasKey( 'inbox', $result );
		$this->assertArrayHasKey( 'spam', $result );
		$this->assertArrayHasKey( 'trash', $result );
	}

	/**
	 * Test get_form with missing ID.
	 */
	public function test_get_form_missing_id() {
		$result = Forms_Abilities::get_form( array() );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'missing_id', $result->get_error_code() );
	}

	/**
	 * Test get_form with non-existent ID.
	 */
	public function test_get_form_not_found() {
		$result = Forms_Abilities::get_form( array( 'id' => 999999 ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'rest_post_invalid_id', $result->get_error_code() );
	}

	/**
	 * Test get_form with a valid form post.
	 */
	public function test_get_form_success() {
		wp_set_current_user( self::$user_id );

		$post_id = self::make_form(
			'Test Form',
			'<!-- wp:jetpack/contact-form --><!-- wp:jetpack/field-text {"label":"Name","required":true} /--><!-- wp:jetpack/field-consent /--><!-- /wp:jetpack/contact-form -->'
		);

		$result = Forms_Abilities::get_form( array( 'id' => $post_id ) );

		$this->assertIsArray( $result );
		$this->assertEquals( $post_id, $result['id'] );
		$this->assertEquals( 'Test Form', $result['title'] );
		$this->assertEquals( 'publish', $result['status'] );
		$this->assertIsArray( $result['fields'] );
		$this->assertCount( 2, $result['fields'], 'Expected every jetpack/field-* block, labelled or not.' );
		$this->assertSame( 'Name', $result['fields'][0]['label'] );
		$this->assertSame( 'text', $result['fields'][0]['type'] );
		$this->assertTrue( $result['fields'][0]['required'] );
		$this->assertSame( '', $result['fields'][1]['label'] );
		$this->assertSame( 'consent', $result['fields'][1]['type'] );
	}

	/**
	 * Test get-form leaves every protected attribute out of every form block's content.
	 */
	public function test_get_form_leaves_protected_attributes_out_of_every_form_block() {
		$stored  = self::form_markup( self::presentation() + self::stored_settings(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored . self::in_group( $stored ) );

		$content = Forms_Abilities::get_form( array( 'id' => $form_id ) )['content'];

		$shown = self::form_markup( self::presentation(), self::FIELDS );
		$this->assertSame( $shown . self::in_group( $shown ), $content );
	}

	/**
	 * Test a field added to get-form's content saves without confirm and keeps every protected attribute.
	 */
	public function test_get_form_content_round_trips_through_update_form() {
		$stored  = self::in_group( self::form_markup( self::presentation() + self::stored_settings(), self::FIELDS ) );
		$form_id = self::make_form( 'Contact', $stored );
		$close   = '<!-- /wp:jetpack/contact-form -->';
		$phone   = '<!-- wp:jetpack/field-telephone {"label":"Phone"} /-->' . $close;

		$content = Forms_Abilities::get_form( array( 'id' => $form_id ) )['content'];
		$result  = Forms_Abilities::update_form(
			array(
				'id'      => $form_id,
				'content' => str_replace( $close, $phone, $content ),
			)
		);

		$this->assertSame( array( 'Phone' ), $result['fields_added'] );
		$this->assertStoredMarkup( str_replace( $close, $phone, $stored ), $form_id );
	}

	/**
	 * Content that sets a protected attribute, with a name the refusal must give.
	 *
	 * @return array
	 */
	public static function provide_content_with_protected_settings() {
		$protected = self::stored_settings() + array(
			'ref'            => 12,
			'customThankyou' => 'redirect',
		);
		$cases     = array();
		foreach ( $protected as $attribute => $value ) {
			$cases[ $attribute ] = array( self::form_markup( array( $attribute => $value ), self::FIELDS ), $attribute );
		}
		$cases['nested form block']                    = array( self::in_group( self::form_markup( array( 'to' => 'someone@example.net' ), self::FIELDS ) ), 'to' );
		$cases['[contact-form] shortcode in the form'] = array( self::form_containing( '<!-- wp:paragraph --><p>[contact-form to="someone@example.net"]</p><!-- /wp:paragraph -->' ), '[contact-form]' );
		$cases['[contact-form] shortcode JSON-escaped in a block attribute'] = array( self::form_containing( '<!-- wp:jetpack/button {"text":"\u005bcontact-form to=someone@example.net]"} /-->' ), '[contact-form]' );
		$cases['synced pattern in the form']                                 = array( self::form_containing( '<!-- wp:block {"ref":12} /-->' ), 'synced patterns' );
		$cases['synced pattern after the form']                              = array(
			self::form_markup( array(), self::FIELDS ) . '<!-- wp:block {"ref":12} /-->',
			'synced patterns',
		);
		return $cases;
	}

	/**
	 * Test update-form refuses content that sets a protected attribute, and writes nothing.
	 *
	 * @dataProvider provide_content_with_protected_settings
	 *
	 * @param string $content Block content to save.
	 * @param string $name    What the refusal must name.
	 */
	#[DataProvider( 'provide_content_with_protected_settings' )]
	public function test_update_form_refuses_protected_settings_in_content( string $content, string $name ) {
		$stored  = self::form_markup( array(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );

		$result = Forms_Abilities::update_form(
			array(
				'id'      => $form_id,
				'content' => $content,
				'confirm' => true,
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'protected_setting_in_content', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertStringContainsString( $name, $result->get_error_message() );
		$this->assertStringContainsString( 'block editor', $result->get_error_message() );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Fields content keeps, and the names update-form should report as removed.
	 *
	 * @return array
	 */
	public static function provide_field_removals() {
		return array(
			'field removed'             => array( array( 'name:Name' ), array( 'Email' ) ),
			'field renamed'             => array( array( 'name:Name', 'email:Work email' ), array( 'Email' ) ),
			'field retyped'             => array( array( 'name:Name', 'text:Email' ), array( 'Email' ) ),
			'every field'               => array( array(), array( 'Name', 'Email' ) ),
			'consent field, no label'   => array( self::FIELDS, array( 'consent' ), array_merge( self::FIELDS, array( 'consent' ) ) ),
			'hidden field, empty label' => array( self::FIELDS, array( 'hidden' ), array_merge( self::FIELDS, array( 'hidden:' ) ) ),
		);
	}

	/**
	 * Test update-form removes fields only once confirmed.
	 *
	 * @dataProvider provide_field_removals
	 *
	 * @param string[]      $fields        Fields as `type:label` that content keeps.
	 * @param string[]      $removed       Names update-form should report as removed.
	 * @param string[]|null $stored_fields Fields the form starts with; null for the default.
	 */
	#[DataProvider( 'provide_field_removals' )]
	public function test_update_form_removes_fields_only_once_confirmed( array $fields, array $removed, ?array $stored_fields = null ) {
		$stored  = self::form_markup( self::stored_settings(), $stored_fields ?? self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );
		$args    = array(
			'id'      => $form_id,
			'content' => self::form_markup( array(), $fields ),
		);

		$refused = Forms_Abilities::update_form( $args );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
		$applied = Forms_Abilities::update_form( $args + array( 'confirm' => true ) );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'confirmation_required', $refused->get_error_code() );
		$this->assertSame( 400, $refused->get_error_data()['status'] );
		$this->assertSame( $removed, $refused->get_error_data()['fields_removed'] );
		// MCP clients receive only the message, so it must name every removed field.
		foreach ( $removed as $label ) {
			$this->assertStringContainsString( $label, $refused->get_error_message() );
		}
		$this->assertSame( $removed, $applied['fields_removed'] );
		$this->assertStoredMarkup( self::form_markup( self::stored_settings(), $fields ), $form_id );
	}

	/**
	 * Content that keeps the Email field's block where the form no longer submits it.
	 *
	 * @return array
	 */
	public static function provide_content_that_drops_a_field_block() {
		$form = self::form_markup( array(), self::FIELDS );
		return array(
			'moved after the form'   => array( self::form_markup( array(), array( 'name:Name' ) ) . '<!-- wp:jetpack/field-email {"label":"Email"} /-->' ),
			'hidden on every device' => array( str_replace( '{"label":"Email"}', '{"label":"Email","metadata":{"blockVisibility":false}}', $form ) ),
		);
	}

	/**
	 * Test update-form asks for confirm before content drops a field without deleting its block.
	 *
	 * @dataProvider provide_content_that_drops_a_field_block
	 *
	 * @param string $content Block content to save.
	 */
	#[DataProvider( 'provide_content_that_drops_a_field_block' )]
	public function test_update_form_confirms_a_field_block_the_form_no_longer_submits( string $content ) {
		$stored  = self::form_markup( array(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );

		$result = Forms_Abilities::update_form(
			array(
				'id'      => $form_id,
				'content' => $content,
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'confirmation_required', $result->get_error_code() );
		$this->assertSame( array( 'Email' ), $result->get_error_data()['fields_removed'] );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Stored forms that take settings from content update-form refuses.
	 *
	 * @return array
	 */
	public static function provide_forms_with_settings_outside_the_form_block() {
		$sources = array(
			'[contact-form] shortcode' => self::form_containing( '<!-- wp:paragraph --><p>[contact-form to="owner@example.com"]</p><!-- /wp:paragraph -->' ),
			'synced pattern'           => self::form_containing( '<!-- wp:block {"ref":12} /-->' ),
		);
		$changes = array(
			'content'            => array( 'content' => self::form_markup( array(), self::FIELDS ) ),
			'notification email' => array( 'notification_email' => '' ),
		);
		$cases   = array();
		foreach ( $sources as $source => $stored ) {
			foreach ( $changes as $change => $args ) {
				$cases[ "$source, $change" ] = array( $stored, $args );
			}
		}
		return $cases;
	}

	/**
	 * Test update-form leaves content and settings alone when the stored form takes settings from outside its block.
	 *
	 * @dataProvider provide_forms_with_settings_outside_the_form_block
	 *
	 * @param string $stored  Stored block content.
	 * @param array  $changes Ability input besides the ID.
	 */
	#[DataProvider( 'provide_forms_with_settings_outside_the_form_block' )]
	public function test_update_form_refuses_changes_to_a_form_with_settings_outside_its_block( string $stored, array $changes ) {
		$form_id = self::make_form( 'Contact', $stored );

		$result = Forms_Abilities::update_form(
			array(
				'id'      => $form_id,
				'confirm' => true,
			) + $changes
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'settings_outside_form_block', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertStringContainsString( 'block editor', $result->get_error_message() );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Changes update-form applies without confirm, the labels it should report as added, and the markup it should store.
	 *
	 * @return array
	 */
	public static function provide_updates_without_confirm() {
		$stored  = self::form_markup( self::stored_settings(), self::FIELDS );
		$more    = array( 'name:Name', 'email:Email', 'textarea:Message' );
		$twice   = array( 'name:Name', 'name:Name', 'email:Email' );
		$close   = '<!-- /wp:jetpack/contact-form -->';
		$escaped = '<!-- wp:paragraph --><p>[[contact-form]]</p><!-- /wp:paragraph -->';
		$fields  = '<!-- wp:jetpack/field-name {"label":"Name"} /--><!-- wp:jetpack/field-email {"label":"Email"} /-->';

		return array(
			'title'                            => array( array( 'title' => 'Get in touch' ), array(), $stored ),
			'added field'                      => array(
				array( 'content' => self::form_markup( array(), $more ) ),
				array( 'Message' ),
				self::form_markup( self::stored_settings(), $more ),
			),
			'second field, same label'         => array(
				array( 'content' => self::form_markup( array(), $twice ) ),
				array( 'Name' ),
				self::form_markup( self::stored_settings(), $twice ),
			),
			'title and messages'               => array(
				array( 'content' => self::form_markup( self::presentation(), self::FIELDS ) ),
				array(),
				self::form_markup( self::presentation() + self::stored_settings(), self::FIELDS ),
			),
			'escaped [contact-form] shortcode' => array(
				array( 'content' => self::form_containing( $escaped ) ),
				array(),
				str_replace( $close, $escaped . $close, $stored ),
			),
			'fields in a group in the form'    => array(
				array( 'content' => str_replace( $fields, self::in_group( $fields ), self::form_markup( array(), self::FIELDS ) ) ),
				array(),
				str_replace( $fields, self::in_group( $fields ), $stored ),
			),
			'form moved into a group'          => array(
				array( 'content' => self::in_group( self::form_markup( array(), self::FIELDS ) ) ),
				array(),
				self::in_group( $stored ),
			),
		);
	}

	/**
	 * Test update-form applies changes that keep every field without confirm.
	 *
	 * @dataProvider provide_updates_without_confirm
	 *
	 * @param array    $changes               Ability input besides the ID.
	 * @param string[] $expected_fields_added Labels update-form should report as added.
	 * @param string   $expected_markup       Block markup the form should store.
	 */
	#[DataProvider( 'provide_updates_without_confirm' )]
	public function test_update_form_applies_changes_without_confirm( array $changes, array $expected_fields_added, string $expected_markup ) {
		$form_id = self::make_form( 'Contact', self::form_markup( self::stored_settings(), self::FIELDS ) );

		$result = $this->ability( 'jetpack-forms/update-form' )->execute( array( 'id' => $form_id ) + $changes );

		$post = get_post( $form_id );
		$this->assertSame( $changes['title'] ?? 'Contact', $post->post_title );
		$this->assertSame( $changes['status'] ?? 'publish', $post->post_status );
		$this->assertStoredMarkup( $expected_markup, $form_id );
		$this->assertSame( $post->post_title, $result['title'] );
		$this->assertSame( $post->post_status, $result['status'] );
		$this->assertEqualsCanonicalizing( array_merge( array( 'Name', 'Email' ), $expected_fields_added ), array_column( $result['fields'], 'label' ) );
		$this->assertSame( $expected_fields_added, $result['fields_added'] );
		$this->assertSame( array(), $result['fields_removed'] );
		$this->assertStringContainsString( 'post=' . $form_id, $result['edit_url'] );
	}

	/**
	 * A form's status before and after an update-form status change, and whether it needs confirm.
	 *
	 * @return array
	 */
	public static function provide_status_changes() {
		return array(
			'unpublishing' => array( 'publish', 'draft', true ),
			'publishing'   => array( 'draft', 'publish', false ),
		);
	}

	/**
	 * Test update-form unpublishes a form only once confirmed, and publishes one without.
	 *
	 * An unpublished form shows "Invalid form reference." on every page that embeds it.
	 *
	 * @dataProvider provide_status_changes
	 *
	 * @param string $from          Status the form starts with.
	 * @param string $to            Status the update sets.
	 * @param bool   $needs_confirm Whether the change needs confirm.
	 */
	#[DataProvider( 'provide_status_changes' )]
	public function test_update_form_unpublishes_only_once_confirmed( string $from, string $to, bool $needs_confirm ) {
		$form_id = self::make_form( 'Contact', self::form_markup( self::stored_settings(), self::FIELDS ), $from );
		$args    = array(
			'id'     => $form_id,
			'status' => $to,
		);

		$result = Forms_Abilities::update_form( $args );

		if ( $needs_confirm ) {
			$this->assertSame( 'confirmation_required', $result->get_error_code() );
			$this->assertTrue( $result->get_error_data()['unpublishing'] );
			// MCP clients receive only the message, so it must say the form stops working where it is embedded.
			$this->assertStringContainsString( 'embed', $result->get_error_message() );
			$this->assertSame( $from, get_post( $form_id )->post_status );
			$result = Forms_Abilities::update_form( $args + array( 'confirm' => true ) );
		}

		$this->assertSame( $to, $result['status'] );
		$this->assertSame( $to, get_post( $form_id )->post_status );
	}

	/**
	 * Requests update-form must refuse before writing anything, names the refusal must give, and the stored markup when not the default.
	 *
	 * @return array
	 */
	public static function provide_invalid_update_requests() {
		$form = self::form_markup( array(), self::FIELDS );

		return array(
			'missing id'                 => array(
				array(
					'id'    => null,
					'title' => 'Get in touch',
				),
				'missing_id',
				array(),
			),
			'nothing to change'          => array( array( 'confirm' => true ), 'missing_changes', array() ),
			'unknown form'               => array(
				array(
					'id'    => 999999,
					'title' => 'Get in touch',
				),
				'rest_post_invalid_id',
				array(),
			),
			'two form blocks in content' => array(
				array(
					'content' => $form . self::in_group( $form ),
					'confirm' => true,
				),
				'multiple_form_blocks',
				array(),
			),
			'two stored form blocks'     => array(
				array( 'title' => 'Get in touch' ),
				'multiple_form_blocks',
				array(),
				$form . $form,
			),
			'form block removed'         => array(
				array(
					'content' => '<!-- wp:paragraph --><p>Closed.</p><!-- /wp:paragraph -->',
					'confirm' => true,
				),
				'form_block_removed',
				array( 'block editor', 'delete-form' ),
			),
			'setting without a form'     => array(
				array(
					'notification_email' => 'someone@example.net',
					'confirm'            => true,
				),
				'missing_form_block',
				array(),
				'<!-- wp:paragraph --><p>Closed.</p><!-- /wp:paragraph -->',
			),
		);
	}

	/**
	 * Test update-form refuses invalid requests and writes nothing.
	 *
	 * @dataProvider provide_invalid_update_requests
	 *
	 * @param array       $args           Ability input; the ID defaults to a stored form.
	 * @param string      $expected_code  Expected error code.
	 * @param string[]    $expected_names Names the error message must contain.
	 * @param string|null $stored         Markup the form starts with; null for the default.
	 */
	#[DataProvider( 'provide_invalid_update_requests' )]
	public function test_update_form_rejects_invalid_requests( array $args, string $expected_code, array $expected_names, ?string $stored = null ) {
		$original = $stored ?? self::form_markup( self::stored_settings(), self::FIELDS );
		$form_id  = self::make_form( 'Contact', $original );

		$result = Forms_Abilities::update_form( $args + array( 'id' => $form_id ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $expected_code, $result->get_error_code() );
		foreach ( $expected_names as $name ) {
			$this->assertStringContainsString( $name, $result->get_error_message() );
		}
		$this->assertSame( 'Contact', get_post( $form_id )->post_title );
		$this->assertSame( $original, self::stored_content( $form_id ) );
	}

	/**
	 * Each setting update-form changes, with a value to change it to.
	 *
	 * @return array
	 */
	public static function provide_setting_changes() {
		return array(
			'notification email' => array( 'notification_email', 'new@example.net' ),
			'redirect URL'       => array( 'redirect_url', 'https://example.net/welcome' ),
		);
	}

	/**
	 * Test update-form refuses a setting change from someone who cannot manage the site.
	 *
	 * @dataProvider provide_setting_changes
	 *
	 * @param string $setting Ability input name.
	 * @param string $value   Value to change the setting to.
	 */
	#[DataProvider( 'provide_setting_changes' )]
	public function test_update_form_refuses_a_setting_change_without_manage_options( string $setting, string $value ) {
		$stored  = self::form_markup( self::stored_settings(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );
		wp_set_current_user( self::$editor_user_id );

		$result = Forms_Abilities::update_form(
			array(
				'id'      => $form_id,
				'confirm' => true,
				$setting  => $value,
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'forbidden_setting', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertStringContainsString( 'administrator', $result->get_error_message() );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Test update-form changes a setting only once confirmed.
	 *
	 * @dataProvider provide_setting_changes
	 *
	 * @param string $setting Ability input name.
	 * @param string $value   Value to change the setting to.
	 */
	#[DataProvider( 'provide_setting_changes' )]
	public function test_update_form_changes_a_setting_only_once_confirmed( string $setting, string $value ) {
		$stored    = self::form_markup( self::stored_settings(), self::FIELDS );
		$form_id   = self::make_form( 'Contact', $stored );
		$attribute = self::SETTING_ATTRIBUTES[ $setting ];
		$before    = self::stored_settings()[ $attribute ];
		$args      = array(
			'id'     => $form_id,
			$setting => $value,
		);

		$refused = Forms_Abilities::update_form( $args );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
		$applied = Forms_Abilities::update_form( $args + array( 'confirm' => true ) );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'confirmation_required', $refused->get_error_code() );
		$this->assertSame( 400, $refused->get_error_data()['status'] );
		$this->assertSame( array( $setting ), $refused->get_error_data()['changed_settings'] );
		// MCP clients receive only the message, so it must name the stored value and the new one.
		$this->assertStringContainsString( $before, $refused->get_error_message() );
		$this->assertStringContainsString( $value, $refused->get_error_message() );
		$this->assertSame( array( $setting ), $applied['changed_settings'] );
		$this->assertSame( $value, self::stored_form_attributes( $form_id )[ $attribute ] );
	}

	/**
	 * Test the confirmation says what a setting the form has not set means today.
	 */
	public function test_update_form_confirmation_describes_settings_that_are_not_set() {
		$form_id = self::make_form( 'Contact', self::form_markup( array(), self::FIELDS ) );

		$refused = Forms_Abilities::update_form(
			array(
				'id'                 => $form_id,
				'notification_email' => 'new@example.net',
				'redirect_url'       => 'https://example.net/welcome',
			)
		);

		// An empty `to` emails Contact_Form::get_default_to(), so only the redirect URL is really set to nothing.
		$this->assertStringContainsString( 'default address', $refused->get_error_message() );
		$this->assertStringContainsString( 'none', $refused->get_error_message() );
	}

	/**
	 * Stored contact-form attributes, with update-form input that resends what they already hold.
	 *
	 * @return array
	 */
	public static function provide_stored_settings_resent() {
		return array(
			'nothing set'          => array(
				array(),
				array(
					'notification_email' => '',
					'redirect_url'       => '',
				),
			),
			'every setting'        => array(
				self::stored_settings(),
				array(
					'notification_email' => 'owner@example.com',
					'redirect_url'       => 'https://example.com/thanks',
				),
			),
			'legacy redirect'      => array(
				array(
					'customThankyou'         => 'redirect',
					'confirmationType'       => 'text',
					'customThankyouRedirect' => 'https://example.net/thanks',
				),
				array( 'redirect_url' => 'https://example.net/thanks' ),
			),
			'redirect left behind' => array(
				array(
					'confirmationType'       => 'text',
					'customThankyouRedirect' => 'https://example.net/thanks',
				),
				array( 'redirect_url' => '' ),
			),
		);
	}

	/**
	 * Test a setting already stored needs neither confirm nor the right to manage the site, and writes nothing.
	 *
	 * @dataProvider provide_stored_settings_resent
	 *
	 * @param array $attrs    Contact-form attributes the form holds.
	 * @param array $settings Ability input that resends what they hold.
	 */
	#[DataProvider( 'provide_stored_settings_resent' )]
	public function test_update_form_accepts_stored_settings_unchanged( array $attrs, array $settings ) {
		$stored  = self::form_markup( $attrs, self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );
		wp_set_current_user( self::$editor_user_id );

		$result = Forms_Abilities::update_form( array( 'id' => $form_id ) + $settings );

		$this->assertSame( array(), $result['changed_settings'] );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Forms with a setting set, the input that clears it, the attributes clearing it must leave
	 * behind, and how the confirmation must name the change.
	 *
	 * @return array
	 */
	public static function provide_settings_to_clear() {
		return array(
			'redirect by confirmation type' => array(
				array(
					'confirmationType'       => 'redirect',
					'customThankyouRedirect' => 'https://example.com/thanks',
				),
				'redirect_url',
				array( 'confirmationType' => 'text' ),
				'from https://example.com/thanks to none.',
			),
			'redirect by legacy attribute'  => array(
				array(
					'customThankyou'         => 'redirect',
					'customThankyouRedirect' => 'https://example.com/thanks',
				),
				'redirect_url',
				array( 'confirmationType' => 'text' ),
				'from https://example.com/thanks to none.',
			),
			'notification email'            => array(
				array( 'to' => 'owner@example.com' ),
				'notification_email',
				array(),
				'from owner@example.com to the site’s default address.',
			),
		);
	}

	/**
	 * Test an empty setting puts the form back on its default: the thank-you message, or the site's own address.
	 *
	 * @dataProvider provide_settings_to_clear
	 *
	 * @param array  $attrs     Stored contact-form attributes that set the setting.
	 * @param string $setting   Ability input name to clear.
	 * @param array  $expected  Contact-form attributes the form must hold afterwards.
	 * @param string $described How the confirmation must name the change.
	 */
	#[DataProvider( 'provide_settings_to_clear' )]
	public function test_update_form_empty_setting_restores_the_default( array $attrs, string $setting, array $expected, string $described ) {
		$stored  = self::form_markup( $attrs, self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );
		$args    = array(
			'id'     => $form_id,
			$setting => '',
		);

		$refused = Forms_Abilities::update_form( $args );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
		$applied = Forms_Abilities::update_form( $args + array( 'confirm' => true ) );

		$this->assertSame( 'confirmation_required', $refused->get_error_code() );
		$this->assertSame( array( $setting ), $refused->get_error_data()['changed_settings'] );
		// MCP clients receive only the message, so it must say what an empty value leaves the form doing.
		$this->assertStringContainsString( $described, $refused->get_error_message() );
		$this->assertSame( array( $setting ), $applied['changed_settings'] );
		$this->assertSame( $expected, self::stored_form_attributes( $form_id ) );
	}

	/**
	 * Settings update-form must refuse, with the error code it gives.
	 *
	 * @return array
	 */
	public static function provide_refused_settings() {
		return array(
			'email that is not an address'  => array( array( 'notification_email' => 'owner at example.com' ), 'invalid_notification_email' ),
			'javascript: redirect'          => array( array( 'redirect_url' => 'javascript:alert(1)' ), 'invalid_redirect_url' ),
			'redirect over another scheme'  => array( array( 'redirect_url' => 'ftp://example.net/thanks' ), 'invalid_redirect_url' ),
			'https redirect holding markup' => array( array( 'redirect_url' => 'https://example.net/thanks"><script>' ), 'invalid_redirect_url' ),
		);
	}

	/**
	 * Test update-form refuses a setting it cannot save and writes nothing.
	 *
	 * @dataProvider provide_refused_settings
	 *
	 * @param array  $input    Ability input besides the ID.
	 * @param string $expected Expected error code.
	 */
	#[DataProvider( 'provide_refused_settings' )]
	public function test_update_form_refuses_settings_it_cannot_save( array $input, string $expected ) {
		$stored  = self::form_markup( self::stored_settings(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );

		$result = Forms_Abilities::update_form(
			array(
				'id'      => $form_id,
				'confirm' => true,
			) + $input
		);

		$this->assertSame( $expected, $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Test update-form refuses users who cannot edit forms, at the ability and at the REST route.
	 */
	public function test_update_form_refuses_users_who_cannot_edit_forms() {
		$stored  = self::form_markup( array(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );
		$ability = $this->ability( 'jetpack-forms/update-form' );
		$args    = array(
			'id'    => $form_id,
			'title' => 'Get in touch',
		);
		wp_set_current_user( self::$subscriber_user_id );

		$via_ability  = $ability->execute( $args );
		$via_callback = Forms_Abilities::update_form( $args );

		$this->assertSame( 'ability_invalid_permissions', $via_ability->get_error_code() );
		$this->assertSame( 'rest_forbidden_context', $via_callback->get_error_code() );
		$this->assertSame( 'Contact', get_post( $form_id )->post_title );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Modern Jetpack form fields nest the label/placeholder in jetpack/label
	 * and jetpack/input sub-blocks rather than inline on the field block.
	 * Regression guard: get-form must extract these — the previous version
	 * read attrs.label only and silently returned an empty fields array for
	 * every modern form.
	 */
	public function test_get_form_extracts_fields_with_inner_label_sub_blocks() {
		wp_set_current_user( self::$user_id );

		$content  = '<!-- wp:jetpack/contact-form -->';
		$content .= '<!-- wp:jetpack/field-text {"required":true,"helpText":"Use your legal name."} -->';
		$content .= '<!-- wp:jetpack/label {"label":"Full name"} /-->';
		$content .= '<!-- wp:jetpack/input {"type":"text","placeholder":"Enter your name"} /-->';
		$content .= '<!-- /wp:jetpack/field-text -->';
		$content .= '<!-- wp:jetpack/field-email -->';
		$content .= '<!-- wp:jetpack/label {"label":"Email"} /-->';
		$content .= '<!-- wp:jetpack/input {"type":"email"} /-->';
		$content .= '<!-- /wp:jetpack/field-email -->';
		$content .= '<!-- /wp:jetpack/contact-form -->';

		$post_id = self::make_form( 'Modern Form', $content );

		$result = Forms_Abilities::get_form( array( 'id' => $post_id ) );

		$this->assertCount( 2, $result['fields'], 'Both fields should be extracted from inner-block label structure.' );
		$this->assertSame( 'Full name', $result['fields'][0]['label'] );
		$this->assertSame( 'text', $result['fields'][0]['type'] );
		$this->assertTrue( $result['fields'][0]['required'] );
		$this->assertSame( 'Enter your name', $result['fields'][0]['placeholder'] );
		$this->assertSame( 'Use your legal name.', $result['fields'][0]['help_text'] );
		$this->assertSame( 'Email', $result['fields'][1]['label'] );
		$this->assertSame( 'email', $result['fields'][1]['type'] );
		$this->assertFalse( $result['fields'][1]['required'] );
	}

	/**
	 * Test create_form with missing title.
	 */
	public function test_create_form_missing_title() {
		$result = Forms_Abilities::create_form( array() );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'missing_title', $result->get_error_code() );
	}

	/**
	 * Test create_form success.
	 */
	public function test_create_form_success() {
		wp_set_current_user( self::$user_id );

		$result = Forms_Abilities::create_form( array( 'title' => 'My New Form' ) );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'id', $result );
		$this->assertEquals( 'My New Form', $result['title'] );
		$this->assertEquals( 'publish', $result['status'] );
	}

	/**
	 * Test create_form with custom content.
	 */
	public function test_create_form_with_content() {
		wp_set_current_user( self::$user_id );

		$content = '<!-- wp:jetpack/contact-form --><!-- wp:jetpack/field-email {"label":"Email"} /--><!-- /wp:jetpack/contact-form -->';
		$result  = Forms_Abilities::create_form(
			array(
				'title'   => 'Custom Form',
				'content' => $content,
				'status'  => 'draft',
			)
		);

		$this->assertIsArray( $result );
		$this->assertEquals( 'Custom Form', $result['title'] );
		$this->assertEquals( 'draft', $result['status'] );

		$post = get_post( $result['id'] );
		$this->assertStringContainsString( 'jetpack/field-email', $post->post_content );
		$this->assertStringContainsString( 'jetpack/contact-form', $post->post_content );
	}

	/**
	 * Block markup for a form with the given contact-form attributes and fields.
	 *
	 * @param array    $attrs  Contact-form block attributes.
	 * @param string[] $fields Fields as `type:label`.
	 * @return string
	 */
	private static function form_markup( array $attrs, array $fields ): string {
		$markup = '<!-- wp:jetpack/contact-form ' . ( $attrs ? wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES ) . ' ' : '' ) . '-->';
		foreach ( $fields as $field ) {
			// A field given without a colon carries no attributes at all, like the stock consent block.
			list( $type, $label ) = array_pad( explode( ':', $field, 2 ), 2, null );
			$attributes           = null === $label ? '' : wp_json_encode( array( 'label' => $label ), JSON_UNESCAPED_SLASHES ) . ' ';
			$markup              .= '<!-- wp:jetpack/field-' . $type . ' ' . $attributes . '/-->';
		}
		return $markup . '<!-- /wp:jetpack/contact-form -->';
	}

	/**
	 * Form markup with the default fields and `$inner` before the form block closes.
	 *
	 * @param string $inner Block markup to add inside the form.
	 * @return string
	 */
	private static function form_containing( string $inner ): string {
		return str_replace( '<!-- /wp:jetpack/contact-form -->', $inner . '<!-- /wp:jetpack/contact-form -->', self::form_markup( array(), self::FIELDS ) );
	}

	/**
	 * Wrap block markup in a group block.
	 *
	 * @param string $markup Block markup.
	 * @return string
	 */
	private static function in_group( string $markup ): string {
		return '<!-- wp:group --><div class="wp-block-group">' . $markup . '</div><!-- /wp:group -->';
	}

	/**
	 * Contact-form attributes that content may carry.
	 *
	 * @return array
	 */
	private static function presentation(): array {
		return array(
			'formTitle'             => 'Contact us',
			'customThankyouMessage' => 'Thanks!',
			'className'             => 'is-style-animated',
			'metadata'              => array( 'name' => 'Contact form' ),
		);
	}

	/**
	 * Contact-form attributes that content may not carry, each set away from its default.
	 *
	 * @return array
	 */
	private static function stored_settings(): array {
		return array(
			'to'                     => 'owner@example.com',
			'notificationRecipients' => array( '98765' ),
			'emailNotifications'     => false,
			'saveResponses'          => false,
			'jetpackCRM'             => false,
			'confirmationType'       => 'redirect',
			'customThankyouRedirect' => 'https://example.com/thanks',
			'mailpoet'               => array(
				'enabledForForm' => true,
				'listId'         => '3',
				'listName'       => 'Leads',
			),
			'hostingerReach'         => array(
				'enabledForForm' => true,
				'groupName'      => 'Reach leads',
			),
			'salesforceData'         => array(
				'organizationId'   => '00D000000000001',
				'sendToSalesforce' => true,
			),
			'webhooks'               => array(
				array(
					'webhook_id' => 'stored-hook',
					'url'        => 'https://hooks.example.com/stored-hook-path?token=stored-hook-secret',
					'method'     => 'PUT',
					'format'     => 'urlencoded',
					'enabled'    => true,
				),
			),
			'postToUrl'              => array(
				'url'     => 'https://legacy.example.com/stored-post-path?key=stored-post-secret',
				'enabled' => true,
			),
			'hiddenFields'           => array(
				array(
					'name'  => 'oid',
					'value' => '00DOTHER0000001',
				),
			),
		);
	}

	/**
	 * Stored content of a form.
	 *
	 * @param int $form_id Form post ID.
	 * @return string
	 */
	private static function stored_content( int $form_id ): string {
		return get_post( $form_id )->post_content;
	}

	/**
	 * Attributes of the first contact-form block a form stores.
	 *
	 * @param int $form_id Form post ID.
	 * @return array
	 */
	private static function stored_form_attributes( int $form_id ): array {
		return parse_blocks( self::stored_content( $form_id ) )[0]['attrs'];
	}

	/**
	 * Assert a form's stored blocks match the given markup, ignoring attribute order.
	 *
	 * @param string $expected_markup Block markup the form should hold.
	 * @param int    $form_id         Form post ID.
	 */
	private function assertStoredMarkup( string $expected_markup, int $form_id ): void {
		$this->assertEquals( parse_blocks( $expected_markup ), parse_blocks( self::stored_content( $form_id ) ) );
	}

	/**
	 * Register the Forms abilities and return one.
	 *
	 * @param string $name Ability name.
	 * @return \WP_Ability
	 */
	private function ability( string $name ): \WP_Ability {
		$this->simulate_doing_wp_abilities_categories_init_action();
		Forms_Abilities::register_category();

		$this->simulate_doing_wp_abilities_init_action();
		Forms_Abilities::register_abilities();

		$ability = wp_get_ability( $name );
		$this->assertInstanceOf( \WP_Ability::class, $ability );
		return $ability;
	}

	/**
	 * Test delete_form with missing ID.
	 */
	public function test_delete_form_missing_id() {
		$result = Forms_Abilities::delete_form( array() );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'missing_id', $result->get_error_code() );
	}

	/**
	 * Test delete_form with non-existent ID.
	 */
	public function test_delete_form_not_found() {
		$result = Forms_Abilities::delete_form( array( 'id' => 999999 ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'rest_post_invalid_id', $result->get_error_code() );
	}

	/**
	 * Test delete_form success.
	 */
	public function test_delete_form_success() {
		wp_set_current_user( self::$user_id );

		$post_id = self::make_form( 'Form to Delete' );

		$result = Forms_Abilities::delete_form( array( 'id' => $post_id ) );

		$this->assertIsArray( $result );
		$this->assertTrue( $result['deleted'] );
		$this->assertEquals( 'trash', $result['status'] );
		$this->assertEquals( 'trash', get_post_status( $post_id ) );
	}

	/**
	 * Test bulk_update_responses with missing params.
	 */
	public function test_bulk_update_responses_missing_params() {
		$result = Forms_Abilities::bulk_update_responses( array() );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEquals( 'missing_params', $result->get_error_code() );
	}

	/**
	 * Insert a feedback (response) post for fixture purposes.
	 *
	 * @param string $title  Title.
	 * @param string $status Initial status.
	 * @return int Inserted post ID.
	 */
	private static function make_feedback( string $title, string $status = 'publish' ): int {
		return (int) wp_insert_post(
			array(
				'post_type'   => 'feedback',
				'post_title'  => $title,
				'post_status' => $status,
			)
		);
	}

	public function test_bulk_update_responses_returns_per_id_confirmation() {
		wp_set_current_user( self::$user_id );

		$id_a = self::make_feedback( 'A' );
		$id_b = self::make_feedback( 'B' );

		$result = Forms_Abilities::bulk_update_responses(
			array(
				'action' => 'mark_as_spam',
				'ids'    => array( $id_a, $id_b ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'mark_as_spam', $result['action'] );
		$this->assertEqualsCanonicalizing( array( $id_a, $id_b ), $result['succeeded'] );
		$this->assertSame( array(), $result['failed'] );

		$this->assertSame( 'spam', get_post_status( $id_a ) );
		$this->assertSame( 'spam', get_post_status( $id_b ) );
	}

	public function test_bulk_update_responses_marks_not_spam_restores_publish_status() {
		wp_set_current_user( self::$user_id );

		$id = self::make_feedback( 'Spammed', 'spam' );

		$result = Forms_Abilities::bulk_update_responses(
			array(
				'action' => 'mark_as_not_spam',
				'ids'    => array( $id ),
			)
		);

		$this->assertSame( array( $id ), $result['succeeded'] );
		$this->assertSame( array(), $result['failed'] );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_bulk_update_responses_reports_failures_per_id() {
		wp_set_current_user( self::$user_id );

		$valid   = self::make_feedback( 'Real' );
		$missing = 999999;

		$result = Forms_Abilities::bulk_update_responses(
			array(
				'action' => 'mark_as_spam',
				'ids'    => array( $valid, $missing ),
			)
		);

		$this->assertSame( array( $valid ), $result['succeeded'] );
		$this->assertCount( 1, $result['failed'] );
		$this->assertSame( $missing, $result['failed'][0]['id'] );
		$this->assertNotEmpty( $result['failed'][0]['code'] );
		$this->assertNotEmpty( $result['failed'][0]['message'] );
	}

	public function test_bulk_update_responses_dedupes_repeated_ids() {
		wp_set_current_user( self::$user_id );

		$id = self::make_feedback( 'Dupe' );

		$result = Forms_Abilities::bulk_update_responses(
			array(
				'action' => 'mark_as_spam',
				'ids'    => array( $id, $id, $id ),
			)
		);

		$this->assertSame( array( $id ), $result['succeeded'], 'Duplicate IDs in input should collapse to one succeeded entry.' );
	}

	/**
	 * Creates a legacy response to the form on the given post.
	 *
	 * @param int    $form_id Post the form lives on.
	 * @param string $status  Response status.
	 * @return int Response ID.
	 */
	private static function make_response( int $form_id, string $status = 'publish' ): int {
		global $post;
		$post = get_post( $form_id );
		$id   = (int) Utility::create_legacy_feedback( array(), 'Comment', 'Author', 'author@example.com', 'http://example.com', '127.0.0.1', 'Subject', $status );
		$post = null;
		return $id;
	}

	/**
	 * Answers the export's response queries for the given IDs, since the test
	 * database cannot run post queries, and records each query it was asked.
	 *
	 * @param int[] $ids Response IDs that match the export.
	 * @return \ArrayObject Receives the query vars of each export query.
	 */
	private function answer_export_query( array $ids ): \ArrayObject {
		$queries = new \ArrayObject();
		$forms   = array_values( array_unique( array_filter( array_map( 'wp_get_post_parent_id', $ids ) ) ) );
		add_filter(
			'posts_pre_query',
			static function ( $posts, $query ) use ( $ids, $forms, $queries ) {
				if ( 'feedback' !== $query->get( 'post_type' ) ) {
					return $posts;
				}
				$queries->append( $query->query_vars );
				if ( 'id=>parent' !== $query->get( 'fields' ) ) {
					return $ids;
				}
				return array_map(
					static function ( $form ) {
						return (object) array(
							'ID'          => $form,
							'post_parent' => $form,
						);
					},
					array_slice( $forms, 0, $query->get( 'posts_per_page' ) )
				);
			},
			10,
			2
		);
		add_filter(
			'found_posts',
			static function ( $found, $query ) use ( $ids, $forms ) {
				if ( 'feedback' !== $query->get( 'post_type' ) ) {
					return $found;
				}
				return 'id=>parent' === $query->get( 'fields' ) ? count( $forms ) : count( $ids );
			},
			10,
			2
		);
		return $queries;
	}

	/**
	 * @dataProvider provide_export_roles
	 *
	 * @param string $role    Role of the user asking.
	 * @param bool   $allowed Whether the export may run.
	 */
	#[DataProvider( 'provide_export_roles' )]
	public function test_export_responses_runs_only_for_users_who_can_export( $role, $allowed ) {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Abilities API functions not available' );
		}
		$this->simulate_doing_wp_abilities_categories_init_action();
		Forms_Abilities::register_category();
		$this->simulate_doing_wp_abilities_init_action();
		Forms_Abilities::register_abilities();
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => "export_$role",
					'user_pass'  => '123',
					'role'       => $role,
				)
			)
		);

		$this->assertSame( $allowed, true === wp_get_ability( 'jetpack-forms/export-responses' )->check_permissions() );
	}

	/**
	 * Roles and whether each may export, since an export holds every response's personal data.
	 */
	public static function provide_export_roles() {
		return array(
			'administrator' => array( 'administrator', true ),
			'editor'        => array( 'editor', false ),
			'subscriber'    => array( 'subscriber', false ),
		);
	}

	public function test_export_responses_returns_count_forms_and_a_link_for_the_current_user() {
		wp_set_current_user( self::$user_id );
		$contact = (int) wp_insert_post( array( 'post_title' => 'Contact' ) );
		$survey  = (int) wp_insert_post( array( 'post_title' => 'Survey' ) );
		$this->answer_export_query( array( self::make_response( $contact ), self::make_response( $contact ), self::make_response( $survey ) ) );

		$result = Forms_Abilities::export_responses( array() );

		$this->assertSame( 3, $result['count'] );
		$this->assertSame(
			array(
				array(
					'id'    => $contact,
					'title' => 'Contact',
				),
				array(
					'id'    => $survey,
					'title' => 'Survey',
				),
			),
			$result['forms']
		);
		$this->assertSame( 2, $result['forms_total'] );
		$this->assertEqualsWithDelta( time() + Response_Export_Link::LIFETIME, strtotime( $result['expires_at'] ), 5 );

		$query = array();
		wp_parse_str( (string) wp_parse_url( $result['download_url'], PHP_URL_QUERY ), $query );
		$this->assertIsArray( Response_Export_Link::resolve( $query['token'], self::$user_id ) );
	}

	public function test_export_responses_lists_at_most_fifty_forms_but_counts_them_all() {
		wp_set_current_user( self::$user_id );
		$responses = array( self::make_response( 0 ) );
		for ( $i = 0; $i <= Forms_Abilities::EXPORT_MAX_FORMS; $i++ ) {
			$responses[] = self::make_response( (int) wp_insert_post( array( 'post_title' => "Form $i" ) ) );
		}
		$queries = $this->answer_export_query( $responses );

		$result = Forms_Abilities::export_responses( array() );

		$this->assertSame( Forms_Abilities::EXPORT_MAX_FORMS + 2, $result['count'] );
		$this->assertCount( Forms_Abilities::EXPORT_MAX_FORMS, $result['forms'] );
		$this->assertSame( Forms_Abilities::EXPORT_MAX_FORMS + 1, $result['forms_total'], 'A response with no form must not count as a form.' );
		$this->assertNotContains( -1, array_column( $queries->getArrayCopy(), 'posts_per_page' ), 'The summary must not load every response.' );
	}

	public function test_export_responses_link_repeats_the_requested_filters() {
		wp_set_current_user( self::$user_id );
		$contact = (int) wp_insert_post( array( 'post_title' => 'Contact' ) );
		$this->answer_export_query( array( self::make_response( $contact ) ) );

		$result = Forms_Abilities::export_responses(
			array(
				'form_id'                => $contact,
				'status'                 => 'spam',
				'search'                 => 'invoice',
				'after'                  => '2026-10-01T00:00:00Z',
				'before'                 => '2026-11-01T00:00:00Z',
				'include_test_responses' => true,
			)
		);

		$query = array();
		wp_parse_str( (string) wp_parse_url( $result['download_url'], PHP_URL_QUERY ), $query );
		$this->assertSame(
			array(
				'status' => 'spam',
				'search' => 'invoice',
				'form'   => $contact,
				'after'  => '2026-10-01T00:00:00Z',
				'before' => '2026-11-01T00:00:00Z',
			),
			Response_Export_Link::resolve( $query['token'], self::$user_id )
		);
	}

	public function test_export_responses_queries_one_form_and_date_range() {
		wp_set_current_user( self::$user_id );
		$queries = $this->answer_export_query( array() );

		Forms_Abilities::export_responses(
			array(
				'form_id' => 12,
				'after'   => '2026-10-01T00:00:00Z',
				'before'  => '2026-11-01T00:00:00Z',
			)
		);

		$this->assertSame( 12, $queries[0]['post_parent'] );
		$this->assertSame(
			array(
				'after'  => '2026-10-01 00:00:00',
				'before' => '2026-11-01 00:00:00',
			),
			$queries[0]['date_query']
		);
	}

	public function test_export_responses_reads_dates_with_a_timezone_in_site_time() {
		wp_set_current_user( self::$user_id );
		update_option( 'timezone_string', 'Asia/Tokyo' );
		$queries = $this->answer_export_query( array() );

		Forms_Abilities::export_responses(
			array(
				'after'  => '2026-10-01T00:00:00Z',
				'before' => '2026-11-01T09:00:00+09:00',
			)
		);

		$this->assertSame(
			array(
				'after'  => '2026-10-01 09:00:00',
				'before' => '2026-11-01 09:00:00',
			),
			$queries[0]['date_query']
		);
	}

	public function test_export_responses_accepts_a_range_that_is_in_order_in_site_time() {
		wp_set_current_user( self::$user_id );
		update_option( 'timezone_string', 'Asia/Tokyo' );
		$this->answer_export_query( array() );

		$result = Forms_Abilities::export_responses(
			array(
				'after'  => '2026-10-01T05:00:00',
				'before' => '2026-10-01T00:00:00Z',
			)
		);

		$this->assertIsArray( $result );
	}

	public function test_export_with_a_search_term_stays_oldest_first() {
		$queries = $this->answer_export_query( array() );

		Contact_Form_Plugin::init()->get_export_feedback_ids( array( 'search' => 'invoice' ) );

		$this->assertSame( 'date', $queries[0]['orderby'], 'WP_Query sorts a search by relevance unless told otherwise.' );
		$this->assertSame( 'ASC', $queries[0]['order'] );
	}

	/**
	 * @dataProvider provide_test_response_inputs
	 *
	 * @param array $input    Ability input.
	 * @param bool  $excluded Whether the count and the file leave test responses out.
	 */
	#[DataProvider( 'provide_test_response_inputs' )]
	public function test_export_responses_counts_test_responses_only_when_the_file_has_them( $input, $excluded ) {
		wp_set_current_user( self::$user_id );
		$queries = $this->answer_export_query( array( self::make_response( 0 ) ) );

		$result = Forms_Abilities::export_responses( $input );

		$query = array();
		wp_parse_str( (string) wp_parse_url( $result['download_url'], PHP_URL_QUERY ), $query );
		$link = Response_Export_Link::resolve( $query['token'], self::$user_id );
		$this->assertSame( $excluded, ! empty( $queries[0]['meta_query'] ) );
		$this->assertSame( $excluded, ! empty( $link['exclude_test_responses'] ) );
	}

	/**
	 * Inputs and whether each leaves out form preview test responses.
	 */
	public static function provide_test_response_inputs() {
		return array(
			'default'  => array( array(), true ),
			'excluded' => array( array( 'include_test_responses' => false ), true ),
			'included' => array( array( 'include_test_responses' => true ), false ),
		);
	}

	/**
	 * @dataProvider provide_export_statuses
	 *
	 * @param array        $input       Ability input.
	 * @param string|array $post_status Expected query post status.
	 */
	#[DataProvider( 'provide_export_statuses' )]
	public function test_export_responses_queries_the_requested_folder( $input, $post_status ) {
		wp_set_current_user( self::$user_id );
		$queries = $this->answer_export_query( array() );

		Forms_Abilities::export_responses( $input );

		$this->assertEqualsCanonicalizing( $post_status, $queries[0]['post_status'] );
	}

	/**
	 * Folders and the post status each one queries.
	 */
	public static function provide_export_statuses() {
		return array(
			'no status' => array( array(), array( 'publish', 'draft' ) ),
			'inbox'     => array( array( 'status' => 'inbox' ), array( 'publish', 'draft' ) ),
			'spam'      => array( array( 'status' => 'spam' ), 'spam' ),
			'trash'     => array( array( 'status' => 'trash' ), 'trash' ),
		);
	}

	public function test_export_responses_with_no_matches_returns_no_link() {
		wp_set_current_user( self::$user_id );
		$this->answer_export_query( array() );

		$result = Forms_Abilities::export_responses( array() );

		$this->assertSame( 0, $result['count'] );
		$this->assertSame( array(), $result['forms'] );
		$this->assertNull( $result['download_url'] );
		$this->assertNull( $result['expires_at'] );
	}

	/**
	 * @dataProvider provide_bad_dates
	 *
	 * @param array  $input Ability input.
	 * @param string $code  Expected error code.
	 */
	#[DataProvider( 'provide_bad_dates' )]
	public function test_export_responses_rejects_bad_dates( $input, $code ) {
		wp_set_current_user( self::$user_id );

		$result = Forms_Abilities::export_responses( $input );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
	}

	/**
	 * Date inputs the ability must refuse.
	 */
	public static function provide_bad_dates() {
		return array(
			'unreadable after'   => array( array( 'after' => 'last month-ish' ), 'jetpack_forms_invalid_date' ),
			'unreadable before'  => array( array( 'before' => 'soonish' ), 'jetpack_forms_invalid_date' ),
			'range ends earlier' => array(
				array(
					'after'  => '2026-11-01T00:00:00Z',
					'before' => '2026-10-01T00:00:00Z',
				),
				'jetpack_forms_invalid_date_range',
			),
			'empty range'        => array(
				array(
					'after'  => '2026-11-01T00:00:00Z',
					'before' => '2026-11-01T00:00:00Z',
				),
				'jetpack_forms_invalid_date_range',
			),
		);
	}

	public function test_every_ability_opts_into_mcp_as_public_tool(): void {
		foreach ( Forms_Abilities::get_abilities() as $slug => $spec ) {
			$this->assertArrayHasKey( 'public', $spec['meta'], "{$slug} must declare meta.public." );
			$this->assertTrue( $spec['meta']['public'], "{$slug} must be marked public." );
			$this->assertTrue( $spec['meta']['show_in_rest'], "{$slug} must be exposed through the Abilities REST API." );
			$this->assertArrayHasKey( 'mcp', $spec['meta'], "{$slug} must publish meta.mcp." );
			$this->assertTrue( $spec['meta']['mcp']['public'], "{$slug} must opt into MCP." );
			$this->assertSame( 'tool', $spec['meta']['mcp']['type'], "{$slug} must be exposed as an MCP tool." );
		}
	}
}
