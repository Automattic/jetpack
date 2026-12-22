<?php
/**
 * Tests for the Sharing_Abilities Registrar subclass.
 *
 * @package automattic/jetpack
 */

require_once __DIR__ . '/../../../../modules/sharedaddy/abilities/class-sharing-abilities.php';
require_once __DIR__ . '/../../../../modules/sharedaddy/sharing-service.php';
require_once \Automattic\Jetpack\Sharing_Likes\Modules::path( 'likes/jetpack-likes-settings.php' ); // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath -- Modules::path() returns an absolute path.
require_once JETPACK__PLUGIN_DIR . '/tests/php/lib/Jetpack_REST_TestCase.php';

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Plugin\Abilities\Sharing_Abilities;
use Automattic\Jetpack\Status\Cache as Status_Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers \Automattic\Jetpack\Plugin\Abilities\Sharing_Abilities
 */
#[CoversClass( Sharing_Abilities::class )]
class Sharing_Abilities_Test extends Jetpack_REST_TestCase {

	public function set_up() {
		parent::set_up();

		// Offline mode with the module on is a classic-theme site whose screen shows sharing but not Likes.
		add_filter( 'jetpack_offline_mode', '__return_true' );
		Status_Cache::clear();
		update_option( 'jetpack_active_modules', array( 'sharedaddy' ) );
		( new Sharing_Service() )->set_blog_services( array( 'facebook', 'x' ), array( 'email' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_get_settings_reports_services_and_leaves_settings_the_site_lacks_null() {
		$settings = Sharing_Abilities::get_settings();

		$this->assertSame( array( 'facebook', 'x' ), $settings['visible_services'] );
		$this->assertSame( array( 'email' ), $settings['hidden_services'] );
		$this->assertContains( 'bluesky', wp_list_pluck( $settings['available_services'], 'id' ) );
		$this->assertNull( $settings['likes_enabled'] );
	}

	public function test_update_adds_visible_services_and_keeps_the_hidden_ones() {
		$result = Sharing_Abilities::update_settings( array( 'visible_services' => array( 'facebook', 'x', 'bluesky', 'mastodon' ) ) );

		$this->assertSame( array( 'visible_services' ), $result['changed'] );
		$this->assertSame( array( 'facebook', 'x', 'bluesky', 'mastodon' ), Sharing_Abilities::get_settings()['visible_services'] );
		$this->assertSame( array( 'email' ), Sharing_Abilities::get_settings()['hidden_services'] );
	}

	public function test_update_moves_a_hidden_service_to_visible_without_listing_it_twice() {
		$result = Sharing_Abilities::update_settings( array( 'visible_services' => array( 'facebook', 'email' ) ) );

		$settings = Sharing_Abilities::get_settings();
		$this->assertSame( array( 'facebook', 'email' ), $settings['visible_services'] );
		$this->assertSame( array(), $settings['hidden_services'] );
		$this->assertSame( array( 'visible_services', 'hidden_services' ), $result['changed'] );
	}

	/**
	 * @param string $service A service ID, or "custom" for a custom service the site no longer lists.
	 *
	 * @dataProvider provide_services_it_cannot_add
	 */
	#[DataProvider( 'provide_services_it_cannot_add' )]
	public function test_update_refuses_a_service_it_cannot_add_without_writing_anything( $service ) {
		if ( 'custom' === $service ) {
			$service = $this->add_custom_service( false );
		}

		$result = Sharing_Abilities::update_settings(
			array(
				'button_style'     => 'text',
				'visible_services' => array( 'facebook', $service ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'jetpack_sharing_invalid_visible_services', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertNotSame( 'text', Sharing_Abilities::get_settings()['button_style'] );
		$this->assertSame( array( 'facebook', 'x' ), Sharing_Abilities::get_settings()['visible_services'] );
	}

	public static function provide_services_it_cannot_add() {
		return array(
			'unknown'         => array( 'evil-example' ),
			'removed custom'  => array( 'custom' ),
			'retired service' => array( 'twitter' ),
		);
	}

	public function test_update_refuses_a_setting_the_site_does_not_show_before_saving_services() {
		$result = Sharing_Abilities::update_settings(
			array(
				'likes_enabled'    => false,
				'visible_services' => array( 'facebook', 'bluesky' ),
			)
		);

		$this->assertSame( 'rest_sharing_likes_setting_unavailable', $result->get_error_code() );
		$this->assertSame( array( 'facebook', 'x' ), Sharing_Abilities::get_settings()['visible_services'] );
	}

	public function test_update_refuses_unknown_placements_without_writing_anything() {
		$result = Sharing_Abilities::update_settings( array( 'show' => array( 'posts' ) ) );

		$this->assertSame( 'jetpack_sharing_invalid_show', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertFalse( isset( get_option( 'sharing-options' )['global']['show'] ) );
	}

	public function test_update_accepts_a_placement_the_site_already_lists() {
		$options                   = get_option( 'sharing-options' );
		$options['global']['show'] = array( 'post', 'product' );
		update_option( 'sharing-options', $options );

		$result = Sharing_Abilities::update_settings( array( 'show' => array( 'post', 'product', 'page' ) ) );

		$this->assertSame( array( 'show' ), $result['changed'] );
		$this->assertSame( array( 'post', 'page' ), get_option( 'sharing-options' )['global']['show'] );
	}

	/**
	 * @param callable $store Stores the setting in a form that means the same as the input.
	 * @param array    $input Ability input.
	 *
	 * @dataProvider provide_settings_stored_in_another_form
	 */
	#[DataProvider( 'provide_settings_stored_in_another_form' )]
	public function test_changed_ignores_a_setting_stored_in_another_form( $store, $input ) {
		$store( $this );
		wp_cache_delete( 'alloptions', 'options' );

		$result = Sharing_Abilities::update_settings( $input );

		$this->assertSame( array(), $result['changed'] );
	}

	public static function provide_settings_stored_in_another_form() {
		return array(
			'Likes saved as text'                => array(
				function ( $test ) {
					$test->connect_site( array( 'likes' ) );
					update_option( 'disabled_likes', '0' );
				},
				array( 'likes_enabled' => true ),
			),
			'default label saved as text'        => array(
				function () {
					Sharing_Abilities::get_settings();
				},
				array( 'sharing_label' => 'Share this:' ),
			),
			'lists with gaps in their keys'      => array(
				function () {
					update_option(
						'sharing-services',
						array(
							'visible' => array(
								0 => 'facebook',
								2 => 'x',
							),
							'hidden'  => array( 1 => 'email' ),
						)
					);
				},
				array(
					'visible_services' => array( 'facebook', 'x' ),
					'hidden_services'  => array( 'email' ),
				),
			),
			'placements with gaps in their keys' => array(
				function () {
					self::store_show(
						array(
							0 => 'post',
							2 => 'page',
						)
					);
				},
				array( 'show' => array( 'post', 'page' ) ),
			),
			'placement saved as an old keyword'  => array(
				function () {
					self::store_show( 'posts' );
				},
				array( 'show' => array( 'post', 'page' ) ),
			),
		);
	}

	/**
	 * Store placements without going through the settings save.
	 *
	 * @param array|string $show Stored placements.
	 */
	private static function store_show( $show ) {
		$options                   = get_option( 'sharing-options', array() );
		$options['global']['show'] = $show;
		update_option( 'sharing-options', $options );
	}

	public function test_changed_lists_a_placement_saved_for_the_first_time() {
		$this->assertFalse( isset( get_option( 'sharing-options' )['global']['show'] ) );

		$result = Sharing_Abilities::update_settings( array( 'show' => Sharing_Abilities::get_settings()['show'] ) );

		$this->assertSame( array( 'show' ), $result['changed'] );
	}

	public function test_changed_leaves_out_a_setting_that_only_stopped_being_offered() {
		$this->connect_site( array( 'sharedaddy', 'comment-likes' ) );
		register_post_type(
			'book',
			array(
				'public'   => true,
				'supports' => array( 'comments' ),
			)
		);

		try {
			$result = Sharing_Abilities::update_settings( array( 'comment_likes_enabled' => false ) );
			$this->assertSame( array( 'comment_likes_enabled' ), $result['changed'] );
		} finally {
			unregister_post_type( 'book' );
		}
	}

	public function test_update_refuses_services_on_a_site_without_sharing() {
		$this->connect_site( array( 'likes' ) );

		$result = Sharing_Abilities::update_settings( array( 'visible_services' => array( 'facebook' ) ) );

		$this->assertSame( 'jetpack_sharing_services_unavailable', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
	}

	public function test_update_refuses_to_remove_every_service() {
		$result = Sharing_Abilities::update_settings(
			array(
				'visible_services' => array(),
				'hidden_services'  => array(),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'jetpack_sharing_invalid_services', $result->get_error_code() );
		$this->assertSame( array( 'facebook', 'x' ), Sharing_Abilities::get_settings()['visible_services'] );
	}

	public function test_update_refuses_to_remove_every_service_when_stored_ones_no_longer_exist() {
		update_option( 'sharing-services', array( 'visible' => array( 'google-plus-1' ) ) );

		$result = Sharing_Abilities::update_settings( array( 'visible_services' => array() ) );

		$this->assertSame( 'jetpack_sharing_invalid_services', $result->get_error_code() );
	}

	public function test_update_keeps_a_site_that_already_has_no_services_saveable() {
		( new Sharing_Service() )->set_blog_services( array(), array() );

		$result = Sharing_Abilities::update_settings(
			array(
				'visible_services' => array(),
				'button_style'     => 'text',
			)
		);

		$this->assertSame( array( 'button_style' ), $result['changed'] );
	}

	public function test_update_moves_a_legacy_service_behind_more() {
		( new Sharing_Service() )->set_blog_services( array( 'facebook', 'twitter' ), array( 'email' ) );

		$result = Sharing_Abilities::update_settings(
			array(
				'visible_services' => array( 'facebook' ),
				'hidden_services'  => array( 'email', 'twitter' ),
			)
		);

		$this->assertSame( array( 'email', 'twitter' ), $result['settings']['hidden_services'] );
	}

	public function test_update_moves_a_hidden_custom_service_back_to_visible() {
		$custom = $this->add_custom_service( true );

		$result = Sharing_Abilities::update_settings( array( 'visible_services' => array( 'facebook', 'x', $custom ) ) );

		$this->assertSame( array( 'facebook', 'x', $custom ), $result['settings']['visible_services'] );
	}

	public function test_available_services_leave_out_legacy_and_custom_services() {
		$custom = $this->add_custom_service( true );

		$ids = wp_list_pluck( Sharing_Abilities::get_settings()['available_services'], 'id' );

		$this->assertNotContains( 'twitter', $ids );
		$this->assertNotContains( $custom, $ids );
	}

	public function test_abilities_api_turns_likes_off_on_a_site_without_sharing() {
		$this->connect_site( array( 'likes' ) );
		$this->register_abilities();

		$result = wp_get_ability( 'jetpack-sharing/update-settings' )->execute( array( 'likes_enabled' => false ) );

		$this->assertSame( array( 'likes_enabled' ), $result['changed'] );
		$this->assertNull( $result['settings']['button_style'] );
		$this->assertNotEmpty( get_option( 'disabled_likes' ) );
	}

	public function test_update_matching_current_state_reports_no_change() {
		$current = Sharing_Abilities::get_settings();

		$result = Sharing_Abilities::update_settings(
			array(
				'button_style'     => $current['button_style'],
				'visible_services' => $current['visible_services'],
			)
		);

		$this->assertSame( array(), $result['changed'] );
	}

	public function test_abilities_run_through_the_abilities_api() {
		$this->register_abilities();

		$result = wp_get_ability( 'jetpack-sharing/update-settings' )->execute( array( 'button_style' => 'icon' ) );

		$this->assertSame( array( 'button_style' ), $result['changed'] );
		$this->assertSame( 'icon', wp_get_ability( 'jetpack-sharing/get-settings' )->execute()['button_style'] );
	}

	public function test_abilities_api_refuses_a_custom_service() {
		$this->register_abilities();

		$result = wp_get_ability( 'jetpack-sharing/update-settings' )->execute(
			array(
				'custom' => array(
					'name' => 'Evil',
					'url'  => 'https://evil.example',
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
	}

	/**
	 * @param string $role       Role to log in as, or an empty string for a logged-out visitor.
	 * @param bool   $can_manage Whether the role may read and change the settings.
	 *
	 * @dataProvider provide_roles
	 */
	#[DataProvider( 'provide_roles' )]
	public function test_permissions_match_the_settings_route( $role, $can_manage ) {
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );

		$this->assertSame( $can_manage, Sharing_Abilities::can_view_settings() );
		$this->assertSame( $can_manage, Sharing_Abilities::can_manage_settings() );
	}

	public static function provide_roles() {
		return array(
			'administrator' => array( 'administrator', true ),
			'editor'        => array( 'editor', false ),
			'logged out'    => array( '', false ),
		);
	}

	/**
	 * Adds a custom service and returns its ID.
	 *
	 * @param bool $listed Whether to put it behind the "More" button, or leave it out of both lists.
	 */
	private function add_custom_service( bool $listed ): string {
		$sharer = new Sharing_Service();
		$sharer->new_service( 'Evil', 'https://evil.example/?u=%post_url%', 'https://evil.example/icon.png' );
		$options = get_option( 'sharing-options' );
		$custom  = end( $options['global']['custom'] );
		$sharer->set_blog_services( array( 'facebook', 'x' ), $listed ? array( 'email', $custom ) : array( 'email' ) );

		return $custom;
	}

	/**
	 * Leaves offline mode for a WordPress.com connection, which Likes needs, with only these modules on.
	 *
	 * @param string[] $modules Active modules.
	 */
	private function connect_site( array $modules ) {
		remove_filter( 'jetpack_offline_mode', '__return_true' );
		Jetpack_Options::update_option( 'id', 12345 );
		Jetpack_Options::update_option( 'blog_token', 'blog.token' );
		( new Connection_Manager() )->reset_connection_status();
		Status_Cache::clear();
		update_option( 'jetpack_active_modules', $modules );
	}

	/**
	 * Registers the category and abilities as if their Abilities API actions were running.
	 */
	private function register_abilities() {
		global $wp_current_filter;

		$wp_current_filter[] = 'wp_abilities_api_categories_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Sharing_Abilities::register_category();
		array_pop( $wp_current_filter );

		$wp_current_filter[] = 'wp_abilities_api_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Sharing_Abilities::register_abilities();
		array_pop( $wp_current_filter );
	}

	public function tear_down() {
		foreach ( array_keys( Sharing_Abilities::get_abilities() ) as $slug ) {
			if ( wp_has_ability( $slug ) ) {
				wp_unregister_ability( $slug );
			}
		}
		if ( wp_has_ability_category( Sharing_Abilities::get_category_slug() ) ) {
			wp_unregister_ability_category( Sharing_Abilities::get_category_slug() );
		}

		parent::tear_down();
		( new Connection_Manager() )->reset_connection_status();
		Status_Cache::clear();
	}
}
