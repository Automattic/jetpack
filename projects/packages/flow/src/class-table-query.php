<?php
/**
 * Reads the records other plugins keep in their own database tables.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Payload;

/**
 * A query is data, never SQL: `{ table, id, date, utc, columns, where, not, details: { table, id, columns } }`. Names are checked against the database before use.
 */
class Table_Query {

	/**
	 * Format for AI apps.
	 */
	const GUIDE = '{"table":"name without prefix","id":"primary key","date":"creation date column","utc":true if dates are in UTC, false if in the site\'s time,"columns":["columns worth reading"],"where":{"column":["allowed values"]},"not":{"status":["spam","trash"]},"details":{"table":"optional table with one row per field","id":"its column that refers to id","columns":["name column","value column"]}}';

	/**
	 * Tables whose records are never something to report on.
	 */
	const PRIVATE_TABLES = '/(^|_)(users?|usermeta|sessions?|settings|options?|credentials?|webhooks|idempotency_keys)$/i';

	/**
	 * Columns that name what the value column of the same row holds, as in `meta_key` and `meta_value`.
	 */
	const NAME_COLUMN  = '/(^|_)(key|name|label)$/i';
	const VALUE_COLUMN = '/(^|_)val(ue)?$/i';

	const MAX_COLUMNS = 30;

	/**
	 * Clean a query from user input or storage.
	 *
	 * @param mixed $query Query, or its JSON.
	 * @return array Empty when it is not one.
	 */
	public static function tidy( $query ) {
		$query = is_string( $query ) ? json_decode( $query, true ) : json_decode( (string) wp_json_encode( $query, JSON_UNESCAPED_SLASHES ), true );
		if ( ! is_array( $query ) || empty( $query['table'] ) ) {
			return array();
		}
		$name   = static fn( $value ) => is_string( $value ) ? (string) preg_replace( '/[^\w$-]/', '', $value ) : '';
		$names  = static fn( $value ) => array_slice( array_values( array_unique( array_filter( array_map( $name, (array) $value ), 'strlen' ) ) ), 0, self::MAX_COLUMNS );
		$filter = static function ( $rules ) use ( $name ) {
			$clean = array();
			foreach ( is_array( $rules ) ? array_slice( $rules, 0, 10, true ) : array() as $column => $values ) {
				$values = array_map( 'sanitize_text_field', array_map( 'strval', array_filter( (array) $values, 'is_scalar' ) ) );
				if ( $values && '' !== $name( (string) $column ) ) {
					$clean[ $name( (string) $column ) ] = array_slice( array_values( $values ), 0, 20 );
				}
			}
			return $clean;
		};

		$clean = array(
			'table'   => $name( $query['table'] ),
			'id'      => $name( $query['id'] ?? '' ),
			'date'    => $name( $query['date'] ?? '' ),
			'utc'     => ! empty( $query['utc'] ),
			'columns' => $names( $query['columns'] ?? array() ),
			'where'   => $filter( $query['where'] ?? array() ),
			'not'     => $filter( $query['not'] ?? array() ),
		);
		if ( ! empty( $query['details']['table'] ) ) {
			$clean['details'] = array(
				'table'   => $name( $query['details']['table'] ),
				'id'      => $name( $query['details']['id'] ?? '' ),
				'columns' => $names( $query['details']['columns'] ?? array() ),
			);
		}
		return $clean;
	}

	/**
	 * What keeps a query from working, if anything.
	 *
	 * @param array $query Tidy query.
	 * @return string
	 */
	public static function problem( $query ) {
		if ( ! $query ) {
			return __( 'describe what to collect, and let AI find it.', 'jetpack-flow-pkg' );
		}
		$parts = array(
			array( $query['table'], array_merge( array( $query['id'], $query['date'] ), $query['columns'], array_keys( $query['where'] ), array_keys( $query['not'] ) ) ),
		);
		if ( isset( $query['details'] ) ) {
			$parts[] = array( $query['details']['table'], array_merge( array( $query['details']['id'] ), $query['details']['columns'] ) );
		}
		foreach ( $parts as list( $table, $columns ) ) {
			$known = self::columns( $table );
			if ( ! $known ) {
				/* translators: %s: name of a database table. */
				return sprintf( __( 'this site has no table "%s" that Flow can read.', 'jetpack-flow-pkg' ), $table );
			}
			foreach ( $columns as $column ) {
				if ( ! isset( $known[ $column ] ) ) {
					/* translators: 1: name of a database table. 2: name of a column. */
					return sprintf( __( 'the table "%1$s" has no column "%2$s" that Flow can read.', 'jetpack-flow-pkg' ), $table, $column );
				}
			}
			$nameless = preg_grep( self::VALUE_COLUMN, $columns ) ? array_diff( preg_grep( self::NAME_COLUMN, array_keys( $known ) ), $columns ) : array();
			if ( $nameless ) {
				/* translators: 1: name of a database table. 2: list of column names. */
				return sprintf( __( 'to leave out secrets, reading values from the table "%1$s" also takes the columns that name them: %2$s.', 'jetpack-flow-pkg' ), $table, implode( ', ', $nameless ) );
			}
		}
		if ( ! preg_match( '/^(datetime|timestamp|date|int|bigint)/', self::columns( $query['table'] )[ $query['date'] ] ) ) {
			/* translators: %s: name of a column. */
			return sprintf( __( 'the column "%s" does not hold dates.', 'jetpack-flow-pkg' ), $query['date'] );
		}
		if ( ! $query['columns'] && empty( $query['details']['columns'] ) ) {
			return __( 'choose at least one column to read.', 'jetpack-flow-pkg' );
		}
		return '';
	}

	/**
	 * Records of a period, newest first.
	 *
	 * @param array $query  Tidy query.
	 * @param int[] $period Start, or 0, and end.
	 * @param int   $limit  Most to read, or 0.
	 * @return array{total:int,items:array[]}|\WP_Error
	 */
	public static function read( $query, $period, $limit ) {
		global $wpdb;
		$problem = self::problem( $query );
		if ( '' !== $problem ) {
			return new \WP_Error( 'invalid_query', $problem );
		}

		$unix = (bool) preg_match( '/int/', self::columns( $query['table'] )[ $query['date'] ] );
		$time = static function ( $time ) use ( $unix, $query ) {
			if ( $unix ) {
				return (string) $time;
			}
			return $query['utc'] ? gmdate( 'Y-m-d H:i:s', $time ) : wp_date( 'Y-m-d H:i:s', $time );
		};
		$sql  = ' FROM %i WHERE %i <= %s';
		$args = array( $wpdb->prefix . $query['table'], $query['date'], $time( $period[1] ) );
		if ( $period[0] ) {
			$sql   .= ' AND %i > %s';
			$args[] = $query['date'];
			$args[] = $time( $period[0] );
		}
		foreach ( array(
			'where' => 'IN',
			'not'   => 'NOT IN',
		) as $key => $operator ) {
			foreach ( $query[ $key ] as $column => $values ) {
				$sql .= ' AND COALESCE( %i, \'\' ) ' . $operator . ' ( ' . implode( ', ', array_fill( 0, count( $values ), '%s' ) ) . ' )';
				$args = array_merge( $args, array( $column ), $values );
			}
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Other plugins' tables have no API; every name is an %i checked against the database.
		$total = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . $sql, $args ) );
		$rows  = array();
		if ( $limit && $total ) {
			$columns = array_values( array_unique( array_merge( array( $query['id'], $query['date'] ), $query['columns'] ) ) );
			$rows    = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT ' . implode( ', ', array_fill( 0, count( $columns ), '%i' ) ) . $sql . ' ORDER BY %i DESC, %i DESC LIMIT %d',
					array_merge( $columns, $args, array( $query['date'], $query['id'], $limit ) )
				),
				ARRAY_A
			);
		}
		// phpcs:enable
		if ( null === $total || ! is_array( $rows ) ) {
			return new \WP_Error( 'query_failed', __( 'The database could not read these records.', 'jetpack-flow-pkg' ) );
		}

		$details = self::details( $query, array_column( $rows, $query['id'] ) );
		$items   = array();
		foreach ( $rows as $row ) {
			$stamp   = $unix ? (int) $row[ $query['date'] ] : (int) strtotime( $query['utc'] ? $row[ $query['date'] ] . ' UTC' : get_gmt_from_date( $row[ $query['date'] ] ) . ' UTC' );
			$items[] = array(
				'date' => (string) wp_date( 'Y-m-d', $stamp ),
				'text' => self::as_text( array_intersect_key( $row, array_flip( $query['columns'] ) ), $details[ $row[ $query['id'] ] ] ?? array() ),
			);
		}
		return array(
			'total' => (int) $total,
			'items' => $items,
		);
	}

	/**
	 * Rows of the details table, by the record they belong to.
	 *
	 * @param array    $query Tidy query.
	 * @param string[] $ids   Record IDs.
	 * @return array<string,array[]>
	 */
	private static function details( $query, $ids ) {
		global $wpdb;
		$found = array();
		if ( empty( $query['details'] ) ) {
			return $found;
		}
		list( 'table' => $table, 'id' => $id, 'columns' => $names ) = $query['details'];
		$columns = array_values( array_unique( array_merge( array( $id ), $names ) ) );
		foreach ( array_chunk( $ids, 200 ) as $some ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- As in read().
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT ' . implode( ', ', array_fill( 0, count( $columns ), '%i' ) ) . ' FROM %i WHERE %i IN ( ' . implode( ', ', array_fill( 0, count( $some ), '%s' ) ) . ' ) LIMIT 20000',
					array_merge( $columns, array( $wpdb->prefix . $table, $id ), $some )
				),
				ARRAY_A
			);
			// phpcs:enable
			foreach ( (array) $rows as $row ) {
				$found[ $row[ $id ] ][] = array_intersect_key( $row, array_flip( $names ) );
			}
		}
		return $found;
	}

	/**
	 * What a record says, one value per line.
	 *
	 * @param array   $record  Columns of the record.
	 * @param array[] $details Its rows in the details table.
	 * @return string
	 */
	private static function as_text( $record, $details ) {
		if ( self::has_secret_name( preg_grep( self::NAME_COLUMN, array_keys( $record ) ) ? $record : array() ) ) {
			$record = array_diff_key( $record, array_flip( preg_grep( self::VALUE_COLUMN, array_keys( $record ) ) ) );
		}
		$values = array_map( array( __CLASS__, 'decode' ), $record );
		foreach ( $details as $i => $row ) {
			if ( self::has_secret_name( $row ) ) {
				continue;
			}
			// The name comes first, whichever order the columns were chosen in.
			$row = array_values( array_diff_key( $row, array_flip( preg_grep( self::VALUE_COLUMN, array_keys( $row ) ) ) ) + $row );
			if ( 2 === count( $row ) ) {
				// One row per field: its name, then its value.
				$name            = isset( $values[ $row[0] ] ) ? $row[0] . ' ' . ( $i + 1 ) : (string) $row[0];
				$values[ $name ] = self::decode( $row[1] );
			} else {
				$cells = array();
				foreach ( $row as $cell ) {
					$cells = array_merge( $cells, array_values( array_diff_key( Payload::flatten( array( 'cell' => self::decode( $cell ) ) ), array( '_labels' => 0 ) ) ) );
				}
				$values[ 'row ' . ( $i + 1 ) ] = implode( ', ', $cells );
			}
		}
		// Flattening leaves out passwords, tokens, card numbers and other secrets.
		$values = Payload::flatten( $values );
		unset( $values['_labels'] );
		$lines = array();
		foreach ( $values as $name => $value ) {
			$value = trim( wp_strip_all_tags( (string) $value ) );
			if ( '' !== $value ) {
				$lines[] = $name . ': ' . $value;
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Whether a row says that its value is a secret, such as a `meta_key` of `_api_key` or a `type` of `password`.
	 *
	 * @param array $row Cells by column.
	 * @return bool
	 */
	private static function has_secret_name( $row ) {
		foreach ( $row as $column => $cell ) {
			// Someone may write about passwords, so text with spaces only counts where names are kept.
			$is_name = preg_match( self::NAME_COLUMN, $column ) || ! preg_match( '/\s/', trim( (string) $cell ) );
			if ( $is_name && ! preg_match( self::VALUE_COLUMN, $column ) && preg_match( Payload::SECRET, trim( (string) $cell ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A stored value without PHP's own encoding of lists.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function decode( $value ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- No classes, so nothing can run.
		return is_serialized( $value ) ? @unserialize( $value, array( 'allowed_classes' => false ) ) : $value;
	}

	/**
	 * Tables of plugins, without the prefix.
	 *
	 * @return string[]
	 */
	public static function tables() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no API for this.
		$names = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		$names = array_map( static fn( $name ) => substr( $name, strlen( $wpdb->prefix ) ), $names );
		// Not $wpdb->tables(), since plugins add their own tables there.
		$class = get_class_vars( 'wpdb' );
		$core  = array_merge( $class['tables'], $class['old_tables'], $class['global_tables'], $class['ms_global_tables'] );
		return array_values(
			array_filter(
				$names,
				// On a network, a number starts the tables of another site.
				static fn( $name ) => ! in_array( $name, $core, true ) && ! preg_match( '/^\d+_/', $name ) && ! preg_match( self::PRIVATE_TABLES, $name ) && ! preg_match( Payload::SECRET, $name )
			)
		);
	}

	/**
	 * Columns of a table that may be read.
	 *
	 * @param string $table Table, without the prefix.
	 * @return array<string,string> Types keyed by name; empty when Flow cannot read the table.
	 */
	public static function columns( $table ) {
		global $wpdb;
		if ( ! in_array( $table, self::tables(), true ) ) {
			return array();
		}
		$columns = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no API for this.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $wpdb->prefix . $table ), ARRAY_A ) as $column ) {
			if ( ! preg_match( Payload::SECRET, $column['Field'] ) ) {
				$columns[ $column['Field'] ] = strtolower( $column['Type'] );
			}
		}
		return $columns;
	}
}
