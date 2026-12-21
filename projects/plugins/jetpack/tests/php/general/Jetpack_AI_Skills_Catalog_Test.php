<?php
/**
 * Tests for the AI Hub's skill catalog fetcher.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache as Status_Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . '_inc/lib/class-jetpack-ai-skills-catalog.php';

/**
 * Class Jetpack_AI_Skills_Catalog_Test
 *
 * @covers \Jetpack_AI_Skills_Catalog
 */
#[CoversClass( Jetpack_AI_Skills_Catalog::class )]
class Jetpack_AI_Skills_Catalog_Test extends \WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * URLs requested through the stub.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * Responses by route, as decoded JSON, a raw body string, an HTTP status code, or a WP_Error to fail.
	 *
	 * @var array
	 */
	private $responses = array();

	/**
	 * Stub the catalog's HTTP API.
	 */
	public function set_up() {
		parent::set_up();
		$this->requests  = array();
		$this->responses = array(
			''                => array(
				'categories' => array(
					array(
						'slug' => 'general',
						'name' => 'General',
					),
					array(
						'slug' => 'marketing',
						'name' => 'Marketing',
					),
					array(
						'slug' => 'seo-ai-search',
						'name' => 'SEO &amp; AI search',
					),
					array(
						'slug' => 'setup-launch',
						'name' => 'Setup &amp; launch',
					),
				),
				'skills'     => array(
					array(
						'slug'              => 'site-seo-audit',
						'title'             => 'Site SEO and AI search&nbsp;audit',
						'description'       => 'Use when someone asks about SEO. Audits the site&#8217;s titles.',
						'human_description' => 'Find out why your site isn&#8217;t ranking.',
						'summary'           => 'Use when someone asks about SEO.',
						'prerequisites'     => 'Editor role.',
						'try_prompt'        => 'Run the audit on example.com',
						'categories'        => array( 'seo-ai-search', 'general' ),
						'applies_to'        => array( 'jetpack', 'wpcom' ),
					),
					array(
						'slug'       => 'set-up-a-newsletter',
						'title'      => 'Set up a newsletter',
						'categories' => array( 'setup-launch' ),
					),
					array(
						'slug'  => '',
						'title' => 'No slug',
					),
				),
			),
			'/site-seo-audit' => array(
				'slug'         => 'site-seo-audit',
				'instructions' => "## Task\n\n1. Read & fix <title>.\n",
			),
		);
		add_filter( 'pre_http_request', array( $this, 'stub_http' ), 10, 3 );
	}

	/**
	 * Remove the stub and the cache.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'stub_http' ), 10 );
		remove_filter( 'jetpack_offline_mode', '__return_true' );
		Status_Cache::clear();
		Constants::clear_constants();
		delete_site_transient( Jetpack_AI_Skills_Catalog::INDEX_TRANSIENT );
		delete_site_transient( Jetpack_AI_Skills_Catalog::LAST_GOOD_TRANSIENT );
		delete_site_transient( Jetpack_AI_Skills_Catalog::BODY_TRANSIENT_PREFIX . 'site-seo-audit' );
		parent::tear_down();
	}

	/**
	 * Answer catalog requests from $this->responses.
	 *
	 * @param false|array $pre  Short-circuit value.
	 * @param array       $args Request args.
	 * @param string      $url  Request URL.
	 * @return array|WP_Error
	 */
	public function stub_http( $pre, $args, $url ) {
		$this->requests[] = $url;
		$route            = substr( (string) wp_parse_url( $url, PHP_URL_PATH ), strlen( '/wpcom/v2/agent-skills' ) );
		$response         = $this->responses[ $route ] ?? new WP_Error( 'http_request_failed', 'Not stubbed' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return array(
			'headers'  => array(),
			'body'     => is_array( $response ) ? wp_json_encode( $response, JSON_UNESCAPED_SLASHES ) : (string) $response,
			'response' => array(
				'code'    => is_int( $response ) ? $response : 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * The index decodes text and keeps the catalog's categories.
	 */
	public function test_index_is_normalized() {
		$index = Jetpack_AI_Skills_Catalog::get_index();

		$this->assertSame( array( 'site-seo-audit', 'set-up-a-newsletter' ), wp_list_pluck( $index['skills'], 'slug' ) );
		$this->assertSame(
			array(
				'slug'             => 'site-seo-audit',
				'title'            => "Site SEO and AI search\u{00A0}audit",
				'description'      => 'Use when someone asks about SEO. Audits the site’s titles.',
				'humanDescription' => 'Find out why your site isn’t ranking.',
				'summary'          => 'Use when someone asks about SEO.',
				'prerequisites'    => 'Editor role.',
				'tryPrompt'        => 'Run the audit on example.com',
				'categories'       => array( 'seo-ai-search', 'general' ),
			),
			$index['skills'][0]
		);
		$names = wp_list_pluck( $index['categories'], 'name', 'slug' );
		$this->assertSame( array( 'general', 'marketing', 'seo-ai-search', 'setup-launch' ), array_keys( $names ) );
		$this->assertSame( 'SEO & AI search', $names['seo-ai-search'] );
		$this->assertSame( 'Setup & launch', $names['setup-launch'] );
	}

	/**
	 * Each host asks the catalog for its own skills: WordPress.com sites for `wpcom` ones, the rest for `jetpack` ones.
	 *
	 * @dataProvider provide_hosts
	 *
	 * @param bool   $is_wpcom Whether the site is on WordPress.com.
	 * @param string $host     The host it should ask for.
	 */
	#[DataProvider( 'provide_hosts' )]
	public function test_index_asks_for_the_hosts_skills( $is_wpcom, $host ) {
		if ( $is_wpcom ) {
			Constants::set_constant( 'IS_WPCOM', true );
		}

		Jetpack_AI_Skills_Catalog::get_index();

		$this->assertStringContainsString( 'applies_to=' . $host, $this->requests[0] );
	}

	/**
	 * Hosts and what each asks for.
	 *
	 * @return array[]
	 */
	public static function provide_hosts() {
		return array(
			'self-hosted'   => array( false, 'jetpack' ),
			'WordPress.com' => array( true, 'wpcom' ),
		);
	}

	/**
	 * A failed fetch is cached briefly with its reason, so a down catalog isn't hit on every page load.
	 *
	 * @dataProvider provide_failed_indexes
	 *
	 * @param array|string|int|WP_Error $answer What the catalog answers.
	 * @param string                    $reason The failure the index reports.
	 */
	#[DataProvider( 'provide_failed_indexes' )]
	public function test_failure_is_cached_briefly( $answer, $reason ) {
		$this->responses[''] = $answer;
		$expected            = array(
			'categories' => array(),
			'skills'     => array(),
			'failure'    => $reason,
		);

		$this->assertSame( $expected, Jetpack_AI_Skills_Catalog::get_index() );
		$this->assertSame( $expected, Jetpack_AI_Skills_Catalog::get_index(), 'The cached failure keeps its reason.' );

		$this->assertCount( 1, $this->requests );
		$expires = (int) get_site_option( '_site_transient_timeout_' . Jetpack_AI_Skills_Catalog::INDEX_TRANSIENT );
		$this->assertGreaterThan( time(), $expires );
		$this->assertLessThanOrEqual( time() + Jetpack_AI_Skills_Catalog::FAILURE_CACHE_TTL, $expires );
	}

	/**
	 * Catalog answers that count as a failed fetch.
	 *
	 * @return array[]
	 */
	public static function provide_failed_indexes() {
		return array(
			'the catalog is down'    => array( new WP_Error( 'http_request_failed', 'Down' ), 'request_failed' ),
			'an error status'        => array( 503, 'http_503' ),
			'not JSON'               => array( '<html>', 'bad_response' ),
			'no skills for the host' => array( array( 'skills' => array() ), 'no_skills' ),
			'no usable skills'       => array( array( 'skills' => array( array( 'title' => 'No slug' ) ) ), 'invalid_skills' ),
		);
	}

	/**
	 * A failed refresh serves the last list that loaded, and waits as long as any failure before retrying.
	 */
	public function test_failed_refresh_keeps_the_last_index() {
		$index = Jetpack_AI_Skills_Catalog::get_index();
		delete_site_transient( Jetpack_AI_Skills_Catalog::INDEX_TRANSIENT );
		$this->responses[''] = new WP_Error( 'http_request_failed', 'Down' );
		$this->requests      = array();

		$this->assertSame( $index, Jetpack_AI_Skills_Catalog::get_index(), 'Serves the last list.' );
		$this->assertSame( $index, Jetpack_AI_Skills_Catalog::get_index(), 'Serves it again from the failure cache.' );

		$this->assertCount( 1, $this->requests );
		$expires = (int) get_site_option( '_site_transient_timeout_' . Jetpack_AI_Skills_Catalog::INDEX_TRANSIENT );
		$this->assertGreaterThan( time(), $expires );
		$this->assertLessThanOrEqual( time() + Jetpack_AI_Skills_Catalog::FAILURE_CACHE_TTL, $expires );
	}

	/**
	 * In Offline Mode the index is whatever loaded last, and nothing is fetched or cached.
	 *
	 * @dataProvider provide_offline_copies
	 *
	 * @param bool $loaded_before Whether a list loaded before the site went offline.
	 */
	#[DataProvider( 'provide_offline_copies' )]
	public function test_offline_mode_never_fetches_the_index( $loaded_before ) {
		$expected = $loaded_before ? Jetpack_AI_Skills_Catalog::get_index() : array(
			'categories' => array(),
			'skills'     => array(),
		);
		delete_site_transient( Jetpack_AI_Skills_Catalog::INDEX_TRANSIENT );
		$this->go_offline();

		$this->assertSame( $expected, Jetpack_AI_Skills_Catalog::get_index() );
		$this->assertSame( $expected, Jetpack_AI_Skills_Catalog::get_cached_index(), 'The page gets it too.' );
		$this->assertSame( array(), $this->requests );
		$this->assertFalse( get_site_transient( Jetpack_AI_Skills_Catalog::INDEX_TRANSIENT ) );
	}

	/**
	 * Whether a list loaded before the site went offline.
	 *
	 * @return array[]
	 */
	public static function provide_offline_copies() {
		return array(
			'with a list that loaded before' => array( true ),
			'with none'                      => array( false ),
		);
	}

	/**
	 * In Offline Mode a skill's body is not fetched, even for a skill in the index.
	 */
	public function test_offline_mode_never_fetches_a_body() {
		Jetpack_AI_Skills_Catalog::get_index();
		$this->go_offline();

		$result = Jetpack_AI_Skills_Catalog::get_body( 'site-seo-audit' );

		$this->assertWPError( $result );
		$this->assertSame( 'jetpack_ai_skill_unavailable', $result->get_error_code() );
		$this->assertSame( array(), $this->requests );
		$this->assertFalse( get_site_transient( Jetpack_AI_Skills_Catalog::BODY_TRANSIENT_PREFIX . 'site-seo-audit' ) );
	}

	/**
	 * Put the site in Offline Mode and forget the requests made so far.
	 */
	private function go_offline() {
		add_filter( 'jetpack_offline_mode', '__return_true' );
		Status_Cache::clear();
		$this->requests = array();
	}

	/**
	 * The cached index is read without asking the catalog, which the page load relies on.
	 */
	public function test_cached_index_never_fetches() {
		$this->assertNull( Jetpack_AI_Skills_Catalog::get_cached_index() );
		$this->assertSame( array(), $this->requests );

		$index = Jetpack_AI_Skills_Catalog::get_index();

		$this->assertSame( $index, Jetpack_AI_Skills_Catalog::get_cached_index() );
	}

	/**
	 * A body is only fetched for a skill in the index.
	 */
	public function test_body_refuses_unknown_slug_without_fetching() {
		Jetpack_AI_Skills_Catalog::get_index();
		$this->requests = array();

		$result = Jetpack_AI_Skills_Catalog::get_body( 'not-a-skill' );

		$this->assertWPError( $result );
		$this->assertSame( 404, $result->get_error_data()['status'] );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * The body is the skill's markdown instructions, as the catalog sends them.
	 */
	public function test_body_is_the_instructions() {
		Jetpack_AI_Skills_Catalog::get_index();

		$this->assertSame( "## Task\n\n1. Read & fix <title>.", Jetpack_AI_Skills_Catalog::get_body( 'site-seo-audit' ) );
	}

	/**
	 * A failed instructions fetch is an unavailable error, cached briefly.
	 */
	public function test_failed_body_is_unavailable() {
		Jetpack_AI_Skills_Catalog::get_index();
		$this->responses['/site-seo-audit'] = new WP_Error( 'http_request_failed', 'Down' );

		$result = Jetpack_AI_Skills_Catalog::get_body( 'site-seo-audit' );

		$this->assertWPError( $result );
		$this->assertSame( 'jetpack_ai_skill_unavailable', $result->get_error_code() );
		$key = Jetpack_AI_Skills_Catalog::BODY_TRANSIENT_PREFIX . 'site-seo-audit';
		$this->assertSame( Jetpack_AI_Skills_Catalog::UNAVAILABLE, get_site_transient( $key ) );
		$expires = (int) get_site_option( '_site_transient_timeout_' . $key );
		$this->assertGreaterThan( time(), $expires );
		$this->assertLessThanOrEqual( time() + Jetpack_AI_Skills_Catalog::FAILURE_CACHE_TTL, $expires );
	}
}
