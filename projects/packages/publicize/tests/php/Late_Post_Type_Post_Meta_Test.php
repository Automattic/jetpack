<?php

namespace Automattic\Jetpack\Publicize;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;
use WP_REST_Request;

/**
 * Unit tests for registering the Publicize post meta for post types registered,
 * or given `publicize` support, after `register_post_meta()` ran on `init`.
 *
 * @package automattic/jetpack-publicize
 */
#[AllowMockObjectsWithoutExpectations /* getStubBuilder() (for partial stubs) doesn't exist until PHPUnit 12.5. */]
class Late_Post_Type_Post_Meta_Test extends TestCase {

	/**
	 * The post type registered by the tests.
	 */
	const POST_TYPE = 'late-publicize-cpt';

	/**
	 * Publicize instance.
	 *
	 * @var Publicize
	 */
	private $publicize;

	/**
	 * Setting up the test.
	 */
	public function setUp(): void {
		parent::setUp();

		global $publicize;
		$this->publicize = $this->getMockBuilder( Publicize::class )->onlyMethods( array( 'refresh_connections' ) )->getMock();
		$this->publicize->method( 'refresh_connections' )->withAnyParameters()->willReturn( null );
		$publicize = $this->publicize;

		$user_id = wp_insert_user(
			array(
				'user_login' => 'dummy_admin',
				'user_pass'  => 'dummy_pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		// Let rest_get_server() build the server, which fires `rest_api_init`.
		global $wp_rest_server;
		$wp_rest_server = null;

		// The `init` pass.
		$this->publicize->register_post_meta();
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		parent::tearDown();

		foreach ( array( 'post', self::POST_TYPE ) as $post_type ) {
			foreach ( $this->get_publicize_meta_keys() as $meta_key ) {
				unregister_meta_key( 'post', $meta_key, $post_type );
			}
		}
		unregister_meta_key( 'post', Publicize_Base::ATTACHMENT_IMAGE_FOCAL_POINT, 'attachment' );
		unregister_post_type( self::POST_TYPE );

		global $wp_rest_server;
		$wp_rest_server = null;

		WorDBless_Options::init()->clear_options();
		WorDBless_Users::init()->clear_all_users();
	}

	/**
	 * The Publicize post meta keys registered per post type.
	 *
	 * @return string[]
	 */
	private function get_publicize_meta_keys() {
		return array(
			$this->publicize->POST_MESS,
			Publicize_Base::POST_PUBLICIZE_FEATURE_ENABLED,
			$this->publicize->POST_DONE . 'all',
			Publicize_Base::POST_JETPACK_SOCIAL_OPTIONS,
			Publicize_Base::POST_CONNECTION_OVERRIDES,
			Publicize_Base::POST_CUSTOMIZE_PER_NETWORK,
		);
	}

	/**
	 * Register the test post type.
	 *
	 * @param string[] $supports Post type features.
	 */
	private function register_test_post_type( $supports ) {
		register_post_type(
			self::POST_TYPE,
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => $supports,
			)
		);
	}

	/**
	 * Assert that every Publicize post meta key is registered for a post type.
	 *
	 * @param string $post_type The post type.
	 */
	private function assertPublicizeMetaRegistered( $post_type ) {
		$registered = get_registered_meta_keys( 'post', $post_type );

		foreach ( $this->get_publicize_meta_keys() as $meta_key ) {
			$this->assertArrayHasKey( $meta_key, $registered, "$meta_key is not registered for $post_type." );
		}
	}

	/**
	 * Get the meta properties of a post type's REST schema.
	 *
	 * @param string $rest_base The REST base of the post type.
	 * @return array
	 */
	private function get_rest_meta_properties( $rest_base ) {
		$response = rest_do_request( new WP_REST_Request( 'OPTIONS', '/wp/v2/' . $rest_base ) );

		return $response->get_data()['schema']['properties']['meta']['properties'] ?? array();
	}

	/**
	 * A post type registered with `publicize` support after the `init` pass gets the meta,
	 * and it is exposed in its REST schema.
	 */
	public function test_post_type_registered_late_gets_meta() {
		$this->register_test_post_type( array( 'title', 'editor', 'custom-fields', 'publicize' ) );

		$this->assertPublicizeMetaRegistered( self::POST_TYPE );
		$this->assertTrue( get_registered_meta_keys( 'post', self::POST_TYPE )[ Publicize_Base::POST_PUBLICIZE_FEATURE_ENABLED ]['default'] );

		$properties = $this->get_rest_meta_properties( self::POST_TYPE );
		$this->assertArrayHasKey( 'jetpack_publicize_message', $properties );
		$this->assertArrayHasKey( 'jetpack_publicize_feature_enabled', $properties );
		$this->assertArrayHasKey( 'jetpack_social_options', $properties );
	}

	/**
	 * A post type given `publicize` support after the `init` pass gets the meta on `rest_api_init`.
	 */
	public function test_post_type_support_added_late_gets_meta_on_rest_api_init() {
		$this->register_test_post_type( array( 'title', 'editor', 'custom-fields' ) );
		add_post_type_support( self::POST_TYPE, 'publicize' );

		$this->assertArrayNotHasKey( $this->publicize->POST_MESS, get_registered_meta_keys( 'post', self::POST_TYPE ) );

		$properties = $this->get_rest_meta_properties( self::POST_TYPE );

		$this->assertPublicizeMetaRegistered( self::POST_TYPE );
		$this->assertArrayHasKey( 'jetpack_publicize_message', $properties );
	}

	/**
	 * A post type registered late without `publicize` support does not get the meta.
	 */
	public function test_post_type_registered_late_without_support_does_not_get_meta() {
		$this->register_test_post_type( array( 'title', 'editor', 'custom-fields' ) );
		// Builds the server, which fires `rest_api_init`.
		rest_get_server();

		$registered = get_registered_meta_keys( 'post', self::POST_TYPE );
		foreach ( $this->get_publicize_meta_keys() as $meta_key ) {
			$this->assertArrayNotHasKey( $meta_key, $registered );
		}
	}

	/**
	 * Post types registered before the `init` pass keep their meta and REST fields.
	 */
	public function test_post_meta_unchanged_for_post() {
		$this->assertPublicizeMetaRegistered( 'post' );

		$properties = $this->get_rest_meta_properties( 'posts' );
		$this->assertArrayHasKey( 'jetpack_publicize_message', $properties );
		$this->assertArrayHasKey( 'jetpack_publicize_feature_enabled', $properties );
		$this->assertArrayHasKey( 'jetpack_social_post_already_shared', $properties );
		$this->assertArrayHasKey( 'jetpack_social_options', $properties );
	}

	/**
	 * The late registration does not replace meta that is already registered for a post type.
	 */
	public function test_late_registration_keeps_existing_meta() {
		$this->register_test_post_type( array( 'title', 'editor', 'custom-fields' ) );
		register_post_meta(
			self::POST_TYPE,
			$this->publicize->POST_MESS,
			array(
				'type'        => 'string',
				'single'      => true,
				'description' => 'Registered by the post type.',
			)
		);
		add_post_type_support( self::POST_TYPE, 'publicize' );

		$this->publicize->register_post_meta_for_late_post_type_support();

		$registered = get_registered_meta_keys( 'post', self::POST_TYPE );
		$this->assertSame( 'Registered by the post type.', $registered[ $this->publicize->POST_MESS ]['description'] );
	}
}
