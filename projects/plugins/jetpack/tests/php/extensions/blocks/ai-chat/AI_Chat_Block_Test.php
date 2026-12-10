<?php
/**
 * AI Chat block tests.
 *
 * Locks down the registration gates: connection (or WordPress.com Simple) and
 * the jetpack_ai_enabled master filter, including the master option that backs
 * it.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Blocks;
use Automattic\Jetpack\Extensions\AIChat;
use Automattic\Jetpack\Search\Plan;

require_once JETPACK__PLUGIN_DIR . '/extensions/blocks/ai-chat/ai-chat.php';

/**
 * AI Chat block tests.
 */
class AI_Chat_Block_Test extends \WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use \Activates_Ai_Module;
	use \Reads_Block_Availability;

	const BLOCK_NAME = 'jetpack/ai-chat';

	/**
	 * The block registration present before the test, if any.
	 *
	 * @var WP_Block_Type|null
	 */
	private $registered_block;

	/**
	 * Set up before each test.
	 */
	public function set_up() {
		parent::set_up();

		Jetpack_Gutenberg::reset();
		add_filter( 'jetpack_offline_mode', '__return_false' );
		$this->simulate_connected_owner();
		// Off-Simple the `ai` module is the AI master switch; activate it so the
		// jetpack_ai_enabled gate reads on.
		$this->activate_ai_module_for_test();

		$this->registered_block = WP_Block_Type_Registry::get_instance()->get_registered( self::BLOCK_NAME );
		if ( $this->registered_block ) {
			unregister_block_type( self::BLOCK_NAME );
		}
	}

	/**
	 * Tear down after each test.
	 */
	public function tear_down() {
		if ( Blocks::is_registered( self::BLOCK_NAME ) ) {
			unregister_block_type( self::BLOCK_NAME );
		}
		if ( $this->registered_block ) {
			WP_Block_Type_Registry::get_instance()->register( $this->registered_block );
		}

		$this->deactivate_ai_module_for_test();
		unset( $_SERVER['A8C_PROXIED_REQUEST'] );
		remove_filter( 'jetpack_ai_enabled', '__return_false' );
		remove_filter( 'wp_supports_ai', '__return_false' );
		remove_filter( 'jetpack_offline_mode', '__return_false' );
		delete_option( 'jetpack_ai_enabled' );
		$this->disconnect_owner();
		delete_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY );
		remove_filter( 'pre_http_request', array( $this, 'fail_on_http_request' ) );
		wp_deregister_script( 'jetpack-block-ai-chat' );
		Jetpack_Gutenberg::reset();

		parent::tear_down();
	}

	/**
	 * Simulate a connected Jetpack owner so the connection gate passes.
	 */
	private function simulate_connected_owner() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		\Jetpack_Options::update_option( 'master_user', $user_id );
		\Jetpack_Options::update_option( 'user_tokens', array( $user_id => 'token.secret.' . $user_id ) );
		( new \Automattic\Jetpack\Connection\Manager( 'jetpack' ) )->reset_connection_status();
	}

	/**
	 * Drop the simulated connection so the connection gate fails.
	 */
	private function disconnect_owner() {
		\Jetpack_Options::delete_option( array( 'master_user', 'user_tokens', 'id', 'blog_token' ) );
		( new \Automattic\Jetpack\Connection\Manager( 'jetpack' ) )->reset_connection_status();
	}

	/**
	 * Fail if rendering the block tries to fetch plan data.
	 */
	public function fail_on_http_request() {
		$this->fail( 'Rendering AI Chat must not request plan data.' );
	}

	/**
	 * Registered on a connected site with default settings.
	 */
	public function test_registers_when_connected_and_enabled() {
		AIChat\register_block();

		$this->assertTrue( Blocks::is_registered( self::BLOCK_NAME ) );
	}

	/**
	 * The jetpack_ai_enabled master filter keeps the block registered, so its
	 * render callback still runs, but reports it to the editor as off.
	 */
	public function test_registered_but_unavailable_when_ai_disabled() {
		add_filter( 'jetpack_ai_enabled', '__return_false' );

		AIChat\register_block();

		$this->assertTrue( Blocks::is_registered( self::BLOCK_NAME ) );

		$availability = $this->get_block_availability( 'ai-chat' );
		$this->assertFalse( $availability['available'] );
		$this->assertSame( 'ai_disabled', $availability['unavailable_reason'] );

		$html = do_blocks( '<!-- wp:jetpack/ai-chat --><div class="wp-block-jetpack-ai-chat"></div><!-- /wp:jetpack/ai-chat -->' );
		$this->assertSame( '', trim( $html ) );
	}

	/**
	 * The AI master switch keeps saved blocks available to the editor.
	 */
	public function test_reports_disabled_when_master_option_off() {
		// Off-Simple the master is the `ai` module; turn it off there.
		$this->force_master_enforcement_for_test();
		$this->deactivate_ai_module_for_test();

		AIChat\register_block();

		$this->assertTrue( Blocks::is_registered( self::BLOCK_NAME ) );

		$availability = $this->get_block_availability( 'ai-chat' );
		$this->assertFalse( $availability['available'] );
		$this->assertSame( 'ai_disabled', $availability['unavailable_reason'] );
	}

	/**
	 * Host restrictions show the disabled placeholder.
	 */
	public function test_reports_unavailable_when_host_disallows_ai() {
		add_filter( 'wp_supports_ai', '__return_false' );

		AIChat\register_block();

		$this->assertTrue( Blocks::is_registered( self::BLOCK_NAME ) );
		$availability = $this->get_block_availability( 'ai-chat' );
		$this->assertFalse( $availability['available'] );
		$this->assertSame( 'ai_disabled', $availability['unavailable_reason'] );
		$this->assertSame( '', AIChat\load_assets( array() ) );
	}

	/**
	 * With AI on, the front end gets the chat container the view script mounts into.
	 */
	public function test_renders_container_when_ai_enabled() {
		AIChat\register_block();

		$html = do_blocks( '<!-- wp:jetpack/ai-chat --><div class="wp-block-jetpack-ai-chat"></div><!-- /wp:jetpack/ai-chat -->' );

		$this->assertStringContainsString( 'id="jetpack-ai-chat-', $html );
	}

	/**
	 * The blog identity reaches the view script as script data keyed to the container, not as markup.
	 */
	public function test_passes_blog_identity_as_script_data() {
		\Jetpack_Options::update_option( 'id', 1234 );
		wp_register_script( 'jetpack-block-ai-chat', 'https://example.com/view.js', array(), '1', array( 'strategy' => 'defer' ) );

		$html = AIChat\load_assets( array() );

		$this->assertSame( 1, preg_match( '/^<div class="[^"]*" id="(jetpack-ai-chat-[A-Za-z0-9]{12})"><\/div>$/', $html, $matches ) );
		$data = implode( '', wp_scripts()->get_data( 'jetpack-block-ai-chat', 'before' ) );
		$this->assertStringContainsString( 'Jetpack_AIChatBlockInstances[ "' . $matches[1] . '" ]', $data );
		$this->assertStringContainsString( '"blogId":1234,"blogType":"jetpack"', $data );
	}

	/**
	 * A disconnected, non-Simple site does not register the block.
	 */
	public function test_not_registered_when_disconnected() {
		$this->disconnect_owner();

		AIChat\register_block();

		$this->assertFalse( Blocks::is_registered( self::BLOCK_NAME ) );

		$availability = $this->get_block_availability( 'ai-chat' );
		$this->assertFalse( $availability['available'] );
		$this->assertSame( 'missing_module', $availability['unavailable_reason'] );
	}

	/**
	 * Published blocks still render on free plans; the editor shows the
	 * upgrade prompt for authors.
	 */
	public function test_load_assets_renders_on_free_plan() {
		update_option(
			Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY,
			array(
				'supports_instant_search' => true,
				'effective_subscription'  => array( 'product_slug' => Plan::JETPACK_SEARCH_FREE_PRODUCT_SLUG ),
			)
		);

		$this->assertStringContainsString( 'id="jetpack-ai-chat-', AIChat\load_assets( array() ) );
	}

	/**
	 * A missing plan option must not cause a front-end plan request.
	 */
	public function test_load_assets_renders_without_plan_info() {
		delete_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY );
		add_filter( 'pre_http_request', array( $this, 'fail_on_http_request' ) );

		$this->assertStringContainsString( 'id="jetpack-ai-chat-', AIChat\load_assets( array() ) );
	}
}
