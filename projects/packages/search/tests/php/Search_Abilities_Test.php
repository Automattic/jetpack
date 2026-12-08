<?php
/**
 * Tests for the Search_Abilities registrar.
 *
 * @package automattic/jetpack-search
 */

namespace Automattic\Jetpack\Search;

use Automattic\Jetpack\Search\Abilities\Search_Abilities;
use Automattic\Jetpack\Search\TestCase as Search_TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_Error;

/**
 * @covers \Automattic\Jetpack\Search\Abilities\Search_Abilities
 */
#[CoversClass( Search_Abilities::class )]
class Search_Abilities_Test extends Search_TestCase {

	public function setUp(): void {
		parent::setUp();
		update_option(
			Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY,
			array(
				'supports_search'         => true,
				'supports_instant_search' => false,
			)
		);
		wp_set_current_user( $this->admin_id );
	}

	public static function provide_search_support(): array {
		return array(
			'plan with Search'    => array( true ),
			'plan without Search' => array( false ),
		);
	}

	/**
	 * @dataProvider provide_search_support
	 *
	 * @param bool $supports_search Whether the plan includes Search.
	 */
	#[DataProvider( 'provide_search_support' )]
	public function test_abilities_register_only_when_the_plan_includes_search_even_with_search_off( bool $supports_search ): void {
		update_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY, array( 'supports_search' => $supports_search ) );
		$slugs = array_keys( Search_Abilities::get_abilities() );

		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_categories_init';
		Search_Abilities::register_category();
		array_pop( $wp_current_filter );
		$wp_current_filter[] = 'wp_abilities_api_init';
		Search_Abilities::register_abilities();
		array_pop( $wp_current_filter );
		$registered = array_values( array_filter( $slugs, 'wp_has_ability' ) );
		foreach ( $registered as $slug ) {
			wp_unregister_ability( $slug );
		}
		if ( wp_has_ability_category( 'jetpack-search' ) ) {
			wp_unregister_ability_category( 'jetpack-search' );
		}

		$this->assertFalse( ( new Module_Control() )->is_active() );
		$this->assertSame( $supports_search ? $slugs : array(), $registered );
	}

	public function test_only_administrators_can_manage_search(): void {
		$this->assertTrue( Search_Abilities::can_manage_search() );

		wp_set_current_user( $this->editor_id );
		$this->assertFalse( Search_Abilities::can_manage_search() );
	}

	public function test_update_settings_switches_the_experience_and_turns_search_on(): void {
		$result = Search_Abilities::update_settings( array( 'experience' => Module_Control::EXPERIENCE_INLINE ) );

		$this->assertSame( Module_Control::EXPERIENCE_INLINE, $result['settings']['experience'] );
		$this->assertSame( array( 'experience' ), $result['changed'] );
		$this->assertTrue( ( new Module_Control() )->is_active() );
	}

	public static function provide_suggestion_updates(): array {
		return array(
			'the string "false" turns it off'   => array( 'false', false, array( 'search_suggestions_enabled' ) ),
			'the current value changes nothing' => array( true, true, array() ),
		);
	}

	/**
	 * @dataProvider provide_suggestion_updates
	 *
	 * @param mixed $input    Value sent for search_suggestions_enabled.
	 * @param bool  $expected Saved value afterwards.
	 * @param array $changed  Expected `changed` list.
	 */
	#[DataProvider( 'provide_suggestion_updates' )]
	public function test_update_settings_saves_booleans_and_lists_only_real_changes( $input, bool $expected, array $changed ): void {
		update_option( 'jetpack_search_suggestions_enabled', true );

		$result = Search_Abilities::update_settings( array( 'search_suggestions_enabled' => $input ) );

		$this->assertSame( $expected, $result['settings']['search_suggestions_enabled'] );
		$this->assertSame( $changed, $result['changed'] );
	}

	public static function provide_refused_updates(): array {
		return array(
			'experience sent with another setting'     => array(
				array(
					'experience'                 => Module_Control::EXPERIENCE_INLINE,
					'search_suggestions_enabled' => true,
				),
				'rest_invalid_arguments',
				400,
			),
			'overlay on a plan without instant search' => array(
				array( 'experience' => Module_Control::EXPERIENCE_OVERLAY ),
				'not_supported',
				403,
			),
		);
	}

	/**
	 * @dataProvider provide_refused_updates
	 *
	 * @param array  $input  Ability input.
	 * @param string $code   Expected error code.
	 * @param int    $status Expected HTTP status.
	 */
	#[DataProvider( 'provide_refused_updates' )]
	public function test_update_settings_returns_the_dashboard_error_with_a_status( array $input, string $code, int $status ): void {
		$result = Search_Abilities::update_settings( $input );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
	}
}
