<?php
/**
 * Tests for the routes WordPress.com uses on Atomic sites.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Connection\Rest_Authentication;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals_REST_Controller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Signed requests reach the engine; nothing else does.
 *
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals_REST_Controller
 */
#[CoversClass( Proposals_REST_Controller::class )]
class Proposals_REST_Controller_Test extends Proposals_TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['wp_rest_server'] = null;
		add_action( 'rest_api_init', array( Proposals_REST_Controller::class, 'register_routes' ) );
		rest_get_server();
		$this->sign_as( 'user' );
	}

	protected function tearDown(): void {
		$this->sign_as( null );
		remove_action( 'rest_api_init', array( Proposals_REST_Controller::class, 'register_routes' ) );
		$GLOBALS['wp_rest_server'] = null;
		parent::tearDown();
	}

	/**
	 * Set the connection's verdict on the request's signature, as a signed request would.
	 *
	 * @param string|null $type 'user', 'blog', or null for an unsigned request.
	 */
	private function sign_as( ?string $type ): void {
		$auth = Rest_Authentication::init();
		foreach ( array(
			'rest_authentication_status' => null === $type ? null : true,
			'rest_authentication_type'   => $type,
		) as $name => $value ) {
			$property = new ReflectionProperty( Rest_Authentication::class, $name );
			$property->setValue( $auth, $value );
		}
	}

	/**
	 * Dispatch a request with a JSON body, as WordPress.com sends it.
	 *
	 * @param string $method Method.
	 * @param string $path   Path under wpcom/v2/proposals.
	 * @param array  $body   Body.
	 */
	private function request( string $method, string $path = '', array $body = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/wpcom/v2/proposals' . $path );
		if ( 'GET' === $method ) {
			$request->set_query_params( $body );
		} elseif ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES ) );
		}
		return rest_do_request( $request );
	}

	/**
	 * @dataProvider unsigned_requests
	 *
	 * @param string|null $type Signature type.
	 */
	#[DataProvider( 'unsigned_requests' )]
	public function test_requests_not_signed_as_the_user_are_refused( ?string $type ): void {
		$this->sign_as( $type );
		$response = $this->request(
			'POST',
			'',
			array(
				'title' => 'Refresh pricing',
				'posts' => array(
					array(
						'post_id' => $this->create_post(),
						'title'   => 'New',
					),
				),
			)
		);

		$this->assertSame( 'rest_forbidden', $response->as_error()->get_error_code() );
		$this->assertSame( array(), Proposals::query( array( 'pending' ) ) );
	}

	/**
	 * A logged-in user without a signature, as with a cookie or an application password, and a blog token.
	 *
	 * @return array<string, array{?string}>
	 */
	public static function unsigned_requests(): array {
		return array(
			'unsigned'           => array( null ),
			'signed by the blog' => array( 'blog' ),
		);
	}

	public function test_a_proposal_is_created_revised_read_and_applied_through_the_routes(): void {
		$page_id = $this->create_post();

		$created = $this->request(
			'POST',
			'',
			array(
				'title' => 'Refresh pricing',
				'posts' => array(
					array(
						'post_id' => $page_id,
						'title'   => 'Plans',
					),
				),
			)
		);
		$this->assertSame( 201, $created->get_status() );
		$id = $created->get_data()['proposal_id'];

		$this->assertSame( 200, $this->request( 'POST', "/$id", array( 'title' => 'Refresh plans' ) )->get_status() );
		$read = $this->request( 'GET', "/$id" )->get_data();
		$this->assertSame( 'Refresh plans', $read['title'] );

		$applied = $this->request(
			'POST',
			"/$id/apply",
			array(
				'hash'   => $read['hash'],
				'client' => 'Claude Desktop',
				'agent'  => 'site-agent',
			)
		);

		$this->assertSame( 'applied', $applied->get_data()['status'] );
		$this->assertSame( 'Claude Desktop', $applied->get_data()['client'] );
		$this->assertSame( 'Plans', get_post( $page_id )->post_title );
	}

	public function test_a_proposal_is_rejected_listed_and_discarded_through_the_routes(): void {
		$page_id  = $this->create_post();
		$proposal = $this->create_proposal(
			array(
				array(
					'post_id' => $page_id,
					'title'   => 'Plans',
				),
			)
		);
		$this->create_proposal(
			array(
				array(
					'post_id' => $this->create_post(),
					'title'   => 'Elsewhere',
				),
			)
		);

		$rejected = $this->request(
			'POST',
			"/{$proposal['id']}/reject",
			array(
				'hash' => $proposal['hash'],
				'note' => 'Not yet',
			)
		);
		$this->assertSame( 'Not yet', $rejected->get_data()['review_note'] );

		$open   = array(
			'status'  => array( 'pending', 'stale', 'rejected' ),
			'post_id' => $page_id,
		);
		$listed = $this->request( 'GET', '', $open )->get_data()['proposals'];
		$this->assertSame( array( $proposal['id'] ), array_column( $listed, 'proposal_id' ) );

		$this->assertSame( 'discarded', $this->request( 'POST', "/{$proposal['id']}/discard" )->get_data()['status'] );
		$this->assertSame( array(), $this->request( 'GET', '', $open )->get_data()['proposals'] );
	}

	public function test_engine_errors_keep_their_code_and_data_with_a_client_error_status(): void {
		$page_id  = $this->create_post();
		$proposal = $this->create_proposal(
			array(
				array(
					'post_id' => $page_id,
					'title'   => 'Plans',
				),
			)
		);
		wp_update_post(
			array(
				'ID'         => $page_id,
				'post_title' => 'Edited live',
			)
		);

		$stale = $this->request( 'POST', "/{$proposal['id']}/apply", array( 'hash' => $proposal['hash'] ) );

		$this->assertSame( 400, $stale->get_status() );
		$this->assertSame( 'proposal_stale', $stale->as_error()->get_error_code() );
		$this->assertSame(
			array(
				array(
					'item'    => 'i1',
					'post_id' => $page_id,
					'reason'  => 'The post was edited.',
				),
			),
			$stale->as_error()->get_error_data()['conflicts']
		);
	}

	/**
	 * @dataProvider hidden_proposals
	 *
	 * @param bool $exists Whether the proposal exists, for a user who cannot manage or review it.
	 */
	#[DataProvider( 'hidden_proposals' )]
	public function test_a_proposal_the_user_cannot_see_is_not_found( bool $exists ): void {
		$proposal = $this->create_proposal(
			array(
				array(
					'post_id' => $this->create_post(),
					'title'   => 'Plans',
				),
			)
		);
		$id       = $exists ? $proposal['id'] : $proposal['id'] + 1000;
		wp_set_current_user( $this->user( 'author' ) );

		$response = $this->request( 'GET', "/$id" );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'proposal_not_found', $response->as_error()->get_error_code() );
	}

	/**
	 * An author did not write the proposal and cannot edit the page it changes.
	 *
	 * @return array<string, array{bool}>
	 */
	public static function hidden_proposals(): array {
		return array(
			'an unknown ID'            => array( false ),
			'another user\'s proposal' => array( true ),
		);
	}

	public function test_every_route_takes_only_methods_jetpack_signs(): void {
		$methods = array();
		foreach ( rest_get_server()->get_routes( 'wpcom/v2' ) as $route => $handlers ) {
			if ( str_starts_with( $route, '/wpcom/v2/proposals' ) ) {
				$methods[ $route ] = array_merge( ...array_map( fn( $handler ) => array_keys( $handler['methods'] ), $handlers ) );
			}
		}

		$this->assertSame(
			array(
				'/wpcom/v2/proposals'                      => array( 'GET', 'POST' ),
				'/wpcom/v2/proposals/(?P<id>\\d+)'         => array( 'GET', 'POST' ),
				'/wpcom/v2/proposals/(?P<id>\\d+)/discard' => array( 'POST' ),
				'/wpcom/v2/proposals/(?P<id>\\d+)/apply'   => array( 'POST' ),
				'/wpcom/v2/proposals/(?P<id>\\d+)/reject'  => array( 'POST' ),
			),
			$methods
		);
	}
}
