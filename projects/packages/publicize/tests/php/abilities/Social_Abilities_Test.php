<?php
/**
 * Tests for the Social_Abilities registrar.
 *
 * @package automattic/jetpack-publicize
 */

namespace Automattic\Jetpack\Publicize\Abilities;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_Error;
use WP_REST_Request;

/**
 * @covers \Automattic\Jetpack\Publicize\Abilities\Social_Abilities
 */
#[CoversClass( Social_Abilities::class )]
class Social_Abilities_Test extends BaseTestCase {

	/** @var WP_REST_Request[] */
	private $requests = array();

	public function tearDown(): void {
		wp_set_current_user( 0 );
		remove_all_filters( 'rest_pre_dispatch' );
		remove_all_actions( 'rest_api_init' );
		parent::tearDown();
	}

	/**
	 * Answer every REST call with $data (or a WP_Error) and record the request.
	 *
	 * @param mixed $data Response data, a WP_Error, or a Closure taking the request and returning either.
	 */
	private function fake_rest( $data ): void {
		$this->requests = array();
		add_filter(
			'rest_pre_dispatch',
			function ( $result, $server, $request ) use ( $data ) {
				$this->requests[] = $request;
				$answer           = $data instanceof \Closure ? $data( $request ) : $data;
				return is_wp_error( $answer ) ? $answer : rest_ensure_response( $answer );
			},
			10,
			3
		);
	}

	/**
	 * Answer the connection list with one working account and the share POST with $share.
	 *
	 * @param mixed $share Response data or WP_Error for the share request.
	 */
	private function fake_share_rest( $share ): void {
		$this->fake_rest(
			function ( $request ) use ( $share ) {
				return 'GET' === $request->get_method()
					? array(
						array(
							'connection_id' => '11',
							'status'        => 'ok',
						),
					)
					: $share;
			}
		);
	}

	private function make_post( string $status = 'publish' ): int {
		return (int) wp_insert_post(
			array(
				'post_title'  => 'A post',
				'post_status' => $status,
			)
		);
	}

	private function login( string $role ): int {
		$id = wp_insert_user(
			array(
				'user_login' => 'social_' . $role . wp_generate_password( 6, false ),
				'user_pass'  => 'pw',
				'role'       => $role,
			)
		);
		wp_set_current_user( $id );
		return $id;
	}

	public function test_register_abilities_registers_every_slug_in_the_social_category(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'Abilities API not available.' );
		}
		// The package's own plugins_loaded wiring already hooked these while the test environment loaded.
		remove_action( 'wp_abilities_api_categories_init', array( Social_Abilities::class, 'register_category' ) );
		remove_action( 'wp_abilities_api_init', array( Social_Abilities::class, 'register_abilities' ) );
		add_filter( 'jetpack_social_abilities_should_load', '__return_true' );
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		$wp_current_filter[] = 'wp_abilities_api_categories_init';
		wp_register_ability_category( Social_Abilities::get_category_slug(), Social_Abilities::get_category_definition() );
		array_pop( $wp_current_filter );
		Social_Abilities::register_abilities();
		array_pop( $wp_current_filter );

		foreach ( array_keys( Social_Abilities::get_abilities() ) as $slug ) {
			$ability = wp_get_ability( $slug );
			$this->assertNotNull( $ability, $slug );
			$this->assertSame( 'jetpack-social', $ability->get_category(), $slug );
			wp_unregister_ability( $slug );
		}
		wp_unregister_ability_category( 'jetpack-social' );
		remove_all_filters( 'jetpack_social_abilities_should_load' );
	}

	public function test_annotations_mark_reads_readonly_and_share_and_delete_destructive(): void {
		$abilities = Social_Abilities::get_abilities();

		foreach ( array( 'jetpack-social/get-connections', 'jetpack-social/get-share-history', 'jetpack-social/get-scheduled-shares' ) as $slug ) {
			$this->assertTrue( $abilities[ $slug ]['meta']['annotations']['readonly'], $slug );
			$this->assertFalse( $abilities[ $slug ]['meta']['annotations']['destructive'], $slug );
		}
		foreach ( array( 'jetpack-social/share-post', 'jetpack-social/delete-connection' ) as $slug ) {
			$this->assertFalse( $abilities[ $slug ]['meta']['annotations']['readonly'], $slug );
			$this->assertTrue( $abilities[ $slug ]['meta']['annotations']['destructive'], $slug );
		}
		$this->assertFalse( $abilities['jetpack-social/share-post']['meta']['annotations']['idempotent'] );
		$this->assertTrue( $abilities['jetpack-social/share-post']['meta']['annotations']['openWorldHint'] );
	}

	public function test_every_ability_opts_into_mcp_as_public_tool(): void {
		foreach ( Social_Abilities::get_abilities() as $slug => $spec ) {
			$this->assertArrayHasKey( 'public', $spec['meta'], "{$slug} must declare meta.public." );
			$this->assertTrue( $spec['meta']['public'], "{$slug} must be marked public." );
			$this->assertTrue( $spec['meta']['show_in_rest'], "{$slug} must be exposed through the Abilities REST API." );
			$this->assertArrayHasKey( 'mcp', $spec['meta'], "{$slug} must publish meta.mcp." );
			$this->assertTrue( $spec['meta']['mcp']['public'], "{$slug} must opt into MCP." );
			$this->assertSame( 'tool', $spec['meta']['mcp']['type'], "{$slug} must be exposed as an MCP tool." );
		}
	}

	public function test_descriptions_avoid_words_the_mcp_compliance_check_rejects(): void {
		foreach ( Social_Abilities::get_abilities() as $slug => $spec ) {
			$this->assertDoesNotMatchRegularExpression( '/\b(never|always|do not|wait for)\b/i', $spec['description'], $slug );
		}
	}

	public function test_permissions_follow_the_publicize_capability(): void {
		$this->assertFalse( Social_Abilities::can_view_connections(), 'Logged out.' );

		$this->login( 'subscriber' );
		$this->assertFalse( Social_Abilities::can_view_connections() );

		$this->login( 'author' );
		$this->assertTrue( Social_Abilities::can_view_connections() );
	}

	public function test_share_post_for_a_missing_post_is_a_404_and_for_someone_elses_post_a_403(): void {
		$this->login( 'author' );
		$theirs = wp_insert_post(
			array(
				'post_title'  => 'Theirs',
				'post_status' => 'publish',
				'post_author' => 1,
			)
		);
		$this->fake_share_rest( array() );

		$missing   = Social_Abilities::share_post(
			array(
				'post_id' => 999999,
				'message' => 'Hi',
			)
		);
		$forbidden = Social_Abilities::share_post(
			array(
				'post_id' => $theirs,
				'message' => 'Hi',
			)
		);

		$this->assertSame( 'jetpack_social_post_not_found', $missing->get_error_code() );
		$this->assertSame( array( 'status' => 404 ), $missing->get_error_data() );
		$this->assertSame( 'jetpack_social_cannot_share_post', $forbidden->get_error_code() );
		$this->assertSame( array( 'status' => 403 ), $forbidden->get_error_data() );
		$this->assertCount( 0, $this->requests );
	}

	public function test_share_post_permission_is_the_general_capability_so_a_missing_post_reaches_execute(): void {
		$this->login( 'subscriber' );
		$this->assertFalse( call_user_func( Social_Abilities::get_abilities()['jetpack-social/share-post']['permission_callback'], array( 'post_id' => 999999 ) ) );

		$this->login( 'author' );
		$this->assertTrue( call_user_func( Social_Abilities::get_abilities()['jetpack-social/share-post']['permission_callback'], array( 'post_id' => 999999 ) ) );
	}

	public function test_get_connections_filters_by_service_and_trims_fields(): void {
		$this->fake_rest(
			array(
				array(
					'connection_id' => '11',
					'service_name'  => 'facebook',
					'display_name'  => 'Page',
					'shared'        => true,
					'status'        => 'ok',
					'wpcom_user_id' => 5,
					'id'            => '11',
				),
				array(
					'connection_id' => '12',
					'service_name'  => 'linkedin',
					'status'        => null,
				),
			)
		);

		$result = Social_Abilities::get_connections( array( 'service_name' => 'facebook' ) );

		$this->assertSame( 1, $result['total'] );
		$this->assertSame( 11, $result['connections'][0]['connection_id'] );
		$this->assertSame( 'ok', $result['connections'][0]['status'] );
		$this->assertArrayNotHasKey( 'wpcom_user_id', $result['connections'][0] );
		$this->assertSame( 'GET', $this->requests[0]->get_method() );
		$this->assertSame( '/wpcom/v2/publicize/connections', $this->requests[0]->get_route() );
	}

	public function test_get_connections_returns_empty_list_when_nothing_is_connected(): void {
		$this->fake_rest( array() );
		$this->assertSame(
			array(
				'total'       => 0,
				'connections' => array(),
			),
			Social_Abilities::get_connections()
		);
	}

	public function test_share_post_sends_message_and_skips_to_the_route(): void {
		$this->login( 'administrator' );
		$post_id = $this->make_post();
		$this->fake_share_rest(
			array(
				'results' => array( array( 'connection_id' => 11 ) ),
				'errors'  => array(),
			)
		);

		$result = Social_Abilities::share_post(
			array(
				'post_id'             => $post_id,
				'message'             => '  Hello  ',
				'skipped_connections' => array( 12, 13 ),
			)
		);

		$this->assertSame(
			array(
				'post_id'     => $post_id,
				'queued'      => true,
				'connections' => 1,
			),
			$result
		);
		$this->assertTrue( $this->requests[0]->get_param( 'test_connections' ), 'Untested connections all have a null status.' );
		$request = $this->requests[1];
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( '/wpcom/v2/publicize/share-post/' . $post_id, $request->get_route() );
		$this->assertSame( 'application/json', $request->get_header( 'content_type' ) );
		$this->assertSame(
			array(
				'message'             => 'Hello',
				'async'               => true,
				'skipped_connections' => array( 12, 13 ),
			),
			json_decode( $request->get_body(), true ),
			'The Jetpack-site proxy forwards only the raw body.'
		);
		$this->assertSame(
			array(
				'message'             => 'Hello',
				'async'               => true,
				'skipped_connections' => array( 12, 13 ),
			),
			$request->get_json_params()
		);
	}

	public function test_share_post_fails_when_the_route_reports_only_errors(): void {
		$this->login( 'administrator' );
		$post_id = $this->make_post();
		$this->fake_share_rest(
			array(
				'results' => array(),
				'errors'  => array( array( 'connection_id' => 11 ) ),
			)
		);

		$result = Social_Abilities::share_post(
			array(
				'post_id' => $post_id,
				'message' => 'Hi',
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jetpack_social_share_failed', $result->get_error_code() );
	}

	public function test_share_post_without_a_message_sends_an_empty_one_like_the_social_ui(): void {
		$this->login( 'administrator' );
		$post_id = $this->make_post();
		$this->fake_share_rest( array() );

		foreach ( array( array(), array( 'message' => '   ' ) ) as $extra ) {
			$seen   = count( $this->requests );
			$result = Social_Abilities::share_post( array( 'post_id' => $post_id ) + $extra );

			$this->assertSame( true, $result['queued'] );
			$body = (array) json_decode( $this->requests[ $seen + 1 ]->get_body(), true );
			$this->assertSame( '', $body['message'], 'The route needs the key present; an empty string is accepted.' );
		}
	}

	/**
	 * Inputs the schema accepts, and the skip list each one must send.
	 *
	 * @return array<string, array{0: array, 1: int[]}>
	 */
	public static function provide_skip_lists(): array {
		return array(
			'omitted'         => array( array(), array() ),
			'empty list'      => array( array( 'skipped_connections' => array() ), array() ),
			'empty string'    => array( array( 'skipped_connections' => '' ), array() ),
			'list'            => array( array( 'skipped_connections' => array( 12, 13 ) ), array( 12, 13 ) ),
			'list of strings' => array( array( 'skipped_connections' => array( '12' ) ), array( 12 ) ),
			'repeated id'     => array( array( 'skipped_connections' => array( 12, 12, 13 ) ), array( 12, 13 ) ),
			'list with gaps'  => array( array( 'skipped_connections' => array( 1 => 12 ) ), array( 12 ) ),
			'integer'         => array( array( 'skipped_connections' => 12 ), array( 12 ) ),
			'string'          => array( array( 'skipped_connections' => '12' ), array( 12 ) ),
			'comma list'      => array( array( 'skipped_connections' => '12,13' ), array( 12, 13 ) ),
			'spaced list'     => array( array( 'skipped_connections' => ' 12 , 13 ' ), array( 12, 13 ) ),
		);
	}

	/**
	 * @dataProvider provide_skip_lists
	 *
	 * @param array $extra    Extra ability input.
	 * @param int[] $expected Skip list the route must receive.
	 */
	#[DataProvider( 'provide_skip_lists' )]
	public function test_share_post_always_sends_the_skip_list( array $extra, array $expected ): void {
		$this->login( 'administrator' );
		$input  = array( 'post_id' => $this->make_post() ) + $extra;
		$schema = Social_Abilities::get_abilities()['jetpack-social/share-post']['input_schema'];
		$this->assertTrue( rest_validate_value_from_schema( $input, $schema ) );
		$this->fake_share_rest( array() );

		Social_Abilities::share_post( $input );

		$body = (array) json_decode( $this->requests[1]->get_body(), true );
		$this->assertArrayHasKey( 'skipped_connections', $body, 'WordPress.com drops the queued share when the list is missing.' );
		$this->assertSame( $expected, $body['skipped_connections'] );
	}

	/**
	 * IDs below the schema minimum; absint() would turn -1 into connection 1.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_invalid_skip_lists(): array {
		return array(
			'zero'     => array( '0' ),
			'negative' => array( '-1' ),
		);
	}

	/**
	 * @dataProvider provide_invalid_skip_lists
	 *
	 * @param string $skipped Skip list the schema must reject.
	 */
	#[DataProvider( 'provide_invalid_skip_lists' )]
	public function test_share_post_input_schema_rejects_invalid_skip_lists( string $skipped ): void {
		$schema = Social_Abilities::get_abilities()['jetpack-social/share-post']['input_schema'];

		$this->assertInstanceOf(
			WP_Error::class,
			rest_validate_value_from_schema(
				array(
					'post_id'             => 1,
					'skipped_connections' => $skipped,
				),
				$schema
			)
		);
	}

	public function test_share_post_does_not_share_to_the_only_account_when_a_string_skips_it(): void {
		$this->login( 'administrator' );
		$post_id = $this->make_post();
		$this->fake_share_rest( array() );

		$result = Social_Abilities::share_post(
			array(
				'post_id'             => $post_id,
				'skipped_connections' => '11',
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jetpack_social_no_connections', $result->get_error_code() );
		$this->assertCount( 1, $this->requests, 'Only the connection list is requested.' );
	}

	public function test_share_post_input_schema_only_requires_the_post(): void {
		$schema = Social_Abilities::get_abilities()['jetpack-social/share-post']['input_schema'];

		$this->assertSame( array( 'post_id' ), $schema['required'] );
		$this->assertArrayNotHasKey( 'minLength', $schema['properties']['message'] );
	}

	public function test_route_errors_come_back_as_prefixed_wp_errors(): void {
		$this->login( 'administrator' );
		$post_id = $this->make_post();
		$this->fake_share_rest( new WP_Error( 'not_published', 'Only published posts can be shared.', array( 'status' => 400 ) ) );

		$result = Social_Abilities::share_post(
			array(
				'post_id' => $post_id,
				'message' => 'Hi',
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jetpack_social_not_published', $result->get_error_code() );
		$this->assertSame( 'Only published posts can be shared.', $result->get_error_message() );
		$this->assertSame( array( 'status' => 400 ), $result->get_error_data() );
	}

	public function test_share_post_with_no_reachable_connection_is_an_error_not_a_queued_share(): void {
		$this->login( 'administrator' );
		$post_id     = $this->make_post();
		$connections = array(
			array(
				'connection_id' => '11',
				'status'        => 'ok',
			),
			array(
				'connection_id' => '12',
				'status'        => 'broken',
			),
		);
		$this->fake_rest(
			function ( $request ) use ( $connections ) {
				return 'GET' === $request->get_method() ? $connections : array( 'results' => array() );
			}
		);

		foreach ( array( array(), array( 11 ) ) as $skipped ) {
			$result = Social_Abilities::share_post(
				array(
					'post_id'             => $post_id,
					'message'             => 'Hi',
					'skipped_connections' => $skipped,
				)
			);

			if ( array() === $skipped ) {
				$this->assertSame( 1, $result['connections'], 'One working connection, one broken.' );
			} else {
				$this->assertInstanceOf( WP_Error::class, $result );
				$this->assertSame( 'jetpack_social_no_connections', $result->get_error_code() );
				$this->assertSame( array( 'status' => 400 ), $result->get_error_data() );
			}
		}

		$posts = array_filter(
			$this->requests,
			function ( $request ) {
				return 'POST' === $request->get_method();
			}
		);
		$this->assertCount( 1, $posts, 'Nothing is posted when no connection can receive the share.' );
	}

	public function test_share_post_on_a_draft_says_not_published_before_looking_at_connections(): void {
		$this->login( 'administrator' );
		$post_id = $this->make_post( 'draft' );
		$this->fake_share_rest( array() );

		$result = Social_Abilities::share_post(
			array(
				'post_id' => $post_id,
				'message' => 'Hi',
			)
		);

		$this->assertSame( 'jetpack_social_not_published', $result->get_error_code() );
		$this->assertSame( array( 'status' => 400 ), $result->get_error_data() );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Posts that Publicize never auto-shares.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function provide_unshareable_posts(): array {
		return array(
			'password-protected post' => array( array( 'post_password' => 'secret' ), 'jetpack_social_password_protected' ),
			'page'                    => array( array( 'post_type' => 'page' ), 'jetpack_social_post_type_not_shareable' ),
		);
	}

	/**
	 * @dataProvider provide_unshareable_posts
	 *
	 * @param array  $postarr Extra post fields.
	 * @param string $code    Expected error code.
	 */
	#[DataProvider( 'provide_unshareable_posts' )]
	public function test_share_post_refuses_posts_publicize_does_not_share( array $postarr, string $code ): void {
		$this->login( 'administrator' );
		$post_id = (int) wp_insert_post(
			array(
				'post_title'  => 'A post',
				'post_status' => 'publish',
			) + $postarr
		);
		$this->fake_share_rest( array() );

		$result = Social_Abilities::share_post( array( 'post_id' => $post_id ) );

		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( array( 'status' => 400 ), $result->get_error_data() );
		$this->assertCount( 0, $this->requests );
	}

	public function test_delete_unknown_connection_is_a_404_not_a_generic_failure(): void {
		$this->fake_rest(
			function ( $request ) {
				return 'DELETE' === $request->get_method()
					? new WP_Error( 'jp_connection_deletion_failed', 'Something went wrong while deleting the connection.' )
					: array( array( 'connection_id' => '12' ) );
			}
		);

		$result = Social_Abilities::delete_connection( array( 'connection_id' => 11 ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jetpack_social_connection_not_found', $result->get_error_code() );
		$this->assertSame( array( 'status' => 404 ), $result->get_error_data() );
	}

	public function test_delete_failure_for_a_listed_connection_keeps_the_route_error(): void {
		$this->fake_rest(
			function ( $request ) {
				return 'DELETE' === $request->get_method()
					? new WP_Error( 'jp_connection_deletion_failed', 'Something went wrong while deleting the connection.' )
					: array( array( 'connection_id' => '11' ) );
			}
		);

		$result = Social_Abilities::delete_connection( array( 'connection_id' => 11 ) );

		$this->assertSame( 'jetpack_social_jp_connection_deletion_failed', $result->get_error_code() );
	}

	public function test_abilities_are_not_registered_while_the_publicize_module_is_off(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'Abilities API not available.' );
		}
		add_filter( 'jetpack_social_abilities_should_load', '__return_false' );
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		$wp_current_filter[] = 'wp_abilities_api_categories_init';
		wp_register_ability_category( Social_Abilities::get_category_slug(), Social_Abilities::get_category_definition() );
		array_pop( $wp_current_filter );
		Social_Abilities::register_abilities();
		array_pop( $wp_current_filter );

		$registered = array_filter(
			array_keys( Social_Abilities::get_abilities() ),
			'wp_has_ability'
		);
		wp_unregister_ability_category( 'jetpack-social' );
		remove_all_filters( 'jetpack_social_abilities_should_load' );

		$this->assertSame( array(), array_values( $registered ) );
	}

	public function test_delete_connection_calls_delete_route(): void {
		$this->fake_rest( array( 'deleted' => true ) );

		$result = Social_Abilities::delete_connection( array( 'connection_id' => 11 ) );

		$this->assertSame(
			array(
				'deleted'       => true,
				'connection_id' => 11,
			),
			$result
		);
		$this->assertSame( 'DELETE', $this->requests[0]->get_method() );
		$this->assertSame( '/wpcom/v2/publicize/connections/11', $this->requests[0]->get_route() );
	}

	public function test_delete_connection_surfaces_route_denial(): void {
		$this->fake_rest( new WP_Error( 'rest_forbidden', 'Nope.', array( 'status' => 403 ) ) );

		$result = Social_Abilities::delete_connection( array( 'connection_id' => 11 ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jetpack_social_rest_forbidden', $result->get_error_code() );
	}

	public function test_get_share_history_asks_the_route_for_the_post_and_trims_fields(): void {
		$this->fake_rest(
			array(
				'done'   => true,
				'shares' => array(
					array(
						'status'          => 'success',
						'message'         => 'https://example.social/p/1',
						'timestamp'       => 1764547200,
						'service'         => 'mastodon',
						'connection_id'   => '11',
						'external_id'     => 'abc',
						'external_name'   => '@me',
						'profile_picture' => 'https://example.social/me.png',
						'profile_link'    => 'https://example.social/@me',
						'wpcom_user_id'   => 5,
					),
				),
			)
		);

		$this->login( 'administrator' );
		$post_id = $this->make_post();

		$result = Social_Abilities::get_share_history( array( 'post_id' => $post_id ) );

		$this->assertSame( 'GET', $this->requests[0]->get_method() );
		$this->assertSame( '/wpcom/v2/publicize/share-status', $this->requests[0]->get_route() );
		$this->assertSame( $post_id, $this->requests[0]->get_param( 'post_id' ) );
		$this->assertSame(
			array(
				'post_id' => $post_id,
				'total'   => 1,
				'shares'  => array(
					array(
						'status'        => 'success',
						'message'       => 'https://example.social/p/1',
						'shared_at'     => '2025-12-01T00:00:00+00:00',
						'service_name'  => 'mastodon',
						'connection_id' => 11,
						'external_name' => '@me',
						'profile_link'  => 'https://example.social/@me',
					),
				),
			),
			$result
		);
	}

	public static function provide_scheduled_share_post_filters(): array {
		return array(
			'one post'       => array( true ),
			'the whole site' => array( false ),
		);
	}

	/**
	 * @dataProvider provide_scheduled_share_post_filters
	 *
	 * @param bool $for_post Whether the call names a post.
	 */
	#[DataProvider( 'provide_scheduled_share_post_filters' )]
	public function test_get_scheduled_shares_only_filters_by_post_when_asked( bool $for_post ): void {
		$expected = $for_post ? $this->make_post() : null;
		$input    = $for_post ? array( 'post_id' => $expected ) : array();
		$this->fake_rest(
			array(
				array(
					'blog_id'       => 9,
					'connection_id' => 11,
					'id'            => 7,
					'ID'            => 7,
					'message'       => 'Soon',
					'post_id'       => 42,
					'share_date'    => '2025-12-01T00:00:00+00:00',
					'timestamp'     => 1764547200,
					'wpcom_user_id' => 5,
				),
			)
		);

		$result = Social_Abilities::get_scheduled_shares( $input );

		$this->assertSame( '/wpcom/v2/publicize/scheduled-actions', $this->requests[0]->get_route() );
		$this->assertSame( $expected, $this->requests[0]->get_param( 'post_id' ) );
		$this->assertSame(
			array(
				'total'            => 1,
				'truncated'        => false,
				'scheduled_shares' => array(
					array(
						'id'            => 7,
						'post_id'       => 42,
						'connection_id' => 11,
						'message'       => 'Soon',
						'scheduled_at'  => '2025-12-01T00:00:00+00:00',
					),
				),
			),
			$result
		);
	}

	public function test_get_scheduled_shares_says_when_the_wpcom_limit_was_reached(): void {
		$this->fake_rest( array_fill( 0, 100, array( 'timestamp' => 1764547200 ) ) );

		$this->assertTrue( Social_Abilities::get_scheduled_shares()['truncated'] );
	}

	public function test_get_scheduled_shares_for_a_missing_post_is_a_404_like_share_history(): void {
		$this->fake_rest( array() );

		$missing = Social_Abilities::get_scheduled_shares( array( 'post_id' => 999999 ) );

		$this->assertSame( 'jetpack_social_post_not_found', $missing->get_error_code() );
		$this->assertSame( array( 'status' => 404 ), $missing->get_error_data() );
		$this->assertCount( 0, $this->requests );
	}

	public static function provide_paged_reads(): array {
		return array(
			'share history'    => array( 'get_share_history', 'shares', 'shared_at' ),
			'scheduled shares' => array( 'get_scheduled_shares', 'scheduled_shares', 'scheduled_at' ),
		);
	}

	/**
	 * Answer the list route behind $method with $items.
	 *
	 * @param string $method Execute callback.
	 * @param array  $items  Items the route returns.
	 */
	private function fake_list_rest( string $method, array $items ): void {
		$this->fake_rest( 'get_share_history' === $method ? array( 'shares' => $items ) : $items );
	}

	/**
	 * @dataProvider provide_paged_reads
	 *
	 * @param string $method   Execute callback.
	 * @param string $list_key Key of the list in the result.
	 * @param string $date_key Key of the date in each item.
	 */
	#[DataProvider( 'provide_paged_reads' )]
	public function test_list_reads_return_one_page_in_order_and_the_total( string $method, string $list_key, string $date_key ): void {
		$this->login( 'administrator' );
		$post_id = $this->make_post();
		// WordPress.com returns at most 100 scheduled shares.
		$count = 'get_scheduled_shares' === $method ? 100 : 150;
		$items = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$items[] = array(
				'id'            => $i + 1,
				'connection_id' => 11,
				'post_id'       => $post_id,
				'timestamp'     => 1764547200 + $i,
			);
		}
		// The share-status route sorts for us; the scheduled-actions route does not.
		$this->fake_list_rest( $method, 'get_scheduled_shares' === $method ? array_reverse( $items ) : $items );

		$default = Social_Abilities::$method( array( 'post_id' => $post_id ) );
		$capped  = Social_Abilities::$method(
			array(
				'post_id'  => $post_id,
				'per_page' => 500,
			)
		);
		$second  = Social_Abilities::$method(
			array(
				'post_id'  => $post_id,
				'per_page' => 30,
				'page'     => 2,
			)
		);
		$beyond  = Social_Abilities::$method(
			array(
				'post_id' => $post_id,
				'page'    => PHP_INT_MAX,
			)
		);

		$this->assertSame( $count, $default['total'] );
		$this->assertCount( 20, $default[ $list_key ] );
		$this->assertCount( 100, $capped[ $list_key ], 'per_page is held to 100.' );
		$this->assertSame( gmdate( 'c', 1764547200 + 30 ), $second[ $list_key ][0][ $date_key ] );
		$this->assertSame( array(), $beyond[ $list_key ], 'A page past the end is empty, not a crash.' );
	}

	/**
	 * @dataProvider provide_paged_reads
	 *
	 * @param string $method   Execute callback.
	 * @param string $list_key Key of the list in the result.
	 * @param string $date_key Key of the date in each item.
	 */
	#[DataProvider( 'provide_paged_reads' )]
	public function test_list_reads_give_a_null_date_without_a_timestamp( string $method, string $list_key, string $date_key ): void {
		$this->login( 'administrator' );
		$this->fake_list_rest( $method, array( array( 'connection_id' => 11 ) ) );

		$result = Social_Abilities::$method( array( 'post_id' => $this->make_post() ) );

		$this->assertNull( $result[ $list_key ][0][ $date_key ] );
	}

	public static function provide_list_methods(): array {
		return array(
			'share history'    => array( 'get_share_history' ),
			'scheduled shares' => array( 'get_scheduled_shares' ),
		);
	}

	/**
	 * @dataProvider provide_list_methods
	 *
	 * @param string $method Execute callback.
	 */
	#[DataProvider( 'provide_list_methods' )]
	public function test_list_reads_pass_a_route_refusal_to_the_caller( string $method ): void {
		$this->login( 'administrator' );
		$this->fake_rest( new WP_Error( 'rest_forbidden', 'Nope.', array( 'status' => 403 ) ) );

		$result = Social_Abilities::$method( array( 'post_id' => $this->make_post() ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jetpack_social_rest_forbidden', $result->get_error_code() );
	}

	public function test_get_share_history_for_a_missing_post_is_a_404_and_for_a_draft_a_400(): void {
		$this->login( 'administrator' );
		$this->fake_rest( array( 'shares' => array() ) );
		// get_post( 0 ) answers with the global post, which is not the post that was asked for.
		$GLOBALS['post'] = get_post( $this->make_post() );

		$missing = Social_Abilities::get_share_history( array( 'post_id' => 999999 ) );
		$zero    = Social_Abilities::get_share_history( array( 'post_id' => 0 ) );
		$draft   = Social_Abilities::get_share_history( array( 'post_id' => $this->make_post( 'draft' ) ) );
		unset( $GLOBALS['post'] );

		$this->assertSame( 'jetpack_social_post_not_found', $missing->get_error_code() );
		$this->assertSame( array( 'status' => 404 ), $missing->get_error_data() );
		$this->assertSame( 'jetpack_social_post_not_found', $zero->get_error_code() );
		$this->assertSame( 'jetpack_social_not_published', $draft->get_error_code() );
		$this->assertSame( array( 'status' => 400 ), $draft->get_error_data() );
		$this->assertCount( 0, $this->requests );
	}

	public function test_get_share_history_is_for_posts_the_user_can_edit(): void {
		$theirs      = $this->make_post();
		$their_draft = $this->make_post( 'draft' );
		$this->login( 'author' );
		$mine = $this->make_post();
		$this->fake_rest( array( 'shares' => array() ) );

		$allowed   = Social_Abilities::get_share_history( array( 'post_id' => $mine ) );
		$forbidden = Social_Abilities::get_share_history( array( 'post_id' => $theirs ) );
		$draft     = Social_Abilities::get_share_history( array( 'post_id' => $their_draft ) );

		$this->assertSame( 0, $allowed['total'] );
		$this->assertInstanceOf( WP_Error::class, $forbidden );
		$this->assertSame( 'jetpack_social_cannot_view_share_history', $forbidden->get_error_code() );
		$this->assertSame( array( 'status' => 403 ), $forbidden->get_error_data() );
		$this->assertSame( 'jetpack_social_cannot_view_share_history', $draft->get_error_code(), 'A draft the user cannot edit is not reported as a draft.' );
		$this->assertCount( 1, $this->requests, 'Only the allowed post reaches the route.' );
	}
}
