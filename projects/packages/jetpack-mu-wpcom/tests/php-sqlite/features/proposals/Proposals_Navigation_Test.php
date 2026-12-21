<?php
/**
 * Tests for proposed navigation menus.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Navigation_Handler;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\New_Post_Handler;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Menu links to pages, posts, URLs and new content.
 *
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Navigation_Handler
 */
#[CoversClass( Navigation_Handler::class )]
class Proposals_Navigation_Test extends Proposals_TestCase {

	/**
	 * Handlers a test started previews with, whose filters tearDown removes.
	 *
	 * @var array
	 */
	private $previews = array();

	protected function tearDown(): void {
		remove_filter( 'hooked_block_types', array( $this, 'hook_home_link' ), 10 );
		remove_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10 );
		$this->stop_previews();
		parent::tearDown();
	}

	/**
	 * Hook a home link into every menu, as plugins hook a mini cart.
	 *
	 * @param string[] $types    Hooked block types.
	 * @param string   $position Position.
	 * @param string   $anchor   Anchor block type.
	 * @return string[]
	 */
	public function hook_home_link( $types, $position, $anchor ) {
		return 'last_child' === $position && 'core/navigation' === $anchor ? array_merge( $types, array( 'core/home-link' ) ) : $types;
	}

	/**
	 * Remove the previews' filters.
	 */
	private function stop_previews(): void {
		foreach ( $this->previews as $preview ) {
			remove_filter( 'render_block_data', array( $preview, 'track_navigation_block' ), 10 );
			remove_filter( 'block_core_navigation_render_inner_blocks', array( $preview, 'filter_inner_blocks' ), 10 );
			remove_filter( 'wp_insert_post_empty_content', array( $preview, 'block_menu_write' ), PHP_INT_MAX );
			remove_filter( 'posts_results', array( $preview, 'filter_posts_results' ), 10 );
			remove_filter( 'render_block_core_navigation_link_allowed_post_status', array( $preview, 'allow_draft_links' ), 10 );
			remove_filter( 'wp_insert_post_empty_content', array( $preview, 'block_post_write' ), PHP_INT_MAX );
			foreach ( array( 'add', 'update', 'delete' ) as $operation ) {
				remove_filter( "{$operation}_post_metadata", array( $preview, 'block_meta_write' ), PHP_INT_MAX );
			}
		}
		$this->previews = array();
	}

	/**
	 * Create a proposal, and delete the new content it creates afterwards.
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
	 * A published menu.
	 *
	 * @param string $content Block markup.
	 */
	private function menu( string $content ): int {
		return $this->create_post(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => 'Header menu',
				'post_content' => $content,
				'post_excerpt' => '',
			)
		);
	}

	/**
	 * A menu link block.
	 *
	 * @param int    $page_id Page ID.
	 * @param string $label   Label.
	 */
	private static function link( int $page_id, string $label ): string {
		return sprintf( '<!-- wp:navigation-link {"label":"%s","type":"page","id":%d,"url":"%s","kind":"post-type"} /-->', $label, $page_id, get_permalink( $page_id ) );
	}

	/**
	 * A navigation request.
	 *
	 * @param int   $menu_id Menu ID.
	 * @param array $links   Links.
	 */
	private static function navigation( int $menu_id, array $links ): array {
		return array(
			'type'    => Navigation_Handler::TYPE,
			'menu_id' => $menu_id,
			'links'   => $links,
		);
	}

	/**
	 * Start previews of a proposal's items, as Proposals_Preview does.
	 *
	 * @param array $proposal Proposal.
	 */
	private function preview( array $proposal ): void {
		$by_type = array();
		foreach ( $proposal['items'] as $item ) {
			$by_type[ $item['type'] ][] = $item;
		}
		foreach ( $by_type as $type => $items ) {
			$handler = Proposals::handlers()[ $type ];
			$handler->start_preview( $items );
			$this->previews[] = $handler;
		}
	}

	/**
	 * A menu as the navigation block renders it.
	 *
	 * @param int $menu_id Menu ID.
	 */
	private static function rendered( int $menu_id ): string {
		return do_blocks( sprintf( '<!-- wp:navigation {"ref":%d} /-->', $menu_id ) );
	}

	public function test_links_are_previewed_in_the_rendered_menu_and_saved_on_apply(): void {
		// As on WordPress.com, where admins lack unfiltered_html and saving runs kses on the links.
		add_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10, 2 );
		add_filter( 'hooked_block_types', array( $this, 'hook_home_link' ), 10, 3 );
		$home    = $this->create_post( array( 'post_title' => 'Home' ) );
		$pricing = $this->create_post( array( 'post_title' => 'Pricing' ) );
		$menu_id = $this->menu( self::link( $home, 'Start' ) );

		$proposal = $this->create_proposal(
			array(
				self::navigation(
					$menu_id,
					array(
						array(
							'label'    => 'Plans',
							'post_id'  => $pricing,
							'children' => array(
								array(
									'label' => 'Docs & guides',
									'url'   => 'https://example.com/docs?lang=en&v=2',
								),
							),
						),
					)
				),
			)
		);
		$this->assertStringContainsString( '>Start<', self::rendered( $menu_id ) );
		$this->assertStringContainsString( 'wp-block-home-link', self::rendered( $menu_id ) );

		$this->preview( $proposal );
		$rendered = self::rendered( $menu_id );
		$this->assertStringContainsString( '>Plans<', $rendered );
		$this->assertStringContainsString( 'https://example.com/docs?lang=en', $rendered );
		$this->assertStringNotContainsString( '>Start<', $rendered );
		$this->assertStringContainsString( 'wp-block-home-link', $rendered );
		$this->assertSame( 0, wp_update_post( array( 'ID' => $menu_id, 'post_content' => 'Overwritten' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->stop_previews();

		$result = Proposals::apply( $proposal['id'], $proposal['hash'] );
		$this->assert_not_wp_error( $result );
		$this->assertSame( array( 'links' ), $result['results'][0]['changed'] );
		$blocks = parse_blocks( get_post( $menu_id )->post_content );
		$this->assertSame( 'core/navigation-submenu', $blocks[0]['blockName'] );
		$this->assertSame( $pricing, $blocks[0]['attrs']['id'] );
		$this->assertStringStartsWith( 'https://example.com/docs?lang=en', $blocks[0]['innerBlocks'][0]['attrs']['url'] );
	}

	public function test_a_link_to_a_new_page_shows_in_the_preview_and_gets_its_permalink_on_apply(): void {
		$menu_id  = $this->menu( '' );
		$proposal = $this->create_proposal(
			array(
				array(
					'type'      => New_Post_Handler::TYPE,
					'ref'       => 'about',
					'post_type' => 'page',
					'title'     => 'About',
				),
				self::navigation(
					$menu_id,
					array(
						array(
							'label'   => 'About us',
							'post_id' => array( 'ref' => 'about' ),
						),
					)
				),
			)
		);
		$page_id  = $proposal['items'][0]['target']['post_id'];
		$this->assertSame( array( 'i1' ), $proposal['items'][1]['requires'] );
		$this->assertSame( $page_id, $proposal['items'][1]['change']['links'][0]['post_id'] );

		$this->preview( $proposal );
		$this->assertStringContainsString( '>About us<', self::rendered( $menu_id ) );
		$this->stop_previews();

		$this->assert_not_wp_error( Proposals::apply( $proposal['id'], $proposal['hash'] ) );
		$link = parse_blocks( get_post( $menu_id )->post_content )[0]['attrs'];
		$this->assertSame( 'publish', get_post_status( $page_id ) );
		$this->assertSame( $page_id, $link['id'] );
		$this->assertSame( get_permalink( $page_id ), $link['url'] );
	}

	/**
	 * Requests the handler refuses, given a menu and a published page.
	 */
	public static function invalid_requests(): array {
		$link = static fn( array $fields ) => array( 'links' => array( array( 'label' => 'Link' ) + $fields ) );
		return array(
			'unknown key'       => array( static fn( $menu, $page ) => array( 'title' => 'Menu' ), 'proposal_invalid_item' ), // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			'not a menu'        => array( static fn( $menu, $page ) => array( 'menu_id' => $page ), 'proposal_invalid_item' ), // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			'links not a list'  => array( static fn( $menu, $page ) => array( 'links' => array( 'a' => array() ) ), 'proposal_invalid_item' ), // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			'no label'          => array( static fn( $menu, $page ) => array( 'links' => array( array( 'post_id' => $page ) ) ), 'proposal_invalid_item' ), // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			'post_id and url'   => array( static fn( $menu, $page ) => $link( array( 'post_id' => $page, 'url' => 'https://example.com' ) ), 'proposal_invalid_item' ), // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'unsafe url'        => array( static fn( $menu, $page ) => $link( array( 'url' => 'javascript:alert(1)' ) ), 'proposal_invalid_item' ), // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			'unpublished page'  => array( static fn( $menu, $page, $draft ) => $link( array( 'post_id' => $draft ) ), 'proposal_invalid_item' ), // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			'nested too deep'   => array(
				static fn( $menu, $page ) => $link( // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
					array(
						'url'      => 'https://example.com/1',
						'children' => array(
							array(
								'label'    => 'Two',
								'url'      => 'https://example.com/2',
								'children' => array(
									array(
										'label'    => 'Three',
										'url'      => 'https://example.com/3',
										'children' => array(
											array(
												'label' => 'Four',
												'url'   => 'https://example.com/4',
											),
										),
									),
								),
							),
						),
					)
				),
				'proposal_invalid_item',
			),
			'ref to undeclared' => array( static fn( $menu, $page ) => $link( array( 'post_id' => array( 'ref' => 'about' ) ) ), 'proposal_invalid_ref' ), // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			'nothing changes'   => array( static fn( $menu, $page ) => array( 'links' => array() ), 'proposal_no_changes' ), // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		);
	}

	/**
	 * Each invalid request is refused with its code.
	 *
	 * @dataProvider invalid_requests
	 *
	 * @param callable $fields Request fields replacing the defaults, given the menu, a page and a draft.
	 * @param string   $code   Expected error code.
	 */
	#[DataProvider( 'invalid_requests' )]
	public function test_invalid_requests_are_refused( callable $fields, string $code ): void {
		$page    = $this->create_post();
		$menu_id = $this->menu( 'nothing changes' === $this->dataName() ? '' : self::link( $page, 'Pricing' ) );
		$draft   = $this->create_post( array( 'post_status' => 'draft' ) );
		$request = array_merge( self::navigation( $menu_id, array() ), $fields( $menu_id, $page, $draft ) );
		$this->assert_wp_error_code( $code, Proposals::create( 'Menu', array( $request ) ) );
	}

	public function test_editors_cannot_propose_menus(): void {
		$menu_id = $this->menu( '' );
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assert_wp_error_code( 'proposal_forbidden', Proposals::create( 'Menu', array( self::navigation( $menu_id, array() ) ) ) );
	}

	public function test_a_live_menu_edit_and_an_unpublished_link_are_conflicts(): void {
		$page     = $this->create_post();
		$menu_id  = $this->menu( '' );
		$proposal = $this->create_proposal(
			array(
				self::navigation(
					$menu_id,
					array(
						array(
							'label'   => 'Pricing',
							'post_id' => $page,
						),
					)
				),
			)
		);
		$this->assertSame( array(), Proposals::find_conflicts( $proposal ) );

		wp_update_post(
			array(
				'ID'          => $page,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( sprintf( 'The link "Pricing" points at %d, which is no longer published.', $page ), Proposals::find_conflicts( $proposal )[0]['reason'] );

		wp_update_post(
			array(
				'ID'           => $menu_id,
				'post_content' => self::link( $page, 'Edited' ),
			)
		);
		$this->assertSame( 'The menu changed.', Proposals::find_conflicts( $proposal )[0]['reason'] );
	}

	public function test_descriptions_list_the_links_before_and_after_and_the_blocks_removed(): void {
		$home     = $this->create_post( array( 'post_title' => 'Home' ) );
		$menu_id  = $this->menu( self::link( $home, 'Home' ) . '<!-- wp:search {"label":"Search"} /-->' );
		$proposal = $this->create_proposal(
			array(
				self::navigation(
					$menu_id,
					array(
						array(
							'label' => 'Docs',
							'url'   => 'https://example.com/docs',
						),
					)
				),
			)
		);

		$entries = array_column( Proposals::to_response( $proposal )['items'][0]['description'], null, 'label' );
		$this->assertSame( sprintf( 'Header menu (menu %d)', $menu_id ), $entries['Menu']['to'] );
		$this->assertSame( array( 'Home → ' . get_permalink( $home ) ), $entries['Links']['from'] );
		$this->assertSame( array( 'Docs → https://example.com/docs' ), $entries['Links']['to'] );
		$this->assertSame( array( 'Search' ), $entries['Removed blocks']['from'] );
	}

	/**
	 * Stored items the engine could not have produced.
	 */
	public static function invalid_items(): array {
		return array(
			'no menu'            => array( static fn( $item ) => array_replace_recursive( $item, array( 'target' => array( 'menu_id' => 0 ) ) ) ),
			'base line not text' => array( static fn( $item ) => array_replace_recursive( $item, array( 'base' => array( 'links' => array( 1 ) ) ) ) ),
			'empty label'        => array( static fn( $item ) => array_replace_recursive( $item, array( 'change' => array( 'links' => array( array( 'label' => '' ) ) ) ) ) ),
			'url and post'       => array( static fn( $item ) => array_replace_recursive( $item, array( 'change' => array( 'links' => array( array( 'post_id' => 5 ) ) ) ) ) ),
			'unresolved ref'     => array( static fn( $item ) => array_merge( $item, array( 'change' => array( 'links' => array( array( 'label' => 'A', 'post_id' => 0, 'ref' => 'about' ) ) ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			'empty children'     => array( static fn( $item ) => array_replace_recursive( $item, array( 'change' => array( 'links' => array( array( 'children' => array() ) ) ) ) ) ),
		);
	}

	/**
	 * Each invalid shape is refused.
	 *
	 * @dataProvider invalid_items
	 *
	 * @param callable $mutate Turns a valid item into an invalid one.
	 */
	#[DataProvider( 'invalid_items' )]
	public function test_stored_menus_the_engine_could_not_produce_are_invalid( callable $mutate ): void {
		$menu_id = $this->menu( '' );
		$item    = $this->create_proposal(
			array(
				self::navigation(
					$menu_id,
					array(
						array(
							'label' => 'Docs',
							'url'   => 'https://example.com/docs',
						),
					)
				),
			)
		)['items'][0];
		$handler = new Navigation_Handler();
		$this->assertTrue( $handler->is_valid( $item ) );
		$this->assertFalse( $handler->is_valid( $mutate( $item ) ) );
	}
}
