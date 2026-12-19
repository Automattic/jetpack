<?php
/**
 * Tests for the WordPress.com Agents Manager gates.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-agents-manager/wpcom-agents-manager.php';

/**
 * Test class for the wpcom-agents-manager feature.
 */
class WPCOM_Agents_Manager_Test extends \WorDBless\BaseTestCase {

	/**
	 * Tear down.
	 */
	public function tear_down() {
		delete_option( 'big_sky_enable' );
		delete_option( 'jetpack_active_plan' );
		$reset_plan_cache = Closure::bind(
			/** @phan-closure-scope \Automattic\Jetpack\Current_Plan */
			static function () {
				// An empty array is a cache miss for Current_Plan::get().
				self::$active_plan_cache = array();
			},
			null,
			Current_Plan::class
		);
		$reset_plan_cache();
		Constants::clear_constants();
		delete_transient( 'wpcom_agents_everywhere' );
		remove_all_filters( 'pre_http_request' );
		set_current_screen( 'front' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * The feature answers the Agents Manager block-editor filter.
	 */
	public function test_hooks_the_block_editor_filter() {
		$this->assertSame(
			10,
			has_filter( 'agents_manager_enabled_in_block_editor', 'wpcom_agents_manager_enable_in_block_editor' )
		);
	}

	/**
	 * A true from an earlier filter is preserved even when the WordPress Agent is off.
	 */
	public function test_preserves_an_earlier_true() {
		$this->assertTrue( wpcom_agents_manager_enable_in_block_editor( true ) );
	}

	/**
	 * Off Simple, without the option WordPress.com writes when the WordPress
	 * Agent is switched on, the filter stays false.
	 */
	public function test_stays_false_without_the_wordpress_agent() {
		$this->assertFalse( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * Off Simple, the option written by WordPress.com decides.
	 */
	public function test_enabled_by_the_option_off_simple() {
		update_option( 'big_sky_enable', '1' );
		Current_Plan::update_from_site_record(
			array(
				'plan' => array(
					'product_slug' => 'jetpack_personal',
					'features'     => array( 'active' => array( 'big-sky' ) ),
				),
			)
		);

		$this->assertTrue( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * On Simple, the platform's big_sky_is_enabled() decides.
	 *
	 * The stub is evaluated into the global namespace, so the test runs in its
	 * own process. Brain Monkey can't redefine it because the function does not
	 * exist when Patchwork loads.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_enabled_when_the_platform_reports_big_sky_enabled() {
		eval( 'function big_sky_is_enabled() { return true; } function big_sky_is_available_for_site() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged,MediaWiki.Usage.ForbiddenFunctions.eval

		$this->assertTrue( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * On Simple, the platform saying no wins even though the option defaults to on.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_stays_false_when_the_platform_reports_big_sky_disabled() {
		eval( 'function big_sky_is_enabled() { return false; } function big_sky_is_available_for_site() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged,MediaWiki.Usage.ForbiddenFunctions.eval

		$this->assertFalse( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * On Simple, the admin's opt-out option wins over the site-level setting.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_big_sky_enable_option_switches_it_off_on_simple() {
		eval( 'function big_sky_is_enabled() { return true; } function big_sky_is_available_for_site() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged,MediaWiki.Usage.ForbiddenFunctions.eval

		update_option( 'big_sky_enable', '0' );

		$this->assertFalse( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * On Simple, a site downgraded to Free keeps the Big Sky sticker but has no plan, so the Agent is off.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_stays_false_on_simple_without_a_plan() {
		eval( 'function big_sky_is_enabled() { return true; } function big_sky_is_available_for_site() { return false; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged,MediaWiki.Usage.ForbiddenFunctions.eval

		$this->assertFalse( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * On Simple, a plan that grants Big Sky keeps the Agent on.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_enabled_on_simple_with_a_plan() {
		eval( 'function big_sky_is_enabled() { return true; } function big_sky_is_available_for_site() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged,MediaWiki.Usage.ForbiddenFunctions.eval

		$this->assertTrue( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * On Simple, a legacy Big Sky free-trial site has no plan but keeps the Agent.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_enabled_on_simple_for_a_free_trial_site() {
		eval( 'function big_sky_is_enabled() { return true; } function big_sky_is_available_for_site() { return false; } function has_blog_sticker( $sticker ) { return "big-sky-free-trial" === $sticker; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged,MediaWiki.Usage.ForbiddenFunctions.eval

		$this->assertTrue( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * Off Simple, the option alone is not enough: the site's plan must grant Big Sky.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_stays_false_off_simple_without_a_plan() {
		update_option( 'big_sky_enable', '1' );

		$this->assertFalse( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * Off Simple, the option plus a plan that grants Big Sky keeps the Agent on.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_enabled_off_simple_with_a_plan() {
		Current_Plan::update_from_site_record(
			array(
				'plan' => array(
					'product_slug' => 'jetpack_personal',
					'features'     => array( 'active' => array( 'big-sky' ) ),
				),
			)
		);

		update_option( 'big_sky_enable', '1' );

		$this->assertTrue( wpcom_agents_manager_enable_in_block_editor( false ) );
	}

	/**
	 * The feature answers the Agents Manager load filter after the other integrations.
	 */
	public function test_hooks_the_load_filter() {
		$this->assertSame(
			20,
			has_filter( 'agents_manager_should_load', 'wpcom_agents_manager_should_load_on_admin_screens' )
		);
	}

	/**
	 * A true from an earlier integration is kept, even while the experiment is off.
	 */
	public function test_should_load_preserves_an_earlier_true() {
		$this->assertTrue( wpcom_agents_manager_should_load_on_admin_screens( true ) );
	}

	/**
	 * While the experiment is on, a site with the WordPress Agent on loads the chat on admin screens.
	 */
	public function test_should_load_while_the_experiment_is_on() {
		set_current_screen( 'tools' );
		$this->log_in_as( 'author' );
		$this->turn_on_the_wordpress_agent();
		$this->switch_agents_everywhere( 'on' );

		$this->assertTrue( wpcom_agents_manager_should_load_on_admin_screens( false ) );
	}

	/**
	 * A site that turned the WordPress Agent off gets no chat, and never asks for the switch file.
	 */
	public function test_should_load_respects_the_wordpress_agent_setting() {
		set_current_screen( 'tools' );
		$this->log_in_as( 'author' );
		$this->turn_on_the_wordpress_agent();
		update_option( 'big_sky_enable', '0' );
		$requests = 0;
		add_filter(
			'pre_http_request',
			function () use ( &$requests ) {
				++$requests;
				return array( 'body' => '{ "enabled": true }' );
			}
		);

		$this->assertFalse( wpcom_agents_manager_should_load_on_admin_screens( false ) );
		$this->assertSame( 0, $requests );
	}

	/**
	 * While the experiment is off, the WordPress Agent alone doesn't load the chat.
	 */
	public function test_should_load_stays_off_while_the_experiment_is_off() {
		set_current_screen( 'tools' );
		$this->log_in_as( 'author' );
		$this->turn_on_the_wordpress_agent();
		$this->switch_agents_everywhere( 'off' );

		$this->assertFalse( wpcom_agents_manager_should_load_on_admin_screens( false ) );
	}

	/**
	 * Without the plan, no admin screen loads the chat.
	 */
	public function test_should_load_stays_off_without_the_plan() {
		set_current_screen( 'tools' );
		$this->log_in_as( 'author' );
		$this->switch_agents_everywhere( 'on' );
		update_option( 'big_sky_enable', '1' );

		$this->assertFalse( wpcom_agents_manager_should_load_on_admin_screens( false ) );
	}

	/**
	 * A user who can't edit posts can't get the chat's token, so gets no chat.
	 */
	public function test_should_load_stays_off_for_a_subscriber() {
		set_current_screen( 'tools' );
		$this->log_in_as( 'subscriber' );
		$this->turn_on_the_wordpress_agent();
		$this->switch_agents_everywhere( 'on' );

		$this->assertFalse( wpcom_agents_manager_should_load_on_admin_screens( false ) );
	}

	/**
	 * @dataProvider provide_closed_contexts
	 *
	 * @param string $screen       The current screen.
	 * @param bool   $block_editor Whether the screen is a block editor.
	 * @param bool   $iframe       Whether the screen renders inside an iframe.
	 */
	#[DataProvider( 'provide_closed_contexts' )]
	public function test_should_load_stays_off( $screen, $block_editor, $iframe = false ) {
		set_current_screen( $screen );
		get_current_screen()->is_block_editor( $block_editor );
		if ( $iframe ) {
			Constants::set_constant( 'IFRAME_REQUEST', true );
		}
		$this->log_in_as( 'author' );
		$this->turn_on_the_wordpress_agent();
		$this->switch_agents_everywhere( 'on' );

		$this->assertFalse( wpcom_agents_manager_should_load_on_admin_screens( false ) );
	}

	/**
	 * Data provider for test_should_load_stays_off.
	 *
	 * @return array
	 */
	public static function provide_closed_contexts() {
		return array(
			'iframed screen' => array( 'media-upload', false, true ),
			'site editor'    => array( 'site-editor', true ),
			'block widgets'  => array( 'widgets', true ),
			'classic editor' => array( 'post', false ),
		);
	}

	/**
	 * Off Simple, the switch file is fetched once and its answer is cached, failures included.
	 *
	 * @dataProvider provide_switch_responses
	 *
	 * @param array|WP_Error $response The response for the switch file.
	 * @param bool           $is_on    Whether it turns the experiment on.
	 */
	#[DataProvider( 'provide_switch_responses' )]
	public function test_the_switch_off_simple( $response, $is_on ) {
		$urls = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $response, &$urls ) {
				$urls[] = $url;
				return $response;
			},
			10,
			3
		);

		$first  = wpcom_is_agents_everywhere_on();
		$second = wpcom_is_agents_everywhere_on();

		$this->assertSame( $is_on, $first );
		$this->assertSame( $is_on, $second );
		$this->assertSame( array( 'https://widgets.wp.com/agents-everywhere.json' ), $urls );
	}

	/**
	 * Data provider for test_the_switch_off_simple.
	 *
	 * @return array
	 */
	public static function provide_switch_responses() {
		return array(
			'enabled'     => array( array( 'body' => '{ "enabled": true }' ), true ),
			'disabled'    => array( array( 'body' => '{ "enabled": false }' ), false ),
			'missing'     => array( array( 'body' => 'No input file specified.' ), false ),
			'unreachable' => array( new WP_Error( 'http_request_failed' ), false ),
		);
	}

	/**
	 * On Simple, the switch file on disk decides right away, with no request and no cache.
	 */
	public function test_the_switch_on_simple() {
		Constants::set_constant( 'IS_WPCOM', true );
		$file = ABSPATH . 'widgets.wp.com/agents-everywhere.json';
		mkdir( dirname( $file ) );

		file_put_contents( $file, '{ "enabled": true }' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$with_the_file = wpcom_is_agents_everywhere_on();

		unlink( $file );
		rmdir( dirname( $file ) );
		$without_the_file = wpcom_is_agents_everywhere_on();

		$this->assertTrue( $with_the_file );
		$this->assertFalse( $without_the_file );
	}

	/**
	 * The chat's node is marked for Calypso only while the experiment and the WordPress Agent are on, and keeps its own class.
	 *
	 * @dataProvider provide_node_classes
	 *
	 * @param string $state   The state of the experiment.
	 * @param string $setting The WordPress Agent setting.
	 * @param string $class   The node's expected class.
	 */
	#[DataProvider( 'provide_node_classes' )]
	public function test_marks_the_chat_node( $state, $setting, $class ) {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$this->log_in_as( 'author' );
		$this->turn_on_the_wordpress_agent();
		update_option( 'big_sky_enable', $setting );
		$this->switch_agents_everywhere( $state );
		$admin_bar = new WP_Admin_Bar();
		$admin_bar->add_node(
			array(
				'id'    => 'agents-manager-ai-chat',
				'title' => 'Agent',
				'meta'  => array( 'class' => 'is-chat-visible' ),
			)
		);

		wpcom_mark_agents_everywhere_node( $admin_bar );

		$node = $admin_bar->get_node( 'agents-manager-ai-chat' );
		$this->assertSame( 'Agent', $node->title );
		$this->assertSame( $class, $node->meta['class'] );
	}

	/**
	 * Data provider for test_marks_the_chat_node.
	 *
	 * @return array
	 */
	public static function provide_node_classes() {
		return array(
			'both on'        => array( 'on', '1', 'is-chat-visible is-agents-everywhere' ),
			'experiment off' => array( 'off', '1', 'is-chat-visible' ),
			'agent off'      => array( 'on', '0', 'is-chat-visible' ),
		);
	}

	/**
	 * Without the chat's node, marking adds nothing.
	 */
	public function test_marking_does_not_add_the_chat_node() {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$this->log_in_as( 'author' );
		$this->turn_on_the_wordpress_agent();
		$this->switch_agents_everywhere( 'on' );
		$admin_bar = new WP_Admin_Bar();

		wpcom_mark_agents_everywhere_node( $admin_bar );

		$this->assertNull( $admin_bar->get_node( 'agents-manager-ai-chat' ) );
	}

	/**
	 * Turn the Agents Everywhere experiment on or off through the cached switch.
	 *
	 * @param string $state Either `on` or `off`.
	 */
	private function switch_agents_everywhere( $state ) {
		set_transient( 'wpcom_agents_everywhere', $state );
	}

	/**
	 * Log in as a new user with the given role.
	 *
	 * @param string $role The user's role.
	 */
	private function log_in_as( $role ) {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => "wpcom_agents_manager_{$role}",
					'user_pass'  => 'password',
					'role'       => $role,
				)
			)
		);
	}

	/**
	 * Turn the WordPress Agent on, with a plan that includes it, the way they're recorded off Simple.
	 */
	private function turn_on_the_wordpress_agent() {
		update_option( 'big_sky_enable', '1' );
		Current_Plan::update_from_site_record(
			array(
				'plan' => array(
					'product_slug' => 'jetpack_personal',
					'features'     => array( 'active' => array( 'big-sky' ) ),
				),
			)
		);
	}
}
