<?php
/**
 * Tests for proposed site settings.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Site_Settings_Handler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Title, tagline, homepage, posts page, logo and icon.
 *
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Site_Settings_Handler
 */
#[CoversClass( Site_Settings_Handler::class )]
class Proposals_Site_Settings_Test extends Proposals_TestCase {

	/**
	 * Options the tests change, restored afterwards.
	 */
	const OPTIONS = array( 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts', 'site_logo', 'site_icon' );

	/**
	 * Option values before the test.
	 *
	 * @var array<string, mixed>
	 */
	private $saved = array();

	/**
	 * The handler a test started a preview with, whose filters tearDown removes.
	 *
	 * @var Site_Settings_Handler|null
	 */
	private $preview = null;

	protected function setUp(): void {
		parent::setUp();
		foreach ( self::OPTIONS as $option ) {
			$this->saved[ $option ] = get_option( $option );
		}
		update_option( 'blogname', 'Live title' );
		update_option( 'blogdescription', 'Live tagline' );
		update_option( 'show_on_front', 'posts' );
		remove_theme_mod( 'custom_logo' );
		delete_option( 'site_logo' );
		update_option( 'site_icon', 0 );
	}

	protected function tearDown(): void {
		foreach ( $this->saved as $option => $value ) {
			false === $value ? delete_option( $option ) : update_option( $option, $value );
		}
		if ( $this->preview ) {
			foreach ( self::OPTIONS as $option ) {
				remove_filter( "pre_option_{$option}", array( $this->preview, 'filter_option' ), PHP_INT_MAX );
				remove_filter( "pre_update_option_{$option}", array( $this->preview, 'block_option_write' ), PHP_INT_MAX );
			}
			remove_filter( 'theme_mod_custom_logo', array( $this->preview, 'filter_custom_logo' ), PHP_INT_MAX );
			remove_filter( 'pre_set_theme_mod_custom_logo', array( $this->preview, 'block_option_write' ), PHP_INT_MAX );
		}
		remove_theme_mod( 'custom_logo' );
		parent::tearDown();
	}

	/**
	 * An image attachment.
	 */
	private function image(): int {
		$id               = wp_insert_attachment(
			array(
				'post_title'     => 'Logo',
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			),
			'logo.png'
		);
		$this->post_ids[] = $id;
		return $id;
	}

	/**
	 * Propose settings, failing the test on error.
	 *
	 * @param array $settings Requested settings.
	 */
	private function propose( array $settings ): array {
		$result = Proposals::create( 'Rebrand', array( array( 'type' => Site_Settings_Handler::TYPE ) + $settings ) );
		$this->assert_not_wp_error( $result );
		return $result['proposal'];
	}

	public function test_each_setting_is_staged_without_changing_the_live_site_and_applied_on_approval(): void {
		$about    = $this->create_post( array( 'post_title' => 'About' ) );
		$news     = $this->create_post( array( 'post_title' => 'News' ) );
		$logo     = $this->image();
		$icon     = $this->image();
		$proposal = $this->propose(
			array(
				'title'      => 'Plans & Pricing',
				'tagline'    => '',
				'homepage'   => $about,
				'posts_page' => (string) $news,
				'logo'       => $logo,
				'icon'       => $icon,
			)
		);

		$this->assertSame( 'Live title', get_option( 'blogname' ) );
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
		$this->assertSame( array( 'setting:title', 'setting:tagline', 'setting:homepage', 'setting:posts_page', 'setting:logo', 'setting:icon' ), $this->stored_targets( $proposal['id'] ) );

		$this->assert_not_wp_error( Proposals::apply( $proposal['id'], $proposal['hash'] ) );

		$this->assertSame( 'Plans &amp; Pricing', get_option( 'blogname' ) );
		$this->assertSame( '', get_option( 'blogdescription' ) );
		$this->assertSame( 'page', get_option( 'show_on_front' ) );
		$this->assertSame( $about, (int) get_option( 'page_on_front' ) );
		$this->assertSame( $news, (int) get_option( 'page_for_posts' ) );
		$this->assertSame( $logo, (int) get_option( 'site_logo' ) );
		$this->assertSame( $icon, (int) get_option( 'site_icon' ) );
		$this->assertSame( array( 'title', 'tagline', 'homepage', 'posts_page', 'logo', 'icon' ), $this->stored( $proposal['id'] )['review']['results'][0]['changed'] );
	}

	/**
	 * Target keys of a stored proposal.
	 *
	 * @param int $proposal_id Proposal ID.
	 */
	private function stored_targets( int $proposal_id ): array {
		return ( new Site_Settings_Handler() )->targets( $this->stored( $proposal_id )['items'][0] );
	}

	/**
	 * Ways a site can hold its logo.
	 */
	public static function stored_logos(): array {
		return array(
			'site_logo and the theme mod' => array( false ),
			'the theme mod alone'         => array( true ),
		);
	}

	/**
	 * @dataProvider stored_logos
	 *
	 * @param bool $theme_mod_only Whether the logo predates core's site_logo option, from WordPress 5.8.
	 */
	#[DataProvider( 'stored_logos' )]
	public function test_removing_the_logo_and_showing_latest_posts_clear_the_live_values( bool $theme_mod_only ): void {
		$page = $this->create_post();
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );
		if ( $theme_mod_only ) {
			remove_filter( 'pre_set_theme_mod_custom_logo', '_sync_custom_logo_to_site_logo' );
		}
		set_theme_mod( 'custom_logo', $this->image() );
		add_filter( 'pre_set_theme_mod_custom_logo', '_sync_custom_logo_to_site_logo' );
		$this->assertSame( $theme_mod_only, false === get_option( 'site_logo' ) );

		$proposal = $this->propose(
			array(
				'homepage' => 0,
				'logo'     => 0,
			)
		);
		$this->assert_not_wp_error( Proposals::apply( $proposal['id'], $proposal['hash'] ) );

		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
		$this->assertFalse( get_option( 'site_logo' ) );
		$this->assertFalse( get_theme_mod( 'custom_logo' ), 'The theme mod goes too, or the old logo shows again.' );
	}

	public function test_unchanged_settings_are_dropped_and_a_request_with_none_left_is_refused(): void {
		$proposal = $this->propose(
			array(
				'title'   => 'Live title',
				'tagline' => 'New tagline',
			)
		);
		$this->assertSame( array( 'tagline' ), array_keys( $this->stored( $proposal['id'] )['items'][0]['change'] ) );

		$this->assert_wp_error_code( 'proposal_no_changes', Proposals::create( 'Same', array( array( 'type' => Site_Settings_Handler::TYPE, 'title' => 'Live title' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	/**
	 * @dataProvider invalid_requests
	 *
	 * @param callable $request Builds the request.
	 * @param string   $code    Expected error code.
	 */
	#[DataProvider( 'invalid_requests' )]
	public function test_invalid_settings_are_refused( callable $request, string $code ): void {
		$result = Proposals::create( 'Bad', array( array( 'type' => Site_Settings_Handler::TYPE ) + $request( $this ) ) );

		$this->assert_wp_error_code( $code, $result );
	}

	/**
	 * Requests build() must refuse.
	 *
	 * @return array<string, array{callable, string}>
	 */
	public static function invalid_requests(): array {
		return array(
			'an unknown setting'              => array( static fn() => array( 'permalink_structure' => '/%postname%/' ), 'proposal_invalid_item' ),
			'a title that is not text'        => array( static fn() => array( 'title' => array( 'x' ) ), 'proposal_invalid_setting' ),
			'a homepage that is not an ID'    => array( static fn() => array( 'homepage' => 'about' ), 'proposal_invalid_setting' ),
			'a post as the homepage'          => array( static fn( $test ) => array( 'homepage' => $test->create_post( array( 'post_type' => 'post' ) ) ), 'proposal_invalid_setting' ),
			'a draft page as the posts page'  => array( static fn( $test ) => array( 'posts_page' => $test->create_post( array( 'post_status' => 'draft' ) ) ), 'proposal_invalid_setting' ),
			'one page for both'               => array(
				static function ( $test ) {
					$page = $test->create_post();
					return array(
						'homepage'   => $page,
						'posts_page' => $page,
					);
				},
				'proposal_invalid_setting',
			),
			'the live posts page as homepage' => array(
				static function ( $test ) {
					$page = $test->create_post();
					update_option( 'page_for_posts', $page );
					return array( 'homepage' => $page );
				},
				'proposal_invalid_setting',
			),
			'a page as the logo'              => array( static fn( $test ) => array( 'logo' => $test->create_post() ), 'proposal_invalid_setting' ),
			'a user without manage_options'   => array(
				static function ( $test ) {
					wp_set_current_user( $test->user( 'editor' ) );
					return array( 'title' => 'Mine now' );
				},
				'proposal_forbidden',
			),
		);
	}

	public function test_live_changes_and_unpublished_pages_are_conflicts_and_nothing_is_applied(): void {
		$page     = $this->create_post();
		$proposal = $this->propose(
			array(
				'title'    => 'New title',
				'homepage' => $page,
			)
		);

		wp_update_post(
			array(
				'ID'          => $page,
				'post_status' => 'draft',
			)
		);
		update_option( 'blogname', 'Edited live' );

		$this->assertSame( array( 'title', 'homepage' ), array_column( Proposals::find_conflicts( $this->stored( $proposal['id'] ) ), 'setting' ) );
		$this->assert_wp_error_code( 'proposal_stale', Proposals::apply( $proposal['id'], $proposal['hash'] ) );
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
	}

	public function test_a_live_posts_page_moved_onto_the_proposed_homepage_is_a_conflict(): void {
		$page     = $this->create_post();
		$proposal = $this->propose( array( 'homepage' => $page ) );

		update_option( 'page_for_posts', $page );

		$this->assertSame( array( 'homepage' ), array_column( Proposals::find_conflicts( $this->stored( $proposal['id'] ) ), 'setting' ) );
	}

	public function test_the_preview_overlays_only_the_proposed_settings_and_blocks_writes_to_them(): void {
		$page = $this->create_post();
		set_theme_mod( 'custom_logo', $this->image() );
		$proposal = $this->propose(
			array(
				'title'    => 'Preview title',
				'homepage' => $page,
				'logo'     => 0,
			)
		);

		$this->preview = new Site_Settings_Handler();
		$this->preview->start_preview( $this->stored( $proposal['id'] )['items'] );

		$this->assertSame( 'Preview title', get_bloginfo( 'name' ) );
		$this->assertSame( 'Live tagline', get_bloginfo( 'description' ) );
		$this->assertSame( 'page', get_option( 'show_on_front' ) );
		$this->assertSame( $page, (int) get_option( 'page_on_front' ) );
		$this->assertFalse( get_theme_mod( 'custom_logo' ) );

		update_option( 'blogname', 'Saved during the preview' );
		remove_filter( 'pre_option_blogname', array( $this->preview, 'filter_option' ), PHP_INT_MAX );
		$this->assertSame( 'Live title', get_option( 'blogname' ) );
		$this->assertTrue( update_option( 'blogdescription', 'Not proposed' ), 'Settings outside the proposal can still be saved.' );
	}

	public function test_settings_and_post_changes_share_a_proposal_and_review_needs_both_capabilities(): void {
		$page     = $this->create_post();
		$result   = Proposals::create(
			'Refresh',
			array(
				array(
					'post_id' => $page,
					'title'   => 'Plans',
				),
				array(
					'type'  => Site_Settings_Handler::TYPE,
					'title' => 'Refreshed',
				),
			)
		);
		$proposal = $result['proposal'];

		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertFalse( Proposals::current_user_can_review( $proposal ), 'An editor can edit the page but not the settings.' );

		$this->assertSame( 'Site title', Proposals::to_response( $proposal )['items'][1]['description'][0]['label'] );
	}

	public function test_descriptions_name_pages_and_images(): void {
		$page     = $this->create_post( array( 'post_title' => 'About' ) );
		$logo     = $this->image();
		$proposal = $this->propose(
			array(
				'homepage' => $page,
				'logo'     => $logo,
				'title'    => 'Plans & "Pricing"',
			)
		);

		$description = Proposals::to_response( $proposal )['items'][0]['description'];

		$this->assertSame( 'Latest posts', $description[0]['from'] );
		$this->assertSame( "About (page $page)", $description[0]['to'] );
		$this->assertSame( array( 'id' => 0 ), $description[1]['from'] );
		$this->assertSame( $logo, $description[1]['to']['id'] );
		$this->assertSame( 'Plans & "Pricing"', $description[2]['to'], 'Core stores the title escaped; chat shows it as typed.' );
		$this->assertSame( 'Note', end( $description )['label'] );
	}

	/**
	 * Stored items build() could not produce.
	 */
	public static function tampered_items(): array {
		return array(
			'an unlisted setting'           => array(
				static function ( array $item ): array {
					$item['change']['users_can_register'] = array(
						'from' => 0,
						'to'   => 1,
					);
					$item['target']['settings'][]         = 'users_can_register';
					return $item;
				},
			),
			'a target without its settings' => array(
				static function ( array $item ): array {
					$item['target'] = array( 'posts' => array( 1 ) );
					return $item;
				},
			),
		);
	}

	/**
	 * @dataProvider tampered_items
	 *
	 * @param callable $tamper Changes the stored item.
	 */
	#[DataProvider( 'tampered_items' )]
	public function test_stored_settings_the_engine_could_not_produce_are_invalid( callable $tamper ): void {
		$proposal            = $this->propose( array( 'title' => 'New' ) );
		$payload             = $this->stored_payload( $proposal['id'] );
		$payload['items'][0] = $tamper( $payload['items'][0] );
		$this->write_payload_directly( $proposal['id'], (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES ) );

		$this->assertSame( array(), $this->stored( $proposal['id'] )['items'] );
		$this->assert_wp_error_code( 'proposal_invalid', Proposals::apply( $proposal['id'], $this->stored( $proposal['id'] )['hash'] ) );
	}
}
