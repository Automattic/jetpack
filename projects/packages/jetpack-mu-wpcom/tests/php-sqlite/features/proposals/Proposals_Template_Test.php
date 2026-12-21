<?php
/**
 * Tests for proposed templates and template parts.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Proposals;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Template_Handler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Theme file templates and customised ones, on a fixture block theme.
 *
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals\Template_Handler
 */
#[CoversClass( Template_Handler::class )]
class Proposals_Template_Test extends Proposals_TestCase {

	const THEME = 'proposals-block-theme';

	const HEADER = 'proposals-block-theme//header';

	const NEW_HEADER = '<!-- wp:paragraph --><p>Proposed header</p><!-- /wp:paragraph -->';

	/**
	 * Theme directories before the test.
	 *
	 * @var array
	 */
	private $theme_directories = array();

	/**
	 * The handler a test started a preview with, whose filters tearDown removes.
	 *
	 * @var Template_Handler|null
	 */
	private $preview = null;

	protected function setUp(): void {
		parent::setUp();
		$this->theme_directories = $GLOBALS['wp_theme_directories'];
		register_theme_directory( __DIR__ . '/fixtures/themes' );
		delete_site_transient( 'theme_roots' );
		add_filter( 'stylesheet', array( $this, 'theme' ) );
		add_filter( 'template', array( $this, 'theme' ) );
	}

	protected function tearDown(): void {
		if ( $this->preview ) {
			remove_filter( 'posts_results', array( $this->preview, 'filter_posts_results' ), 10 );
			remove_filter( 'get_block_templates', array( $this->preview, 'filter_templates' ), PHP_INT_MAX );
			remove_filter( 'get_block_template', array( $this->preview, 'filter_template' ), PHP_INT_MAX );
			remove_filter( 'get_block_file_template', array( $this->preview, 'filter_template' ), PHP_INT_MAX );
			remove_filter( 'wp_insert_post_empty_content', array( $this->preview, 'block_template_write' ), PHP_INT_MAX );
		}
		$templates = get_posts(
			array(
				'post_type'   => array( 'wp_template', 'wp_template_part' ),
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $templates as $id ) {
			wp_delete_post( $id, true );
		}
		remove_filter( 'hooked_block_types', array( $this, 'hook_site_title' ), 10 );
		remove_filter( 'stylesheet', array( $this, 'theme' ) );
		remove_filter( 'template', array( $this, 'theme' ) );
		$GLOBALS['wp_theme_directories'] = $this->theme_directories;
		delete_site_transient( 'theme_roots' );
		parent::tearDown();
	}

	/**
	 * The fixture theme's stylesheet.
	 */
	public function theme(): string {
		return self::THEME;
	}

	/**
	 * Hook a site title after every paragraph, as plugins hook blocks into templates.
	 *
	 * @param string[] $types    Hooked block types.
	 * @param string   $position Position.
	 * @param string   $anchor   Anchor block type.
	 * @return string[]
	 */
	public function hook_site_title( $types, $position, $anchor ) {
		return 'after' === $position && 'core/paragraph' === $anchor ? array_merge( $types, array( 'core/site-title' ) ) : $types;
	}

	/**
	 * A header part request.
	 *
	 * @param string $content Block markup.
	 */
	private static function header( string $content = self::NEW_HEADER ): array {
		return array(
			'type'          => Template_Handler::TYPE,
			'template_type' => 'wp_template_part',
			'slug'          => 'header',
			'content'       => $content,
		);
	}

	/**
	 * Start a preview of a proposal's items.
	 *
	 * @param array $proposal Proposal.
	 */
	private function preview( array $proposal ): void {
		$this->preview = new Template_Handler();
		$this->preview->start_preview( $proposal['items'] );
	}

	/**
	 * The header part as the template-part block renders it.
	 */
	private static function rendered_header(): string {
		return do_blocks( '<!-- wp:template-part {"slug":"header"} /-->' );
	}

	public function test_a_theme_part_is_previewed_and_saved_as_a_customised_part_on_apply(): void {
		$proposal = $this->create_proposal( array( self::header() ) );
		$this->assertSame( 0, $proposal['items'][0]['base']['post_id'] );
		$this->assertStringContainsString( 'Live header', self::rendered_header() );

		$this->preview( $proposal );
		$this->assertStringContainsString( 'Proposed header', self::rendered_header() );
		$this->assertSame( self::NEW_HEADER, get_block_template( self::HEADER, 'wp_template_part' )->content );
		$this->tearDown_preview();

		$this->assertStringContainsString( 'Live header', self::rendered_header() );
		$result = Proposals::apply( $proposal['id'], $proposal['hash'] );
		$this->assert_not_wp_error( $result );
		$this->assertSame( array( 'content' ), $result['results'][0]['changed'] );

		$template = get_block_template( self::HEADER, 'wp_template_part' );
		$this->assertSame( 'custom', $template->source );
		$this->assertSame( self::NEW_HEADER, $template->content );
		$this->assertStringContainsString( 'Proposed header', self::rendered_header() );
	}

	public function test_a_customised_template_is_previewed_through_its_post_and_updated_in_place(): void {
		$first = $this->create_proposal( array( self::header() ) );
		$this->assert_not_wp_error( Proposals::apply( $first['id'], $first['hash'] ) );
		$post_id = get_block_template( self::HEADER, 'wp_template_part' )->wp_id;

		$revised  = '<!-- wp:paragraph --><p>Second header</p><!-- /wp:paragraph -->';
		$proposal = $this->create_proposal( array( self::header( $revised ) ) );
		$this->assertSame( $post_id, $proposal['items'][0]['base']['post_id'] );

		$this->preview( $proposal );
		$this->assertStringContainsString( 'Second header', self::rendered_header() );
		$this->tearDown_preview();

		$this->assert_not_wp_error( Proposals::apply( $proposal['id'], $proposal['hash'] ) );
		$this->assertSame( $post_id, get_block_template( self::HEADER, 'wp_template_part' )->wp_id );
		$this->assertSame( $revised, get_post( $post_id )->post_content );
	}

	public function test_a_template_is_previewed_where_the_page_resolves_it(): void {
		$proposal = $this->create_proposal(
			array(
				array(
					'type'          => Template_Handler::TYPE,
					'template_type' => 'wp_template',
					'slug'          => 'page',
					'content'       => '<!-- wp:paragraph --><p>Proposed page template</p><!-- /wp:paragraph -->',
				),
			)
		);
		$this->preview( $proposal );

		$resolved = resolve_block_template( 'page', array( 'page' ), '' );
		$this->assertStringContainsString( 'Proposed page template', $resolved->content );
	}

	public function test_a_hooked_block_the_markup_leaves_out_stays_out_after_apply_as_in_the_preview(): void {
		add_filter( 'hooked_block_types', array( $this, 'hook_site_title' ), 10, 3 );
		$this->assertStringContainsString( 'wp-block-site-title', self::rendered_header() );
		$proposal = $this->create_proposal( array( self::header() ) );

		$this->preview( $proposal );
		$this->assertStringNotContainsString( 'wp-block-site-title', self::rendered_header() );
		$this->tearDown_preview();

		$result = Proposals::apply( $proposal['id'], $proposal['hash'] );
		$this->assert_not_wp_error( $result );
		$this->assertSame( array( 'content' ), $result['results'][0]['changed'] );
		$this->assertStringContainsString( 'Proposed header', self::rendered_header() );
		$this->assertStringNotContainsString( 'wp-block-site-title', self::rendered_header() );
	}

	public function test_writes_to_templates_are_blocked_during_the_preview(): void {
		$this->preview( $this->create_proposal( array( self::header() ) ) );

		$this->assertSame(
			0,
			wp_insert_post(
				array(
					'post_type'    => 'wp_template_part',
					'post_status'  => 'publish',
					'post_name'    => 'header',
					'post_content' => 'Overwritten',
				)
			)
		);
	}

	/**
	 * Requests the handler refuses.
	 */
	public static function invalid_requests(): array {
		return array(
			'unknown key'           => array( array( 'title' => 'Header' ), 'proposal_invalid_item' ),
			'unknown type'          => array( array( 'template_type' => 'wp_block' ), 'proposal_invalid_item' ),
			'slug with a path'      => array( array( 'slug' => '../header' ), 'proposal_invalid_item' ),
			'missing template'      => array( array( 'slug' => 'footer' ), 'proposal_invalid_item' ),
			'content not text'      => array( array( 'content' => array( 'blocks' ) ), 'proposal_invalid_item' ),
			'content with no block' => array( array( 'content' => '<p>Header</p>' ), 'proposal_invalid_item' ),
			'nothing changes'       => array( array( 'content' => "<!-- wp:paragraph --><p>Live header</p><!-- /wp:paragraph -->\n" ), 'proposal_no_changes' ),
		);
	}

	/**
	 * Each invalid request is refused with its code.
	 *
	 * @dataProvider invalid_requests
	 *
	 * @param array  $fields Request fields replacing the header's.
	 * @param string $code   Expected error code.
	 */
	#[DataProvider( 'invalid_requests' )]
	public function test_invalid_requests_are_refused( array $fields, string $code ): void {
		$this->assert_wp_error_code( $code, Proposals::create( 'Header', array( array_merge( self::header(), $fields ) ) ) );
	}

	public function test_editors_cannot_propose_templates(): void {
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assert_wp_error_code( 'proposal_forbidden', Proposals::create( 'Header', array( self::header() ) ) );
	}

	public function test_a_live_customisation_an_edit_and_a_theme_switch_are_conflicts(): void {
		$proposal = $this->create_proposal( array( self::header() ) );
		$this->assertSame( array(), Proposals::find_conflicts( $proposal ) );

		$other = $this->create_proposal( array( self::header( '<!-- wp:paragraph --><p>Someone else</p><!-- /wp:paragraph -->' ) ) );
		$this->assert_not_wp_error( Proposals::apply( $other['id'], $other['hash'] ) );
		$this->assertSame( 'The template part changed.', Proposals::find_conflicts( $proposal )[0]['reason'] );

		$later = $this->create_proposal( array( self::header() ) );
		wp_update_post(
			array(
				'ID'           => get_block_template( self::HEADER, 'wp_template_part' )->wp_id,
				'post_content' => '<!-- wp:paragraph --><p>Edited in the site editor</p><!-- /wp:paragraph -->',
			)
		);
		$this->assertSame( 'The template part changed.', Proposals::find_conflicts( $later )[0]['reason'] );

		remove_filter( 'stylesheet', array( $this, 'theme' ) );
		$this->assertSame( 'The site switched themes.', Proposals::find_conflicts( $proposal )[0]['reason'] );
	}

	public function test_descriptions_summarise_the_blocks_and_show_the_markup_while_pending(): void {
		$proposal = $this->create_proposal( array( self::header( '<!-- wp:site-title /--><!-- wp:paragraph --><p>A</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>B</p><!-- /wp:paragraph -->' ) ) );

		$entries = array_column( Proposals::to_response( $proposal )['items'][0]['description'], null, 'label' );
		$this->assertSame( 'header', $entries['Template part']['to'] );
		$this->assertSame( 'Adds 1 Paragraph; Adds 1 Site Title.', $entries['Blocks']['to'] );
		$this->assertStringContainsString( '- <!-- wp:paragraph --><p>Live header</p>', $entries['Markup']['diff'] );
	}

	/**
	 * Stored items the engine could not have produced.
	 */
	public static function invalid_items(): array {
		return array(
			'unknown type'     => array( static fn( $item ) => array_replace_recursive( $item, array( 'target' => array( 'template_type' => 'wp_block' ) ) ) ),
			'id without slug'  => array( static fn( $item ) => array_replace_recursive( $item, array( 'target' => array( 'id' => 'proposals-block-theme' ) ) ) ),
			'negative post'    => array( static fn( $item ) => array_replace_recursive( $item, array( 'base' => array( 'post_id' => -1 ) ) ) ),
			'block count zero' => array( static fn( $item ) => array_replace_recursive( $item, array( 'base' => array( 'blocks' => array( 'core/paragraph' => 0 ) ) ) ) ),
			'empty content'    => array( static fn( $item ) => array_replace_recursive( $item, array( 'change' => array( 'content' => '' ) ) ) ),
			'extra change key' => array( static fn( $item ) => array_replace_recursive( $item, array( 'change' => array( 'title' => 'x' ) ) ) ),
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
	public function test_stored_templates_the_engine_could_not_produce_are_invalid( callable $mutate ): void {
		$item    = $this->create_proposal( array( self::header() ) )['items'][0];
		$handler = new Template_Handler();
		$this->assertTrue( $handler->is_valid( $item ) );
		$this->assertFalse( $handler->is_valid( $mutate( $item ) ) );
	}

	/**
	 * Remove the preview's filters mid-test.
	 */
	private function tearDown_preview(): void {
		remove_filter( 'posts_results', array( $this->preview, 'filter_posts_results' ), 10 );
		remove_filter( 'get_block_templates', array( $this->preview, 'filter_templates' ), PHP_INT_MAX );
		remove_filter( 'get_block_template', array( $this->preview, 'filter_template' ), PHP_INT_MAX );
		remove_filter( 'get_block_file_template', array( $this->preview, 'filter_template' ), PHP_INT_MAX );
		remove_filter( 'wp_insert_post_empty_content', array( $this->preview, 'block_template_write' ), PHP_INT_MAX );
		$this->preview = null;
	}
}
