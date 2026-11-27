<?php
/**
 * Tests for proposed new content and refs to it.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\New_Post_Handler;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Site_Settings_Handler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * New pages and posts are drafts until applied; settings can refer to them.
 *
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\New_Post_Handler
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposal_Refs
 */
#[CoversClass( New_Post_Handler::class )]
#[CoversClass( Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposal_Refs::class )]
class Proposals_New_Content_Test extends Proposals_TestCase {

	/**
	 * Reading settings before the test.
	 *
	 * @var array<string, mixed>
	 */
	private $saved = array();

	/**
	 * The handler a test started a preview with.
	 *
	 * @var New_Post_Handler|null
	 */
	private $preview = null;

	protected function setUp(): void {
		parent::setUp();
		foreach ( array( 'show_on_front', 'page_on_front', 'page_for_posts' ) as $option ) {
			$this->saved[ $option ] = get_option( $option );
		}
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_for_posts', 0 );
	}

	protected function tearDown(): void {
		if ( $this->preview ) {
			remove_filter( 'posts_results', array( $this->preview, 'filter_posts_results' ), 10 );
			remove_filter( 'wp_insert_post_empty_content', array( $this->preview, 'block_post_write' ), PHP_INT_MAX );
			foreach ( array( 'add', 'update', 'delete' ) as $operation ) {
				remove_filter( "{$operation}_post_metadata", array( $this->preview, 'block_meta_write' ), PHP_INT_MAX );
			}
		}
		foreach ( $this->drafts( 'any' ) as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( $this->saved as $option => $value ) {
			false === $value ? delete_option( $option ) : update_option( $option, $value );
		}
		parent::tearDown();
	}

	/**
	 * IDs of posts that are, or were, proposal drafts.
	 *
	 * @param string|string[] $status Post status.
	 * @return int[]
	 */
	private function drafts( $status = 'draft' ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => New_Post_Handler::POST_TYPES,
					'post_status'      => 'any' === $status ? array( 'draft', 'publish', 'trash' ) : $status,
					'meta_key'         => New_Post_Handler::DRAFT_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'numberposts'      => -1,
					'fields'           => 'ids',
					'suppress_filters' => true,
				)
			)
		);
	}

	/**
	 * Create a proposal, and delete its new content afterwards, which applying unmarks.
	 *
	 * @param array $items Requested changes.
	 */
	protected function create_proposal( array $items ): array {
		$proposal = parent::create_proposal( $items );
		foreach ( $proposal['items'] as $item ) {
			if ( New_Post_Handler::TYPE === $item['type'] ) {
				$this->post_ids[] = $item['target']['post_id'];
			}
		}
		return $proposal;
	}

	/**
	 * A new About page.
	 *
	 * @param array $overrides Request overrides.
	 */
	private static function about( array $overrides = array() ): array {
		return $overrides + array(
			'type'      => New_Post_Handler::TYPE,
			'ref'       => 'about',
			'post_type' => 'page',
			'title'     => 'About',
			'content'   => '<!-- wp:paragraph --><p>We make things.</p><!-- /wp:paragraph -->',
		);
	}

	/**
	 * Make a ref the homepage.
	 *
	 * @param string $ref Ref.
	 */
	private static function homepage( string $ref = 'about' ): array {
		return array(
			'type'     => Site_Settings_Handler::TYPE,
			'homepage' => array( 'ref' => $ref ),
		);
	}

	public function test_a_new_page_is_a_draft_until_applied_and_then_becomes_the_homepage(): void {
		$proposal = $this->create_proposal( array( self::about(), self::homepage() ) );

		$drafts = $this->drafts();
		$this->assertCount( 1, $drafts );
		$page = $drafts[0];
		$this->assertSame( 'About', get_post( $page )->post_title );
		$this->assertSame( $proposal['uuid'], get_post_meta( $page, New_Post_Handler::DRAFT_META, true ) );
		$this->assertSame( 'about', $proposal['items'][0]['ref'] );
		$this->assertSame( array( 'i1' ), $proposal['items'][1]['requires'] );
		$this->assertSame( $page, $proposal['items'][1]['change']['homepage']['to'] );
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );

		$this->assert_not_wp_error( Proposals::apply( $proposal['id'], $proposal['hash'] ) );

		$this->assertSame( 'publish', get_post_status( $page ) );
		$this->assertSame( '', get_post_meta( $page, New_Post_Handler::DRAFT_META, true ) );
		$this->assertSame( 'page', get_option( 'show_on_front' ) );
		$this->assertSame( $page, (int) get_option( 'page_on_front' ) );
	}

	public function test_a_revision_reuses_drafts_by_ref_creates_new_ones_and_trashes_the_rest(): void {
		$proposal = $this->create_proposal(
			array(
				self::about(),
				self::about(
					array(
						'ref'   => 'team',
						'title' => 'Team',
					)
				),
			)
		);
		$about    = $proposal['items'][0]['target']['post_id'];
		$team     = $proposal['items'][1]['target']['post_id'];

		$revised = Proposals::update(
			$proposal['id'],
			null,
			array(
				self::about( array( 'title' => 'About us' ) ),
				self::about(
					array(
						'ref'   => 'contact',
						'title' => 'Contact',
					)
				),
			)
		);
		$this->assert_not_wp_error( $revised );

		$this->assertSame( $about, $revised['proposal']['items'][0]['target']['post_id'] );
		$this->assertSame( 'About us', get_post( $about )->post_title );
		$this->assertSame( 'trash', get_post_status( $team ) );
		$this->assertNotContains( $revised['proposal']['items'][1]['target']['post_id'], array( $about, $team ) );
		$this->assertSame( array(), Proposals::find_conflicts( $revised['proposal'] ), 'The reused draft\'s new base is recorded.' );
	}

	public function test_a_resent_rejected_version_with_new_content_is_still_refused(): void {
		$proposal = $this->create_proposal( array( self::about() ) );
		$this->assert_not_wp_error( Proposals::reject( $proposal['id'], $proposal['hash'] ) );

		$this->assert_wp_error_code( 'proposal_no_changes', Proposals::update( $proposal['id'], null, array( self::about() ) ) );
		$this->assertSame( 'draft', get_post_status( $proposal['items'][0]['target']['post_id'] ), 'Rejected proposals keep their drafts.' );
	}

	public function test_drafts_are_deleted_when_the_proposal_cannot_be_saved(): void {
		$result = Proposals::create(
			'Too big',
			array(
				self::about(),
				array(
					'post_id' => $this->create_post(),
					'content' => str_repeat( 'x', 1048576 ),
				),
			)
		);

		$this->assert_wp_error_code( 'proposal_too_large', $result );
		$this->assertSame( array(), $this->drafts( 'any' ) );
	}

	public function test_discarding_trashes_the_drafts(): void {
		$proposal = $this->create_proposal( array( self::about() ) );

		$this->assert_not_wp_error( Proposals::discard( $proposal['id'] ) );

		$this->assertSame( 'trash', get_post_status( $proposal['items'][0]['target']['post_id'] ) );
	}

	/**
	 * @dataProvider draft_changes
	 *
	 * @param callable $change Changes the draft outside the proposal.
	 * @param string   $reason Part of the expected reason.
	 */
	#[DataProvider( 'draft_changes' )]
	public function test_a_draft_changed_outside_the_proposal_is_a_conflict( callable $change, string $reason ): void {
		$proposal = $this->create_proposal( array( self::about() ) );
		$change( $proposal['items'][0]['target']['post_id'] );

		$conflicts = Proposals::find_conflicts( $this->stored( $proposal['id'] ) );

		$this->assertCount( 1, $conflicts );
		$this->assertStringContainsString( $reason, $conflicts[0]['reason'] );
	}

	/**
	 * Ways a draft can change outside the proposal.
	 *
	 * @return array<string, array{callable, string}>
	 */
	public static function draft_changes(): array {
		return array(
			'edited'    => array(
				static function ( $id ) {
					wp_update_post(
						array(
							'ID'           => $id,
							'post_content' => 'Edited',
						)
					);
				},
				'edited',
			),
			'published' => array(
				static function ( $id ) {
					wp_publish_post( $id );
				},
				'published',
			),
			'trashed'   => array(
				static function ( $id ) {
					wp_trash_post( $id );
				},
				'deleted',
			),
		);
	}

	public function test_a_setting_that_refers_to_a_page_that_failed_to_publish_is_skipped(): void {
		$proposal = $this->create_proposal( array( self::about(), self::homepage() ) );
		$page     = $proposal['items'][0]['target']['post_id'];
		$refuse   = static fn( $empty, $postarr ) => (int) ( $postarr['ID'] ?? 0 ) === $page ? true : $empty;
		add_filter( 'wp_insert_post_empty_content', $refuse, 10, 2 );

		$result = Proposals::apply( $proposal['id'], $proposal['hash'] );
		remove_filter( 'wp_insert_post_empty_content', $refuse, 10 );

		$this->assert_not_wp_error( $result );
		$results = $result['results'] ?? array();
		$this->assertArrayHasKey( 'error', $results[0] ?? array() );
		$this->assertSame( 'Skipped: i1 failed.', $results[1]['error'] ?? null );
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
	}

	/**
	 * @dataProvider invalid_refs
	 *
	 * @param array $requests Requested changes.
	 */
	#[DataProvider( 'invalid_refs' )]
	public function test_invalid_refs_are_refused_and_nothing_is_created( array $requests ): void {
		$this->assert_wp_error_code( 'proposal_invalid_ref', Proposals::create( 'Bad', $requests ) );
		$this->assertSame( array(), $this->drafts( 'any' ) );
	}

	/**
	 * Requests with refs the engine must refuse.
	 *
	 * @return array<string, array{array}>
	 */
	public static function invalid_refs(): array {
		return array(
			'an undeclared ref'         => array( array( self::about(), self::homepage( 'team' ) ) ),
			'a ref used before it'      => array( array( self::homepage(), self::about() ) ),
			'one ref declared twice'    => array( array( self::about(), self::about( array( 'title' => 'Other' ) ) ) ),
			'a ref on a setting change' => array(
				array(
					array(
						'type'  => Site_Settings_Handler::TYPE,
						'ref'   => 'site',
						'title' => 'New',
					),
				),
			),
			'an invalid slug'           => array( array( self::about( array( 'ref' => 'About Us' ) ) ) ),
			'a new post as homepage'    => array( array( self::about( array( 'post_type' => 'post' ) ), self::homepage() ) ),
			'a new page as the logo'    => array(
				array(
					self::about(),
					array(
						'type' => Site_Settings_Handler::TYPE,
						'logo' => array( 'ref' => 'about' ),
					),
				),
			),
			'a ref in a post change'    => array(
				array(
					self::about(),
					array(
						'post_id' => 1,
						'title'   => array( 'ref' => 'about' ),
					),
				),
			),
		);
	}

	public function test_a_value_shaped_almost_like_a_ref_is_refused_before_anything_is_saved(): void {
		$result = Proposals::create(
			'Almost a ref',
			array(
				self::about(),
				array(
					'type'     => Site_Settings_Handler::TYPE,
					'homepage' => array(
						'ref'  => 'about',
						'type' => 'page',
					),
				),
			)
		);

		$this->assert_wp_error_code( 'proposal_invalid_item', $result );
		$this->assertSame( array(), $this->drafts( 'any' ) );
	}

	public function test_stored_refs_the_engine_could_not_produce_are_invalid(): void {
		$proposal = $this->create_proposal( array( self::about(), self::homepage() ) );
		$payload  = $this->stored_payload( $proposal['id'] );
		unset( $payload['items'][0]['ref'] );
		$this->write_payload_directly( $proposal['id'], (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES ) );

		$this->assertSame( array(), $this->stored( $proposal['id'] )['items'], 'requires names an item that declares no ref.' );
	}

	public function test_the_preview_shows_the_draft_as_the_published_homepage_and_blocks_writes_to_it(): void {
		$proposal = $this->create_proposal( array( self::about(), self::homepage() ) );
		$page     = $proposal['items'][0]['target']['post_id'];

		$this->preview = new New_Post_Handler();
		$this->preview->start_preview( array( $proposal['items'][0] ) );

		$query = new WP_Query( array( 'page_id' => $page ) );
		$this->assertSame( 'publish', $query->posts[0]->post_status ?? null );
		$this->assertSame( 'draft', get_post_status( $page ), 'The overlay is never cached.' );

		wp_update_post(
			array(
				'ID'         => $page,
				'post_title' => 'Saved during the preview',
			)
		);
		$this->assertSame( 'About', get_post( $page )->post_title );
	}

	public function test_reviewing_a_new_page_needs_permission_to_publish_it(): void {
		$proposal = $this->create_proposal( array( self::about() ) );

		wp_set_current_user( $this->user( 'author' ) );

		$this->assertFalse( Proposals::current_user_can_review( $proposal ), 'Authors cannot publish pages.' );
	}

	public function test_the_wp_admin_post_list_labels_proposal_drafts(): void {
		$proposal = $this->create_proposal( array( self::about() ) );
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		$GLOBALS['current_screen'] = WP_Screen::get( 'edit-page' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		try {
			jetpack_proposals_init();
			$draft_states = apply_filters( 'display_post_states', array(), get_post( $proposal['items'][0]['target']['post_id'] ) );
			$page_states  = apply_filters( 'display_post_states', array(), get_post( $this->create_post() ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
			remove_filter( 'display_post_states', array( New_Post_Handler::class, 'label_draft' ), 10 );
			remove_filter( 'option_jetpack_sync_settings_post_types_blacklist', array( Proposals::class, 'exclude_from_sync' ) );
			remove_filter( 'default_option_jetpack_sync_settings_post_types_blacklist', array( Proposals::class, 'exclude_from_sync' ) );
		}

		$this->assertSame( array( 'jetpack_proposal' => 'Proposal' ), $draft_states );
		$this->assertSame( array(), $page_states );
	}

	public function test_descriptions_show_the_new_page_and_the_homepage_refers_to_it(): void {
		$proposal = $this->create_proposal( array( self::about(), self::homepage() ) );
		$items    = Proposals::to_response( $proposal )['items'];

		$this->assertSame( 'New page', $items[0]['description'][0]['label'] );
		$this->assertSame( 'About', $items[0]['description'][0]['to'] );
		$this->assertStringContainsString( 'We make things.', end( $items[0]['description'] )['to'] );
		$this->assertStringStartsWith( 'New page "About"', $items[1]['description'][0]['to'] );
		$this->assertStringContainsString( 'page_id=', $items[0]['preview_url'] );
	}
}
