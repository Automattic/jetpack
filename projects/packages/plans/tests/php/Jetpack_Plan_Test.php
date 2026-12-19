<?php
/**
 * This file was copied and adapted from the Jetpack plugin on Jan 2022
 */

namespace Automattic\Jetpack;

use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Current_Plan as Jetpack_Plan;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use ReflectionProperty;
use WP_Error;

/**
 * Contains the tests for the Jetpack_Plan class.
 */
class Jetpack_Plan_Test extends TestCase {

	/**
	 * Pro must retain paid capabilities while keeping its own plan classification.
	 *
	 * @dataProvider pro_plans
	 * @param string $slug Store product slug.
	 */
	#[DataProvider( 'pro_plans' )]
	public function test_pro_classification_and_capabilities( $slug ) {
		Jetpack_Plan::update_from_site_record( array( 'plan' => array( 'product_slug' => $slug ) ) );
		$plan = Jetpack_Plan::get();
		$this->assertSame( 'pro', $plan['class'] );
		$this->assertContains( 'field-file', $plan['supports'] );
		$this->assertContains( 'social-image-generator', $plan['supports'] );
	}

	/**
	 * All subscription terms, regardless of purchase availability.
	 *
	 * @return array
	 */
	public static function pro_plans() {
		return array( array( 'jetpack_pro_yearly' ), array( 'jetpack_pro_bi_yearly' ), array( 'jetpack_pro_monthly' ) );
	}

	/**
	 * Blog ID the connection state and the cached site record are keyed on.
	 */
	const TEST_BLOG_ID = 1234;

	/**
	 * Setting up the test.
	 */
	public function setUp(): void {
		parent::setUp();
		delete_option( 'jetpack_active_plan' );
		$this->reset_atomic_feature_cache();
	}

	/**
	 * Drop the per-request feature cache, which outlives the constants each test sets.
	 */
	private function reset_atomic_feature_cache() {
		$cache = new ReflectionProperty( Jetpack_Plan::class, 'atomic_site_specific_features' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$cache->setAccessible( true );
		}
		$cache->setValue( null, null );
		$GLOBALS['wpcom_test_site_purchases'] = array( (object) array( 'product_slug' => 'personal-bundle' ) );
	}

	/**
	 * Returning the environment to its initial state. This class does not roll the database back
	 * between tests, so connection state a test writes would otherwise reach the next one.
	 */
	public function tearDown(): void {
		Jetpack_Options::delete_option( array( 'id', 'blog_token' ) );
		delete_transient( Manager::SITE_DATA_TRANSIENT_PREFIX . self::TEST_BLOG_ID );
		delete_transient( self::plan_constant( 'FRESH_PLAN_TRANSIENT' ) );
		delete_transient( self::plan_constant( 'STALE_PLAN_REFRESH_TRANSIENT' ) );
		Constants::clear_constants();

		parent::tearDown();
	}

	/**
	 * Reset the Simple-site feature cache and recorded billing calls.
	 */
	private function reset_simple_features_cache() {
		$property = new \ReflectionProperty( Jetpack_Plan::class, 'simple_site_specific_features' );
		// Required to write a private static on PHP < 8.1 (a no-op from 8.1 on).
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, array() );
		$GLOBALS['jetpack_test_store_product_list_calls'] = array();
	}

	/**
	 * Test that active-only requests skip the upgradeable list.
	 */
	public function test_simple_site_features_can_skip_the_upgradeable_list() {
		Constants::set_constant( 'IS_WPCOM', true );

		$this->reset_simple_features_cache();
		$full = Jetpack_Plan::get_simple_site_specific_features();
		$this->assertSame( array( true ), $GLOBALS['jetpack_test_store_product_list_calls'], 'Precondition: the default asks for the upgradeable list.' );
		$this->assertArrayHasKey( 'available', $full );

		$this->reset_simple_features_cache();
		$active_only = Jetpack_Plan::get_simple_site_specific_features( false );

		$this->assertSame( array( false ), $GLOBALS['jetpack_test_store_product_list_calls'], 'The upgradeable list must not be requested.' );
		$this->assertArrayHasKey( 'active', $active_only );
		$this->assertArrayNotHasKey( 'available', $active_only );
	}

	/**
	 * Test that an active-only request reuses a cached full result.
	 */
	public function test_an_active_only_request_reuses_a_full_result() {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->reset_simple_features_cache();

		Jetpack_Plan::get_simple_site_specific_features();
		Jetpack_Plan::get_simple_site_specific_features( false );

		$this->assertSame( array( true ), $GLOBALS['jetpack_test_store_product_list_calls'], 'The second call should be served from the first.' );
	}

	/**
	 * Test that a full request does not reuse a cached active-only result.
	 */
	public function test_a_full_request_is_not_answered_by_an_active_only_result() {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->reset_simple_features_cache();

		Jetpack_Plan::get_simple_site_specific_features( false );
		$full = Jetpack_Plan::get_simple_site_specific_features();

		$this->assertSame( array( false, true ), $GLOBALS['jetpack_test_store_product_list_calls'] );
		$this->assertArrayHasKey( 'available', $full );
	}

	/**
	 * A refresh reads WordPress.com directly, so the shared site record cache can still hold an
	 * older record. A cached read stores the plan again, so leaving that copy in place would
	 * revert the plan this fetch just stored — the case a plan purchase hits.
	 */
	public function test_a_refresh_drops_the_cached_site_record() {
		$this->connect( true );

		$transient_key = Manager::SITE_DATA_TRANSIENT_PREFIX . self::TEST_BLOG_ID;
		set_transient( $transient_key, array( 'body' => wp_json_encode( array( 'plan' => self::get_free_plan() ), JSON_UNESCAPED_SLASHES ) ) );

		$serve_personal_plan = function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( array( 'plan' => self::get_personal_plan() ), JSON_UNESCAPED_SLASHES ),
			);
		};

		add_filter( 'pre_http_request', $serve_personal_plan );
		$updated = Jetpack_Plan::refresh_from_wpcom();
		remove_filter( 'pre_http_request', $serve_personal_plan );

		$this->assertTrue( $updated );
		$this->assertFalse( get_transient( $transient_key ), 'A stale record would overwrite the plan this refresh stored.' );
	}

	/**
	 * A site with no WordPress.com feature registry has nothing more current than its cached
	 * plan, and the caller has to be told so rather than handed an empty feature list.
	 */
	public function test_wpcom_site_specific_features_are_absent_without_a_registry() {
		$this->assertNull( Jetpack_Plan::get_wpcom_site_specific_features() );
	}

	/**
	 * An Atomic site carries the registry, so its features are read from the purchases it holds
	 * rather than from a plan that may predate the last purchase.
	 */
	public function test_wpcom_site_specific_features_come_from_the_registry_on_atomic() {
		Constants::set_constant( 'IS_ATOMIC', true );

		$this->assertSame(
			array(
				'active'    => array( 'stats-paid', 'support' ),
				'available' => array(),
			),
			Jetpack_Plan::get_wpcom_site_specific_features()
		);
	}

	/**
	 * Atomic persistent data that has not synced yet reads exactly like a site that bought
	 * nothing, and answering would gate a paid site. Only WordPress.com can tell the two apart.
	 */
	public function test_wpcom_site_specific_features_are_absent_when_the_registry_has_no_purchases() {
		Constants::set_constant( 'IS_ATOMIC', true );
		$GLOBALS['wpcom_test_site_purchases'] = array();

		$this->assertNull( Jetpack_Plan::get_wpcom_site_specific_features() );
	}

	/**
	 * The Jetpack plugin hooks this straight onto `jetpack_heartbeat`, and WordPress hands an
	 * action callback an empty string when the hook fires with no arguments. Taking that as the
	 * request arguments fatals the daily refresh on every site.
	 */
	public function test_a_refresh_survives_being_fired_as_an_action() {
		$this->connect( true );

		$serve_personal_plan = function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( array( 'plan' => self::get_personal_plan() ), JSON_UNESCAPED_SLASHES ),
			);
		};

		add_filter( 'pre_http_request', $serve_personal_plan );
		add_action( 'jetpack_heartbeat', array( Jetpack_Plan::class, 'refresh_from_wpcom' ) );
		do_action( 'jetpack_heartbeat' );
		remove_action( 'jetpack_heartbeat', array( Jetpack_Plan::class, 'refresh_from_wpcom' ) );
		remove_filter( 'pre_http_request', $serve_personal_plan );

		$this->assertSame( 'jetpack_personal', Jetpack_Plan::get()['product_slug'] );
	}

	/**
	 * A stale plan is fetched at most once a day, and a fetch that finds it unchanged still makes it fresh.
	 *
	 * @dataProvider stale_plan_refreshes
	 * @param bool $succeeds Whether WordPress.com answers with the plan already cached.
	 */
	#[DataProvider( 'stale_plan_refreshes' )]
	public function test_a_stale_plan_is_refreshed_once_a_day( $succeeds ) {
		update_option( 'jetpack_active_plan', self::get_personal_plan() );
		$this->connect( true );

		$requests = 0;
		$respond  = function () use ( $succeeds, &$requests ) {
			++$requests;
			return $succeeds
				? array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( array( 'plan' => self::get_personal_plan() ), JSON_UNESCAPED_SLASHES ),
				)
				: new WP_Error( 'http_request_failed' );
		};

		add_filter( 'pre_http_request', $respond );
		$fresh = array( Jetpack_Plan::refresh_if_stale(), Jetpack_Plan::refresh_if_stale() );
		remove_filter( 'pre_http_request', $respond );

		$this->assertSame( array( $succeeds, $succeeds ), $fresh );
		$this->assertSame( 1, $requests );
	}

	/**
	 * Whether the refresh succeeds.
	 *
	 * @return array
	 */
	public static function stale_plan_refreshes() {
		return array(
			'unchanged plan' => array( true ),
			'failed request' => array( false ),
		);
	}

	/**
	 * Every read of the cached site record stores its plan, and must not push the freshness forward each time.
	 */
	public function test_a_plan_already_fresh_keeps_its_expiry() {
		$fresh = self::plan_constant( 'FRESH_PLAN_TRANSIENT' );
		set_transient( $fresh, 1, MINUTE_IN_SECONDS );
		$expiry = get_option( '_transient_timeout_' . $fresh );

		Jetpack_Plan::update_from_site_record( array( 'plan' => self::get_personal_plan() ) );

		$this->assertSame( $expiry, get_option( '_transient_timeout_' . $fresh ) );
	}

	/**
	 * A disconnected site keeps its blog ID, and must not start the throttle that would skip the first call after reconnecting.
	 */
	public function test_a_disconnected_site_does_not_start_the_refresh_throttle() {
		update_option( 'jetpack_active_plan', self::get_personal_plan() );
		$this->connect( false );

		$requests = 0;
		$respond  = function () use ( &$requests ) {
			++$requests;
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode( array( 'plan' => self::get_personal_plan() ), JSON_UNESCAPED_SLASHES ),
			);
		};

		add_filter( 'pre_http_request', $respond );
		$disconnected = Jetpack_Plan::refresh_if_stale();
		$this->connect( true );
		$reconnected = Jetpack_Plan::refresh_if_stale();
		remove_filter( 'pre_http_request', $respond );

		$this->assertSame( array( false, true ), array( $disconnected, $reconnected ) );
		$this->assertSame( 1, $requests );
	}

	/**
	 * Store the blog ID a disconnected site keeps, and the blog token only when connected.
	 *
	 * @param bool $connected Whether the site holds a blog token.
	 */
	private function connect( $connected ) {
		Jetpack_Options::update_option( 'id', self::TEST_BLOG_ID );
		if ( $connected ) {
			Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		} else {
			Jetpack_Options::delete_option( 'blog_token' );
		}
		( new Manager() )->reset_connection_status();

		// Signing needs an absolute URL, so the API base has to resolve.
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		Constants::set_constant( 'JETPACK__API_VERSION', 1 );
	}

	/**
	 * Read a private constant of the class under test.
	 *
	 * @param string $name Constant name.
	 * @return mixed
	 */
	private static function plan_constant( $name ) {
		return ( new ReflectionClassConstant( Jetpack_Plan::class, $name ) )->getValue();
	}

	public function test_update_from_sites_response_failure_to_update() {
		update_option( 'jetpack_active_plan', $this->get_free_plan(), true );

		$option = get_option( 'jetpack_active_plan' );
		$this->assertSame( 'jetpack_free', $option['product_slug'] );

		// Set up an issue where the value in cache does not match the DB, so the DB update fails.
		Jetpack_Options::update_raw_option( 'jetpack_active_plan', $this->get_personal_plan(), true );

		$this->assertTrue( Jetpack_Plan::update_from_sites_response( $this->get_response_personal_plan() ) );
	}

	/**
	 * A record that matches what is already stored must not touch the options. `update_option()`
	 * reports false for an unchanged value, which previously read as a failure and triggered a
	 * delete plus a rewrite of an autoloaded option on every fetch.
	 */
	public function test_an_unchanged_record_does_not_rewrite_the_options() {
		$record = array(
			'plan'     => array( 'product_slug' => 'jetpack_personal' ),
			'products' => array( array( 'product_slug' => 'jetpack_backup_t1_yearly' ) ),
		);

		Jetpack_Plan::update_from_site_record( $record );

		$deleted = array();
		add_action(
			'delete_option',
			function ( $option ) use ( &$deleted ) {
				$deleted[] = $option;
			}
		);

		Jetpack_Plan::update_from_site_record( $record );

		$this->assertSame( array(), $deleted );
	}

	/**
	 * @dataProvider get_update_from_sites_response_data
	 */
	#[DataProvider( 'get_update_from_sites_response_data' )]
	public function test_update_from_sites_response( $response, $expected_plan_slug_after, $expected_return, $initial_option = null ) {

		if ( $initial_option !== null ) {
			update_option( 'jetpack_active_plan', $initial_option, true );
		}

		$this->assertSame( $expected_return, Jetpack_Plan::update_from_sites_response( $response ) );

		$plan = Jetpack_Plan::get();
		$this->assertSame( $expected_plan_slug_after, $plan['product_slug'] );
	}

	public static function get_update_from_sites_response_data() {
		return array(
			'is_errored_response'                    => array(
				static::get_errored_sites_response(),
				'jetpack_free',
				false,
			),
			'response_is_empty'                      => array(
				static::get_mocked_response( 200, '' ),
				'jetpack_free',
				false,
			),
			'response_does_not_have_body'            => array(
				array( 'code' => 400 ),
				'jetpack_free',
				false,
			),
			'response_does_not_have_plan'            => array(
				array(
					'code' => 200,
					array(),
				),
				'jetpack_free',
				false,
			),
			'initially_empty_option_to_free'         => array(
				static::get_response_free_plan(),
				'jetpack_free',
				true,
			),
			'initially_empty_to_personal'            => array(
				static::get_response_personal_plan(),
				'jetpack_personal',
				true,
			),
			'initially_free_to_personal'             => array(
				static::get_response_personal_plan(),
				'jetpack_personal',
				true,
				static::get_free_plan(),
			),
			'initially_personal_to_free'             => array(
				static::get_response_free_plan(),
				'jetpack_free',
				true,
				static::get_personal_plan(),
			),
			'initially_free_no_change'               => array(
				static::get_response_free_plan(),
				'jetpack_free',
				false,
				static::get_free_plan(),
			),
			'initially_personal_to_changed_personal' => array(
				static::get_response_changed_personal_plan(),
				'jetpack_personal',
				true,
				static::get_response_personal_plan(),
			),
		);
	}

	private static function get_response_free_plan() {
		return static::get_successful_plan_response( static::get_free_plan() );
	}

	private static function get_response_personal_plan() {
		return static::get_successful_plan_response( static::get_personal_plan() );
	}

	private static function get_response_changed_personal_plan() {
		return static::get_successful_plan_response( static::get_changed_personal_plan() );
	}

	private static function get_successful_plan_response( $plan_response ) {
		$body = wp_json_encode(
			array(
				'plan' => $plan_response,
			),
			JSON_UNESCAPED_SLASHES
		);
		return static::get_mocked_response( 200, $body );
	}

	private static function get_errored_sites_response() {
		return static::get_mocked_response( 400, new WP_Error() );
	}

	private static function get_mocked_response( $code, $body ) {
		return array(
			'code' => $code,
			'body' => $body,
		);
	}

	private static function get_free_plan() {
		return array(
			'product_id'         => 2002,
			'product_slug'       => 'jetpack_free',
			'product_name_short' => 'Free',
			'expired'            => false,
			'user_is_owner'      => false,
			'is_free'            => true,
			'features'           => array(
				'active'    => array(
					'akismet',
					'support',
				),
				'available' => array(
					'akismet'                       => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'vaultpress-backups'            => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'vaultpress-backup-archive'     => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'vaultpress-storage-space'      => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'vaultpress-automated-restores' => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'simple-payments'               => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'support'                       => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_personal',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
						'jetpack_personal_monthly',
					),
					'premium-themes'                => array(
						'jetpack_business',
						'jetpack_business_monthly',
					),
					'vaultpress-security-scanning'  => array(
						'jetpack_business',
						'jetpack_business_monthly',
					),
					'polldaddy'                     => array(
						'jetpack_business',
						'jetpack_business_monthly',
					),
				),
			),
		);
	}

	private static function get_changed_personal_plan() {
		$changed_personal_plan = static::get_personal_plan();

		$changed_personal_plan['features']['available']['test_feature'] = array( 'jetpack_free' );
		return $changed_personal_plan;
	}

	private static function get_personal_plan() {
		return array(
			'product_id'         => 2005,
			'product_slug'       => 'jetpack_personal',
			'product_name_short' => 'Personal',
			'expired'            => false,
			'user_is_owner'      => false,
			'is_free'            => false,
			'features'           => array(
				'active'    => array(
					'support',
				),
				'available' => array(
					'akismet'                       => array(
						'jetpack_free',
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'support'                       => array(
						'jetpack_free',
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
						'jetpack_personal_monthly',
					),
					'vaultpress-backups'            => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'vaultpress-backup-archive'     => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'vaultpress-storage-space'      => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'vaultpress-automated-restores' => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'simple-payments'               => array(
						'jetpack_premium',
						'jetpack_business',
						'jetpack_premium_monthly',
						'jetpack_business_monthly',
					),
					'premium-themes'                => array(
						'jetpack_business',
						'jetpack_business_monthly',
					),
					'vaultpress-security-scanning'  => array(
						'jetpack_business',
						'jetpack_business_monthly',
					),
					'polldaddy'                     => array(
						'jetpack_business',
						'jetpack_business_monthly',
					),
				),
			),
		);
	}

	/**
	 * @dataProvider get_ai_plan_slugs
	 */
	#[DataProvider( 'get_ai_plan_slugs' )]
	public function test_ai_standalone_plan_is_not_classified_as_free( $slug ) {
		Jetpack_Plan::update_from_site_record( array( 'plan' => array( 'product_slug' => $slug ) ) );

		$plan = Jetpack_Plan::get();

		$this->assertSame( $slug, $plan['product_slug'] );
		$this->assertSame( 'ai', $plan['class'], "Standalone AI plan '$slug' must be classified as 'ai', not 'free'." );
	}

	public static function get_ai_plan_slugs() {
		return array(
			'yearly'    => array( 'jetpack_ai_yearly' ),
			'monthly'   => array( 'jetpack_ai_monthly' ),
			'bi-yearly' => array( 'jetpack_ai_bi_yearly' ),
		);
	}

	public function test_ai_plan_supports_ai_assistant_via_active_features() {
		Jetpack_Plan::update_from_site_record(
			array(
				'plan' => array(
					'product_slug' => 'jetpack_ai_yearly',
					'features'     => array(
						'active' => array( 'ai-assistant' ),
					),
				),
			)
		);

		$this->assertTrue( Jetpack_Plan::supports( 'ai-assistant' ) );
	}

	public function test_non_ai_plan_does_not_inherit_ai_assistant_from_plan_data() {
		Jetpack_Plan::update_from_site_record(
			array(
				'plan' => array(
					'product_slug' => 'jetpack_personal',
					'features'     => array(
						'active' => array( 'support' ),
					),
				),
			)
		);

		$this->assertFalse( Jetpack_Plan::supports( 'ai-assistant' ) );
	}
}
