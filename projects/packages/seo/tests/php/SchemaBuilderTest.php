<?php
/**
 * Tests for the Jetpack SEO Schema_Builder.
 *
 * These exercise the emitted `<script type="application/ld+json">` document end
 * to end — the real regression surface — rather than the internal node builders
 * (those are covered by PostSchemaNodeTest / OrganizationSchemaNodeTest).
 *
 * @package automattic/jetpack-seo
 */

namespace Automattic\Jetpack\SEO;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WP_Post;

/**
 * @covers \Automattic\Jetpack\SEO\Schema_Builder
 */
#[CoversClass( Schema_Builder::class )]
class SchemaBuilderTest extends TestCase {

	/**
	 * Users created during the test.
	 *
	 * @var int[]
	 */
	private $user_ids = array();

	/**
	 * Reset the host-plugin stubs (see tests/php/bootstrap.php) before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		\WooCommerce::$is_template = false;
		$this->remove_schema_builder_hooks();
		$this->remove_woo_schema_hooks();
		\WC()->structured_data->reset_data();
	}

	/**
	 * Remove any site-identity filters a test added so they don't leak.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		remove_all_filters( 'get_post_metadata' );
		remove_all_filters( 'jetpack_disable_seo_tools' );
		remove_all_filters( 'pre_option_blogname' );
		remove_all_filters( 'pre_option_show_on_front' );
		remove_all_filters( 'pre_option_page_on_front' );
		remove_all_filters( 'home_url' );
		remove_all_filters( 'jetpack_seo_schema_article_authors' );
		\WooCommerce::$is_template = false;
		$this->remove_schema_builder_hooks();
		$this->remove_woo_schema_hooks();
		\WC()->structured_data->reset_data();
		delete_option( Schema_Settings::OPTION_NAME );
		wp_set_current_user( 0 );
		foreach ( $this->user_ids as $user_id ) {
			if ( function_exists( 'wp_delete_user' ) ) {
				wp_delete_user( $user_id );
			}
		}
		parent::tearDown();
	}

	/**
	 * Remove the WooCommerce callbacks used by duplicate-output tests.
	 *
	 * @return void
	 */
	private function remove_woo_schema_hooks() {
		$structured_data = \WC()->structured_data;
		remove_action( 'woocommerce_breadcrumb', array( $structured_data, 'generate_breadcrumblist_data' ) );
		remove_action( 'wp_footer', array( $structured_data, 'output_structured_data' ) );
	}

	/**
	 * Remove Schema_Builder's front-end hooks so lifecycle tests stay isolated.
	 *
	 * @return void
	 */
	private function remove_schema_builder_hooks() {
		remove_action( 'wp_head', array( Schema_Builder::class, 'emit' ), 5 );
		remove_action( 'wp_footer', array( Schema_Builder::class, 'emit_woocommerce_breadcrumb_fallback' ), 11 );
	}

	/**
	 * Register the standard WooCommerce breadcrumb generator and footer emitter.
	 *
	 * @return void
	 */
	private function register_woo_schema_hooks() {
		$structured_data = \WC()->structured_data;
		add_action( 'woocommerce_breadcrumb', array( $structured_data, 'generate_breadcrumblist_data' ) );
		add_action( 'wp_footer', array( $structured_data, 'output_structured_data' ) );
	}

	/**
	 * Give the site a Site Title so the Organization node is emitted deterministically,
	 * regardless of the test environment's default `blogname`.
	 *
	 * @param string $name Site Title.
	 * @return void
	 */
	private function set_site_name( $name ) {
		add_filter(
			'pre_option_blogname',
			static function () use ( $name ) {
				return $name;
			}
		);
	}

	/**
	 * Make every post report a schema-type override, including unsaved ones.
	 *
	 * @param string $type Schema type, e.g. "faq" or "article".
	 */
	private function set_schema_type( $type ) {
		add_filter(
			'get_post_metadata',
			static function ( $value, $post_id, $key ) use ( $type ) {
				return Content_Coverage::META_SCHEMA_TYPE === $key ? array( $type ) : $value;
			},
			10,
			3
		);
	}

	/**
	 * Build a WP_Post from a field overrides array, with sensible publish defaults.
	 *
	 * @param array $fields Field overrides.
	 * @return WP_Post
	 */
	private function make_post( array $fields = array() ): WP_Post {
		return new WP_Post(
			(object) array_merge(
				array(
					'ID'            => 1,
					'post_type'     => 'post',
					'post_status'   => 'publish',
					'post_title'    => 'Test post',
					'post_content'  => '',
					'post_date'     => '2026-01-01 00:00:00',
					'post_date_gmt' => '2026-01-01 00:00:00',
					'post_author'   => 0,
					// Marks the object as already loaded, so get_post() doesn't look this unsaved post up.
					'filter'        => 'raw',
				),
				$fields
			)
		);
	}

	/**
	 * Create a WP user.
	 *
	 * @param array $overrides User field overrides.
	 * @return \WP_User
	 */
	private function make_user( array $overrides = array() ) {
		$suffix  = (string) wp_rand();
		$user_id = wp_insert_user(
			array_merge(
				array(
					'user_login'   => 'schema_author_' . $suffix,
					'user_pass'    => 'password',
					'user_email'   => 'schema_author_' . $suffix . '@example.test',
					'display_name' => 'Jane Doe',
				),
				$overrides
			)
		);

		$this->assertIsInt( $user_id );
		$this->user_ids[] = $user_id;
		return get_userdata( $user_id );
	}

	/**
	 * Drive Schema_Builder::emit() against a queried singular post and return the
	 * decoded JSON-LD document, or null when nothing is emitted. This is the
	 * regression surface that matters: the actual emitted
	 * `<script type="application/ld+json">` content, not the internal builders.
	 *
	 * @param WP_Post|null $post Queried singular post, or null for a non-singular request.
	 * @return array|null Decoded JSON-LD document, or null when emit() outputs nothing.
	 */
	private function emit_document( $post ) {
		global $wp_query;
		$wp_query = new \WP_Query();
		if ( $post instanceof WP_Post ) {
			$wp_query->is_singular       = true;
			$wp_query->queried_object    = $post;
			$wp_query->queried_object_id = $post->ID;
		}

		return $this->capture_emitted_document();
	}

	/**
	 * Drive Schema_Builder::emit() against the blog-index home page (is_home,
	 * non-singular) and return the decoded JSON-LD document, or null.
	 *
	 * `is_front_page()` is a computed WP_Query method: it's true when the query is
	 * the home and `show_on_front` is `posts`. The dbless env doesn't seed that
	 * option, so pin it to `posts` (its real default) alongside `is_home`.
	 *
	 * @return array|null Decoded JSON-LD document, or null when emit() outputs nothing.
	 */
	private function emit_front_page_document() {
		add_filter(
			'pre_option_show_on_front',
			static function () {
				return 'posts';
			}
		);

		global $wp_query;
		$wp_query          = new \WP_Query();
		$wp_query->is_home = true;

		return $this->capture_emitted_document();
	}

	/**
	 * Run emit() with the current `$wp_query`, capture its output, and decode the
	 * single JSON-LD script block (or null when nothing is emitted).
	 *
	 * @return array|null
	 */
	private function capture_emitted_document() {
		ob_start();
		Schema_Builder::emit();
		$html = (string) ob_get_clean();

		if ( '' === $html ) {
			return null;
		}

		$this->assertSame(
			1,
			preg_match( '#<script type="application/ld\+json">(.*)</script>#s', $html, $matches ),
			'emit() output is not a single application/ld+json script block.'
		);
		return json_decode( $matches[1], true );
	}

	/**
	 * Capture Jetpack's head output, optional WooCommerce breadcrumb generation,
	 * and the footer output where WooCommerce emits data and Jetpack can fall back.
	 *
	 * @param WP_Post $post                  Queried singular post.
	 * @param bool    $render_woo_breadcrumb Whether the template renders WooCommerce breadcrumbs.
	 * @return string Captured lifecycle output.
	 */
	private function capture_woo_schema_lifecycle( WP_Post $post, $render_woo_breadcrumb ) {
		global $wp_query;
		$wp_query                    = new \WP_Query();
		$wp_query->is_singular       = true;
		$wp_query->queried_object    = $post;
		$wp_query->queried_object_id = $post->ID;

		Schema_Builder::init();
		// Invoked directly rather than via do_action( 'wp_footer' ), which would
		// also fire core's own footer callbacks (one is deprecated and fails the
		// suite). The assertion pins the ordering the direct calls simulate.
		$this->assertSame(
			11,
			has_action( 'wp_footer', array( Schema_Builder::class, 'emit_woocommerce_breadcrumb_fallback' ) )
		);

		ob_start();
		Schema_Builder::emit();
		if ( $render_woo_breadcrumb ) {
			do_action( 'woocommerce_breadcrumb' );
		}
		\WC()->structured_data->output_structured_data();
		Schema_Builder::emit_woocommerce_breadcrumb_fallback();
		return (string) ob_get_clean();
	}

	/**
	 * Find all nodes of a given type across every captured JSON-LD script.
	 *
	 * @param string $html Captured HTML.
	 * @param string $type Schema.org type.
	 * @return array<int, array>
	 */
	private function schema_nodes_of_type_from_html( $html, $type ) {
		preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches );

		$found = array();
		foreach ( $matches[1] as $json ) {
			$document = json_decode( $json, true );
			if ( ! is_array( $document ) ) {
				continue;
			}

			$nodes = isset( $document['@graph'] ) && is_array( $document['@graph'] )
				? $document['@graph']
				: array( $document );
			foreach ( $nodes as $node ) {
				if ( is_array( $node ) && $type === ( $node['@type'] ?? '' ) ) {
					$found[] = $node;
				}
			}
		}

		return $found;
	}

	/**
	 * Drive Schema_Builder::emit() against an author archive.
	 *
	 * @param \WP_User $user Queried author.
	 * @return array|null Decoded JSON-LD document, or null when emit() outputs nothing.
	 */
	private function emit_author_document( $user ) {
		global $wp_query;
		$wp_query                    = new \WP_Query();
		$wp_query->is_author         = true;
		$wp_query->queried_object    = $user;
		$wp_query->queried_object_id = $user->ID;

		return $this->capture_emitted_document();
	}

	/**
	 * Find the first node of a given `@type` in a `@graph` document, or null.
	 *
	 * Looking nodes up by type (rather than position) keeps these assertions
	 * stable as more site-level nodes join the graph.
	 *
	 * @param array  $document Decoded `@graph` document.
	 * @param string $type     The `@type` to find.
	 * @return array|null
	 */
	private function node_of_type( array $document, string $type ) {
		foreach ( $document['@graph'] as $node ) {
			$node_type = is_array( $node ) ? ( $node['@type'] ?? '' ) : '';
			if ( $type === $node_type || ( is_array( $node_type ) && in_array( $type, $node_type, true ) ) ) {
				return $node;
			}
		}
		return null;
	}

	/**
	 * Nothing is emitted when the SEO feature is disabled.
	 */
	public function test_emits_nothing_when_feature_disabled() {
		add_filter( 'jetpack_disable_seo_tools', '__return_true' );
		$this->assertNull( $this->emit_document( $this->make_post() ) );
	}

	/**
	 * Nothing is emitted on an unsupported non-singular request.
	 */
	public function test_emits_nothing_on_unsupported_request() {
		$this->assertNull( $this->emit_document( null ) );
	}

	/**
	 * Nothing is emitted for unpublished content, even on a singular request.
	 */
	public function test_emits_nothing_for_unpublished() {
		$this->assertNull( $this->emit_document( $this->make_post( array( 'post_status' => 'draft' ) ) ) );
	}

	/**
	 * A page with no page-schema override can still emit the default-enabled
	 * BreadcrumbList as the graph's only node.
	 */
	public function test_emits_breadcrumb_for_page_without_override() {
		$doc = $this->emit_document( $this->make_post( array( 'post_type' => 'page' ) ) );

		$this->assertIsArray( $this->node_of_type( $doc, 'BreadcrumbList' ) );
		$this->assertNull( $this->node_of_type( $doc, 'Article' ) );
	}

	/**
	 * Disabling BreadcrumbList preserves the empty-graph behavior for a page with
	 * no page-schema override.
	 */
	public function test_disabled_breadcrumb_emits_nothing_for_page_without_override() {
		Schema_Settings::update( array( 'breadcrumbList' => array( 'enabled' => false ) ) );

		$this->assertNull( $this->emit_document( $this->make_post( array( 'post_type' => 'page' ) ) ) );
	}

	/**
	 * A published standard post emits a `@graph` document containing an Article
	 * node. Title/permalink values resolve through DB lookups the dbless test
	 * environment can't satisfy, so this asserts document shape, not those values.
	 */
	public function test_emits_graph_with_article_for_published_post() {
		$doc = $this->emit_document( $this->make_post( array( 'post_title' => 'Hello world' ) ) );

		$this->assertIsArray( $doc );
		$this->assertSame( 'https://schema.org', $doc['@context'] );
		$this->assertIsArray( $doc['@graph'] );
		$this->assertArrayNotHasKey( '@type', $doc, 'The document is a @graph, not a single top-level node.' );

		$article = $this->node_of_type( $doc, 'Article' );
		$this->assertIsArray( $article, 'Expected an Article node in the graph.' );
		$this->assertIsArray( $this->node_of_type( $doc, 'BreadcrumbList' ) );
		$this->assertArrayHasKey( 'headline', $article );
		$this->assertArrayHasKey( 'datePublished', $article );
		$this->assertArrayHasKey( 'mainEntityOfPage', $article );
		$this->assertArrayNotHasKey( 'author', $article, 'An unresolvable post author adds no author property.' );
	}

	/**
	 * Text decoded to real markup stays escaped, so it can't end the script block.
	 */
	public function test_decoded_text_cannot_close_the_json_ld_script() {
		$title   = '</script><script>alert(1)</script>';
		$post_id = wp_insert_post(
			array(
				'post_status' => 'publish',
				'post_title'  => esc_html( $title ),
			)
		);

		$html = $this->capture_woo_schema_lifecycle( get_post( $post_id ), false );
		wp_delete_post( $post_id, true );

		$this->assertSame( 1, preg_match( '#^<script type="application/ld\+json">[^<>]+</script>$#', $html ), 'Expected one script block with no raw angle brackets.' );
		$this->assertSame( $title, $this->schema_nodes_of_type_from_html( $html, 'Article' )[0]['headline'] );
	}

	/**
	 * A "faq" override emits a `@graph` document containing a FAQPage node.
	 */
	public function test_emits_graph_with_faqpage_for_faq_override() {
		$this->set_schema_type( 'faq' );

		$content  = '<!-- wp:details -->';
		$content .= '<details class="wp-block-details"><summary>What is SEO?</summary>';
		$content .= '<!-- wp:paragraph --><p>Search engine optimization.</p><!-- /wp:paragraph -->';
		$content .= '</details><!-- /wp:details -->';

		$doc = $this->emit_document( $this->make_post( array( 'post_content' => $content ) ) );

		$this->assertIsArray( $doc );
		$faq = $this->node_of_type( $doc, 'FAQPage' );
		$this->assertIsArray( $faq, 'Expected a FAQPage node in the graph.' );
		$this->assertSame( 'What is SEO?', $faq['mainEntity'][0]['name'] );
	}

	/**
	 * The home page emits the site-level Organization node (Google's guidance: one
	 * canonical entity, on the home page) and, being non-singular, no page node.
	 */
	public function test_emits_organization_on_front_page() {
		$this->set_site_name( 'Acme Co' );

		$doc = $this->emit_front_page_document();

		$organization = $this->node_of_type( $doc, 'Organization' );
		$this->assertIsArray( $organization, 'Expected an Organization node on the home page.' );
		$this->assertSame( 'Acme Co', $organization['name'] );

		$this->assertNull( $this->node_of_type( $doc, 'Article' ), 'The home page has no Article node.' );
	}

	/**
	 * A post defines the Organization its `publisher` points to, matching the home page's.
	 */
	public function test_post_defines_its_organization_publisher() {
		$this->set_site_name( 'Acme Co' );
		Schema_Settings::update( array( 'organization' => array( 'email' => 'hello@acme.test' ) ) );

		$doc = $this->emit_document( $this->make_post() );

		$article      = $this->node_of_type( $doc, 'Article' );
		$organization = $this->node_of_type( $doc, 'Organization' );
		$this->assertIsArray( $article, 'Expected an Article node in the graph.' );
		$this->assertIsArray( $organization, 'Expected the Organization node in the graph.' );
		$this->assertSame( $organization['@id'], $article['publisher']['@id'] );
		$this->assertNull( $this->node_of_type( $doc, 'WebSite' ), 'A post must not carry the WebSite node.' );

		$this->assertSame( $this->node_of_type( $this->emit_front_page_document(), 'Organization' ), $organization );
	}

	/**
	 * The home page includes the site-level WebSite node, referenced to the
	 * Organization by `publisher`.
	 */
	public function test_graph_includes_website_referenced_to_organization() {
		$this->set_site_name( 'Acme Co' );

		$doc = $this->emit_front_page_document();

		$organization = $this->node_of_type( $doc, 'Organization' );
		$website      = $this->node_of_type( $doc, 'WebSite' );
		$this->assertIsArray( $organization, 'Expected an Organization node in the graph.' );
		$this->assertIsArray( $website, 'Expected a WebSite node in the graph.' );
		$this->assertSame( Schema_Node_Ids::website(), $website['@id'] );
		$this->assertSame( 'Acme Co', $website['name'] );
		$this->assertSame( $organization['@id'], $website['publisher']['@id'] );
		$this->assertSame( 'SearchAction', $website['potentialAction']['@type'] );
	}

	/**
	 * WordPress stores the Site Title with entities, but JSON-LD is plain text.
	 */
	public function test_site_level_names_decode_html_entities() {
		$this->set_site_name( 'Tom &amp; Jerry' );

		$doc = $this->emit_front_page_document();

		$this->assertSame( 'Tom & Jerry', $this->node_of_type( $doc, 'Organization' )['name'] );
		$this->assertSame( 'Tom & Jerry', $this->node_of_type( $doc, 'WebSite' )['name'] );
	}

	/**
	 * Without a Site Title, neither site-level node is emitted on the home page, so
	 * the home page graph is empty.
	 */
	public function test_graph_omits_site_level_nodes_without_site_name() {
		$this->set_site_name( '' );

		$doc = $this->emit_front_page_document();

		$this->assertNull( $doc, 'An unnamed site emits no site-level nodes.' );
	}

	/**
	 * An Article references its author by `@id` only, resolving to the full Person
	 * node in the same graph — never a duplicated inline author object.
	 */
	public function test_article_author_resolves_to_person_node_by_id() {
		$this->set_site_name( 'Acme Co' );
		$user = $this->make_user();
		update_user_meta( $user->ID, Author_Schema_Node::META_JOB_TITLE, 'Creator' );

		$doc = $this->emit_document( $this->make_post( array( 'post_author' => $user->ID ) ) );

		$article = $this->node_of_type( $doc, 'Article' );
		$this->assertIsArray( $article, 'Expected an Article node in the graph.' );
		$this->assertSame(
			array( '@id' => Schema_Node_Ids::person( $user->ID, $user->user_nicename ) ),
			$article['author'],
			'Article.author must be an @id-only reference.'
		);

		$person = $this->node_of_type( $doc, 'Person' );
		$this->assertIsArray( $person, 'Expected the full Person node in the graph.' );
		$this->assertSame( Schema_Node_Ids::person( $user->ID, $user->user_nicename ), $person['@id'] );
		$this->assertSame( 'Jane Doe', $person['name'] );
		$this->assertSame( 'Creator', $person['jobTitle'] );
		$this->assertSame( array( '@id' => Schema_Node_Ids::organization() ), $person['worksFor'] );
	}

	/**
	 * The authors filter can credit several Person nodes; the Article then
	 * references each by `@id` and the graph carries every node.
	 */
	public function test_article_authors_filter_credits_multiple_authors() {
		$user   = $this->make_user();
		$guest  = array(
			'@type' => 'Person',
			'@id'   => 'https://example.test/author/guest/#person',
			'name'  => 'Guest Author',
		);
		$filter = static function ( $authors ) use ( $guest ) {
			$authors[] = $guest;
			return $authors;
		};
		add_filter( 'jetpack_seo_schema_article_authors', $filter );

		$doc = $this->emit_document( $this->make_post( array( 'post_author' => $user->ID ) ) );

		$article = $this->node_of_type( $doc, 'Article' );
		$this->assertSame(
			array(
				array( '@id' => Schema_Node_Ids::person( $user->ID, $user->user_nicename ) ),
				array( '@id' => $guest['@id'] ),
			),
			$article['author']
		);
		$this->assertContains( $guest, $doc['@graph'], 'The filtered Person node must be in the graph.' );
	}

	/**
	 * @dataProvider provide_coauthor_publisher_states
	 *
	 * @param string $site_name        The publisher's fallback name.
	 * @param string $site_represents  Publisher type.
	 * @param bool   $has_organization Whether an Organization resolves.
	 */
	#[DataProvider( 'provide_coauthor_publisher_states' )]
	public function test_wordpress_coauthor_matches_the_same_users_primary_author_node( $site_name, $site_represents, $has_organization ) {
		$this->set_site_name( $site_name );
		Schema_Settings::update( array( 'siteRepresents' => $site_represents ) );
		$user  = $this->make_user();
		$other = $this->make_user();
		update_user_meta( $user->ID, Author_Schema_Node::META_JOB_TITLE, 'Editor' );
		update_user_meta( $user->ID, Author_Schema_Node::META_SAME_AS, array( 'https://example.test/editor' ) );

		$id            = Schema_Node_Ids::person( $user->ID, $user->user_nicename );
		$primary_doc   = $this->emit_document( $this->make_post( array( 'post_author' => $user->ID ) ) );
		$primary_nodes = array_column( $primary_doc['@graph'], null, '@id' );
		if ( $has_organization ) {
			$this->assertSame( array( '@id' => home_url( '/#organization' ) ), $primary_nodes[ $id ]['worksFor'] );
		} else {
			$this->assertArrayNotHasKey( 'worksFor', $primary_nodes[ $id ] );
		}

		add_filter(
			'jetpack_seo_schema_article_authors',
			static function ( $authors ) use ( $user, $has_organization ) {
				$authors[] = Schema_Builder::build_person_node( $user, $has_organization );
				return $authors;
			}
		);
		$coauthor_doc   = $this->emit_document( $this->make_post( array( 'post_author' => $other->ID ) ) );
		$coauthor_nodes = array_column( $coauthor_doc['@graph'], null, '@id' );

		$this->assertSame( $primary_nodes[ $id ], $coauthor_nodes[ $id ] );
		$this->assertContains( array( '@id' => $id ), $this->node_of_type( $coauthor_doc, 'Article' )['author'] );
	}

	/**
	 * @return array[]
	 */
	public static function provide_coauthor_publisher_states() {
		return array(
			'Organization publisher' => array( 'Assessment publisher', 'organization', true ),
			'Person publisher'       => array( 'Personal publication', 'person', false ),
			'No Organization'        => array( '', 'organization', false ),
		);
	}

	/**
	 * An author returned twice is output once, and a single node returned
	 * instead of a list still counts.
	 */
	public function test_article_authors_filter_dedupes_and_accepts_single_node() {
		$user  = $this->make_user();
		$guest = array(
			'@type' => 'Person',
			'@id'   => 'https://example.test/author/guest/#person',
			'name'  => 'Guest Author',
		);

		add_filter(
			'jetpack_seo_schema_article_authors',
			static function ( $authors ) use ( $guest ) {
				return array_merge( $authors, $authors, array( $guest ) );
			}
		);
		$doc = $this->emit_document( $this->make_post( array( 'post_author' => $user->ID ) ) );
		$this->assertCount( 2, $this->node_of_type( $doc, 'Article' )['author'] );
		$this->assertCount( 2, array_filter( $doc['@graph'], static fn( $node ) => 'Person' === ( $node['@type'] ?? '' ) ) );

		remove_all_filters( 'jetpack_seo_schema_article_authors' );
		$guest['@id'] = '123';
		add_filter(
			'jetpack_seo_schema_article_authors',
			static function () use ( $guest ) {
				return $guest;
			}
		);
		$doc = $this->emit_document( $this->make_post( array( 'post_author' => $user->ID ) ) );
		$this->assertSame( array( '@id' => $guest['@id'] ), $this->node_of_type( $doc, 'Article' )['author'] );
		$this->assertContains( $guest, $doc['@graph'] );
		$this->assertCount( 1, array_filter( $doc['@graph'], static fn( $node ) => 'Person' === ( $node['@type'] ?? '' ) ) );
	}

	/**
	 * Crediting the site's own Person as author references the publisher node
	 * rather than adding it a second time.
	 *
	 * @dataProvider provide_site_person_identifiers
	 * @param string $previous_identifier Previously saved identifier.
	 * @param string $identifier Identifier to save.
	 * @param string $expected_id Expected publisher and author ID.
	 */
	#[DataProvider( 'provide_site_person_identifiers' )]
	public function test_article_authors_filter_does_not_duplicate_site_person( $previous_identifier, $identifier, $expected_id ) {
		add_filter( 'home_url', static fn() => 'https://example.test/' );
		Schema_Settings::update( array( 'person' => array( 'identifier' => $previous_identifier ) ) );
		Schema_Settings::update(
			array(
				'siteRepresents' => 'person',
				'person'         => array(
					'name'       => 'Site Owner',
					'identifier' => $identifier,
				),
			)
		);
		add_filter(
			'jetpack_seo_schema_article_authors',
			static function () {
				return array(
					array(
						'@type' => 'Person',
						'@id'   => Schema_Node_Ids::site_person(),
						'name'  => 'Site Owner',
					),
				);
			}
		);

		$doc = $this->emit_document( $this->make_post( array( 'post_author' => $this->make_user()->ID ) ) );

		$article = $this->node_of_type( $doc, 'Article' );
		$this->assertSame( array( '@id' => $expected_id ), $article['author'] );
		$this->assertSame( array( '@id' => $expected_id ), $article['publisher'] );
		$this->assertSame( $expected_id, $this->node_of_type( $doc, 'Person' )['@id'] );
		$this->assertCount( 1, array_filter( $doc['@graph'], static fn( $node ) => 'Person' === ( $node['@type'] ?? '' ) ) );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function provide_site_person_identifiers() {
		$custom = 'https://jane.example/about/#person';
		return array(
			'default' => array( '', '', 'https://example.test/#person' ),
			'custom'  => array( '', $custom, $custom ),
			'cleared' => array( $custom, '', 'https://example.test/#person' ),
		);
	}

	/**
	 * Filtered entries without an `@id` are dropped, so an empty result leaves
	 * the Article with no author rather than a broken reference.
	 */
	public function test_article_authors_filter_drops_entries_without_id() {
		$user   = $this->make_user();
		$filter = static function () {
			return array(
				array(
					'@type' => 'Person',
					'name'  => 'No Id',
				),
				'not-a-node',
			);
		};
		add_filter( 'jetpack_seo_schema_article_authors', $filter );

		$doc = $this->emit_document( $this->make_post( array( 'post_author' => $user->ID ) ) );

		$article = $this->node_of_type( $doc, 'Article' );
		$this->assertArrayNotHasKey( 'author', $article );
		$this->assertNull( $this->node_of_type( $doc, 'Person' ) );
	}

	/**
	 * Without an Organization, author archives emit ProfilePage and Person nodes
	 * linked by `mainEntity`, with no `worksFor`.
	 */
	public function test_author_archive_emits_profile_page_wrapping_person() {
		$this->set_site_name( '' );
		$user = $this->make_user();

		$doc = $this->emit_author_document( $user );

		$person       = $this->node_of_type( $doc, 'Person' );
		$profile_page = $this->node_of_type( $doc, 'ProfilePage' );
		$this->assertIsArray( $person, 'Expected a Person node in the graph.' );
		$this->assertIsArray( $profile_page, 'Expected a ProfilePage node in the graph.' );
		$this->assertSame( $person['@id'], $profile_page['mainEntity']['@id'] );
		$this->assertArrayNotHasKey( 'worksFor', $person );
		$this->assertIsArray( $this->node_of_type( $doc, 'BreadcrumbList' ) );
	}

	/**
	 * An author archive defines the Organization its Person's `worksFor` points to.
	 */
	public function test_author_archive_person_works_for_organization() {
		$this->set_site_name( 'Acme Co' );
		$user = $this->make_user();

		$doc = $this->emit_author_document( $user );

		$person = $this->node_of_type( $doc, 'Person' );
		$this->assertIsArray( $person, 'Expected a Person node in the graph.' );
		$this->assertSame( array( '@id' => Schema_Node_Ids::organization() ), $person['worksFor'] );

		$organization = $this->node_of_type( $doc, 'Organization' );
		$this->assertIsArray( $organization, 'Expected the Organization node in the graph.' );
		$this->assertSame( $organization['@id'], $person['worksFor']['@id'] );
	}

	/**
	 * Saved schema settings reach the emitted JSON-LD: a configured `sameAs` (and a
	 * `name` override) flows through Schema_Settings → the `$settings` seam on
	 * Organization_Schema_Node → the emitted Organization node. This is the end-to-end
	 * proof that the settings store is wired into the front-end output.
	 */
	public function test_emitted_organization_reflects_saved_schema_settings() {
		$this->set_site_name( 'Acme Co' );
		Schema_Settings::update(
			array(
				'organization' => array(
					'name'   => 'Acme Corporation',
					'sameAs' => array( 'https://twitter.com/acme', 'https://facebook.com/acme' ),
					'email'  => 'hello@acme.test',
				),
			)
		);

		$doc = $this->emit_front_page_document();

		$organization = $this->node_of_type( $doc, 'Organization' );
		$this->assertIsArray( $organization, 'Expected an Organization node in the graph.' );
		// The stored name override wins over the Site Title.
		$this->assertSame( 'Acme Corporation', $organization['name'] );
		$this->assertSame(
			array( 'https://twitter.com/acme', 'https://facebook.com/acme' ),
			$organization['sameAs']
		);
		$this->assertSame( 'hello@acme.test', $organization['email'] );
	}

	/**
	 * With no saved settings, the emitted Organization node still comes purely from
	 * site identity and omits `sameAs` / `email`.
	 */
	public function test_emitted_organization_unconfigured_preserves_site_identity_only() {
		$this->set_site_name( 'Acme Co' );

		$doc = $this->emit_front_page_document();

		$organization = $this->node_of_type( $doc, 'Organization' );
		$this->assertSame( 'Acme Co', $organization['name'] );
		$this->assertArrayNotHasKey( 'sameAs', $organization );
		$this->assertArrayNotHasKey( 'email', $organization );
	}

	/**
	 * Enabled LocalBusiness settings with an address decorate the front-page
	 * Organization node in place.
	 */
	public function test_front_page_organization_emits_local_business_details_when_configured() {
		$this->set_site_name( 'Acme Co' );
		Schema_Settings::update(
			array(
				'localBusiness' => array(
					'enabled' => true,
					'address' => array(
						'streetAddress' => '123 Main St',
					),
				),
			)
		);

		$doc = $this->emit_front_page_document();

		$organization   = $this->node_of_type( $doc, 'Organization' );
		$local_business = $this->node_of_type( $doc, 'LocalBusiness' );
		$this->assertIsArray( $organization, 'Expected the Organization node to remain findable.' );
		$this->assertSame( $organization, $local_business );
		$this->assertSame( array( 'Organization', 'LocalBusiness' ), $organization['@type'] );
		$this->assertSame( 'PostalAddress', $organization['address']['@type'] );
		$this->assertSame( '123 Main St', $organization['address']['streetAddress'] );
	}

	/**
	 * Disabled LocalBusiness settings keep the front-page Organization node plain.
	 */
	public function test_front_page_organization_stays_plain_when_local_business_disabled() {
		$this->set_site_name( 'Acme Co' );
		Schema_Settings::update(
			array(
				'localBusiness' => array(
					'enabled' => false,
					'address' => array(
						'streetAddress' => '123 Main St',
					),
				),
			)
		);

		$doc = $this->emit_front_page_document();

		$organization = $this->node_of_type( $doc, 'Organization' );
		$this->assertSame( 'Organization', $organization['@type'] );
		$this->assertArrayNotHasKey( 'address', $organization );
		$this->assertNull( $this->node_of_type( $doc, 'LocalBusiness' ) );
	}

	/**
	 * A Woo template that never renders its breadcrumb gets Jetpack's late
	 * fallback instead of ending the request with no BreadcrumbList.
	 */
	public function test_woo_template_without_rendered_breadcrumb_emits_jetpack_fallback() {
		\WooCommerce::$is_template = true;
		$this->register_woo_schema_hooks();

		$html  = $this->capture_woo_schema_lifecycle( $this->make_post( array( 'post_type' => 'page' ) ), false );
		$nodes = $this->schema_nodes_of_type_from_html( $html, 'BreadcrumbList' );

		$this->assertCount( 1, $nodes );
		$this->assertArrayNotHasKey( '@id', $nodes[0], 'Expected Jetpack fallback data, not the WooCommerce fixture.' );
	}

	/**
	 * A Woo template that generated BreadcrumbList data remains authoritative and
	 * does not receive a duplicate Jetpack fallback in the footer.
	 */
	public function test_woo_template_with_rendered_breadcrumb_emits_only_woocommerce_node() {
		\WooCommerce::$is_template = true;
		$this->register_woo_schema_hooks();

		$html  = $this->capture_woo_schema_lifecycle( $this->make_post( array( 'post_type' => 'page' ) ), true );
		$nodes = $this->schema_nodes_of_type_from_html( $html, 'BreadcrumbList' );

		$this->assertCount( 1, $nodes );
		$this->assertSame( 'https://example.test/#woocommerce-breadcrumb', $nodes[0]['@id'] );
	}

	/**
	 * Firing WooCommerce's breadcrumb action is not enough when its generator
	 * returns without storing data; Jetpack still supplies the late fallback.
	 */
	public function test_woo_breadcrumb_action_without_generated_data_emits_jetpack_fallback() {
		\WooCommerce::$is_template                       = true;
		\WC()->structured_data->generate_breadcrumb_data = false;
		$this->register_woo_schema_hooks();

		$html  = $this->capture_woo_schema_lifecycle( $this->make_post( array( 'post_type' => 'page' ) ), true );
		$nodes = $this->schema_nodes_of_type_from_html( $html, 'BreadcrumbList' );

		$this->assertCount( 1, $nodes );
		$this->assertArrayNotHasKey( '@id', $nodes[0], 'Expected Jetpack fallback data, not the WooCommerce fixture.' );
	}

	/**
	 * Disabling Jetpack BreadcrumbList output also disables its WooCommerce
	 * fallback when the template did not generate one.
	 */
	public function test_disabled_breadcrumb_setting_does_not_emit_woo_fallback() {
		\WooCommerce::$is_template = true;
		$this->register_woo_schema_hooks();
		Schema_Settings::update( array( 'breadcrumbList' => array( 'enabled' => false ) ) );

		$html = $this->capture_woo_schema_lifecycle( $this->make_post( array( 'post_type' => 'page' ) ), false );

		$this->assertCount( 0, $this->schema_nodes_of_type_from_html( $html, 'BreadcrumbList' ) );
	}

	/**
	 * Both WooCommerce callbacks are required before Jetpack suppresses its node.
	 */
	public function test_woo_template_does_not_suppress_breadcrumb_with_only_one_callback() {
		$structured_data           = \WC()->structured_data;
		\WooCommerce::$is_template = true;
		$callbacks                 = array(
			array( 'woocommerce_breadcrumb', 'generate_breadcrumblist_data' ),
			array( 'wp_footer', 'output_structured_data' ),
		);

		foreach ( $callbacks as $callback ) {
			$this->remove_woo_schema_hooks();
			add_action( $callback[0], array( $structured_data, $callback[1] ) );

			$doc = $this->emit_document( $this->make_post( array( 'post_type' => 'page' ) ) );
			$this->assertIsArray( $this->node_of_type( $doc, 'BreadcrumbList' ) );
		}
	}

	/**
	 * Active WooCommerce callbacks do not suppress Jetpack on an ordinary post.
	 */
	public function test_woo_callbacks_do_not_suppress_breadcrumb_on_regular_post() {
		$this->register_woo_schema_hooks();

		$doc = $this->emit_document( $this->make_post() );

		$this->assertIsArray( $this->node_of_type( $doc, 'Article' ) );
		$this->assertIsArray( $this->node_of_type( $doc, 'BreadcrumbList' ) );
	}

	/**
	 * When the site represents a Person, the home page emits the site-level Person
	 * node as the main entity — no Organization or WebSite publisher pointing at one —
	 * and the WebSite references the Person as its `publisher`.
	 */
	public function test_emits_person_as_site_entity_on_front_page_when_selected() {
		$this->set_site_name( 'Jane Rivera' );
		Schema_Settings::update( array( 'siteRepresents' => 'person' ) );

		$doc = $this->emit_front_page_document();

		$person = $this->node_of_type( $doc, 'Person' );
		$this->assertIsArray( $person, 'Expected the site-level Person node on the home page.' );
		$this->assertSame( Schema_Node_Ids::site_person(), $person['@id'] );
		$this->assertSame( 'Jane Rivera', $person['name'] );

		// The Organization is not the site entity here, so it is not emitted.
		$this->assertNull( $this->node_of_type( $doc, 'Organization' ), 'A person-site emits no Organization node.' );

		$website = $this->node_of_type( $doc, 'WebSite' );
		$this->assertIsArray( $website, 'Expected a WebSite node in the graph.' );
		$this->assertSame( Schema_Node_Ids::site_person(), $website['publisher']['@id'] );
	}

	/** The custom site Person identifier must resolve as the publisher in both page graphs. */
	public function test_custom_site_person_identifier_is_used_in_publisher_references() {
		$this->set_site_name( 'Jane Rivera' );
		$identifier = 'https://jane.example/about/#person';
		Schema_Settings::update(
			array(
				'siteRepresents' => 'person',
				'person'         => array( 'identifier' => ' ' . $identifier . ' ' ),
			)
		);

		$home = $this->emit_front_page_document();
		$this->assertSame( $identifier, $this->node_of_type( $home, 'Person' )['@id'] );
		$this->assertSame( array( '@id' => $identifier ), $this->node_of_type( $home, 'WebSite' )['publisher'] );

		$author  = $this->make_user( array( 'display_name' => 'Guest Author' ) );
		$article = $this->emit_document( $this->make_post( array( 'post_author' => $author->ID ) ) );
		$nodes   = array_column( $article['@graph'], null, '@id' );
		$schema  = $this->node_of_type( $article, 'Article' );
		$this->assertSame( array( '@id' => $identifier ), $schema['publisher'] );
		$this->assertSame( 'Jane Rivera', $nodes[ $identifier ]['name'] );
		$this->assertSame( 'Guest Author', $nodes[ $schema['author']['@id'] ]['name'] );
	}

	/**
	 * A static Article front page defines its site publisher only once.
	 *
	 * @dataProvider provide_publisher_types
	 *
	 * @param string $site_represents Publisher type.
	 * @param string $type            Expected `@type` of the publisher.
	 */
	#[DataProvider( 'provide_publisher_types' )]
	public function test_static_article_front_page_defines_publisher_once( $site_represents, $type ) {
		$this->set_site_name( 'Jane Rivera' );
		Schema_Settings::update( array( 'siteRepresents' => $site_represents ) );
		$author = $this->make_user();
		$post   = $this->make_post(
			array(
				'ID'          => 71,
				'post_type'   => 'page',
				'post_author' => $author->ID,
			)
		);
		$this->set_schema_type( 'article' );
		add_filter(
			'pre_option_show_on_front',
			static function () {
				return 'page';
			}
		);
		add_filter(
			'pre_option_page_on_front',
			static function () use ( $post ) {
				return $post->ID;
			}
		);

		global $wp_query;
		$wp_query                    = new \WP_Query();
		$wp_query->is_page           = true;
		$wp_query->is_singular       = true;
		$wp_query->queried_object    = $post;
		$wp_query->queried_object_id = $post->ID;
		$this->assertTrue( is_front_page() );
		$doc       = $this->capture_emitted_document();
		$publisher = array_values(
			array_filter(
				$doc['@graph'],
				static function ( $node ) {
					return in_array( $node['@id'] ?? '', array( Schema_Node_Ids::site_person(), Schema_Node_Ids::organization() ), true );
				}
			)
		);

		$this->assertCount( 1, $publisher );
		$this->assertSame( $type, $publisher[0]['@type'] );
		$this->assertSame( 'Jane Rivera', $publisher[0]['name'] );
		$article = $this->node_of_type( $doc, 'Article' );
		$website = $this->node_of_type( $doc, 'WebSite' );
		$this->assertSame( array( '@id' => $publisher[0]['@id'] ), $article['publisher'] );
		$this->assertSame( $article['publisher'], $website['publisher'] );
		$this->assertNotSame( $article['publisher']['@id'], $article['author']['@id'] );
	}

	/**
	 * Publisher types and the node each one emits.
	 *
	 * @return array[]
	 */
	public static function provide_publisher_types() {
		return array(
			'person'       => array( 'person', 'Person' ),
			'organization' => array( 'organization', 'Organization' ),
		);
	}

	/**
	 * Resolve the site's Person publisher within the post graph, separately from its author.
	 */
	public function test_post_references_person_publisher_when_site_represents_person() {
		$this->set_site_name( 'Jane Rivera' );
		Schema_Settings::update(
			array(
				'siteRepresents' => 'person',
				'person'         => array(
					'name'        => 'Jane Rivera',
					'description' => 'An independent publisher.',
					'sameAs'      => array( 'https://example.com/jane' ),
				),
			)
		);
		$author = $this->make_user( array( 'display_name' => 'Guest Author' ) );
		$doc    = $this->emit_document( $this->make_post( array( 'post_author' => $author->ID ) ) );

		$article = $this->node_of_type( $doc, 'Article' );
		$this->assertIsArray( $article, 'Expected an Article node in the graph.' );
		$this->assertSame( Schema_Node_Ids::site_person(), $article['publisher']['@id'] );

		$nodes     = array_column( $doc['@graph'], null, '@id' );
		$publisher = $nodes[ $article['publisher']['@id'] ];
		$this->assertSame( 'Person', $publisher['@type'] );
		$this->assertSame( 'Jane Rivera', $publisher['name'] );
		$this->assertSame( 'An independent publisher.', $publisher['description'] );
		$this->assertSame( array( 'https://example.com/jane' ), $publisher['sameAs'] );
		$this->assertNotSame( $article['publisher']['@id'], $article['author']['@id'] );
		$this->assertSame( 'Guest Author', $nodes[ $article['author']['@id'] ]['name'] );
		$this->assertArrayNotHasKey( 'worksFor', $nodes[ $article['author']['@id'] ] );
		$this->assertNull( $this->node_of_type( $doc, 'Organization' ), 'A person-site emits no Organization node.' );
	}

	/**
	 * On a person-site the author-archive Person carries no `worksFor` — there is no
	 * Organization for the author to belong to, even though the site has a name.
	 */
	public function test_person_site_author_archive_person_has_no_works_for() {
		$this->set_site_name( 'Jane Rivera' );
		Schema_Settings::update( array( 'siteRepresents' => 'person' ) );
		$user = $this->make_user();

		$doc = $this->emit_author_document( $user );

		$person = $this->node_of_type( $doc, 'Person' );
		$this->assertIsArray( $person, 'Expected the author Person node in the graph.' );
		$this->assertArrayNotHasKey( 'worksFor', $person, 'A person-site has no Organization to work for.' );
	}

	/**
	 * Saved Person settings reach the emitted JSON-LD: a configured `name` override
	 * and `sameAs` flow through Schema_Settings → Person_Schema_Node → the home page.
	 */
	public function test_front_page_person_reflects_saved_settings() {
		$this->set_site_name( 'Jane Rivera' );
		Schema_Settings::update(
			array(
				'siteRepresents' => 'person',
				'person'         => array(
					'name'   => 'Jane A. Rivera',
					'sameAs' => array( 'https://linkedin.com/in/jane' ),
				),
			)
		);

		$doc = $this->emit_front_page_document();

		$person = $this->node_of_type( $doc, 'Person' );
		$this->assertIsArray( $person, 'Expected the site-level Person node on the home page.' );
		$this->assertSame( 'Jane A. Rivera', $person['name'] );
		$this->assertSame( array( 'https://linkedin.com/in/jane' ), $person['sameAs'] );
	}

	/**
	 * LocalBusiness is a refinement of the Organization entity, so a person-site
	 * emits no LocalBusiness node even when local-business details were configured
	 * (e.g. before the admin switched the site to represent a person).
	 */
	public function test_person_site_drops_local_business_details() {
		$this->set_site_name( 'Jane Rivera' );
		Schema_Settings::update(
			array(
				'siteRepresents' => 'person',
				'localBusiness'  => array(
					'enabled' => true,
					'address' => array( 'streetAddress' => '123 Main St' ),
				),
			)
		);

		$doc = $this->emit_front_page_document();

		$this->assertIsArray( $this->node_of_type( $doc, 'Person' ), 'Expected the site-level Person node.' );
		$this->assertNull( $this->node_of_type( $doc, 'LocalBusiness' ), 'A person-site emits no LocalBusiness node.' );
		$this->assertNull( $this->node_of_type( $doc, 'Organization' ), 'A person-site emits no Organization node.' );
	}

	/**
	 * A FAQPage carries no `publisher`, so its post doesn't define the Organization.
	 */
	public function test_faqpage_has_no_publisher() {
		$this->set_site_name( 'Acme Co' );
		$this->set_schema_type( 'faq' );

		$content  = '<!-- wp:details -->';
		$content .= '<details class="wp-block-details"><summary>What is SEO?</summary>';
		$content .= '<!-- wp:paragraph --><p>Search engine optimization.</p><!-- /wp:paragraph -->';
		$content .= '</details><!-- /wp:details -->';

		$doc = $this->emit_document( $this->make_post( array( 'post_content' => $content ) ) );

		$faq = $this->node_of_type( $doc, 'FAQPage' );
		$this->assertIsArray( $faq, 'Expected a FAQPage node in the graph.' );
		$this->assertArrayNotHasKey( 'publisher', $faq );

		$this->assertNull( $this->node_of_type( $doc, 'Organization' ), 'Nothing on a FAQ post references the Organization.' );
	}
}
