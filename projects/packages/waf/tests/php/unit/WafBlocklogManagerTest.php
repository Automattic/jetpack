<?php
/**
 * BlocklogManager test suite.
 *
 * @package automattic/jetpack-waf
 */

use Automattic\Jetpack\Waf\Waf_Blocklog_Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * BlocklogManager test suite.
 */
final class WafBlocklogManagerTest extends PHPUnit\Framework\TestCase {
	/**
	 * Blocked requests are logged, but nothing in the firewall's directory shows them to a visitor.
	 *
	 * @runInSeparateProcess
	 */
	#[RunInSeparateProcess]
	public function testLoggedRequestsAreNotServed() {
		$dir = $this->create_waf_dir();

		foreach ( array( 'first-secret', 'second-secret' ) as $secret ) {
			$_GET                   = array( 'key' => $secret );
			$_SERVER['REQUEST_URI'] = '/?key=' . $secret . '&a=<?php echo "executed";';
			Waf_Blocklog_Manager::write_blocklog( '1337', 'test block' );
		}

		$stored = '';
		$served = '';
		foreach ( glob( $dir . '/*' ) as $file ) {
			$stored .= file_get_contents( $file );
			if ( '.php' === substr( $file, -4 ) ) {
				exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $output, $exit_code );
				$this->assertSame( 0, $exit_code );
				$served .= implode( "\n", $output );
			} else {
				$served .= file_get_contents( $file );
			}
		}
		$this->remove_waf_dir( $dir );

		$this->assertStringNotContainsString( 'secret', $served );
		$this->assertStringContainsString( '{"rule_id":"1337","reason":"test block"', $stored );
		$this->assertStringContainsString( 'first-secret', $stored );
		$this->assertStringContainsString( 'second-secret', $stored );
		$this->assertStringNotContainsString( '<?php echo', $stored );
	}

	/**
	 * A full log starts over, so the latest blocks are kept and the file stays within its limit.
	 *
	 * @runInSeparateProcess
	 */
	#[RunInSeparateProcess]
	public function testFullLogStartsOver() {
		$dir  = $this->create_waf_dir();
		$path = $dir . '/waf-blocklog.php';

		Waf_Blocklog_Manager::write_blocklog( '1337', 'oldest block' );
		file_put_contents( $path, str_repeat( 'x', 10 * 1024 * 1024 ), FILE_APPEND );
		Waf_Blocklog_Manager::write_blocklog( '1337', 'newest block' );

		$stored = file_get_contents( $path );
		$this->remove_waf_dir( $dir );

		$this->assertLessThan( 10 * 1024 * 1024, strlen( $stored ) );
		$this->assertStringStartsWith( '<?php exit;', $stored );
		$this->assertStringContainsString( 'newest block', $stored );
	}

	/**
	 * Credentials stay out of the log however the server spells the header names.
	 *
	 * @runInSeparateProcess
	 */
	#[RunInSeparateProcess]
	public function testRequestHeadersLeaveOutCredentialsInAnyCase() {
		require_once __DIR__ . '/functions-request-headers.php';
		$GLOBALS['jetpack_waf_test_request_headers'] = array(
			'cookie'              => 'a=credential',
			'AUTHORIZATION'       => 'Basic credential',
			'Proxy-Authorization' => 'Basic credential',
			'set-Cookie'          => 'a=credential',
			'Accept'              => 'text/html',
		);
		define( 'JETPACK_WAF_SHARE_DEBUG_DATA', true );
		$dir = $this->create_waf_dir();

		Waf_Blocklog_Manager::write_blocklog( '1337', 'test block' );

		$stored = implode( '', array_map( 'file_get_contents', glob( $dir . '/*' ) ) );
		$this->remove_waf_dir( $dir );

		$this->assertStringContainsString( '"headers":{"Accept":"text/html"}', $stored );
	}

	/**
	 * Create an empty firewall directory and turn data sharing on.
	 *
	 * @return string The directory.
	 */
	private function create_waf_dir() {
		$dir = sys_get_temp_dir() . '/' . uniqid( 'jetpack-waf-', true );
		mkdir( $dir );

		define( 'JETPACK_WAF_DIR', $dir );
		define( 'JETPACK_WAF_WPCONFIG', $dir . '/wp-config.php' );
		define( 'JETPACK_WAF_SHARE_DATA', true );

		return $dir;
	}

	/**
	 * Delete a firewall directory and its files.
	 *
	 * @param string $dir The directory.
	 */
	private function remove_waf_dir( $dir ) {
		foreach ( glob( $dir . '/*' ) as $file ) {
			unlink( $file );
		}
		rmdir( $dir );
	}

	/**
	 * Test incrementing the daily summary stats.
	 */
	public function testIncrementDailySummary() {
		$today = gmdate( 'Y-m-d' );

		$value  = array();
		$result = Waf_Blocklog_Manager::increment_daily_summary( $value );
		$this->assertSame( 1, $result[ $today ] );

		$value  = array(
			'1999-01-01' => 0,
			'1999-01-02' => 123,
			$today       => 1,
		);
		$result = Waf_Blocklog_Manager::increment_daily_summary( $value );
		$this->assertEquals( 2, $result[ $today ] );
	}

	/**
	 * Test filtering of the daily summary stats.
	 */
	public function testFilterLast30Days() {
		// Generate stats data with dates from 35 days ago to 5 days in the future
		$stats = array();
		for ( $i = -35; $i <= 5; $i++ ) {
			$date           = gmdate( 'Y-m-d', strtotime( "$i days" ) );
			$stats[ $date ] = "data for $date";
		}

		// Generate expected data with dates from 30 days ago to today
		$expected_stats = array();
		for ( $i = -30; $i <= 0; $i++ ) {
			$date                    = gmdate( 'Y-m-d', strtotime( "$i days" ) );
			$expected_stats[ $date ] = "data for $date";
		}

		$filtered_stats = Waf_Blocklog_Manager::filter_last_30_days( $stats );
		$this->assertEquals( $expected_stats, $filtered_stats );
	}

	/**
	 * @runInSeparateProcess
	 */
	#[RunInSeparateProcess]
	public function testThirtyDayCountSkipsOlderDaysStillStored() {
		add_test_option(
			Waf_Blocklog_Manager::BLOCKLOG_OPTION_NAME_DAILY_SUMMARY,
			array(
				gmdate( 'Y-m-d', strtotime( '-40 days' ) ) => 5,
				gmdate( 'Y-m-d', strtotime( '-2 days' ) )  => 2,
			)
		);

		$this->assertSame( 2, Waf_Blocklog_Manager::get_thirty_days_block_counts() );
	}

	/**
	 * The firewall writes the counts around the object cache, and with the base prefix, so reads must match both.
	 *
	 * @runInSeparateProcess
	 */
	#[RunInSeparateProcess]
	public function testCountsReadTheStoredValueNotTheCachedOption() {
		$today = gmdate( 'Y-m-d' );
		add_test_option( Waf_Blocklog_Manager::BLOCKLOG_OPTION_NAME_ALL_TIME_BLOCK_COUNT, 2 );
		add_test_option( Waf_Blocklog_Manager::BLOCKLOG_OPTION_NAME_DAILY_SUMMARY, array( $today => 2 ) );

		$GLOBALS['wpdb'] = new class( $today ) {
			/** @var array */
			private $rows;

			/**
			 * @param string $today Today's date.
			 */
			public function __construct( $today ) {
				$this->rows = array(
					Waf_Blocklog_Manager::BLOCKLOG_OPTION_NAME_ALL_TIME_BLOCK_COUNT => '3',
					Waf_Blocklog_Manager::BLOCKLOG_OPTION_NAME_DAILY_SUMMARY        => serialize( array( $today => 3 ) ),
				);
			}

			/** @var string A multisite subsite's tables. */
			public $prefix = 'wp_2_';

			/** @var string */
			public $options = 'wp_2_options';

			/** @var string */
			public $base_prefix = 'wp_';

			/**
			 * @param string $query Query.
			 * @param mixed  ...$args Arguments.
			 */
			public function prepare( $query, ...$args ) {
				return false === strpos( $query, 'FROM wp_options ' ) ? null : $args[0];
			}

			/**
			 * @param string|null $option_name The prepared option name, or null for another table.
			 */
			public function get_var( $option_name ) {
				return $this->rows[ $option_name ] ?? null;
			}
		};

		$this->assertSame( 3, Waf_Blocklog_Manager::get_all_time_block_count() );
		$this->assertSame( 3, Waf_Blocklog_Manager::get_current_day_block_count() );
	}

	/**
	 * The block log table is created with the site's charset and collation, as core does for its own tables.
	 *
	 * @runInSeparateProcess
	 */
	#[RunInSeparateProcess]
	public function testCreateBlocklogTableUsesSiteCharsetCollate() {
		$abspath = sys_get_temp_dir() . '/waf-blocklog-abspath-' . uniqid() . '/';
		mkdir( $abspath . 'wp-admin/includes', 0777, true );
		file_put_contents(
			$abspath . 'wp-admin/includes/upgrade.php',
			'<?php function dbDelta( $sql ) { $GLOBALS["waf_test_dbdelta_sql"] = $sql; return array(); }'
		);
		define( 'ABSPATH', $abspath );

		$GLOBALS['wpdb'] = new class() {
			/** @var string */
			public $prefix = 'wp_';

			/** @return string */
			public function get_charset_collate() {
				return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci';
			}
		};

		Waf_Blocklog_Manager::create_blocklog_table();
		$sql = $GLOBALS['waf_test_dbdelta_sql'];

		unlink( $abspath . 'wp-admin/includes/upgrade.php' );
		rmdir( $abspath . 'wp-admin/includes' );
		rmdir( $abspath . 'wp-admin' );
		rmdir( $abspath );

		$this->assertStringContainsString( 'CREATE TABLE wp_jetpack_waf_blocklog', $sql );
		$this->assertMatchesRegularExpression( '/\)\s+DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;/', $sql );
	}

	/**
	 * Only a block that isn't the firewall's own test, made in normal mode, marks the site as having blocked a request.
	 *
	 * @runInSeparateProcess
	 * @dataProvider provide_blocks
	 *
	 * @param string $mode     The firewall's mode.
	 * @param string $rule_id  The rule that matched the request.
	 * @param bool   $recorded Whether the block is recorded as a real one.
	 */
	#[RunInSeparateProcess]
	#[DataProvider( 'provide_blocks' )]
	public function testOnlyRealBlocksAreRecorded( $mode, $rule_id, $recorded ) {
		define( 'JETPACK_WAF_MODE', $mode );
		$connection = new class() {
			/** @var array Every value bound to a prepared query. */
			public $bound = array();

			/** @var int */
			public $insert_id = 1;

			/**
			 * @param string $query Query.
			 */
			public function query( $query ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return false;
			}

			/**
			 * @param string $query Query.
			 */
			public function prepare( $query ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				$bound = &$this->bound;
				return new class( $bound ) {
					/** @var array */
					private $bound;

					/**
					 * @param array $bound Where to record the bound values.
					 */
					public function __construct( &$bound ) {
						$this->bound = &$bound;
					}

					/**
					 * @param string $types   Types.
					 * @param mixed  ...$args Values.
					 */
					public function bind_param( $types, ...$args ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
						array_push( $this->bound, ...$args );
						return true;
					}

					/** Execute. */
					public function execute() {
						return true;
					}
				};
			}

			/** Close. */
			public function close() {}
		};
		$property   = new ReflectionProperty( Waf_Blocklog_Manager::class, 'db_connection' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, $connection );

		Waf_Blocklog_Manager::write_blocklog( $rule_id, 'reason' );

		$this->assertSame( $recorded, in_array( Waf_Blocklog_Manager::BLOCKLOG_OPTION_NAME_HAS_BLOCKED, $connection->bound, true ) );
	}

	/**
	 * Data provider for testOnlyRealBlocksAreRecorded.
	 *
	 * @return array
	 */
	public static function provide_blocks() {
		return array(
			'the firewall test'    => array( 'normal', '-2', false ),
			'a rule'               => array( 'normal', '1337', true ),
			'a rule, only logging' => array( 'silent', '1337', false ),
		);
	}
}
