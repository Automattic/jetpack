<?php
/**
 * Unit Tests for Feedback Data Integrity, Files, Read/Unread, and Notifications.
 *
 * To run the test visit the packages/forms directory and run composer test-php
 *
 * @package automattic/jetpack-forms
 */

namespace Automattic\Jetpack\Forms\ContactForm;

require_once __DIR__ . '/class-utility.php';

use PHPUnit\Framework\Attributes\CoversClass;
use WorDBless\BaseTestCase;

/**
 * Test class for Feedback Data Integrity, Files, Read/Unread, and Notifications
 *
 * @covers Automattic\Jetpack\Forms\ContactForm\Feedback
 */
#[CoversClass( Feedback::class )]
class Feedback_Data_Integrity_Test extends BaseTestCase {

	/**
	 * The JSON escape sequence JSON_HEX_TAG writes for a `<`. Kept as a constant
	 * so the literal backslash-u form is spelled out in exactly one place.
	 *
	 * @var string
	 */
	const HEX_ESCAPED_LT = '\\u003C';

	/**
	 * Remove the probe shortcode even when a test fails before its own cleanup.
	 */
	protected function tear_down() {
		remove_shortcode( 'forms_test_probe' );
		parent::tear_down();
	}

	/**
	 *
	 * Test file uploads in feedback
	 */
	public function test_file_uploads() {

		$file = array(
			'file_id' => 1234,
			'name'    => 'test-file.txt',
			'size'    => 1234,
			'type'    => 'text/plain',
		);

		$url     = 'https://wordpress.com';
		$post_id = Utility::create_legacy_feedback(
			array(
				'1_file upload' => array(
					'field_id' => 'file_upload',
					'files'    => array( $file ),
				),
			),
			null,
			null,
			null,
			$url
		);

		$saved_response = Feedback::get( $post_id );
		$this->assertEquals( 'test-file.txt (1 KB)', $saved_response->get_field_value_by_label( 'file upload' ) );

		foreach ( $saved_response->get_fields() as $field ) {
			if ( $field->get_label() === 'file upload' ) {
				$this->assertEquals( 'file', $field->get_type() );
			}
		}

		$this->assertSame( '', $saved_response->get_field_value_by_label( 'non existing field' ) );
	}

	public function test_get_files_legacy() {
		$file1 = array(
			'file_id' => 1234,
			'name'    => 'test-file.txt',
			'size'    => 1234,
			'type'    => 'text/plain',
		);

		$file2 = array(
			'file_id' => 5678,
			'name'    => 'test-file.png',
			'size'    => 4567,
			'type'    => 'image/png',
		);

		$empty_file = array(
			'file_id' => null,
			'name'    => '',
			'size'    => null,
			'type'    => '',
		);

		$empty_file_2 = array(
			'file_id' => 123,
			'name'    => '',
			'size'    => null,
			'type'    => '',
		);
		$empty_file_3 = array(
			'file_id' => 123,
			'name'    => 'name',
			'size'    => null,
			'type'    => '',
		);

		$empty_file_4 = array(
			'file_id' => 123,
			'name'    => 'name',
			'size'    => 12345,
			'type'    => '',
		);

		$post_id = Utility::create_legacy_feedback(
			array(
				'1_file upload' => array(
					'field_id' => 'file_upload',
					'files'    => array( $file1, $empty_file, $empty_file_2, $empty_file_3, $empty_file_4, $file2 ),
				),
				'2_images'      => array(
					'field_id' => 'file_upload2',
					'files'    => array( $file2, $file1 ),
				),
				'3_docs'        => array(
					'field_id' => 'file_upload3',
					'files'    => array(),
				),
			)
		);

		$expected_legacy_values = array(
			$file1,
			$file2,
			$file2,
			$file1,
		);

		$response = Feedback::get( $post_id );
		$this->assertNotEmpty( $response->get_files(), 'Legacy file values should not be empty for the legacy feedback' );
		$this->assertEquals( $expected_legacy_values, $response->get_files(), 'Legacy extra values should match the expected extra values' );
	}

	public function test_get_files_empty() {

		$form_id = Utility::get_form_id();
		// Create a form submission
		$_post_data = Utility::get_post_request(
			array(
				'text'    => 'Test text',
				'email'   => 'john.smith@example.com',
				'email_2' => 'john.smith@example2.com',
				'website' => 'https://johnsmith.dev',
				'message' => 'Hello, this is a test message from our contact form.',
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			"[contact-field label='Text' type='text' required='1'/][contact-field label='Email' type='email' required='1'/][contact-field label='Email_2' type='email' required='1'/][contact-field label='Website' type='url' required='1'/][contact-field label='Message' type='textarea' required='1'/]"
		);

		$response         = Feedback::from_submission( $_post_data, $form );
		$feedback_post_id = $response->save();
		$saved_response   = Feedback::get( $feedback_post_id );

		$this->assertEmpty( $response->get_files(), 'Files should be empty for the form submission without file uploads' );
		$this->assertEmpty( $saved_response->get_files(), 'Files should be empty for the saved response without file uploads' );
	}

	public function test_get_files_valid() {
		// This is needed for the test to run correctly.
		add_filter( 'jetpack_forms_is_file_field_renderable', '__return_true' );

		$form_id = Utility::get_form_id();
		// Create a form submission
		$_post_data = Utility::get_post_request(
			array(
				'uploadafile' => array( '{"file_id":54321,"name":"Screenshot.png","size":19914,"type":"image/png"}', '{}' ),
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			'[contact-field type="file" label="Upload a file" /]'
		);

		$expected         = array(
			array(
				'file_id' => 54321,
				'name'    => 'Screenshot.png',
				'size'    => 19914,
				'type'    => 'image/png',
			),
		);
		$response         = Feedback::from_submission( $_post_data, $form );
		$feedback_post_id = $response->save();
		$saved_response   = Feedback::get( $feedback_post_id );

		$this->assertNotEmpty( $response->get_files(), 'Files should not be empty for the form submission with file uploads' );
		$this->assertNotEmpty( $saved_response->get_files(), 'Files should not be empty for the saved response with file uploads' );
		$this->assertEquals( $response->get_files(), $saved_response->get_files(), 'Files should match between the response and the saved response' );
		$this->assertEquals( $expected, $response->get_files(), 'Response files should match the expected files' );

		remove_filter( 'jetpack_forms_is_file_field_renderable', '__return_true' );
	}

	public function test_get_files_invalid() {
		// This is needed for the test to run correctly.
		add_filter( 'jetpack_forms_is_file_field_renderable', '__return_true' );

		$form_id = Utility::get_form_id();
		// Create a form submission
		$_post_data = Utility::get_post_request(
			array(
				'uploadafile'       => null,
				'uploadanotherfile' => array(),
				'uploademptyfile'   => array( '{}' ),
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			'[contact-field type="file" label="Upload a file" /][contact-field type="file" label="Upload another file" /][contact-field type="file" label="Upload empty file" /]'
		);

		$response         = Feedback::from_submission( $_post_data, $form );
		$feedback_post_id = $response->save();
		$saved_response   = Feedback::get( $feedback_post_id );

		$this->assertEmpty( $response->get_files(), 'Files should not be empty for the form submission with file uploads' );
		$this->assertEmpty( $saved_response->get_files(), 'Files should not be empty for the saved response with file uploads' );

		remove_filter( 'jetpack_forms_is_file_field_renderable', '__return_true' );
	}

	public function test_validate_radio_form() {
		$name    = '';
		$email   = '';
		$form_id = Utility::get_form_id();

		// Create a form submission
		$_POST = Utility::get_post_request(
			array(
				'name'                 => $name,
				'email'                => $email,
				'choose'               => 'truth',
				'chooseoptions'        => 'hello  there',
				'chooseseveraloptions' => 'hello, there',
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			'[contact-field label="Name" type="name" /][contact-field label="Email" type="email" /][contact-field label="Choose" type="radio" options="truth,dare" /][contact-field type="radio" label="Choose options" labelclasses="wp-block-jetpack-label" optionsclasses="wp-block-jetpack-options" options="hello  there,option 1,option 2" optionsdata="&#091;{&quot;label&quot;:&quot;hello  there&quot;&#044;&quot;class&quot;:&quot;wp-block-jetpack-option&quot;}&#044;{&quot;label&quot;:&quot;option 1&quot;&#044;&quot;class&quot;:&quot;wp-block-jetpack-option&quot;}&#044;{&quot;label&quot;:&quot;option 2&quot;&#044;&quot;class&quot;:&quot;wp-block-jetpack-option&quot;}&#093;" stylevariationattributes="" stylevariationclasses="" stylevariationstyles="" fieldwrapperclasses="wp-block-jetpack-field-checkbox-multiple"]&lt;div&gt;


&lt;ul class=&quot;wp-block-jetpack-options&quot;&gt;



&lt;/ul&gt;
&lt;/div&gt;[/contact-field][contact-field type="radio" label="Choose several options" labelclasses="wp-block-jetpack-label" optionsclasses="wp-block-jetpack-options" options="hello, there,option 1,option 2" optionsdata="&#091;{&quot;label&quot;:&quot;hello&#044; there&quot;&#044;&quot;class&quot;:&quot;wp-block-jetpack-option&quot;}&#044;{&quot;label&quot;:&quot;option 1&quot;&#044;&quot;class&quot;:&quot;wp-block-jetpack-option&quot;}&#044;{&quot;label&quot;:&quot;option 2&quot;&#044;&quot;class&quot;:&quot;wp-block-jetpack-option&quot;}&#093;" stylevariationattributes="" stylevariationclasses="" stylevariationstyles="" fieldwrapperclasses="wp-block-jetpack-field-checkbox-multiple"]&lt;div&gt;


&lt;ul class=&quot;wp-block-jetpack-options&quot;&gt;



&lt;/ul&gt;
&lt;/div&gt;[/contact-field]'
		);
		$form->validate();
		unset( $_POST ); // Clean up the global $_POST variable after the test.

		// message should be not empty.
		$this->assertFalse( $form->has_errors(), 'Form should not have errors after validation.' );

		Contact_Form::reset_errors();
	}

	public function test_has_field_type_with_consent_explicit_checked() {
		$form_id = Utility::get_form_id();

		$_post_data = Utility::get_post_request(
			array(
				'email'   => 'email@example.com',
				'consent' => 'Yes',
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			"[contact-field label='Email' type='email' required='1'/]"
			. "[contact-field label='Consent' type='consent' required='1'/]"
		);

		$response         = Feedback::from_submission( $_post_data, $form );
		$feedback_post_id = $response->save();
		$saved_response   = Feedback::get( $feedback_post_id );

		// Check both the in-memory response and the saved one return the same values.
		$this->assertTrue( $response->has_field_type( 'consent' ), 'Feedback (response) should report consent field exists' );
		$this->assertTrue( $response->has_consent(), 'Consent (response) should be granted when posted as Yes' );

		$this->assertTrue( $saved_response->has_field_type( 'consent' ), 'Feedback (saved) should report consent field exists' );
		$this->assertTrue( $saved_response->has_consent(), 'Consent (saved) should be granted when posted as Yes' );
	}

	public function test_has_field_type_without_consent_field() {
		$form_id = Utility::get_form_id();

		$_post_data = Utility::get_post_request(
			array(
				'email' => 'email@example.com',
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			"[contact-field label='Email' type='email' required='1'/]"
			. "[contact-field label='Message' type='textarea'/]"
		);

		$response         = Feedback::from_submission( $_post_data, $form );
		$feedback_post_id = $response->save();
		$saved_response   = Feedback::get( $feedback_post_id );

		// Check both the in-memory response and the saved one return the same values.
		$this->assertFalse( $response->has_field_type( 'consent' ), 'Feedback (response) should report no consent field' );
		$this->assertFalse( $response->has_consent(), 'Consent (response) should be false when no consent field was present' );

		$this->assertFalse( $saved_response->has_field_type( 'consent' ), 'Feedback (saved) should report no consent field' );
		$this->assertFalse( $saved_response->has_consent(), 'Consent (saved) should be false when no consent field was present' );
	}

	public function test_edgecase_feedback_v2_missing_field_value() {
		// Post data with missing field value.
		$post_id = wp_insert_post(
			array(
				'post_type'      => Feedback::POST_TYPE,
				'post_title'     => 'Edgecase Feedback',
				'post_content'   => '{"subject":"[WR8DAR] Contact us!","entry_title":"Contact us!","entry_page":1,"fields":[{"key":"1_key label","label":"key label","value":"abcd","type":"name","meta":[],"form_field_id":"g124-keylabel"},{"key":"2_Awesome","label":"Awesome","type":"email","meta":[],"form_field_id":"g124-awesome"}]}',
				'post_status'    => 'publish',
				'post_mime_type' => 'v2',
			)
		);

		$response = Feedback::get( $post_id );
		$this->assertInstanceOf( Feedback::class, $response );
	}

	public function test_fix_malformed_json() {
		$test_cases_data = array(
			array(
				'key' => 'va"lu"e',
			),
			array(
				'key' => 'va"lu"e',
			),
			array(
				'key'  => array( 'hello', 'there ' ),
				'key1' => array( 'h "ell"o', "th'er'e " ),
			),
			array(
				'key'  => array( 'hello', 'there ' ),
				'key1' => array( 'h "ell"o', "th'er'e " ),
			),
			array(
				'key'  => array(),
				'key1' => array( 'h "ell"o', "th'er'e " ),
				'key5' => '',
				'key6' => 0,
				'key7' => null,
				'key8' => false,
				'key9' => true,
			),
			array(
				'key'  => array(),
				'key1' => array( 'h "ell"o', "th'er'e " ),
			),
			array(
				'key1' => array( 'simplevalue' => 'si "mplev " alue' ),
				'key2' => array( 'simplevalue' => 'simpl" eval ": ue' ),
			),
			array(
				'key1' => array(
					1,
					'asdasd',
					" asd'sad",
				),
				'key2' => array(
					'key2.1' => array( 'h "ell"o', "th'er'e " ),
					'key2.2' => array( 'h "ell"o', "th'er'e ", "hell'o", 123, null, true, false, array( 'how " dy' ), array( 'key' => 'va"lu"e' ) ),
				),
			),
		);
		foreach ( $test_cases_data as $case ) {
			$this->assertEquals( wp_json_encode( $case, JSON_UNESCAPED_SLASHES ), Feedback::fix_malformed_json( stripslashes( wp_json_encode( $case, JSON_UNESCAPED_SLASHES ) ) ) );
		}
	}

	public function test_edgecase_feedback_v2_missing_field_value_bad_json() {
		// Post data with missing field value.
		$post_id = wp_insert_post(
			array(
				'post_type'      => Feedback::POST_TYPE,
				'post_title'     => 'Edgecase Feedback',
				'post_content'   => '{"subject":"[WR8DAR] "Contact" us!","entry_title":"Contact us!","entry_page":1,"fields":[{"key":"1_key label","label":"key label","value":["Nov 25", "2pm "Save Our Stories" with Sandy Simmelink"],"type":"checkbox-multiple","meta":[],"form_field_id":"g124-keylabel"},{"key":"2_Awesome","label":"Awesome","type":"email","meta":[],"form_field_id":"g124-awesome"}]}',
				'post_status'    => 'publish',
				'post_mime_type' => 'v2',
			)
		);

		$response = Feedback::get( $post_id );
		$this->assertInstanceOf( Feedback::class, $response );
		$this->assertSame( '[WR8DAR] "Contact" us!', $response->get_subject() );
		$this->assertSame( 'Nov 25, 2pm "Save Our Stories" with Sandy Simmelink', $response->get_field_value_by_label( 'key label' ) );
	}

	/**
	 * Feedback whose post_content is JSON but has no version marker (empty
	 * post_mime_type) should be parsed as JSON, not run through the legacy
	 * plain-text parser.
	 */
	public function test_versionless_json_content_is_parsed_as_json() {
		$post_id = wp_insert_post(
			array(
				'post_type'    => Feedback::POST_TYPE,
				'post_title'   => 'Versionless JSON Feedback',
				'post_content' => '{"subject":"Contact us!","entry_title":"Contact us!","entry_page":1,"fields":[{"key":"1_name","label":"Name","value":"Jane Doe","type":"name","meta":[],"form_field_id":"g1-name"},{"key":"2_email","label":"Email","value":"jane@example.com","type":"email","meta":[],"form_field_id":"g1-email"}]}',
				'post_status'  => 'publish',
				// Intentionally NO post_mime_type -> versionless.
			)
		);

		$response = Feedback::get( $post_id );
		$this->assertInstanceOf( Feedback::class, $response );
		$this->assertSame( 'Contact us!', $response->get_subject() );
		$this->assertSame( 'Jane Doe', $response->get_field_value_by_label( 'Name' ) );
		$this->assertSame( 'jane@example.com', $response->get_field_value_by_label( 'Email' ) );
	}

	/**
	 * Test that new lines are not stripped from the field value.
	 */
	public function test_new_lines_dont_get_stripped() {
		$form_id          = Utility::get_form_id();
		$content          = 'Hello, this is a' . PHP_EOL . ' test message from our contact form.';
		$expected_content = $content;

		// Create a form submission
		$_post_data = Utility::get_post_request(
			array(
				'message' => $content,
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			"[contact-field label='Message' type='textarea' required='1'/]"
		);

		$response         = Feedback::from_submission( $_post_data, $form );
		$feedback_post_id = $response->save();
		$saved_response   = Feedback::get( $feedback_post_id );

		$this->assertTrue( str_contains( get_post( $feedback_post_id )->post_content, '\\n' ) ); // Double escaped PHP_EOL
		$this->assertEquals( $expected_content, $response->get_field_value_by_label( 'Message' ), 'Field value should match the original content for the form submission when new lines are present' );
		$this->assertEquals( $expected_content, $saved_response->get_field_value_by_label( 'Message' ), 'Field value should match the original content for the saved response when new lines are present' );
	}

	/**
	 * Test that new lines are not stripped from the field value.
	 */
	public function test_new_lines_dont_get_stripped_when_addslashes() {
		$form_id          = Utility::get_form_id();
		$content          = addslashes( 'Hello, this is a' . PHP_EOL . ' test message from our contact form.' );
		$expected_content = stripslashes( $content );

		// Create a form submission
		$_post_data = Utility::get_post_request(
			array(
				'message' => $content,
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			"[contact-field label='Message' type='textarea' required='1'/]"
		);

		$response         = Feedback::from_submission( $_post_data, $form );
		$feedback_post_id = $response->save();
		$saved_response   = Feedback::get( $feedback_post_id );

		$this->assertTrue( str_contains( get_post( $feedback_post_id )->post_content, '\\n' ) ); // Double escaped PHP_EOL
		$this->assertEquals( $expected_content, $response->get_field_value_by_label( 'Message' ), 'Field value should match the original content for the form submission when new lines are present' );
		$this->assertEquals( $expected_content, $saved_response->get_field_value_by_label( 'Message' ), 'Field value should match the original content for the saved response when new lines are present' );
	}

	public function test_bad_feedback_data_does_not_produce_warnings() {
		$post_id  = wp_insert_post(
			array(
				'post_type'    => Feedback::POST_TYPE,
				'post_title'   => 'Bad Feedback',
				'post_content' => 'junk data',
				'post_status'  => 'publish',
			)
		);
		$response = Feedback::get( $post_id );
		$this->assertInstanceOf( Feedback::class, $response );
	}

	public function test_bad_feedback_data_does_not_produce_warnings_bad_data() {
		$post_id  = wp_insert_post(
			array(
				'post_type'    => Feedback::POST_TYPE,
				'post_title'   => 'Bad Feedback JSON_DATA Bad Feedback',
				'post_content' => 'junk data',
				'post_status'  => 'publish',
			)
		);
		$response = Feedback::get( $post_id );
		$this->assertInstanceOf( Feedback::class, $response );
	}

	public function test_special_characters_handling() {
		$form_id = Utility::get_form_id();

		$_post_data = Utility::get_post_request(
			array(
				'special' => 'こんにちは世界',
				'message' => '🙈',
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			"[contact-field label='Special' type='text' required='1'/]"
			. "[contact-field label='Message' type='textarea'/]"
		);

		$response         = Feedback::from_submission( $_post_data, $form );
		$feedback_post_id = $response->save();
		$saved_response   = Feedback::get( $feedback_post_id );

		$this->assertEquals( 'こんにちは世界', $response->get_field_value_by_label( 'Special' ), 'Special field value should match' );
		$this->assertEquals( '🙈', $response->get_field_value_by_label( 'Message' ), 'Message field value should match' );

		$this->assertEquals( 'こんにちは世界', $saved_response->get_field_value_by_label( 'Special' ), 'Special field value should match saved value' );
		$this->assertEquals( '🙈', $saved_response->get_field_value_by_label( 'Message' ), 'Message field value should match saved value' );
	}

	public function test_mark_as_read() {
		$post_id = Utility::create_legacy_feedback(
			array(
				'name'  => 'Test User',
				'email' => 'test@example.com',
			),
			'Test message',
			'Test User',
			'test@example.com',
			'',
			'',
			'Test Subject',
			'spam',
			null,
			true // is_unread
		);

		$feedback = Feedback::get( $post_id );
		$this->assertTrue( $feedback->is_unread(), 'Feedback should start as unread' );

		$result = $feedback->mark_as_read();
		$this->assertTrue( $result, 'mark_as_read should return true on success' );
		$this->assertFalse( $feedback->is_unread(), 'Feedback should be marked as read' );

		// Then mark as unread
		$result = $feedback->mark_as_unread();
		$this->assertTrue( $result, 'mark_as_unread should return true on success' );
		$this->assertTrue( $feedback->is_unread(), 'Feedback should be marked as unread' );
	}

	public function test_mark_as_read_without_post_id() {
		$form     = new Contact_Form( array() );
		$response = Feedback::from_submission( array(), $form );
		$response->save();

		// Should return false if not saved yet (no post_id)
		$result = $response->mark_as_read();
		$this->assertFalse( $result, 'mark_as_read should return false when post_id is not set' );
	}

	public function test_mark_as_unread_without_post_id() {
		$form     = new Contact_Form( array() );
		$response = Feedback::from_submission( array(), $form );

		// Should return false if not saved yet (no post_id)
		$result = $response->mark_as_unread();
		$this->assertFalse( $result, 'mark_as_unread should return false when post_id is not set' );
	}

	public function test_unread_status_uses_constants() {
		$post_id = Utility::create_legacy_feedback(
			array(
				'name'  => 'Test User',
				'email' => 'test@example.com',
			),
			'Test message',
			'Test User',
			'test@example.com',
			'',
			'',
			'Test Subject',
			'spam',
			null,
			true // unread
		);

		$feedback = Feedback::get( $post_id );

		// Check the comment_status field directly
		$post = get_post( $post_id );
		$this->assertEquals( 'open', $post->comment_status, 'Unread feedback should have comment_status = open' );

		$feedback->mark_as_read();
		$post = get_post( $post_id );
		$this->assertEquals( 'closed', $post->comment_status, 'Read feedback should have comment_status = closed' );

		$feedback->mark_as_unread();
		$post = get_post( $post_id );
		$this->assertEquals( 'open', $post->comment_status, 'Unread feedback should have comment_status = open' );
	}

	public function test_mark_as_read_db_failure() {
		$post_id = Utility::create_legacy_feedback(
			array(
				'name'  => 'Test User',
				'email' => 'test@example.com',
			),
			'Test message',
			'Test User',
			'test@example.com',
			'',
			'',
			'Test Subject',
			'spam',
			null,
			true // unread
		);

		$feedback = Feedback::get( $post_id );

		// Simulate DB error
		add_filter( 'wp_checkdate', '__return_false' );
		$result = $feedback->mark_as_read();
		remove_filter( 'wp_checkdate', '__return_false' );

		$this->assertFalse( $result, 'mark_as_read should return false on DB failure' );
		$this->assertTrue( $feedback->is_unread(), 'Feedback should remain unread' );
	}

	public function test_mark_as_unread_db_failure() {
		$post_id = Utility::create_legacy_feedback(
			array(
				'name'  => 'Test User',
				'email' => 'test@example.com',
			),
			'Test message',
			'Test User',
			'test@example.com',
			'',
			'',
			'Test Subject',
			'spam',
			null,
			false // unread
		);

		$feedback = Feedback::get( $post_id );

		// Simulate DB error
		add_filter( 'wp_checkdate', '__return_false' );
		$result = $feedback->mark_as_unread();
		remove_filter( 'wp_checkdate', '__return_false' );

		$this->assertFalse( $result, 'mark_as_unread should return false on DB failure' );
		$this->assertFalse( $feedback->is_unread(), 'Feedback should remain read' );
	}

	/**
	 * Test that notification recipients are stored and retrieved correctly.
	 *
	 * @since 6.10.0
	 */
	public function test_notification_recipients_handling() {
		// Create valid users with edit capabilities
		$user_id_1 = wp_insert_user(
			array(
				'user_login' => 'test_user_1',
				'user_email' => 'user1@example.com',
				'user_pass'  => 'password123',
				'role'       => 'editor',
			)
		);

		$user_id_2 = wp_insert_user(
			array(
				'user_login' => 'test_user_2',
				'user_email' => 'user2@example.com',
				'user_pass'  => 'password123',
				'role'       => 'editor',
			)
		);

		$form_id    = Utility::get_form_id();
		$_post_data = Utility::get_post_request(
			array(
				'message' => '🙈',
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'                  => 'Test Form',
				'description'            => 'This is a test form.',
				'notificationRecipients' => array( (string) $user_id_1, (string) $user_id_2 ),
			),
			"[contact-field label='Message' type='textarea'/]"
		);

		$response = Feedback::from_submission( $_post_data, $form );
		$this->assertEquals( array( (string) $user_id_1, (string) $user_id_2 ), $response->get_notification_recipients(), 'Notification recipients should match for form submission' );
		$feedback_post_id = $response->save();

		// Check that the saved response returns the same thing.
		$saved_response = Feedback::get( $feedback_post_id );
		$this->assertEquals( array( (string) $user_id_1, (string) $user_id_2 ), $saved_response->get_notification_recipients(), 'Notification recipients should match for saved response' );

		// Clean up
		wp_delete_user( $user_id_1 );
		wp_delete_user( $user_id_2 );
	}

	/**
	 * Test that notification recipients default to empty array when not set.
	 *
	 * @since 6.10.0
	 */
	public function test_notification_recipients_default_empty() {
		$form_id    = Utility::get_form_id();
		$_post_data = Utility::get_post_request(
			array(
				'message' => 'Test message',
			),
			'g' . $form_id
		);

		$form = new Contact_Form(
			array(
				'title'       => 'Test Form',
				'description' => 'This is a test form.',
			),
			"[contact-field label='Message' type='textarea'/]"
		);

		$response = Feedback::from_submission( $_post_data, $form );
		$this->assertEquals( array(), $response->get_notification_recipients(), 'Notification recipients should default to empty array' );
		$feedback_post_id = $response->save();

		// Check that the saved response returns the same thing.
		$saved_response = Feedback::get( $feedback_post_id );
		$this->assertEquals( array(), $saved_response->get_notification_recipients(), 'Saved notification recipients should default to empty array' );
	}

	/**
	 * Test that notification recipients validates user capabilities.
	 *
	 * @since 6.10.0
	 */
	public function test_notification_recipients_validates_capabilities() {
		// Create users with different capabilities
		$admin_id = wp_insert_user(
			array(
				'user_login' => 'admin_user',
				'user_email' => 'admin@example.com',
				'user_pass'  => 'password123',
				'role'       => 'administrator',
			)
		);

		$editor_id = wp_insert_user(
			array(
				'user_login' => 'editor_user',
				'user_email' => 'editor@example.com',
				'user_pass'  => 'password123',
				'role'       => 'editor',
			)
		);

		$author_id = wp_insert_user(
			array(
				'user_login' => 'author_user',
				'user_email' => 'author@example.com',
				'user_pass'  => 'password123',
				'role'       => 'author',
			)
		);

		$subscriber_id = wp_insert_user(
			array(
				'user_login' => 'subscriber_user',
				'user_email' => 'subscriber@example.com',
				'user_pass'  => 'password123',
				'role'       => 'subscriber',
			)
		);

		$form_id    = Utility::get_form_id();
		$_post_data = Utility::get_post_request(
			array(
				'message' => 'Test message',
			),
			'g' . $form_id
		);

		// Include admin, editor, author, subscriber, and a non-existent user ID
		$form = new Contact_Form(
			array(
				'title'                  => 'Test Form',
				'description'            => 'This is a test form.',
				'notificationRecipients' => array(
					(string) $admin_id,
					(string) $editor_id,
					(string) $author_id,
					(string) $subscriber_id,
					'999999', // Non-existent user
				),
			),
			"[contact-field label='Message' type='textarea'/]"
		);

		$response = Feedback::from_submission( $_post_data, $form );

		// Only admin, editor, and author should be included (they have edit_posts capability)
		// Subscriber and non-existent user should be filtered out
		$expected_recipients = array(
			(string) $admin_id,
			(string) $editor_id,
			(string) $author_id,
		);

		$this->assertEquals( $expected_recipients, $response->get_notification_recipients(), 'Only users with edit capabilities should be included' );

		$feedback_post_id = $response->save();
		$saved_response   = Feedback::get( $feedback_post_id );
		$this->assertEquals( $expected_recipients, $saved_response->get_notification_recipients(), 'Saved response should maintain validated recipients' );

		// Clean up
		wp_delete_user( $admin_id );
		wp_delete_user( $editor_id );
		wp_delete_user( $author_id );
		wp_delete_user( $subscriber_id );
	}

	/**
	 * Submitters without `unfiltered_html` (every logged-out visitor, and every
	 * user on a multisite who isn't a super admin) have `wp_filter_post_kses`
	 * attached to `content_save_pre`, so the serialized response runs through
	 * KSES on `wp_insert_post()`. KSES reads a bare `<` as the start of a tag
	 * and escapes everything after it, which turns the JSON payload into
	 * something `json_decode()` can't read - the whole response is lost.
	 *
	 * Set up the logged-out submitter state shared by the tests below. No paired
	 * kses_remove_filters() is needed: WorDBless restores $wp_filter after each
	 * test, along with posts, users and options.
	 */
	private function set_up_anonymous_submitter() {
		// Registers the `contact-field` shortcode, without which the form below
		// parses to zero fields and the assertions become vacuous.
		Contact_Form_Plugin::init();

		wp_set_current_user( 0 );
		kses_init_filters();

		$this->assertNotFalse(
			has_filter( 'content_save_pre', 'wp_filter_post_kses' ),
			'Precondition: KSES post filters must be active for a submitter without unfiltered_html.'
		);
	}

	/**
	 * A field label containing angle brackets must survive being saved by an
	 * anonymous submitter.
	 */
	public function test_anonymous_submission_preserves_label_with_angle_brackets() {
		$this->set_up_anonymous_submitter();

		$_post_data = array( 'name' => 'Jane Doe' );

		// A name field labelled "> < Name" in the editor renders to this shortcode.
		$form = new Contact_Form(
			array(),
			"[contact-field id='name' label='&gt; &lt; Name' type='name' required='1'/]"
		);

		$response = Feedback::from_submission( $_post_data, $form );
		$post_id  = $response->save();

		// Assert on the bytes that actually reached the database first, since
		// that is what KSES rewrites. Comparing two in-memory serializations
		// would pass even on a mangled payload, because both sides would be
		// re-encoded from the same parsed data.
		//
		// Note that an `assertStringNotContainsString( '<', ... )` check would be
		// vacuous here: KSES escapes the bare `<` to `&lt;`, so it passes on the
		// corrupted payload too. What distinguishes the two is that KSES also
		// esc_html()s every quote from that `<` onwards, which is what breaks
		// json_decode().
		//
		// post_content is stored slashed, so mirror what parse_content_v3() does
		// before decoding rather than calling json_decode() on the raw bytes.
		$stored    = get_post( $post_id )->post_content;
		$unslashed = stripslashes( trim( $stored ) );

		$this->assertStringContainsString( self::HEX_ESCAPED_LT, $unslashed, 'Angle brackets must reach the database hex-escaped.' );
		$this->assertStringNotContainsString( '&quot;', $stored, 'Escaped quotes are the signature of KSES having rewritten the payload.' );
		$this->assertNotNull( json_decode( $unslashed, true ), 'The stored payload must still decode after KSES has run.' );

		$saved_response = Feedback::get( $post_id );
		$saved_fields   = $saved_response->get_fields();

		$this->assertCount( 1, $saved_fields, 'The saved response should still hold the submitted field.' );

		$saved_field = array_shift( $saved_fields );
		$this->assertSame( '> < Name', $saved_field->get_label(), 'The label should round-trip unchanged.' );
		$this->assertSame( 'Jane Doe', $saved_field->get_value(), 'The value should round-trip unchanged.' );
	}

	/**
	 * The label is not the only way a bare `<` reaches the payload: the source
	 * entry title is stored decoded too, so a page titled `RSVP < 2026` would
	 * corrupt every response collected on it.
	 */
	public function test_anonymous_submission_preserves_source_title_with_angle_brackets() {
		$this->set_up_anonymous_submitter();

		$current_post = get_post(
			wp_insert_post(
				array(
					'post_title'   => 'RSVP &lt; 2026',
					'post_content' => 'POST CONTENT',
					'post_status'  => 'publish',
				)
			)
		);

		$_post_data = array( 'name' => 'Jane Doe' );
		$form       = new Contact_Form( array(), "[contact-field id='name' label='Name' type='name' required='1'/]" );

		$response = Feedback::from_submission( $_post_data, $form, $current_post );
		$post_id  = $response->save();

		// post_content is stored slashed, so mirror what parse_content_v3() does
		// before decoding rather than calling json_decode() on the raw bytes.
		$stored    = get_post( $post_id )->post_content;
		$unslashed = stripslashes( trim( $stored ) );

		$this->assertStringContainsString( self::HEX_ESCAPED_LT, $unslashed, 'Angle brackets must reach the database hex-escaped.' );
		$this->assertStringNotContainsString( '&quot;', $stored, 'Escaped quotes are the signature of KSES having rewritten the payload.' );
		$this->assertNotNull( json_decode( $unslashed, true ), 'The stored payload must still decode after KSES has run.' );

		$saved = Feedback::get( $post_id );

		$this->assertSame( 'RSVP < 2026', $saved->get_entry_title(), 'The source title should round-trip unchanged.' );
		$this->assertCount( 1, $saved->get_fields(), 'The saved response should still hold the submitted field.' );
	}

	/**
	 * A file field's values come straight from $_POST, so any entry may be an array rather than the
	 * JSON string the field writes. `field[1][x]=y` is enough, and stripslashes() raises an uncaught
	 * TypeError on PHP 8 — an anonymous visitor crashing the submission with a 500.
	 *
	 * Reachable on any field configured for more than one file: the submission-time count check
	 * happens to reject a two-entry payload while the limit is one, and stops doing so above that.
	 */
	public function test_process_file_field_value_survives_a_nested_array() {
		$processed = Feedback::process_file_field_value(
			array(
				wp_json_encode(
					array(
						'file_id' => 7,
						'name'    => 'real.pdf',
						'size'    => 10,
						'type'    => 'application/pdf',
					),
					JSON_UNESCAPED_SLASHES
				),
				array( 'x' => 'y' ),
			)
		);

		$this->assertCount( 2, $processed['files'] );
		$this->assertSame( '7', $processed['files'][0]['file_id'] );
		// The unusable entry is carried through empty rather than taking the request down with it.
		$this->assertSame( '', $processed['files'][1]['file_id'] );
	}

	/**
	 * The same shape, one level up, through the value the storage path actually reads.
	 */
	public function test_a_nested_array_in_a_file_field_does_not_fatal() {
		$this->assertIsArray(
			Feedback::process_file_field_value( array( array( 'nested' => true ) ) )
		);
		$this->assertIsArray( Feedback::process_file_field_value( array( null ) ) );
		$this->assertIsArray( Feedback::process_file_field_value( array( 42 ) ) );
	}

	/**
	 * A value with invalid UTF-8 is kept, not blanked, by the encoder.
	 */
	public function test_encode_special_chars_keeps_invalid_utf8() {
		$encoded = Feedback::encode_special_chars( "keep \xff this" );

		$this->assertNotSame( '', $encoded );
		$this->assertStringContainsString( 'keep', $encoded );
		$this->assertStringContainsString( 'this', $encoded );
	}

	/**
	 * Characters that may follow a less-than sign in submitted text.
	 *
	 * @return array
	 */
	public static function provide_separators() {
		return array(
			'none'            => array( '' ),
			'backslash'       => array( '\\' ),
			'space'           => array( ' ' ),
			'tab'             => array( "\t" ),
			'line tabulation' => array( "\x0b" ),
			'form feed'       => array( "\x0c" ),
		);
	}

	/**
	 * Text, multi-value and "Other" answers reach the submit payload as plain text.
	 *
	 * @dataProvider provide_separators
	 *
	 * @param string $sep Character after the less-than sign.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_separators' )]
	public function test_submit_payload_holds_plain_text( $sep ) {
		$optionsdata = Contact_Form::esc_shortcode_val(
			wp_json_encode(
				array(
					array( 'label' => 'Red' ),
					array(
						'label'   => 'Other',
						'isOther' => true,
					),
				),
				JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
			)
		);
		$_post_data  = Utility::get_post_request(
			array(
				'message'          => "<{$sep}!-- note --> one",
				'pick'             => array( "<{$sep}a href=\"#\">two", "<{$sep}img alt=\"\"> three" ),
				'color'            => 'Other',
				'color-other-text' => "<{$sep}b>four",
			),
			'g' . Utility::get_form_id()
		);
		$form        = new Contact_Form(
			array(),
			"[contact-field label='Message' type='textarea'/]"
			. "[contact-field label='Pick' type='checkbox-multiple' options='A,B'/]"
			. "[contact-field label='Color' type='radio' allowOther='1' options='Red,Other' optionsdata='{$optionsdata}'/]"
		);

		$response = Feedback::from_submission( $_post_data, $form );
		$saved    = Feedback::get( $response->save() );

		foreach ( array( $response, $saved ) as $feedback ) {
			$payload = Contact_Form_Plugin::strip_tags( $feedback->get_all_values( 'submit' ) );
			$this->assert_plain_text( $payload, array( 'one', 'two', 'three', 'four' ) );
		}
	}

	/**
	 * Image choices and file details reach the submit payload as plain text.
	 *
	 * @dataProvider provide_separators
	 *
	 * @param string $sep Character after the less-than sign.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_separators' )]
	public function test_structured_values_hold_plain_text( $sep ) {
		$choice = array(
			'selected' => 'A',
			'label'    => "<{$sep}!-- note --> one",
			'image'    => array( 'src' => "<{$sep}img alt=\"\"> two" ),
		);
		$file   = array(
			'file_id' => '1',
			'name'    => "<{$sep}a href=\"#\">three",
			'size'    => 1,
			'type'    => "<{$sep}b>four",
		);

		// Posted values arrive slashed, which is what the processors undo.
		$payload = Contact_Form_Plugin::strip_tags(
			array(
				Feedback::process_image_select_field_value( array( addslashes( wp_json_encode( $choice, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) ) ) ),
				Feedback::process_file_field_value( array( addslashes( wp_json_encode( $file, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) ) ) ),
			)
		);

		$this->assert_plain_text( $payload, array( 'one', 'two', 'three', 'four' ) );
	}

	/**
	 * An answer comparing numbers keeps both sides.
	 */
	public function test_submit_payload_keeps_comparison_text() {
		$_post_data = Utility::get_post_request( array( 'message' => 'x < 5 and y > 3' ), 'g' . Utility::get_form_id() );
		$form       = new Contact_Form( array(), "[contact-field label='Message' type='textarea'/]" );
		$payload    = Contact_Form_Plugin::strip_tags( Feedback::from_submission( $_post_data, $form )->get_all_values( 'submit' ) );

		$this->assertSame( 'x &lt; 5 and y &gt; 3', $payload['1_Message'] );
	}

	/**
	 * A stored answer reads back as the text that was typed.
	 *
	 * @dataProvider provide_separators
	 *
	 * @param string $sep Character after the less-than sign.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_separators' )]
	public function test_stored_text_reads_back_as_typed( $sep ) {
		$typed      = "<{$sep}!-- note --> one";
		$_post_data = Utility::get_post_request( array( 'message' => wp_slash( $typed ) ), 'g' . Utility::get_form_id() );
		$form       = new Contact_Form( array(), "[contact-field label='Message' type='textarea'/]" );
		$saved      = Feedback::get( Feedback::from_submission( $_post_data, $form )->save() );
		$fields     = $saved->get_fields();

		$this->assertSame( $typed, Feedback::decode_special_chars( array_shift( $fields )->get_value() ) );
	}

	/**
	 * Values whose round-trip only works because `&` is encoded too.
	 *
	 * @return array
	 */
	public static function provide_entity_and_ampersand_values() {
		return array(
			'literal less-than entity' => array( 'He wrote &lt;div&gt; in chat' ),
			'bare ampersands'          => array( 'Tom & Jerry, R&D' ),
			'literal amp entity'       => array( 'weird &amp;lt; input' ),
			'mixed comparison'         => array( 'x < 5 & y > 3' ),
		);
	}

	/**
	 * A literally-typed entity or ampersand reads back unchanged.
	 *
	 * These would corrupt if only `<` were encoded: the decode could not tell an encoded `<`
	 * (`&lt;`) from a typed `&lt;`. Encoding `&` as well keeps the round-trip lossless.
	 *
	 * @dataProvider provide_entity_and_ampersand_values
	 *
	 * @param string $typed The submitted message.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_entity_and_ampersand_values' )]
	public function test_entities_and_ampersands_read_back_as_typed( $typed ) {
		$_post_data = Utility::get_post_request( array( 'message' => wp_slash( $typed ) ), 'g' . Utility::get_form_id() );
		$form       = new Contact_Form( array(), "[contact-field label='Message' type='textarea'/]" );
		$saved      = Feedback::get( Feedback::from_submission( $_post_data, $form )->save() );
		$fields     = $saved->get_fields();
		$stored     = array_shift( $fields )->get_value();

		$this->assertStringNotContainsString( '<', $stored, 'The stored value holds no less-than sign.' );
		$this->assertSame( $typed, Feedback::decode_special_chars( $stored ) );
	}

	/**
	 * An exported answer reads as the text that was typed.
	 *
	 * @dataProvider provide_separators
	 *
	 * @param string $sep Character after the less-than sign.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'provide_separators' )]
	public function test_exported_text_reads_as_typed( $sep ) {
		$typed      = "one <{$sep}!-- note --> two";
		$_post_data = Utility::get_post_request( array( 'message' => wp_slash( $typed ) ), 'g' . Utility::get_form_id() );
		$form       = new Contact_Form( array(), "[contact-field label='Message' type='textarea'/]" );
		$post_id    = get_post( Feedback::from_submission( $_post_data, $form )->save() )->ID;

		$export = Contact_Form_Plugin::init()->get_export_feedback_data( array( $post_id ) );

		$this->assertSame( array( $typed ), $export['Message'] );
	}

	/**
	 * Assert a payload keeps the expected words and holds no less-than sign.
	 *
	 * @param array    $payload  The filtered payload.
	 * @param string[] $expected Words that must survive.
	 */
	private function assert_plain_text( $payload, $expected ) {
		$strings = array();
		array_walk_recursive(
			$payload,
			function ( $value ) use ( &$strings ) {
				if ( is_string( $value ) ) {
					$strings[] = $value;
				}
			}
		);
		$text = implode( ' ', $strings );

		$this->assertStringNotContainsString( '<', $text );
		foreach ( $expected as $word ) {
			$this->assertStringContainsString( $word, $text );
		}
	}

	/**
	 * Request details an anonymous submitter controls must not reach post_content as live shortcodes.
	 */
	public function test_anonymous_submission_stores_brackets_inert_and_round_trips_them() {
		$this->set_up_anonymous_submitter();
		add_shortcode( 'forms_test_probe', fn() => 'PROBE_RAN' );
		$original_user_agent        = $_SERVER['HTTP_USER_AGENT'] ?? null;
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 [forms_test_probe]';
		$post_id                    = 0;

		try {
			$current_post = get_post(
				wp_insert_post(
					array(
						'post_title'   => 'Search [forms_test_probe]',
						'post_content' => 'POST CONTENT',
						'post_status'  => 'publish',
					)
				)
			);
			$form         = new Contact_Form( array(), "[contact-field id='name' label='Name' type='name' required='1'/]" );
			$post_id      = Feedback::from_submission( array( 'name' => 'Jane [forms_test_probe]' ), $form, $current_post )->save();
		} finally {
			if ( null === $original_user_agent ) {
				unset( $_SERVER['HTTP_USER_AGENT'] );
			} else {
				$_SERVER['HTTP_USER_AGENT'] = $original_user_agent;
			}
		}

		$stored = get_post( $post_id )->post_content;
		$this->assertStringNotContainsString( '[forms_test_probe]', $stored, 'No raw bracket may reach the database inside a stored value.' );
		$this->assertStringNotContainsString( 'PROBE_RAN', do_shortcode( $stored ) );
		$this->assertNotNull( json_decode( stripslashes( trim( $stored ) ), true ), 'The stored payload must still decode after KSES has run.' );

		$saved = Feedback::get( $post_id );
		$this->assertSame( 'Mozilla/5.0 [forms_test_probe]', $saved->get_user_agent() );
		$this->assertSame( 'Search [forms_test_probe]', $saved->get_entry_title() );
		$this->assertSame( 'Jane [forms_test_probe]', array_values( $saved->get_fields() )[0]->get_value() );
	}
}
