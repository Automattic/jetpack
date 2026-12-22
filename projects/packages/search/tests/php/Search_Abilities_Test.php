<?php
/**
 * Tests for the Search_Abilities registrar.
 *
 * @package automattic/jetpack-search
 */

namespace Automattic\Jetpack\Search;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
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

	const CLASSIC_PLAN = array(
		'supports_search'              => true,
		'supports_instant_search'      => false,
		'supports_only_classic_search' => true,
	);

	const INSTANT_PLAN = array(
		'supports_search'         => true,
		'supports_instant_search' => true,
	);

	public function setUp(): void {
		parent::setUp();
		update_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY, self::INSTANT_PLAN );
		wp_set_current_user( $this->admin_id );
	}

	public function tearDown(): void {
		foreach ( array_keys( Search_Abilities::get_abilities() ) as $slug ) {
			if ( wp_has_ability( $slug ) ) {
				wp_unregister_ability( $slug );
			}
		}
		if ( wp_has_ability_category( 'jetpack-search' ) ) {
			wp_unregister_ability_category( 'jetpack-search' );
		}
		remove_all_filters( 'jetpack_search_blocks_enabled' );
		remove_all_filters( 'jetpack_search_overlay_block_template_enabled' );
		remove_all_filters( 'jetpack_ai_enabled' );
		Search_Blocks::reset_supports_paid_search_cache();
		( new Connection_Manager() )->reset_connection_status();
		parent::tearDown();
	}

	/**
	 * Register the category and abilities the way the Abilities API lifecycle does.
	 */
	private static function register(): void {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_categories_init';
		Search_Abilities::register_category();
		array_pop( $wp_current_filter );
		$wp_current_filter[] = 'wp_abilities_api_init';
		Search_Abilities::register_abilities();
		array_pop( $wp_current_filter );
	}

	/**
	 * Run an ability through the registry, so its input and output schemas apply.
	 *
	 * @param string $slug  Ability slug.
	 * @param mixed  $input Ability input.
	 * @return mixed
	 */
	private static function execute_ability( string $slug, $input = null ) {
		if ( ! wp_has_ability( $slug ) ) {
			self::register();
		}
		return wp_get_ability( $slug )->execute( $input );
	}

	public static function provide_sites(): array {
		return array(
			'connected, plan with Search'     => array( true, array( 'supports_search' => true ), true ),
			'connected, plan without Search'  => array( true, array( 'supports_search' => false ), false ),
			'connected, no plan stored'       => array( true, false, false ),
			'not connected, plan with Search' => array( false, array( 'supports_search' => true ), false ),
		);
	}

	/**
	 * @dataProvider provide_sites
	 *
	 * @param bool       $connected Whether the site is connected.
	 * @param array|bool $plan_info The stored plan, or false for none.
	 * @param bool       $expected  Whether the abilities register.
	 */
	#[DataProvider( 'provide_sites' )]
	public function test_abilities_register_from_the_stored_plan_even_with_search_off( bool $connected, $plan_info, bool $expected ): void {
		if ( false === $plan_info ) {
			delete_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY );
		} else {
			update_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY, $plan_info );
		}
		$no_blog_id = function ( $value, $name ) {
			return 'id' === $name ? false : $value;
		};
		if ( ! $connected ) {
			add_filter( 'jetpack_options', $no_blog_id, 20, 2 );
		}
		$requests = 0;
		$spy      = function ( $preempt ) use ( &$requests ) {
			++$requests;
			return $preempt;
		};
		add_filter( 'pre_http_request', $spy, 5 );
		( new Connection_Manager() )->reset_connection_status();
		$slugs = array_keys( Search_Abilities::get_abilities() );

		self::register();
		remove_filter( 'jetpack_options', $no_blog_id, 20 );
		remove_filter( 'pre_http_request', $spy, 5 );

		$this->assertFalse( ( new Module_Control() )->is_active() );
		$this->assertSame( $expected ? $slugs : array(), array_values( array_filter( $slugs, 'wp_has_ability' ) ) );
		$this->assertSame( 0, $requests, 'Registering must not ask WordPress.com.' );
	}

	public function test_only_administrators_can_manage_search(): void {
		$this->assertTrue( Search_Abilities::can_manage_search() );

		wp_set_current_user( $this->editor_id );
		$this->assertFalse( Search_Abilities::can_manage_search() );
	}

	public static function provide_plans(): array {
		return array(
			'classic plan'                    => array( self::CLASSIC_PLAN, array(), array( 'off', 'inline' ) ),
			'instant plan'                    => array( self::INSTANT_PLAN, array(), array( 'off', 'inline', 'overlay', 'embedded', 'overlay_blocks' ) ),
			'instant plan, blocks off'        => array( self::INSTANT_PLAN, array( 'jetpack_search_blocks_enabled' ), array( 'off', 'inline', 'overlay' ) ),
			'instant plan, block overlay off' => array( self::INSTANT_PLAN, array( 'jetpack_search_overlay_block_template_enabled' ), array( 'off', 'inline', 'overlay', 'embedded' ) ),
		);
	}

	/**
	 * @dataProvider provide_plans
	 *
	 * @param array $plan_info Saved plan info.
	 * @param array $off       Filters turned off.
	 * @param array $expected  Expected available experiences.
	 */
	#[DataProvider( 'provide_plans' )]
	public function test_get_settings_lists_the_experiences_the_dashboard_offers( array $plan_info, array $off, array $expected ): void {
		update_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY, $plan_info );
		foreach ( $off as $filter ) {
			add_filter( $filter, '__return_false' );
		}

		$settings = self::execute_ability( 'jetpack-search/get-settings' );

		$this->assertSame( $expected, $settings['available_experiences'] );
	}

	public function test_update_settings_applies_the_experience_before_the_other_settings(): void {
		$result = self::execute_ability(
			'jetpack-search/update-settings',
			array(
				'experience'         => Module_Control::EXPERIENCE_OVERLAY,
				'ai_answers_enabled' => true,
			)
		);

		$this->assertSame( Module_Control::EXPERIENCE_OVERLAY, $result['settings']['experience'] );
		$this->assertTrue( $result['settings']['ai_answers_enabled'] );
		$this->assertSame( array( 'experience', 'ai_answers_enabled' ), $result['changed'] );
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

		// Call the callback directly: before WordPress 7.2 the registry passes input to it unsanitized.
		$result = Search_Abilities::update_settings( array( 'search_suggestions_enabled' => $input ) );

		$this->assertSame( $expected, $result['settings']['search_suggestions_enabled'] );
		$this->assertSame( $changed, $result['changed'] );
	}

	public function test_update_settings_lists_ai_answers_turned_off_while_jetpack_ai_is_off(): void {
		update_option( 'jetpack_search_ai_answers_enabled', true );
		add_filter( 'jetpack_ai_enabled', '__return_false' );

		$result = self::execute_ability( 'jetpack-search/update-settings', array( 'ai_answers_enabled' => false ) );

		$this->assertFalse( AI_Answers::is_saved_on() );
		$this->assertSame( array( 'ai_answers_enabled' ), $result['changed'] );
	}

	public static function provide_refused_updates(): array {
		return array(
			'AI answers with inline'            => array(
				self::INSTANT_PLAN,
				array(
					'experience'         => Module_Control::EXPERIENCE_INLINE,
					'ai_answers_enabled' => true,
				),
				'jetpack_search_ai_answers_need_overlay',
				400,
			),
			'AI answers with Jetpack AI off'    => array(
				self::INSTANT_PLAN,
				array(
					'experience'         => Module_Control::EXPERIENCE_OVERLAY,
					'ai_answers_enabled' => true,
				),
				'jetpack_search_ai_answers_unavailable',
				403,
				array( 'jetpack_ai_enabled' ),
			),
			'overlay on a classic plan'         => array(
				self::CLASSIC_PLAN,
				array( 'experience' => Module_Control::EXPERIENCE_OVERLAY ),
				'jetpack_search_experience_unavailable',
				403,
			),
			'embedded on a classic plan'        => array(
				self::CLASSIC_PLAN,
				array( 'experience' => Module_Control::EXPERIENCE_EMBEDDED ),
				'jetpack_search_experience_unavailable',
				403,
			),
			'inline after the plan lost Search' => array(
				array( 'supports_search' => false ),
				array( 'experience' => Module_Control::EXPERIENCE_INLINE ),
				'not_supported',
				403,
			),
		);
	}

	/**
	 * @dataProvider provide_refused_updates
	 *
	 * @param array  $plan_info Saved plan info.
	 * @param array  $input     Ability input.
	 * @param string $code      Expected error code.
	 * @param int    $status    Expected HTTP status.
	 * @param array  $off       Filters turned off.
	 */
	#[DataProvider( 'provide_refused_updates' )]
	public function test_update_settings_refuses_without_changing_anything( array $plan_info, array $input, string $code, int $status, array $off = array() ): void {
		self::register();
		update_option( Plan::JETPACK_SEARCH_PLAN_INFO_OPTION_KEY, $plan_info );
		foreach ( $off as $filter ) {
			add_filter( $filter, '__return_false' );
		}

		$result = self::execute_ability( 'jetpack-search/update-settings', $input );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
		$this->assertFalse( ( new Module_Control() )->is_active() );
	}
}
