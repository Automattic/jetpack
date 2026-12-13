<?php
/**
 * @package automattic/jetpack-publicize
 */

namespace Automattic\Jetpack\Publicize;

use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

class Publicize_Classic_Message_Test extends BaseTestCase {
	private $publicize_instance;
	private $original_message_meta;
	private $original_request;

	public function set_up() {
		parent::set_up();
		$this->original_message_meta = get_registered_meta_keys( 'post', 'post' )['_wpas_mess'] ?? null;
		$this->original_request      = array( $_POST, $_SERVER['REQUEST_METHOD'] ?? null );
		add_post_type_support( 'post', 'publicize' );
		register_post_meta(
			'post',
			'_wpas_mess',
			array(
				'type'    => 'string',
				'single'  => true,
				'default' => 'SITE {title} {url}',
			)
		);
		$this->publicize_instance = $this->getMockBuilder( Publicize::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'get_services' ) )
			->getMock();
		$this->publicize_instance->expects( $this->once() )->method( 'get_services' )->willReturn( array() );
	}

	public function tear_down() {
		unregister_post_meta( 'post', '_wpas_mess' );
		if ( null !== $this->original_message_meta ) {
			register_post_meta( 'post', '_wpas_mess', $this->original_message_meta );
		}
		$_POST = $this->original_request[0];
		if ( null === $this->original_request[1] ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->original_request[1];
		}
		parent::tear_down();
	}

	/** @dataProvider message_provider */
	#[DataProvider( 'message_provider' )]
	public function test_classic_save_keeps_explicit_messages_and_allows_clearing( $original, $submitted, $expected ) {
		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Classic fixture',
				'post_status' => 'draft',
			)
		);
		if ( null !== $original ) {
			update_post_meta( $post_id, '_wpas_mess', $original );
		}
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST['wpas']             = array( 0 => 1 );
		if ( null !== $submitted ) {
			$_POST['wpas_title'] = $submitted;
		}
		$this->publicize_instance->save_meta( $post_id, get_post( $post_id ) );
		$this->assertSame( $expected, get_post_meta( $post_id, '_wpas_mess', true ) );
	}

	public static function message_provider() {
		return array(
			'unedited default' => array( null, '', '' ),
			'explicit custom'  => array( null, 'Custom {title}', 'Custom {title}' ),
			'cleared custom'   => array( 'Custom {title}', '', '' ),
			'zero message'     => array( null, '0', '0' ),
			'absent field'     => array( 'Existing', null, 'Existing' ),
		);
	}
}
