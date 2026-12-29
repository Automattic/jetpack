<?php
/**
 * Tests for what a flow's owner must be allowed to do.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * An administrator who lacks one capability must not get around it with a flow.
 *
 * @covers \Automattic\Jetpack\Flow\Permissions
 * @covers \Automattic\Jetpack\Flow\Flow_Check
 * @covers \Automattic\Jetpack\Flow\Engine
 */
#[CoversClass( Permissions::class )]
#[CoversClass( Flow_Check::class )]
#[CoversClass( Engine::class )]
class Permissions_Test extends BaseTestCase {

	/**
	 * Administrator who saves the flows.
	 *
	 * @var int
	 */
	private $owner;

	/**
	 * Start as an administrator.
	 *
	 * @before
	 */
	#[\PHPUnit\Framework\Attributes\Before]
	public function set_up_owner() {
		Flow_Post_Type::register();
		Run_Store::register();
		$this->owner = wp_insert_user(
			array(
				'user_login' => uniqid( 'owner' ),
				'user_pass'  => 'x',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $this->owner );
	}

	/**
	 * Take a capability away from everyone.
	 *
	 * @param string $capability Capability.
	 */
	private static function deny( $capability ) {
		add_filter( 'user_has_cap', static fn( $all ) => array( $capability => false ) + $all );
	}

	/**
	 * Steps, and a capability that each one needs or, last, does not.
	 *
	 * @return array
	 */
	public static function provide_steps() {
		return array(
			'draft post'         => array( 'create_draft', array(), 'edit_posts', true ),
			'draft page'         => array( 'create_draft_page', array(), 'edit_pages', true ),
			'published episode'  => array( 'podcast_create_episode', array( 'status' => 'publish' ), 'publish_posts', true ),
			'draft episode'      => array( 'podcast_create_episode', array( 'status' => 'draft' ), 'publish_posts', false ),
			'media'              => array( 'add_media', array(), 'upload_files', true ),
			'AI image'           => array( 'ai_generate_image', array(), 'upload_files', true ),
			'reply'              => array( 'reply_to_comment', array(), 'moderate_comments', true ),
			'response to trash'  => array( 'update_form_response', array( 'change' => 'trash' ), 'delete_others_pages', true ),
			'response as read'   => array( 'update_form_response', array( 'change' => 'read' ), 'delete_others_pages', false ),
			'read responses'     => array( 'collect_items', array( 'source' => 'form_responses' ), 'edit_pages', true ),
			'read a type'        => array(
				'collect_items',
				array(
					'source'    => 'custom',
					'post_type' => 'page',
				),
				'read_private_pages',
				true,
			),
			'read public posts'  => array( 'collect_items', array( 'source' => 'posts' ), 'edit_posts', false ),
			'send to an address' => array( 'webhook', array(), 'edit_posts', false ),
		);
	}

	/**
	 * Each action needs the capability for the same work by hand, and no more.
	 *
	 * @dataProvider provide_steps
	 * @param string $type       Action ID.
	 * @param array  $config     Config.
	 * @param string $capability Capability taken away.
	 * @param bool   $needed     Whether the step needs it.
	 */
	#[DataProvider( 'provide_steps' )]
	public function test_steps_need_the_capability_for_the_same_work( $type, $config, $capability, $needed ) {
		$step = compact( 'type', 'config' );
		$this->assertSame( '', Permissions::missing( $step, $this->owner ) );

		self::deny( $capability );
		$this->assertSame( $needed ? $capability : '', Permissions::missing( $step, $this->owner ) );
	}

	/**
	 * The owner may lose a permission long after saving, when only the run itself can notice.
	 */
	public function test_flow_stops_when_its_owner_loses_the_permission() {
		$definition = array(
			'name'     => 'Test',
			'enabled'  => true,
			'triggers' => array( 'schedule_daily' ),
			'steps'    => array(
				array(
					'type'   => 'create_draft',
					'config' => array( 'title' => 'Not allowed' ),
				),
			),
		);
		$flow       = Flow_Store::save( $definition );
		$this->assertTrue( $flow['enabled'] );

		self::deny( 'edit_posts' );
		$result = Engine::run_step( $flow['steps'][0], array(), $flow['owner'] );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'not_allowed', $result->get_error_code() );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'post_status' => 'draft',
					'title'       => 'Not allowed',
				)
			)
		);
		$this->assertStringContainsString( 'edit_posts', Flow_Check::with_problems( array( $flow ) )[0]['problem'] );

		$this->assertFalse( Flow_Store::save( $definition )['enabled'] );
		Flow_Store::set_enabled( $flow['id'], false );
		$this->assertInstanceOf( \WP_Error::class, Flow_Store::set_enabled( $flow['id'], true ) );
	}

	/**
	 * Core's own APIs, such as XML-RPC, reach any post type that only has the capabilities of posts.
	 *
	 * @dataProvider provide_post_types
	 * @param string $post_type Post type.
	 */
	#[DataProvider( 'provide_post_types' )]
	public function test_editors_cannot_reach_flows_runs_or_connections( $post_type ) {
		Connections\Connection_Store::register();
		$editor = $this->editor();
		$type   = get_post_type_object( $post_type );
		$id     = wp_insert_post(
			array(
				'post_type'   => $post_type,
				'post_title'  => 'x',
				'post_author' => $editor,
			)
		);
		foreach ( array( 'read_post', 'edit_post', 'delete_post' ) as $capability ) {
			$this->assertFalse( user_can( $editor, $capability, $id ), $capability );
			$this->assertTrue( user_can( $this->owner, $capability, $id ), $capability );
		}
		foreach ( array( 'create_posts', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts' ) as $capability ) {
			$this->assertFalse( user_can( $editor, $type->cap->$capability ), $capability );
		}
	}

	/**
	 * Export files get shared, and flows hold secret addresses.
	 *
	 * @dataProvider provide_post_types
	 * @param string $post_type Post type.
	 */
	#[DataProvider( 'provide_post_types' )]
	public function test_stays_out_of_content_exports( $post_type ) {
		Connections\Connection_Store::register();
		$this->assertNotContains( $post_type, get_post_types( array( 'can_export' => true ) ) );
	}

	/**
	 * Flow's own post types.
	 *
	 * @return array
	 */
	public static function provide_post_types() {
		return array(
			'flows'       => array( Flow_Post_Type::POST_TYPE ),
			'runs'        => array( Run_Store::POST_TYPE ),
			'connections' => array( Connections\Connection_Store::POST_TYPE ),
		);
	}

	/**
	 * Every route is for administrators, except the addresses that carry a secret of their own.
	 */
	public function test_editors_cannot_use_the_rest_api() {
		REST_Controller::init();
		Connections\Connections_Controller::init();
		$with_secret = array( '/hooks/', '/services/hook/', '/connections/hook/', '/events/' );
		wp_set_current_user( $this->editor() );

		$checked = 0;
		foreach ( rest_get_server()->get_routes( REST_Controller::API_NAMESPACE ) as $route => $handlers ) {
			if ( '/' . REST_Controller::API_NAMESPACE === $route || array_filter( $with_secret, static fn( $part ) => false !== strpos( $route, $part ) ) ) {
				continue;
			}
			foreach ( $handlers as $handler ) {
				$this->assertNotTrue( call_user_func( $handler['permission_callback'], new \WP_REST_Request() ), $route );
				++$checked;
			}
		}
		$this->assertGreaterThan( 20, $checked );
	}

	/**
	 * Someone who may edit everyone's posts, but not manage the site.
	 *
	 * @return int User ID.
	 */
	private function editor() {
		return wp_insert_user(
			array(
				'user_login' => uniqid( 'editor' ),
				'user_pass'  => 'x',
				'role'       => 'editor',
			)
		);
	}

	/**
	 * Actions added with a filter can ask for a capability too.
	 */
	public function test_added_actions_can_name_a_capability() {
		self::deny( 'edit_theme_options' );
		$step = array( 'type' => 'acme' );
		$this->assertSame( 'edit_theme_options', Permissions::missing( $step, $this->owner, array( 'capability' => 'edit_theme_options' ) ) );
	}
}
