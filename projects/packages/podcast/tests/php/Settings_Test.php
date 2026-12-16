<?php
/**
 * @package automattic/jetpack-podcast
 */

namespace Automattic\Jetpack\Podcast\Tests;

use Automattic\Jetpack\Podcast\Settings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Podcast\Settings
 */
#[CoversClass( Settings::class )]
class Settings_Test extends BaseTestCase {

	public function test_register_settings_keeps_sanitizers_but_not_core_rest_exposure() {
		Settings::register_settings();

		$registered = get_registered_settings();

		foreach ( Settings::OPTION_NAMES as $name ) {
			$this->assertArrayHasKey( $name, $registered, "$name should be registered" );
			$this->assertNotEmpty( $registered[ $name ]['sanitize_callback'], "$name should keep its sanitize_callback" );
			$this->assertEmpty( $registered[ $name ]['show_in_rest'], "$name should not be exposed through core /wp/v2/settings" );
		}
	}

	public function test_get_all_returns_every_option_key_with_padded_maps() {
		update_option( 'podcasting_title', 'My Show' );
		update_option( 'podcasting_show_urls', array( 'apple' => 'https://podcasts.apple.com/show/1' ) );

		$all = Settings::get_all();

		foreach ( Settings::OPTION_NAMES as $name ) {
			$this->assertArrayHasKey( $name, $all, "$name should be present in get_all()" );
		}

		$this->assertSame( 'My Show', $all['podcasting_title'] );
		$this->assertIsBool( $all['podcasting_explicit'] );

		$expected_keys = array_keys( Settings::SHOW_URL_HOSTS );
		$this->assertSame( $expected_keys, array_keys( $all['podcasting_show_urls'] ) );
		$this->assertSame( $expected_keys, array_keys( $all['podcasting_show_states'] ) );
		$this->assertSame( 'https://podcasts.apple.com/show/1', $all['podcasting_show_urls']['apple'] );
		$this->assertSame( '', $all['podcasting_show_urls']['spotify'] );

		delete_option( 'podcasting_title' );
		delete_option( 'podcasting_show_urls' );
	}

	public function test_rest_schema_properties_types_every_option() {
		$schema = Settings::rest_schema_properties();

		foreach ( Settings::OPTION_NAMES as $name ) {
			$this->assertArrayHasKey( $name, $schema, "$name should have an update arg schema" );
			$this->assertArrayHasKey( 'type', $schema[ $name ], "$name schema should declare a type" );
		}

		$this->assertSame( 'integer', $schema['podcasting_category_id']['type'] );
		$this->assertSame( 'integer', $schema['podcasting_image_id']['type'] );
		$this->assertSame( 'object', $schema['podcasting_show_urls']['type'] );
		$this->assertSame( 'object', $schema['podcasting_show_states']['type'] );
		$this->assertSame( array( 'boolean', 'string' ), $schema['podcasting_explicit']['type'] );
	}

	public function test_register_adds_options_to_jetpack_sync_whitelist() {
		Settings::register();

		$whitelist = apply_filters( 'jetpack_sync_options_whitelist', array() );

		foreach ( Settings::OPTION_NAMES as $name ) {
			$this->assertContains( $name, $whitelist );
		}
		$this->assertNotFalse( has_action( 'add_option_podcasting_redirect_url', array( Settings::class, 'purge_feed_cache' ) ) );
		$this->assertNotFalse( has_action( 'update_option_podcasting_redirect_url', array( Settings::class, 'purge_feed_cache' ) ) );
		$this->assertNotFalse( has_action( 'delete_option_podcasting_redirect_url', array( Settings::class, 'purge_feed_cache' ) ) );
	}

	/**
	 * Catches drift between `OPTION_NAMES` (which drives sync) and the set of
	 * options actually wired up in `register_settings()`.
	 */
	public function test_option_names_constant_matches_registered_settings() {
		Settings::register_settings();

		$registered = array_values(
			array_filter(
				array_keys( get_registered_settings() ),
				static function ( $name ) {
					return 0 === strpos( $name, 'podcasting_' );
				}
			)
		);

		$expected = Settings::OPTION_NAMES;
		sort( $expected );
		sort( $registered );

		$this->assertSame( $expected, $registered );
	}

	public function test_sanitize_explicit_normalizes_to_boolean() {
		$this->assertTrue( Settings::sanitize_explicit( true ) );
		$this->assertTrue( Settings::sanitize_explicit( 'yes' ) );
		$this->assertTrue( Settings::sanitize_explicit( 'YES' ) );
		$this->assertTrue( Settings::sanitize_explicit( 'true' ) );
		$this->assertTrue( Settings::sanitize_explicit( '1' ) );
		$this->assertTrue( Settings::sanitize_explicit( 1 ) );

		$this->assertFalse( Settings::sanitize_explicit( false ) );
		$this->assertFalse( Settings::sanitize_explicit( 'no' ) );
		$this->assertFalse( Settings::sanitize_explicit( 'clean' ) );
		$this->assertFalse( Settings::sanitize_explicit( 'maybe' ) );
		$this->assertFalse( Settings::sanitize_explicit( '' ) );
		$this->assertFalse( Settings::sanitize_explicit( null ) );
	}

	public function test_sanitize_show_type_only_accepts_serial_or_episodic() {
		$this->assertSame( 'serial', Settings::sanitize_show_type( 'serial' ) );
		$this->assertSame( 'episodic', Settings::sanitize_show_type( 'bogus' ) );
	}

	public function test_sanitize_redirect_url_accepts_valid_http_and_https_urls() {
		$cat_id = $this->seed_category_term( 9 );
		update_option( 'podcasting_category_id', $cat_id );

		try {
			$this->assertSame(
				'https://feeds.transistor.fm/my-show',
				Settings::sanitize_redirect_url( '  https://feeds.transistor.fm/my-show  ' )
			);
			$this->assertSame(
				'http://feeds.example.com/podcast.xml?format=rss',
				Settings::sanitize_redirect_url( 'http://feeds.example.com/podcast.xml?format=rss' )
			);
			$this->assertSame(
				'https://example.org/about/',
				Settings::sanitize_redirect_url( 'https://example.org/about/' )
			);
		} finally {
			delete_option( 'podcasting_category_id' );
			wp_cache_flush();
		}
	}

	public function test_sanitize_redirect_url_clears_when_empty_or_whitespace() {
		update_option( 'podcasting_redirect_url', 'https://feeds.transistor.fm/my-show' );

		$this->assertSame( '', Settings::sanitize_redirect_url( '' ) );
		$this->assertSame( '', Settings::sanitize_redirect_url( '   ' ) );

		delete_option( 'podcasting_redirect_url' );
	}

	/**
	 * @dataProvider provide_invalid_redirect_urls
	 *
	 * @param mixed $input Invalid redirect URL candidate.
	 */
	#[DataProvider( 'provide_invalid_redirect_urls' )]
	public function test_sanitize_redirect_url_rejects_invalid_urls( $input ) {
		$this->assertSame( '', Settings::sanitize_redirect_url( $input ) );
	}

	/**
	 * Data provider for test_sanitize_redirect_url_rejects_invalid_urls().
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function provide_invalid_redirect_urls(): array {
		return array(
			'missing scheme'        => array( 'not-a-url' ),
			'non-http scheme'       => array( 'ftp://feeds.example.com/podcast.xml' ),
			'javascript scheme'     => array( 'javascript:alert(1)' ),
			'embedded credentials'  => array( 'https://user:pass@feeds.example.com/feed.xml' ),
			'bare host without dot' => array( 'https://localhost/feed.xml' ),
			'oversized URL'         => array( 'https://feeds.example.com/' . str_repeat( 'a', Settings::REDIRECT_URL_MAX_LENGTH ) ),
		);
	}

	public function test_sanitize_redirect_url_preserves_existing_valid_url_on_invalid_input() {
		update_option( 'podcasting_redirect_url', 'https://feeds.transistor.fm/my-show' );

		$this->assertSame(
			'https://feeds.transistor.fm/my-show',
			Settings::sanitize_redirect_url( 'ftp://bad.example.com/feed.xml' )
		);
		$this->assertSame(
			'https://feeds.transistor.fm/my-show',
			Settings::sanitize_redirect_url( array( 'not-a-string' ) )
		);
	}

	/**
	 * @dataProvider provide_self_redirect_urls
	 *
	 * @param string      $candidate   Candidate redirect URL pointing back to this site's feed.
	 * @param string|null $pretty_feed Optional pretty-permalink feed URL returned by `category_feed_link`.
	 */
	#[DataProvider( 'provide_self_redirect_urls' )]
	public function test_sanitize_redirect_url_rejects_self_redirect_to_current_feed( string $candidate, ?string $pretty_feed ) {
		$cat_id = $this->seed_category_term( 9 );
		update_option( 'podcasting_category_id', $cat_id );
		if ( null !== $pretty_feed ) {
			add_filter(
				'category_feed_link',
				static function () use ( $pretty_feed ) {
					return $pretty_feed;
				}
			);
		}

		try {
			$this->assertSame( '', Settings::sanitize_redirect_url( $candidate ) );
		} finally {
			wp_cache_flush();
		}
	}

	/**
	 * Data provider for test_sanitize_redirect_url_rejects_self_redirect_to_current_feed().
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function provide_self_redirect_urls(): array {
		return array(
			'plain canonical feed'         => array( 'http://example.org/?feed=rss2&cat=9', null ),
			'plain alternate feed format'  => array( 'https://example.org/?cat=9&feed=atom', null ),
			'pretty feed rss2 suffix'      => array( 'https://example.org/category/podcast/feed/rss2/', 'https://example.org/category/podcast/feed/' ),
			'pretty archive rss2 segment'  => array( 'https://example.org/category/podcast/rss2/', 'https://example.org/category/podcast/feed/' ),
			'pretty feed www host alias'   => array( 'https://www.example.org/category/podcast/feed/', 'https://example.org/category/podcast/feed/' ),
			'pretty archive query feed'    => array( 'https://example.org/category/podcast/?feed=rss2', 'https://example.org/category/podcast/feed/' ),
			'pretty site plain query form' => array( 'https://example.org/?cat=9&feed=rss2', 'https://example.org/category/podcast/feed/' ),
			'feed path with cat query'     => array( 'https://example.org/feed/?cat=9', 'https://example.org/category/podcast/feed/' ),
			'category slug query feed'     => array( 'https://example.org/?category_name=podcast-cat-9&feed=rss2', 'https://example.org/category/podcast/feed/' ),
		);
	}

	/**
	 * @dataProvider provide_stored_redirect_urls
	 *
	 * @param string $stored   Raw option value persisted in `podcasting_redirect_url`.
	 * @param string $expected Value returned by `Settings::redirect_url()`.
	 */
	#[DataProvider( 'provide_stored_redirect_urls' )]
	public function test_redirect_url_sanitizes_stored_value_on_read( string $stored, string $expected ) {
		update_option( 'podcasting_redirect_url', $stored );

		$this->assertSame( $expected, Settings::redirect_url() );
	}

	/**
	 * Data provider for test_redirect_url_sanitizes_stored_value_on_read().
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function provide_stored_redirect_urls(): array {
		return array(
			'invalid stored scheme' => array( 'javascript:alert(1)', '' ),
			'valid stored URL'      => array( 'https://feeds.buzzsprout.com/12345.rss', 'https://feeds.buzzsprout.com/12345.rss' ),
		);
	}

	/**
	 * @dataProvider provide_urls_match_cases
	 *
	 * @param string $url_a    First URL.
	 * @param string $url_b    Second URL.
	 * @param bool   $expected Whether the normalized URLs should match.
	 */
	#[DataProvider( 'provide_urls_match_cases' )]
	public function test_urls_match( string $url_a, string $url_b, bool $expected ) {
		$this->assertSame( $expected, Settings::urls_match( $url_a, $url_b ) );
	}

	/**
	 * Data provider for test_urls_match().
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function provide_urls_match_cases(): array {
		return array(
			'normalized match'  => array(
				'http://www.example.org/feed/?redirect=false&b=2&a=1',
				'https://example.org:443/feed?a=1&b=2',
				true,
			),
			'different port'    => array(
				'https://example.org:8443/feed/',
				'https://example.org/feed/',
				false,
			),
			'missing host urls' => array(
				'/relative/feed/',
				'/relative/feed/',
				false,
			),
		);
	}

	public function test_legacy_archive_slug_resolves_feed_url_and_blocks_self_redirect() {
		$expected_term_id = 4242;
		$term             = new \WP_Term(
			(object) array(
				'term_id'          => $expected_term_id,
				'name'             => 'Legacy Podcast',
				'slug'             => 'legacy-podcast',
				'taxonomy'         => 'category',
				'term_taxonomy_id' => $expected_term_id,
			)
		);
		if ( ! taxonomy_exists( 'category' ) ) {
			register_taxonomy( 'category', 'post', array( 'hierarchical' => true ) );
		}
		wp_cache_set( $expected_term_id, $term, 'terms' );

		$terms_filter = static function ( $terms, $query ) use ( $term ) {
			if ( isset( $query->query_vars['slug'] ) && 'legacy-podcast' === $query->query_vars['slug'][0] ) {
				return array( $term );
			}
			return $terms;
		};
		$feed_filter  = static function () {
			return 'https://example.org/category/legacy-podcast/feed/';
		};
		add_filter( 'terms_pre_query', $terms_filter, 10, 2 );
		add_filter( 'category_feed_link', $feed_filter );

		update_option( 'podcasting_category_id', 0 );
		update_option( 'podcasting_archive', 'legacy-podcast' );

		try {
			$this->assertSame( $expected_term_id, Settings::resolve_category_id() );
			$this->assertSame( 'https://example.org/category/legacy-podcast/feed/', Settings::feed_url() );
			$this->assertSame( '', Settings::sanitize_redirect_url( 'https://example.org/category/legacy-podcast/feed/rss2/' ) );
			$this->assertSame( '', Settings::sanitize_redirect_url( 'https://example.org/?cat=4242&feed=rss2' ) );
			$this->assertSame(
				'https://feeds.transistor.fm/my-show',
				Settings::sanitize_redirect_url( 'https://feeds.transistor.fm/my-show' )
			);
		} finally {
			remove_filter( 'terms_pre_query', $terms_filter, 10 );
			remove_filter( 'category_feed_link', $feed_filter );
			delete_option( 'podcasting_category_id' );
			delete_option( 'podcasting_archive' );
			wp_cache_flush();
		}
	}

	public function test_site_hosts_filter_blocks_same_site_alias_redirects() {
		$cat_id = $this->seed_category_term( 9 );
		update_option( 'podcasting_category_id', $cat_id );

		$feed_filter  = static function () {
			return 'https://myshow.com/category/podcast/feed/';
		};
		$hosts_filter = static function ( $hosts ) {
			$hosts[] = 'www.MyShow.wordpress.com.';
			$hosts[] = 'https://alias.wpcomstaging.com/extra';
			$hosts[] = '';
			$hosts[] = 123;
			return $hosts;
		};
		add_filter( 'category_feed_link', $feed_filter );
		add_filter( 'jetpack_podcast_redirect_site_hosts', $hosts_filter );

		try {
			$hosts = Settings::site_hosts( 'https://myshow.com/category/podcast/feed/' );
			$this->assertContains( 'myshow.com', $hosts );
			$this->assertContains( 'myshow.wordpress.com', $hosts );
			$this->assertContains( 'alias.wpcomstaging.com', $hosts );

			$this->assertSame( '', Settings::sanitize_redirect_url( 'https://myshow.wordpress.com/category/podcast/feed/' ) );
			$this->assertSame( '', Settings::sanitize_redirect_url( 'https://www.myshow.wordpress.com/category/podcast/feed/rss2/' ) );
			$this->assertSame( '', Settings::sanitize_redirect_url( 'https://alias.wpcomstaging.com/?cat=9&feed=rss2' ) );
			$this->assertSame(
				'https://other-show.wordpress.com/category/podcast/feed/',
				Settings::sanitize_redirect_url( 'https://other-show.wordpress.com/category/podcast/feed/' )
			);
		} finally {
			remove_filter( 'category_feed_link', $feed_filter );
			remove_filter( 'jetpack_podcast_redirect_site_hosts', $hosts_filter );
			delete_option( 'podcasting_category_id' );
			wp_cache_flush();
		}
	}

	public function test_purge_feed_cache_purges_pretty_and_plain_feed_variants() {
		$cat_id = $this->seed_category_term( 9 );
		update_option( 'podcasting_category_id', $cat_id );

		$purged       = array();
		$purge_action = static function ( $urls ) use ( &$purged ) {
			$purged[] = $urls;
		};
		$feed_filter  = static function () {
			return 'https://example.org/category/podcast/feed/';
		};
		add_action( 'edge_cache_purge_uris', $purge_action );
		add_filter( 'category_feed_link', $feed_filter );

		try {
			$pretty_urls = Settings::purge_feed_cache();
			$this->assertContains( 'https://example.org/category/podcast/feed/', $pretty_urls );
			$this->assertContains( 'https://example.org/category/podcast/feed', $pretty_urls );
			$this->assertContains( 'https://example.org/category/podcast/feed/rss2/', $pretty_urls );
			$this->assertContains( 'https://example.org/category/podcast/feed/rss2', $pretty_urls );
			$this->assertCount( 1, $purged );
			$this->assertSame( $pretty_urls, $purged[0] );

			remove_filter( 'category_feed_link', $feed_filter );
			$plain_urls = Settings::purge_feed_cache();
			$this->assertContains( Settings::feed_url(), $plain_urls );
			$this->assertCount( 2, $purged );

			Settings::register();
			update_option( 'podcasting_redirect_url', 'https://feeds.transistor.fm/my-show' );
			update_option( 'podcasting_redirect_url', '' );
			delete_option( 'podcasting_redirect_url' );
			$this->assertGreaterThanOrEqual( 4, count( $purged ) );

			delete_option( 'podcasting_category_id' );
			$this->assertSame( array(), Settings::purge_feed_cache() );
		} finally {
			remove_action( 'add_option_podcasting_redirect_url', array( Settings::class, 'purge_feed_cache' ), 10 );
			remove_action( 'update_option_podcasting_redirect_url', array( Settings::class, 'purge_feed_cache' ), 10 );
			remove_action( 'delete_option_podcasting_redirect_url', array( Settings::class, 'purge_feed_cache' ), 10 );
			remove_action( 'edge_cache_purge_uris', $purge_action );
			remove_filter( 'category_feed_link', $feed_filter );
			delete_option( 'podcasting_category_id' );
			delete_option( 'podcasting_redirect_url' );
			wp_cache_flush();
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_purge_feed_cache_clears_batcache_urls_when_available() {
		$GLOBALS['jetpack_podcast_test_batcache_urls'] = array();
		require_once __DIR__ . '/mocks/functions-batcache.php';

		$cat_id = $this->seed_category_term( 9 );
		update_option( 'podcasting_category_id', $cat_id );
		add_filter(
			'category_feed_link',
			static function () {
				return 'https://example.org/category/podcast/feed/';
			}
		);

		$urls = Settings::purge_feed_cache();

		$this->assertSame( $urls, $GLOBALS['jetpack_podcast_test_batcache_urls'] );
	}

	public function test_feed_limit_clamps_stored_values_on_read() {
		update_option( 'podcasting_feed_limit', 999999 );
		$this->assertSame( Settings::FEED_LIMIT_MAX, Settings::feed_limit() );

		update_option( 'posts_per_rss', 12 );
		update_option( 'podcasting_feed_limit', -5 );
		$this->assertSame( 12, Settings::feed_limit() );

		delete_option( 'posts_per_rss' );
		$this->assertSame( Settings::FEED_LIMIT_DEFAULT, Settings::feed_limit() );

		delete_option( 'podcasting_feed_limit' );
	}

	public function test_feed_limit_seeds_from_the_site_feed_length_until_it_is_set() {
		Settings::register_settings();

		update_option( 'posts_per_rss', 12 );
		$this->assertSame( 12, Settings::feed_limit() );

		update_option( 'podcasting_feed_limit', 40 );
		$this->assertSame( 40, Settings::feed_limit() );

		delete_option( 'podcasting_feed_limit' );
		delete_option( 'posts_per_rss' );
	}

	/**
	 * A registered default other than the unset sentinel makes that one value
	 * unsavable: `update_option()` reads it back as the current value and returns
	 * before creating the row, so the save no-ops and the read reseeds from
	 * `posts_per_rss`.
	 */
	public function test_feed_limit_persists_a_value_matching_the_package_default() {
		Settings::register_settings();
		update_option( 'posts_per_rss', 12 );

		$this->assertTrue( update_option( 'podcasting_feed_limit', Settings::FEED_LIMIT_DEFAULT ) );
		$this->assertSame( Settings::FEED_LIMIT_DEFAULT, Settings::feed_limit() );

		delete_option( 'podcasting_feed_limit' );
		delete_option( 'posts_per_rss' );
	}

	public function test_feed_limit_max_filter_moves_the_ceiling_both_ways() {
		update_option( 'podcasting_feed_limit', 900 );
		add_filter(
			'jetpack_podcast_feed_limit_max',
			function () {
				return 1000;
			}
		);
		$this->assertSame( 900, Settings::feed_limit() );

		remove_all_filters( 'jetpack_podcast_feed_limit_max' );
		add_filter(
			'jetpack_podcast_feed_limit_max',
			function () {
				return 100;
			}
		);
		$this->assertSame( 100, Settings::feed_limit() );

		delete_option( 'podcasting_feed_limit' );
		$this->assertSame( 100, Settings::feed_limit() );

		remove_all_filters( 'jetpack_podcast_feed_limit_max' );
	}

	public function test_sanitize_show_urls_merges_partial_patch_into_stored_value() {
		update_option(
			'podcasting_show_urls',
			array(
				'apple'   => 'https://podcasts.apple.com/us/podcast/example/id1',
				'spotify' => 'https://open.spotify.com/show/abc',
			)
		);

		$result = Settings::sanitize_show_urls( array( 'pocketcasts' => 'https://pca.st/podcast/xyz' ) );

		$this->assertSame( 'https://podcasts.apple.com/us/podcast/example/id1', $result['apple'] );
		$this->assertSame( 'https://open.spotify.com/show/abc', $result['spotify'] );
		$this->assertSame( 'https://pca.st/podcast/xyz', $result['pocketcasts'] );
	}

	public function test_sanitize_show_urls_empty_string_removes_entry() {
		update_option(
			'podcasting_show_urls',
			array(
				'apple'   => 'https://podcasts.apple.com/us/podcast/example/id1',
				'spotify' => 'https://open.spotify.com/show/abc',
			)
		);

		$result = Settings::sanitize_show_urls( array( 'apple' => '' ) );

		$this->assertArrayNotHasKey( 'apple', $result );
		$this->assertSame( 'https://open.spotify.com/show/abc', $result['spotify'] );
	}

	public function test_sanitize_show_urls_drops_url_with_wrong_host() {
		$result = Settings::sanitize_show_urls( array( 'apple' => 'https://example.com/not-apple' ) );

		$this->assertArrayNotHasKey( 'apple', $result );
	}

	public function test_sanitize_show_urls_normalizes_host_case_and_www() {
		$result = Settings::sanitize_show_urls( array( 'pocketcasts' => 'https://www.PocketCasts.com/podcast/xyz' ) );

		$this->assertArrayHasKey( 'pocketcasts', $result );
	}

	public function test_sanitize_show_urls_rejects_http_scheme() {
		$result = Settings::sanitize_show_urls( array( 'apple' => 'http://podcasts.apple.com/us/podcast/example/id1' ) );

		$this->assertArrayNotHasKey( 'apple', $result );
	}

	public function test_sanitize_show_urls_drops_unknown_podcatcher_keys() {
		$result = Settings::sanitize_show_urls(
			array(
				'mystery_directory' => 'https://example.com/feed',
				'pocketcasts'       => 'https://pca.st/podcast/xyz',
			)
		);

		$this->assertArrayNotHasKey( 'mystery_directory', $result );
		$this->assertSame( 'https://pca.st/podcast/xyz', $result['pocketcasts'] );
	}

	public function test_sanitize_show_urls_rejects_oversized_url() {
		$long = 'https://podcasts.apple.com/us/podcast/' . str_repeat( 'a', Settings::SHOW_URL_MAX_LENGTH );

		$result = Settings::sanitize_show_urls( array( 'apple' => $long ) );

		$this->assertArrayNotHasKey( 'apple', $result );
	}

	public function test_sanitize_show_states_filters_to_allowed_set_and_merges() {
		update_option( 'podcasting_show_states', array( 'apple' => 'active' ) );

		$result = Settings::sanitize_show_states(
			array(
				'pocketcasts' => 'pending',
				'spotify'     => 'banana',
				'apple'       => '',
			)
		);

		$this->assertSame( 'pending', $result['pocketcasts'] );
		$this->assertArrayNotHasKey( 'spotify', $result );
		$this->assertArrayNotHasKey( 'apple', $result );
	}

	public function test_sanitize_show_states_refuses_active_to_pending_downgrade() {
		update_option( 'podcasting_show_states', array( 'apple' => 'active' ) );

		$result = Settings::sanitize_show_states( array( 'apple' => 'pending' ) );

		$this->assertSame( 'active', $result['apple'] );
	}

	public function test_raw_show_image_url_prefers_image_attachment_over_raw_option() {
		$attachment_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Show Cover',
			)
		);
		update_post_meta( $attachment_id, '_wp_attached_file', '2026/06/cover.jpg' );

		update_option( 'podcasting_image_id', $attachment_id );
		update_option( 'podcasting_image', 'https://example.com/raw-fallback.png' );

		$url = Settings::raw_show_image_url();

		$this->assertStringEndsWith( '2026/06/cover.jpg', $url );

		delete_option( 'podcasting_image_id' );
		delete_option( 'podcasting_image' );
	}

	/**
	 * The `wp_attachment_is_image` gate: an ID pointing at a non-image
	 * attachment (or nothing at all) must fall back to the raw option.
	 */
	public function test_raw_show_image_url_falls_back_to_raw_option_for_non_image_id() {
		$attachment_id = wp_insert_post(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'audio/mpeg',
				'post_title'     => 'Episode Audio',
			)
		);
		update_post_meta( $attachment_id, '_wp_attached_file', '2026/06/episode.mp3' );

		update_option( 'podcasting_image_id', $attachment_id );
		update_option( 'podcasting_image', 'https://example.com/cover.png' );

		$this->assertSame( 'https://example.com/cover.png', Settings::raw_show_image_url() );

		delete_option( 'podcasting_image_id' );
		delete_option( 'podcasting_image' );
	}

	public function test_raw_show_image_url_returns_empty_string_when_unconfigured() {
		delete_option( 'podcasting_image_id' );
		delete_option( 'podcasting_image' );

		$this->assertSame( '', Settings::raw_show_image_url() );
	}

	public function test_feed_url_uses_canonical_category_feed_api() {
		$cat_id = $this->seed_category_term( 7 );
		update_option( 'podcasting_category_id', $cat_id );

		$feed_url = Settings::feed_url();

		// Built from WordPress's own category-feed API, never the malformed
		// `?cat=Nfeed/` a naive `feed/` concatenation produces on plain/no-
		// trailing-slash permalinks.
		$this->assertNotEmpty( $feed_url );
		$this->assertStringNotContainsString( 'feed/', $feed_url );
		$this->assertNotFalse( filter_var( $feed_url, FILTER_VALIDATE_URL ) );

		// Entity-decoded so it's a usable copy-paste URL: the raw core value
		// HTML-escapes the separator to `&amp;` (for HTML attributes), which would
		// drop the `cat` filter and serve the whole-site feed if pasted as-is.
		$this->assertSame( html_entity_decode( get_term_feed_link( $cat_id, 'category' ), ENT_QUOTES ), $feed_url );
		$this->assertStringNotContainsString( '&amp;', $feed_url );

		delete_option( 'podcasting_category_id' );
		wp_cache_flush();
	}

	public function test_feed_url_is_empty_without_a_category() {
		delete_option( 'podcasting_category_id' );

		$this->assertSame( '', Settings::feed_url() );

		update_option( 'podcasting_category_id', 0 );
		$this->assertSame( '', Settings::feed_url() );

		delete_option( 'podcasting_category_id' );
	}

	public function test_get_all_includes_the_derived_feed_url() {
		$cat_id = $this->seed_category_term( 8 );
		update_option( 'podcasting_category_id', $cat_id );

		$all = Settings::get_all();

		$this->assertArrayHasKey( 'podcasting_feed_url', $all );
		$this->assertNotEmpty( $all['podcasting_feed_url'] );
		$this->assertSame( Settings::feed_url(), $all['podcasting_feed_url'] );

		delete_option( 'podcasting_category_id' );
		wp_cache_flush();
	}

	/**
	 * WorDBless doesn't register core taxonomies or hydrate inserted terms
	 * through get_term(), which get_term_feed_link() relies on. Register
	 * `category` and seed the `terms` object cache with a fully-formed WP_Term so
	 * get_term() resolves it — mirrors Customize_Feed_Test's approach.
	 *
	 * @param int $id Term ID to seed.
	 * @return int The same term ID, for convenience.
	 */
	private function seed_category_term( int $id ): int {
		if ( ! taxonomy_exists( 'category' ) ) {
			register_taxonomy( 'category', 'post', array( 'hierarchical' => true ) );
		}
		wp_cache_set(
			$id,
			new \WP_Term(
				(object) array(
					'term_id'          => $id,
					'name'             => 'Podcast Cat',
					'slug'             => 'podcast-cat-' . $id,
					'taxonomy'         => 'category',
					'term_taxonomy_id' => $id,
				)
			),
			'terms'
		);
		return $id;
	}
}
