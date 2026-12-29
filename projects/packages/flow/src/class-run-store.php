<?php
/**
 * Storage for flow runs: both the queue and the log.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Custom_Triggers;
use Automattic\Jetpack\Flow\Triggers\Subjects;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Saves each run as a private post whose status is the state of the run.
 *
 * The data is `{ trigger, steps, payload, untrusted, picked, chain, next, retries, log, collected, waited }`; steps are copied so later edits cannot change a run.
 * The payload leaves out what Subjects can look up, and is emptied once a run succeeds.
 */
class Run_Store {

	const POST_TYPE = 'jetpack_flow_run';
	const META_DATA = '_jetpack_flow_run';

	/**
	 * What a run is about, such as `order:421`. Unlike the payload, it stays until the run is deleted.
	 */
	const META_ABOUT = '_jetpack_flow_about';

	const QUEUED    = 'flow-queued';
	const WAITING   = 'flow-waiting';
	const RUNNING   = 'flow-running';
	const SUCCEEDED = 'flow-succeeded';
	const FAILED    = 'flow-failed';
	const CANCELLED = 'flow-cancelled';

	const STATUSES = array( self::QUEUED, self::WAITING, self::RUNNING, self::SUCCEEDED, self::FAILED, self::CANCELLED );

	/**
	 * Register the private post type and its statuses. Runs hold personal data, so they stay out of export files.
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'        => __( 'Flow runs', 'jetpack-flow-pkg' ),
				'public'       => false,
				'show_in_rest' => false,
				'supports'     => array( 'title' ),
				'rewrite'      => false,
				'query_var'    => false,
			) + Permissions::post_type_args()
		);
		foreach ( self::STATUSES as $status ) {
			register_post_status( $status, array( 'internal' => true ) );
		}
	}

	/**
	 * Save a queued run.
	 *
	 * @param array  $flow    The flow.
	 * @param string $trigger Trigger ID.
	 * @param array  $payload Token values.
	 * @param int[]  $chain   IDs of the flows that led to this run, this one included.
	 * @return int|\WP_Error Run ID.
	 */
	public static function create( $flow, $trigger, $payload, $chain ) {
		$about = Subjects::of( $trigger, $payload );
		$post  = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => self::QUEUED,
			'post_parent' => $flow['id'],
			'post_author' => $flow['owner'],
			'post_title'  => wp_slash( $flow['name'] ),
			'meta_input'  => array(
				self::META_DATA => self::encode(
					array(
						'trigger'   => $trigger,
						'steps'     => $flow['steps'],
						'payload'   => $payload,
						'untrusted' => array(),
						'picked'    => array(),
						'chain'     => $chain,
						'next'      => 0,
						'retries'   => 0,
						'log'       => array(),
						'collected' => array(),
						'waited'    => 0,
						'clock'     => 0,
					)
				),
			) + ( $about ? array( self::META_ABOUT => $about['kind'] . ':' . $about['id'] ) : array() ),
		);
		return Custom_Triggers::quietly( static fn() => wp_insert_post( $post, true ) );
	}

	/**
	 * One run.
	 *
	 * @param int $id Run ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post && self::POST_TYPE === $post->post_type ? self::from_post( $post ) : null;
	}

	/**
	 * Schema of the filters that search() takes, for the REST API and AI apps.
	 *
	 * @return array<string,array>
	 */
	public static function filters() {
		return array(
			'flow_id'  => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'status'   => array(
				'type'  => 'array',
				'items' => array(
					'type' => 'string',
					'enum' => array_map( array( __CLASS__, 'short_status' ), self::STATUSES ),
				),
			),
			'after'    => array(
				'type'        => 'string',
				'format'      => 'date-time',
				'description' => 'Only runs that started at this time or later.',
			),
			'before'   => array(
				'type'        => 'string',
				'format'      => 'date-time',
				'description' => 'Only runs that started at this time or earlier.',
			),
			'search'   => array(
				'type'        => 'string',
				'description' => 'Text in the name of the flow.',
			),
			'about'    => array(
				'type'        => 'string',
				'pattern'     => '^(' . implode( '|', array_keys( Subjects::IDS ) ) . '):[0-9]+$',
				'description' => 'Only runs about this, such as order:421.',
			),
			'order'    => array(
				'type'    => 'string',
				'enum'    => array( 'asc', 'desc' ),
				'default' => 'desc',
			),
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => 10,
			),
		);
	}

	/**
	 * The log: summaries of the runs that match.
	 *
	 * @param array $filters Values for filters().
	 * @return array{runs:array[],total:int}
	 */
	public static function search( $filters ) {
		$dates = array();
		foreach ( array( 'after', 'before' ) as $side ) {
			if ( ! empty( $filters[ $side ] ) ) {
				$dates[ $side ] = gmdate( 'Y-m-d H:i:s', (int) strtotime( $filters[ $side ] ) );
			}
		}
		$query = new \WP_Query(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => empty( $filters['status'] ) ? self::STATUSES : array_map( static fn( $status ) => 'flow-' . $status, (array) $filters['status'] ),
				'post_parent'      => empty( $filters['flow_id'] ) ? '' : (int) $filters['flow_id'],
				's'                => (string) ( $filters['search'] ?? '' ),
				'search_columns'   => array( 'post_title' ),
				'date_query'       => $dates ? array(
					$dates + array(
						'column'    => 'post_date_gmt',
						'inclusive' => true,
					),
				) : array(),
				'orderby'          => 'ID',
				'order'            => 'asc' === ( $filters['order'] ?? '' ) ? 'ASC' : 'DESC',
				'paged'            => max( 1, (int) ( $filters['page'] ?? 1 ) ),
				'posts_per_page'   => min( 100, max( 1, (int) ( $filters['per_page'] ?? 10 ) ) ),
				'suppress_filters' => true,
			) + ( empty( $filters['about'] ) ? array() : array(
				'meta_key'   => self::META_ABOUT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs are deleted after a month.
				'meta_value' => (string) $filters['about'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			) )
		);
		return array(
			'runs'  => array_map( static fn( $post ) => self::summary( self::from_post( $post ) ), $query->posts ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Status without its prefix.
	 *
	 * @param string $status Post status.
	 * @return string
	 */
	private static function short_status( $status ) {
		return str_replace( 'flow-', '', $status );
	}

	/**
	 * A run without the data it carried, which is about visitors. What it was about is only an ID.
	 *
	 * @param array $run Run.
	 * @return array
	 */
	public static function summary( $run ) {
		$run['trigger'] = $run['data']['trigger'];
		$run['log']     = $run['data']['log'];
		$run['status']  = self::short_status( $run['status'] );
		unset( $run['data'] );
		return $run;
	}

	/**
	 * Runs, newest first.
	 *
	 * @param array $args Extra get_posts() arguments.
	 * @return array[]
	 */
	public static function query( $args = array() ) {
		$posts = get_posts(
			array_merge(
				array(
					'post_type'        => self::POST_TYPE,
					'post_status'      => self::STATUSES,
					'posts_per_page'   => 50,
					'orderby'          => 'ID',
					'order'            => 'DESC',
					'suppress_filters' => true,
				),
				$args
			)
		);
		return array_map( array( __CLASS__, 'from_post' ), $posts );
	}

	/**
	 * Take a queued run, or one whose wait is over. The conditional update lets only one process win.
	 *
	 * @param int $id Run ID.
	 * @return bool
	 */
	public static function claim( $id ) {
		return self::move( $id, self::QUEUED, self::RUNNING ) || self::move( $id, self::WAITING, self::RUNNING );
	}

	/**
	 * Waiting runs that go on before a time.
	 *
	 * @param int $before Timestamp.
	 * @return array<int,int> When each goes on, by run ID.
	 */
	public static function due( $before ) {
		$posts = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => self::WAITING,
				'posts_per_page'         => -1,
				'suppress_filters'       => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'date_query'             => array(
					array(
						'column' => 'post_modified_gmt',
						'before' => gmdate( 'Y-m-d H:i:s', $before ),
					),
				),
			)
		);
		return array_map( static fn( $post ) => (int) strtotime( $post->post_modified_gmt . ' UTC' ), array_column( $posts, null, 'ID' ) );
	}

	/**
	 * Change the status, but only from the expected one.
	 *
	 * @param int    $id   Run ID.
	 * @param string $from Expected status.
	 * @param string $to   New status.
	 * @param int    $time Modified time; the future one of a waiting run is when it goes on. Defaults to now.
	 * @return bool
	 */
	public static function move( $id, $from, $to, $time = 0 ) {
		global $wpdb;
		$gmt = gmdate( 'Y-m-d H:i:s', $time ? $time : time() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- wp_update_post() cannot update conditionally.
		$changed = $wpdb->update(
			$wpdb->posts,
			array(
				'post_status'       => $to,
				'post_modified'     => get_date_from_gmt( $gmt ),
				'post_modified_gmt' => $gmt,
			),
			array(
				'ID'          => $id,
				'post_type'   => self::POST_TYPE,
				'post_status' => $from,
			)
		);
		Custom_Triggers::quietly( static fn() => clean_post_cache( $id ) );
		return 1 === $changed;
	}

	/**
	 * Save progress.
	 *
	 * @param int   $id   Run ID.
	 * @param array $data Run data.
	 * @return void
	 */
	public static function save_data( $id, $data ) {
		Custom_Triggers::quietly( static fn() => update_post_meta( $id, self::META_DATA, self::encode( $data ) ) );
	}

	/**
	 * Convert a post to the run shape.
	 *
	 * @param \WP_Post $post Run post.
	 * @return array
	 */
	private static function from_post( $post ) {
		$data = json_decode( (string) get_post_meta( $post->ID, self::META_DATA, true ), true );
		return array(
			'id'       => $post->ID,
			'flow_id'  => $post->post_parent,
			'name'     => $post->post_title,
			'owner'    => (int) $post->post_author,
			'status'   => $post->post_status,
			'about'    => (string) get_post_meta( $post->ID, self::META_ABOUT, true ),
			'created'  => (string) get_post_time( 'c', true, $post ),
			'modified' => (string) get_post_modified_time( 'c', true, $post ),
			'data'     => array_merge(
				array(
					'trigger'   => '',
					'steps'     => array(),
					'payload'   => array(),
					'untrusted' => array(),
					'picked'    => array(),
					'chain'     => array(),
					'next'      => 0,
					'retries'   => 0,
					'log'       => array(),
					'collected' => array(),
					'waited'    => 0,
					'clock'     => 0,
				),
				is_array( $data ) ? $data : array()
			),
		);
	}

	/**
	 * Encode run data for post meta.
	 *
	 * @param array $data Run data.
	 * @return string
	 */
	private static function encode( $data ) {
		return wp_slash( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );
	}
}
