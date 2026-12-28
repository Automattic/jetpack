<?php
/**
 * Tests for reading other plugins' tables.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Tests for Table_Query.
 *
 * @covers \Automattic\Jetpack\Flow\Table_Query
 * @covers \Automattic\Jetpack\Flow\Source_Finder
 */
#[CoversClass( Table_Query::class )]
#[CoversClass( Source_Finder::class )]
class Table_Query_Test extends BaseTestCase {

	const QUERY = array(
		'table'   => 'acme_entries',
		'id'      => 'id',
		'date'    => 'created_at',
		'utc'     => true,
		'columns' => array( 'answers' ),
		'not'     => array( 'status' => array( 'spam' ) ),
		'details' => array(
			'table'   => 'acme_entry_meta',
			'id'      => 'entry_id',
			'columns' => array( 'meta_key', 'meta_value' ),
		),
	);

	/**
	 * Real database object.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Replace the database with one that has two plugin tables.
	 *
	 * @before
	 */
	#[Before]
	public function set_up_tables() {
		add_filter( 'pre_option_timezone_string', array( __CLASS__, 'timezone' ) );
		global $wpdb;
		$this->wpdb = $wpdb;
		$fake       = new class() extends \wpdb {
			/**
			 * Queries run.
			 *
			 * @var string[]
			 */
			public $seen = array();

			/**
			 * Rows of the details table, instead of the usual ones.
			 *
			 * @var array[]|null
			 */
			public $details;

			/**
			 * Rows of the main table, instead of the usual one.
			 *
			 * @var array[]|null
			 */
			public $entries;

			/**
			 * No connection.
			 */
			public function __construct() {
				$this->prefix      = 'wp_';
				$this->base_prefix = 'wp_';
				$this->tables[]    = 'acme_entries'; // As some plugins do.
			}

			/**
			 * Escape without a connection.
			 *
			 * @param string $data Text.
			 * @return string
			 */
			public function _real_escape( $data ) { // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
				return addslashes( (string) $data );
			}

			/**
			 * Table names.
			 *
			 * @param string $query Query.
			 * @param int    $x     Column.
			 * @return string[]
			 */
			public function get_col( $query = null, $x = 0 ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				return array( 'wp_users', 'wp_options', 'wp_acme_entries', 'wp_acme_entry_meta', 'wp_acme_sessions', 'wp_2_acme_entries' );
			}

			/**
			 * Total.
			 *
			 * @param string $query Query.
			 * @param int    $x     Column.
			 * @param int    $y     Row.
			 * @return string
			 */
			public function get_var( $query = null, $x = 0, $y = 0 ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				$this->seen[] = $query;
				return '1';
			}

			/**
			 * Columns, entries or their details.
			 *
			 * @param string $query  Query.
			 * @param string $output Output type.
			 * @return array[]
			 */
			public function get_results( $query = null, $output = OBJECT ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
				if ( false !== strpos( $query, 'autoload' ) || false !== strpos( $query, 'option_name' ) ) {
					return array(); // WordPress asks for its settings again while it has none.
				}
				$this->seen[] = $query;
				$columns      = static fn( $names ) => array_map(
					static fn( $name ) => array(
						'Field' => $name,
						'Type'  => 'created_at' === $name ? 'DATETIME' : 'text',
					),
					$names
				);
				if ( 0 === strpos( $query, 'SHOW COLUMNS FROM `wp_acme_entries`' ) ) {
					return $columns( array( 'id', 'created_at', 'status', 'answers', 'api_key', 'meta_key', 'meta_value' ) );
				}
				if ( 0 === strpos( $query, 'SHOW COLUMNS' ) ) {
					return $columns( array( 'entry_id', 'kind', 'meta_key', 'meta_value' ) );
				}
				$rows = false !== strpos( $query, '`wp_acme_entry_meta`' ) ? $this->details : $this->entries;
				if ( null !== $rows ) {
					return $rows;
				}
				return false !== strpos( $query, '`wp_acme_entry_meta`' )
					? array(
						array(
							'entry_id'   => '5',
							'meta_key'   => 'topics', // phpcs:ignore WordPress.DB.SlowDBQuery
							'meta_value' => 'a:2:{i:0;s:1:"A";i:1;s:1:"B";}', // phpcs:ignore WordPress.DB.SlowDBQuery
						),
						array(
							'entry_id'   => '5',
							'meta_key'   => 'password', // phpcs:ignore WordPress.DB.SlowDBQuery
							'meta_value' => 'hidden', // phpcs:ignore WordPress.DB.SlowDBQuery
						),
					)
					: array(
						array(
							'id'         => '5',
							'created_at' => '2026-01-02 03:04:05',
							'answers'    => '{"message":"Hello","token":"hidden"}',
						),
					);
			}
		};
		$wpdb       = $fake; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Timezone of the site.
	 *
	 * @return string
	 */
	public static function timezone() {
		return 'UTC';
	}

	/**
	 * Put the database back.
	 *
	 * @after
	 */
	#[After]
	public function restore_database() {
		remove_filter( 'pre_option_timezone_string', array( __CLASS__, 'timezone' ) );
		$GLOBALS['wpdb'] = $this->wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * An entry is read with the fields in its other table, without secrets.
	 */
	public function test_reads_an_entry_and_its_details() {
		$found = Table_Query::read( Table_Query::tidy( self::QUERY ), array( 1000, 2000 ), 10 );

		$this->assertSame(
			array(
				'total' => 1,
				'items' => array(
					array(
						'date' => '2026-01-02',
						'text' => "answers_message: Hello\ntopics: A, B",
					),
				),
			),
			$found
		);
		$this->assertStringContainsString( "FROM `wp_acme_entries` WHERE `created_at` <= '1970-01-01 00:33:20' AND `created_at` > '1970-01-01 00:16:40' AND COALESCE( `status`, '' ) NOT IN ( 'spam' )", implode( "\n", $GLOBALS['wpdb']->seen ) );
	}

	/**
	 * Rows of a details table, and what may be read from them.
	 *
	 * @return array
	 */
	public static function provide_details() {
		return array(
			'three columns'         => array(
				array(
					array(
						'kind'       => 'text',
						'meta_key'   => '_stripe_token',
						'meta_value' => 'tok_MARKER',
					),
					array(
						'kind'       => 'text',
						'meta_key'   => 'topic',
						'meta_value' => 'I forgot my password',
					),
				),
				'row_2: text, topic, I forgot my password',
			),
			'secret kind of field'  => array(
				array(
					array(
						'kind'       => 'password',
						'meta_key'   => 'field_3',
						'meta_value' => 'MARKER',
					),
				),
				'',
			),
			'secret in a list'      => array(
				array(
					array(
						'kind'       => 'text',
						'meta_key'   => 'payment',
						'meta_value' => 'a:2:{s:5:"token";s:6:"MARKER";s:4:"plan";s:4:"Gold";}',
					),
				),
				'row_1: text, payment, Gold',
			),
			'value before its name' => array(
				array(
					array(
						'meta_value' => 'MARKER',
						'meta_key'   => '_stripe_token',
					),
					array(
						'meta_value' => 'cookie',
						'meta_key'   => 'snack',
					),
				),
				'snack: cookie',
			),
		);
	}

	/**
	 * Secrets are told by their name, whichever columns are read.
	 *
	 * @dataProvider provide_details
	 * @param array[] $rows     Rows of the details table.
	 * @param string  $expected Text of the entry.
	 */
	#[DataProvider( 'provide_details' )]
	public function test_leaves_out_secret_details( $rows, $expected ) {
		$GLOBALS['wpdb']->details = array_map( static fn( $row ) => $row + array( 'entry_id' => '5' ), $rows );
		$GLOBALS['wpdb']->entries = array(
			array(
				'id'         => '5',
				'created_at' => '2026-01-02 03:04:05',
				'answers'    => '',
			),
		);
		$query                    = self::QUERY;
		$query['details']         = array( 'columns' => array_keys( $rows[0] ) ) + $query['details'];

		$this->assertSame( $expected, Table_Query::read( Table_Query::tidy( $query ), array( 0, 2000 ), 10 )['items'][0]['text'] );
	}

	/**
	 * A main table can hold names and values too.
	 */
	public function test_leaves_out_secret_values_of_the_main_table() {
		$GLOBALS['wpdb']->details = array();
		$GLOBALS['wpdb']->entries = array(
			array(
				'id'         => '5',
				'created_at' => '2026-01-02 03:04:05',
				'meta_key'   => '_stripe_token', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => 'MARKER', // phpcs:ignore WordPress.DB.SlowDBQuery
			),
		);
		$query                    = array( 'columns' => array( 'meta_key', 'meta_value' ) ) + self::QUERY;

		$this->assertStringNotContainsString( 'MARKER', Table_Query::read( Table_Query::tidy( $query ), array( 0, 2000 ), 10 )['items'][0]['text'] );
	}

	/**
	 * Queries that must not run.
	 *
	 * @return array
	 */
	public static function provide_refused() {
		return array(
			'accounts'            => array( array( 'table' => 'users' ) ),
			'settings'            => array( array( 'table' => 'options' ) ),
			'sessions'            => array( array( 'table' => 'acme_sessions' ) ),
			'another site'        => array( array( 'table' => '2_acme_entries' ) ),
			'secret column'       => array( array( 'columns' => array( 'api_key' ) ) ),
			'filter on a secret'  => array( array( 'where' => array( 'api_key' => array( 'a' ) ) ) ),
			'SQL as a column'     => array( array( 'columns' => array( '(SELECT user_pass FROM wp_users)' ) ) ),
			'details of accounts' => array(
				array(
					'details' => array(
						'table'   => 'users',
						'id'      => 'ID',
						'columns' => array( 'user_email' ),
					),
				),
			),
			'value without name'  => array( array( 'columns' => array( 'meta_value' ) ) ),
			'nameless details'    => array(
				array(
					'details' => array(
						'table'   => 'acme_entry_meta',
						'id'      => 'entry_id',
						'columns' => array( 'kind', 'meta_value' ),
					),
				),
			),
			'column without date' => array( array( 'date' => 'status' ) ),
		);
	}

	/**
	 * Only known, harmless names reach the database.
	 *
	 * @dataProvider provide_refused
	 * @param array $change Change to a query that works.
	 */
	#[DataProvider( 'provide_refused' )]
	public function test_refuses( $change ) {
		$this->assertSame( '', Table_Query::problem( Table_Query::tidy( self::QUERY ) ) );
		$this->assertInstanceOf( \WP_Error::class, Table_Query::read( Table_Query::tidy( $change + self::QUERY ), array( 0, 2000 ), 10 ) );
	}

	/**
	 * What the AI finds is stored only when its plugin is active.
	 */
	public function test_finder_checks_what_the_ai_found() {
		wp_cache_set( 'plugins', array( '' => array( 'acme/acme.php' => array( 'Name' => 'Acme Forms' ) ) ), 'plugins' );
		$answer = static fn( $reply, $prompt, $system, $schema ) => wp_json_encode(
			isset( $schema['properties']['source'] )
				? array(
					'source'      => 'table',
					'post_type'   => '',
					'meta_fields' => array(),
					'query'       => wp_json_encode( self::QUERY, JSON_UNESCAPED_SLASHES ),
					'plugin'      => 'acme/acme.php',
				)
				: array(
					'post_types' => array(),
					'tables'     => array( 'acme_entries', 'acme_entry_meta', 'users' ),
				),
			JSON_UNESCAPED_SLASHES
		);
		add_filter( 'jetpack_flow_pre_ai_text', $answer, 10, 4 );
		$active = array();
		$filter = static function () use ( &$active ) {
			return $active;
		};
		add_filter( 'pre_option_active_plugins', $filter );

		$off    = Source_Finder::find( 'Acme entries' );
		$active = array( 'acme/acme.php' );
		$on     = Source_Finder::find( 'Acme entries' );

		remove_filter( 'pre_option_active_plugins', $filter );
		remove_filter( 'jetpack_flow_pre_ai_text', $answer );
		wp_cache_delete( 'plugins', 'plugins' );

		$this->assertSame( 'plugin_inactive', $off->get_error_code() );
		$this->assertSame( 1, $on['count'] );
		$this->assertSame( 'Acme Forms', $on['config']['plugin_name'] );
		$this->assertSame( 'Acme entries', $on['config']['description'] );
		$this->assertSame( 'acme_entries', json_decode( $on['config']['query'], true )['table'] );
	}
}
