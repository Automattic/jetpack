<?php
/**
 * Triggers for things WordPress.com knows about the site and does not tell it.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Flow\Catalog;
use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Scheduler;
use Automattic\Jetpack\Monitor\Monitor;
use Automattic\Jetpack\Protect_Status\Status;
use Automattic\Jetpack\Stats\WPCOM_Stats;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Asks every hour, only about what an enabled flow needs, and fires for what changed.
 *
 * @todo Have WordPress.com send these events to the site as they happen, then remove the hourly check.
 */
class Jetpack_Checks {

	const HOOK = 'jetpack_flow_check';

	const OPTION = 'jetpack_flow_checks';

	const THREATS  = 'jetpack_threat_found';
	const BACKUP   = 'jetpack_backup_failed';
	const DOWNTIME = 'site_recovered';
	const TRAFFIC  = 'stats_spike';

	/**
	 * Views in an hour below which a jump means little, however quiet the site is.
	 */
	const SPIKE_MIN_VIEWS = 30;

	/**
	 * How many times the usual views make a spike.
	 */
	const SPIKE_TIMES = 3;

	/**
	 * Hook up the check, and make one as soon as a flow is turned on, for a starting point.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'check' ) );
		add_action(
			'save_post_' . Flow_Post_Type::POST_TYPE,
			static function ( $id, $post ) {
				if ( 'publish' === $post->post_status && ! Scheduler::next( self::HOOK ) ) {
					Scheduler::once( time(), self::HOOK );
				}
			},
			10,
			2
		);
	}

	/**
	 * Catalog entries.
	 *
	 * @return array<string,array>
	 */
	public static function catalog() {
		return array(
			self::THREATS  => array(
				'label'       => __( 'Security threat found', 'jetpack-flow-pkg' ),
				'description' => __( 'Jetpack Scan or Protect finds something new. Threats found together start one run. Checked hourly.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'tokens'      => array( 'threats', 'threat_count', 'severity' ),
			) + Catalog::jetpack_feature( Status::class ),
			self::BACKUP   => array(
				'label'       => __( 'Backup failed', 'jetpack-flow-pkg' ),
				'description' => __( 'Jetpack Backup could not back up the site. Runs once until a backup works again. Needs Jetpack Backup. Checked hourly.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'tokens'      => array( 'reason', 'backup_status', 'started' ),
			) + Catalog::jetpack_feature( 'Jetpack' ),
			self::DOWNTIME => array(
				'label'       => __( 'Site was down', 'jetpack-flow-pkg' ),
				'description' => __( 'Jetpack noticed that the site went down. Runs once the site can answer again. Checked hourly.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'tokens'      => array( 'site_url', 'went_down_at' ),
			) + Catalog::jetpack_feature( Monitor::class, 'monitor', __( 'Downtime Monitoring turned on in Jetpack', 'jetpack-flow-pkg' ) ),
			self::TRAFFIC  => array(
				'label'       => __( 'Traffic spike', 'jetpack-flow-pkg' ),
				'description' => __( 'Jetpack Stats counts at least three times the usual views in an hour. Runs at most once a day. Checked hourly.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'tokens'      => array( 'site_url', 'views', 'usual_views', 'times_usual', 'post_title', 'post_url', 'post_views' ),
			) + Catalog::jetpack_feature( WPCOM_Stats::class, 'stats', __( 'Jetpack Stats turned on', 'jetpack-flow-pkg' ) ),
		);
	}

	/**
	 * Make every check that an enabled flow needs.
	 *
	 * @return void
	 */
	public static function check() {
		Jetpack_Payments::check();

		$checks = array(
			self::THREATS  => array( __CLASS__, 'check_threats' ),
			self::BACKUP   => array( __CLASS__, 'check_backups' ),
			self::DOWNTIME => array( __CLASS__, 'check_downtime' ),
			self::TRAFFIC  => array( __CLASS__, 'check_traffic' ),
		);
		foreach ( $checks as $trigger => $check ) {
			if ( Flow_Store::enabled_for( $trigger ) ) {
				call_user_func( $check );
			} else {
				// Otherwise turning a flow on later would run it for everything since.
				self::remember( $trigger, null );
			}
		}
	}

	/**
	 * Read the threats Scan or Protect knows of.
	 *
	 * @return void
	 */
	private static function check_threats() {
		if ( class_exists( Status::class ) ) {
			self::compare_threats( Status::get_status() );
		}
	}

	/**
	 * Fire for threats that were not there last time.
	 *
	 * @param object $status Status_Model.
	 * @return void
	 */
	public static function compare_threats( $status ) {
		if ( ! empty( $status->error ) || empty( $status->last_checked ) || in_array( $status->status, array( 'unavailable', 'disabled' ), true ) ) {
			return;
		}

		$threats = array();
		foreach ( (array) $status->threats as $threat ) {
			if ( ! in_array( $threat->status, array( 'fixed', 'ignored' ), true ) ) {
				$threats[ (string) ( $threat->id ?? $threat->title ) ] = $threat;
			}
		}

		$seen = self::recall( self::THREATS );
		$now  = array_map( 'strval', array_keys( $threats ) );
		// Until a scan is done, a missing threat does not mean it is gone.
		self::remember( self::THREATS, 'idle' === $status->status ? $now : array_values( array_unique( array_merge( (array) $seen, $now ) ) ) );
		$new = is_array( $seen ) ? array_diff_key( $threats, array_flip( $seen ) ) : array();
		if ( $new ) {
			Engine::fire(
				self::THREATS,
				array(
					'threats'      => implode( "\n", array_map( static fn( $threat ) => (string) $threat->title, $new ) ),
					'threat_count' => count( $new ),
					'severity'     => max( array_map( static fn( $threat ) => (int) $threat->severity, $new ) ),
				)
			);
		}
	}

	/**
	 * Read the most recent backups.
	 *
	 * @return void
	 */
	private static function check_backups() {
		$response = Client::wpcom_json_api_request_as_blog( sprintf( '/sites/%d/rewind/backups', Manager::get_site_id( true ) ), '2', array( 'timeout' => 15 ), null, 'wpcom' );
		$rows     = 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
		if ( is_array( $rows ) ) {
			self::compare_backups( $rows );
		}
	}

	/**
	 * Fire when the newest finished attempt failed, and the one before the last check did not.
	 *
	 * @param array[] $rows Attempts as WordPress.com sends them, newest first.
	 * @return void
	 */
	public static function compare_backups( $rows ) {
		$reasons = array(
			'error'                 => __( 'Something went wrong during the backup.', 'jetpack-flow-pkg' ),
			'not-accessible'        => __( 'Jetpack could not reach the site.', 'jetpack-flow-pkg' ),
			'no-credentials'        => __( 'Jetpack has no server credentials for the site.', 'jetpack-flow-pkg' ),
			'no-credentials-atomic' => __( 'Jetpack has no server credentials for the site.', 'jetpack-flow-pkg' ),
			'credential-error'      => __( 'The server credentials do not work.', 'jetpack-flow-pkg' ),
			'http-only-error'       => __( 'The server credentials do not work.', 'jetpack-flow-pkg' ),
		);
		foreach ( $rows as $row ) {
			$status = (string) ( $row['status'] ?? '' );
			if ( empty( $row['is_backup'] ) || ( 'finished' !== $status && ! isset( $reasons[ $status ] ) ) ) {
				// Scans share the list, and an attempt that is running or will be retried has no result yet.
				continue;
			}
			$failed_before = 'failed' === self::recall( self::BACKUP );
			self::remember( self::BACKUP, 'finished' === $status ? 'finished' : 'failed' );
			if ( 'finished' !== $status && ! $failed_before ) {
				Engine::fire(
					self::BACKUP,
					array(
						'reason'        => $reasons[ $status ],
						'backup_status' => $status,
						'started'       => (string) ( $row['started'] ?? '' ),
					)
				);
			}
			return;
		}
	}

	/**
	 * Read when the site last went down.
	 *
	 * @return void
	 */
	private static function check_downtime() {
		$last = class_exists( Monitor::class ) ? Monitor::get_last_downtime() : null;
		if ( is_string( $last ) ) {
			self::compare_downtime( $last );
		}
	}

	/**
	 * Fire when the site went down since the last check.
	 *
	 * @param string $last When the site last went down, or an empty string for never.
	 * @return void
	 */
	public static function compare_downtime( $last ) {
		$before = self::recall( self::DOWNTIME );
		self::remember( self::DOWNTIME, $last );
		if ( null !== $before && $before !== $last && strtotime( $last ) > (int) strtotime( $before ) ) {
			Engine::fire( self::DOWNTIME, array( 'went_down_at' => $last ) );
		}
	}

	/**
	 * Read a week of hourly views, unless a spike already ran today.
	 *
	 * @return void
	 */
	private static function check_traffic() {
		if ( ! class_exists( WPCOM_Stats::class ) || time() - (int) self::recall( self::TRAFFIC ) < DAY_IN_SECONDS ) {
			return;
		}
		$stats  = new WPCOM_Stats();
		$visits = $stats->get_visits(
			array(
				'unit'        => 'hour',
				'quantity'    => 7 * 24 + 1,
				'stat_fields' => 'views',
			)
		);
		$spike  = is_wp_error( $visits ) ? null : self::find_spike( (array) ( $visits['data'] ?? array() ) );
		if ( ! $spike ) {
			return;
		}
		self::remember( self::TRAFFIC, time() );

		$top  = $stats->get_top_posts(
			array(
				'period' => 'day',
				'num'    => 1,
				'max'    => 1,
			)
		);
		$days = is_wp_error( $top ) ? array() : array_values( (array) ( $top['days'] ?? array() ) );
		$post = $days[0]['postviews'][0] ?? array();
		Engine::fire(
			self::TRAFFIC,
			$spike + array(
				'post_title' => html_entity_decode( (string) ( $post['title'] ?? '' ), ENT_QUOTES, 'UTF-8' ),
				'post_url'   => (string) ( $post['href'] ?? '' ),
				'post_views' => (int) ( $post['views'] ?? 0 ),
			)
		);
	}

	/**
	 * Compare the last two hours with the hours before them.
	 *
	 * @param array[] $hours Pairs of time and views, oldest first. The last hour is still running.
	 * @return array{views:int,usual_views:int,times_usual:float}|null Null when there is no spike.
	 */
	public static function find_spike( $hours ) {
		$views = array_map( 'intval', array_column( $hours, 1 ) );
		$now   = array_splice( $views, -2 );
		if ( count( $views ) < 24 ) {
			return null;
		}

		$best = null;
		foreach ( $now as $index => $count ) {
			// The same hour on earlier days, so a daily rush hour is not a spike.
			$same = array();
			for ( $hour = count( $views ) + $index - 24; $hour >= 0; $hour -= 24 ) {
				$same[] = $views[ $hour ] ?? 0;
			}
			$usual = max( array_sum( $views ) / count( $views ), $same ? array_sum( $same ) / count( $same ) : 0 );
			if ( $count >= self::SPIKE_MIN_VIEWS && $count >= self::SPIKE_TIMES * $usual && $count > ( $best['views'] ?? 0 ) ) {
				$best = array(
					'views'       => $count,
					'usual_views' => (int) round( $usual ),
					'times_usual' => round( $count / max( 1, $usual ), 1 ),
				);
			}
		}
		return $best;
	}

	/**
	 * What a check saw last time.
	 *
	 * @param string $trigger Trigger ID.
	 * @return mixed Null when this is the first check.
	 */
	private static function recall( $trigger ) {
		return ( (array) get_option( self::OPTION, array() ) )[ $trigger ] ?? null;
	}

	/**
	 * Save what a check saw. Always done before firing, so a check that is cut off does not repeat events.
	 *
	 * @param string $trigger Trigger ID.
	 * @param mixed  $state   State, or null to forget it.
	 * @return void
	 */
	private static function remember( $trigger, $state ) {
		$states = (array) get_option( self::OPTION, array() );
		if ( null === $state ) {
			unset( $states[ $trigger ] );
		} else {
			$states[ $trigger ] = $state;
		}
		update_option( self::OPTION, $states, false );
	}
}
