<?php
/**
 * Tests for deferring block registration until a block is about to render.
 *
 * @package automattic/jetpack-blocks
 */

namespace Automattic\Jetpack;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class Blocks_Deferred_Registration_Test
 *
 * @covers \Automattic\Jetpack\Blocks
 */
#[CoversClass( Blocks::class )]
class Blocks_Deferred_Registration_Test extends TestCase {

	/**
	 * Turn deferral on for each test.
	 */
	public function setUp(): void {
		parent::setUp();
		// Deferral is only possible during startup, which is over by the time tests run.
		unset( $GLOBALS['wp_actions']['wp_loaded'] );
		Blocks::defer_registration();
	}

	/**
	 * Leave no block or deferral behind.
	 */
	public function tearDown(): void {
		Blocks::register_deferred_blocks();
		foreach ( array( 'jetpack/pear', 'jetpack/plum' ) as $name ) {
			if ( Blocks::is_registered( $name ) ) {
				unregister_block_type( $name );
			}
		}
		parent::tearDown();
	}

	/**
	 * Register a test block that prints its own name.
	 *
	 * @param string $name Block name.
	 * @param array  $args Extra registration arguments.
	 */
	private function add_block( $name, $args = array() ) {
		Blocks::jetpack_register_block(
			$name,
			$args + array(
				'render_callback' => function ( $attributes, $content ) use ( $name ) {
					return "[$name]$content";
				},
			)
		);
	}

	/**
	 * A deferred block stays out of core's registry, which is what makes it free.
	 */
	public function test_block_is_not_registered_until_needed() {
		$this->add_block( 'jetpack/pear' );

		$this->assertFalse( Blocks::is_registered( 'jetpack/pear' ) );
	}

	/**
	 * Jetpack loads some blocks' files only while rendering them. Those register at once, because they
	 * arrive after the filter that registers deferred blocks has run.
	 */
	public function test_block_added_after_startup_registers_at_once() {
		$this->add_block( 'jetpack/plum' );
		do_action( 'wp_loaded' );
		$this->add_block( 'jetpack/pear' );

		$this->assertTrue( Blocks::is_registered( 'jetpack/pear' ) );
		$this->assertFalse( Blocks::is_registered( 'jetpack/plum' ) );
		$this->assertSame( '[jetpack/plum]', do_blocks( '<!-- wp:jetpack/plum /-->' ) );
	}

	/**
	 * Once startup is over, asking to defer does nothing.
	 */
	public function test_cannot_defer_after_startup() {
		do_action( 'wp_loaded' );
		Blocks::defer_registration();
		$this->add_block( 'jetpack/pear' );

		$this->assertTrue( Blocks::is_registered( 'jetpack/pear' ) );
	}

	/**
	 * Rendering a page that contains the block prints the block.
	 */
	public function test_block_renders_when_present_in_content() {
		$this->add_block( 'jetpack/pear' );

		$this->assertSame( '[jetpack/pear]', do_blocks( '<!-- wp:jetpack/pear /-->' ) );
	}

	/**
	 * Core builds inner blocks before their own filters run, so they must be registered with their parent.
	 */
	public function test_nested_blocks_render() {
		$this->add_block( 'jetpack/pear' );
		$this->add_block( 'jetpack/plum' );

		$html = do_blocks( '<!-- wp:group --><div><!-- wp:jetpack/pear --><!-- wp:jetpack/plum /--><!-- /wp:jetpack/pear --></div><!-- /wp:group -->' );

		$this->assertStringContainsString( '[jetpack/pear][jetpack/plum]', $html );
	}

	/**
	 * Only the blocks on the page are registered.
	 */
	public function test_other_blocks_stay_deferred() {
		$this->add_block( 'jetpack/pear' );
		$this->add_block( 'jetpack/plum' );

		do_blocks( '<!-- wp:jetpack/pear /-->' );

		$this->assertFalse( Blocks::is_registered( 'jetpack/plum' ) );
	}

	/**
	 * E-mail renderers read this callback from the registry without rendering the block first.
	 */
	public function test_block_with_email_callback_is_registered_at_once() {
		$this->add_block( 'jetpack/pear', array( 'render_email_callback' => '__return_empty_string' ) );

		$this->assertTrue( Blocks::is_registered( 'jetpack/pear' ) );
	}

	/**
	 * Code that needs the whole registry can ask for it.
	 */
	public function test_register_deferred_blocks_registers_everything_and_ends_deferral() {
		$this->add_block( 'jetpack/pear' );

		Blocks::register_deferred_blocks();
		$this->add_block( 'jetpack/plum' );

		$this->assertTrue( Blocks::is_registered( 'jetpack/pear' ) );
		$this->assertTrue( Blocks::is_registered( 'jetpack/plum' ) );
	}

	/**
	 * Classic themes print global styles before the content renders, so blocks in raw content can be registered early.
	 */
	public function test_register_deferred_blocks_in_content() {
		$this->add_block( 'jetpack/pear' );
		$this->add_block( 'jetpack/plum' );

		Blocks::register_deferred_blocks_in_content( '<p>Hi</p><!-- wp:jetpack/pear {"a":1} /-->' );

		$this->assertTrue( Blocks::is_registered( 'jetpack/pear' ) );
		$this->assertFalse( Blocks::is_registered( 'jetpack/plum' ) );
	}

	/**
	 * As without deferral, the first registration of a name wins.
	 */
	public function test_second_registration_of_a_deferred_name_is_ignored() {
		$this->add_block( 'jetpack/pear' );
		Blocks::jetpack_register_block( 'jetpack/pear', array( 'render_callback' => '__return_empty_string' ) );

		$this->assertSame( '[jetpack/pear]', do_blocks( '<!-- wp:jetpack/pear /-->' ) );
	}

	/**
	 * A front-end page that opens a block editor, or answers a REST request, needs the complete list.
	 *
	 * @dataProvider provide_hooks_that_need_every_block
	 *
	 * @param string $hook Hook that runs before the list of blocks is read.
	 */
	#[DataProvider( 'provide_hooks_that_need_every_block' )]
	public function test_editors_and_rest_requests_get_every_block( $hook ) {
		$this->add_block( 'jetpack/pear' );

		$this->assertSame( PHP_INT_MIN, has_action( $hook, array( Blocks::class, 'register_deferred_blocks' ) ) );
	}

	/**
	 * Data provider for test_editors_and_rest_requests_get_every_block().
	 *
	 * @return array
	 */
	public static function provide_hooks_that_need_every_block() {
		return array(
			array( 'enqueue_block_editor_assets' ),
			array( 'rest_api_init' ),
		);
	}

	/**
	 * Blocks in the posts being shown are registered before global styles print.
	 */
	public function test_blocks_in_queried_posts_are_registered_before_styles() {
		global $wp_query;
		$this->add_block( 'jetpack/pear' );
		$saved           = $wp_query;
		$wp_query        = new \WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_query->posts = array( new \WP_Post( (object) array( 'post_content' => '<!-- wp:jetpack/pear /-->' ) ) );

		Blocks::register_deferred_blocks_in_queried_posts();
		$wp_query = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertTrue( Blocks::is_registered( 'jetpack/pear' ) );
	}
}
