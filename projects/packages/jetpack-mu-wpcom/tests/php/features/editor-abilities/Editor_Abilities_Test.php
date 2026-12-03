<?php
/**
 * Tests for the editor abilities' definitions.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Editor_Abilities\Editor_Abilities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Registration itself is the shared Registrar's, tested in its package.
 *
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Editor_Abilities\Editor_Abilities
 */
#[CoversClass( Editor_Abilities::class )]
class Editor_Abilities_Test extends \WorDBless\BaseTestCase {

	/**
	 * The ability names.
	 *
	 * @return array
	 */
	public static function ability_names(): array {
		return array(
			'block schemas'      => array( 'wpcom/get-block-schemas' ),
			'content guidelines' => array( 'wpcom/get-content-guidelines' ),
		);
	}

	/**
	 * Agents run them over GET, which the Abilities API allows only for read-only abilities.
	 *
	 * @param string $name Ability name.
	 * @dataProvider ability_names
	 */
	#[DataProvider( 'ability_names' )]
	public function test_is_a_read_only_rest_ability_with_instructions( string $name ): void {
		$meta = Editor_Abilities::get_abilities()[ $name ]['meta'];

		$this->assertTrue( $meta['show_in_rest'] );
		$this->assertTrue( $meta['annotations']['readonly'] );
		$this->assertNotEmpty( $meta['instructions'] );
	}

	/**
	 * Through the Abilities API, so the callbacks and output schemas are checked as WordPress runs them.
	 */
	public function test_both_run_through_the_abilities_api(): void {
		$this->assertSame( 0, did_action( 'wp_abilities_api_init' ), 'An earlier test started the abilities registry, so these abilities can no longer register.' );

		Editor_Abilities::init();
		wp_set_current_user( self::user( 'editor' ) );

		$schemas    = wp_get_ability( 'wpcom/get-block-schemas' )->execute( array( 'block_names' => array( 'core/group' ) ) );
		$guidelines = wp_get_ability( 'wpcom/get-content-guidelines' )->execute( array( 'category' => 'copy' ) );

		$this->assertSame( 'core/group', $schemas['core/group']['name'] );
		$this->assertNull( $guidelines );

		wp_set_current_user( 0 );

		$this->assertInstanceOf( WP_Error::class, wp_get_ability( 'wpcom/get-block-schemas' )->execute( array( 'block_names' => array( 'core/group' ) ) ) );
	}

	/**
	 * Roles and whether they may run the abilities. The test above covers logged-out visitors.
	 *
	 * @return array
	 */
	public static function roles(): array {
		return array(
			'subscriber' => array( 'subscriber', false ),
			'editor'     => array( 'editor', true ),
		);
	}

	/**
	 * @param string $role     Role.
	 * @param bool   $expected Whether they may run them.
	 * @dataProvider roles
	 */
	#[DataProvider( 'roles' )]
	public function test_only_people_who_write_can_run_them( string $role, bool $expected ): void {
		wp_set_current_user( self::user( $role ) );

		$this->assertSame( $expected, Editor_Abilities::can_edit_posts() );
	}

	/**
	 * Create a user with a role.
	 *
	 * @param string $role Role.
	 * @return int User ID.
	 */
	private static function user( string $role ): int {
		return (int) wp_insert_user(
			array(
				'user_login' => wp_unique_id( 'editor-abilities-' ),
				'user_pass'  => 'test',
				'role'       => $role,
			)
		);
	}
}
