<?php

namespace Automattic\Jetpack;

use Automattic\Jetpack\JITMS\Post_Connection_JITM;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class Post_Connection_JITM_Test extends TestCase {
	use MockeryPHPUnitIntegration;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Test that a logged-out caller gets no messages and nothing is fetched for them.
	 */
	public function test_get_messages_bails_for_logged_out_user() {
		$user = \Mockery::mock( 'WP_User' );
		$user->shouldReceive( 'exists' )->andReturn( false );
		Functions\when( 'wp_get_current_user' )->justReturn( $user );
		Functions\expect( 'get_transient' )->never();

		$jitm = new Post_Connection_JITM();

		$this->assertSame( array(), $jitm->get_messages( 'wp:edit-post:admin_notices', array(), false ) );
	}
}
