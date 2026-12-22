<?php
/**
 * Tests for the WordPress Agent teaser.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Agents_Manager\Agents_Manager;
use Automattic\Jetpack\Agents_Manager\Sidebar_Open_Preservation;
use Automattic\Jetpack\Constants;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/expiry-notices/expiry-notices.php';
//phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath
require_once \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-agent-teaser/class-wpcom-agent-teaser.php';
require_once __DIR__ . '/../ai-launchpad/fixtures/trait-uses-block-theme.php';
require_once __DIR__ . '/fixtures/trait-test-helpers.php';
require_once ABSPATH . 'wp-includes/class-wp-admin-bar.php';

/**
 * Test class for WPCOM_Agent_Teaser.
 *
 * Each test runs in its own process: Brain Monkey defines big_sky_is_enabled() and
 * ExPlat\assign_current_user(), and other features change behaviour once those exist.
 *
 * @covers \WPCOM_Agent_Teaser
 * @covers ::wpcom_site_has_free_plan
 * @covers ::wpcom_is_english_user
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[CoversClass( WPCOM_Agent_Teaser::class )]
#[CoversFunction( 'wpcom_site_has_free_plan' )]
#[CoversFunction( 'wpcom_is_english_user' )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class WPCOM_Agent_Teaser_Test extends \WorDBless\BaseTestCase {

	use AI_Launchpad_Uses_Block_Theme;
	use WPCOM_Agent_Teaser_Test_Helpers;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		\Brain\Monkey\setUp();
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		$this->restore_theme_directories();
		Constants::clear_constants();
		unset( $GLOBALS['wpcom_get_site_purchases_test_value'], $_GET['preview'], $_GET['agent-ready'] );
		\Brain\Monkey\tearDown();
		parent::tear_down();
	}

	/**
	 * Stubs an administrator of an eligible site, with the given parts replaced. ExPlat is left to each test.
	 *
	 * The default is an English-language administrator of a Free Simple site, not staging and not
	 * agency-managed, that has never had the agent and uses a block theme.
	 *
	 * @param array $overrides Any of: is_simple, role, locale, purchases, lookup_skipped, staging, agency, big_sky,
	 *                         big_sky_enable, block_theme. A null big_sky leaves big_sky_is_enabled() undefined;
	 *                         a null big_sky_enable leaves the option unset.
	 */
	private function stub_eligible( array $overrides = array() ) {
		$state = array_merge(
			array(
				'is_simple'      => true,
				'role'           => 'administrator',
				'locale'         => '',
				'purchases'      => array(),
				'lookup_skipped' => false,
				'staging'        => false,
				'agency'         => false,
				'big_sky'        => false,
				'big_sky_enable' => null,
				'block_theme'    => true,
			),
			$overrides
		);

		if ( null !== $state['big_sky_enable'] ) {
			update_option( 'big_sky_enable', $state['big_sky_enable'] );
		}

		Constants::set_constant( 'IS_WPCOM', $state['is_simple'] );
		$this->log_in_as( (string) $state['role'], (string) $state['locale'] );
		$GLOBALS['wpcom_get_site_purchases_test_value'] = $state['purchases'];

		if ( $state['lookup_skipped'] ) {
			// As wpcom_get_site_purchases() does for the rest of a request in which it timed out on the cache lock.
			add_filter(
				'wpcom_simple_skip_purchase_lookup',
				static function ( $skip, $blog_id ) {
					return get_current_blog_id() === $blog_id ? true : $skip;
				},
				10,
				2
			);
		}

		if ( $state['staging'] ) {
			update_option( 'wpcom_is_staging_site', 1 );
		}

		if ( $state['agency'] ) {
			update_option( 'is_fully_managed_agency_site', 1 );
		}

		if ( null !== $state['big_sky'] ) {
			Functions\when( 'big_sky_is_enabled' )->justReturn( $state['big_sky'] );
		}

		if ( $state['block_theme'] ) {
			$this->use_block_theme();
		}
	}

	/**
	 * Makes the request a wp-admin screen.
	 *
	 * @param string $id              The screen ID.
	 * @param bool   $is_block_editor Whether the screen is a block editor.
	 */
	private function set_screen( $id = 'post', $is_block_editor = true ) {
		set_current_screen( $id );
		get_current_screen()->is_block_editor( $is_block_editor );
	}

	/**
	 * Forces the assignment through the override filter.
	 *
	 * @param bool $is_treatment What the override filter returns.
	 */
	private function force_treatment( $is_treatment ) {
		add_filter(
			'wpcom_agent_teaser_override_is_treatment',
			static function () use ( $is_treatment ) {
				return $is_treatment;
			}
		);
	}

	/**
	 * Makes the Agents Manager load the teaser: an administrator in the treatment, on the post editor.
	 */
	private function activate_teaser() {
		$this->log_in_as( 'administrator' );
		$this->force_treatment( true );
		$this->set_screen();
	}

	/**
	 * Opens the new-post screen on an auto-draft, as post-new.php does.
	 *
	 * @return int The auto-draft's ID.
	 */
	private function open_new_post() {
		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Auto Draft',
				'post_status' => 'auto-draft',
			)
		);

		$GLOBALS['pagenow']     = 'post-new.php';
		$GLOBALS['post']        = get_post( $post_id );
		$_SERVER['REQUEST_URI'] = '/wp-admin/post-new.php';

		return $post_id;
	}

	/**
	 * A plan purchase as wpcom_get_site_purchases() returns it.
	 *
	 * @param string $slug The product slug.
	 * @return object
	 */
	private static function plan( $slug ) {
		return (object) array(
			'product_slug' => $slug,
			'product_type' => 'bundle',
			'expiry_date'  => '2027-01-01 00:00:00',
		);
	}

	/**
	 * An eligible administrator gets the treatment ExPlat assigns.
	 */
	public function test_eligible_admin_gets_the_explat_variation() {
		$this->stub_eligible();
		Functions\expect( 'ExPlat\assign_current_user' )->once()->with( 'calypso_site_agent_discovery_free_202612_v1' )->andReturn( 'wp_agent_promotion' );

		$this->assertTrue( WPCOM_Agent_Teaser::is_treatment() );
	}

	/**
	 * British English counts as English.
	 */
	public function test_british_english_admin_is_assigned() {
		$this->stub_eligible( array( 'locale' => 'en_GB' ) );
		Functions\expect( 'ExPlat\assign_current_user' )->once()->andReturn( 'wp_agent_promotion' );

		$this->assertTrue( WPCOM_Agent_Teaser::is_treatment() );
	}

	/**
	 * After a switch of site or user in the same request, each site and user gets its own answer.
	 */
	public function test_each_site_and_user_gets_its_own_answer() {
		$this->stub_eligible();
		Functions\expect( 'ExPlat\assign_current_user' )->twice()->andReturn( 'wp_agent_promotion', 'control' );
		$admin_id = get_current_user_id();

		$this->assertTrue( WPCOM_Agent_Teaser::is_treatment() );

		// As switch_to_blog() does.
		$GLOBALS['blog_id'] = 2;
		$this->assertFalse( WPCOM_Agent_Teaser::is_treatment() );

		$GLOBALS['blog_id'] = 1;
		$this->log_in_as( 'editor' );
		$this->assertFalse( WPCOM_Agent_Teaser::is_treatment() );

		wp_set_current_user( $admin_id );
		$this->assertTrue( WPCOM_Agent_Teaser::is_treatment() );
	}

	/**
	 * Each failed rule gives no treatment, and the user is never assigned.
	 *
	 * @dataProvider ineligible_requests
	 *
	 * @param array $overrides The part of an eligible request that fails.
	 */
	#[DataProvider( 'ineligible_requests' )]
	public function test_ineligible_request_is_not_assigned( array $overrides ) {
		$this->stub_eligible( $overrides );
		Functions\expect( 'ExPlat\assign_current_user' )->never();

		$this->assertFalse( WPCOM_Agent_Teaser::is_treatment() );
	}

	/**
	 * Data provider for test_ineligible_request_is_not_assigned.
	 *
	 * @return array
	 */
	public static function ineligible_requests() {
		return array(
			'not a Simple site'                  => array( array( 'is_simple' => false ) ),
			'an Editor, not an admin'            => array( array( 'role' => 'editor' ) ),
			'a language other than English'      => array( array( 'locale' => 'de_DE' ) ),
			'a Personal plan'                    => array( array( 'purchases' => array( self::plan( 'personal-bundle' ) ) ) ),
			'a purchase lookup that was skipped' => array( array( 'lookup_skipped' => true ) ),
			'a staging site'                     => array( array( 'staging' => true ) ),
			'a fully managed agency site'        => array( array( 'agency' => true ) ),
			'a site that has had the agent'      => array( array( 'big_sky' => true ) ),
			'the agent switched off in Settings' => array( array( 'big_sky_enable' => '0' ) ),
			'a classic theme'                    => array( array( 'block_theme' => false ) ),
			'no big_sky_is_enabled() helper'     => array( array( 'big_sky' => null ) ),
		);
	}

	/**
	 * Without ExPlat, an eligible administrator gets no treatment.
	 */
	public function test_missing_explat_gives_no_treatment() {
		$this->stub_eligible();

		$this->assertFalse( WPCOM_Agent_Teaser::is_treatment() );
	}

	/**
	 * The override replaces every site rule and the assignment, but still needs an administrator.
	 *
	 * @dataProvider overrides
	 *
	 * @param bool  $override     What the override filter returns.
	 * @param array $overrides    The parts of an eligible request that differ.
	 * @param bool  $is_treatment Whether the user gets the treatment.
	 */
	#[DataProvider( 'overrides' )]
	public function test_override_applies_to_an_admin_only( $override, array $overrides, $is_treatment ) {
		$this->stub_eligible( $overrides );
		Functions\expect( 'ExPlat\assign_current_user' )->never();
		$this->force_treatment( $override );

		$this->assertSame( $is_treatment, WPCOM_Agent_Teaser::is_treatment() );
	}

	/**
	 * Data provider for test_override_applies_to_an_admin_only.
	 *
	 * @return array
	 */
	public static function overrides() {
		// A paid Atomic site, for a German user, that fails every other rule too.
		$ineligible_site = array(
			'is_simple'   => false,
			'locale'      => 'de_DE',
			'purchases'   => array( self::plan( 'business-bundle' ) ),
			'staging'     => true,
			'agency'      => true,
			'big_sky'     => true,
			'block_theme' => false,
		);

		return array(
			'the treatment, on an ineligible site' => array( true, $ineligible_site, true ),
			'the treatment, for an Editor'         => array( true, array( 'role' => 'editor' ), false ),
			'control, on an eligible site'         => array( false, array(), false ),
		);
	}

	/**
	 * Any variation but the test group is not the treatment.
	 *
	 * @dataProvider unknown_variations
	 *
	 * @param string|null $variation What ExPlat returns.
	 */
	#[DataProvider( 'unknown_variations' )]
	public function test_unknown_variation_is_not_treatment( $variation ) {
		$this->stub_eligible();
		Functions\expect( 'ExPlat\assign_current_user' )->once()->andReturn( $variation );

		$this->assertFalse( WPCOM_Agent_Teaser::is_treatment() );
	}

	/**
	 * Data provider for test_unknown_variation_is_not_treatment.
	 *
	 * @return array
	 */
	public static function unknown_variations() {
		return array(
			'control'       => array( 'control' ),
			'another group' => array( 'something_else' ),
			'no assignment' => array( null ),
		);
	}

	/**
	 * An error thrown inside ExPlat, which catches only exceptions, is not the treatment.
	 */
	public function test_explat_error_is_not_treatment() {
		$this->stub_eligible();
		Functions\expect( 'ExPlat\assign_current_user' )->once()->andThrow( new \Error( 'ExPlat failed.' ) );
		$logged = array(
			'feature' => '',
			'message' => '',
			'extra'   => '',
		);
		Functions\expect( 'log2logstash' )->once()->andReturnUsing(
			static function ( $payload ) use ( &$logged ) {
				$logged = $payload;
			}
		);

		$this->assertFalse( WPCOM_Agent_Teaser::is_treatment() );
		$this->assertSame( 'atomic_agent_teaser', $logged['feature'] );
		$this->assertSame( 'explat_error', $logged['message'] );
		$this->assertSame(
			array(
				'class'   => 'Error',
				'message' => 'ExPlat failed.',
			),
			json_decode( $logged['extra'], true )
		);
	}

	/**
	 * The upgrade link goes to the plan upgrade flow with exactly the five parameters it reads.
	 */
	public function test_upgrade_url_has_exactly_the_five_parameters() {
		// wpcom_get_site_slug() loads before Patchwork, so it can't be stubbed. Off WordPress.com it gives the home URL's host.
		update_option( 'home', 'https://example.wordpress.com' );
		$this->assertSame( 'example.wordpress.com', wpcom_get_site_slug() );
		$redirect_to = 'https://example.wordpress.com/wp-admin/post.php?post=5&action=edit&ai-open=true';
		$cancel_to   = 'https://example.wordpress.com/wp-admin/post.php?post=5&action=edit';

		$url = WPCOM_Agent_Teaser::get_upgrade_url( 'agent-discovery-editor', $redirect_to, $cancel_to );

		$this->assertSame( 'https', wp_parse_url( $url, PHP_URL_SCHEME ) );
		$this->assertSame( 'wordpress.com', wp_parse_url( $url, PHP_URL_HOST ) );
		$this->assertSame( '/setup/plan-upgrade', wp_parse_url( $url, PHP_URL_PATH ) );
		$this->assertSame(
			array(
				'siteSlug'    => 'example.wordpress.com',
				'feature'     => 'big-sky',
				'source'      => 'agent-discovery-editor',
				'redirect_to' => $redirect_to,
				'cancel_to'   => $cancel_to,
			),
			self::query_of( $url )
		);
	}

	/**
	 * An upgrade started outside the editor comes back where the paid plans' AI Editor menu item goes:
	 * the edit canvas in easy mode with the agent open, on the static front page when there is one.
	 *
	 * @dataProvider front_pages
	 *
	 * @param string $show_on_front The `show_on_front` option.
	 * @param int    $page_on_front The `page_on_front` option.
	 * @param string $expected      The Site Editor URL, relative to wp-admin.
	 */
	#[DataProvider( 'front_pages' )]
	public function test_site_editor_return_url_opens_the_agent( $show_on_front, $page_on_front, $expected ) {
		update_option( 'show_on_front', $show_on_front );
		update_option( 'page_on_front', $page_on_front );

		$this->assertSame( admin_url( $expected ), WPCOM_Agent_Teaser::get_site_editor_return_url() );
	}

	/**
	 * Data provider for test_site_editor_return_url_opens_the_agent.
	 *
	 * @return array
	 */
	public static function front_pages() {
		return array(
			'a static front page'            => array( 'page', 42, 'site-editor.php?canvas=edit&p=%2Fpage%2F42&easy-mode=true&ai-open=true&agent-ready=true' ),
			'latest posts'                   => array( 'posts', 42, 'site-editor.php?canvas=edit&easy-mode=true&ai-open=true&agent-ready=true' ),
			'a static front page not chosen' => array( 'page', 0, 'site-editor.php?canvas=edit&easy-mode=true&ai-open=true&agent-ready=true' ),
		);
	}

	/**
	 * An upgrade started on a new post comes back to that post, not to another new one.
	 */
	public function test_editor_teaser_data_returns_a_new_post_to_itself() {
		$this->activate_teaser();
		$post_id   = $this->open_new_post();
		$edit_link = get_edit_post_link( $post_id, 'raw' );
		$this->assertStringContainsString( 'post.php?post=' . $post_id . '&action=edit', (string) $edit_link );

		$query = self::query_of( WPCOM_Agent_Teaser::add_inline_data( array() )['teaser']['upgradeUrl'] );

		$this->assertSame( 'agent-discovery-editor', $query['source'] );
		$this->assertSame( $edit_link . '&ai-open=true&agent-ready=true', $query['redirect_to'] );
		$this->assertSame( $edit_link, $query['cancel_to'] );
	}

	/**
	 * A new post with no edit link, as WordPress.com gives the mobile app, comes back to the screen it
	 * started on.
	 */
	public function test_editor_teaser_data_without_an_edit_link_returns_to_the_current_screen() {
		$this->activate_teaser();
		$this->open_new_post();
		add_filter( 'get_edit_post_link', '__return_empty_string' );

		$query = self::query_of( WPCOM_Agent_Teaser::add_inline_data( array() )['teaser']['upgradeUrl'] );

		$this->assertSame( 'http://example.org/wp-admin/post-new.php?ai-open=true&agent-ready=true', $query['redirect_to'] );
		$this->assertSame( 'http://example.org/wp-admin/post-new.php', $query['cancel_to'] );
	}

	/**
	 * An upgrade started on an existing post, or in the Site Editor, comes back to the screen it started
	 * on: the request on the admin's origin.
	 */
	public function test_editor_teaser_data_returns_to_the_current_screen() {
		$this->activate_teaser();
		$GLOBALS['pagenow']     = 'post.php';
		$_SERVER['REQUEST_URI'] = '/wp-admin/post.php?post=5&action=edit';
		$this->assertSame( 'http://example.org/wp-admin/', admin_url() );

		$query = self::query_of( WPCOM_Agent_Teaser::add_inline_data( array() )['teaser']['upgradeUrl'] );

		$this->assertSame( 'http://example.org/wp-admin/post.php?post=5&action=edit&ai-open=true&agent-ready=true', $query['redirect_to'] );
		$this->assertSame( 'http://example.org/wp-admin/post.php?post=5&action=edit', $query['cancel_to'] );
	}

	/**
	 * A customer back from an upgrade is told the agent is ready, and only once it is on.
	 *
	 * @dataProvider ready_notice_requests
	 *
	 * @param bool $has_argument Whether the address carries the notice's argument.
	 * @param bool $agent_on     Whether the agent is on.
	 * @param bool $expected     Whether the notice shows.
	 */
	#[DataProvider( 'ready_notice_requests' )]
	public function test_ready_notice_shows_after_an_upgrade_that_turned_the_agent_on( $has_argument, $agent_on, $expected ) {
		Functions\when( 'big_sky_is_enabled' )->justReturn( $agent_on );
		Functions\when( 'big_sky_is_available_for_site' )->justReturn( true );
		if ( $has_argument ) {
			$_GET['agent-ready'] = 'true';
		}

		WPCOM_Agent_Teaser::add_ready_notice();

		$script = implode( "\n", (array) wp_scripts()->get_data( 'wp-notices', 'after' ) );
		$this->assertSame( $expected, str_contains( $script, 'The WordPress Agent is ready on your site.' ) );
	}

	/**
	 * Data provider for test_ready_notice_shows_after_an_upgrade_that_turned_the_agent_on.
	 *
	 * @return array
	 */
	public static function ready_notice_requests() {
		return array(
			'back from an upgrade, agent on' => array( true, true, true ),
			'back from an upgrade, no agent' => array( true, false, false ),
			'any other editor visit'         => array( false, true, false ),
		);
	}

	/**
	 * WordPress takes the notice's argument off the address, so a reload does not show the notice again.
	 */
	public function test_ready_notice_argument_is_removed_from_the_address() {
		$this->assertContains( 'agent-ready', wp_removable_query_args() );
	}

	/**
	 * Where another variant loads, such as the real agent, the teaser's hooks change nothing, even for a
	 * user in the treatment.
	 */
	public function test_hooks_change_nothing_when_another_variant_loads() {
		$this->activate_teaser();
		// Before the teaser's filter, as the Agents Manager resolves the real agent's variant.
		add_filter(
			'agents_manager_variant',
			static function () {
				return 'gutenberg';
			},
			1
		);
		Agents_Manager::init();
		$this->assertSame( 'gutenberg', Agents_Manager::get_active_variant() );

		$data = array( 'sectionName' => 'gutenberg' );

		$this->assertSame( $data, WPCOM_Agent_Teaser::add_inline_data( $data ) );
		$this->assertTrue( WPCOM_Agent_Teaser::filter_pre_render_sidebar( true, 'gutenberg' ) );
		// Another consumer's opt-out stands.
		$this->assertFalse( WPCOM_Agent_Teaser::filter_pre_render_sidebar( false, 'gutenberg' ) );
		// As a caller that passes no variant would call it.
		$this->assertTrue( WPCOM_Agent_Teaser::filter_pre_render_sidebar( true ) );

		$admin_bar = new \WP_Admin_Bar();
		Agents_Manager::get_instance()->add_ai_chat_button( $admin_bar );
		WPCOM_Agent_Teaser::add_admin_bar_button( $admin_bar );
		WPCOM_Agent_Teaser::add_pending_button_style();

		$node = $admin_bar->get_node( 'agents-manager-ai-chat' );
		$this->assertStringNotContainsString( 'agents-manager-teaser-pending', (string) ( $node->meta['class'] ?? '' ) );
		$this->assertStringNotContainsString( 'agents-manager-teaser-pending', implode( "\n", (array) wp_styles()->get_data( 'admin-bar', 'after' ) ) );
	}

	/**
	 * On a post editor screen, the Agents Manager loads the teaser for the treatment only, and never in place
	 * of another variant.
	 *
	 * @dataProvider assignments
	 *
	 * @param bool        $is_treatment Whether the user is in the treatment.
	 * @param string|null $variant      The variant the teaser asks for.
	 */
	#[DataProvider( 'assignments' )]
	public function test_variant_filter( $is_treatment, $variant ) {
		$this->log_in_as( 'administrator' );
		$this->force_treatment( $is_treatment );
		$this->set_screen();

		$this->assertSame( $variant, WPCOM_Agent_Teaser::filter_variant( null ) );
		$this->assertSame( 'gutenberg', WPCOM_Agent_Teaser::filter_variant( 'gutenberg' ) );
	}

	/**
	 * Data provider for test_variant_filter.
	 *
	 * @return array
	 */
	public static function assignments() {
		return array(
			'the treatment' => array( true, 'gutenberg-teaser' ),
			'control'       => array( false, null ),
		);
	}

	/**
	 * Off a block editor screen, or where the Agents Manager loads nothing, an eligible administrator
	 * neither gets the teaser nor enters the experiment.
	 *
	 * @dataProvider requests_without_the_teaser
	 *
	 * @param string|null $screen          The wp-admin screen ID, or null for a front-end request.
	 * @param bool        $is_block_editor Whether the screen is a block editor.
	 * @param array       $get             The query parameters.
	 */
	#[DataProvider( 'requests_without_the_teaser' )]
	public function test_request_without_the_teaser_does_not_assign( $screen, $is_block_editor, array $get = array() ) {
		$this->stub_eligible();
		Functions\expect( 'ExPlat\assign_current_user' )->never();
		if ( null !== $screen ) {
			$this->set_screen( $screen, $is_block_editor );
		}
		$_GET = array_merge( $_GET, $get );

		$this->assertSame( null !== $screen, is_admin() );
		$this->assertNull( WPCOM_Agent_Teaser::filter_variant( null ) );
	}

	/**
	 * Data provider for test_request_without_the_teaser_does_not_assign.
	 *
	 * @return array
	 */
	public static function requests_without_the_teaser() {
		return array(
			'a front-end request'          => array( null, false ),
			'a non-block-editor screen'    => array( 'dashboard', false ),
			'the widgets screen'           => array( 'widgets', true ),
			'a preview of the post editor' => array( 'post', true, array( 'preview' => 'true' ) ),
		);
	}

	/**
	 * Outside a teaser request, the teaser's hooks resolve no variant and assign nobody.
	 *
	 * @dataProvider requests_on_a_paid_site
	 *
	 * @param string $screen          The wp-admin screen ID.
	 * @param bool   $is_block_editor Whether the screen is a block editor.
	 */
	#[DataProvider( 'requests_on_a_paid_site' )]
	public function test_hooks_resolve_no_variant_outside_a_teaser_request( $screen, $is_block_editor ) {
		$this->stub_eligible( array( 'purchases' => array( self::plan( 'business-bundle' ) ) ) );
		Functions\expect( 'ExPlat\assign_current_user' )->never();
		$this->set_screen( $screen, $is_block_editor );

		$hooks = array(
			'add_inline_data'           => static fn() => WPCOM_Agent_Teaser::add_inline_data( array() ),
			'add_admin_bar_button'      => static fn() => WPCOM_Agent_Teaser::add_admin_bar_button( new \WP_Admin_Bar() ),
			'add_pending_button_style'  => static fn() => WPCOM_Agent_Teaser::add_pending_button_style(),
			'filter_pre_render_sidebar' => static fn() => WPCOM_Agent_Teaser::filter_pre_render_sidebar( true, 'gutenberg' ),
		);
		foreach ( $hooks as $hook => $call ) {
			$resolved = did_filter( 'agents_manager_variant' );
			$call();
			$this->assertSame( $resolved, did_filter( 'agents_manager_variant' ), $hook );
		}
	}

	/**
	 * Data provider for test_hooks_resolve_no_variant_outside_a_teaser_request.
	 *
	 * @return array
	 */
	public static function requests_on_a_paid_site() {
		return array(
			'the block editor'        => array( 'post', true ),
			'a non-editor admin page' => array( 'dashboard', false ),
		);
	}

	/**
	 * For the teaser, the Agents Manager pre-draws no open sidebar from the user's saved chat state.
	 */
	public function test_teaser_request_pre_renders_no_open_sidebar() {
		$this->activate_teaser();
		Constants::set_constant( 'IS_WPCOM', true );
		// A saved open, docked chat, for which the Agents Manager would pre-draw its sidebar.
		Functions\when( 'get_user_attribute' )->justReturn(
			array(
				'agents_manager_open'   => true,
				'agents_manager_docked' => true,
			)
		);

		$this->assertSame( 'gutenberg-teaser', Agents_Manager::get_active_variant() );
		$this->assertSame( ' foo ', ( new Sidebar_Open_Preservation() )->add_preopen_body_classes( ' foo ' ) );
	}

	/**
	 * The agent's admin bar button is added hidden, whatever the user's saved chat state, until the
	 * teaser bundle mounts and removes the pending class.
	 */
	public function test_admin_bar_button_is_added_hidden() {
		$this->activate_teaser();
		Constants::set_constant( 'IS_WPCOM', true );
		// A saved open chat, for which the Agents Manager marks its button `is-chat-visible`.
		Functions\when( 'get_user_attribute' )->justReturn( array( 'agents_manager_open' => true ) );
		Agents_Manager::init();
		$agents_manager_bar = new \WP_Admin_Bar();
		Agents_Manager::get_instance()->add_ai_chat_button( $agents_manager_bar );
		$this->assertSame( 'is-chat-visible', $agents_manager_bar->get_node( 'agents-manager-ai-chat' )->meta['class'] );

		$admin_bar = new \WP_Admin_Bar();
		WPCOM_Agent_Teaser::add_admin_bar_button( $admin_bar );
		WPCOM_Agent_Teaser::add_pending_button_style();

		$node = $admin_bar->get_node( 'agents-manager-ai-chat' );
		$this->assertNotNull( $node );
		$this->assertSame( 'agents-manager-teaser-pending', $node->meta['class'] );

		$style = implode( "\n", (array) wp_styles()->get_data( 'admin-bar', 'after' ) );
		// As specific as the Agents Manager's own mobile rule, which shows the button with `!important`.
		$this->assertStringContainsString( '#wpadminbar #wp-toolbar #wp-admin-bar-top-secondary #wp-admin-bar-agents-manager-ai-chat.agents-manager-teaser-pending', $style );
		$this->assertStringContainsString( 'display:none', str_replace( ' ', '', $style ) );
		// The admin bar's styles print in the page head, before `admin_bar_menu` fires in the body.
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( WPCOM_Agent_Teaser::class, 'add_pending_button_style' ) ) );
	}

	/**
	 * The teaser gets the arm it shows, its upgrade link and the design's video, tour and poster.
	 */
	public function test_teaser_data_carries_the_content_urls() {
		$this->activate_teaser();

		$teaser = WPCOM_Agent_Teaser::add_inline_data( array() )['teaser'];

		$this->assertSame( array( 'variation', 'upgradeUrl', 'videoUrl', 'tourUrl', 'posterUrl' ), array_keys( $teaser ) );
		$this->assertSame( 'wp_agent_promotion', $teaser['variation'] );
		$this->assertSame( 'https://wordpress.com/wp-content/uploads/2026/10/ai-web-builder_final-compressed.mp4-1.mp4', $teaser['videoUrl'] );
		$this->assertSame( 'https://www.youtube.com/watch?v=kkNxMbiA9iI', $teaser['tourUrl'] );
		$this->assertStringEndsWith( '/src/features/wpcom-agent-teaser/images/agent-teaser-poster.webp', $teaser['posterUrl'] );
		$this->assertFileExists( \Automattic\Jetpack\Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-agent-teaser/images/agent-teaser-poster.webp' );
	}
}
