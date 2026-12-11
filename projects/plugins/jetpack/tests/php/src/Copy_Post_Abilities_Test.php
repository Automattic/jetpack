<?php
/**
 * Tests for the Copy_Post_Abilities Registrar subclass.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Plugin\Abilities\Copy_Post_Abilities;
use Automattic\Jetpack\WP_Abilities\Registrar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'modules/copy-post.php';

/**
 * Tests for the Copy_Post_Abilities registrar.
 *
 * @covers \Automattic\Jetpack\Plugin\Abilities\Copy_Post_Abilities
 */
#[CoversClass( Copy_Post_Abilities::class )]
class Copy_Post_Abilities_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const ABILITY = 'jetpack-copy-post/copy-post';

	/**
	 * Test setup.
	 */
	public function set_up() {
		parent::set_up();

		$this->reset_registry_state();
		// The test bootstrap turns abilities off.
		add_filter( 'jetpack_wp_abilities_enabled', '__return_true' );
		Copy_Post_Abilities::init();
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
	 * Unregister this registrar's ability and category so each test registers them fresh.
	 */
	private function reset_registry_state() {
		if ( wp_has_ability( self::ABILITY ) ) {
			wp_unregister_ability( self::ABILITY );
		}
		if ( wp_has_ability_category( Copy_Post_Abilities::get_category_slug() ) ) {
			wp_unregister_ability_category( Copy_Post_Abilities::get_category_slug() );
		}
	}

	/**
	 * The module file wires the registrar, so it registers only while Copy Post is on.
	 */
	public function test_module_file_wires_the_registrar() {
		$this->assertStringContainsString(
			'Copy_Post_Abilities::init()',
			file_get_contents( JETPACK__PLUGIN_DIR . 'modules/copy-post.php' )
		);
		$this->assertStringNotContainsString(
			'Copy_Post_Abilities::init()',
			file_get_contents( JETPACK__PLUGIN_DIR . 'class.jetpack.php' )
		);
	}

	/**
	 * Clients read the annotations to decide on approval and the REST method, so they must describe a repeatable, non-destructive write.
	 */
	public function test_registers_a_public_write_ability() {
		$ability = wp_get_ability( self::ABILITY );
		$this->assertNotNull( $ability );
		$this->assertSame( 'jetpack-copy-post', $ability->get_category() );

		$meta = $ability->get_meta();
		$this->assertSame(
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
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
	 * Permission cases, matching the Copy link in the Posts list.
	 *
	 * @return array[] Role of the current user, whose post it is ("self", "other", or "missing" for an unknown ID), post type, expected result.
	 */
	public static function provide_permission_cases() {
		return array(
			'editor copying another user\'s post' => array( 'editor', 'other', 'post', true ),
			'author copying their own post'       => array( 'author', 'self', 'post', true ),
			'author copying another user\'s post' => array( 'author', 'other', 'post', false ),
			'author copying their own page'       => array( 'author', 'self', 'page', false ),
			'logged-out visitor'                  => array( '', 'other', 'post', false ),
			'author with an unknown post ID'      => array( 'author', 'missing', 'post', true ),
			'subscriber with an unknown post ID'  => array( 'subscriber', 'missing', 'post', false ),
		);
	}

	/**
	 * The permission check gets the input, so it can check the source post.
	 *
	 * @dataProvider provide_permission_cases
	 *
	 * @param string $role      Role of the current user, or '' for a logged-out visitor.
	 * @param string $owner     Whose post it is: "self", "other", or "missing" for an unknown ID.
	 * @param string $post_type Post type of the source post.
	 * @param bool   $expected  Whether the user may copy it.
	 */
	#[DataProvider( 'provide_permission_cases' )]
	public function test_permission( $role, $owner, $post_type, $expected ) {
		$user_id = '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) );
		$post_id = PHP_INT_MAX;
		if ( 'missing' !== $owner ) {
			$post_id = self::factory()->post->create(
				array(
					'post_type'   => $post_type,
					'post_status' => 'publish',
					'post_author' => 'self' === $owner ? $user_id : self::factory()->user->create( array( 'role' => 'editor' ) ),
				)
			);
		}
		wp_set_current_user( $user_id );

		$this->assertSame( $expected, wp_get_ability( self::ABILITY )->check_permissions( array( 'post_id' => $post_id ) ) );
	}

	/**
	 * Title inputs and the title the copy gets.
	 *
	 * @return array[] Title input, or null to leave it out; expected title of the copy.
	 */
	public static function provide_titles() {
		return array(
			'without a title'  => array( null, 'About' ),
			'with a blank one' => array( '  ', 'About' ),
			'with a new title' => array( 'About (new)', 'About (new)' ),
		);
	}

	/**
	 * Copying returns the new draft, named as asked.
	 *
	 * @dataProvider provide_titles
	 *
	 * @param string|null $title          Title input, or null to leave it out.
	 * @param string      $expected_title Expected title of the copy.
	 */
	#[DataProvider( 'provide_titles' )]
	public function test_copy_post_returns_the_new_draft( $title, $expected_title ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'About',
				'post_status' => 'publish',
			)
		);

		$input = array( 'post_id' => $page_id );
		if ( null !== $title ) {
			$input['title'] = $title;
		}
		$result = wp_get_ability( self::ABILITY )->execute( $input );

		$this->assertIsArray( $result );
		$this->assertSame(
			array(
				'post_id'   => $result['post_id'],
				'post_type' => 'page',
				'title'     => $expected_title,
				'edit_url'  => get_edit_post_link( $result['post_id'], 'raw' ),
			),
			$result
		);
		$this->assertSame( 'draft', get_post_status( $result['post_id'] ) );
	}

	/**
	 * Inputs the ability refuses, with the error code that tells the agent why.
	 *
	 * @return array[] Post type of the source, or null for an unknown ID; expected error code and HTTP status.
	 */
	public static function provide_refused_inputs() {
		return array(
			'unknown post ID'       => array( null, 'jetpack_copy_post_invalid_post_id', 404 ),
			'unsupported post type' => array( 'wp_block', 'jetpack_copy_post_invalid_post_type', 400 ),
		);
	}

	/**
	 * A post that can't be copied returns an error code that tells the agent why.
	 *
	 * @dataProvider provide_refused_inputs
	 *
	 * @param string|null $post_type       Post type of the source, or null for an unknown ID.
	 * @param string      $expected_code   Expected error code.
	 * @param int         $expected_status Expected HTTP status.
	 */
	#[DataProvider( 'provide_refused_inputs' )]
	public function test_copy_post_refuses( $post_type, $expected_code, $expected_status ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = null === $post_type ? PHP_INT_MAX : self::factory()->post->create( array( 'post_type' => $post_type ) );

		$result = wp_get_ability( self::ABILITY )->execute( array( 'post_id' => $post_id ) );

		$this->assertWPError( $result );
		$this->assertSame( $expected_code, $result->get_error_code() );
		$this->assertSame( array( 'status' => $expected_status ), $result->get_error_data() );
	}
}
