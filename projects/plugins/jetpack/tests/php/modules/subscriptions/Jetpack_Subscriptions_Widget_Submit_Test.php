<?php
/**
 * Tests for Jetpack_Subscriptions::widget_submit().
 *
 * @package automattic/jetpack
 */

use Automattic\RedefineExit\ExitException;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../../../modules/subscriptions.php';

/**
 * @covers Jetpack_Subscriptions::widget_submit
 */
#[CoversMethod( Jetpack_Subscriptions::class, 'widget_submit' )]
class Jetpack_Subscriptions_Widget_Submit_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Arguments of each stubbed self::subscribe() call.
	 *
	 * @var array
	 */
	private $calls = array();

	/**
	 * Response the stubbed self::subscribe() returns.
	 *
	 * @var array
	 */
	private $subscribe_response;

	/**
	 * Patchwork handle for the stubbed self::subscribe().
	 *
	 * @var \Patchwork\CallRerouting\Handle|null
	 */
	private $subscribe_override;

	public function set_up() {
		parent::set_up();

		$this->calls              = array();
		$this->subscribe_response = array( true );

		// Patchwork rebinds $this inside the stub, so share state by reference.
		$calls    = &$this->calls;
		$response = &$this->subscribe_response;

		$this->subscribe_override = \Patchwork\redefine(
			'Jetpack_Subscriptions::subscribe',
			function ( $email, $post_ids = 0, $async = true, $extra_data = array() ) use ( &$calls, &$response ) {
				$calls[] = array(
					'email'  => $email,
					'source' => $extra_data['source'] ?? null,
				);
				return $response;
			}
		);

		add_filter( 'wp_redirect', '__return_false' );
	}

	public function tear_down() {
		\Patchwork\restore( $this->subscribe_override );
		$_REQUEST = array();
		unset( $_SERVER['REQUEST_METHOD'] );
		parent::tear_down();
	}

	/**
	 * Runs widget_submit() as a request with the given fields.
	 *
	 * @param array  $fields Request fields.
	 * @param string $method HTTP method.
	 * @return mixed The return value, or 'exit' when the handler redirected and exited.
	 */
	private function submit( array $fields, $method = 'POST' ) {
		$_SERVER['REQUEST_METHOD'] = $method;
		$_REQUEST                  = array_merge(
			array(
				'jetpack_subscriptions_widget' => '1',
				'_wpnonce'                     => wp_create_nonce( 'blogsub_subscribe_' . Jetpack_Options::get_option( 'id' ) ),
			),
			$fields
		);

		try {
			return ( new Jetpack_Subscriptions() )->widget_submit();
		} catch ( ExitException $e ) {
			return 'exit';
		}
	}

	/**
	 * @return array
	 */
	public static function provide_sources() {
		return array(
			'prompt'  => array( 'jetpack-comments-modal', 'jetpack-comments-modal' ),
			'unknown' => array( 'something-else', 'widget' ),
			'none'    => array( null, 'widget' ),
		);
	}

	/**
	 * @dataProvider provide_sources
	 * @param string|null $sub_type Posted sub-type.
	 * @param string      $expected Expected source.
	 */
	#[DataProvider( 'provide_sources' )]
	public function test_source( $sub_type, $expected ) {
		$fields = array( 'email' => 'reader@example.com' );
		if ( null !== $sub_type ) {
			$fields['sub-type'] = $sub_type;
		}

		$this->submit( $fields );

		$this->assertCount( 1, $this->calls );
		$this->assertSame( $expected, $this->calls[0]['source'] );
	}

	public function test_posted_address_wins_over_logged_in_user() {
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'account@example.com' ) ) );

		$this->submit(
			array(
				'sub-type' => 'jetpack-comments-modal',
				'email'    => 'typed@example.com',
			)
		);

		$this->assertSame( 'typed@example.com', $this->calls[0]['email'] );
	}

	public function test_prompt_uses_account_address_when_logged_in() {
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'account@example.com' ) ) );

		$this->submit( array( 'sub-type' => 'jetpack-comments-modal' ) );

		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'account@example.com', $this->calls[0]['email'] );
	}

	public function test_prompt_uses_filter_address_when_logged_out() {
		add_filter(
			'jetpack_subscriptions_comments_modal_email',
			function () {
				return 'passport@example.com';
			}
		);

		$this->submit( array( 'sub-type' => 'jetpack-comments-modal' ) );

		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'passport@example.com', $this->calls[0]['email'] );
	}

	/**
	 * @return array
	 */
	public static function provide_fetch_headers() {
		return array(
			'same-site fetch'      => array( array( 'HTTP_SEC_FETCH_SITE' => 'same-site' ), 0 ),
			'cross-site fetch'     => array( array( 'HTTP_SEC_FETCH_SITE' => 'cross-site' ), 0 ),
			'sibling origin'       => array( array( 'HTTP_ORIGIN' => 'https://other.example.org' ), 0 ),
			'same-origin fetch'    => array( array( 'HTTP_SEC_FETCH_SITE' => 'same-origin' ), 1 ),
			'own origin'           => array( array( 'HTTP_ORIGIN' => home_url() ), 1 ),
			'no fetch information' => array( array(), 1 ),
		);
	}

	/**
	 * @dataProvider provide_fetch_headers
	 * @param array $headers Request headers, as $_SERVER keys.
	 * @param int   $expected_calls Expected subscribe calls.
	 */
	#[DataProvider( 'provide_fetch_headers' )]
	public function test_prompt_without_address_checks_request_origin( $headers, $expected_calls ) {
		add_filter(
			'jetpack_subscriptions_comments_modal_email',
			function () {
				return 'passport@example.com';
			}
		);

		foreach ( $headers as $key => $value ) {
			$_SERVER[ $key ] = $value;
		}

		try {
			$this->submit( array( 'sub-type' => 'jetpack-comments-modal' ) );
		} finally {
			unset( $_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_ORIGIN'] );
		}

		$this->assertCount( $expected_calls, $this->calls );
	}

	public function test_prompt_without_address_is_refused_on_get() {
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'account@example.com' ) ) );

		$result = $this->submit( array( 'sub-type' => 'jetpack-comments-modal' ), 'GET' );

		$this->assertFalse( $result );
		$this->assertCount( 0, $this->calls );
	}

	public function test_widget_source_without_address_is_refused() {
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'account@example.com' ) ) );

		$result = $this->submit( array( 'sub-type' => 'widget' ) );

		$this->assertFalse( $result );
		$this->assertCount( 0, $this->calls );
	}

	/**
	 * @return array
	 */
	public static function provide_results() {
		return array(
			'success' => array( array( true ), 1 ),
			'pending' => array( array( new WP_Error( 'pending' ) ), 1 ),
			'already' => array( array( new WP_Error( 'active' ) ), 1 ),
			'error'   => array( array( new WP_Error( 'unknown' ) ), 0 ),
		);
	}

	/**
	 * @dataProvider provide_results
	 * @param array $response       Response the stubbed subscribe() returns.
	 * @param int   $expected_count Expected action count.
	 */
	#[DataProvider( 'provide_results' )]
	public function test_subscribed_action( $response, $expected_count ) {
		$this->subscribe_response = $response;

		$this->submit( array( 'email' => 'reader@example.com' ) );

		$this->assertSame( $expected_count, did_action( 'jetpack_comments_reader_subscribed' ) );
	}
}
