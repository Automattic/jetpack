<?php
/**
 * Tests for the Carousel_Abilities Registrar subclass.
 *
 * @package automattic/jetpack
 */

require_once __DIR__ . '/../../../../modules/carousel/abilities/class-carousel-abilities.php';
require_once JETPACK__PLUGIN_DIR . '/tests/php/lib/Jetpack_REST_TestCase.php';

use Automattic\Jetpack\Plugin\Abilities\Carousel_Abilities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers \Automattic\Jetpack\Plugin\Abilities\Carousel_Abilities
 */
#[CoversClass( Carousel_Abilities::class )]
class Carousel_Abilities_Test extends Jetpack_REST_TestCase {

	public function set_up() {
		parent::set_up();

		foreach ( array( 'carousel_background_color', 'carousel_display_exif', 'carousel_display_comments' ) as $option ) {
			delete_option( $option );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_get_settings_reports_what_the_carousel_shows_on_a_fresh_site() {
		$this->assertSame(
			array(
				'background_color' => 'black',
				'display_exif'     => true,
				'display_comments' => true,
			),
			Carousel_Abilities::get_settings()
		);
	}

	public function test_get_settings_reflects_stored_options() {
		update_option( 'carousel_background_color', 'white' );
		update_option( 'carousel_display_exif', 0 );
		update_option( 'carousel_display_comments', 0 );

		$this->assertSame(
			array(
				'background_color' => 'white',
				'display_exif'     => false,
				'display_comments' => false,
			),
			Carousel_Abilities::get_settings()
		);
	}

	public function test_update_changes_only_the_supplied_field() {
		update_option( 'carousel_display_exif', 1 );

		$result = Carousel_Abilities::update_settings( array( 'background_color' => 'white' ) );

		$this->assertSame( array( 'background_color' ), $result['changed'] );
		$this->assertSame( 'white', $result['settings']['background_color'] );
		$this->assertSame( 'white', get_option( 'carousel_background_color' ) );
		$this->assertSame( '1', (string) get_option( 'carousel_display_exif' ) );
	}

	public function test_update_hides_exif_on_a_site_that_never_saved_it() {
		$result = Carousel_Abilities::update_settings( array( 'display_exif' => false ) );

		$this->assertSame( array( 'display_exif' ), $result['changed'] );
		$this->assertFalse( Carousel_Abilities::get_settings()['display_exif'] );
	}

	public function test_update_matching_current_state_reports_no_change() {
		update_option( 'carousel_background_color', 'white' );

		$result = Carousel_Abilities::update_settings(
			array(
				'background_color' => 'white',
				'display_comments' => true,
			)
		);

		$this->assertSame( array(), $result['changed'] );
	}

	public function test_update_rejects_unknown_background_color_without_writing() {
		$result = Carousel_Abilities::update_settings(
			array(
				'background_color' => 'pink',
				'display_exif'     => false,
			)
		);

		$this->assertWPError( $result );
		$this->assertFalse( get_option( 'carousel_background_color' ) );
		$this->assertFalse( get_option( 'carousel_display_exif' ) );
	}

	/**
	 * @param string $role    Role to log in as, or an empty string for a logged-out visitor.
	 * @param bool   $allowed Whether the role may read and change the settings.
	 *
	 * @dataProvider provide_roles
	 */
	#[DataProvider( 'provide_roles' )]
	public function test_only_admins_can_use_the_abilities( $role, $allowed ) {
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );

		$this->assertSame( $allowed, Carousel_Abilities::can_manage_settings() );
	}

	public static function provide_roles() {
		return array(
			'administrator' => array( 'administrator', true ),
			'editor'        => array( 'editor', false ),
			'logged out'    => array( '', false ),
		);
	}
}
