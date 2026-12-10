<?php
/**
 * Tests for the Post_By_Email_Abilities Registrar subclass.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Plugin\Abilities\Post_By_Email_Abilities;
use Automattic\Jetpack\WP_Abilities\Registrar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'modules/post-by-email.php';
// The module file loads the registrar only while the module is on.
require_once JETPACK__PLUGIN_DIR . 'modules/post-by-email/abilities/class-post-by-email-abilities.php';

/**
 * Tests for the Post_By_Email_Abilities registrar.
 *
 * @covers \Automattic\Jetpack\Plugin\Abilities\Post_By_Email_Abilities
 */
#[CoversClass( Post_By_Email_Abilities::class )]
class Post_By_Email_Abilities_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const STATUS  = 'jetpack-post-by-email/get-status';
	const CREATE  = 'jetpack-post-by-email/create-address';
	const DELETE  = 'jetpack-post-by-email/delete-address';
	const ADDRESS = 'sample.email@post.wordpress.com';

	/**
	 * ID of the current user.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Whether the current user's account is linked to WordPress.com.
	 *
	 * @var bool
	 */
	private $is_user_connected = true;

	/**
	 * What WordPress.com answers, keyed by XML-RPC method. A method left out fails as an unreachable server does.
	 *
	 * @var array<string, string|bool>
	 */
	private $remote_answers = array();

	/**
	 * XML-RPC methods called on WordPress.com, in order.
	 *
	 * @var string[]
	 */
	private $remote_calls = array();

	/**
	 * Test setup.
	 */
	public function set_up() {
		parent::set_up();

		$this->user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $this->user_id );
		add_filter( 'pre_option_jetpack_private_options', array( $this, 'mock_user_token' ) );
		add_filter( 'pre_http_request', array( $this, 'mock_wpcom_response' ), 10, 2 );

		$this->reset_registry_state();
		// The test bootstrap turns abilities off.
		add_filter( 'jetpack_wp_abilities_enabled', '__return_true' );
		Post_By_Email_Abilities::init();
		do_action( Registrar::CATEGORIES_INIT_ACTION );
		do_action( Registrar::ABILITIES_INIT_ACTION );
	}

	/**
	 * Test teardown.
	 */
	public function tear_down() {
		$this->reset_registry_state();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Unregister this registrar's abilities and category so each test registers them fresh.
	 */
	private function reset_registry_state() {
		foreach ( array( self::STATUS, self::CREATE, self::DELETE ) as $ability ) {
			if ( wp_has_ability( $ability ) ) {
				wp_unregister_ability( $ability );
			}
		}
		if ( wp_has_ability_category( Post_By_Email_Abilities::get_category_slug() ) ) {
			wp_unregister_ability_category( Post_By_Email_Abilities::get_category_slug() );
		}
	}

	/**
	 * Gives the current user a WordPress.com token while they count as linked.
	 *
	 * @return array
	 */
	public function mock_user_token() {
		return array(
			'user_tokens' => $this->is_user_connected ? array( $this->user_id => 'pretend_this_is_valid.secret.' . $this->user_id ) : array(),
		);
	}

	/**
	 * Answers the XML-RPC requests to WordPress.com from $remote_answers.
	 *
	 * @param false|array|WP_Error $response Response to return instead of making the request.
	 * @param array                $args     HTTP request arguments.
	 * @return array|WP_Error
	 */
	public function mock_wpcom_response( $response, $args ) {
		preg_match( '#<methodName>jetpack\.(\w+)</methodName>#', $args['body'], $matches );
		$method               = $matches[1];
		$this->remote_calls[] = $method;

		if ( ! isset( $this->remote_answers[ $method ] ) ) {
			return new WP_Error( 'http_request_failed', 'Could not resolve host.' );
		}

		$answer = $this->remote_answers[ $method ];
		$value  = is_string( $answer ) ? "<string>$answer</string>" : '<boolean>' . (int) $answer . '</boolean>';

		return array(
			'headers'  => array(),
			'body'     => '<?xml version="1.0" encoding="UTF-8"?><methodResponse><params><param><value>' . $value . '</value></param></params></methodResponse>',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * Module states and whether loading the module file should hook the registrar.
	 *
	 * @return array[]
	 */
	public static function provide_module_states() {
		return array(
			'module on'  => array( array( 'post-by-email' ), true ),
			'module off' => array( array(), false ),
		);
	}

	/**
	 * A settings read loads the module file even while the module is off, and must not register the abilities then.
	 *
	 * @dataProvider provide_module_states
	 *
	 * @param string[] $active_modules Active module slugs.
	 * @param bool     $expected       Whether the registrar should be hooked.
	 */
	#[DataProvider( 'provide_module_states' )]
	public function test_module_file_registers_only_while_the_module_is_on( $active_modules, $expected ) {
		$hook = array( Post_By_Email_Abilities::class, 'register_abilities' );
		remove_action( Registrar::ABILITIES_INIT_ACTION, $hook );
		Jetpack::update_active_modules( $active_modules );

		include JETPACK__PLUGIN_DIR . 'modules/post-by-email.php';

		$this->assertSame( $expected, false !== has_action( Registrar::ABILITIES_INIT_ACTION, $hook ) );
	}

	/**
	 * Each ability and its expected annotations.
	 *
	 * @return array[]
	 */
	public static function provide_abilities() {
		return array(
			'get-status'     => array( self::STATUS, true, false, true ),
			'create-address' => array( self::CREATE, false, true, false ),
			'delete-address' => array( self::DELETE, false, true, true ),
		);
	}

	/**
	 * Clients read the annotations to decide on approval and the REST method.
	 *
	 * @dataProvider provide_abilities
	 *
	 * @param string $name        Ability name.
	 * @param bool   $readonly    Expected readonly annotation.
	 * @param bool   $destructive Expected destructive annotation.
	 * @param bool   $idempotent  Expected idempotent annotation.
	 */
	#[DataProvider( 'provide_abilities' )]
	public function test_registers_public_abilities_with_true_annotations( $name, $readonly, $destructive, $idempotent ) {
		$ability = wp_get_ability( $name );
		$this->assertNotNull( $ability );
		$this->assertSame( 'jetpack-post-by-email', $ability->get_category() );

		$meta = $ability->get_meta();
		$this->assertSame(
			array(
				'readonly'    => $readonly,
				'destructive' => $destructive,
				'idempotent'  => $idempotent,
			),
			array_intersect_key( $meta['annotations'], array_flip( array( 'readonly', 'destructive', 'idempotent' ) ) )
		);
		$this->assertTrue( $meta['public'] );
		$this->assertTrue( $meta['show_in_rest'] );
		$this->assertSame(
			array(
				'public' => true,
				'type'   => 'tool',
			),
			$meta['mcp']
		);
	}

	/**
	 * Roles and whether they may manage their address, matching the settings route.
	 *
	 * @return array[]
	 */
	public static function provide_roles() {
		return array(
			'contributor'        => array( 'contributor', true ),
			'subscriber'         => array( 'subscriber', false ),
			'logged-out visitor' => array( '', false ),
		);
	}

	/**
	 * Only users who can write posts may manage a Post by Email address.
	 *
	 * @dataProvider provide_roles
	 *
	 * @param string $role     Role of the current user, or '' for a logged-out visitor.
	 * @param bool   $expected Whether the user may use the abilities.
	 */
	#[DataProvider( 'provide_roles' )]
	public function test_permission( $role, $expected ) {
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );

		$this->assertSame( $expected, wp_get_ability( self::STATUS )->check_permissions() );
		$this->assertSame( $expected, wp_get_ability( self::CREATE )->check_permissions( array() ) );
		$this->assertSame( $expected, wp_get_ability( self::DELETE )->check_permissions() );
	}

	/**
	 * Whether the user has an address.
	 *
	 * @return array[]
	 */
	public static function provide_address_states() {
		return array(
			'has an address' => array( true ),
			'has no address' => array( false ),
		);
	}

	/**
	 * The status read only asks WordPress.com, and never returns the secret address.
	 *
	 * @dataProvider provide_address_states
	 *
	 * @param bool $has_address Whether the user has an address.
	 */
	#[DataProvider( 'provide_address_states' )]
	public function test_get_status( $has_address ) {
		$this->remote_answers = array( 'getPostByEmailAddress' => $has_address ? self::ADDRESS : false );

		$result = wp_get_ability( self::STATUS )->execute();

		$this->assertSame(
			array(
				'has_address' => $has_address,
				'profile_url' => get_edit_profile_url( $this->user_id ) . '#post-by-email',
			),
			$result
		);
		$this->assertSame( array( 'getPostByEmailAddress' ), $this->remote_calls );
	}

	/**
	 * Create cases.
	 *
	 * @return array[] Whether the user has an address, the input, the expected status and calls to WordPress.com.
	 */
	public static function provide_create_cases() {
		return array(
			'no address yet'                          => array( false, array(), 'created', array( 'getPostByEmailAddress', 'createPostByEmailAddress' ) ),
			'already has one'                         => array( true, array(), 'unchanged', array( 'getPostByEmailAddress' ) ),
			'replace declined as a string'            => array( true, array( 'replace_existing' => 'false' ), 'unchanged', array( 'getPostByEmailAddress' ) ),
			'replacing the address'                   => array( true, array( 'replace_existing' => true ), 'replaced', array( 'getPostByEmailAddress', 'regeneratePostByEmailAddress' ) ),
			'replacing when there is none to replace' => array( false, array( 'replace_existing' => true ), 'created', array( 'getPostByEmailAddress', 'createPostByEmailAddress' ) ),
		);
	}

	/**
	 * Creating never replaces an address unless asked, and never returns the secret address.
	 *
	 * @dataProvider provide_create_cases
	 *
	 * @param bool     $has_address     Whether the user already has an address.
	 * @param array    $input           Ability input.
	 * @param string   $expected_status Expected status.
	 * @param string[] $expected_calls  Expected XML-RPC methods called on WordPress.com.
	 */
	#[DataProvider( 'provide_create_cases' )]
	public function test_create_address( $has_address, $input, $expected_status, $expected_calls ) {
		$this->remote_answers = array(
			'getPostByEmailAddress'        => $has_address ? self::ADDRESS : false,
			'createPostByEmailAddress'     => self::ADDRESS,
			'regeneratePostByEmailAddress' => self::ADDRESS,
		);

		$result = wp_get_ability( self::CREATE )->execute( $input );

		$this->assertSame(
			array(
				'status'      => $expected_status,
				'profile_url' => get_edit_profile_url( $this->user_id ) . '#post-by-email',
			),
			$result
		);
		$this->assertSame( $expected_calls, $this->remote_calls );
	}

	/**
	 * Delete cases.
	 *
	 * @return array[] Whether the user has an address, the expected calls to WordPress.com.
	 */
	public static function provide_delete_cases() {
		return array(
			'has an address' => array( true, array( 'getPostByEmailAddress', 'deletePostByEmailAddress' ) ),
			'has no address' => array( false, array( 'getPostByEmailAddress' ) ),
		);
	}

	/**
	 * Deleting reports whether there was an address, so repeating the call is not an error.
	 *
	 * @dataProvider provide_delete_cases
	 *
	 * @param bool     $has_address    Whether the user has an address.
	 * @param string[] $expected_calls Expected XML-RPC methods called on WordPress.com.
	 */
	#[DataProvider( 'provide_delete_cases' )]
	public function test_delete_address( $has_address, $expected_calls ) {
		$this->remote_answers = array(
			'getPostByEmailAddress'    => $has_address ? self::ADDRESS : false,
			'deletePostByEmailAddress' => true,
		);

		$result = wp_get_ability( self::DELETE )->execute();

		$this->assertSame( array( 'deleted' => $has_address ), $result );
		$this->assertSame( $expected_calls, $this->remote_calls );
	}

	/**
	 * Failure cases.
	 *
	 * @return array[] Ability, whether the user is connected, WordPress.com's answers, expected error code, status, calls, and input if any.
	 */
	public static function provide_failures() {
		$has_address = array( 'getPostByEmailAddress' => self::ADDRESS );
		$no_address  = array( 'getPostByEmailAddress' => false );

		return array(
			'status, user not connected'    => array( self::STATUS, false, array(), 'jetpack_post_by_email_not_connected', 403, array() ),
			'status, WordPress.com is down' => array( self::STATUS, true, array(), 'jetpack_post_by_email_address_data_unavailable', 503, array( 'getPostByEmailAddress' ) ),
			'create, user not connected'    => array( self::CREATE, false, array(), 'jetpack_post_by_email_not_connected', 403, array() ),
			'delete, user not connected'    => array( self::DELETE, false, array(), 'jetpack_post_by_email_not_connected', 403, array() ),
			'create, WordPress.com is down' => array( self::CREATE, true, array(), 'jetpack_post_by_email_address_data_unavailable', 503, array( 'getPostByEmailAddress' ) ),
			'delete, WordPress.com is down' => array( self::DELETE, true, array(), 'jetpack_post_by_email_address_data_unavailable', 503, array( 'getPostByEmailAddress' ) ),
			'create refused'                => array( self::CREATE, true, $no_address + array( 'createPostByEmailAddress' => false ), 'jetpack_post_by_email_request_failed', 503, array( 'getPostByEmailAddress', 'createPostByEmailAddress' ) ),
			'replace refused'               => array( self::CREATE, true, $has_address + array( 'regeneratePostByEmailAddress' => false ), 'jetpack_post_by_email_request_failed', 503, array( 'getPostByEmailAddress', 'regeneratePostByEmailAddress' ), array( 'replace_existing' => true ) ),
			'delete refused'                => array( self::DELETE, true, $has_address + array( 'deletePostByEmailAddress' => false ), 'jetpack_post_by_email_request_failed', 503, array( 'getPostByEmailAddress', 'deletePostByEmailAddress' ) ),
		);
	}

	/**
	 * A change that didn't happen is an error, never a success, and an unknown state changes nothing.
	 *
	 * @dataProvider provide_failures
	 *
	 * @param string   $name              Ability name.
	 * @param bool     $is_user_connected Whether the user's account is linked to WordPress.com.
	 * @param array    $remote_answers    What WordPress.com answers, keyed by XML-RPC method.
	 * @param string   $expected_code     Expected error code.
	 * @param int      $expected_status   Expected HTTP status.
	 * @param string[] $expected_calls    Expected XML-RPC methods called on WordPress.com.
	 * @param array    $input             Ability input, when the case needs one.
	 */
	#[DataProvider( 'provide_failures' )]
	public function test_failures( $name, $is_user_connected, $remote_answers, $expected_code, $expected_status, $expected_calls, $input = null ) {
		$this->is_user_connected = $is_user_connected;
		$this->remote_answers    = $remote_answers;

		$result = wp_get_ability( $name )->execute( $input );

		$this->assertWPError( $result );
		$this->assertSame( $expected_code, $result->get_error_code() );
		$this->assertSame( array( 'status' => $expected_status ), $result->get_error_data() );
		$this->assertSame( $expected_calls, $this->remote_calls );
	}
}
