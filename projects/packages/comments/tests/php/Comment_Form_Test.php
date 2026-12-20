<?php
/**
 * Tests for Comment_Form.
 *
 * @package automattic/jetpack-comments
 */

namespace Automattic\Jetpack\Comments;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Comments\Comment_Form
 */
#[CoversClass( Comment_Form::class )]
class Comment_Form_Test extends BaseTestCase {

	public function set_up() {
		parent::set_up();
		add_filter(
			'wp_die_handler',
			function () {
				/** @return never */
				return function () {
					throw new RuntimeException();
				};
			}
		);
	}

	public function tear_down() {
		$_POST = array();
		unset( $_SERVER['HTTP_ORIGIN'] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_verify_nonce
	 */
	#[DataProvider( 'provide_verify_nonce' )]
	public function test_verify_nonce( $logged_in, $nonce, $origin, $allowed ) {
		if ( $logged_in ) {
			wp_set_current_user(
				wp_insert_user(
					array(
						'user_login' => 'reader',
						'user_pass'  => 'pass',
					)
				)
			);
		}
		if ( null !== $nonce ) {
			$_POST[ Comment_Form::NONCE_NAME ] = 'valid' === $nonce ? wp_create_nonce( Comment_Form::NONCE_ACTION ) : $nonce;
		}
		if ( null !== $origin ) {
			$_SERVER['HTTP_ORIGIN'] = $origin;
		}

		if ( ! $allowed ) {
			$this->expectException( RuntimeException::class );
		}
		Comment_Form::init()->verify_nonce();
		$this->addToAssertionCount( 1 );
	}

	public static function provide_verify_nonce() {
		return array(
			'logged out, no nonce'             => array( false, null, null, false ),
			'logged out, cached nonce'         => array( false, 'stale', null, true ),
			'logged in, valid nonce'           => array( true, 'valid', null, true ),
			'logged in, bad nonce'             => array( true, 'stale', null, false ),
			'logged in, bad nonce, same site'  => array( true, 'stale', 'http://example.org', true ),
			'logged in, bad nonce, other site' => array( true, 'stale', 'https://evil.test', false ),
		);
	}

	public function test_markup_keeps_the_theme_submit_button() {
		// Not render(): it enqueues the JS build, which CI's PHP tests run without.
		$method = new \ReflectionMethod( Comment_Form::class, 'markup' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true ); // Deprecated in PHP 8.5, needed before 8.1.
		}

		$markup = $method->invoke(
			Comment_Form::init(),
			array(
				'submit_button' => '<input name="custom-%1$s" type="submit" id="custom-%2$s" class="%3$s" value="custom-%4$s" />',
				'name_submit'   => 'foo-name',
				'id_submit'     => 'foo-id',
				'class_submit'  => 'foo-class',
				'label_submit'  => 'foo-label',
			)
		);

		$this->assertStringContainsString( '<input name="custom-foo-name" type="submit" id="custom-foo-id" class="foo-class" value="custom-foo-label" />', $markup );
	}

	public function test_greeting_is_escaped_in_the_reply_title() {
		update_option( 'highlander_comment_form_prompt', '<img src=x onerror=alert(1)>' );

		$defaults = Comment_Form::init()->comment_form_defaults( array() );

		$this->assertSame( '&lt;img src=x onerror=alert(1)&gt;', $defaults['title_reply'] );
	}

	/**
	 * @dataProvider provide_site_name_is_plain_text
	 */
	#[DataProvider( 'provide_site_name_is_plain_text' )]
	public function test_site_name_is_plain_text( $saved, $expected ) {
		// Saving runs the name through esc_html(), so the option holds "The Horse&#039;s Tale &amp; Co".
		update_option( 'blogname', $saved );

		$method = new \ReflectionMethod( Comment_Form::class, 'site_name' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true ); // Deprecated in PHP 8.5, needed before 8.1.
		}

		$this->assertSame( $expected, $method->invoke( null ) );
	}

	public static function provide_site_name_is_plain_text() {
		return array(
			'apostrophe and ampersand' => array( 'The Horse\'s Tale & Co', 'The Horse\'s Tale & Co' ),
			'quotes'                   => array( 'The "Best" Tale', 'The "Best" Tale' ),
			'markup'                   => array( '<b>Tale</b>', '<b>Tale</b>' ),
		);
	}

	/**
	 * @dataProvider provide_guest_strings_follow_require_name_email
	 */
	#[DataProvider( 'provide_guest_strings_follow_require_name_email' )]
	public function test_guest_strings_follow_require_name_email( $option, $expected ) {
		update_option( 'require_name_email', $option );
		$this->assertSame( $option, get_option( 'require_name_email' ) );
		$this->assertTrue( wp_register_script( Comment_Form::HANDLE, '', array(), '1.0', true ) );

		$captured = null;
		/** @return never */
		$capture = function ( $strings ) use ( &$captured ) {
			$captured = $strings;
			throw new RuntimeException( 'stop-after-strings' );
		};
		add_filter( 'jetpack_comments_strings', $capture );

		try {
			Comment_Form::init()->enqueue_assets();
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'stop-after-strings', $e->getMessage() );
		} finally {
			remove_filter( 'jetpack_comments_strings', $capture );
			wp_deregister_script( Comment_Form::HANDLE );
		}

		$this->assertIsArray( $captured );
		$this->assertSame( $expected, array_intersect_key( $captured, $expected ) );
	}

	public static function provide_guest_strings_follow_require_name_email() {
		return array(
			'required' => array(
				'1',
				array(
					'name'  => 'Name',
					'email' => 'Email',
					'intro' => 'Enter your name and email to comment.',
				),
			),
			'optional' => array(
				'',
				array(
					'name'  => 'Name (optional)',
					'email' => 'Email (optional)',
					'intro' => 'Enter your name and email, or leave them blank.',
				),
			),
		);
	}
}
