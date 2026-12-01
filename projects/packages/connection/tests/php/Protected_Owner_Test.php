<?php
/**
 * Tests for the protected owner anchor and the predicates consumers gate on.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache as StatusCache;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;

/**
 * Tests for the protected owner anchor and the predicates consumers gate on.
 *
 * @covers \Automattic\Jetpack\Connection\Protected_Owner
 * @covers \Automattic\Jetpack\Connection\Manager
 */
#[AllowMockObjectsWithoutExpectations]
#[CoversClass( Protected_Owner::class )]
#[CoversClass( Manager::class )]
class Protected_Owner_Test extends TestCase {

	const ANCHORED_WPCOM_ID = 4242;

	const BYSTANDER_WPCOM_ID = 7777;

	const BLOG_ID = 1234;

	/**
	 * Administrator standing in as the connection owner.
	 *
	 * @var int
	 */
	private $owner_id;

	/**
	 * Manager supplying the connection's capability mapping.
	 *
	 * @var Manager
	 */
	private $caps_manager;

	/**
	 * WordPress.com answers this test added, removed in `tearDown()` whether or not they were used.
	 *
	 * @var callable[]
	 */
	private $wpcom_answers = array();

	/**
	 * Initialize the testing environment.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->owner_id = wp_insert_user(
			array(
				'user_login' => 'protected_owner',
				'user_pass'  => 'pass',
				'user_email' => 'owner@example.com',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( 0 );

		$this->caps_manager = new Manager();
		add_filter( 'map_meta_cap', array( $this->caps_manager, 'jetpack_connection_custom_caps' ), 1, 4 );
	}

	/**
	 * Clean up the testing environment.
	 */
	public function tearDown(): void {
		parent::tearDown();
		remove_filter( 'map_meta_cap', array( $this->caps_manager, 'jetpack_connection_custom_caps' ), 1 );
		wp_set_current_user( 0 );
		remove_all_filters( 'jetpack_connection_requires_protected_owner' );
		remove_all_filters( 'jetpack_connection_ownership_transferable' );
		remove_all_filters( 'jetpack_offline_mode' );
		remove_all_filters( 'jetpack_disconnect_cap' );
		foreach ( array( 'ATOMIC_SITE_ID', 'ATOMIC_CLIENT_ID', 'WPCOMSH__PLUGIN_FILE', 'WPCOM_IS_VIP_ENV' ) as $constant ) {
			Constants::clear_single_constant( $constant );
		}
		StatusCache::clear();
		foreach ( $this->wpcom_answers as $answer ) {
			remove_filter( 'pre_http_request', $answer, 10 );
		}
		WorDBless_Users::init()->clear_all_users();
		WorDBless_Options::init()->clear_options();
	}

	/**
	 * A Tokens stub reporting that a user holds a token.
	 *
	 * @param int $user_id The local user the token belongs to.
	 * @return \PHPUnit\Framework\MockObject\MockObject|Tokens
	 */
	private function connected_tokens( $user_id ) {
		$tokens = $this->getMockBuilder( Tokens::class )
			->onlyMethods( array( 'get_access_token' ) )
			->getMock();
		$tokens->method( 'get_access_token' )->willReturn(
			(object) array(
				'secret'           => 'key.secret',
				'external_user_id' => $user_id,
			)
		);

		return $tokens;
	}

	/**
	 * A Tokens stub reporting that a user holds no token.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject|Tokens
	 */
	private function disconnected_tokens() {
		$tokens = $this->getMockBuilder( Tokens::class )
			->onlyMethods( array( 'get_access_token' ) )
			->getMock();
		$tokens->method( 'get_access_token' )->willReturn( false );

		return $tokens;
	}

	/**
	 * Build a Manager with a stubbed connection owner and WordPress.com user data lookup.
	 *
	 * @param int|false $owner_id       What `get_connection_owner_id()` should report.
	 * @param mixed     $owner_data     What the WordPress.com lookup should return on a miss.
	 * @param mixed     $lookup_matcher Optional invocation matcher for the lookup.
	 * @param bool      $connected      Whether the owner holds a token.
	 * @return \PHPUnit\Framework\MockObject\MockObject|Manager
	 */
	private function manager( $owner_id, $owner_data = false, $lookup_matcher = null, $connected = true ) {
		$tokens = $connected ? $this->connected_tokens( $owner_id ) : $this->disconnected_tokens();

		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'get_connection_owner_id', 'get_connected_user_data', 'get_tokens' ) )
			->getMock();

		$manager->method( 'get_connection_owner_id' )->willReturn( $owner_id );
		$manager->method( 'get_tokens' )->willReturn( $tokens );

		if ( null === $lookup_matcher ) {
			$manager->method( 'get_connected_user_data' )->willReturn( $owner_data );
		} else {
			$manager->expects( $lookup_matcher )->method( 'get_connected_user_data' )->willReturn( $owner_data );
		}

		return $manager;
	}

	/**
	 * Build a Manager whose WordPress.com claim is stubbed.
	 *
	 * @param mixed $record What the assert should answer, or null for an unreachable WordPress.com.
	 * @return \PHPUnit\Framework\MockObject\MockObject|Manager
	 */
	private function asserting_manager( $record ) {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'get_connection_owner_id', 'get_tokens', 'assert_protected_owner_record' ) )
			->getMock();

		$manager->method( 'get_connection_owner_id' )->willReturn( $this->owner_id );
		$manager->method( 'get_tokens' )->willReturn( $this->connected_tokens( $this->owner_id ) );
		$manager->method( 'assert_protected_owner_record' )->willReturn( $record );

		return $manager;
	}

	/**
	 * Build a Manager whose WordPress.com release is stubbed.
	 *
	 * @param mixed $record  What the release should answer, or null for an unreachable WordPress.com.
	 * @param mixed $matcher Optional invocation matcher for the release call.
	 * @return \PHPUnit\Framework\MockObject\MockObject|Manager
	 */
	private function releasing_manager( $record, $matcher = null ) {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'get_connection_owner_id', 'get_tokens', 'relinquish_protected_owner_record' ) )
			->getMock();

		$manager->method( 'get_connection_owner_id' )->willReturn( $this->owner_id );
		$manager->method( 'get_tokens' )->willReturn( $this->connected_tokens( $this->owner_id ) );

		if ( null === $matcher ) {
			$manager->method( 'relinquish_protected_owner_record' )->willReturn( $record );
		} else {
			$manager->expects( $matcher )->method( 'relinquish_protected_owner_record' )->willReturn( $record );
		}

		return $manager;
	}

	/**
	 * Act as the connection owner, an administrator, who holds the capability the setters need.
	 */
	private function act_as_administrator() {
		wp_set_current_user( $this->owner_id );
	}

	/**
	 * Anchor the site and act as the administrator the anchor names.
	 */
	private function act_as_confirmed_owner() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, self::ANCHORED_WPCOM_ID );
		$this->act_as_administrator();
	}

	/**
	 * Build a Manager whose WordPress.com ownership call is stubbed, so an attempted transfer
	 * can be asserted on without a network round trip.
	 *
	 * @param int        $owner_id      What `get_connection_owner_id()` should report.
	 * @param mixed      $wpcom_matcher Invocation matcher for the WordPress.com ownership call.
	 * @param true|array $accepted      What WordPress.com answers the switch with.
	 * @return \PHPUnit\Framework\MockObject\MockObject|Manager
	 */
	private function transfer_manager( $owner_id, $wpcom_matcher, $accepted = true ) {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods(
				array( 'get_connection_owner_id', 'get_tokens', 'get_connected_user_data', 'update_connection_owner_wpcom' )
			)
			->getMock();

		$manager->method( 'get_connection_owner_id' )->willReturn( $owner_id );
		$manager->method( 'get_tokens' )->willReturn( $this->connected_tokens( $owner_id ) );
		// Nobody resolves over the network here, so each test states the bindings it relies on.
		$manager->method( 'get_connected_user_data' )->willReturn( false );
		$manager->expects( $wpcom_matcher )->method( 'update_connection_owner_wpcom' )->willReturn( $accepted );

		return $manager;
	}

	/**
	 * Create an administrator who could stand in as a new connection owner.
	 *
	 * @param string $login The user login.
	 * @return int The new user's ID.
	 */
	private function candidate( $login = 'transfer_candidate' ) {
		return wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => 'pass',
				'user_email' => $login . '@example.com',
				'role'       => 'administrator',
			)
		);
	}

	/**
	 * Create a user in a role to act as, or 0 for nobody logged in.
	 *
	 * @param string|null $role The role to create, or null for no user at all.
	 * @return int The user ID, or 0.
	 */
	private function actor( $role ) {
		if ( null === $role ) {
			return 0;
		}

		return wp_insert_user(
			array(
				'user_login' => 'actor_' . $role,
				'user_pass'  => 'pass',
				'user_email' => 'actor_' . $role . '@example.com',
				'role'       => $role,
			)
		);
	}

	/**
	 * Write an anchor naming a WordPress.com user.
	 *
	 * @param int $wpcom_user_id The anchored WordPress.com user ID.
	 */
	private function anchor( $wpcom_user_id = self::ANCHORED_WPCOM_ID ) {
		Protected_Owner::set( $wpcom_user_id, $this->owner_id );
	}

	// ── has_protected_owner ──────────────────────────────────────────────

	/**
	 * The owner WordPress.com confirms as the anchored identity is the protected owner.
	 */
	public function test_has_protected_owner_when_the_owner_binding_matches_the_anchor() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, self::ANCHORED_WPCOM_ID );

		$manager = $this->manager( $this->owner_id, false, $this->never() );

		$this->assertTrue( $manager->has_protected_owner() );
	}

	/**
	 * A different WordPress.com identity does not satisfy the anchor.
	 */
	public function test_has_protected_owner_is_false_when_the_owner_binding_differs() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, 9999 );

		$manager = $this->manager( $this->owner_id, false, $this->never() );

		$this->assertFalse( $manager->has_protected_owner() );
	}

	/**
	 * With no anchor there is nothing to match, and nothing is asked of WordPress.com.
	 */
	public function test_has_protected_owner_is_false_without_an_anchor() {
		$manager = $this->manager( $this->owner_id, false, $this->never() );

		$this->assertFalse( $manager->has_protected_owner() );
	}

	/**
	 * No connected owner means no protected owner.
	 */
	public function test_has_protected_owner_is_false_without_a_connected_owner() {
		$this->anchor();

		$manager = $this->manager( false, false, $this->never() );

		$this->assertFalse( $manager->has_protected_owner() );
	}

	/**
	 * An owner WordPress.com cannot confirm fails closed.
	 */
	public function test_has_protected_owner_is_false_when_nothing_is_bound_and_wpcom_cannot_confirm() {
		$this->anchor();

		$manager = $this->manager( $this->owner_id, false );

		$this->assertFalse( $manager->has_protected_owner() );
	}

	/**
	 * With nothing bound, one lookup re-establishes the binding and the gate answers from it.
	 */
	public function test_has_protected_owner_reheals_an_absent_binding_from_wpcom() {
		$this->anchor();

		$manager = $this->manager( $this->owner_id, array( 'ID' => self::ANCHORED_WPCOM_ID ), $this->once() );

		$this->assertTrue( $manager->has_protected_owner() );
		$this->assertSame( self::ANCHORED_WPCOM_ID, Utils::get_wpcom_user_id( $this->owner_id ) );
	}

	/**
	 * The identity looked up is the connection owner's, so a row on any other user is never what
	 * answers the gate. Asserted on the lookup itself: an outcome assertion would pass here
	 * whether or not the owner was where the answer came from.
	 */
	public function test_the_gate_resolves_the_connection_owner_and_nobody_else() {
		$this->anchor();

		$bystander = wp_insert_user(
			array(
				'user_login' => 'protected_owner_bystander',
				'user_pass'  => 'pass',
			)
		);
		Utils::set_wpcom_user_id( $bystander, self::ANCHORED_WPCOM_ID );

		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'get_connection_owner_id', 'get_connected_user_data', 'get_tokens' ) )
			->getMock();
		$manager->method( 'get_connection_owner_id' )->willReturn( $this->owner_id );
		$manager->method( 'get_tokens' )->willReturn( $this->connected_tokens( $this->owner_id ) );
		$manager->expects( $this->once() )
			->method( 'get_connected_user_data' )
			->with( $this->owner_id )
			->willReturn( false );

		$this->assertFalse( $manager->has_protected_owner() );
	}

	/**
	 * The owner holding the anchored ID is not enough on its own: without a live token the binding
	 * is not evidence of a current connection, and a row written by another subsystem would pass.
	 */
	public function test_a_binding_without_a_live_token_does_not_satisfy_the_gate() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, self::ANCHORED_WPCOM_ID );

		$manager = $this->manager( $this->owner_id, false, $this->never(), false );

		$this->assertFalse( $manager->has_protected_owner() );
	}

	/**
	 * A response carrying no ID is not a confirmation.
	 */
	public function test_has_protected_owner_is_false_when_the_response_carries_no_id() {
		$this->anchor();

		$manager = $this->manager( $this->owner_id, array( 'email' => 'owner@example.com' ) );

		$this->assertFalse( $manager->has_protected_owner() );
	}

	// ── is_ownership_transferable ────────────────────────────────────────

	/**
	 * Ownership stays transferable while no anchor is set.
	 */
	public function test_ownership_is_transferable_without_an_anchor() {
		$this->assertTrue( ( new Manager() )->is_ownership_transferable() );
	}

	/**
	 * A locked anchor makes ownership non-transferable.
	 */
	public function test_ownership_is_not_transferable_with_a_locked_anchor() {
		$this->anchor();

		$this->assertFalse( ( new Manager() )->is_ownership_transferable() );
	}

	/**
	 * The lock holds when the owner does *not* match the anchor, which is when it matters most.
	 */
	public function test_ownership_is_not_transferable_when_the_owner_does_not_match_the_anchor() {
		$this->anchor();

		Utils::set_wpcom_user_id( $this->owner_id, 9999 );

		$manager = $this->manager( $this->owner_id, false, $this->never() );

		$this->assertFalse( $manager->has_protected_owner(), 'Test setup: the owner should not match.' );
		$this->assertFalse( $manager->is_ownership_transferable() );
	}

	/**
	 * A locked anchor wins over a consumer filtering ownership back open.
	 */
	public function test_a_locked_anchor_outranks_the_transferable_filter() {
		$this->anchor();
		add_filter( 'jetpack_connection_ownership_transferable', '__return_true' );

		$this->assertFalse( ( new Manager() )->is_ownership_transferable() );
	}

	// ── current_user_can_transfer_ownership ──────────────────────────────

	/**
	 * An administrator may be offered a transfer on an ordinary, unlocked site.
	 */
	public function test_an_administrator_may_transfer_ownership() {
		$this->act_as_administrator();

		$this->assertTrue( ( new Manager() )->current_user_can_transfer_ownership() );
	}

	/**
	 * Nobody is offered a transfer the endpoint would refuse, or that the host does not allow.
	 *
	 * @dataProvider provide_reasons_not_to_offer_a_transfer
	 *
	 * @param callable $arrange Sets up the reason.
	 */
	#[DataProvider( 'provide_reasons_not_to_offer_a_transfer' )]
	public function test_ownership_transfer_is_not_offered( $arrange ) {
		$this->act_as_administrator();
		$arrange();

		$this->assertFalse( ( new Manager() )->current_user_can_transfer_ownership() );
	}

	/**
	 * Data provider for test_ownership_transfer_is_not_offered.
	 *
	 * @return array
	 */
	public static function provide_reasons_not_to_offer_a_transfer() {
		return array(
			'no jetpack_disconnect'     => array(
				static function () {
					add_filter( 'jetpack_disconnect_cap', fn() => array( 'do_not_allow' ) );
				},
			),
			'offline mode'              => array(
				static function () {
					add_filter( 'jetpack_offline_mode', '__return_true' );
				},
			),
			'WordPress.com on Atomic'   => array(
				static function () {
					Constants::set_constant( 'ATOMIC_SITE_ID', 1 );
					Constants::set_constant( 'ATOMIC_CLIENT_ID', 1 );
					Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', 'wpcomsh.php' );
				},
			),
			'VIP'                       => array(
				static function () {
					Constants::set_constant( 'WPCOM_IS_VIP_ENV', true );
				},
			),
			'locked to another account' => array(
				static function () {
					Protected_Owner::set( self::ANCHORED_WPCOM_ID, 1 );
				},
			),
		);
	}

	/**
	 * The anchored owner may be offered a transfer on a locked site, but only while connected.
	 *
	 * @dataProvider provide_anchored_owner_connection
	 *
	 * @param bool $connected Whether the anchored owner holds a token.
	 */
	#[DataProvider( 'provide_anchored_owner_connection' )]
	public function test_the_anchored_owner_is_offered_a_transfer_while_connected( $connected ) {
		$this->act_as_confirmed_owner();

		$this->assertSame( $connected, $this->manager( $this->owner_id, false, null, $connected )->current_user_can_transfer_ownership() );
	}

	/**
	 * Data provider for test_the_anchored_owner_is_offered_a_transfer_while_connected.
	 *
	 * @return array
	 */
	public static function provide_anchored_owner_connection() {
		return array(
			'connected'     => array( true ),
			'not connected' => array( false ),
		);
	}

	// ── update_connection_owner ──────────────────────────────────────────

	/**
	 * A locked anchor refuses an ownership transfer outright.
	 */
	public function test_a_locked_anchor_refuses_an_ownership_transfer() {
		$this->anchor();

		$manager = $this->transfer_manager( $this->owner_id, $this->never() );
		$result  = $manager->update_connection_owner( $this->candidate() );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'ownership_locked', $result->get_error_code() );
		$this->assertFalse( Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * An owner who does not match the anchor is exactly who must not be able to pass ownership
	 * on: local `master_user` can legitimately point at a non-anchored admin while the real
	 * protected owner is away.
	 */
	public function test_an_owner_who_does_not_match_the_anchor_cannot_pass_ownership_on() {
		$this->anchor();

		$interloper = $this->candidate( 'transfer_interloper' );
		Utils::set_wpcom_user_id( $interloper, 9999 );

		$manager = $this->transfer_manager( $interloper, $this->never() );

		$this->assertFalse( $manager->has_protected_owner(), 'Test setup: the owner should not match.' );

		$result = $manager->update_connection_owner( $this->candidate() );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'ownership_locked', $result->get_error_code() );
	}

	/**
	 * Refused before the candidate is validated, so a locked site never reports a problem with
	 * the requested user and invites a retry that cannot work.
	 */
	public function test_the_lock_is_reported_ahead_of_an_invalid_candidate() {
		$this->anchor();

		$editor = wp_insert_user(
			array(
				'user_login' => 'transfer_editor',
				'user_pass'  => 'pass',
				'user_email' => 'transfer_editor@example.com',
				'role'       => 'editor',
			)
		);

		$manager = $this->transfer_manager( $this->owner_id, $this->never() );
		$result  = $manager->update_connection_owner( $editor );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'ownership_locked', $result->get_error_code() );
	}

	/**
	 * The lock protects an identity, so the owner it names is the one person it is not against.
	 */
	public function test_the_anchored_owner_may_move_the_connection() {
		$candidate = $this->candidate();
		Utils::set_wpcom_user_id( $candidate, self::BYSTANDER_WPCOM_ID );
		$this->act_as_confirmed_owner();

		$manager = $this->transfer_manager( $this->owner_id, $this->once() );

		$this->assertTrue( $manager->update_connection_owner( $candidate ) );
		$this->assertSame( $candidate, (int) Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * Handing the site to somebody else ends the protection, matching the record WordPress.com
	 * drops for a switch the owner signed. An anchor it will no longer confirm locks nobody.
	 */
	public function test_moving_the_site_off_the_anchored_owner_releases_the_anchor() {
		$candidate = $this->candidate();
		Utils::set_wpcom_user_id( $candidate, self::BYSTANDER_WPCOM_ID );
		$this->act_as_confirmed_owner();

		$manager = $this->transfer_manager( $this->owner_id, $this->once() );

		$this->assertTrue( $manager->update_connection_owner( $candidate ) );
		$this->assertNull( Protected_Owner::get_locked(), 'The anchor should be released.' );
	}

	/**
	 * Taking the master slot back is the lock being satisfied rather than given up, which is the
	 * ordinary way an owner recovers a site an agency connected for them.
	 */
	public function test_handing_the_site_to_the_anchored_owner_keeps_the_anchor() {
		$interloper = $this->candidate( 'transfer_interloper' );
		Utils::set_wpcom_user_id( $interloper, self::BYSTANDER_WPCOM_ID );
		$this->act_as_confirmed_owner();

		$manager = $this->transfer_manager( $interloper, $this->once() );

		$this->assertTrue( $manager->update_connection_owner( $this->owner_id ) );
		$this->assertSame( $this->owner_id, (int) Jetpack_Options::get_option( 'master_user' ) );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The anchor should survive.' );
	}

	/**
	 * It is the stored binding that lets somebody through, not merely being a connected
	 * administrator on a locked site.
	 */
	public function test_a_connected_administrator_who_is_not_the_anchored_owner_is_still_refused() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, self::BYSTANDER_WPCOM_ID );
		$this->act_as_administrator();

		$manager = $this->transfer_manager( $this->owner_id, $this->never() );
		$result  = $manager->update_connection_owner( $this->candidate() );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'ownership_locked', $result->get_error_code() );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The anchor should survive.' );
	}

	/**
	 * A plugin cannot lock the anchored owner out of their own site through the deprecated filter.
	 */
	public function test_the_deprecated_filter_cannot_refuse_the_anchored_owner() {
		$this->act_as_confirmed_owner();
		add_filter( 'jetpack_connection_ownership_transferable', '__return_false' );

		$manager = $this->transfer_manager( $this->owner_id, $this->once() );

		$this->assertTrue( $manager->update_connection_owner( $this->candidate() ) );
	}

	/**
	 * Passing the lock is not the same as being told the site is transferable: the predicate
	 * answers for the site, and consumers read it to decide whether to offer a transfer at all.
	 */
	public function test_the_anchored_owner_does_not_make_the_site_transferable() {
		$this->act_as_confirmed_owner();

		$this->assertFalse( ( new Manager() )->is_ownership_transferable() );
	}

	/**
	 * The binding outlives the token, so carrying the anchored ID without a live connection is
	 * not the owner — the same pair `resolve_wpcom_user_id()` insists on.
	 */
	public function test_an_unconnected_user_carrying_the_anchored_id_cannot_move_the_site() {
		$this->act_as_confirmed_owner();

		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'get_connection_owner_id', 'get_tokens', 'update_connection_owner_wpcom' ) )
			->getMock();

		$manager->method( 'get_connection_owner_id' )->willReturn( $this->owner_id );
		$manager->method( 'get_tokens' )->willReturn( $this->disconnected_tokens() );
		$manager->expects( $this->never() )->method( 'update_connection_owner_wpcom' );

		$result = $manager->update_connection_owner( $this->candidate() );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'ownership_locked', $result->get_error_code() );
	}

	/**
	 * WordPress.com accepts switches it does not release its own record for, and a bare `true`
	 * does not say which happened. An anchor dropped against a record WordPress.com kept locks
	 * the site to nobody, and reconcile cannot repair it: it returns before asking when there is
	 * no local anchor left. The reverse mistake repairs itself, so an unresolvable owner stays.
	 */
	public function test_a_transfer_to_an_unresolvable_owner_keeps_the_anchor() {
		$candidate = $this->candidate();
		$this->act_as_confirmed_owner();

		$manager = $this->transfer_manager( $this->owner_id, $this->once() );

		$this->assertSame( 0, $manager->resolve_wpcom_user_id( $candidate ), 'Test setup: unresolvable.' );
		$this->assertTrue( $manager->update_connection_owner( $candidate ) );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The anchor should survive.' );
	}

	/**
	 * Once WordPress.com reports what the switch did, that report decides on its own.
	 */
	public function test_wordpress_com_reporting_a_release_clears_the_anchor() {
		$candidate = $this->candidate();
		$this->act_as_confirmed_owner();

		$manager = $this->transfer_manager( $this->owner_id, $this->once(), array( 'released' => true ) );

		$this->assertTrue( $manager->update_connection_owner( $candidate ) );
		$this->assertNull( Protected_Owner::get_locked(), 'The anchor should be released.' );
	}

	/**
	 * A report with no `released` key is a WordPress.com that did not say, which is the same
	 * silence a bare `true` carries — and silence never clears.
	 */
	public function test_a_report_that_says_nothing_about_the_record_keeps_the_anchor() {
		$candidate = $this->candidate();
		Utils::set_wpcom_user_id( $candidate, self::BYSTANDER_WPCOM_ID );
		$this->act_as_confirmed_owner();

		$manager = $this->transfer_manager( $this->owner_id, $this->once(), array( 'switched' => true ) );

		$this->assertTrue( $manager->update_connection_owner( $candidate ) );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The anchor should survive.' );
	}

	/**
	 * The report is believed in both directions, including over a local comparison that would
	 * otherwise have cleared.
	 */
	public function test_wordpress_com_keeping_its_record_keeps_the_anchor() {
		$candidate = $this->candidate();
		Utils::set_wpcom_user_id( $candidate, self::BYSTANDER_WPCOM_ID );
		$this->act_as_confirmed_owner();

		$manager = $this->transfer_manager( $this->owner_id, $this->once(), array( 'released' => false ) );

		$this->assertTrue( $manager->update_connection_owner( $candidate ) );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The anchor should survive.' );
	}

	// ── requires_protected_owner ─────────────────────────────────────────

	/**
	 * Nothing requires a protected owner by default.
	 */
	public function test_requires_protected_owner_is_false_by_default() {
		$this->assertFalse( ( new Manager() )->requires_protected_owner() );
	}

	/**
	 * A consumer opts in through the filter.
	 */
	public function test_requires_protected_owner_can_be_declared_via_filter() {
		add_filter( 'jetpack_connection_requires_protected_owner', '__return_true' );

		$this->assertTrue( ( new Manager() )->requires_protected_owner() );
	}

	/**
	 * The requirement is a moment, not a standing declaration: a consumer that is active and
	 * already protected can still answer false, which is the test-mode case.
	 */
	public function test_requires_protected_owner_is_independent_of_has_protected_owner() {
		$this->anchor();

		Utils::set_wpcom_user_id( $this->owner_id, self::ANCHORED_WPCOM_ID );

		$manager = $this->manager( $this->owner_id, false, $this->never() );

		$this->assertTrue( $manager->has_protected_owner() );
		$this->assertFalse( $manager->requires_protected_owner() );
	}

	// ── set_protected_owner / clear_protected_owner ──────────────────────

	/**
	 * Anchoring a confirmed administrator locks the anchor and promotes them.
	 */
	public function test_set_protected_owner_writes_the_anchor_and_promotes_the_owner() {
		$this->act_as_administrator();

		$manager = $this->asserting_manager(
			array(
				'status'        => 'recorded',
				'wpcom_user_id' => self::ANCHORED_WPCOM_ID,
			)
		);

		$this->assertTrue( $manager->set_protected_owner( $this->owner_id ) );

		$anchor = (array) Protected_Owner::get();

		$this->assertSame( self::ANCHORED_WPCOM_ID, $anchor['wpcom_user_id'] ?? null );
		$this->assertSame( $this->owner_id, $anchor['local_user_id'] ?? null );
		$this->assertMatchesRegularExpression(
			'/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
			$anchor['confirmed_at'] ?? '',
			'confirmed_at should be an ISO 8601 UTC timestamp.'
		);
		$this->assertSame( $this->owner_id, (int) Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * A non-administrator cannot be anchored.
	 */
	public function test_set_protected_owner_rejects_a_non_administrator() {
		$subscriber = wp_insert_user(
			array(
				'user_login' => 'protected_owner_subscriber',
				'user_pass'  => 'pass',
				'role'       => 'subscriber',
			)
		);

		$this->act_as_administrator();

		$manager = $this->manager( $this->owner_id, array( 'ID' => self::ANCHORED_WPCOM_ID ), $this->never() );
		$result  = $manager->set_protected_owner( $subscriber );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_not_admin', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
	}

	/**
	 * An identity WordPress.com cannot confirm is never anchored.
	 */
	public function test_set_protected_owner_rejects_an_unconfirmed_identity() {
		$this->act_as_administrator();

		$manager = $this->asserting_manager(
			array(
				'status'        => 'recorded',
				'wpcom_user_id' => 0,
			)
		);
		$result  = $manager->set_protected_owner( $this->owner_id );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_not_verified', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
		$this->assertFalse( Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * An anchor that already says exactly this is stored as requested, so it reports success.
	 * `update_option()` reports false for that case as well as for a failed write.
	 */
	public function test_set_reports_success_when_the_anchor_already_says_this() {
		$established = Protected_Owner::set( self::ANCHORED_WPCOM_ID, $this->owner_id );

		// Back to back, so `confirmed_at` matches and the write is the no-op that
		// `update_option()` reports as false.
		$repeated = Protected_Owner::set( self::ANCHORED_WPCOM_ID, $this->owner_id );

		$this->assertTrue( $established );
		$this->assertTrue( $repeated, 'An anchor already saying exactly this is stored as requested.' );
	}

	/**
	 * An anchor naming nobody is one `get()` rejects, so it is refused rather than persisted as a
	 * locked row every reader treats as absent.
	 *
	 * @dataProvider unusable_anchor_ids
	 *
	 * @param int $wpcom_user_id The WordPress.com user ID to attempt.
	 * @param int $local_user_id The local user ID to attempt.
	 */
	#[DataProvider( 'unusable_anchor_ids' )]
	public function test_set_refuses_to_write_an_anchor_naming_nobody( $wpcom_user_id, $local_user_id ) {
		$this->assertFalse( Protected_Owner::set( $wpcom_user_id, $local_user_id ) );
		$this->assertNull( Protected_Owner::get() );
		$this->assertFalse( Jetpack_Options::get_option( 'protected_owner' ) );
	}

	/**
	 * ID pairs that cannot make a usable anchor.
	 *
	 * @return array
	 */
	public static function unusable_anchor_ids() {
		return array(
			'no WordPress.com ID' => array( 0, 7 ),
			'no local ID'         => array( 4242, 0 ),
			'neither'             => array( 0, 0 ),
		);
	}

	/**
	 * An anchor that could not be stored must not leave the site promoted: ownership would have
	 * moved with nothing locking it, and the caller would have been told it worked.
	 */
	public function test_set_protected_owner_does_not_promote_when_the_anchor_cannot_be_stored() {
		$this->act_as_administrator();

		$block = static function ( $value, $old_value ) {
			return $old_value;
		};
		add_filter( 'pre_update_option_jetpack_options', $block, 10, 2 );

		$manager = $this->asserting_manager(
			array(
				'status'        => 'recorded',
				'wpcom_user_id' => self::ANCHORED_WPCOM_ID,
			)
		);
		$result  = $manager->set_protected_owner( $this->owner_id );

		remove_filter( 'pre_update_option_jetpack_options', $block, 10 );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_not_stored', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
		$this->assertFalse( Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * Clearing the anchor unlocks ownership without changing who the owner is.
	 */
	public function test_clear_protected_owner_removes_the_anchor_and_leaves_the_owner_alone() {
		$this->anchor();
		Jetpack_Options::update_option( 'master_user', $this->owner_id );
		$this->act_as_administrator();

		$this->assertTrue( ( new Manager() )->clear_protected_owner() );

		$this->assertNull( Protected_Owner::get() );
		$this->assertSame( $this->owner_id, (int) Jetpack_Options::get_option( 'master_user' ) );
		$this->assertTrue( ( new Manager() )->is_ownership_transferable() );
	}

	/**
	 * Establishing a protected owner needs permission to manage the connection, and refuses
	 * before it looks anything up — so an unauthorized caller cannot use the argument errors to
	 * learn which users are administrators or hold a token.
	 *
	 * @dataProvider unauthorized_actors
	 *
	 * @param string|null $role The role to act as, or null for nobody logged in.
	 */
	#[DataProvider( 'unauthorized_actors' )]
	public function test_set_protected_owner_refuses_an_unauthorized_actor( $role ) {
		wp_set_current_user( $this->actor( $role ) );

		$manager = $this->manager( $this->owner_id, array( 'ID' => self::ANCHORED_WPCOM_ID ), $this->never() );
		$result  = $manager->set_protected_owner( $this->owner_id );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_forbidden', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
		$this->assertFalse( Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * Actors who cannot manage the connection. Nobody logged in covers WP-CLI and cron.
	 *
	 * @return array
	 */
	public static function unauthorized_actors() {
		return array(
			'nobody logged in' => array( null ),
			'a subscriber'     => array( 'subscriber' ),
			'an editor'        => array( 'editor' ),
		);
	}

	/**
	 * An unreachable WordPress.com leaves nothing behind. The site cannot confirm who owns it, so
	 * it must not end up protecting anybody on its own say-so.
	 */
	public function test_establishing_fails_closed_when_wpcom_cannot_be_reached() {
		$this->act_as_administrator();

		$result = $this->asserting_manager( null )->set_protected_owner( $this->owner_id );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_unconfirmed', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
		$this->assertFalse( Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * A site already held by another account is refused and told to contact support. Nothing is
	 * written locally: an owner the next claimant could overwrite protects nobody.
	 */
	public function test_a_site_held_by_another_account_is_sent_to_support() {
		$this->act_as_administrator();

		$result = $this->asserting_manager(
			array(
				'status'        => 'locked_to_other',
				'wpcom_user_id' => 0,
			)
		)
			->set_protected_owner( $this->owner_id );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_claimed_by_other', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
	}

	/**
	 * A stored anchor naming a different account is kept, and WordPress.com is not asked.
	 */
	public function test_set_protected_owner_refuses_to_replace_a_different_local_anchor() {
		$this->act_as_administrator();
		$this->anchor( self::ANCHORED_WPCOM_ID );
		Utils::set_wpcom_user_id( $this->owner_id, self::BYSTANDER_WPCOM_ID );

		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'assert_protected_owner_record' ) )
			->getMock();
		$manager->expects( $this->never() )->method( 'assert_protected_owner_record' );

		$result = $manager->set_protected_owner( $this->owner_id );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_claimed_by_other', $result->get_error_code() );
		$this->assertSame( self::ANCHORED_WPCOM_ID, Protected_Owner::get()['wpcom_user_id'] ?? null );
	}

	/**
	 * A `recorded` answer for a different account must not overwrite an anchor the site already holds.
	 */
	public function test_set_protected_owner_keeps_a_local_anchor_wordpress_com_does_not_name() {
		$this->act_as_administrator();
		$this->anchor( self::ANCHORED_WPCOM_ID );

		$result = $this->asserting_manager(
			array(
				'status'        => 'recorded',
				'wpcom_user_id' => self::BYSTANDER_WPCOM_ID,
			)
		)->set_protected_owner( $this->owner_id );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_claimed_by_other', $result->get_error_code() );
		$this->assertSame( self::ANCHORED_WPCOM_ID, Protected_Owner::get()['wpcom_user_id'] ?? null );
		$this->assertSame( 0, Utils::get_wpcom_user_id( $this->owner_id ) );
		$this->assertFalse( Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * The owner re-confirming an existing claim is accepted rather than refused.
	 */
	public function test_the_owner_reconfirming_its_own_claim_succeeds() {
		$this->act_as_administrator();

		$manager = $this->asserting_manager(
			array(
				'status'        => 'already_yours',
				'wpcom_user_id' => self::ANCHORED_WPCOM_ID,
			)
		);

		$this->assertTrue( $manager->set_protected_owner( $this->owner_id ) );
		$this->assertTrue( Protected_Owner::is_locked() );
	}

	/**
	 * A claim can only anchor the user making it, because it is signed as them.
	 */
	public function test_an_admin_cannot_anchor_somebody_else() {
		$this->act_as_administrator();
		$other = $this->candidate( 'other_admin' );

		$result = $this->asserting_manager(
			array(
				'status'        => 'recorded',
				'wpcom_user_id' => self::ANCHORED_WPCOM_ID,
			)
		)->set_protected_owner( $other );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_not_self', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
	}

	/**
	 * A verdict other than acceptance is refused even when it carries an ID.
	 *
	 * @dataProvider unaccepted_verdicts
	 *
	 * @param string $status The verdict WordPress.com gives.
	 */
	#[DataProvider( 'unaccepted_verdicts' )]
	public function test_set_protected_owner_refuses_a_verdict_that_is_not_acceptance( $status ) {
		$this->act_as_administrator();

		$result = $this->asserting_manager(
			array(
				'status'        => $status,
				'wpcom_user_id' => self::ANCHORED_WPCOM_ID,
			)
		)->set_protected_owner( $this->owner_id );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_not_verified', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
		$this->assertSame( 0, Utils::get_wpcom_user_id( $this->owner_id ) );
		$this->assertFalse( Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * Verdicts that do not mean the claim landed.
	 *
	 * @return array
	 */
	public static function unaccepted_verdicts() {
		return array(
			'refused'            => array( 'invalid' ),
			'an unknown verdict' => array( 'pending' ),
		);
	}

	/**
	 * Answer the next WordPress.com request, and keep the request that was sent.
	 *
	 * Matched on the host rather than the path, so a wrong path is still intercepted and fails an
	 * assertion instead of leaving the suite to make a real request.
	 *
	 * @param array|null $record The JSON body to answer with, or null for no body at all.
	 * @param int        $code   The HTTP status to answer with.
	 * @return \stdClass Filled in with the request's `url`, `method` and `body` once it is sent.
	 */
	private function answer_wpcom( $record, $code = 200 ) {
		$sent = new \stdClass();

		$answer = static function ( $response, $args, $url ) use ( $record, $code, $sent ) {
			if ( false === strpos( $url, 'public-api.wordpress.com' ) ) {
				return $response;
			}

			$sent->url    = $url;
			$sent->method = $args['method'] ?? '';
			$sent->body   = $args['body'] ?? null;

			return array(
				'headers'  => array(),
				'body'     => null === $record ? '' : wp_json_encode( $record, JSON_UNESCAPED_SLASHES ),
				'response' => array(
					'code'    => $code,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		$this->wpcom_answers[] = $answer;
		add_filter( 'pre_http_request', $answer, 10, 3 );

		return $sent;
	}

	/**
	 * Give the owner the site ID and the blog and user tokens a signed request needs.
	 */
	private function connect_the_owner() {
		Jetpack_Options::update_option( 'id', self::BLOG_ID );
		Jetpack_Options::update_option( 'blog_token', 'blogkey.private' );
		Jetpack_Options::update_option( 'user_tokens', array( $this->owner_id => 'ownerkey.private.' . $this->owner_id ) );
	}

	/**
	 * The REST resource both contracts call, as it appears in a request URL.
	 *
	 * @return string
	 */
	private function protected_owner_url() {
		return 'https://public-api.wordpress.com/wpcom/v2/sites/' . self::BLOG_ID . '/jetpack-protected-owner';
	}

	/**
	 * A request URL with the signature arguments dropped, so an assertion sees only what the
	 * caller put there. They land in the query string when no auth location is configured.
	 *
	 * @param string $url The URL the request went to.
	 * @return string
	 */
	private function without_signature( $url ) {
		return remove_query_arg( array( 'token', 'timestamp', 'nonce', 'body-hash', 'signature' ), $url );
	}

	/**
	 * The claim goes out as a signed POST to this site's resource, and an accepted answer is
	 * anchored. Every other test here stubs the call, so a wrong route would reach production
	 * unnoticed.
	 */
	public function test_set_protected_owner_claims_over_rest() {
		$this->act_as_administrator();
		$this->connect_the_owner();

		$sent = $this->answer_wpcom(
			array(
				'status'        => 'recorded',
				'wpcom_user_id' => self::ANCHORED_WPCOM_ID,
			)
		);

		$this->assertTrue( ( new Manager() )->set_protected_owner( $this->owner_id ) );

		$this->assertSame( $this->protected_owner_url(), $this->without_signature( $sent->url ) );
		$this->assertSame( 'POST', $sent->method );

		// The claimed identity comes from the signature, so a claim that named one would let a
		// caller anchor somebody else.
		$this->assertEmpty( $sent->body );
		$this->assertStringNotContainsString( 'wpcom_user_id', $sent->url );

		$anchor = (array) Protected_Owner::get();
		$this->assertSame( self::ANCHORED_WPCOM_ID, $anchor['wpcom_user_id'] ?? null );
	}

	/**
	 * A WordPress.com that does not implement the route is no answer, so nothing is anchored.
	 *
	 * @dataProvider unanswered_statuses
	 *
	 * @param int $code The HTTP status WordPress.com answered with.
	 */
	#[DataProvider( 'unanswered_statuses' )]
	public function test_set_protected_owner_fails_closed_on_a_non_200( $code ) {
		$this->act_as_administrator();
		$this->connect_the_owner();

		$sent = $this->answer_wpcom( array( 'status' => 'recorded' ), $code );

		$result = ( new Manager() )->set_protected_owner( $this->owner_id );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_unconfirmed', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
		$this->assertNotEmpty( $sent->url ?? null, 'The claim never went out, so the status was not what refused it.' );
	}

	/**
	 * A 200 carrying nothing is not a record either, so nothing is anchored.
	 */
	public function test_set_protected_owner_fails_closed_on_an_empty_answer() {
		$this->act_as_administrator();
		$this->connect_the_owner();

		$this->answer_wpcom( null );

		$result = ( new Manager() )->set_protected_owner( $this->owner_id );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_unconfirmed', $result->get_error_code() );
		$this->assertNull( Protected_Owner::get() );
	}

	/**
	 * Statuses that carry a body but are not an answer.
	 *
	 * @return array
	 */
	public static function unanswered_statuses() {
		return array(
			'not implemented' => array( 404 ),
			'refused'         => array( 403 ),
			'server error'    => array( 500 ),
		);
	}

	/**
	 * Releasing the lock needs the same permission as taking it.
	 */
	public function test_clear_protected_owner_refuses_an_unauthorized_actor() {
		$this->anchor();
		wp_set_current_user( $this->actor( 'subscriber' ) );

		$result = ( new Manager() )->clear_protected_owner();

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_forbidden', $result->get_error_code() );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The lock must survive a refused clear.' );
	}

	/**
	 * An anchor that survives the delete must not report success: a caller told the lock was
	 * released carries on as though ownership were open.
	 */
	public function test_clear_protected_owner_reports_an_anchor_that_could_not_be_deleted() {
		$this->anchor();
		$this->act_as_administrator();

		// `protected_owner` is compact, so deleting it rewrites the `jetpack_options` row.
		$block = static function ( $value, $old_value ) {
			return $old_value;
		};
		add_filter( 'pre_update_option_jetpack_options', $block, 10, 2 );

		$result = ( new Manager() )->clear_protected_owner();

		remove_filter( 'pre_update_option_jetpack_options', $block, 10 );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_not_cleared', $result->get_error_code() );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The lock is still in place.' );
	}

	/**
	 * An anchor already absent is the state the caller asked for, so clearing again succeeds.
	 */
	public function test_clear_protected_owner_succeeds_when_there_is_no_anchor() {
		$this->act_as_administrator();

		$this->assertTrue( ( new Manager() )->clear_protected_owner() );
	}

	// ── release_protected_owner ──────────────────────────────────────────

	/**
	 * The confirmed owner gives up the lock once WordPress.com accepts.
	 */
	public function test_release_protected_owner_clears_the_anchor_when_wpcom_accepts() {
		$this->act_as_confirmed_owner();

		$manager = $this->releasing_manager( array( 'status' => 'released' ) );

		$this->assertTrue( $manager->release_protected_owner() );
		$this->assertNull( Protected_Owner::get_locked() );
	}

	/**
	 * Releasing unlocks ownership without handing the connection to somebody else.
	 */
	public function test_release_protected_owner_leaves_the_connection_owner_alone() {
		$this->act_as_confirmed_owner();
		Jetpack_Options::update_option( 'master_user', $this->owner_id );

		$manager = $this->releasing_manager( array( 'status' => 'released' ) );

		$this->assertTrue( $manager->release_protected_owner() );
		$this->assertSame( $this->owner_id, (int) Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * An administrator who is not the anchored identity is refused without asking WordPress.com.
	 */
	public function test_release_protected_owner_refuses_an_administrator_who_is_not_the_owner() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, self::BYSTANDER_WPCOM_ID );
		$this->act_as_administrator();

		$manager = $this->releasing_manager( null, $this->never() );
		$result  = $manager->release_protected_owner();

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_not_owner', $result->get_error_code() );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The lock is still in place.' );
	}

	/**
	 * Silence is not consent: an unreachable WordPress.com leaves the lock exactly as it was,
	 * because clearing here would unlock a site WordPress.com still holds.
	 */
	public function test_release_protected_owner_keeps_the_anchor_when_wpcom_is_unreachable() {
		$this->act_as_confirmed_owner();

		$manager = $this->releasing_manager( null );
		$result  = $manager->release_protected_owner();

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_unreleased', $result->get_error_code() );
		$this->assertSame( 503, $result->get_error_data()['status'] );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The lock is still in place.' );
	}

	/**
	 * WordPress.com is the one that decides, so its refusal overrides the local binding.
	 */
	public function test_release_protected_owner_refuses_when_wpcom_says_the_caller_is_not_the_owner() {
		$this->act_as_confirmed_owner();

		$manager = $this->releasing_manager( array( 'status' => 'not_owner' ) );
		$result  = $manager->release_protected_owner();

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_not_owner', $result->get_error_code() );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The lock is still in place.' );
	}

	/**
	 * Only an accepted verdict clears the anchor, even one that arrived as a 200.
	 */
	public function test_release_protected_owner_keeps_the_anchor_on_an_unrecognized_verdict() {
		$this->act_as_confirmed_owner();

		$manager = $this->releasing_manager( array( 'status' => 'maybe_later' ) );
		$result  = $manager->release_protected_owner();

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_not_released', $result->get_error_code() );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The lock is still in place.' );
	}

	/**
	 * WordPress.com holding nothing is the state the call asks for, so a stale anchor clears.
	 */
	public function test_release_protected_owner_clears_a_stale_anchor_when_wpcom_holds_nothing() {
		$this->act_as_confirmed_owner();

		$manager = $this->releasing_manager( array( 'status' => 'no_owner' ) );

		$this->assertTrue( $manager->release_protected_owner() );
		$this->assertNull( Protected_Owner::get_locked() );
	}

	/**
	 * An anchor already absent is the state the caller asked for, and costs no round trip. It
	 * warns all the same, because the other way to reach it is an anchor lost while
	 * WordPress.com kept its record, which leaves the site unable to claim ownership again.
	 */
	public function test_release_protected_owner_succeeds_when_there_is_no_anchor() {
		$this->act_as_administrator();

		$manager = $this->releasing_manager( null, $this->never() );
		$warning = '';

		set_error_handler(
			static function ( $errno, $errstr ) use ( &$warning ) {
				$warning = (string) $errstr;
				return true;
			},
			E_USER_WARNING
		);

		try {
			$released = $manager->release_protected_owner();
		} finally {
			restore_error_handler();
		}

		$this->assertTrue( $released );
		$this->assertStringContainsString( 'no protected owner on record', $warning );
	}

	/**
	 * Authorization precedes everything, so an unauthorized actor never reaches WordPress.com.
	 */
	public function test_release_protected_owner_refuses_an_unauthorized_actor() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, self::ANCHORED_WPCOM_ID );
		wp_set_current_user( 0 );

		$manager = $this->releasing_manager( null, $this->never() );
		$result  = $manager->release_protected_owner();

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'protected_owner_forbidden', $result->get_error_code() );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The lock is still in place.' );
	}

	// ── anchor shape ─────────────────────────────────────────────────────

	/**
	 * The written anchor carries exactly the keys the option is documented to hold.
	 */
	public function test_the_anchor_carries_the_documented_keys() {
		Protected_Owner::set( self::ANCHORED_WPCOM_ID, $this->owner_id );

		$this->assertSame(
			array( 'wpcom_user_id', 'local_user_id', 'confirmed_at' ),
			array_keys( (array) Protected_Owner::get() )
		);
	}

	/**
	 * An anchor without a WordPress.com ID names nobody and is not usable.
	 */
	public function test_an_anchor_without_a_wpcom_user_id_is_not_usable() {
		Jetpack_Options::update_option( 'protected_owner', array( 'confirmed_at' => '2026-01-01T00:00:00Z' ) );

		$this->assertNull( Protected_Owner::get() );
		$this->assertFalse( Protected_Owner::is_locked() );
		$this->assertTrue( ( new Manager() )->is_ownership_transferable() );
	}

	// ── resolve_protected_owner_state ────────────────────────────────────

	/**
	 * Eligibility is being an administrator, so a lesser role is told it is not.
	 */
	public function test_state_is_not_eligible_for_a_non_administrator() {
		wp_set_current_user( $this->actor( 'editor' ) );

		$manager = $this->manager( $this->owner_id, false, $this->never() );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertSame( Manager::PO_STATE_NOT_ELIGIBLE, $state['status'] );
	}

	/**
	 * An administrator with no token has no WordPress.com identity to confirm yet.
	 */
	public function test_state_needs_a_connection_before_an_admin_can_establish() {
		$this->act_as_administrator();

		$manager = $this->manager( $this->owner_id, false, $this->never(), false );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertSame( Manager::PO_STATE_NEEDS_CONNECT_TO_ESTABLISH, $state['status'] );
	}

	/**
	 * A connected administrator is the one case that can go on to establish.
	 */
	public function test_state_can_establish_for_a_connected_administrator() {
		$this->act_as_administrator();

		$manager = $this->manager( $this->owner_id, array( 'ID' => 77 ) );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertSame( Manager::PO_STATE_CAN_ESTABLISH, $state['status'] );
	}

	/**
	 * An anchored site with nobody holding the master slot needs the owner back.
	 */
	public function test_state_needs_an_owner_reconnect_when_the_master_slot_is_vacant() {
		$this->anchor();
		$this->act_as_administrator();

		$manager = $this->manager( false, false, $this->never() );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertSame( Manager::PO_STATE_NEEDS_OWNER_RECONNECT, $state['status'] );
	}

	/**
	 * A resolved zero means the owner could not be identified, which is not evidence of a
	 * different one — the same account still holds the slot, with no token left to prove it.
	 */
	public function test_state_needs_an_owner_reconnect_when_the_owner_cannot_be_identified() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, self::ANCHORED_WPCOM_ID );
		$this->act_as_administrator();

		$manager = $this->manager( $this->owner_id, false, $this->never(), false );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertSame( Manager::PO_STATE_NEEDS_OWNER_RECONNECT, $state['status'] );
	}

	/**
	 * An agency holding master while the protected owner is away is a gated state, not a broken
	 * one, so it is reported as needing a different owner rather than a reconnect.
	 */
	public function test_state_needs_a_different_owner_when_another_account_holds_master() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, 9999 );
		$this->act_as_administrator();

		$manager = $this->manager( $this->owner_id, false, $this->never() );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertSame( Manager::PO_STATE_NEEDS_DIFFERENT_OWNER, $state['status'] );
	}

	/**
	 * A matching owner means the gate would have answered true, so the caller is told to ask again
	 * rather than handed a reason that no longer applies.
	 */
	public function test_state_asks_for_a_re_evaluation_when_the_owner_matches_after_all() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, self::ANCHORED_WPCOM_ID );
		$this->act_as_administrator();

		$manager = $this->manager( $this->owner_id, false, $this->never() );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertSame( Manager::PO_STATE_RE_EVALUATE, $state['status'] );
		$this->assertTrue( $manager->has_protected_owner(), 'RE_EVALUATE must only be reachable when the gate agrees.' );
	}

	/**
	 * The flag reads the current user's own binding, so the anchored user is recognised.
	 */
	public function test_the_state_flags_the_current_user_as_the_protected_owner() {
		$this->anchor();
		Utils::set_wpcom_user_id( $this->owner_id, self::ANCHORED_WPCOM_ID );
		$this->act_as_administrator();

		$manager = $this->manager( false, false, $this->never() );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertSame( Manager::PO_STATE_NEEDS_OWNER_RECONNECT, $state['status'] );
		$this->assertTrue( $state['is_current_user_the_po'] );
	}

	/**
	 * Another connected administrator is not mistaken for the anchored identity.
	 */
	public function test_the_state_does_not_flag_a_bystander_as_the_protected_owner() {
		$this->anchor();
		$bystander = $this->candidate( 'bystander' );
		Utils::set_wpcom_user_id( $bystander, 9999 );
		wp_set_current_user( $bystander );

		$manager = $this->manager( $bystander, false, $this->never() );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertFalse( $state['is_current_user_the_po'] );
	}

	/**
	 * Without an anchor the flag has nothing to compare against and stays false.
	 */
	public function test_the_state_flag_is_false_when_there_is_no_anchor() {
		$this->act_as_administrator();

		$manager = $this->manager( $this->owner_id, array( 'ID' => 77 ) );
		$state   = $manager->resolve_protected_owner_state();

		$this->assertSame( Manager::PO_STATE_CAN_ESTABLISH, $state['status'] );
		$this->assertFalse( $state['is_current_user_the_po'] );
	}

	/**
	 * Re-pointing moves the cached local ID and leaves the confirmation alone: the match key is
	 * `wpcom_user_id`, and re-pointing a cache is not a new confirmation.
	 */
	public function test_repointing_the_anchor_preserves_when_it_was_confirmed() {
		$this->anchor();
		$before = Protected_Owner::get();
		$second = $this->candidate( 'owner_second_account' );

		Protected_Owner::repoint( $second );
		$after = Protected_Owner::get();

		$this->assertIsArray( $before );
		$this->assertIsArray( $after );
		$this->assertSame( $second, (int) $after['local_user_id'] );
		$this->assertSame( $before['confirmed_at'], $after['confirmed_at'] );
	}

	/**
	 * An anchor without the cached local ID re-points without a warning.
	 */
	public function test_repoint_tolerates_an_anchor_with_no_cached_local_id() {
		Jetpack_Options::update_option(
			Protected_Owner::OPTION,
			array(
				'wpcom_user_id' => self::ANCHORED_WPCOM_ID,
				'confirmed_at'  => '2026-01-01T00:00:00Z',
			)
		);

		$this->assertTrue( Protected_Owner::repoint( $this->owner_id ) );

		$anchor = Protected_Owner::get();
		$this->assertIsArray( $anchor );
		$this->assertSame( $this->owner_id, (int) $anchor['local_user_id'] );
	}

	// ── reconcile_protected_owner ────────────────────────────────────────

	/**
	 * Build a Manager whose WordPress.com lookup is stubbed.
	 *
	 * @param mixed $response What the reconcile should see back, or null for an error.
	 * @return \PHPUnit\Framework\MockObject\MockObject|Manager
	 */
	private function reconciling_manager( $response ) {
		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'query_protected_owner_record' ) )
			->getMock();
		$manager->method( 'query_protected_owner_record' )->willReturn( $response );

		return $manager;
	}

	/**
	 * An answer naming the connecting user as the owner of record.
	 *
	 * @param int $wpcom_user_id The identity WordPress.com holds, or 0 for a malformed answer.
	 * @return array
	 */
	private function owner_answer( $wpcom_user_id = self::ANCHORED_WPCOM_ID ) {
		return array(
			'has_owner'            => true,
			'matches'              => true,
			'is_caller'            => true,
			'caller_wpcom_user_id' => $wpcom_user_id,
		);
	}

	/**
	 * An answer for somebody who is not the owner of record.
	 *
	 * @param bool $matches Whether the anchored identity is still the owner.
	 * @return array
	 */
	private function bystander_answer( $matches ) {
		return array(
			'has_owner'            => true,
			'matches'              => $matches,
			'is_caller'            => false,
			'caller_wpcom_user_id' => self::BYSTANDER_WPCOM_ID,
		);
	}

	// ── cannot confirm ───────────────────────────────────────────────────

	/**
	 * An unreachable WordPress.com changes nothing: the anchor was confirmed once, and a request
	 * that never arrived is no evidence against it.
	 */
	public function test_an_unreachable_wpcom_leaves_the_anchor_alone() {
		$this->anchor();
		$this->act_as_administrator();

		$this->assertFalse( $this->reconciling_manager( null )->reconcile_protected_owner() );
		$this->assertTrue( Protected_Owner::is_locked() );
	}

	/**
	 * Nothing about the record moves, so the owner is not asked to confirm again over a blip.
	 */
	public function test_silence_keeps_the_record_intact() {
		$this->anchor();
		$this->act_as_administrator();
		$before = Protected_Owner::get();

		$this->reconciling_manager( null )->reconcile_protected_owner();

		$this->assertSame( $before, Protected_Owner::get() );
	}

	/**
	 * A reachable WordPress.com confirms the anchor an earlier silence left alone.
	 */
	public function test_a_confirming_answer_after_silence_keeps_the_lock() {
		$this->anchor();
		$this->act_as_administrator();
		$this->reconciling_manager( null )->reconcile_protected_owner();

		$this->assertTrue( $this->reconciling_manager( $this->owner_answer() )->reconcile_protected_owner() );
		$this->assertTrue( Protected_Owner::is_locked() );
	}

	/**
	 * WordPress.com naming a different owner replaces the anchor rather than re-pointing the old
	 * one, which would leave the site anchored to the account that no longer owns it.
	 */
	public function test_a_changed_owner_replaces_the_anchored_identity() {
		$this->anchor();
		$this->act_as_administrator();

		$this->reconciling_manager( $this->owner_answer( 9999 ) )->reconcile_protected_owner();

		$anchor = Protected_Owner::get();
		$this->assertIsArray( $anchor );
		$this->assertSame( 9999, (int) $anchor['wpcom_user_id'] );
	}

	/**
	 * A failed anchor write leaves no binding behind for a later connection to build on.
	 */
	public function test_a_failed_anchor_write_leaves_no_binding() {
		$this->act_as_administrator();
		Utils::delete_wpcom_user_id( $this->owner_id );

		$block = static function ( $value, $old_value ) {
			return $old_value;
		};
		add_filter( 'pre_update_option_jetpack_options', $block, 10, 2 );

		$result = $this->reconciling_manager( $this->owner_answer() )->reconcile_protected_owner();

		remove_filter( 'pre_update_option_jetpack_options', $block, 10 );

		$this->assertFalse( $result );
		$this->assertSame( 0, Utils::get_wpcom_user_id( $this->owner_id ) );
	}

	/**
	 * Connecting clears every user's binding, so the answer writes back the caller's own identity
	 * whether or not they own the site.
	 */
	public function test_a_bystander_connecting_still_gets_their_binding_back() {
		$this->anchor();
		$this->act_as_administrator();
		Utils::delete_wpcom_user_id( $this->owner_id );

		$this->reconciling_manager( $this->bystander_answer( true ) )->reconcile_protected_owner();

		$this->assertSame( self::BYSTANDER_WPCOM_ID, Utils::get_wpcom_user_id( $this->owner_id ) );
	}

	/**
	 * Nobody is connecting, so there is nothing to reconcile and nothing is asked.
	 */
	public function test_reconciling_without_a_current_user_asks_nothing() {
		$this->anchor();
		wp_set_current_user( 0 );

		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'query_protected_owner_record' ) )
			->getMock();
		$manager->expects( $this->never() )->method( 'query_protected_owner_record' );

		$this->assertFalse( $manager->reconcile_protected_owner() );
	}

	// ── no owner of record ───────────────────────────────────────────────

	/**
	 * WordPress.com having no record clears the anchor outright. Support clearing it at that end is
	 * how a wrongly anchored site recovers, so the site must not keep gating on its own copy.
	 */
	public function test_no_record_at_wpcom_clears_the_anchor() {
		$this->anchor();
		$this->act_as_administrator();

		$record = array(
			'has_owner'            => false,
			'matches'              => false,
			'is_caller'            => false,
			'caller_wpcom_user_id' => self::BYSTANDER_WPCOM_ID,
		);

		$this->assertFalse( $this->reconciling_manager( $record )->reconcile_protected_owner() );
		$this->assertNull( Protected_Owner::get() );
	}

	// ── the owner connects ───────────────────────────────────────────────

	/**
	 * A site with nothing anchored has nothing to reconcile and asks nothing, which is what keeps a
	 * site with no protected owner behaving exactly as it did before. Such a site reaches an owner
	 * through the claim, where confirming belongs.
	 */
	public function test_an_unanchored_site_asks_nothing() {
		$agency = $this->candidate( 'agency' );
		Jetpack_Options::update_option( 'master_user', $agency );
		$this->act_as_administrator();

		$manager = $this->getMockBuilder( Manager::class )
			->onlyMethods( array( 'query_protected_owner_record' ) )
			->getMock();
		$manager->expects( $this->never() )->method( 'query_protected_owner_record' );

		$this->assertFalse( $manager->reconcile_protected_owner() );
		$this->assertNull( Protected_Owner::get() );
		$this->assertSame( $agency, (int) Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * Connecting clears the binding, so the answer that confirmed the owner writes it back.
	 */
	public function test_the_owner_connecting_writes_their_binding_back() {
		$this->anchor();
		$this->act_as_administrator();
		Utils::delete_wpcom_user_id( $this->owner_id );

		$this->reconciling_manager( $this->owner_answer() )->reconcile_protected_owner();

		$this->assertSame( self::ANCHORED_WPCOM_ID, Utils::get_wpcom_user_id( $this->owner_id ) );
	}

	/**
	 * The anchored identity reconnecting takes the master slot back from whoever holds it.
	 */
	public function test_the_protected_owner_reconnecting_takes_back_the_master_slot() {
		$agency = $this->candidate( 'agency' );
		$this->anchor();
		Jetpack_Options::update_option( 'master_user', $agency );
		$this->act_as_administrator();

		$this->reconciling_manager( $this->owner_answer() )->reconcile_protected_owner();

		$this->assertSame( $this->owner_id, (int) Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * The cached local ID moves with the owner when they reconnect under a different account.
	 */
	public function test_the_owner_connecting_repoints_the_anchor() {
		$this->anchor();
		$this->act_as_administrator();

		$this->reconciling_manager( $this->owner_answer() )->reconcile_protected_owner();

		$anchor = Protected_Owner::get();
		$this->assertIsArray( $anchor );
		$this->assertSame( $this->owner_id, (int) $anchor['local_user_id'] );
	}

	/**
	 * Eligibility for the master slot is being an administrator here, which the owner of record
	 * need not be.
	 */
	public function test_a_non_administrator_owner_is_not_given_the_master_slot() {
		$subscriber = $this->actor( 'subscriber' );
		$this->anchor();
		Jetpack_Options::update_option( 'master_user', $this->owner_id );
		wp_set_current_user( $subscriber );

		$this->reconciling_manager( $this->owner_answer() )->reconcile_protected_owner();

		$this->assertSame( $this->owner_id, (int) Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * An owner without an identity is a malformed answer, and trusting it would lock the site to
	 * nobody at all.
	 */
	public function test_an_owner_answer_without_an_identity_changes_nothing() {
		$this->anchor();
		$this->act_as_administrator();

		$this->assertFalse( $this->reconciling_manager( $this->owner_answer( 0 ) )->reconcile_protected_owner() );
		$this->assertTrue( Protected_Owner::is_locked() );
	}

	// ── somebody else connects ───────────────────────────────────────────

	/**
	 * A secondary user connecting confirms the anchor just as the owner would. WordPress.com
	 * confirms the anchored identity rather than naming its owner, so the answer does not depend on
	 * who is asking — otherwise a contributor linking their account would unlock the site.
	 */
	public function test_a_secondary_user_connecting_does_not_disturb_the_anchor() {
		$agency = $this->candidate( 'agency' );
		$this->anchor();
		Jetpack_Options::update_option( 'master_user', $agency );
		$this->act_as_administrator();

		$this->assertTrue( $this->reconciling_manager( $this->bystander_answer( true ) )->reconcile_protected_owner() );
		$this->assertTrue( Protected_Owner::is_locked() );
		$this->assertSame( $agency, (int) Jetpack_Options::get_option( 'master_user' ) );
	}

	/**
	 * A record naming somebody else outranks the local anchor, which is dropped: WordPress.com
	 * answered, and the answer says this site is anchored to the wrong account.
	 */
	public function test_a_record_naming_another_account_clears_the_anchor() {
		$this->anchor();
		$this->act_as_administrator();

		$this->reconciling_manager( $this->bystander_answer( false ) )->reconcile_protected_owner();

		$this->assertNull( Protected_Owner::get() );
	}

	/**
	 * The reconcile goes out as a signed call to this site's resource, carrying the anchored
	 * identity so the answer confirms rather than discloses.
	 *
	 * Every other test here stubs the lookup, so a wrong route or payload key would reach
	 * production unnoticed.
	 */
	public function test_reconcile_asks_wpcom_over_rest() {
		$this->act_as_administrator();
		$this->connect_the_owner();
		$this->anchor();

		$sent = $this->answer_wpcom(
			array(
				'has_owner' => true,
				'matches'   => true,
			)
		);

		$this->assertTrue( ( new Manager() )->reconcile_protected_owner() );

		$this->assertSame( $this->protected_owner_url() . '/reconcile', $this->without_signature( $sent->url ) );
		$this->assertSame( 'POST', $sent->method );
		$this->assertSame( '{"anchored_wpcom_user_id":' . self::ANCHORED_WPCOM_ID . '}', $sent->body );
	}

	/**
	 * Every other test here calls the method directly, so a wrong hook name would leave the
	 * reconcile inert in production while they all still pass. Runs in a separate process because
	 * `configure()` registers many hooks and schedules cron as side effects.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_configure_hooks_the_reconcile_to_user_authorization() {
		remove_all_actions( 'jetpack_user_authorized' );

		Manager::configure();

		$hooked = false;

		// Matched by class, not by instance: `configure()` builds its own Manager internally.
		foreach ( $GLOBALS['wp_filter']['jetpack_user_authorized']->callbacks ?? array() as $registered ) {
			foreach ( $registered as $callback ) {
				$callback = $callback['function'];

				if ( is_array( $callback ) && $callback[0] instanceof Manager && 'reconcile_protected_owner' === $callback[1] ) {
					$hooked = true;
				}
			}
		}

		$this->assertTrue( $hooked, 'configure() should hook the reconcile to jetpack_user_authorized.' );

		remove_all_actions( 'jetpack_user_authorized' );
	}
}
