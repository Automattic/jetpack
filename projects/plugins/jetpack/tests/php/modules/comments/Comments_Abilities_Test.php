<?php
/**
 * Tests for the Comments_Abilities Registrar subclass.
 *
 * @package automattic/jetpack
 */

require_once __DIR__ . '/../../../../modules/comments/abilities/class-comments-abilities.php';
require_once JETPACK__PLUGIN_DIR . '/tests/php/lib/Jetpack_REST_TestCase.php';

use Automattic\Jetpack\Plugin\Abilities\Comments_Abilities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers \Automattic\Jetpack\Plugin\Abilities\Comments_Abilities
 */
#[CoversClass( Comments_Abilities::class )]
class Comments_Abilities_Test extends Jetpack_REST_TestCase {

	public function set_up() {
		parent::set_up();

		delete_option( 'highlander_comment_form_prompt' );
		delete_option( 'jetpack_comment_form_color_scheme' );
		delete_option( 'enable_blocks_comments' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		foreach ( array_keys( Comments_Abilities::get_abilities() ) as $slug ) {
			if ( wp_has_ability( $slug ) ) {
				wp_unregister_ability( $slug );
			}
		}
		if ( wp_has_ability_category( Comments_Abilities::get_category_slug() ) ) {
			wp_unregister_ability_category( Comments_Abilities::get_category_slug() );
		}

		parent::tear_down();
	}

	/**
	 * @param array $options  Option name => stored value.
	 * @param array $expected Settings the ability should report.
	 *
	 * @dataProvider provide_stored_settings
	 */
	#[DataProvider( 'provide_stored_settings' )]
	public function test_get_settings_reports_what_the_comment_form_shows( $options, $expected ) {
		foreach ( $options as $option => $value ) {
			update_option( $option, $value );
		}

		$this->assertSame( $expected, Comments_Abilities::get_settings() );
	}

	public static function provide_stored_settings() {
		return array(
			'fresh site'     => array(
				array(),
				array(
					'greeting'     => 'Leave a Reply',
					'color_scheme' => 'light',
					'allow_blocks' => true,
				),
			),
			'stored options' => array(
				array(
					'highlander_comment_form_prompt'    => 'What do you think?',
					'jetpack_comment_form_color_scheme' => 'dark',
					'enable_blocks_comments'            => '0',
				),
				array(
					'greeting'     => 'What do you think?',
					'color_scheme' => 'dark',
					'allow_blocks' => false,
				),
			),
		);
	}

	public function test_update_changes_only_the_supplied_field() {
		update_option( 'highlander_comment_form_prompt', 'Say hello' );

		$result = Comments_Abilities::update_settings( array( 'color_scheme' => 'dark' ) );

		$this->assertSame( array( 'color_scheme' ), $result['changed'] );
		$this->assertSame( 'dark', get_option( 'jetpack_comment_form_color_scheme' ) );
		$this->assertSame( 'Say hello', get_option( 'highlander_comment_form_prompt' ) );
	}

	public function test_update_turns_off_blocks_on_a_site_that_never_saved_the_setting() {
		$result = Comments_Abilities::update_settings( array( 'allow_blocks' => false ) );

		$this->assertSame( array( 'allow_blocks' ), $result['changed'] );
		$this->assertFalse( Comments_Abilities::get_settings()['allow_blocks'] );
	}

	public function test_update_strips_markup_from_the_greeting() {
		$result = Comments_Abilities::update_settings( array( 'greeting' => '<a href="https://example.com">What do you think?</a>' ) );

		$this->assertSame( 'What do you think?', $result['settings']['greeting'] );
	}

	public function test_update_matching_current_state_reports_no_change() {
		update_option( 'jetpack_comment_form_color_scheme', 'dark' );

		$result = Comments_Abilities::update_settings(
			array(
				'greeting'     => 'Leave a Reply',
				'color_scheme' => 'dark',
			)
		);

		$this->assertSame( array(), $result['changed'] );
	}

	public function test_settings_route_rejects_unknown_color_scheme_without_writing() {
		$result = Comments_Abilities::update_settings(
			array(
				'greeting'     => 'What do you think?',
				'color_scheme' => 'pink',
			)
		);

		$this->assertWPError( $result );
		$this->assertFalse( get_option( 'highlander_comment_form_prompt' ) );
		$this->assertFalse( get_option( 'jetpack_comment_form_color_scheme' ) );
	}

	public function test_abilities_run_through_the_abilities_api() {
		$this->register_abilities();

		$result = wp_get_ability( 'jetpack-comments/update-settings' )->execute( array( 'greeting' => 'What do you think?' ) );

		$this->assertSame( array( 'greeting' ), $result['changed'] );
		$this->assertSame( 'What do you think?', wp_get_ability( 'jetpack-comments/get-settings' )->execute()['greeting'] );
	}

	public function test_get_settings_reports_a_blank_greeting_saved_from_the_settings_screen() {
		$this->register_abilities();
		update_option( 'highlander_comment_form_prompt', '' );

		$result = wp_get_ability( 'jetpack-comments/get-settings' )->execute();

		$this->assertNotWPError( $result );
		$this->assertSame( '', $result['greeting'] );
	}

	/**
	 * @param array  $input      Input the ability must refuse.
	 * @param string $error_code Expected error code.
	 *
	 * @dataProvider provide_invalid_input
	 */
	#[DataProvider( 'provide_invalid_input' )]
	public function test_abilities_api_rejects_invalid_input( $input, $error_code ) {
		$this->register_abilities();

		$result = wp_get_ability( 'jetpack-comments/update-settings' )->execute( $input );

		$this->assertWPError( $result );
		$this->assertSame( $error_code, $result->get_error_code() );
		$this->assertFalse( get_option( 'highlander_comment_form_prompt' ) );
		$this->assertFalse( get_option( 'jetpack_comment_form_color_scheme' ) );
		$this->assertFalse( get_option( 'enable_blocks_comments' ) );
	}

	public static function provide_invalid_input() {
		return array(
			'unknown color scheme' => array( array( 'color_scheme' => 'pink' ), 'ability_invalid_input' ),
			'empty greeting'       => array( array( 'greeting' => '' ), 'ability_invalid_input' ),
			'whitespace greeting'  => array( array( 'greeting' => '   ' ), 'jetpack_comments_invalid_greeting' ),
			'markup-only greeting' => array( array( 'greeting' => '<b></b>' ), 'jetpack_comments_invalid_greeting' ),
			'non-boolean blocks'   => array( array( 'allow_blocks' => 'no' ), 'ability_invalid_input' ),
			'unknown field'        => array( array( 'comment_moderation' => true ), 'ability_invalid_input' ),
		);
	}

	/**
	 * Registers the category and abilities as if their Abilities API actions were running.
	 */
	private function register_abilities() {
		global $wp_current_filter;

		$wp_current_filter[] = 'wp_abilities_api_categories_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Comments_Abilities::register_category();
		array_pop( $wp_current_filter );

		$wp_current_filter[] = 'wp_abilities_api_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Comments_Abilities::register_abilities();
		array_pop( $wp_current_filter );
	}

	/**
	 * @param string $role       Role to log in as, or an empty string for a logged-out visitor.
	 * @param bool   $can_view   Whether the role may read the settings.
	 * @param bool   $can_manage Whether the role may change the settings.
	 *
	 * @dataProvider provide_roles
	 */
	#[DataProvider( 'provide_roles' )]
	public function test_permissions_match_the_settings_route( $role, $can_view, $can_manage ) {
		add_filter( 'jetpack_offline_mode', '__return_false' );
		$this->register_abilities();
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );

		$settings = wp_get_ability( 'jetpack-comments/get-settings' )->execute();

		$this->assertSame( $can_view, ! is_wp_error( $settings ) );
		$this->assertSame( $can_manage, Comments_Abilities::can_manage_settings() );
	}

	public static function provide_roles() {
		return array(
			'administrator' => array( 'administrator', true, true ),
			'editor'        => array( 'editor', false, false ),
			'subscriber'    => array( 'subscriber', false, false ),
			'logged out'    => array( '', false, false ),
		);
	}
}
