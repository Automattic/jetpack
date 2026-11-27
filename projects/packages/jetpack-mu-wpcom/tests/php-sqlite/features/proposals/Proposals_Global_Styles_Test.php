<?php
/**
 * Tests for proposed global styles.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Global_Styles_Handler;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Theme.json settings and styles, style variations and reset, on a fixture block theme.
 *
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Global_Styles_Handler
 */
#[CoversClass( Global_Styles_Handler::class )]
class Proposals_Global_Styles_Test extends Proposals_TestCase {

	const THEME = 'proposals-block-theme';

	/**
	 * Theme directories before the test.
	 *
	 * @var array
	 */
	private $theme_directories = array();

	/**
	 * The handler a test started a preview with, whose filters tearDown removes.
	 *
	 * @var Global_Styles_Handler|null
	 */
	private $preview = null;

	protected function setUp(): void {
		parent::setUp();
		$this->theme_directories = $GLOBALS['wp_theme_directories'];
		register_theme_directory( __DIR__ . '/fixtures/themes' );
		delete_site_transient( 'theme_roots' );
		add_filter( 'stylesheet', array( $this, 'theme' ) );
		add_filter( 'template', array( $this, 'theme' ) );
		add_filter( 'map_meta_cap', array( $this, 'deny_edit_css' ), 10, 2 );
		wp_clean_theme_json_cache();
	}

	protected function tearDown(): void {
		if ( $this->preview ) {
			remove_filter( 'wp_theme_json_data_user', array( $this->preview, 'filter_user_data' ), 9 );
			remove_filter( 'wp_insert_post_empty_content', array( $this->preview, 'block_styles_write' ), PHP_INT_MAX );
		}
		foreach ( get_posts( array( 'post_type' => 'wp_global_styles', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			wp_delete_post( $id, true );
		}
		remove_filter( 'stylesheet', array( $this, 'theme' ) );
		remove_filter( 'template', array( $this, 'theme' ) );
		remove_filter( 'map_meta_cap', array( $this, 'deny_edit_css' ), 10 );
		$GLOBALS['wp_theme_directories'] = $this->theme_directories;
		delete_site_transient( 'theme_roots' );
		wp_clean_theme_json_cache();
		parent::tearDown();
	}

	/**
	 * The fixture theme's stylesheet.
	 */
	public function theme(): string {
		return self::THEME;
	}

	/**
	 * Save user styles as the site editor would.
	 *
	 * @param array $data Settings and styles.
	 */
	private function save_live_styles( array $data ): void {
		$post = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
		wp_update_post(
			array(
				'ID'           => $post['ID'],
				'post_content' => wp_slash(
					wp_json_encode(
						array(
							'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
							'isGlobalStylesUserThemeJSON' => true,
						) + $data,
						JSON_UNESCAPED_SLASHES
					)
				),
			)
		);
		wp_clean_theme_json_cache();
	}

	/**
	 * The live user data.
	 */
	private function live_styles(): array {
		$post = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		return $post ? json_decode( $post['post_content'], true ) : array();
	}

	/**
	 * Map edit_css to do_not_allow, as for users without unfiltered_html on WordPress.com.
	 *
	 * @param string[] $caps Primitive caps.
	 * @param string   $cap  Requested cap.
	 * @return string[]
	 */
	public function deny_edit_css( $caps, $cap ) {
		return 'edit_css' === $cap ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * A styles request.
	 *
	 * @param array $fields Request fields.
	 */
	private static function styles( array $fields ): array {
		return array( 'type' => Global_Styles_Handler::TYPE ) + $fields;
	}

	public function test_a_change_is_merged_onto_the_live_styles_and_saved_only_on_apply(): void {
		$this->save_live_styles(
			array(
				'styles' => array(
					'typography' => array( 'fontSize' => '18px' ),
					'spacing'    => array( 'blockGap' => '2rem' ),
				),
			)
		);

		$proposal = $this->create_proposal(
			array(
				self::styles(
					array(
						'settings' => array( 'color' => array( 'palette' => array( array( 'slug' => 'accent', 'name' => 'Accent', 'color' => '#1a4f8b' ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
						'styles'   => array(
							'color'   => array( 'background' => '#fafafa' ),
							'spacing' => array( 'blockGap' => null ),
						),
					)
				),
			)
		);

		$this->assertSame( '2rem', $this->live_styles()['styles']['spacing']['blockGap'] );

		$result = Proposals::apply( $proposal['id'], $proposal['hash'] );
		$this->assert_not_wp_error( $result );
		$this->assertSame( array( 'global_styles' ), $result['results'][0]['changed'] );

		$live = $this->live_styles();
		$this->assertSame( '18px', $live['styles']['typography']['fontSize'] );
		$this->assertSame( '#fafafa', $live['styles']['color']['background'] );
		$this->assertSame( '#1a4f8b', $live['settings']['color']['palette']['custom'][0]['color'] );
		$this->assertArrayNotHasKey( 'spacing', $live['styles'] );
		$this->assertSame( '#fafafa', wp_get_global_styles( array( 'color', 'background' ) ) );
	}

	public function test_a_variation_replaces_the_live_styles_and_reset_clears_them(): void {
		$this->save_live_styles( array( 'styles' => array( 'typography' => array( 'fontSize' => '18px' ) ) ) );

		$proposal = $this->create_proposal( array( self::styles( array( 'variation' => 'midnight' ) ) ) );
		$data     = $proposal['items'][0]['change']['data'];
		$this->assertSame( 'Midnight', $proposal['items'][0]['change']['variation'] );
		$this->assertArrayNotHasKey( 'typography', $data['styles'] );
		$this->assertSame( '#0b1020', $data['settings']['color']['palette']['theme'][1]['color'] );

		$described = Proposals::to_response( $proposal )['items'][0]['description'];
		$this->assertSame( 'Switch to "Midnight"', $described[0]['to'] );

		Proposals::discard( $proposal['id'] );
		$proposal = $this->create_proposal( array( self::styles( array( 'reset' => true ) ) ) );
		$this->assert_not_wp_error( Proposals::apply( $proposal['id'], $proposal['hash'] ) );
		$this->assertSame( array( 'version', 'isGlobalStylesUserThemeJSON' ), array_keys( $this->live_styles() ) );
	}

	/**
	 * Requests the handler refuses.
	 */
	public static function invalid_requests(): array {
		return array(
			'unknown key'           => array( array( 'colors' => array() ), 'proposal_invalid_item' ),
			'reset false'           => array( array( 'reset' => false ), 'proposal_invalid_styles' ),
			'variation and reset'   => array( array( 'variation' => 'Midnight', 'reset' => true ), 'proposal_invalid_styles' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'styles as a list'      => array( array( 'styles' => array( 'red' ) ), 'proposal_invalid_styles' ),
			'unknown variation'     => array( array( 'variation' => 'Noon' ), 'proposal_invalid_styles' ),
			'unknown property'      => array( array( 'styles' => array( 'color' => array( 'sparkle' => 'yes' ) ) ), 'proposal_invalid_styles' ),
			'unsafe value'          => array( array( 'styles' => array( 'color' => array( 'background' => 'url(javascript:alert(1))' ) ) ), 'proposal_invalid_styles' ),
			'css without edit_css'  => array( array( 'styles' => array( 'css' => 'body { margin: 0 }' ) ), 'proposal_forbidden' ),
			'nothing changes'       => array( array( 'styles' => array( 'color' => array( 'background' => 'var:preset|color|base' ) ) ), 'proposal_no_changes' ),
			'variation as a number' => array( array( 'variation' => 3 ), 'proposal_invalid_styles' ),
		);
	}

	/**
	 * Each invalid request is refused with its code.
	 *
	 * @param array  $request Request fields.
	 * @param string $code    Expected error code.
	 * @dataProvider invalid_requests
	 */
	#[DataProvider( 'invalid_requests' )]
	public function test_invalid_requests_are_refused( array $request, string $code ): void {
		if ( 'nothing changes' === $this->dataName() ) {
			$this->save_live_styles( array( 'styles' => array( 'color' => array( 'background' => 'var:preset|color|base' ) ) ) );
		}
		$this->assert_wp_error_code( $code, Proposals::create( 'Styles', array( self::styles( $request ) ) ) );
	}

	public function test_custom_css_needs_edit_css_to_propose_and_review_and_cannot_hold_markup(): void {
		remove_filter( 'map_meta_cap', array( $this, 'deny_edit_css' ), 10 );
		$markup = Proposals::create( 'CSS', array( self::styles( array( 'styles' => array( 'css' => '</style><script>' ) ) ) ) );
		$this->assert_wp_error_code( 'proposal_invalid_styles', $markup );
		$this->assertStringContainsString( 'cannot contain "<"', $markup->get_error_message() );

		$proposal = $this->create_proposal( array( self::styles( array( 'styles' => array( 'blocks' => array( 'core/paragraph' => array( 'css' => 'margin: 0' ) ) ) ) ) ) );
		$this->assertTrue( Proposals::current_user_can_review( $proposal ) );

		add_filter( 'map_meta_cap', array( $this, 'deny_edit_css' ), 10, 2 );
		$this->assertFalse( Proposals::current_user_can_review( $proposal ) );
	}

	public function test_editors_cannot_propose_styles(): void {
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assert_wp_error_code( 'proposal_forbidden', Proposals::create( 'Styles', array( self::styles( array( 'reset' => true ) ) ) ) );
	}

	public function test_live_style_changes_and_theme_switches_are_conflicts(): void {
		$this->save_live_styles( array( 'styles' => array( 'color' => array( 'text' => '#111111' ) ) ) );
		$proposal = $this->create_proposal( array( self::styles( array( 'styles' => array( 'color' => array( 'text' => '#222222' ) ) ) ) ) );
		$this->assertSame( array(), Proposals::find_conflicts( $proposal ) );

		$this->save_live_styles( array( 'styles' => array( 'color' => array( 'text' => '#333333' ) ) ) );
		$this->assertSame( 'The site\'s styles changed.', Proposals::find_conflicts( $proposal )[0]['reason'] );
		$this->assert_wp_error_code( 'proposal_stale', Proposals::apply( $proposal['id'], $proposal['hash'] ) );

		remove_filter( 'stylesheet', array( $this, 'theme' ) );
		$this->assertSame( 'The site switched themes.', Proposals::find_conflicts( $proposal )[0]['reason'] );
	}

	public function test_the_preview_replaces_the_user_styles_and_blocks_writes_to_them(): void {
		$this->save_live_styles( array( 'styles' => array( 'typography' => array( 'fontSize' => '18px' ) ) ) );
		$proposal = $this->create_proposal( array( self::styles( array( 'variation' => 'Midnight' ) ) ) );
		$this->assertSame( '18px', wp_get_global_styles( array( 'typography', 'fontSize' ) ) );
		$this->assertStringNotContainsString( '#0b1020', wp_get_global_stylesheet() );

		$this->preview = new Global_Styles_Handler();
		$this->preview->start_preview( $proposal['items'] );

		$this->assertSame( 'var(--wp--preset--color--primary)', wp_get_global_styles( array( 'color', 'text' ) ) );
		$this->assertArrayNotHasKey( 'typography', WP_Theme_JSON_Resolver::get_user_data()->get_raw_data()['styles'] );
		$this->assertStringContainsString( '#0b1020', wp_get_global_stylesheet() );

		$post = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$this->assertSame( 0, wp_update_post( array( 'ID' => $post['ID'], 'post_content' => '{}' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( $post['post_content'], get_post_field( 'post_content', $post['ID'] ) );
	}

	public function test_the_preview_runs_before_the_plan_limit_so_it_shows_what_visitors_would_see(): void {
		$proposal      = $this->create_proposal( array( self::styles( array( 'variation' => 'Midnight' ) ) ) );
		$limit         = static fn() => new WP_Theme_JSON_Data( array( 'version' => WP_Theme_JSON::LATEST_SCHEMA ), 'custom' );
		$this->preview = new Global_Styles_Handler();
		add_filter( 'wp_theme_json_data_user', $limit );
		try {
			$this->preview->start_preview( $proposal['items'] );
			$this->assertStringNotContainsString( '#0b1020', wp_get_global_stylesheet() );
		} finally {
			remove_filter( 'wp_theme_json_data_user', $limit );
		}
	}

	public function test_stored_styles_are_sanitized_again_before_the_preview_and_the_save(): void {
		remove_filter( 'map_meta_cap', array( $this, 'deny_edit_css' ), 10 );
		$proposal                                = $this->create_proposal( array( self::styles( array( 'styles' => array( 'css' => 'p { margin: 0 }' ) ) ) ) );
		$item                                    = $proposal['items'][0];
		$item['change']['data']['styles']['css'] = 'p{}</style><script>alert(1)</script>';
		$item['change']['data']['styles']['color']['background'] = 'url(javascript:alert(1))';

		$this->preview = new Global_Styles_Handler();
		$this->preview->start_preview( array( $item ) );
		$this->assertStringNotContainsString( '<script', wp_get_global_stylesheet() );
		$this->assertStringNotContainsString( 'javascript:', wp_get_global_stylesheet() );
		remove_filter( 'wp_theme_json_data_user', array( $this->preview, 'filter_user_data' ), 9 );
		remove_filter( 'wp_insert_post_empty_content', array( $this->preview, 'block_styles_write' ), PHP_INT_MAX );

		// A reviewer with unfiltered_html saves without core's kses filter.
		remove_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10 );
		kses_remove_filters();
		( new Global_Styles_Handler() )->apply( $item );
		$saved = wp_json_encode( $this->live_styles(), JSON_UNESCAPED_SLASHES );
		$this->assertStringNotContainsString( 'script', $saved );
		$this->assertStringNotContainsString( 'javascript', $saved );
	}

	public function test_a_custom_preset_sharing_a_slug_with_a_theme_preset_is_still_compared(): void {
		$this->save_live_styles(
			array(
				'settings' => array(
					'color' => array(
						'palette' => array(
							'theme'  => array( array( 'slug' => 'primary', 'name' => 'Primary', 'color' => '#000000' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
							'custom' => array( array( 'slug' => 'primary', 'name' => 'Primary', 'color' => '#111111' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
						),
					),
				),
			)
		);

		$proposal = $this->create_proposal( array( self::styles( array( 'settings' => array( 'color' => array( 'palette' => array( array( 'slug' => 'primary', 'name' => 'Primary', 'color' => '#222222' ) ) ) ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assert_not_wp_error( Proposals::apply( $proposal['id'], $proposal['hash'] ) );
		$this->assertSame( '#222222', $this->live_styles()['settings']['color']['palette']['custom'][0]['color'] );
	}

	public function test_descriptions_name_each_changed_value_in_plain_terms(): void {
		$proposal = $this->create_proposal(
			array(
				self::styles(
					array(
						'settings' => array( 'color' => array( 'palette' => array( 'theme' => array( array( 'slug' => 'primary', 'name' => 'Primary', 'color' => '#1a4f8b' ) ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
						'styles'   => array(
							'blocks' => array( 'core/post-title' => array( 'color' => array( 'text' => 'var:preset|color|primary' ) ) ),
						),
					)
				),
			)
		);

		$entries = array_column( Proposals::to_response( $proposal )['items'][0]['description'], null, 'label' );
		$this->assertSame( array( 'Theme default', '#1a4f8b' ), array( $entries['Settings › Color › Palette › Primary › Color']['from'], $entries['Settings › Color › Palette › Primary › Color']['to'] ) );
		$this->assertSame( 'Color preset "primary"', $entries['Title › Color › Text']['to'] );
	}

	/**
	 * Stored items the engine could not have produced.
	 */
	public static function invalid_items(): array {
		return array(
			'no stylesheet'       => array( static fn( $item ) => array_merge( $item, array( 'target' => array( 'stylesheet' => '' ) ) ) ),
			'negative post'       => array( static fn( $item ) => array_replace_recursive( $item, array( 'base' => array( 'post_id' => -1 ) ) ) ),
			'data not user data'  => array( static fn( $item ) => array_replace_recursive( $item, array( 'change' => array( 'data' => array( 'isGlobalStylesUserThemeJSON' => false ) ) ) ) ),
			'base not user data'  => array( static fn( $item ) => array_merge( $item, array( 'base' => array( 'post_id' => 0, 'data' => array() ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'unknown change key'  => array( static fn( $item ) => array_replace_recursive( $item, array( 'change' => array( 'css' => 'x' ) ) ) ),
			'variation and reset' => array( static fn( $item ) => array_replace_recursive( $item, array( 'change' => array( 'variation' => 'Midnight', 'reset' => true ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'reset not true'      => array( static fn( $item ) => array_replace_recursive( $item, array( 'change' => array( 'reset' => 1 ) ) ) ),
		);
	}

	/**
	 * Each invalid shape is refused.
	 *
	 * @param callable $mutate Turns a valid item into an invalid one.
	 * @dataProvider invalid_items
	 */
	#[DataProvider( 'invalid_items' )]
	public function test_stored_styles_the_engine_could_not_produce_are_invalid( callable $mutate ): void {
		$proposal = $this->create_proposal( array( self::styles( array( 'reset' => true, 'styles' => array( 'color' => array( 'text' => '#222222' ) ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$handler  = new Global_Styles_Handler();
		$item     = $proposal['items'][0];
		$this->assertTrue( $handler->is_valid( $item ) );
		$this->assertFalse( $handler->is_valid( $mutate( $item ) ) );
	}
}
