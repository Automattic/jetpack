<?php
/**
 * Tests for the Protect abilities.
 *
 * @package automattic/jetpack-protect
 */

namespace Automattic\Jetpack\Protect;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Protect\Abilities\Protect_Abilities;
use Automattic\Jetpack\Protect\Sections\Scan;
use Automattic\Jetpack\Protect_Models\Extension_Model;
use Automattic\Jetpack\Protect_Models\Status_Model;
use Automattic\Jetpack\Protect_Models\Threat_Model;
use Automattic\Jetpack\Protect_Status\Plan;
use Automattic\Jetpack\Protect_Status\Protect_Status;
use Automattic\Jetpack\Protect_Status\Scan_Status;
use Automattic\Jetpack\Protect_Status\Status;
use Automattic\Jetpack\Status\Cache as Status_Cache;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Protect\Abilities\Protect_Abilities
 */
#[CoversClass( Protect_Abilities::class )]
class Protect_Abilities_Test extends BaseTestCase {
	use Plugin_Cache;

	/**
	 * Requests sent to WordPress.com, as method, URL and body.
	 *
	 * @var array[]
	 */
	private $requests = array();

	/**
	 * Register the abilities, with no plugins installed and no Scan plan.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'Abilities API not available.' );
		}
		self::seed_plugin_cache();

		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		$wp_current_filter[] = 'wp_abilities_api_categories_init';
		Protect_Abilities::register_category();
		array_pop( $wp_current_filter );
		Protect_Abilities::register_abilities();
		array_pop( $wp_current_filter );
	}

	/**
	 * Unregister the abilities and drop what each test stored.
	 */
	public function tear_down() {
		foreach ( array_keys( Protect_Abilities::get_abilities() ) as $slug ) {
			if ( wp_has_ability( $slug ) ) {
				wp_unregister_ability( $slug );
			}
		}
		if ( wp_has_ability_category( 'jetpack-protect' ) ) {
			wp_unregister_ability_category( 'jetpack-protect' );
		}
		self::clear_plugin_cache();
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'jetpack_wp_abilities_enabled' );
		remove_all_filters( 'jetpack_protect_threat_ignoring_enabled' );
		remove_all_actions( 'wp_abilities_api_categories_init' );
		remove_all_actions( 'wp_abilities_api_init' );
		wp_set_current_user( 0 );
		delete_transient( Scan::REQUEST_LOCK );
		delete_transient( Scan::HISTORY_CACHE );
		delete_option( Dashboard_Threats::RESOLVED_OPTION );
		delete_option( Protect_Status::CHECKS_OPTION_NAME );
		delete_option( Protect_Status::OPTION_NAME );
		delete_option( Protect_Status::OPTION_TIMESTAMP_NAME );
		delete_option( Scan_Status::OPTION_NAME );
		delete_option( Scan_Status::OPTION_TIMESTAMP_NAME );
		delete_option( Current_Plan::SITE_PRODUCTS_OPTION );
		delete_option( 'active_plugins' );
		Plan::has_required_plan( true );
		Jetpack_Options::delete_option( array( 'id', 'blog_token', 'user_tokens' ) );
		Status::$status = null;
		Constants::clear_constants();
		Status_Cache::clear();
		parent::tear_down();
	}

	/**
	 * Log in a new user with a role.
	 *
	 * @param string $role The role.
	 * @return int The user's ID.
	 */
	private static function login( $role = 'administrator' ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'protect_' . $role . wp_generate_password( 6, false ),
				'user_pass'  => 'pass',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * Give the site a Jetpack Scan plan.
	 */
	private static function give_scan_plan() {
		update_option( Current_Plan::SITE_PRODUCTS_OPTION, array( array( 'product_slug' => 'jetpack_scan' ) ) );
		Plan::has_required_plan( true );
	}

	/**
	 * Connect the site, and the current user unless told not to, to WordPress.com.
	 *
	 * @param bool $user Whether to connect the current user too.
	 */
	private static function connect( $user = true ) {
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		Jetpack_Options::update_option( 'id', 123 );
		Jetpack_Options::update_option( 'blog_token', 'blog.secret' );
		if ( $user ) {
			$user_id = get_current_user_id();
			Jetpack_Options::update_option( 'user_tokens', array( $user_id => "token.secret.$user_id" ) );
		}
	}

	/**
	 * Store a scan report as the site's latest.
	 *
	 * @param Threat_Model[] $threats    The report's threats.
	 * @param array          $properties Other report properties.
	 */
	private static function set_report( array $threats = array(), array $properties = array() ) {
		Status::$status = new Status_Model(
			array_merge(
				array(
					'status'       => 'idle',
					'last_checked' => '2026-12-01 10:00:00',
					'threats'      => $threats,
				),
				$properties
			)
		);
	}

	/**
	 * A threat as Scan reports it.
	 *
	 * @param int|string $id         The threat id.
	 * @param array      $properties Other threat properties.
	 * @return Threat_Model
	 */
	private static function threat( $id, array $properties = array() ) {
		return new Threat_Model(
			array_merge(
				array(
					'id'     => $id,
					'title'  => "Threat $id",
					'status' => 'current',
				),
				$properties
			)
		);
	}

	/**
	 * Answer WordPress.com requests with what $answer returns for the path after `/sites/123`, and record them.
	 *
	 * @param callable $answer Takes the method and path, returns the status code and body.
	 */
	private function answer_wpcom( callable $answer ) {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $answer ) {
				$path                = preg_replace( '#^.*/sites/123#', '', strtok( $url, '?' ) );
				$this->requests[]    = array( $args['method'], $path, $args['body'] ?? null );
				list( $code, $body ) = $answer( $args['method'], $path );
				return array(
					'response' => array( 'code' => $code ),
					'headers'  => array(),
					'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
				);
			},
			10,
			3
		);
	}

	/**
	 * Run an ability as the current user, validating its input and output.
	 *
	 * @param string $slug  The ability, without its namespace.
	 * @param array  $input The input.
	 * @return mixed
	 */
	private static function execute( $slug, $input = null ) {
		return wp_get_ability( "jetpack-protect/$slug" )->execute( $input );
	}

	/**
	 * Whether the site turns the abilities on.
	 *
	 * @return array[]
	 */
	public static function provide_switch() {
		return array(
			'on'  => array( true ),
			'off' => array( false ),
		);
	}

	/**
	 * Test that init() hooks the abilities only while Jetpack's abilities are on.
	 *
	 * @dataProvider provide_switch
	 *
	 * @param bool $enabled Whether `jetpack_wp_abilities_enabled` allows them.
	 */
	#[DataProvider( 'provide_switch' )]
	public function test_init_follows_the_abilities_switch( $enabled ) {
		add_filter( 'jetpack_wp_abilities_enabled', $enabled ? '__return_true' : '__return_false' );

		Protect_Abilities::init();

		$this->assertSame( $enabled, false !== has_action( 'wp_abilities_api_categories_init', array( Protect_Abilities::class, 'register_category' ) ) );
		$this->assertSame( $enabled, false !== has_action( 'wp_abilities_api_init', array( Protect_Abilities::class, 'register_abilities' ) ) );
	}

	/**
	 * Test that every ability registers in the Protect category, open to agents.
	 */
	public function test_every_ability_registers_as_a_public_tool() {
		foreach ( Protect_Abilities::get_abilities() as $slug => $spec ) {
			$this->assertSame( 'jetpack-protect', wp_get_ability( $slug )->get_category(), $slug );
			$this->assertTrue( $spec['meta']['public'], $slug );
			$this->assertTrue( $spec['meta']['show_in_rest'], $slug );
			$this->assertSame(
				array(
					'public' => true,
					'type'   => 'tool',
				),
				$spec['meta']['mcp'],
				$slug
			);
		}
	}

	/**
	 * Test that only administrators can run the abilities, as only they can open the Protect page.
	 */
	public function test_only_administrators_can_run_the_abilities() {
		foreach ( array_keys( Protect_Abilities::get_abilities() ) as $slug ) {
			wp_set_current_user( 0 );
			$this->assertFalse( wp_get_ability( $slug )->check_permissions(), "$slug, logged out" );
			self::login( 'editor' );
			$this->assertFalse( wp_get_ability( $slug )->check_permissions(), "$slug, editor" );
			self::login();
			$this->assertTrue( wp_get_ability( $slug )->check_permissions(), "$slug, administrator" );
		}
	}

	/**
	 * Reports, and what the scan status says about each.
	 *
	 * @return array[]
	 */
	public static function provide_reports() {
		$threats = array(
			self::threat(
				1,
				array(
					'severity' => 6,
					'fixable'  => (object) array( 'fixer' => 'delete' ),
				)
			),
			self::threat( 2, array( 'severity' => 4 ) ),
			self::threat( 3, array( 'severity' => 1 ) ),
			self::threat( 4 ),
		);

		return array(
			'Scan, idle with threats' => array(
				true,
				$threats,
				array(),
				array(
					'has_scan_plan' => true,
					'state'         => 'idle',
					'last_scan'     => array(
						'checked_at' => '2026-12-01T10:00:00+00:00',
						'error'      => false,
					),
					'current_scan'  => null,
					'threat_counts' => array(
						'total'    => 4,
						'critical' => 1,
						'high'     => 1,
						'low'      => 1,
						'fixable'  => 1,
					),
				),
			),
			'Scan, scanning'          => array(
				true,
				array(),
				array(
					'status'           => 'scanning',
					'current_progress' => 40,
				),
				array(
					'state'        => 'scanning',
					'current_scan' => array( 'progress' => 40 ),
				),
			),
			'free check turned off'   => array(
				false,
				$threats,
				array(),
				array(
					'has_scan_plan' => false,
					'state'         => 'disabled',
					'last_scan'     => null,
					'threat_counts' => null,
					'coverage'      => null,
				),
			),
		);
	}

	/**
	 * Test that the scan status summarizes the latest report.
	 *
	 * @dataProvider provide_reports
	 *
	 * @param bool           $has_plan   Whether the site has Scan.
	 * @param Threat_Model[] $threats    The report's threats.
	 * @param array          $properties Other report properties.
	 * @param array          $expected   Fields of the status.
	 */
	#[DataProvider( 'provide_reports' )]
	public function test_scan_status_summarizes_the_report( $has_plan, $threats, $properties, $expected ) {
		if ( $has_plan ) {
			self::give_scan_plan();
		} else {
			update_option( Protect_Status::CHECKS_OPTION_NAME, 0 );
		}
		self::login();
		self::set_report( $threats, $properties );

		$status = self::execute( 'get-scan-status' );

		$this->assertSame( $expected, array_intersect_key( $status, $expected ) );
	}

	/**
	 * Test that a report WordPress.com didn't send is an error to retry, not an empty report.
	 */
	public function test_scan_status_without_a_report_is_an_error_to_retry() {
		self::login();
		self::set_report( array(), array( 'error' => true ) );

		$status = self::execute( 'get-scan-status' );

		$this->assertSame( 'jetpack_protect_scan_data_unavailable', $status->get_error_code() );
		$this->assertSame( 503, $status->get_error_data()['status'] );
	}

	/**
	 * Filters, and the ids and total each one returns.
	 *
	 * @return array[]
	 */
	public static function provide_threat_filters() {
		return array(
			'no filter'       => array( array(), array( 1, 2, 3, 4 ), 4 ),
			'severity'        => array( array( 'severity' => 'critical' ), array( 1 ), 1 ),
			'file type'       => array( array( 'type' => 'file' ), array( 2 ), 1 ),
			'database type'   => array( array( 'type' => 'database' ), array( 4 ), 1 ),
			'plugin type'     => array( array( 'type' => 'plugin' ), array( 1 ), 1 ),
			'id'              => array( array( 'id' => 3 ), array( 3 ), 1 ),
			'id as a string'  => array( array( 'id' => '3' ), array( 3 ), 1 ),
			'unknown id'      => array( array( 'id' => 99 ), array(), 0 ),
			'the second page' => array(
				array(
					'page'     => 2,
					'per_page' => 3,
				),
				array( 4 ),
				4,
			),
		);
	}

	/**
	 * Test that the threats can be filtered and paged.
	 *
	 * @dataProvider provide_threat_filters
	 *
	 * @param array $input    The filters.
	 * @param int[] $ids      The ids returned.
	 * @param int   $total    The total returned.
	 */
	#[DataProvider( 'provide_threat_filters' )]
	public function test_threats_can_be_filtered_and_paged( $input, $ids, $total ) {
		self::login();
		self::set_report(
			array(
				self::threat(
					1,
					array(
						'severity'  => 6,
						'extension' => new Extension_Model(
							array(
								'slug' => 'akismet',
								'type' => 'plugins',
							)
						),
					)
				),
				self::threat(
					2,
					array(
						'severity' => 4,
						'filename' => '/htdocs/wp-content/uploads/evil.php',
					)
				),
				self::threat(
					3,
					array(
						'severity'  => 1,
						'extension' => new Extension_Model( array( 'type' => 'core' ) ),
					)
				),
				self::threat( 4, array( 'table' => 'wp_options' ) ),
			)
		);

		$result = self::execute( 'get-threats', $input );

		$this->assertSame( $ids, array_column( $result['threats'], 'id' ) );
		$this->assertSame( $total, $result['total'] );
	}

	/**
	 * Test that a vulnerable plugin from the free check is shaped with what fixes it.
	 */
	public function test_a_vulnerable_plugin_is_shaped_with_what_fixes_it() {
		self::seed_plugin_cache(
			array(
				'akismet/akismet.php' => array(
					'Name'    => 'Akismet Anti-spam',
					'Version' => '5.0',
				),
			)
		);
		update_option( 'active_plugins', array( 'akismet/akismet.php' ) );
		self::login();
		self::set_report(
			array(
				new Threat_Model(
					array(
						'id'              => 'plugins-akismet-5.0',
						'title'           => 'Vulnerable Akismet',
						'fixed_in'        => '5.1',
						'extension'       => new Extension_Model(
							array(
								'slug'    => 'akismet',
								'version' => '5.0',
								'type'    => 'plugins',
							)
						),
						'vulnerabilities' => array(
							(object) array(
								'id'     => 'v1',
								'title'  => 'XSS in the settings',
								'source' => 'https://wpscan.com/vulnerability/v1',
							),
						),
					)
				),
			)
		);

		$threat = self::execute( 'get-threats' )['threats'][0];

		$this->assertSame( 'plugins-akismet-5.0', $threat['id'] );
		$this->assertSame( 'active', $threat['status'] );
		$this->assertNull( $threat['severity'] );
		$this->assertSame( 'plugin', $threat['type'] );
		$this->assertSame( '5.1', $threat['fixed_in'] );
		$this->assertFalse( $threat['fixable'] );
		$this->assertSame(
			array(
				'slug'    => 'akismet',
				'name'    => 'Akismet Anti-spam',
				'version' => '5.0',
				'state'   => 'active',
			),
			$threat['extension']
		);
		$this->assertSame(
			array(
				array(
					'title' => 'XSS in the settings',
					'url'   => 'https://wpscan.com/vulnerability/v1',
				),
			),
			$threat['vulnerabilities']
		);
	}

	/**
	 * Statuses read from Scan history, the ids each returns, and whether Scan can still fix them.
	 *
	 * @return array[]
	 */
	public static function provide_history_statuses() {
		return array(
			'ignored' => array( 'ignored', array( 8 ), array( true ) ),
			'fixed'   => array( 'fixed', array( 7 ), array( false ) ),
		);
	}

	/**
	 * Test that ignored and fixed threats come from Scan history, and a fixed one can't be fixed again.
	 *
	 * @dataProvider provide_history_statuses
	 *
	 * @param string $status  The status asked for.
	 * @param int[]  $ids     The ids returned.
	 * @param bool[] $fixable Whether each can be fixed automatically.
	 */
	#[DataProvider( 'provide_history_statuses' )]
	public function test_ignored_and_fixed_threats_come_from_scan_history( $status, $ids, $fixable ) {
		self::give_scan_plan();
		self::login();
		self::set_report();
		set_transient(
			Scan::HISTORY_CACHE,
			array(
				array(
					'id'      => 7,
					'status'  => 'fixed',
					'fixable' => array( 'fixer' => 'delete' ),
				),
				array(
					'id'      => 8,
					'status'  => 'ignored',
					'fixable' => array( 'fixer' => 'delete' ),
				),
			)
		);

		$result = self::execute( 'get-threats', array( 'status' => $status ) );

		$this->assertSame( $ids, array_column( $result['threats'], 'id' ) );
		$this->assertSame( array( $status ), array_unique( array_column( $result['threats'], 'status' ) ) );
		$this->assertSame( $fixable, array_column( $result['threats'], 'fixable' ) );
	}

	/**
	 * Test that without Scan, asking for ignored threats says why there are none.
	 */
	public function test_ignored_threats_need_scan() {
		self::login();
		self::set_report();

		$result = self::execute( 'get-threats', array( 'status' => 'ignored' ) );

		$this->assertSame( 'jetpack_protect_scan_plan_required', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
	}

	/**
	 * Test that a scan already running isn't queued again, and WordPress.com isn't asked.
	 */
	public function test_start_scan_while_one_runs_queues_nothing() {
		self::give_scan_plan();
		self::login();
		self::connect();
		self::set_report( array(), array( 'status' => 'scanning' ) );
		$this->answer_wpcom(
			function () {
				return array( 500, null );
			}
		);

		$result = self::execute( 'start-scan' );

		$this->assertFalse( $result['queued'] );
		$this->assertTrue( $result['already_running'] );
		$this->assertSame( 'scanning', $result['state'] );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Plans and request locks, and what starting a scan does with each.
	 *
	 * @return array[]
	 */
	public static function provide_scan_starts() {
		return array(
			'Scan queues a scan'                         => array( true, false, true, false ),
			'Scan, within a minute of the last request'  => array( true, true, false, true ),
			'free check only refreshes the report'       => array( false, false, false, false ),
			'free check refreshes a first check not run' => array( false, false, false, false, 'unavailable' ),
		);
	}

	/**
	 * Test that starting a scan queues one only with Scan, once a minute.
	 *
	 * @dataProvider provide_scan_starts
	 *
	 * @param bool   $has_plan        Whether the site has Scan.
	 * @param bool   $locked          Whether a scan was requested less than a minute ago.
	 * @param bool   $queued          Whether a scan is queued.
	 * @param bool   $already_running Whether the result says one is already running.
	 * @param string $report_status   The stored report's status.
	 */
	#[DataProvider( 'provide_scan_starts' )]
	public function test_start_scan_queues_a_scan_only_with_scan_once_a_minute( $has_plan, $locked, $queued, $already_running, $report_status = 'idle' ) {
		if ( $has_plan ) {
			self::give_scan_plan();
		}
		self::login();
		self::connect();
		self::set_report(
			array(),
			array(
				'status'       => $report_status,
				'last_checked' => 'idle' === $report_status ? '2026-12-01 10:00:00' : null,
			)
		);
		if ( $locked ) {
			set_transient( Scan::REQUEST_LOCK, time(), MINUTE_IN_SECONDS );
		}
		$this->answer_wpcom(
			function ( $method, $path ) {
				if ( '/scan/enqueue' === $path ) {
					return array( 200, array( 'success' => true ) );
				}
				return array(
					200,
					array(
						'state'        => 'scanning',
						'status'       => 'idle',
						'last_checked' => '2026-12-01 10:00:00',
					),
				);
			}
		);

		$result = self::execute( 'start-scan' );

		$this->assertSame( $queued, $result['queued'] );
		$this->assertSame( $already_running, $result['already_running'] );
		$this->assertSame( $queued, in_array( '/scan/enqueue', array_column( $this->requests, 1 ), true ) );
		$this->assertContains( 'GET', array_column( $this->requests, 0 ), 'The report is fetched again.' );
	}

	/**
	 * Test that a scan WordPress.com refused to queue comes back as an error with its reason.
	 */
	public function test_start_scan_says_why_wordpress_com_refused() {
		self::give_scan_plan();
		self::login();
		self::connect();
		self::set_report();
		$this->answer_wpcom(
			function () {
				return array(
					200,
					array(
						'success' => false,
						'message' => 'Unable to find a valid site.',
					),
				);
			}
		);

		$result = self::execute( 'start-scan' );

		$this->assertSame( 'jetpack_protect_scan_not_started', $result->get_error_code() );
		$this->assertStringContainsString( 'Unable to find a valid site.', $result->get_error_message() );
		$this->assertSame( 502, $result->get_error_data()['status'] );
	}

	/**
	 * Put threat 5 somewhere, on a site where ignoring works unless $site says otherwise.
	 *
	 * @param string|null $where Where threat 5 is: `active`, `ignored`, `fixed`, or null for nowhere.
	 * @param array       $site  Overrides of `plan`, `user`, `host_allows` and `answer`, WordPress.com's status code.
	 */
	private function arrange_threat( $where, array $site = array() ) {
		$site = array_merge(
			array(
				'plan'        => true,
				'user'        => true,
				'host_allows' => true,
				'answer'      => 200,
			),
			$site
		);
		if ( $site['plan'] ) {
			self::give_scan_plan();
		}
		self::login();
		self::connect( $site['user'] );
		self::set_report( 'active' === $where ? array( self::threat( 5 ) ) : array() );
		set_transient(
			Scan::HISTORY_CACHE,
			in_array( $where, array( 'ignored', 'fixed' ), true ) ? array(
				array(
					'id'     => 5,
					'title'  => 'Threat 5',
					'status' => $where,
				),
			) : array()
		);
		if ( ! $site['host_allows'] ) {
			add_filter( 'jetpack_protect_threat_ignoring_enabled', '__return_false' );
		}
		$this->answer_wpcom(
			function () use ( $site ) {
				return array( $site['answer'], array() );
			}
		);
	}

	/**
	 * Where the threat is, what is asked, and what WordPress.com is sent.
	 *
	 * @return array[]
	 */
	public static function provide_ignore_changes() {
		return array(
			'ignore an active threat'                    => array( 'active', true, true, '{"ignore":true}' ),
			'unignore an ignored threat'                 => array( 'ignored', false, true, '{"unignore":true}' ),
			'unignore with the string "false"'           => array( 'ignored', 'false', true, '{"unignore":true}' ),
			'ignore an ignored threat'                   => array( 'ignored', true, false, null ),
			'unignore an active threat'                  => array( 'active', false, false, null ),
			'unignore while the host turns ignoring off' => array( 'ignored', false, true, '{"unignore":true}', array( 'host_allows' => false ) ),
		);
	}

	/**
	 * Test that ignoring changes only a threat in the other state, and tells WordPress.com.
	 *
	 * @dataProvider provide_ignore_changes
	 *
	 * @param string      $where   Where the threat is.
	 * @param bool|string $ignored The `ignored` input.
	 * @param bool        $changed Whether the threat changes.
	 * @param string|null $sent    The body sent to WordPress.com, or null when nothing is.
	 * @param array       $site    How the site differs from one where ignoring works.
	 */
	#[DataProvider( 'provide_ignore_changes' )]
	public function test_ignoring_changes_only_a_threat_in_the_other_state( $where, $ignored, $changed, $sent, $site = array() ) {
		$this->arrange_threat( $where, $site );
		$input = array(
			'id'      => 5,
			'ignored' => $ignored,
		);

		// WordPress before 7.2 passes the callback the input unsanitized, so a string arrives as a string.
		$result = is_string( $ignored ) ? Protect_Abilities::set_threat_ignored( $input ) : self::execute( 'set-threat-ignored', $input );

		$this->assertSame(
			array(
				'id'      => 5,
				'title'   => 'Threat 5',
				'ignored' => rest_sanitize_boolean( $ignored ),
				'changed' => $changed,
			),
			$result
		);
		$this->assertSame( $sent ? array( array( 'POST', '/alerts/5', $sent ) ) : array(), $this->requests );
	}

	/**
	 * Requests to ignore a threat that are refused, and why.
	 *
	 * @return array[]
	 */
	public static function provide_refused_ignores() {
		return array(
			'a fixed threat'             => array( 'jetpack_protect_threat_fixed', 400, 'fixed' ),
			'an unknown threat'          => array( 'jetpack_protect_threat_not_found', 404, null ),
			'no Scan plan'               => array( 'jetpack_protect_scan_plan_required', 403, 'active', array( 'plan' => false ) ),
			'a user not connected'       => array( 'jetpack_protect_user_not_connected', 403, 'active', array( 'user' => false ) ),
			'a host that turns it off'   => array( 'jetpack_protect_threat_ignoring_disabled', 403, 'active', array( 'host_allows' => false ) ),
			'WordPress.com not updating' => array( 'jetpack_protect_threat_not_ignored', 502, 'active', array( 'answer' => 500 ) ),
		);
	}

	/**
	 * Test that ignoring is refused, with a reason, when it can't be done.
	 *
	 * @dataProvider provide_refused_ignores
	 *
	 * @param string      $code   The error code.
	 * @param int         $status The HTTP status.
	 * @param string|null $where  Where the threat is.
	 * @param array       $site   How the site differs from one where ignoring works.
	 */
	#[DataProvider( 'provide_refused_ignores' )]
	public function test_ignoring_is_refused_when_it_cannot_be_done( $code, $status, $where, $site = array() ) {
		$this->arrange_threat( $where, $site );

		$result = self::execute(
			'set-threat-ignored',
			array(
				'id'      => 5,
				'ignored' => true,
			)
		);

		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
	}
}
