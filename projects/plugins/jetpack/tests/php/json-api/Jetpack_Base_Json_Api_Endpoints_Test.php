<?php
/**
 * Jetpack_JSON_API_Endpoint class unit tests.
 * Run this test with command: jetpack docker phpunit jetpack -- --filter=Jetpack_Base_Json_Api_Endpoints_Test
 *
 * @package automattic/jetpack
 *
 * @phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
 */

use Automattic\Jetpack\Constants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';

/**
 * Generic tests for Jetpack_JSON_API_Endpoint.
 *
 * @covers \Jetpack_JSON_API_Endpoint
 */
#[CoversClass( Jetpack_JSON_API_Endpoint::class )]
class Jetpack_Base_Json_Api_Endpoints_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * A super admin user used for test.
	 *
	 * @var int
	 */
	private static $super_admin_user_id;

	/**
	 * Alternative super admin user used for test.
	 *
	 * @var int
	 */
	private static $super_admin_alt_user_id;

	/**
	 * A contributor user used for test.
	 *
	 * @var int
	 */
	private static $contributor_user_id;

	/**
	 * Inserts globals needed to initialize the endpoint.
	 */
	private function set_globals() {
		$_SERVER['REQUEST_METHOD'] = 'Get';
		$_SERVER['HTTP_HOST']      = '127.0.0.1';
		$_SERVER['REQUEST_URI']    = '/';
	}

	/**
	 * Create fixtures once, before any tests in the class have run.
	 *
	 * @param object $factory A factory object needed for creating fixtures.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$super_admin_user_id     = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$super_admin_alt_user_id = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$contributor_user_id     = $factory->user->create(
			array(
				'user_login'    => 'john_doe',
				'user_pass'     => 'password123',
				'user_nicename' => 'John Doe',
				'user_email'    => 'john.doe@example.com',
				'user_url'      => 'https://example.com',
				'display_name'  => 'John Doe',
				'nickname'      => 'Johnny',
				'first_name'    => 'John',
				'last_name'     => 'Doe',
				'description'   => 'This is a dummy user for testing.',
				'role'          => 'contributor',
			)
		);
	}

	/**
	 * Reset the environment to its original state after the test.
	 */
	public function tear_down() {
		delete_user_meta( self::$super_admin_user_id, 'user_id' );

		parent::tear_down();
	}

	/**
	 * @author zaerl
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_should_trigger_error_if_a_user_not_exists() {
		// Force the error handler to return null.
		set_error_handler( '__return_null' );
		try {
			$endpoint = $this->get_dummy_endpoint();
			$author   = $endpoint->get_author( 0 );

			$this->assertNull( $author );
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * @author zaerl
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_should_return_the_same_user() {
		$endpoint = $this->get_dummy_endpoint();
		$author   = $endpoint->get_author( self::$super_admin_user_id );

		$this->assertIsObject( $author );
		$this->assertSame( self::$super_admin_user_id, $author->ID );
	}

	/**
	 * @author zaerl
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_should_return_the_same_user_if_user_meta_is_set() {
		$endpoint = $this->get_dummy_endpoint();

		// Force a 'user_id' pointing to another user in the user meta.
		add_user_meta( self::$super_admin_user_id, 'user_id', self::$super_admin_alt_user_id );

		$user   = get_user_by( 'id', self::$super_admin_user_id );
		$author = $endpoint->get_author( self::$super_admin_user_id );

		// Check that __get magic method is working.
		$this->assertSame( self::$super_admin_alt_user_id, (int) $user->user_id );

		// The user should be the same as the one passed to the method.
		$this->assertIsObject( $author );
		$this->assertSame( self::$super_admin_user_id, $author->ID );

		$author = $endpoint->get_author( $user );

		// The user should be the same as the one passed as object to the method.
		$this->assertIsObject( $author );
		$this->assertSame( self::$super_admin_user_id, $author->ID );
	}

	/**
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_should_provide_additional_data_when_user_id_is_specified() {
		$endpoint                            = $this->get_dummy_endpoint();
		$commment_data                       = new stdClass();
		$commment_data->comment_author_email = 'foo@bar.foo';
		$commment_data->comment_author       = 'John Doe';
		$commment_data->comment_author_url   = 'https://foo.bar.foo';
		$commment_data->user_id              = static::$contributor_user_id;
		$comment                             = new WP_Comment( $commment_data );

		$author = $endpoint->get_author( $comment, true );

		$this->assertIsObject( $author, 'The returned author should be an object.' );
		$this->assertNotNull( $author, 'The returned author should not be null.' );
		$this->assertSame(
			$commment_data->comment_author_email,
			$author->email,
			'The author email does not match the expected comment author email.'
		);
		$this->assertSame(
			$commment_data->comment_author,
			$author->name,
			'The author name does not match the expected comment author name.'
		);
		$this->assertSame(
			$commment_data->comment_author_url,
			$author->URL, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			'The author URL does not match the expected comment author URL.'
		);

		$user = get_user_by( 'id', static::$contributor_user_id );

		// The user should be the same as the one passed as object to the method.
		$this->assertSame(
			static::$contributor_user_id,
			$author->ID,
			'The author ID does not match the expected user ID.'
		);
		$this->assertSame(
			$user->user_login,
			$author->login,
			'The author login does not match the expected user login.'
		);
		$this->assertSame(
			$user->first_name,
			$author->first_name,
			'The author first name does not match the expected first name.'
		);
		$this->assertSame(
			$user->last_name,
			$author->last_name,
			'The author last name does not match the expected last name.'
		);
		$this->assertSame(
			$user->user_nicename,
			$author->nice_name,
			'The author nicename does not match the expected nicename.'
		);
	}

	/**
	 * Test get_author returns hashed email profile_URL for anonymous comment authors (user_id=0).
	 *
	 * This verifies the $id > 0 guard on the IS_WPCOM branch: anonymous comment authors
	 * should always get a hashed-email profile URL instead of an incomplete login-based one.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_anonymous_comment_author_gets_hashed_email_profile_url() {
		$endpoint = $this->get_dummy_endpoint();

		$comment_data                       = new stdClass();
		$comment_data->comment_author_email = 'anonymous@example.com';
		$comment_data->comment_author       = 'Anonymous Visitor';
		$comment_data->comment_author_url   = 'https://example.com';
		$comment_data->user_id              = 0;
		$comment_data->comment_author_IP    = '127.0.0.1';

		$comment = new WP_Comment( $comment_data );

		$author = $endpoint->get_author( $comment );

		$expected_profile_url = 'https://gravatar.com/' . md5( strtolower( trim( 'anonymous@example.com' ) ) );
		$this->assertSame(
			$expected_profile_url,
			$author->profile_URL, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			'Anonymous comment author (user_id=0) should get a hashed-email profile URL.'
		);
	}

	/**
	 * Test get_author converts Gravatar URLs containing an email to the hashed version.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_converts_gravatar_email_url_to_hash() {
		$endpoint = $this->get_dummy_endpoint();

		$comment_data                       = new stdClass();
		$comment_data->comment_author_email = 'foo@bar.foo';
		$comment_data->comment_author       = 'Test Author';
		$comment_data->comment_author_url   = 'https://gravatar.com/foo@bar.foo';
		$comment_data->user_id              = 0;
		$comment_data->comment_author_IP    = '';

		$comment = new WP_Comment( $comment_data );

		$author = $endpoint->get_author( $comment );

		$expected_url = 'https://gravatar.com/' . md5( 'foo@bar.foo' );
		$this->assertSame(
			$expected_url,
			$author->URL, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			'Gravatar URL with email should be converted to hashed version.'
		);
	}

	/**
	 * Test get_author does not modify Gravatar URLs that already use a hash.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_preserves_gravatar_hash_url() {
		$hash     = md5( 'foo@bar.foo' );
		$endpoint = $this->get_dummy_endpoint();

		$comment_data                       = new stdClass();
		$comment_data->comment_author_email = 'foo@bar.foo';
		$comment_data->comment_author       = 'Test Author';
		$comment_data->comment_author_url   = 'https://gravatar.com/' . $hash;
		$comment_data->user_id              = 0;
		$comment_data->comment_author_IP    = '';

		$comment = new WP_Comment( $comment_data );

		$author = $endpoint->get_author( $comment );

		$this->assertSame(
			'https://gravatar.com/' . $hash,
			$author->URL, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			'Gravatar URL with hash should not be modified.'
		);
	}

	/**
	 * Test get_author does not modify non-Gravatar URLs.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_preserves_non_gravatar_url() {
		$endpoint = $this->get_dummy_endpoint();

		$comment_data                       = new stdClass();
		$comment_data->comment_author_email = 'foo@bar.foo';
		$comment_data->comment_author       = 'Test Author';
		$comment_data->comment_author_url   = 'https://example.com/profile';
		$comment_data->user_id              = 0;
		$comment_data->comment_author_IP    = '';

		$comment = new WP_Comment( $comment_data );

		$author = $endpoint->get_author( $comment );

		$this->assertSame(
			'https://example.com/profile',
			$author->URL, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			'Non-Gravatar URLs should not be modified.'
		);
	}

	/**
	 * Test get_author does not modify Gravatar URLs with a non-email username path.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_preserves_gravatar_username_url() {
		$endpoint = $this->get_dummy_endpoint();

		$comment_data                       = new stdClass();
		$comment_data->comment_author_email = 'foo@bar.foo';
		$comment_data->comment_author       = 'Test Author';
		$comment_data->comment_author_url   = 'https://gravatar.com/johndoe';
		$comment_data->user_id              = 0;
		$comment_data->comment_author_IP    = '';

		$comment = new WP_Comment( $comment_data );

		$author = $endpoint->get_author( $comment );

		$this->assertSame(
			'https://gravatar.com/johndoe',
			$author->URL, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			'Gravatar URL with username (not email) should not be modified.'
		);
	}

	/**
	 * Test get_author resolves wpcom_id and wpcom_login for synced Jetpack comments on WordPress.com.
	 *
	 * @group json-api
	 */
	#[Group( 'json-api' )]
	public function test_get_author_resolves_wpcom_data_for_synced_jetpack_comment() {
		if ( ! class_exists( 'Jetpack_Data' ) ) {
			eval( // phpcs:ignore Squiz.PHP.Eval.Discouraged, MediaWiki.Usage.ForbiddenFunctions.eval
				'class Jetpack_Data {
					private static $test_comment_author = false;
					private static $test_call_count     = 0;
					private static $test_last_args      = null;

					public static function set_test_comment_author( $author_id ) {
						self::$test_comment_author = $author_id;
					}

					public static function reset_test_state() {
						self::$test_comment_author = false;
						self::$test_call_count     = 0;
						self::$test_last_args      = null;
					}

					public static function get_test_call_count() {
						return self::$test_call_count;
					}

					public static function get_test_last_args() {
						return self::$test_last_args;
					}

					public static function get_comment_author( $blog_id, $comment ) {
						++self::$test_call_count;
						self::$test_last_args = array( $blog_id, $comment );
						return self::$test_comment_author;
					}
				}'
			);
		}

		if ( ! method_exists( 'Jetpack_Data', 'set_test_comment_author' ) ) {
			$this->markTestSkipped( 'Jetpack_Data is already defined without test stub methods.' );
		}

		$endpoint = new Jetpack_JSON_API_Dummy_Wpcom_Data_Endpoint(
			array(
				'stat' => 'dummy',
			)
		);

		$comment_data                       = new stdClass();
		$comment_data->comment_ID           = '42';
		$comment_data->comment_author_email = 'john.doe@example.com';
		$comment_data->comment_author       = 'John Doe';
		$comment_data->comment_author_url   = 'https://example.com';
		$comment_data->user_id              = '0';
		$comment_data->comment_author_IP    = '';
		$synced_comment                     = new WP_Comment( $comment_data );

		$simple_comment_data          = clone $comment_data;
		$simple_comment_data->user_id = (string) self::$super_admin_user_id;
		$simple_comment               = new WP_Comment( $simple_comment_data );

		$unsaved_comment_data             = clone $comment_data;
		$unsaved_comment_data->comment_ID = '0';
		$unsaved_comment                  = new WP_Comment( $unsaved_comment_data );

		$admin_user = get_user_by( 'id', self::$super_admin_user_id );
		$this->assertInstanceOf( WP_User::class, $admin_user );

		try {
			Constants::set_constant( 'IS_WPCOM', true );

			// Synced Jetpack comment with user_id=0 resolves via Jetpack_Data::get_comment_author().
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::reset_test_state();
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::set_test_comment_author( self::$contributor_user_id );
			$endpoint->author_wpcom_data = true;

			$author = $endpoint->get_author( $synced_comment );

			$this->assertSame( 0, $author->ID );
			$this->assertSame( '', $author->login );
			$this->assertSame( self::$contributor_user_id, $author->wpcom_id ?? null );
			$this->assertSame( 'john_doe', $author->wpcom_login ?? null );
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			$this->assertSame( 1, Jetpack_Data::get_test_call_count() );
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			$this->assertSame( array( get_current_blog_id(), $synced_comment ), Jetpack_Data::get_test_last_args() );

			// Guest or unverified comment (helper returns false) omits wpcom_id and wpcom_login.
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::reset_test_state();
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::set_test_comment_author( false );

			$author = $endpoint->get_author( $synced_comment );

			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			$this->assertSame( 1, Jetpack_Data::get_test_call_count() );
			$this->assertObjectNotHasProperty( 'wpcom_id', $author );
			$this->assertObjectNotHasProperty( 'wpcom_login', $author );

			// author_wpcom_data=false omits both fields and skips Jetpack_Data.
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::reset_test_state();
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::set_test_comment_author( self::$contributor_user_id );
			$endpoint->author_wpcom_data = false;

			$author = $endpoint->get_author( $synced_comment );

			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			$this->assertSame( 0, Jetpack_Data::get_test_call_count() );
			$this->assertObjectNotHasProperty( 'wpcom_id', $author );
			$this->assertObjectNotHasProperty( 'wpcom_login', $author );

			// Direct user_id resolves without calling Jetpack_Data::get_comment_author().
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::reset_test_state();
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::set_test_comment_author( self::$contributor_user_id );
			$endpoint->author_wpcom_data = true;

			$author = $endpoint->get_author( $simple_comment );

			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			$this->assertSame( 0, Jetpack_Data::get_test_call_count() );
			$this->assertSame( self::$super_admin_user_id, $author->wpcom_id ?? null );
			$this->assertSame( $admin_user->user_login, $author->wpcom_login ?? null );

			// Unsaved comment with empty comment_ID skips Jetpack_Data::get_comment_author().
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::reset_test_state();
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::set_test_comment_author( self::$contributor_user_id );

			$author = $endpoint->get_author( $unsaved_comment );

			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			$this->assertSame( 0, Jetpack_Data::get_test_call_count() );
			$this->assertObjectNotHasProperty( 'wpcom_id', $author );
			$this->assertObjectNotHasProperty( 'wpcom_login', $author );
		} finally {
			Constants::clear_single_constant( 'IS_WPCOM' );
			// @phan-suppress-next-line PhanUndeclaredStaticMethod -- Jetpack_Data is the stub eval'd above.
			Jetpack_Data::reset_test_state();
		}

		// On non-WPCOM Jetpack sites, user_id=0 must not fall back to the current connected user.
		$previous_user_id = get_current_user_id();
		$transient_key    = 'jetpack_connected_user_data_' . self::$super_admin_user_id;
		try {
			wp_set_current_user( self::$super_admin_user_id );
			Jetpack_Options::update_option(
				'user_tokens',
				array( self::$super_admin_user_id => 'token.secret.' . self::$super_admin_user_id )
			);
			set_transient(
				$transient_key,
				array(
					'ID'    => 987654,
					'login' => 'connected_admin',
				)
			);

			$endpoint->author_wpcom_data = true;
			$author                      = $endpoint->get_author( $synced_comment );

			$this->assertObjectNotHasProperty( 'wpcom_id', $author );
			$this->assertObjectNotHasProperty( 'wpcom_login', $author );

			$author = $endpoint->get_author( $simple_comment );

			$this->assertSame( 987654, $author->wpcom_id ?? null );
			$this->assertSame( 'connected_admin', $author->wpcom_login ?? null );
		} finally {
			wp_set_current_user( $previous_user_id );
			Jetpack_Options::delete_option( 'user_tokens' );
			delete_transient( $transient_key );
		}
	}

	/**
	 * Generate a dummy endpoint.
	 */
	private function get_dummy_endpoint() {
		$endpoint = new Jetpack_JSON_API_Dummy_Base_Endpoint(
			array(
				'stat' => 'dummy',
			)
		);

		return $endpoint;
	}
}

/**
 * Dummy endpoint for testing.
 */
class Jetpack_JSON_API_Dummy_Base_Endpoint extends Jetpack_JSON_API_Endpoint {
	/**
	 * Dummy result.
	 */
	public function result() {
		return 'success';
	}
}

/**
 * Dummy endpoint exposing author_wpcom_data in query_args().
 */
class Jetpack_JSON_API_Dummy_Wpcom_Data_Endpoint extends Jetpack_JSON_API_Dummy_Base_Endpoint {
	/**
	 * Whether author_wpcom_data is requested.
	 *
	 * @var bool
	 */
	public $author_wpcom_data = true;

	/**
	 * Return query args with author_wpcom_data.
	 *
	 * @param bool $return_default_values Whether to include default values.
	 * @param bool $cast_and_filter Whether to cast and filter input.
	 * @return array
	 */
	public function query_args( $return_default_values = true, $cast_and_filter = true ) {
		$args                      = parent::query_args( $return_default_values, $cast_and_filter );
		$args['author_wpcom_data'] = $this->author_wpcom_data;
		return $args;
	}
}
