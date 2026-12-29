<?php
/**
 * Tests for WordPress's personal data requests.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Jetpack_Payments;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Exporting and erasing what flows know about someone.
 *
 * @covers \Automattic\Jetpack\Flow\Privacy
 */
#[CoversClass( Privacy::class )]
class Privacy_Test extends BaseTestCase {

	const ANN = 'ann_b@example.com';

	/**
	 * Start without runs or payments.
	 *
	 * @before
	 */
	#[Before]
	public function start_empty() {
		Run_Store::register();
		Privacy::init();
		foreach ( Run_Store::query( array( 'posts_per_page' => -1 ) ) as $run ) {
			wp_delete_post( $run['id'], true );
		}
		delete_option( Jetpack_Payments::OPTION );
	}

	/**
	 * Save a run.
	 *
	 * @param array  $payload What it carried.
	 * @param string $status  Its status.
	 * @param array  $data    More run data.
	 * @return int Run ID.
	 */
	private static function save_run( $payload, $status = Run_Store::SUCCEEDED, $data = array() ) {
		$id = (int) Run_Store::create(
			array(
				'id'    => 1,
				'owner' => 1,
				'name'  => 'Welcome',
				'steps' => array(
					array(
						'id'     => 'a',
						'type'   => 'email_user',
						'config' => array( 'email' => 'shop@example.com' ),
					),
				),
			),
			'user_registered',
			$payload,
			array( 1 )
		);
		Run_Store::save_data( $id, $data + array( 'payload' => $payload ) );
		Run_Store::move( $id, Run_Store::QUEUED, $status );
		return $id;
	}

	/**
	 * Answer a request the way WordPress does, page by page.
	 *
	 * @param string $kind  exporter or eraser.
	 * @param string $email Email address.
	 * @return array[] Responses.
	 */
	private function request( $kind, $email ) {
		$callback  = apply_filters( "wp_privacy_personal_data_{$kind}s", array() )['jetpack-flow']['callback'];
		$responses = array();
		do {
			$responses[] = $callback( $email, count( $responses ) + 1 );
			$this->assertLessThan( 10, count( $responses ), 'Never finishes.' );
		} while ( ! end( $responses )['done'] );
		return $responses;
	}

	/**
	 * Only the person's own runs count, wherever the address is and however it is written.
	 */
	public function test_finds_only_the_runs_about_someone() {
		$theirs = array(
			self::save_run( array( 'email' => self::ANN ) ),
			self::save_run( array( 'fields' => array( 'Contact' => 'Write to Ann_B@Example.com.' ) ) ),
			self::save_run( array(), Run_Store::FAILED, array( 'log' => array( array( 'message' => 'No contact ' . self::ANN ) ) ) ),
		);
		$others = array(
			self::save_run( array( 'email' => 'joann_b@example.com' ) ),
			self::save_run( array( 'email' => 'ann_b@example.com.au' ) ),
			self::save_run( array( 'email' => 'annxb@example.com' ) ),
		);

		$exported = array_merge( ...array_column( $this->request( 'exporter', self::ANN ), 'data' ) );
		$this->assertSame( array_map( static fn( $id ) => "jetpack-flow-run-$id", $theirs ), array_column( $exported, 'item_id' ) );

		$erased = $this->request( 'eraser', self::ANN );
		$this->assertTrue( $erased[0]['items_removed'] );
		$this->assertFalse( $erased[0]['items_retained'] );
		$this->assertSame( array( null, null, null ), array_map( 'get_post', $theirs ) );
		$this->assertCount( 3, array_filter( array_map( 'get_post', $others ) ) );

		// The site's own address is a setting of the flow, not something it learned about a person.
		$this->assertSame( array(), $this->request( 'exporter', 'shop@example.com' )[0]['data'] );
	}

	/**
	 * A login keeps the IP address with the ID of the user, without their email.
	 */
	public function test_finds_runs_that_only_have_the_user_id() {
		$user  = wp_insert_user(
			array(
				'user_login' => uniqid( 'ann' ),
				'user_email' => self::ANN,
				'user_pass'  => 'x',
			)
		);
		$run   = self::save_run(
			array(
				'user_id' => $user,
				'ip'      => '203.0.113.7',
			),
			Run_Store::FAILED
		);
		$other = self::save_run( array( 'user_id' => $user + 1 ), Run_Store::FAILED );

		$this->assertContains( '203.0.113.7', array_column( $this->request( 'exporter', self::ANN )[0]['data'][0]['data'], 'value' ) );
		$this->request( 'eraser', self::ANN );
		$this->assertNull( get_post( $run ) );
		$this->assertNotNull( get_post( $other ) );
		wp_delete_user( $user );
	}

	/**
	 * WordPress shows the values as HTML in the file it sends.
	 */
	public function test_export_shows_what_the_run_carried_as_text() {
		self::save_run(
			array(
				'email'   => self::ANN,
				'message' => '<a href="https://evil.example">Hi</a>',
				'fields'  => array( 'Phone' => '555' ),
			)
		);

		$item = $this->request( 'exporter', self::ANN )[0]['data'][0];
		$data = array_column( $item['data'], 'value', 'name' );
		$this->assertSame( self::ANN, $data['email'] );
		$this->assertSame( '&lt;a href=&quot;https://evil.example&quot;&gt;Hi&lt;/a&gt;', $data['message'] );
		$this->assertStringContainsString( '555', $data['fields'] );
		$this->assertNotContains( 'shop@example.com', $data );
	}

	/**
	 * A waiting run must not send anything after the erasure, and one that is going would save its data again.
	 *
	 * @dataProvider provide_pending_statuses
	 *
	 * @param string $status Status of the waiting run.
	 */
	#[DataProvider( 'provide_pending_statuses' )]
	public function test_erases_waiting_runs_and_reports_the_one_that_is_going( $status ) {
		$waiting = self::save_run( array( 'email' => self::ANN ), $status );
		$going   = self::save_run( array( 'email' => self::ANN ), Run_Store::RUNNING );

		$erased = $this->request( 'eraser', self::ANN )[0];

		$this->assertNull( get_post( $waiting ) );
		$this->assertNotNull( get_post( $going ) );
		$this->assertTrue( $erased['items_removed'] );
		$this->assertTrue( $erased['items_retained'] );
		$this->assertCount( 1, $erased['messages'] );
	}

	/**
	 * Statuses of runs that still have steps to run.
	 *
	 * @return array<string,string[]>
	 */
	public static function provide_pending_statuses() {
		return array(
			'queued'  => array( Run_Store::QUEUED ),
			'waiting' => array( Run_Store::WAITING ),
		);
	}

	/**
	 * Large requests are split, and both kinds must finish without skipping runs.
	 */
	public function test_handles_many_runs() {
		for ( $i = 0; $i < 230; $i++ ) {
			self::save_run( array( 'email' => $i % 2 ? self::ANN : 'jo' . self::ANN ) );
		}

		$exported = array_merge( ...array_column( $this->request( 'exporter', self::ANN ), 'data' ) );
		$this->assertCount( 115, array_unique( array_column( $exported, 'item_id' ) ) );

		$this->assertGreaterThan( 1, count( $this->request( 'eraser', self::ANN ) ) );
		$this->assertCount( 115, Run_Store::query( array( 'posts_per_page' => -1 ) ) );
	}

	/**
	 * The payment stays known, or the next check would take it for a new one.
	 */
	public function test_payments_lose_the_person_but_stay_known() {
		$payment = static fn( $id, $email ) => array(
			'payment_id' => $id,
			'name'       => 'Someone',
			'email'      => $email,
			'plan'       => 'Gold',
			'total_paid' => 5.0,
		);
		update_option(
			Jetpack_Payments::OPTION,
			array(
				'checked'  => 1,
				'payments' => array(
					7 => $payment( 7, 'Ann_B@example.com' ),
					8 => $payment( 8, 'bob@example.com' ),
				),
			)
		);

		$exported = $this->request( 'exporter', self::ANN )[0]['data'];
		$this->assertSame( array( 'jetpack-flow-payment-7' ), array_column( $exported, 'item_id' ) );

		$erased = $this->request( 'eraser', self::ANN )[0];
		$this->assertTrue( $erased['items_removed'] );
		$this->assertCount( 1, $erased['messages'] );
		$left = get_option( Jetpack_Payments::OPTION )['payments'];
		$this->assertSame( array( '', '', 5.0 ), array( $left[7]['name'], $left[7]['email'], $left[7]['total_paid'] ) );
		$this->assertSame( 'bob@example.com', $left[8]['email'] );
	}

	/**
	 * Without an address, everything would match.
	 */
	public function test_an_empty_address_matches_nothing() {
		$run = self::save_run( array( 'email' => '' ) );
		$this->assertSame( array(), $this->request( 'exporter', '' )[0]['data'] );
		$this->assertFalse( $this->request( 'eraser', '' )[0]['items_removed'] );
		$this->assertNotNull( get_post( $run ) );
	}
}
