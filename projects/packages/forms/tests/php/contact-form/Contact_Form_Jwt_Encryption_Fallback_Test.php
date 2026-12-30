<?php
/**
 * Tests for the form token when OpenSSL cannot encrypt its attributes.
 *
 * @package automattic/jetpack-forms
 */

namespace Automattic\Jetpack\Forms\ContactForm;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\JWT;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once __DIR__ . '/crypto-shims.php';

/**
 * Test class for Contact_Form::get_jwt() encryption fallbacks.
 *
 * @covers \Automattic\Jetpack\Forms\ContactForm\Contact_Form
 */
#[CoversClass( Contact_Form::class )]
class Contact_Form_Jwt_Encryption_Fallback_Test extends BaseTestCase {

	/**
	 * Whether the openssl_get_cipher_methods() shim reports no ciphers.
	 *
	 * @var bool
	 */
	public static $no_ciphers = false;

	/**
	 * Whether the openssl_encrypt() shim fails.
	 *
	 * @var bool
	 */
	public static $encrypt_fails = false;

	/**
	 * Whether the openssl_get_cipher_methods() shim behaves as if OpenSSL is not installed.
	 *
	 * @var bool
	 */
	public static $openssl_missing = false;

	/**
	 * Whether the sodium_crypto_secretbox() shim fails.
	 *
	 * @var bool
	 */
	public static $sodium_fails = false;

	public function set_up() {
		parent::set_up();
		Constants::set_constant( 'JETPACK_BLOG_TOKEN', 'test.token' );
	}

	public function tear_down() {
		self::$no_ciphers      = false;
		self::$encrypt_fails   = false;
		self::$sodium_fails    = false;
		self::$openssl_missing = false;
		Constants::clear_single_constant( 'JETPACK_BLOG_TOKEN' );
		Contact_Form::$forms         = array();
		Contact_Form::$forms_context = array();
		Contact_Form::$last          = null;
		parent::tear_down();
	}

	/**
	 * Failure modes of attribute encryption.
	 *
	 * @return array
	 */
	public static function provide_encryption_failures() {
		return array(
			'no supported cipher'   => array( 'no_ciphers' ),
			'openssl_encrypt fails' => array( 'encrypt_fails' ),
			'no OpenSSL extension'  => array( 'openssl_missing' ),
		);
	}

	/**
	 * When OpenSSL cannot encrypt, the token falls back to sodium and stays unreadable.
	 *
	 * @dataProvider provide_encryption_failures
	 *
	 * @param string $failure Which shim to switch on.
	 */
	#[DataProvider( 'provide_encryption_failures' )]
	public function test_token_stays_encrypted_when_openssl_cannot_encrypt( $failure ) {
		self::${$failure} = true;
		$logged           = array();
		add_action(
			'jetpack_forms_log',
			function ( $event ) use ( &$logged ) {
				$logged[] = $event;
			}
		);
		$form = new Contact_Form(
			array(
				'to'       => 'private-recipient@example.com',
				'webhooks' => array( array( 'url' => 'https://hooks.example.com/private-path' ) ),
			),
			"[contact-field label='Name' type='name'/]"
		);

		$jwt     = $form->get_jwt();
		$payload = json_decode( JWT::urlsafe_b64_decode( explode( '.', $jwt )[1] ), true );

		$this->assertIsArray( $payload );
		$this->assertSame( Contact_Form::SODIUM_CIPHER, $payload['cipher'] );
		$this->assertArrayNotHasKey( 'attributes', $payload );
		$this->assertStringNotContainsString( 'private', wp_json_encode( $payload, JSON_UNESCAPED_SLASHES ) );
		$this->assertSame( 'private-recipient@example.com', Contact_Form::get_instance_from_jwt( $jwt )->get_attribute( 'to' ) );
		$this->assertContains( 'jwt_encrypted_with_sodium', $logged );
	}

	public function test_form_without_token_submits_with_settings_resolved_on_server() {
		global $post;
		self::$no_ciphers   = true;
		self::$sodium_fails = true;
		wp_set_current_user( 0 );
		$plugin = Contact_Form_Plugin::init();
		kses_remove_filters(); // Kses would leave the shortcode's quotes slashed in WorDBless.
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Form page',
				'post_content' => '[contact-form to="private-recipient@example.com"][contact-field label="Name" type="name" required="1"/][/contact-form]',
				'post_status'  => 'publish',
			)
		);
		kses_init_filters();
		$post = get_post( $post_id );
		$html = apply_filters( 'the_content', $post->post_content );
		$this->assertStringNotContainsString( 'jetpack_contact_form_jwt', $html );
		$this->assertStringContainsString( '"useAjax":false', $html );
		$this->assertMatchesRegularExpression( "/name='contact-form-hash' value='([0-9a-f]+)'/", $html );
		preg_match( "/name='contact-form-hash' value='([0-9a-f]+)'/", $html, $matches );
		preg_match( "/<input[^>]*name='(g{$post_id}[^']*)'/s", $html, $field );

		// The submission request starts with fresh per-request form state.
		Contact_Form::$forms         = array();
		Contact_Form::$forms_context = array();
		$_POST                       = array(
			'action'            => 'grunion-contact-form',
			'contact-form-id'   => (string) $post_id,
			'contact-form-hash' => $matches[1],
			$field[1]           => 'Visitor',
		);
		// Stops processing right after the form is rebuilt and validated, before mail or redirect.
		$stop = static function () {
			return new \WP_Error( 'stop_before_send', 'stop' );
		};
		add_filter( 'jetpack_contact_form_is_spam', $stop );
		$result = $plugin->process_form_submission();
		remove_filter( 'jetpack_contact_form_is_spam', $stop );
		$_POST = array();

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'stop_before_send', $result->get_error_code() );
		$this->assertSame( 'private-recipient@example.com', Contact_Form::$forms[ $matches[1] ]->get_attribute( 'to' ) );
	}
}
