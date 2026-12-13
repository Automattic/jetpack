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
	 * Field blocks for the fields a form with none of its own shows visitors.
	 */
	const DEFAULT_FIELDS_MARKUP = '<!-- wp:jetpack/field-name {"label":"Name","required":true} /--><!-- wp:jetpack/field-email {"label":"Email","required":true} /--><!-- wp:jetpack/field-url {"label":"Website"} /--><!-- wp:jetpack/field-textarea {"label":"Message"} /-->';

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
		kses_remove_filters();
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( 'acme/container' ) ) {
			unregister_block_type( 'acme/container' );
		}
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
				'post_content' => wp_slash( $content ),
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
		$this->assertCount( 2, $result['fields'], 'Expected every jetpack/field-* block, with the default label of one that sets none.' );
		$this->assertSame( 'Name', $result['fields'][0]['label'] );
		$this->assertSame( 'text', $result['fields'][0]['type'] );
		$this->assertTrue( $result['fields'][0]['required'] );
		$this->assertSame( 'Consent', $result['fields'][1]['label'] );
		$this->assertSame( 'consent', $result['fields'][1]['type'] );
		$this->assertStringContainsString( 'post=' . $post_id, $result['edit_url'] );
	}

	/**
	 * Test get-form lists only the fields the form submits, with the label the form shows.
	 */
	public function test_get_form_lists_only_fields_the_form_submits() {
		$hidden  = '{"metadata":{"blockVisibility":false}}';
		$content = str_replace(
			'<!-- wp:jetpack/field-email {"label":"Email"} /-->',
			'<!-- wp:jetpack/field-email --><!-- wp:jetpack/label {"label":"Mail"} /--><!-- wp:jetpack/label {"label":"Email"} /--><!-- /wp:jetpack/field-email -->'
				. '<!-- wp:jetpack/field-text ' . $hidden . ' /-->'
				. '<!-- wp:group ' . $hidden . ' --><div class="wp-block-group"><!-- wp:jetpack/field-url /--></div><!-- /wp:group -->',
			self::form_markup( array(), self::FIELDS )
		) . '<!-- wp:jetpack/field-telephone {"label":"Phone"} /-->';
		$form_id = self::make_form( 'Contact', $content );

		$fields = Forms_Abilities::get_form( array( 'id' => $form_id ) )['fields'];

		$this->assertSame( array( 'Name', 'Email' ), array_column( $fields, 'label' ) );
	}

	/**
	 * Stored markup, the content sent, the labels update-form should report as added, and the markup it should store.
	 *
	 * @return array
	 */
	public static function provide_content_without_removals() {
		$settings = self::stored_settings();
		$fields   = '<!-- wp:jetpack/field-name {"label":"Name"} /--><!-- wp:jetpack/field-email {"label":"Email"} /-->';
		$company  = '<!-- wp:jetpack/field-text {"label":"Company","required":true} /-->';
		$button   = '<!-- wp:jetpack/button {"element":"button","text":"Send"} /-->';
		$step     = static function ( string $inner ): string {
			return '<!-- wp:jetpack/form-step -->' . $inner . '<!-- /wp:jetpack/form-step -->';
		};
		$steps    = static function ( string $inner ): string {
			return '<!-- wp:jetpack/form-step-container -->' . $inner . '<!-- /wp:jetpack/form-step-container -->';
		};

		return array(
			'added field'                       => array(
				self::form_holding( $settings, $fields ),
				self::form_holding( array(), $fields . $company ),
				array( 'Company' ),
				self::form_holding( $settings, $fields . $company ),
			),
			'field made required'               => array(
				self::form_holding( $settings, $fields ),
				self::form_holding( array(), str_replace( '"Name"}', '"Name","required":true}', $fields ) ),
				array(),
				self::form_holding( $settings, str_replace( '"Name"}', '"Name","required":true}', $fields ) ),
			),
			'fields grouped with a new button'  => array(
				self::form_holding( $settings, $fields ),
				self::form_holding( array(), self::in_group( $fields . $button ) ),
				array(),
				self::form_holding( $settings, self::in_group( $fields . $button ) ),
			),
			'step added to a multi-step form'   => array(
				self::form_holding( $settings, $steps( $step( $fields ) ) ),
				self::form_holding( array(), $steps( $step( $fields ) . $step( $company ) ) ),
				array( 'Company' ),
				self::form_holding( $settings, $steps( $step( $fields ) . $step( $company ) ) ),
			),
			'default fields written out'        => array(
				'<!-- wp:jetpack/contact-form {"to":"owner@example.com"} /-->',
				self::form_holding( array(), self::DEFAULT_FIELDS_MARKUP . $company ),
				array( 'Company' ),
				self::form_holding( array( 'to' => 'owner@example.com' ), self::DEFAULT_FIELDS_MARKUP . $company ),
			),
			'default subject field written out' => array(
				'<!-- wp:jetpack/contact-form {"show_subject":"yes"} /-->',
				self::form_holding( array(), self::DEFAULT_FIELDS_MARKUP . '<!-- wp:jetpack/field-text {"label":"Subject"} /-->' ),
				array(),
				self::form_holding( array( 'show_subject' => 'yes' ), self::DEFAULT_FIELDS_MARKUP . '<!-- wp:jetpack/field-text {"label":"Subject"} /-->' ),
			),
			'choice renumbered'                 => array(
				self::form_holding( $settings, $fields . '<!-- wp:jetpack/field-select {"label":"Pick","options":["007","1.0"]} /-->' ),
				self::form_holding( array(), $fields . '<!-- wp:jetpack/field-select {"label":"Pick","options":["7","1"]} /-->' ),
				array(),
				self::form_holding( $settings, $fields . '<!-- wp:jetpack/field-select {"label":"Pick","options":["7","1"]} /-->' ),
			),
			'form whose message is a shortcode' => array(
				self::form_holding( array( 'customThankyouMessage' => 'See [contact-form] next time.' ), $fields ),
				self::form_holding( array(), $fields . $company ),
				array( 'Company' ),
				self::form_holding( array( 'customThankyouMessage' => 'See [contact-form] next time.' ), $fields . $company ),
			),
			'content with a message of its own' => array(
				self::form_holding( $settings, $fields ),
				self::form_holding( array(), $fields . $company ),
				array( 'Company' ),
				self::form_holding( $settings + array( 'subject' => 'New lead' ), $fields . $company ),
				array( 'subject' => 'New lead' ),
			),
		);
	}

	/**
	 * Test update-form saves content that removes no field without confirm, and keeps the form block's settings.
	 *
	 * @dataProvider provide_content_without_removals
	 *
	 * @param string   $stored                Markup the form starts with.
	 * @param string   $content               Content sent.
	 * @param string[] $expected_fields_added Labels update-form should report as added.
	 * @param string   $expected_markup       Block markup the form should store.
	 * @param array    $settings              Settings sent with the content.
	 */
	#[DataProvider( 'provide_content_without_removals' )]
	public function test_update_form_saves_content_without_confirm( string $stored, string $content, array $expected_fields_added, string $expected_markup, array $settings = array() ) {
		$form_id = self::make_form( 'Contact', $stored );

		$result = $this->ability( 'jetpack-forms/update-form' )->execute( self::content_args( $form_id, $content ) + $settings );

		$this->assertStoredMarkup( $expected_markup, $form_id );
		$this->assertSame( $expected_fields_added, $result['fields_added'] );
		$this->assertSame( array(), $result['fields_removed'] );
		$this->assertSame( Forms_Abilities::get_form( array( 'id' => $form_id ) )['modified'], $result['modified'] );
	}

	/**
	 * Stored markup, the content sent, and the labels update-form should report as removed and as added.
	 *
	 * @return array
	 */
	public static function provide_content_with_removals() {
		$stored = self::form_markup( self::stored_settings(), self::FIELDS );

		return array(
			'field removed'                   => array( $stored, self::form_markup( array(), array( 'name:Name' ) ), array( 'Email' ), array() ),
			'field renamed'                   => array( $stored, self::form_markup( array(), array( 'name:Name', 'email:Work email' ) ), array( 'Email' ), array( 'Work email' ) ),
			'field retyped'                   => array( $stored, self::form_markup( array(), array( 'name:Name', 'text:Email' ) ), array( 'Email' ), array( 'Email' ) ),
			'one of two fields with one name' => array( self::form_markup( array(), array( 'text:Notes', 'text:Notes' ) ), self::form_markup( array(), array( 'text:Notes' ) ), array( 'Notes' ), array() ),
			'field hidden everywhere'         => array(
				$stored,
				self::form_holding( array(), '<!-- wp:jetpack/field-name {"label":"Name"} /--><!-- wp:jetpack/field-email {"label":"Email","metadata":{"blockVisibility":false}} /-->' ),
				array( 'Email' ),
				array(),
			),
			'group hidden on every screen'    => array(
				$stored,
				self::form_holding( array(), '<!-- wp:jetpack/field-name {"label":"Name"} /--><!-- wp:group {"metadata":{"blockVisibility":{"viewport":{"mobile":false,"tablet":false,"desktop":false}}}} --><div class="wp-block-group"><!-- wp:jetpack/field-email {"label":"Email"} /--></div><!-- /wp:group -->' ),
				array( 'Email' ),
				array(),
			),
			'default field left out'          => array( '<!-- wp:jetpack/contact-form /-->', self::form_markup( array(), array( 'name:Name', 'email:Email', 'textarea:Message' ) ), array( 'Website' ), array() ),
		);
	}

	/**
	 * Test update-form removes, renames or retypes fields only once confirmed, and keeps the form block's settings.
	 *
	 * @dataProvider provide_content_with_removals
	 *
	 * @param string   $stored  Markup the form starts with.
	 * @param string   $content Content sent.
	 * @param string[] $removed Labels update-form should report as removed.
	 * @param string[] $added   Labels update-form should report as added.
	 */
	#[DataProvider( 'provide_content_with_removals' )]
	public function test_update_form_removes_fields_only_once_confirmed( string $stored, string $content, array $removed, array $added ) {
		$form_id = self::make_form( 'Contact', $stored );
		$args    = self::content_args( $form_id, $content );

		$refused = Forms_Abilities::update_form( $args );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
		$applied = Forms_Abilities::update_form( $args + array( 'confirm' => true ) );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'confirmation_required', $refused->get_error_code() );
		$this->assertSame( $removed, $refused->get_error_data()['fields_removed'] );
		$this->assertSame( $removed, $applied['fields_removed'] );
		$this->assertSame( $added, $applied['fields_added'] );
		$this->assertSame( parse_blocks( $stored )[0]['attrs'], self::stored_form_attributes( $form_id ) );
		$this->assertSame( parse_blocks( $content )[0]['innerBlocks'], parse_blocks( self::stored_content( $form_id ) )[0]['innerBlocks'] );
	}

	/**
	 * Changes update-form applies without confirm, the markup it should store, and the markup the form starts with
	 * when not the default.
	 *
	 * @return array
	 */
	public static function provide_updates_without_confirm() {
		$stored = self::form_markup( self::stored_settings(), self::FIELDS );

		return array(
			'title'    => array( array( 'title' => 'Get in touch' ), $stored ),
			'messages' => array(
				array(
					'subject'           => 'New lead',
					'thank_you_heading' => 'Thanks!',
					'thank_you_message' => '',
				),
				self::form_markup(
					self::stored_settings() + array(
						'subject'               => 'New lead',
						'customThankyouHeading' => 'Thanks!',
					),
					self::FIELDS
				),
				self::form_markup( self::stored_settings() + array( 'customThankyouMessage' => 'See you soon.' ), self::FIELDS ),
			),
		);
	}

	/**
	 * Test update-form applies changes that remove nothing without confirm.
	 *
	 * @dataProvider provide_updates_without_confirm
	 *
	 * @param array       $changes         Ability input besides the ID.
	 * @param string      $expected_markup Block markup the form should store.
	 * @param string|null $stored          Markup the form starts with; null for the default.
	 */
	#[DataProvider( 'provide_updates_without_confirm' )]
	public function test_update_form_applies_changes_without_confirm( array $changes, string $expected_markup, ?string $stored = null ) {
		$form_id = self::make_form( 'Contact', $stored ?? self::form_markup( self::stored_settings(), self::FIELDS ) );

		$result = $this->ability( 'jetpack-forms/update-form' )->execute( array( 'id' => $form_id ) + $changes );

		$post = get_post( $form_id );
		$this->assertSame( $changes['title'] ?? 'Contact', $post->post_title );
		$this->assertStoredMarkup( $expected_markup, $form_id );
		$this->assertSame( $post->post_title, $result['title'] );
		$this->assertSame( array( 'Name', 'Email' ), array_column( $result['fields'], 'label' ) );
		$this->assertSame( array(), $result['fields_added'] );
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
		$form    = self::form_markup( array(), self::FIELDS );
		$close   = '<!-- /wp:jetpack/contact-form -->';
		$holding = static function ( string $inner ) use ( $form, $close ): array {
			return array( 'content' => str_replace( $close, $inner . $close, $form ) );
		};

		return array(
			'missing id'                                  => array(
				array(
					'id'    => null,
					'title' => 'Get in touch',
				),
				'missing_id',
				array(),
			),
			'nothing to change'                           => array( array( 'confirm' => true ), 'missing_changes', array() ),
			'unknown form'                                => array(
				array(
					'id'    => 999999,
					'title' => 'Get in touch',
				),
				'rest_post_invalid_id',
				array(),
			),
			'two stored form blocks'                      => array( array( 'subject' => 'New lead' ), 'unsupported_form', array(), $form . $form ),
			'setting without a form'                      => array(
				array(
					'notification_email' => 'someone@example.net',
					'confirm'            => true,
				),
				'unsupported_form',
				array( 'block editor' ),
				'<!-- wp:paragraph --><p>Closed.</p><!-- /wp:paragraph -->',
			),
			'content for a form showing another form'     => array( array( 'content' => $form ), 'unsupported_form', array( 'block editor' ), self::form_markup( array( 'ref' => 12 ), self::FIELDS ) ),
			'content with a setting on the form block'    => array( array( 'content' => self::form_markup( array( 'to' => 'someone@example.net' ), self::FIELDS ) ), 'invalid_content', array( 'notification email' ) ),
			'content with two form blocks'                => array( array( 'content' => $form . $form ), 'invalid_content', array() ),
			'content with text outside the form'          => array( array( 'content' => 'Hello' . $form ), 'invalid_content', array() ),
			'content without a form'                      => array( array( 'content' => '<!-- wp:paragraph --><p>Closed.</p><!-- /wp:paragraph -->' ), 'invalid_content', array() ),
			'content with a form inside the form'         => array( $holding( self::form_markup( array(), array( 'text:Notes' ) ) ), 'invalid_content', array() ),
			'content with a synced pattern'               => array( $holding( '<!-- wp:block {"ref":12} /-->' ), 'invalid_content', array() ),
			'content with a template part'                => array( $holding( '<!-- wp:template-part {"slug":"form-extra"} /-->' ), 'invalid_content', array() ),
			'content with a field block the site lacks'   => array( $holding( '<!-- wp:jetpack/field-phone {"label":"Phone"} /-->' ), 'invalid_content', array( 'jetpack/field-phone' ) ),
			'content with a block forms cannot hold'      => array( $holding( '<!-- wp:archives --><!-- wp:jetpack/field-text {"label":"Notes"} /--><!-- /wp:archives -->' ), 'invalid_content', array( 'core/archives' ) ),
			'content with a form shortcode'               => array( $holding( '<!-- wp:paragraph --><p>[contact-form to="someone@example.net"][/contact-form]</p><!-- /wp:paragraph -->' ), 'invalid_content', array() ),
			'subject on a form with a pattern in a field' => array( array( 'subject' => 'New lead' ), 'unsupported_form', array( 'block editor' ), '<!-- wp:jetpack/contact-form --><!-- wp:jetpack/field-text {"label":"Notes"} --><!-- wp:block {"ref":12} /--><!-- /wp:jetpack/field-text --><!-- /wp:jetpack/contact-form -->' ),
			'content with no fields'                      => array( array( 'content' => self::form_markup( array(), array() ) ), 'no_fields_left', array( 'at least one field' ) ),
			'content with no fields for a form showing the default ones' => array( array( 'content' => self::form_holding( array(), '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->' ) ), 'no_fields_left', array( 'no fields of its own' ), '<!-- wp:jetpack/contact-form /-->' ),
			'email changed on a shortcode form'           => array(
				array(
					'notification_email' => 'new@example.net',
					'confirm'            => true,
				),
				'unsupported_form',
				array( 'block editor' ),
				'<!-- wp:jetpack/contact-form -->[contact-form to="owner@example.com"][contact-field label="Name" type="name" /][/contact-form]<!-- /wp:jetpack/contact-form -->',
			),
			'subject on a form with a pattern'            => array(
				array( 'subject' => 'New lead' ),
				'unsupported_form',
				array( 'block editor' ),
				str_replace( '<!-- /wp:jetpack/contact-form -->', '<!-- wp:block {"ref":12} /--><!-- /wp:jetpack/contact-form -->', $form ),
			),
			'subject on a form with a template part'      => array(
				array( 'subject' => 'New lead' ),
				'unsupported_form',
				array( 'block editor' ),
				str_replace( '<!-- /wp:jetpack/contact-form -->', '<!-- wp:template-part {"slug":"form-extra"} /--><!-- /wp:jetpack/contact-form -->', $form ),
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
		if ( 'missing_id' !== $expected_code && 'rest_post_invalid_id' !== $expected_code ) {
			$this->assertSame( 400, $result->get_error_data()['status'] );
		}
		foreach ( $expected_names as $name ) {
			$this->assertStringContainsString( $name, $result->get_error_message() );
		}
		$this->assertSame( 'Contact', get_post( $form_id )->post_title );
		$this->assertSame( $original, self::stored_content( $form_id ) );
	}

	/**
	 * A core block the editor allows in a form must be one content may add.
	 */
	public function test_update_form_content_blocks_cover_the_editor_list() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local source file.
		$source = file_get_contents( dirname( __DIR__, 3 ) . '/src/blocks/shared/util/constants.js' );
		$this->assertSame( 1, preg_match( '/export const CORE_BLOCKS = \[(.*?)\]/s', $source, $list ) );
		preg_match_all( "#'(core/[a-z-]+)'#", $list[1], $names );

		$this->assertNotEmpty( $names[1] );
		$this->assertSame( array(), array_values( array_diff( $names[1], Forms_Abilities::CONTENT_CORE_BLOCKS ) ) );
	}

	/**
	 * Each setting update-form changes, with a value to change it to.
	 *
	 * @return array
	 */
	public static function provide_setting_changes() {
		return array(
			'notification email' => array( 'notification_email', 'new@example.net' ),
			'email list'         => array( 'notification_email', 'new@example.net, team@example.org' ),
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
		$stored  = self::form_markup( self::stored_settings(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );
		$before  = self::stored_settings()['to'];
		$args    = array(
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
		$this->assertStringContainsString( $before, $refused->get_error_message() );
		$this->assertStringContainsString( $value, $refused->get_error_message() );
		$this->assertSame( array( $setting ), $applied['changed_settings'] );
		$this->assertSame( $value, self::stored_form_attributes( $form_id )['to'] );
	}

	/**
	 * Stored contact-form attributes, with update-form input that resends what they already hold.
	 *
	 * @return array
	 */
	public static function provide_stored_settings_resent() {
		return array(
			'nothing set'   => array( array(), array( 'notification_email' => '' ) ),
			'every setting' => array( self::stored_settings(), array( 'notification_email' => 'owner@example.com' ) ),
			'messages'      => array(
				self::stored_messages(),
				array(
					'subject'           => 'New lead',
					'thank_you_heading' => 'Thanks!',
					'thank_you_message' => 'See you soon.',
				),
			),
		);
	}

	/**
	 * Test update-form reports the messages it changes, and none it leaves as they are.
	 */
	public function test_update_form_reports_changed_messages() {
		$form_id = self::make_form( 'Contact', self::form_markup( self::stored_messages(), self::FIELDS ) );

		$result = Forms_Abilities::update_form(
			array(
				'id'                => $form_id,
				'subject'           => 'New lead',
				'thank_you_heading' => 'Welcome!',
				'thank_you_message' => '',
			)
		);

		$this->assertSame( array( 'thank_you_heading', 'thank_you_message' ), $result['changed_settings'] );
	}

	/**
	 * Roles, and whether get-form shows them the notification email.
	 *
	 * @return array
	 */
	public static function provide_settings_readers() {
		return array(
			'administrator' => array( 'administrator', true ),
			'editor'        => array( 'editor', false ),
		);
	}

	/**
	 * Test get-form returns the messages, and the notification email only to those who can change it.
	 *
	 * @dataProvider provide_settings_readers
	 *
	 * @param string $role       Role of the user asking.
	 * @param bool   $sees_email Whether get-form should return the notification email.
	 */
	#[DataProvider( 'provide_settings_readers' )]
	public function test_get_form_returns_settings( string $role, bool $sees_email ) {
		$form_id = self::make_form( 'Contact', self::form_markup( self::stored_settings() + self::stored_messages(), self::FIELDS ) );
		wp_set_current_user( 'administrator' === $role ? self::$user_id : self::$editor_user_id );

		$result = Forms_Abilities::get_form( array( 'id' => $form_id ) );

		$messages = array(
			'subject'           => 'New lead',
			'thank_you_heading' => 'Thanks!',
			'thank_you_message' => 'See you soon.',
		);
		$this->assertSame( $sees_email ? $messages + array( 'notification_email' => 'owner@example.com' ) : $messages, $result['settings'] );
	}

	/**
	 * Test get-form returns the form's markup without the form block's attributes, which say where responses go.
	 */
	public function test_get_form_returns_markup_without_the_form_block_attributes() {
		$form_id = self::make_form( 'Contact', self::form_markup( self::stored_settings() + array( 'webhooks' => array( array( 'url' => 'https://example.com/hook' ) ) ), self::FIELDS ) );

		$this->assertSame( self::form_markup( array(), self::FIELDS ), Forms_Abilities::get_form( array( 'id' => $form_id ) )['content'] );
	}

	/**
	 * Test get-form returns no settings or markup for a form that shows another form.
	 */
	public function test_get_form_returns_no_settings_or_markup_for_a_form_showing_another_form() {
		wp_set_current_user( self::$user_id );
		$form_id = self::make_form( 'Contact', '<!-- wp:jetpack/contact-form {"ref":123} /-->' );

		$result = Forms_Abilities::get_form( array( 'id' => $form_id ) );

		$this->assertNull( $result['settings'] );
		$this->assertNull( $result['content'] );
	}

	/**
	 * Test get-form returns empty settings for a form that sets none.
	 */
	public function test_get_form_returns_empty_settings_for_a_form_setting_none() {
		wp_set_current_user( self::$user_id );
		$form_id = self::make_form( 'Contact', self::form_markup( array(), self::FIELDS ) );

		$result = Forms_Abilities::get_form( array( 'id' => $form_id ) );

		$this->assertSame(
			array(
				'subject'            => '',
				'thank_you_heading'  => '',
				'thank_you_message'  => '',
				'notification_email' => '',
			),
			$result['settings']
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
			'notification email' => array(
				array( 'to' => 'owner@example.com' ),
				'notification_email',
				array(),
				'from owner@example.com to the default address: the author of the page showing the form, or else the site admin email.',
			),
		);
	}

	/**
	 * Test an empty setting puts the form back on its default: the site's own address.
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
			'email that is not an address' => array( array( 'notification_email' => 'owner at example.com' ), 'invalid_notification_email' ),
			'list with a bad address'      => array( array( 'notification_email' => 'owner@example.com, owner at example.com' ), 'invalid_notification_email' ),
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

		$this->assertSame( 'ability_invalid_permissions', $ability->execute( $args )->get_error_code() );
		$this->assertSame( 'rest_forbidden_context', Forms_Abilities::update_form( $args )->get_error_code() );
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
		$content .= '<!-- wp:jetpack/field-radio --><!-- wp:jetpack/label {"label":"Size"} /-->';
		$content .= '<!-- wp:jetpack/options --><!-- wp:jetpack/option {"label":"Small"} /--><!-- wp:jetpack/option {"label":" "} /--><!-- wp:jetpack/option {"label":"0"} /--><!-- wp:jetpack/option {"label":"Large"} /--><!-- /wp:jetpack/options -->';
		$content .= '<!-- /wp:jetpack/field-radio -->';
		$content .= '<!-- /wp:jetpack/contact-form -->';

		$post_id = self::make_form( 'Modern Form', $content );

		$result = Forms_Abilities::get_form( array( 'id' => $post_id ) );

		$this->assertCount( 3, $result['fields'], 'Every field should be extracted from inner-block label structure.' );
		$this->assertSame( 'Full name', $result['fields'][0]['label'] );
		$this->assertSame( 'text', $result['fields'][0]['type'] );
		$this->assertTrue( $result['fields'][0]['required'] );
		$this->assertSame( 'Enter your name', $result['fields'][0]['placeholder'] );
		$this->assertSame( 'Use your legal name.', $result['fields'][0]['help_text'] );
		$this->assertSame( 'Email', $result['fields'][1]['label'] );
		$this->assertSame( 'email', $result['fields'][1]['type'] );
		$this->assertFalse( $result['fields'][1]['required'] );
		$this->assertSame( array( 'Small', 'Large' ), $result['fields'][2]['options'] );
	}

	/**
	 * Test update-form changes the title of a form that holds 2 form blocks, since that edits no block.
	 */
	public function test_update_form_changes_the_title_of_a_form_with_two_form_blocks() {
		$stored  = self::form_markup( array(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored . $stored );

		$result = Forms_Abilities::update_form(
			array(
				'id'    => $form_id,
				'title' => 'Get in touch',
			)
		);

		$this->assertSame( 'Get in touch', $result['title'] );
		$this->assertSame( $stored . $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Changes to a form made after the caller read it, or sent without saying when it was read.
	 *
	 * @return array
	 */
	public static function provide_stale_requests() {
		$content = self::form_markup( array(), array( 'name:Name', 'email:Email', 'text:Company' ) );
		return array(
			'content without modified'     => array( array( 'content' => $content ) ),
			'content with an old modified' => array(
				array(
					'content'  => $content,
					'modified' => '2020-01-01T00:00:00',
				),
			),
			'setting with an old modified' => array(
				array(
					'subject'  => 'New lead',
					'modified' => '2020-01-01T00:00:00',
				),
			),
		);
	}

	/**
	 * Test update-form refuses a change built on a copy of the form older than the stored one.
	 *
	 * @dataProvider provide_stale_requests
	 *
	 * @param array $input Ability input besides the ID.
	 */
	#[DataProvider( 'provide_stale_requests' )]
	public function test_update_form_refuses_a_change_to_a_form_changed_since_it_was_read( array $input ) {
		$stored  = self::form_markup( self::stored_settings(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );

		$result = Forms_Abilities::update_form( array( 'id' => $form_id ) + $input );

		$this->assertSame( 'stale_content', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Test update-form accepts the content get-form returned sent back unchanged, and saves nothing.
	 */
	public function test_update_form_accepts_stored_content_resent() {
		$stored  = self::form_markup( self::stored_settings(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );

		$result = Forms_Abilities::update_form(
			array(
				'id'      => $form_id,
				'content' => Forms_Abilities::get_form( array( 'id' => $form_id ) )['content'],
			)
		);

		$this->assertSame( array(), $result['fields_removed'] );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Test update-form saves a setting sent with the unchanged content of a form that shows the default fields.
	 */
	public function test_update_form_accepts_stored_content_resent_for_a_form_showing_default_fields() {
		$form_id = self::make_form( 'Contact', Forms_Abilities::DEFAULT_FORM_CONTENT );

		$result = Forms_Abilities::update_form( self::content_args( $form_id, Forms_Abilities::get_form( array( 'id' => $form_id ) )['content'] ) + array( 'subject' => 'New lead' ) );

		$this->assertIsArray( $result );
		$this->assertSame( 'New lead', self::stored_form_attributes( $form_id )['subject'] );
	}

	/**
	 * Test update-form treats the stored notification email, spaced differently, as unchanged.
	 */
	public function test_update_form_accepts_the_stored_notification_email_spaced_differently() {
		$stored  = self::form_markup( array( 'to' => 'owner@example.com,team@example.org' ), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );

		$result = Forms_Abilities::update_form(
			array(
				'id'                 => $form_id,
				'notification_email' => 'owner@example.com, team@example.org',
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( array(), $result['changed_settings'] );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Test get-form lists the choices of an image-select field, which sit in their own kind of options block.
	 */
	public function test_get_form_lists_the_choices_of_an_image_select_field() {
		$form_id = self::make_form( 'Contact', self::form_holding( array(), '<!-- wp:jetpack/field-image-select --><!-- wp:jetpack/label {"label":"Pick a style"} /--><!-- wp:jetpack/fieldset-image-options --><!-- wp:jetpack/input-image-option {"label":"Modern"} --><!-- wp:image /--><!-- /wp:jetpack/input-image-option --><!-- wp:jetpack/input-image-option {"label":"Classic"} --><!-- wp:image /--><!-- /wp:jetpack/input-image-option --><!-- /wp:jetpack/fieldset-image-options --><!-- /wp:jetpack/field-image-select -->' ) );

		$fields = Forms_Abilities::get_form( array( 'id' => $form_id ) )['fields'];

		$this->assertSame( array( 'Modern', 'Classic' ), $fields[0]['options'] );
	}

	/**
	 * Test get-form lists fields inside another plugin's container block that has a render callback.
	 */
	public function test_get_form_lists_fields_inside_a_dynamic_container_block() {
		register_block_type(
			'acme/container',
			array(
				'render_callback' => static function ( $attributes, $content ) {
					return $content;
				},
			)
		);
		$form_id = self::make_form( 'Contact', self::form_holding( array(), '<!-- wp:acme/container --><!-- wp:jetpack/field-name {"label":"Name"} /--><!-- wp:jetpack/field-email {"label":"Email"} /--><!-- /wp:acme/container -->' ) );

		$fields = Forms_Abilities::get_form( array( 'id' => $form_id ) )['fields'];

		$this->assertSame( array( 'Name', 'Email' ), array_column( $fields, 'label' ) );
	}

	/**
	 * Test update-form stores content as the site's save filter leaves it, with the form block's settings intact.
	 */
	public function test_update_form_stores_content_as_the_save_filter_leaves_it() {
		$form_id = self::make_form( 'Contact', self::form_markup( self::stored_settings(), self::FIELDS ) );
		$content = str_replace( '<!-- /wp:jetpack/contact-form -->', '<!-- wp:paragraph --><p onclick="go()">Hi</p><!-- /wp:paragraph --><!-- /wp:jetpack/contact-form -->', self::form_markup( array(), self::FIELDS ) );
		kses_init_filters();

		$result = Forms_Abilities::update_form( self::content_args( $form_id, $content ) );

		$this->assertIsArray( $result );
		$this->assertStringContainsString( '<p>Hi</p>', self::stored_content( $form_id ) );
		$this->assertSame( self::stored_settings(), self::stored_form_attributes( $form_id ) );
	}

	/**
	 * Test get-form lists no default fields for a form whose fields may come from a synced pattern.
	 */
	public function test_get_form_lists_no_default_fields_for_a_form_holding_a_synced_pattern() {
		$form_id = self::make_form( 'Contact', '<!-- wp:jetpack/contact-form --><!-- wp:block {"ref":12} /--><!-- /wp:jetpack/contact-form -->' );

		$result = Forms_Abilities::get_form( array( 'id' => $form_id ) );

		$this->assertSame( array(), $result['fields'] );
	}

	/**
	 * Test get-form lists the default fields a form with none of its own shows.
	 */
	public function test_get_form_lists_the_default_fields_of_a_form_without_fields() {
		$form_id = self::make_form( 'Contact', '<!-- wp:jetpack/contact-form /-->' );

		$result = Forms_Abilities::get_form( array( 'id' => $form_id ) );

		$this->assertSame( array( 'Name', 'Email', 'Website', 'Message' ), array_column( $result['fields'], 'label' ) );
	}

	/**
	 * Forms of unusual shapes, whose messages and notification email update-form changes without touching their blocks.
	 *
	 * @return array
	 */
	public static function provide_forms_taking_settings_only() {
		$form = self::form_markup( array(), self::FIELDS );
		return array(
			'multi-step form'              => array( str_replace( '<!-- wp:jetpack/field-name', '<!-- wp:jetpack/form-step-container /--><!-- wp:jetpack/field-name', $form ) ),
			'form holding an image'        => array( str_replace( '<!-- /wp:jetpack/contact-form -->', '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.com/a.png" alt=""/></figure><!-- /wp:image --><!-- /wp:jetpack/contact-form -->', $form ) ),
			'field hidden on some devices' => array( str_replace( '<!-- wp:jetpack/field-name {"label":"Name"} /-->', '<!-- wp:jetpack/field-name {"label":"Name","metadata":{"blockVisibility":{"viewport":{"mobile":false}}}} /-->', $form ) ),
			'default subject field'        => array( '<!-- wp:jetpack/contact-form {"show_subject":"yes"} /-->' ),
			'message holding a shortcode'  => array( self::form_markup( array( 'customThankyouMessage' => 'See [contact-form] next time.' ), self::FIELDS ) ),
			'text naming a shortcode'      => array( str_replace( '<!-- /wp:jetpack/contact-form -->', '<!-- wp:paragraph --><p>Type [contact-form in a page.</p><!-- /wp:paragraph --><!-- /wp:jetpack/contact-form -->', $form ) ),
		);
	}

	/**
	 * Test update-form changes the messages and notification email of a form of an unusual shape, and nothing else.
	 *
	 * @dataProvider provide_forms_taking_settings_only
	 *
	 * @param string $stored Stored form markup.
	 */
	#[DataProvider( 'provide_forms_taking_settings_only' )]
	public function test_update_form_changes_settings_without_touching_the_blocks( string $stored ) {
		$form_id = self::make_form( 'Contact', $stored );

		$result = Forms_Abilities::update_form(
			array(
				'id'                 => $form_id,
				'subject'            => 'New lead',
				'thank_you_message'  => 'Thanks!',
				'notification_email' => 'team@example.org',
				'confirm'            => true,
			)
		);

		$this->assertSame( array( 'subject', 'thank_you_message', 'notification_email' ), $result['changed_settings'] );
		$attrs = self::stored_form_attributes( $form_id );
		$this->assertSame( array( 'New lead', 'Thanks!', 'team@example.org' ), array( $attrs['subject'], $attrs['customThankyouMessage'], $attrs['to'] ) );
		$this->assertSame( parse_blocks( $stored )[0]['innerBlocks'], parse_blocks( self::stored_content( $form_id ) )[0]['innerBlocks'] );
	}

	/**
	 * Test get-form lists the Subject field a form's show_subject attribute adds to the default fields.
	 */
	public function test_get_form_lists_the_default_subject_field() {
		$form_id = self::make_form( 'Contact', '<!-- wp:jetpack/contact-form {"show_subject":"yes"} /-->' );

		$result = Forms_Abilities::get_form( array( 'id' => $form_id ) );

		$this->assertSame( array( 'Name', 'Email', 'Website', 'Subject', 'Message' ), array_column( $result['fields'], 'label' ) );
		$this->assertSame( 'text', $result['fields'][3]['type'] );
	}

	/**
	 * Forms that render no fields of their own, so visitors see the default fields.
	 *
	 * @return array
	 */
	public static function provide_forms_showing_default_fields() {
		$hidden = '{"metadata":{"blockVisibility":false}}';
		$button = '<!-- wp:jetpack/button {"element":"button","text":"Submit"} /-->';
		return array(
			'only field hidden everywhere'  => array( '<!-- wp:jetpack/contact-form --><!-- wp:jetpack/field-text {"label":"Company","metadata":{"blockVisibility":false}} /--><!-- /wp:jetpack/contact-form -->' ),
			'hidden group holds the button' => array( '<!-- wp:jetpack/contact-form --><!-- wp:group ' . $hidden . ' --><div class="wp-block-group"><!-- wp:jetpack/field-text {"label":"Company"} /-->' . $button . '</div><!-- /wp:group --><!-- /wp:jetpack/contact-form -->' ),
			'image and no fields'           => array( '<!-- wp:jetpack/contact-form --><!-- wp:image --><figure class="wp-block-image"><img src="https://example.com/a.png" alt=""/></figure><!-- /wp:image -->' . $button . '<!-- /wp:jetpack/contact-form -->' ),
		);
	}

	/**
	 * Test get-form lists the default fields of a form that renders no fields of its own.
	 *
	 * @dataProvider provide_forms_showing_default_fields
	 *
	 * @param string $content Stored form markup.
	 */
	#[DataProvider( 'provide_forms_showing_default_fields' )]
	public function test_get_form_lists_the_default_fields_of_a_form_rendering_none( string $content ) {
		$form_id = self::make_form( 'Contact', $content );

		$result = Forms_Abilities::get_form( array( 'id' => $form_id ) );

		$this->assertSame( array( 'Name', 'Email', 'Website', 'Message' ), array_column( $result['fields'], 'label' ) );
	}

	/**
	 * Test update-form counts a field as removed when content moves it into a block that prints nothing it holds.
	 */
	public function test_update_form_counts_a_field_inside_a_block_that_drops_it_as_removed() {
		$stored  = self::form_markup( array(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );
		$content = self::form_holding( array(), '<!-- wp:jetpack/field-name {"label":"Name"} /--><!-- wp:jetpack/button --><!-- wp:jetpack/field-email {"label":"Email"} /--><!-- /wp:jetpack/button -->' );

		$result = Forms_Abilities::update_form( self::content_args( $form_id, $content ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'confirmation_required', $result->get_error_code() );
		$this->assertSame( array( 'Email' ), $result->get_error_data()['fields_removed'] );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Test update-form refuses a form in the trash, so it cannot put one back in front of visitors.
	 */
	public function test_update_form_refuses_a_form_in_the_trash() {
		$form_id = self::make_form( 'Contact', self::form_markup( array(), self::FIELDS ) );
		wp_trash_post( $form_id );

		$result = Forms_Abilities::update_form(
			array(
				'id'     => $form_id,
				'status' => 'publish',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'form_in_trash', $result->get_error_code() );
		$this->assertSame( 'trash', get_post_status( $form_id ) );
	}

	/**
	 * Test update-form answers a call that changes nothing while the form is open in the block editor.
	 */
	public function test_update_form_accepts_stored_settings_resent_while_the_form_is_being_edited() {
		$form_id = self::make_form( 'Contact', self::form_markup( array( 'subject' => 'Hi' ), self::FIELDS ) );
		update_post_meta( $form_id, '_edit_lock', time() . ':' . self::$subscriber_user_id );

		$result = Forms_Abilities::update_form(
			array(
				'id'      => $form_id,
				'subject' => 'Hi',
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( array(), $result['changed_settings'] );
		$this->assertArrayNotHasKey( 'notice', $result );
	}

	/**
	 * The form's stored status, the status sent if any, and whether the lock is on the page the form was made on.
	 *
	 * @return array
	 */
	public static function provide_locked_forms_that_save() {
		return array(
			'published form'             => array( 'publish', null, false ),
			'draft form being published' => array( 'draft', 'publish', false ),
			'draft form, page locked'    => array( 'draft', null, true ),
		);
	}

	/**
	 * Test update-form saves a form that is open in the block editor, and says the editor needs a reload.
	 *
	 * @dataProvider provide_locked_forms_that_save
	 *
	 * @param string      $stored_status Status the form starts with.
	 * @param string|null $status        Status sent, if any.
	 * @param bool        $lock_page     Whether the lock is on the page the form was made on.
	 */
	#[DataProvider( 'provide_locked_forms_that_save' )]
	public function test_update_form_saves_a_form_being_edited_with_a_notice( string $stored_status, ?string $status, bool $lock_page ) {
		$form_id = self::make_form( 'Contact', self::form_markup( array(), self::FIELDS ), $stored_status );
		$page_id = (int) wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Contact us',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $form_id, Contact_Form::SOURCE_META_KEY, $page_id );
		update_post_meta( $lock_page ? $page_id : $form_id, '_edit_lock', time() . ':' . self::$user_id );

		$result = Forms_Abilities::update_form(
			array_filter(
				array(
					'id'     => $form_id,
					'title'  => 'Get in touch',
					'status' => $status,
				)
			)
		);

		$this->assertSame( 'Get in touch', get_post( $form_id )->post_title );
		$this->assertStringContainsString( 'reload', $result['notice'] );
	}

	/**
	 * The form's stored status and the status sent, if any.
	 *
	 * @return array
	 */
	public static function provide_locked_drafts() {
		return array(
			'draft form'             => array( 'draft', null ),
			'form being unpublished' => array( 'publish', 'draft' ),
		);
	}

	/**
	 * Test update-form refuses a form that stays or becomes a draft while it is open in the block editor.
	 *
	 * @dataProvider provide_locked_drafts
	 *
	 * @param string      $stored_status Status the form starts with.
	 * @param string|null $status        Status sent, if any.
	 */
	#[DataProvider( 'provide_locked_drafts' )]
	public function test_update_form_refuses_a_draft_form_being_edited( string $stored_status, ?string $status ) {
		$form_id = self::make_form( 'Contact', self::form_markup( array(), self::FIELDS ), $stored_status );
		update_post_meta( $form_id, '_edit_lock', time() . ':' . self::$user_id );

		$result = Forms_Abilities::update_form(
			array_filter(
				array(
					'id'      => $form_id,
					'title'   => 'Get in touch',
					'status'  => $status,
					'confirm' => true,
				)
			)
		);

		$this->assertSame( 'form_locked', $result->get_error_code() );
		$this->assertSame( 'Contact', get_post( $form_id )->post_title );
	}

	/**
	 * Test update-form gives no notice for a form whose editor lock has expired.
	 */
	public function test_update_form_ignores_an_expired_lock() {
		$form_id = self::make_form( 'Contact', self::form_markup( array(), self::FIELDS ) );
		update_post_meta( $form_id, '_edit_lock', ( time() - 600 ) . ':' . self::$subscriber_user_id );

		$result = Forms_Abilities::update_form(
			array(
				'id'    => $form_id,
				'title' => 'Get in touch',
			)
		);

		$this->assertSame( 'Get in touch', $result['title'] );
		$this->assertArrayNotHasKey( 'notice', $result );
	}

	/**
	 * Input the update-form schema refuses.
	 *
	 * @return array
	 */
	public static function provide_input_the_schema_refuses() {
		return array(
			'empty title'   => array( array( 'title' => '' ) ),
			'redirect URL'  => array( array( 'redirect_url' => 'https://example.net/welcome' ) ),
			'empty content' => array( array( 'content' => '' ) ),
		);
	}

	/**
	 * Test the update-form ability refuses input its schema forbids, and leaves the form alone.
	 *
	 * @dataProvider provide_input_the_schema_refuses
	 *
	 * @param array $input Ability input besides the ID.
	 */
	#[DataProvider( 'provide_input_the_schema_refuses' )]
	public function test_update_form_refuses_input_the_schema_forbids( array $input ) {
		$stored  = self::form_markup( array(), self::FIELDS );
		$form_id = self::make_form( 'Contact', $stored );

		$result = $this->ability( 'jetpack-forms/update-form' )->execute( array( 'id' => $form_id ) + $input );

		$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
		$this->assertSame( $stored, self::stored_content( $form_id ) );
	}

	/**
	 * Test get-form lists no fields for a form that shows another form, since its own fields never render.
	 */
	public function test_get_form_lists_no_fields_for_a_form_showing_another_form() {
		$form_id = self::make_form( 'Contact', self::form_markup( array( 'ref' => 12 ), self::FIELDS ) );

		$this->assertSame( array(), Forms_Abilities::get_form( array( 'id' => $form_id ) )['fields'] );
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
	 * Block markup for a form with the given contact-form attributes and inner markup.
	 *
	 * @param array  $attrs Contact-form block attributes.
	 * @param string $inner Markup of the blocks inside the form.
	 * @return string
	 */
	private static function form_holding( array $attrs, string $inner ): string {
		return str_replace( '<!-- /wp', $inner . '<!-- /wp', self::form_markup( $attrs, array() ) );
	}

	/**
	 * Input for update-form that sends content built on the form as stored now.
	 *
	 * @param int    $form_id Form post ID.
	 * @param string $content Content to send.
	 * @return array
	 */
	private static function content_args( int $form_id, string $content ): array {
		return array(
			'id'       => $form_id,
			'content'  => $content,
			'modified' => Forms_Abilities::get_form( array( 'id' => $form_id ) )['modified'],
		);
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
	 * Contact-form attributes with the notification email set, and a redirect and a setting update-form never change.
	 *
	 * @return array
	 */
	private static function stored_settings(): array {
		return array(
			'to'                     => 'owner@example.com',
			'saveResponses'          => false,
			'confirmationType'       => 'redirect',
			'customThankyouRedirect' => 'https://example.com/thanks',
		);
	}

	/**
	 * Contact-form attributes with every message set.
	 *
	 * @return array
	 */
	private static function stored_messages(): array {
		return array(
			'subject'               => 'New lead',
			'customThankyouHeading' => 'Thanks!',
			'customThankyouMessage' => 'See you soon.',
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
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Abilities API functions not available' );
		}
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
