<?php
/**
 * Finds where a plugin keeps what the site owner wants to collect.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

/**
 * Asks AI once, while a flow is set up. The step keeps the answer as plain settings, so a run needs no AI to collect.
 */
class Source_Finder {

	/**
	 * Settings of a collect_items step for a description.
	 *
	 * @param string $description What to collect.
	 * @return array|\WP_Error `config` and, as a check, `count` of all records.
	 */
	public static function find( $description ) {
		$description = mb_substr( trim( wp_strip_all_tags( $description ) ), 0, 500 );
		if ( '' === $description ) {
			return new \WP_Error( 'missing_description', __( 'Describe what to collect.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}
		$names = array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$pick  = AI::json(
			'Records to find: ' . $description,
			'A WordPress site keeps these records in one of the listed post types, or in database tables of a plugin. Pick up to 3 post types and up to 5 tables that may hold the records themselves, with the tables that hold their fields. Skip logs, statistics, drafts and definitions of forms. Pick none when nothing fits.',
			array(
				'post_types' => $names,
				'tables'     => $names,
			),
			array(
				'post_types' => array_column( Items::post_types(), 'label', 'value' ),
				'tables'     => Table_Query::tables(),
			)
		);
		if ( is_wp_error( $pick ) ) {
			return $pick;
		}

		$post_types = array();
		foreach ( array_slice( (array) ( $pick['post_types'] ?? array() ), 0, 3 ) as $type ) {
			if ( is_string( $type ) && post_type_exists( $type ) ) {
				$post_types[ $type ] = Items::meta_fields( $type );
			}
		}
		$tables = array();
		foreach ( array_slice( (array) ( $pick['tables'] ?? array() ), 0, 5 ) as $table ) {
			$columns = is_string( $table ) ? Table_Query::columns( $table ) : array();
			if ( $columns ) {
				$tables[ $table ] = $columns;
			}
		}

		$plugins = Items::installed_plugins();
		$data    = array_filter( compact( 'post_types', 'tables', 'plugins' ) );
		$sources = array_diff_key( Items::sources(), array_flip( array( 'custom', 'table' ) ) );
		$problem = '';
		for ( $try = 0; $try < 2; $try++ ) {
			$answer = AI::json(
				'Records to find: ' . $description,
				'Say where the records are. source is one of: ' . implode( ', ', array_keys( $sources ) ) . ' when that is exactly what is wanted; "custom" for a post type, with the meta_fields worth reading; "table" for a table; or "none" when nothing fits. For "table", query is JSON as text: ' . Table_Query::GUIDE . ' Use only listed names. Leave out spam and trash. Read what people wrote and what identifies the record, not IP addresses, browsers or internal numbers. plugin is the file, from the list of plugins, of the one that owns the data. Unused values are empty.' . ( $problem ? ' Your last answer failed: ' . $problem : '' ),
				array(
					'source'      => array(
						'type' => 'string',
						'enum' => array_merge( array_keys( $sources ), array( 'custom', 'table', 'none' ) ),
					),
					'post_type'   => array( 'type' => 'string' ),
					'meta_fields' => $names,
					'query'       => array( 'type' => 'string' ),
					'plugin'      => array( 'type' => 'string' ),
				),
				$data
			);
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			$source = (string) ( $answer['source'] ?? 'none' );
			if ( 'none' === $source ) {
				break;
			}
			$plugin = (string) ( $answer['plugin'] ?? '' );
			if ( 'table' === $source && ! isset( $plugins[ $plugin ] ) ) {
				$problem = 'plugin is not in the list.';
				continue;
			}
			$config = array(
				'source'      => $source,
				'plugin'      => in_array( $source, array( 'custom', 'table' ), true ) && isset( $plugins[ $plugin ] ) ? $plugin : '',
				'plugin_name' => in_array( $source, array( 'custom', 'table' ), true ) ? ( $plugins[ $plugin ] ?? '' ) : '',
				'description' => $description,
				'post_type'   => 'custom' === $source ? sanitize_key( $answer['post_type'] ?? '' ) : '',
				'meta_fields' => 'custom' === $source ? implode( ', ', array_intersect( (array) ( $answer['meta_fields'] ?? array() ), $post_types[ $answer['post_type'] ?? '' ] ?? array() ) ) : '',
				'query'       => 'table' === $source ? (string) wp_json_encode( Table_Query::tidy( $answer['query'] ?? '' ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '',
			);
			$off    = Items::problem( $config );
			if ( '' !== $off ) {
				return new \WP_Error( 'plugin_inactive', $off, array( 'status' => 409 ) );
			}
			$found = Items::collect( $config + array( 'period' => 'all' ), array() );
			if ( ! is_wp_error( $found ) ) {
				return array(
					'config' => $config,
					'count'  => $found['count'],
				);
			}
			$problem = $found->get_error_message();
		}
		return new \WP_Error( 'source_not_found', __( 'Could not find where this site keeps that. Name the plugin, or describe it in another way.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
	}
}
