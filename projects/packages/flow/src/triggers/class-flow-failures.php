<?php
/**
 * Trigger for flows that fail.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Catalog;
use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow;
use Automattic\Jetpack\Flow\Run_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Starts flows when another flow failed for good, after any retries.
 */
class Flow_Failures {

	const TRIGGER = 'flow_failed';

	/**
	 * Listen.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'jetpack_flow_action_failed', array( __CLASS__, 'failed' ), 10, 4 );
	}

	/**
	 * Catalog entry.
	 *
	 * @return array<string,array>
	 */
	public static function catalog() {
		return array(
			self::TRIGGER => array(
				'label'       => __( 'On flow failure', 'jetpack-flow-pkg' ),
				'description' => __( 'Another flow fails, after it tried again where that could help. Runs for each failure, but not when a flow that starts this way fails itself.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'tokens'      => array( 'flow_id', 'flow_name', 'flow_url', 'failed_step', 'error' ),
				'available'   => true,
			),
		);
	}

	/**
	 * Fire for a failed run.
	 *
	 * @param \WP_Error  $error  What went wrong.
	 * @param array|null $flow   The flow, or null if it was deleted.
	 * @param array      $step   The failing step, or empty when no step was reached.
	 * @param int        $run_id Run ID.
	 * @return void
	 */
	public static function failed( $error, $flow, $step, $run_id ) {
		$run = Run_Store::get( $run_id );
		// Flows for failures would otherwise report each other's, once for every order they can run in.
		if ( ! $run || self::TRIGGER === $run['data']['trigger'] ) {
			return;
		}
		$type = $step['type'] ?? '';
		$log  = end( $run['data']['log'] );
		Engine::fire(
			self::TRIGGER,
			array(
				'flow_id'     => $run['flow_id'],
				'flow_name'   => $run['name'],
				'flow_url'    => $flow ? Flow::dashboard_url() . '&p=' . rawurlencode( '/edit/' . $run['flow_id'] ) : '',
				'failed_step' => Catalog::actions()[ $type ]['label'] ?? $type,
				'error'       => $log['message'] ?? $error->get_error_message(),
			),
			$run['data']['chain']
		);
	}
}
