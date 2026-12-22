<?php
/**
 * Tests for applying a connection a host wrote to external storage.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for applying a connection a host wrote to external storage.
 *
 * @covers \Automattic\Jetpack\Connection\Stored_Connection
 */
#[CoversClass( Stored_Connection::class )]
class Stored_Connection_Test extends \WorDBless\BaseTestCase {

	const BLOG_ID = 1234;

	/**
	 * What the provider serves, by option name.
	 *
	 * @var array
	 */
	private $stored;

	/**
	 * The options the provider handles.
	 *
	 * @var string[]
	 */
	private $handled = array( 'id', 'blog_token', 'master_user', 'user_tokens' );

	/**
	 * Whether the provider is available.
	 *
	 * @var bool
	 */
	private $available = true;

	/**
	 * The connection owner's user ID.
	 *
	 * @var int
	 */
	private $owner_id;

	/**
	 * The hooks that fired, by name, each with its arguments and the user it ran as.
	 *
	 * @var array
	 */
	private $fired = array();

	/**
	 * Register a provider serving a connection, and record the hooks the command fires.
	 */
	public function set_up() {
		$this->owner_id = wp_insert_user(
			array(
				'user_login' => 'owner',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		$this->stored   = array(
			'id'          => self::BLOG_ID,
			'blog_token'  => 'blogkey.blogsecret',
			'master_user' => $this->owner_id,
			'user_tokens' => array( $this->owner_id => "ownerkey.ownersecret.{$this->owner_id}" ),
		);

		// The ID a database copied from another site holds.
		\Jetpack_Options::update_option( 'id', 4321 );

		External_Storage::register_provider(
			new class( $this ) implements Storage_Provider_Interface {
				/**
				 * The test case, whose properties say what the provider serves.
				 *
				 * @var Stored_Connection_Test
				 */
				private $test;

				/**
				 * Constructor.
				 *
				 * @param Stored_Connection_Test $test The test case.
				 */
				public function __construct( $test ) {
					$this->test = $test;
				}

				/** @inheritDoc */
				public function is_available() {
					return $this->test->provider_state()['available'];
				}

				/** @inheritDoc */
				public function should_handle( $option_name ) {
					return in_array( $option_name, $this->test->provider_state()['handled'], true );
				}

				/** @inheritDoc */
				public function get( $option_name ) {
					return $this->test->provider_state()['stored'][ $option_name ] ?? null;
				}

				/** @inheritDoc */
				public function get_environment_id() {
					return 'test';
				}
			}
		);

		foreach ( array( 'jetpack_site_registered', 'jetpack_user_authorized', 'jetpack_authorize_ending_authorized' ) as $hook ) {
			add_action(
				$hook,
				function ( ...$args ) use ( $hook ) {
					$this->fired[ $hook ][] = array(
						'args' => $args,
						'user' => get_current_user_id(),
					);
				},
				10,
				3
			);
		}
	}

	/**
	 * Remove the provider, which `External_Storage` keeps in a static.
	 */
	public function tear_down() {
		$reflection = new \ReflectionClass( External_Storage::class );
		foreach ( array(
			'provider'   => null,
			'init_fired' => false,
		) as $property => $value ) {
			$prop = $reflection->getProperty( $property );
			// @todo Remove this call once we no longer need to support PHP <8.1.
			if ( PHP_VERSION_ID < 80100 ) {
				$prop->setAccessible( true );
			}
			$prop->setValue( null, $value );
		}
		wp_set_current_user( 0 );
	}

	/**
	 * What the test provider serves.
	 *
	 * @return array
	 */
	public function provider_state() {
		return array(
			'stored'    => $this->stored,
			'handled'   => $this->handled,
			'available' => $this->available,
		);
	}

	/**
	 * Applies a new connection as the owner, replaces the copied blog ID, and does nothing the second time.
	 */
	public function test_applies_a_new_connection_once() {
		Utils::set_wpcom_user_id( $this->owner_id, 4242 );

		$first  = ( new Stored_Connection() )->apply( self::BLOG_ID, 'blogkey', 'ownerkey' );
		$second = ( new Stored_Connection() )->apply( self::BLOG_ID, 'blogkey', 'ownerkey' );

		$this->assertSame(
			array(
				'result' => Stored_Connection::APPLIED,
				'site'   => true,
				'owner'  => true,
			),
			$first
		);
		$this->assertSame( array( 'result' => Stored_Connection::UNCHANGED ), $second );

		$this->assertSame(
			array(
				array(
					'args' => array( self::BLOG_ID, 'blogkey.blogsecret', false ),
					'user' => $this->owner_id,
				),
			),
			$this->fired['jetpack_site_registered']
		);
		$this->assertSame( array( $this->owner_id ), array_column( $this->fired['jetpack_user_authorized'], 'user' ) );
		$this->assertSame(
			array(
				array(
					'auth_type'    => Stored_Connection::AUTH_TYPE,
					'redirect_uri' => '',
				),
			),
			array_column( array_column( $this->fired['jetpack_authorize_ending_authorized'], 'args' ), 0 )
		);

		$this->assertSame( self::BLOG_ID, get_option( 'jetpack_options' )['id'] );
		$this->assertSame( 0, Utils::get_wpcom_user_id( $this->owner_id ) );
	}

	/**
	 * Runs only the steps for what differs from the connection last applied.
	 *
	 * @dataProvider changes_provider
	 *
	 * @param array       $applied         The record of the connection last applied.
	 * @param string|null $owner_token_key The owner token key the host passes.
	 * @param bool        $site            Whether the site's steps run.
	 * @param bool        $owner           Whether the owner's steps run.
	 */
	#[DataProvider( 'changes_provider' )]
	public function test_applies_only_what_changed( $applied, $owner_token_key, $site, $owner ) {
		update_option( Stored_Connection::APPLIED_OPTION, $applied + array( 'owner_id' => $this->owner_id ) );

		$result = ( new Stored_Connection() )->apply( self::BLOG_ID, 'blogkey', $owner_token_key );

		$this->assertSame(
			array(
				'result' => Stored_Connection::APPLIED,
				'site'   => $site,
				'owner'  => $owner,
			),
			$result
		);
		$this->assertSame( $site, isset( $this->fired['jetpack_site_registered'] ) );
		$this->assertSame( $owner, isset( $this->fired['jetpack_user_authorized'] ) );
	}

	/**
	 * Records of the connection last applied, and what changes.
	 *
	 * @return array
	 */
	public static function changes_provider() {
		$applied = array(
			'id'              => self::BLOG_ID,
			'blog_token_key'  => 'blogkey',
			'owner_token_key' => 'ownerkey',
		);

		return array(
			'a new owner token'                     => array( array( 'owner_token_key' => 'olderkey' ) + $applied, 'ownerkey', false, true ),
			'a new blog token'                      => array( array( 'blog_token_key' => 'olderkey' ) + $applied, 'ownerkey', true, true ),
			'a database copied from another site'   => array( array( 'id' => 4321 ) + $applied, 'ownerkey', true, true ),
			'a new blog token and no owner written' => array( array( 'blog_token_key' => 'olderkey' ) + $applied, null, true, false ),
		);
	}

	/**
	 * Changes nothing when storage doesn't serve the connection the host wrote, or its owner can't own it.
	 *
	 * @dataProvider refusals_provider
	 *
	 * @param array $provider What the provider serves and handles, and whether it is available.
	 * @param array $expected The expected result and details.
	 */
	#[DataProvider( 'refusals_provider' )]
	public function test_changes_nothing_when_it_refuses( $provider, $expected ) {
		$this->stored    = array_replace( $this->stored, $provider['stored'] ?? array() );
		$this->handled   = $provider['handled'] ?? $this->handled;
		$this->available = $provider['available'] ?? true;
		if ( isset( $provider['owner_token'] ) ) {
			$this->stored['user_tokens'][ $this->owner_id ] = "{$provider['owner_token']}.{$this->owner_id}";
		}
		if ( isset( $provider['owner_role'] ) ) {
			( new \WP_User( $this->owner_id ) )->set_role( $provider['owner_role'] );
		}

		$result = ( new Stored_Connection() )->apply( self::BLOG_ID, 'blogkey', 'ownerkey' );

		$this->assertSame( $expected, array_intersect_key( $result, $expected ) );
		$this->assertSame( array(), $this->fired );
		$this->assertFalse( get_option( Stored_Connection::APPLIED_OPTION ) );
		$this->assertSame( 4321, get_option( 'jetpack_options' )['id'] );
	}

	/**
	 * What the provider serves, and the result.
	 *
	 * @return array
	 */
	public static function refusals_provider() {
		return array(
			'storage unavailable'                  => array(
				array( 'available' => false ),
				array(
					'result' => Stored_Connection::STORAGE_UNAVAILABLE,
					'option' => 'id',
				),
			),
			'storage not serving the owner'        => array(
				array( 'handled' => array( 'id', 'blog_token', 'user_tokens' ) ),
				array(
					'result' => Stored_Connection::STORAGE_UNAVAILABLE,
					'option' => 'master_user',
				),
			),
			'another blog ID'                      => array(
				array( 'stored' => array( 'id' => 999 ) ),
				array(
					'result'  => Stored_Connection::NOT_VISIBLE_YET,
					'options' => array( 'id' ),
				),
			),
			'an older blog token'                  => array(
				array( 'stored' => array( 'blog_token' => 'olderkey.secret' ) ),
				array(
					'result'  => Stored_Connection::NOT_VISIBLE_YET,
					'options' => array( 'blog_token' ),
				),
			),
			'no owner'                             => array(
				array( 'stored' => array( 'master_user' => null ) ),
				array(
					'result'  => Stored_Connection::NOT_VISIBLE_YET,
					'options' => array( 'master_user' ),
				),
			),
			'an older owner token'                 => array(
				array( 'owner_token' => 'olderkey.secret' ),
				array(
					'result'  => Stored_Connection::NOT_VISIBLE_YET,
					'options' => array( 'user_tokens' ),
				),
			),
			'an owner who is not an administrator' => array( array( 'owner_role' => 'author' ), array( 'result' => Stored_Connection::OWNER_MISSING ) ),
			'an owner who does not exist'          => array(
				array(
					'stored' => array(
						'master_user' => 9999,
						'user_tokens' => array( 9999 => 'ownerkey.ownersecret.9999' ),
					),
				),
				array(
					'result'  => Stored_Connection::OWNER_MISSING,
					'user_id' => 9999,
				),
			),
		);
	}
}
