<?php
/**
 * Tests for described triggers and data in unknown shapes.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Run_Store;
use Automattic\Jetpack\Flow\Runner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Scanner, finder, payloads and normalizer.
 *
 * @covers \Automattic\Jetpack\Flow\Triggers\Hook_Scanner
 * @covers \Automattic\Jetpack\Flow\Triggers\Custom_Triggers
 * @covers \Automattic\Jetpack\Flow\Triggers\Payload
 * @covers \Automattic\Jetpack\Flow\Triggers\Normalizer
 */
#[CoversClass( Hook_Scanner::class )]
#[CoversClass( Custom_Triggers::class )]
#[CoversClass( Payload::class )]
#[CoversClass( Normalizer::class )]
class Triggers_Test extends BaseTestCase {

	/**
	 * Prompts sent to AI.
	 *
	 * @var string[]
	 */
	private $prompts = array();

	/**
	 * Replies AI gives, in order.
	 *
	 * @var array[]
	 */
	private $replies = array();

	/**
	 * Search only the fixture plugin, and answer for AI.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function set_up_site() {
		wp_set_current_user( 1 );
		Flow_Post_Type::register();
		Run_Store::register();
		delete_option( Custom_Triggers::OPTION );
		delete_option( Normalizer::OPTION );
		delete_transient( 'jetpack_flow_ai_paused' );
		add_filter(
			'jetpack_flow_hook_sources',
			static fn() => array(
				'acme' => array(
					'label'   => 'Acme Forms - Contact Form Builder',
					'path'    => __DIR__ . '/fixtures/acme-forms',
					'version' => '1.0',
				),
			)
		);
		add_filter(
			'jetpack_flow_pre_ai_text',
			function ( $reply, $prompt ) {
				$this->prompts[] = $prompt;
				return $this->replies ? wp_json_encode( array_shift( $this->replies ), JSON_UNESCAPED_SLASHES ) : 'no idea';
			},
			10,
			2
		);
	}

	/**
	 * Only hooks that really fire may be offered, with what AI needs to choose between them.
	 */
	public function test_scanner_reads_real_calls_only() {
		$hooks = array_column( Hook_Scanner::search( 'an Acme Forms entry is saved' ), null, 'name' );

		$this->assertSame( 'acme_forms_entry_saved', array_key_first( $hooks ) );
		$this->assertSame( 'Fires after a submission has been saved.', $hooks['acme_forms_entry_saved']['doc'] );
		$this->assertCount( 2, $hooks['acme_forms_entry_saved']['args'] );
		$this->assertEqualsCanonicalizing(
			array( 'acme_forms_entry_saved', 'acme_forms_before_render', 'acme_forms_settings', 'acme_forms_status_{}', 'acme_forms_{}_done', 'acme_forms_paid', 'acme_forms_wrapped' ),
			array_keys( $hooks )
		);
	}

	/**
	 * WordPress fires publish_acme_guide again on every edit of published content, which must not run the flow again.
	 */
	public function test_editing_published_content_does_not_run_the_flow_again() {
		register_post_type(
			'acme_guide',
			array(
				'labels'  => array( 'singular_name' => 'Guide' ),
				'show_ui' => true,
			)
		);
		$trigger = Custom_Triggers::add( 'A guide is published', 'publish_acme_guide' );
		$flow    = Flow_Store::save(
			array(
				'name'     => 'Guide',
				'enabled'  => true,
				'triggers' => array( $trigger['id'] ),
				'steps'    => array(
					array(
						'type'   => 'create_draft',
						'config' => array( 'title' => 'x' ),
					),
				),
			)
		);
		Custom_Triggers::listen();

		$id = wp_insert_post(
			array(
				'post_type'   => 'acme_guide',
				'post_title'  => 'Hello',
				'post_status' => 'publish',
			)
		);
		$this->assertCount( 1, Run_Store::query( array( 'post_parent' => $flow['id'] ) ) );

		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Hello again',
			)
		);
		$this->assertCount( 1, Run_Store::query( array( 'post_parent' => $flow['id'] ) ) );
	}

	/**
	 * AI may complete a dynamic name, but a hook that is not in the code must be refused.
	 *
	 * @param string $hook  What AI answers.
	 * @param bool   $saved Whether that becomes a trigger.
	 * @dataProvider provide_ai_choices
	 */
	#[DataProvider( 'provide_ai_choices' )]
	public function test_only_hooks_found_in_the_code_are_saved( $hook, $saved ) {
		$answer        = array(
			'hook'  => $hook,
			'label' => 'Acme form sent',
		);
		$this->replies = array( $answer, array( 'words' => 'entry' ), $answer );

		$result = Custom_Triggers::add( 'When an Acme Forms form is submitted' );

		$this->assertSame( $saved, ! is_wp_error( $result ) );
		$this->assertCount( $saved ? 1 : 0, Custom_Triggers::all() );
		$this->assertCount( $saved ? 1 : 3, $this->prompts, 'A clear answer takes one request, and a retry happens once.' );
		if ( ! $saved ) {
			$this->assertSame( 'trigger_not_found', $result->get_error_code() );
			$this->assertNotEmpty( $result->get_error_data()['alternatives'] );
		}
	}

	/**
	 * AI answers.
	 *
	 * @return array
	 */
	public static function provide_ai_choices() {
		return array(
			'exact'    => array( 'acme_forms_entry_saved', true ),
			'dynamic'  => array( 'acme_forms_status_paid', true ),
			'invented' => array( 'acme_forms_submitted', false ),
			'unfilled' => array( 'acme_forms_status_{}', false ),
			'none'     => array( '', false ),
		);
	}

	/**
	 * The whole path: the plugin's hook queues a run, and the step receives the visitor's data.
	 */
	public function test_event_reaches_the_action() {
		$user = wp_insert_user(
			array(
				'user_login' => uniqid( 'owner' ),
				'user_pass'  => 'x',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user );
		$trigger = Custom_Triggers::add( 'Acme Forms entry saved', 'acme_forms_entry_saved' );
		$flow    = Flow_Store::save(
			array(
				'name'     => 'Lead',
				'enabled'  => true,
				'triggers' => array( $trigger['id'] ),
				'steps'    => array(
					array(
						'type'   => 'create_draft',
						'config' => array(
							'title'   => 'Lead from {{email}}',
							'content' => '{{content}}',
						),
					),
				),
			)
		);
		wp_set_current_user( 0 );
		Custom_Triggers::listen();
		$fields = array(
			'Your email' => 'ann@example.com',
			'Message'    => 'Call me',
			'password'   => 'hunter2',
		);

		do_action( 'acme_forms_entry_saved', $fields, 7 );
		do_action( 'acme_forms_entry_saved', $fields, 7 );
		$this->assertSame( 'kept', apply_filters( 'acme_forms_entry_saved', 'kept', 7 ) );

		$runs = array_values( array_filter( Run_Store::query( array( 'post_parent' => $flow['id'] ) ), static fn( $run ) => ! in_array( 'kept', $run['data']['payload'], true ) ) );
		$this->assertCount( 1, $runs, 'The same event must not run twice.' );
		$this->assertStringNotContainsString( 'hunter2', (string) wp_json_encode( $runs[0], JSON_UNESCAPED_SLASHES ) );

		Runner::run( $runs[0]['id'] );
		$draft = get_posts(
			array(
				'post_status' => 'draft',
				'title'       => 'Lead from ann@example.com',
			)
		);
		$this->assertSame( 'Call me', $draft[0]->post_content );
		$this->assertSame( array(), $this->prompts, 'Clear names need no AI.' );
	}

	/**
	 * Popular form plugins shape their data very differently. None of these should need AI.
	 *
	 * @param array $args  Hook arguments.
	 * @param array $names Argument names.
	 * @dataProvider provide_form_shapes
	 */
	#[DataProvider( 'provide_form_shapes' )]
	public function test_rules_understand_common_form_shapes( $args, $names ) {
		$payload = Normalizer::normalize( 'custom_x', Payload::from_hook( $args, $names ), array( '{{email}} {{name}} {{first_name}} {{last_name}} {{content}} {{phone}}' ) );

		$this->assertSame( 'ann@example.com', $payload['email'] );
		$this->assertSame( 'Ann Lee', $payload['name'] );
		$this->assertSame( array( 'Ann', 'Lee' ), array( $payload['first_name'], $payload['last_name'] ) );
		$this->assertSame( 'Hello there', $payload['content'] );
		$this->assertSame( '+358 40 123 4567', $payload['phone'] );
		$this->assertSame( array(), $this->prompts );
	}

	/**
	 * Shapes modelled on form plugins' documented hook data.
	 *
	 * @return array
	 */
	public static function provide_form_shapes() {
		$field = static fn( $id, $label, $value ) => array(
			'id'       => $id,
			'label'    => $label,
			'value'    => $value,
			'settings' => array( 'placeholder' => 'x@example.com' ),
		);
		return array(
			'list of labelled fields'     => array(
				array(
					array(
						'form_id' => 3,
						'fields'  => array( $field( 1, 'Name', 'Ann Lee' ), $field( 2, 'Email', 'ann@example.com' ), $field( 3, 'Phone', '+358 40 123 4567' ), $field( 4, 'Message', 'Hello there' ) ),
						'title'   => 'Contact',
					),
				),
				array( 'form_data' ),
			),
			'numeric keys, labels apart'  => array(
				array(
					array(
						'1' => 'Ann Lee',
						'2' => 'ann@example.com',
						'3' => '+358 40 123 4567',
						'4' => 'Hello there',
					),
					array(
						'title'  => 'Contact',
						'fields' => array(
							array(
								'id'    => 1,
								'label' => 'Name',
							),
							array(
								'id'    => 2,
								'label' => 'Email',
							),
							array(
								'id'    => 3,
								'label' => 'Phone',
							),
							array(
								'id'    => 4,
								'label' => 'Message',
							),
						),
					),
				),
				array( 'entry', 'form' ),
			),
			'first and last name, JSON'   => array(
				array( '{"names":{"first_name":"Ann","last_name":"Lee"},"email":"ann@example.com","phone":"+358 40 123 4567","message":"Hello there"}' ),
				array( 'form_data' ),
			),
			'answers with the whole form' => array(
				array(
					array(
						'names'   => array(
							'first_name' => 'Ann',
							'last_name'  => 'Lee',
						),
						'email'   => 'ann@example.com',
						'phone'   => '+358 40 123 4567',
						'message' => 'Hello there',
						'actions' => array( 'success_message' => 'Thank you' ),
					),
					(object) array(
						'title'       => 'Contact',
						'form_fields' => '{"fields":[{"element":"input_name","attributes":{"name":"names"},"settings":{"label":"Name"}}]}',
					),
				),
				array( 'form_data', 'form' ),
			),
			'object with public data'     => array(
				array(
					(object) array(
						'form_name' => 'Contact us',
						'posted'    => array(
							'your-name'    => 'Ann Lee',
							'your-email'   => 'ann@example.com',
							'your-tel'     => '+358 40 123 4567',
							'your-message' => 'Hello there',
						),
					),
				),
				array( 'contact_form' ),
			),
		);
	}

	/**
	 * AI is asked once per shape, and never shown what the visitor wrote.
	 */
	public function test_ai_maps_unknown_names_once_without_seeing_values() {
		$data          = array(
			'Sähköposti' => 'ann@example.com',
			'Kaverin'    => 'bob@example.com',
			'Puhelin'    => '040 123 4567',
		);
		$steps         = array( '{{email}} {{phone}}' );
		$this->replies = array(
			array(
				'email' => 1,
				'phone' => 3,
			),
		);

		$first           = Normalizer::normalize( 'custom_x', Payload::flatten( $data ), $steps );
		$data['Puhelin'] = '050 999 8888';
		$second          = Normalizer::normalize( 'custom_x', Payload::flatten( $data ), $steps );

		$this->assertSame( 'ann@example.com', $first['email'] );
		$this->assertSame( '040 123 4567', $first['phone'] );
		$this->assertSame( '050 999 8888', $second['phone'] );
		$this->assertCount( 1, $this->prompts );
		$this->assertStringContainsString( 'Sähköposti', $this->prompts[0] );
		$this->assertStringNotContainsString( '@example.com', $this->prompts[0] );
		$this->assertStringNotContainsString( '040', $this->prompts[0] );
	}

	/**
	 * Values AI reads out of free text must really be in it.
	 */
	public function test_values_in_free_text_are_verified() {
		$payload       = Payload::flatten( array( 'blob' => "Hi, I'm Ann Lee, reach me at ann@example.com" ) );
		$this->replies = array(
			array(
				'name'       => -1,
				'first_name' => -1,
				'email'      => -1,
			),
			array(
				'name'       => 'Ann Lee',
				'first_name' => 'Mallory',
			),
		);

		$result = Normalizer::normalize( 'custom_x', $payload, array( '{{name}} {{first_name}} {{email}}' ) );

		$this->assertSame( 'ann@example.com', $result['email'] );
		$this->assertSame( 'Ann Lee', $result['name'] );
		$this->assertSame( '', (string) ( $result['first_name'] ?? '' ) );
	}

	/**
	 * Hooks such as user_register pass only an ID, which is no use to an action.
	 */
	public function test_id_brings_in_its_record() {
		$user_id = wp_insert_user(
			array(
				'user_login' => uniqid( 'ann' ),
				'user_pass'  => 'hunter2',
				'user_email' => uniqid( 'ann' ) . '@example.com',
			)
		);

		$payload = Normalizer::normalize( 'custom_x', Payload::from_hook( array( $user_id ), array( 'user_id' ) ), array( '{{email}}' ) );

		$this->assertSame( get_userdata( $user_id )->user_email, $payload['email'] );
		$this->assertArrayNotHasKey( 'user_user_pass', $payload );
	}

	/**
	 * WooCommerce fires these hooks while the customer's password is still in the request.
	 *
	 * @param array $request  Submitted form.
	 * @param array $args     Hook arguments.
	 * @param array $names    Argument names.
	 * @param array $expected Payload.
	 * @dataProvider provide_password_requests
	 */
	#[DataProvider( 'provide_password_requests' )]
	public function test_hooks_leave_out_passwords_and_reset_keys( $request, $args, $names, $expected ) {
		$before = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$_POST  = $request;
		try {
			$this->assertSame( $expected, Payload::from_hook( $args, $names ) );
		} finally {
			$_POST = $before;
		}
	}

	/**
	 * Fields of WooCommerce's account forms, and names other plugins give a repeated password.
	 *
	 * @return array
	 */
	public static function provide_password_requests() {
		return array(
			'account details' => array(
				array(
					'account_email'    => 'ann@example.com',
					'password_current' => 'hunter1',
					'password_1'       => 'hunter2',
					'password_2'       => 'hunter2',
				),
				array( 0 ),
				array( 'user_id' ),
				array(
					'user_id'               => 0,
					'request_account_email' => 'ann@example.com',
				),
			),
			'new password'    => array(
				array(
					'password_1'  => 'hunter2',
					'password_2'  => 'hunter2',
					'reset_key'   => 'k3y',
					'reset_login' => 'ann',
				),
				array(),
				array(),
				array( 'request_reset_login' => 'ann' ),
			),
			'reset link'      => array(
				array(),
				array( 'ann', 'k3y' ),
				array( 'user_login', 'key' ),
				array( 'user_login' => 'ann' ),
			),
			'other names'     => array(
				array(
					'password_confirmation' => 'hunter2',
					'pass1-text'            => 'hunter2',
					'rp_key'                => 'k3y',
					'passenger'             => 'Ann',
				),
				array(),
				array(),
				array( 'request_passenger' => 'Ann' ),
			),
		);
	}

	/**
	 * Secrets and card numbers must never be stored in a run.
	 */
	public function test_payload_leaves_out_secrets() {
		$values = Payload::flatten(
			array(
				'user_pass' => 'hunter2',
				'_wpnonce'  => 'abc',
				'security'  => 'abc',
				'card'      => '4242 4242 4242 4242',
				'note'      => 'fine',
				'data'      => 'topic=quote&_acme_nonce=abc123',
			)
		);
		$this->assertSame(
			array(
				'note'       => 'fine',
				'data_topic' => 'quote',
			),
			$values
		);
	}
}
