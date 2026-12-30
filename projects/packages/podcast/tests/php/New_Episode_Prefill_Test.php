<?php
/**
 * @package automattic/jetpack-podcast
 */

namespace Automattic\Jetpack\Podcast\Tests;

use Automattic\Jetpack\Podcast\New_Episode_Prefill;
use Automattic\Jetpack\Podcast\Podcast_Gate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Podcast\New_Episode_Prefill
 */
#[CoversClass( New_Episode_Prefill::class )]
class New_Episode_Prefill_Test extends BaseTestCase {

	/**
	 * `terms_pre_query` closures added by `seed_category_term()`, removed in `tearDown()`.
	 *
	 * @var callable[]
	 */
	private $terms_filters = array();

	protected function setUp(): void {
		parent::setUp();
		$this->reset_prefill_state();
	}

	protected function tearDown(): void {
		if ( has_action( 'wp_insert_post', array( New_Episode_Prefill::class, 'assign_category' ) ) ) {
			remove_action( 'wp_insert_post', array( New_Episode_Prefill::class, 'assign_category' ), 10 );
		}
		if ( has_filter( 'default_content', array( New_Episode_Prefill::class, 'prefill_block_content' ) ) ) {
			remove_filter( 'default_content', array( New_Episode_Prefill::class, 'prefill_block_content' ), 10 );
		}
		foreach ( $this->terms_filters as $terms_filter ) {
			remove_filter( 'terms_pre_query', $terms_filter, 10 );
		}
		$this->terms_filters = array();
		delete_option( 'podcasting_category_id' );
		delete_transient( Podcast_Gate::PURCHASES_TRANSIENT );
		wp_cache_flush();
		$_GET = array();
		$this->reset_prefill_state();
		parent::tearDown();
	}

	/**
	 * Seed the gate's purchases lookup: a Growth purchase grants access, an empty
	 * list denies it.
	 *
	 * @param bool $has_access Whether the site should have product access.
	 */
	private function set_product_access( bool $has_access ) {
		set_transient(
			Podcast_Gate::PURCHASES_TRANSIENT,
			$has_access ? array( array( 'product_slug' => 'jetpack_growth_yearly' ) ) : array()
		);
	}

	/**
	 * @param int         $term_id Term ID to seed.
	 * @param string|null $slug    Slug to match in `terms_pre_query`, or null to skip slug lookups.
	 */
	private function seed_category_term( int $term_id, ?string $slug = null ): void {
		if ( ! taxonomy_exists( 'category' ) ) {
			register_taxonomy( 'category', 'post', array( 'hierarchical' => true ) );
		}
		$term = new \WP_Term(
			(object) array(
				'term_id'          => $term_id,
				'name'             => 'Podcast Category',
				'slug'             => $slug ?? 'podcast-category-' . $term_id,
				'taxonomy'         => 'category',
				'term_taxonomy_id' => $term_id,
			)
		);
		wp_cache_set( $term_id, $term, 'terms' );

		if ( null === $slug ) {
			return;
		}

		$terms_filter          = static function ( $terms, $query ) use ( $term, $slug ) {
			if ( isset( $query->query_vars['slug'][0] ) && $slug === $query->query_vars['slug'][0] ) {
				return array( $term );
			}
			return $terms;
		};
		$this->terms_filters[] = $terms_filter;
		add_filter( 'terms_pre_query', $terms_filter, 10, 2 );
	}

	/**
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function provide_category_option_configs(): array {
		return array(
			'numeric podcasting_category_id' => array( 'podcasting_category_id', null ),
			'legacy podcasting_archive slug' => array( 'podcasting_archive', 'legacy-podcast' ),
		);
	}

	/**
	 * @dataProvider provide_category_option_configs
	 *
	 * @param string      $option Option storing the configured podcast category.
	 * @param string|null $slug   Legacy category slug, or null for numeric option storage.
	 */
	#[DataProvider( 'provide_category_option_configs' )]
	public function test_maybe_register_handlers_requires_flagged_post_new_screen_and_configured_category( string $option, ?string $slug ) {
		global $pagenow;
		$pagenow = 'post-new.php';

		$_GET[ New_Episode_Prefill::QUERY_VAR ] = '1';
		New_Episode_Prefill::maybe_register_handlers();

		$this->assertFalse( has_action( 'wp_insert_post', array( New_Episode_Prefill::class, 'assign_category' ) ) );

		$this->seed_category_term( 123, $slug );
		update_option( $option, $slug ?? 123 );
		New_Episode_Prefill::maybe_register_handlers();

		$this->assertSame( 10, has_action( 'wp_insert_post', array( New_Episode_Prefill::class, 'assign_category' ) ) );
		$this->assertSame( 10, has_filter( 'default_content', array( New_Episode_Prefill::class, 'prefill_block_content' ) ) );
	}

	/**
	 * @dataProvider provide_category_option_configs
	 *
	 * @param string      $option Option storing the configured podcast category.
	 * @param string|null $slug   Legacy category slug, or null for numeric option storage.
	 */
	#[DataProvider( 'provide_category_option_configs' )]
	public function test_assign_category_sets_configured_category_for_initial_auto_draft( string $option, ?string $slug ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'prefill-author',
				'user_pass'  => 'pass',
				'user_email' => 'prefill-author@example.com',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		$category_id = wp_create_category( 'Podcast Category' );
		$this->seed_category_term( (int) $category_id, $slug );
		update_option( $option, $slug ?? $category_id );

		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Auto Draft',
				'post_type'   => 'post',
				'post_status' => 'auto-draft',
			)
		);

		// WorDBless lacks the term-relationships table; spy on set_object_terms.
		$spy    = array();
		$record = function ( $object_id, $terms, $tt_ids, $taxonomy ) use ( &$spy ) {
			$spy[] = array(
				'object_id' => (int) $object_id,
				'taxonomy'  => $taxonomy,
				'terms'     => array_map( 'intval', (array) $terms ),
			);
		};
		add_action( 'set_object_terms', $record, 10, 4 );

		add_action( 'wp_insert_post', array( New_Episode_Prefill::class, 'assign_category' ), 10, 3 );
		do_action( 'wp_insert_post', $post_id, get_post( $post_id ), false );

		remove_action( 'set_object_terms', $record, 10 );

		$this->assertSame(
			array(
				array(
					'object_id' => (int) $post_id,
					'taxonomy'  => 'category',
					'terms'     => array( (int) $category_id ),
				),
			),
			$spy
		);
		$this->assertFalse( has_action( 'wp_insert_post', array( New_Episode_Prefill::class, 'assign_category' ) ) );

		wp_delete_post( $post_id, true );
		wp_delete_user( $user_id );
		wp_delete_category( $category_id );
	}

	public function test_assign_category_does_not_override_updates_or_non_auto_drafts() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'prefill-updater',
				'user_pass'  => 'pass',
				'user_email' => 'prefill-updater@example.com',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		$current_category = wp_create_category( 'Current Category' );
		$podcast_category = wp_create_category( 'Podcast Category' );
		$this->seed_category_term( (int) $podcast_category );
		update_option( 'podcasting_category_id', $podcast_category );

		$post_id = wp_insert_post(
			array(
				'post_title'    => 'Draft',
				'post_type'     => 'post',
				'post_status'   => 'draft',
				'post_category' => array( $current_category ),
			)
		);

		$spy    = array();
		$record = function ( $object_id, $terms, $tt_ids, $taxonomy ) use ( &$spy, $post_id ) {
			if ( (int) $object_id === (int) $post_id && 'category' === $taxonomy ) {
				$spy[] = array_map( 'intval', (array) $terms );
			}
		};
		add_action( 'set_object_terms', $record, 10, 4 );

		New_Episode_Prefill::assign_category( $post_id, get_post( $post_id ), true );
		New_Episode_Prefill::assign_category( $post_id, get_post( $post_id ), false );

		remove_action( 'set_object_terms', $record, 10 );

		$this->assertSame( array(), $spy );

		wp_delete_post( $post_id, true );
		wp_delete_user( $user_id );
		wp_delete_category( $current_category );
		wp_delete_category( $podcast_category );
	}

	public function test_prefill_block_content_only_inserts_for_empty_post_content() {
		$this->set_product_access( true );

		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Auto Draft',
				'post_type'   => 'post',
				'post_status' => 'auto-draft',
			)
		);
		$post    = get_post( $post_id );

		$this->assertSame(
			'Already set',
			New_Episode_Prefill::prefill_block_content( 'Already set', $post )
		);

		$this->assertSame(
			"<!-- wp:jetpack/podcast-episode /-->\n",
			New_Episode_Prefill::prefill_block_content( '', $post )
		);

		wp_delete_post( $post_id, true );
	}

	public function test_prefill_block_content_falls_back_to_audio_block_without_product_access() {
		$this->set_product_access( false );

		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Auto Draft',
				'post_type'   => 'post',
				'post_status' => 'auto-draft',
			)
		);
		$post    = get_post( $post_id );

		$this->assertSame(
			"<!-- wp:audio /-->\n",
			New_Episode_Prefill::prefill_block_content( '', $post )
		);

		wp_delete_post( $post_id, true );
	}

	private function reset_prefill_state() {
		$property = new \ReflectionProperty( New_Episode_Prefill::class, 'handled_post_id' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, 0 );
	}
}
