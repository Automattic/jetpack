<?php
/**
 * Runs flows in the background through Action Scheduler.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Subjects;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Queues runs, executes their steps, pauses them, and retries temporary failures.
 */
class Runner {

	const HOOK_RUN         = 'jetpack_flow_run';
	const HOOK_MAINTENANCE = 'jetpack_flow_maintenance';

	/**
	 * Carries the flow chain on requests to this site, so a flow that calls its own webhook URL is caught.
	 */
	const CHAIN_HEADER = 'X-Jetpack-Flow-Chain';

	/**
	 * Seconds to wait before each retry of a step.
	 */
	const RETRY_DELAYS = array( MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS );

	/**
	 * A run with no progress for this long was cut off, for example by a PHP timeout.
	 */
	const STALE_AFTER = 15 * MINUTE_IN_SECONDS;

	/**
	 * How far ahead maintain() replaces the lost jobs of waiting runs, so that they still go on in time.
	 */
	const PLAN_AHEAD = 2 * HOUR_IN_SECONDS;

	/**
	 * Seconds in each unit of a wait step.
	 */
	const WAIT_UNITS = array(
		'minutes' => MINUTE_IN_SECONDS,
		'hours'   => HOUR_IN_SECONDS,
		'days'    => DAY_IN_SECONDS,
	);

	/**
	 * Flow IDs leading to the run in progress; empty outside a run.
	 *
	 * @var int[]
	 */
	private static $chain = array();

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK_RUN, array( __CLASS__, 'run' ) );
		add_action( self::HOOK_MAINTENANCE, array( __CLASS__, 'maintain' ) );
		// Every minute or so, which spares visitors the query.
		add_action( 'action_scheduler_before_process_queue', array( __CLASS__, 'schedule' ), 10, 0 );
	}

	/**
	 * Schedule maintenance once.
	 *
	 * @return void
	 */
	public static function schedule() {
		Scheduler::every( HOUR_IN_SECONDS, self::HOOK_MAINTENANCE );
	}

	/**
	 * Queue a flow, unless it is already part of the chain that triggered it.
	 *
	 * @param array      $flow    The flow.
	 * @param string     $trigger Trigger ID.
	 * @param array      $payload Token values.
	 * @param int[]|null $chain   Flow IDs that led here; defaults to the run in progress.
	 * @return int|\WP_Error|null Run ID, or null when skipped as a loop.
	 */
	public static function queue( $flow, $trigger, $payload, $chain = null ) {
		$chain ??= self::$chain;
		if ( in_array( $flow['id'], $chain, true ) ) {
			return null;
		}

		// Only a step may give a value with a dot in its name, or outside data could pose as a decision.
		$payload = array_filter( $payload, static fn( $name ) => false === strpos( (string) $name, '.' ), ARRAY_FILTER_USE_KEY );

		$run_id = Run_Store::create( $flow, $trigger, self::without_copies( $trigger, $payload ), array_merge( $chain, array( $flow['id'] ) ) );
		if ( is_wp_error( $run_id ) ) {
			return $run_id;
		}

		Scheduler::once( time(), self::HOOK_RUN, array( $run_id ) );
		Scheduler::start_queue();
		return $run_id;
	}

	/**
	 * Flow IDs leading to the run in progress, and the flow it runs.
	 *
	 * @return int[] Empty outside a run.
	 */
	public static function chain() {
		return self::$chain;
	}

	/**
	 * Read the flow chain from an inbound request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return int[]
	 */
	public static function chain_from_request( $request ) {
		return array_values( array_filter( array_map( 'intval', explode( ',', (string) $request->get_header( self::CHAIN_HEADER ) ) ) ) );
	}

	/**
	 * Add the flow chain to requests the run makes to this site.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  URL.
	 * @return array
	 */
	public static function add_chain_header( $args, $url ) {
		if ( self::$chain && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$args['headers']                       = is_array( $args['headers'] ?? null ) ? $args['headers'] : array();
			$args['headers'][ self::CHAIN_HEADER ] = implode( ',', self::$chain );
		}
		return $args;
	}

	/**
	 * Execute a queued run, starting at its next unfinished step.
	 *
	 * @param int $run_id Run ID.
	 * @return void
	 */
	public static function run( $run_id ) {
		$run_id = (int) $run_id;
		if ( ! Run_Store::claim( $run_id ) ) {
			return;
		}

		$run = Run_Store::get( $run_id );
		if ( ! $run ) {
			return;
		}
		$flow = Flow_Store::get( $run['flow_id'] );
		if ( ! $flow || ! $flow['enabled'] ) {
			Run_Store::move( $run_id, Run_Store::RUNNING, Run_Store::CANCELLED );
			return;
		}
		if ( ! $run['owner'] || ! user_can( $run['owner'], 'manage_options' ) ) {
			self::fail( $run, $flow, new \WP_Error( 'owner_missing', __( 'The person who last saved this flow can no longer manage it. Save it again to run it as you.', 'jetpack-flow-pkg' ) ) );
			return;
		}

		$previous_user  = get_current_user_id();
		$previous_chain = self::$chain;
		self::$chain    = $run['data']['chain'];
		add_filter( 'http_request_args', array( __CLASS__, 'add_chain_header' ), 10, 2 );
		wp_set_current_user( 0 );

		try {
			self::run_steps( $run, $flow );
		} finally {
			wp_set_current_user( $previous_user );
			remove_filter( 'http_request_args', array( __CLASS__, 'add_chain_header' ), 10 );
			self::$chain = $previous_chain;
		}
	}

	/**
	 * Give the values a step made to the steps after it, and note which ones another service wrote.
	 *
	 * @param array $data   Run data.
	 * @param array $step   Step.
	 * @param array $values Values it made.
	 * @return array Run data.
	 */
	private static function keep_outputs( $data, $step, $values ) {
		$own = in_array( $step['type'], Engine::OWN_ACTIONS, true );
		// Another service's `email` must not pass for the visitor's.
		$given = $own || ! $values ? array() : array_diff( Catalog::trigger_tokens( array( $data['trigger'] ) ), $data['untrusted'] );
		foreach ( $values as $name => $value ) {
			$names = empty( $step['name'] ) ? array() : array( $step['name'] . '.' . $name );
			if ( 'decide' !== $step['type'] && ! ( isset( $data['payload'][ $name ] ) && in_array( $name, $given, true ) ) ) {
				$names[] = $name;
			}
			$data['payload']   = array_replace( $data['payload'], array_fill_keys( $names, $value ) );
			$data['untrusted'] = $own ? array_diff( $data['untrusted'], $names ) : array_merge( $data['untrusted'], $names );
		}
		$data['untrusted'] = array_values( array_unique( $data['untrusted'] ) );
		if ( Post_Picker::ACTION === $step['type'] ) {
			$data['picked'] = array_keys( $values );
		}
		return $data;
	}

	/**
	 * Run the remaining steps, stopping at the first failure.
	 *
	 * @param array $run  Run.
	 * @param array $flow The flow.
	 * @return void
	 */
	private static function run_steps( $run, $flow ) {
		$steps       = $run['data']['steps'];
		$collected   = $run['data']['collected'];
		$run['data'] = self::resume( $run['data'] );
		self::save( $run );
		while ( isset( $steps[ $run['data']['next'] ] ) ) {
			$step  = $steps[ $run['data']['next'] ];
			$unmet = Conditions::unmet( $step['only_if'] ?? array(), $run['data']['payload'], $run['data']['clock'] );
			if ( $unmet ) {
				$stops                = 'continue_if' === $step['type'];
				$run['data']['log'][] = array( 'message' => Conditions::describe( $unmet ) ) + self::log_entry( $step, $stops ? 'stopped' : 'skipped' );
				$run['data']['next']  = $stops ? count( $steps ) : $run['data']['next'] + 1;
				self::save( $run );
				continue;
			}
			try {
				$result = Engine::run_step( $step, $run['data']['payload'], $run['owner'], self::window( $run, $step ), $run['data']['untrusted'] );
			} catch ( \Throwable $e ) {
				$result = new \WP_Error( 'step_crashed', $e->getMessage() );
			}

			if ( is_wp_error( $result ) && Post_Picker::NOTHING === $result->get_error_code() ) {
				$run['data']['log'][] = self::log_entry( $step, 'stopped', $result );
				$run['data']['next']  = count( $steps );
				self::save( $run );
				continue;
			}

			if ( is_wp_error( $result ) ) {
				$delay = self::is_temporary( $result ) ? ( self::RETRY_DELAYS[ $run['data']['retries'] ] ?? null ) : null;
				if ( null === $delay ) {
					self::fail( $run, $flow, $result, $step );
					return;
				}
				$run['data']['log'][] = self::log_entry( $step, 'retrying', $result );
				++$run['data']['retries'];
				self::save( $run );
				Run_Store::move( $run['id'], Run_Store::RUNNING, Run_Store::QUEUED );
				Scheduler::once( time() + $delay, self::HOOK_RUN, array( $run['id'] ) );
				return;
			}

			if ( 'wait' === $step['type'] ) {
				self::wait( $run, $step );
				return;
			}

			if ( 'collect_items' === $step['type'] ) {
				$collected[ $step['id'] ] = (int) $result[ Items::TOKEN ]['until'];
				$run['data']              = array_merge( $run['data'], array( 'collected' => $collected ) );
			}
			$run['data']            = self::keep_outputs( $run['data'], $step, (array) $result );
			$run['data']['log'][]   = ( Post_Picker::ACTION === $step['type'] ? array( 'message' => Post_Picker::describe( $result ) ) : array() )
				+ self::log_entry( $step, 'succeeded' ) + ( 'decide' === $step['type'] ? array( 'answers' => $result ) : array() );
			$run['data']['retries'] = 0;
			++$run['data']['next'];
			self::save( $run );
			// Refreshes the modified time, which is how maintain() tells slow runs from dead ones.
			Run_Store::move( $run['id'], Run_Store::RUNNING, Run_Store::RUNNING );
		}
		// Only now, so that the next run picks up what a failed one collected.
		self::keep_collected( $run );
		// It is about visitors, and only a run that failed still needs it, to find out why.
		$run['data'] = array_merge( $run['data'], array_fill_keys( array( 'payload', 'untrusted' ), array() ) );
		self::save( $run );
		Run_Store::move( $run['id'], Run_Store::RUNNING, Run_Store::SUCCEEDED );
	}

	/**
	 * Get a run ready to go on, with values as they are now.
	 *
	 * @param array $data Run data.
	 * @return array Run data, with no steps left if the run should end.
	 */
	private static function resume( $data ) {
		$payload    = self::load( $data );
		$last       = count( $data['log'] ) - 1;
		$has_waited = 'waiting' === ( $data['log'][ $last ]['status'] ?? '' );
		if ( $has_waited ) {
			$data['log'][ $last ]['status'] = 'succeeded';
		}
		// Steps for the day and for the night must go by the same time, however long a step or its retries take.
		if ( $has_waited || ! $data['log'] || ! $data['clock'] ) {
			$data['clock'] = time();
		}
		if ( null !== $payload ) {
			$data['payload'] = $payload;
			return $has_waited ? self::check_again( $data ) : $data;
		}
		if ( isset( $data['steps'][ $data['next'] ] ) ) {
			$data['log'][] = array( 'message' => __( 'What this run was about is gone from the site.', 'jetpack-flow-pkg' ) ) + self::log_entry( $data['steps'][ $data['next'] ], 'stopped' );
			$data['next']  = count( $data['steps'] );
		}
		return $data;
	}

	/**
	 * Values for the steps: what the run stored, and what it is about as that is now.
	 *
	 * @param array $data Run data.
	 * @return array|null Null when what the run is about is gone.
	 */
	private static function load( $data ) {
		$trigger = $data['trigger'];
		$payload = $data['payload'];
		$about   = Subjects::of( $trigger, $payload );
		$is_new  = ! $data['log'];
		if ( ! $about && ! $is_new ) {
			return $payload;
		}
		$fresh = $about ? Subjects::read( $about['kind'], $about['id'] ) : array();
		if ( null === $fresh ) {
			return null;
		}
		$untrusted = array_flip( $data['untrusted'] );
		$source    = array_merge( $payload, array_diff_key( $fresh, $untrusted ) );
		if ( ! $is_new ) {
			// Standard fields are found among what the trigger gave, not what steps made since.
			$source = array_diff_key( array_intersect_key( $source, $fresh + array_flip( Catalog::trigger_tokens( array( $trigger ) ) ) ), $untrusted );
		}
		// Only a step may select items, or outside data could make a flow read the site's content.
		$found = Items::remove_selections( Triggers\Normalizer::normalize( $trigger, $source, $data['steps'] ) );
		// A trigger about a comment also gives its post, which must not replace the picked one.
		return $is_new ? $found : array_replace( $payload, array_diff_key( $found, $untrusted, array_flip( $data['picked'] ) ) );
	}

	/**
	 * Save a run, without what can be read again.
	 *
	 * @param array $run Run.
	 * @return void
	 */
	private static function save( $run ) {
		$run['data']['payload'] = self::without_copies( $run['data']['trigger'], $run['data']['payload'], array_merge( $run['data']['untrusted'], $run['data']['picked'] ) );
		Run_Store::save_data( $run['id'], $run['data'] );
	}

	/**
	 * Values without those that load() finds again, so that a run keeps little personal data and none that is out of date.
	 *
	 * @param string   $trigger Trigger ID.
	 * @param array    $payload Values.
	 * @param string[] $kept    Names of values that steps gave, which load() cannot find.
	 * @return array
	 */
	private static function without_copies( $trigger, $payload, $kept = array() ) {
		$about = Subjects::of( $trigger, $payload );
		return $about ? array_diff_key( $payload, array_flip( array_diff( self::read_again( $about['kind'] ), $kept ) ) ) : $payload;
	}

	/**
	 * Names of the values that load() finds again.
	 *
	 * @param string $kind What a run is about.
	 * @return string[]
	 */
	private static function read_again( $kind ) {
		return array_merge( Subjects::VALUES[ $kind ], Triggers\Normalizer::tokens() );
	}

	/**
	 * After a wait, end the run if a `continue_if` before the wait no longer holds.
	 *
	 * @param array $data Run data.
	 * @return array Run data.
	 */
	private static function check_again( $data ) {
		$about = Subjects::of( $data['trigger'], $data['payload'] );
		// Other values did not change, or a later step gave them and the rule was not about that.
		$names = $about ? array_diff( self::read_again( $about['kind'] ), $data['untrusted'], $data['picked'] ) : array();
		foreach ( array_slice( $data['steps'], 0, $data['next'] ) as $step ) {
			$rules = array_filter( 'continue_if' === $step['type'] ? $step['only_if'] ?? array() : array(), static fn( $rule ) => in_array( $rule['value'], $names, true ) );
			$unmet = Conditions::unmet( $rules, $data['payload'] );
			if ( $unmet ) {
				$data['log'][] = array( 'message' => Conditions::describe( $unmet ) ) + self::log_entry( $step, 'stopped' );
				$data['next']  = count( $data['steps'] );
				break;
			}
		}
		return $data;
	}

	/**
	 * Pause a run at a wait step.
	 *
	 * @param array $run  Run.
	 * @param array $step The wait step.
	 * @return void
	 */
	private static function wait( $run, $step ) {
		$until = time() + (int) $step['config']['amount'] * self::WAIT_UNITS[ $step['config']['unit'] ];
		// The flow may start again before this run goes on, and must not collect the same items.
		self::keep_collected( $run );

		/* translators: %s: date and time. */
		$message = sprintf( __( 'Until %s', 'jetpack-flow-pkg' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $until ) );

		$run['data']['log'][]   = array( 'message' => $message ) + self::log_entry( $step, 'waiting' );
		$run['data']['waited']  = $until;
		$run['data']['retries'] = 0;
		++$run['data']['next'];
		self::save( $run );
		Run_Store::move( $run['id'], Run_Store::RUNNING, Run_Store::WAITING, $until );
		Scheduler::once( $until, self::HOOK_RUN, array( $run['id'] ) );
	}

	/**
	 * Remember up to when a run collected items, for the next one.
	 *
	 * @param array $run Run.
	 * @return void
	 */
	private static function keep_collected( $run ) {
		if ( ! $run['data']['collected'] ) {
			return;
		}
		$times = self::collected( $run['flow_id'] );
		foreach ( $run['data']['collected'] as $step_id => $time ) {
			// A run that waited can end after a newer one.
			$times[ $step_id ] = max( $time, $times[ $step_id ] ?? 0 );
		}
		update_post_meta( $run['flow_id'], Flow_Post_Type::META_COLLECTED, $times );
	}

	/**
	 * When each step of a flow that collects items last did, in a run that worked.
	 *
	 * @param int $flow_id Flow ID.
	 * @return array<string,int> Times by step ID.
	 */
	private static function collected( $flow_id ) {
		$times = get_post_meta( $flow_id, Flow_Post_Type::META_COLLECTED, true );
		return is_array( $times ) ? $times : array();
	}

	/**
	 * Period a step collects items from.
	 *
	 * @param array $run  Run.
	 * @param array $step Step.
	 * @return array{since:int,until:int,first:int}
	 */
	private static function window( $run, $step ) {
		$first = array(
			Triggers\Schedules::HOURLY => HOUR_IN_SECONDS,
			Triggers\Schedules::DAILY  => DAY_IN_SECONDS,
		);
		return array(
			'since' => (int) ( self::collected( $run['flow_id'] )[ $step['id'] ?? '' ] ?? 0 ),
			// The start of the run or the end of its wait, so that a retry collects the same.
			'until' => $run['data']['waited'] ? $run['data']['waited'] : (int) strtotime( $run['created'] ),
			'first' => $first[ $run['data']['trigger'] ] ?? WEEK_IN_SECONDS,
		);
	}

	/**
	 * Record a final failure.
	 *
	 * @param array      $run   Run.
	 * @param array|null $flow  The flow, when it still exists.
	 * @param \WP_Error  $error What went wrong.
	 * @param array      $step  The failing step, or empty when no step was reached.
	 * @return void
	 */
	private static function fail( $run, $flow, $error, $step = array() ) {
		$run['data']['log'][] = self::log_entry( $step, 'failed', $error );
		self::save( $run );
		Run_Store::move( $run['id'], Run_Store::RUNNING, Run_Store::FAILED );

		/**
		 * Fires when a flow run fails for good, after any retries.
		 *
		 * @since $$next-version$$
		 *
		 * @param \WP_Error  $error  The error.
		 * @param array|null $flow   The flow, or null if it was deleted.
		 * @param array      $step   The failing step, or an empty array when no step was reached.
		 * @param int        $run_id Run ID.
		 */
		do_action( 'jetpack_flow_action_failed', $error, $flow, $step, $run['id'] );
	}

	/**
	 * One line of a run's log.
	 *
	 * @param array          $step   Step.
	 * @param string         $status succeeded, skipped, stopped, waiting, retrying or failed.
	 * @param \WP_Error|null $error  Error, if any.
	 * @return array
	 */
	private static function log_entry( $step, $status, $error = null ) {
		return array(
			'time'    => gmdate( 'c' ),
			'step'    => $step['id'] ?? '',
			'type'    => $step['type'] ?? '',
			'status'  => $status,
			'code'    => $error ? (string) $error->get_error_code() : '',
			'message' => $error ? mb_substr( sanitize_text_field( $error->get_error_message() ), 0, 300 ) : '',
		);
	}

	/**
	 * Whether trying again later could help: network failures, rate limits and server errors.
	 *
	 * @param \WP_Error $error Error.
	 * @return bool
	 */
	private static function is_temporary( $error ) {
		if ( 'http_request_failed' === $error->get_error_code() ) {
			return true;
		}
		$data = $error->get_error_data();
		if ( ! is_array( $data ) ) {
			return false;
		}
		// A plain `status` may describe a bug on this site, so only trust the ones that always mean "later".
		return isset( $data['remote_status'] )
			? in_array( (int) $data['remote_status'], array( 408, 429, 500, 502, 503, 504 ), true )
			: in_array( (int) ( $data['status'] ?? 0 ), array( 429, 503 ), true );
	}

	/**
	 * Close runs that were cut off, requeue ones that lost their job, and delete old ones.
	 *
	 * @return void
	 */
	public static function maintain() {
		$stale = array(
			array(
				'column' => 'post_modified_gmt',
				'before' => gmdate( 'Y-m-d H:i:s', time() - self::STALE_AFTER ),
			),
		);

		$cut_off = array(
			'post_status' => Run_Store::RUNNING,
			'date_query'  => $stale,
		);
		foreach ( Run_Store::query( $cut_off ) as $run ) {
			// Not retried: the step may have finished its work before it was cut off.
			$step = $run['data']['steps'][ $run['data']['next'] ] ?? array();
			self::fail( $run, Flow_Store::get( $run['flow_id'] ), new \WP_Error( 'interrupted', __( 'The run was interrupted, possibly by a server time limit.', 'jetpack-flow-pkg' ) ), $step );
		}

		$queued = array(
			'post_status' => Run_Store::QUEUED,
			'date_query'  => $stale,
			'order'       => 'ASC',
		);
		foreach ( Run_Store::query( $queued ) as $run ) {
			if ( ! Scheduler::next( self::HOOK_RUN, array( $run['id'] ) ) ) {
				Scheduler::once( time(), self::HOOK_RUN, array( $run['id'] ) );
			}
		}

		foreach ( Run_Store::due( time() + self::PLAN_AHEAD ) as $id => $until ) {
			if ( ! Scheduler::next( self::HOOK_RUN, array( $id ) ) ) {
				Scheduler::once( max( time(), $until ), self::HOOK_RUN, array( $id ) );
			}
		}

		$days = Settings::get()['log_days'];
		$old  = array(
			'post_status'    => array( Run_Store::SUCCEEDED, Run_Store::FAILED, Run_Store::CANCELLED ),
			'posts_per_page' => 100,
			'date_query'     => array(
				array(
					'column' => 'post_modified_gmt',
					'before' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
				),
			),
		);
		foreach ( $days ? Run_Store::query( $old ) : array() as $run ) {
			wp_delete_post( $run['id'], true );
		}

		Triggers\Schedules::sync_all();
		Triggers\Custom_Triggers::clean_up();
		Connections\Connection_Store::refresh();
		Connections\Service_Events::sync();
		// @todo Remove once WordPress.com sends these events, see Jetpack_Checks and Jetpack_Payments.
		Triggers\Jetpack_Checks::check();
	}
}
