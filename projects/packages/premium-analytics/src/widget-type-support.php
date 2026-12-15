<?php
/**
 * Widget type support shared by the registry and default layouts — hard availability only
 * (a feature the site has or doesn't, or a type held back from release); soft/request-dependent
 * state belongs in the runtime types filter. Persisted layouts keep missing types as removable
 * ghost widgets.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

use Automattic\Jetpack\Status\Host;

require_once __DIR__ . '/videopress-availability.php';

/**
 * Widget types that only have data on a site running VideoPress. The Top videos widget is not
 * listed: the VideoPress package registers it, and decides where.
 */
const VIDEOPRESS_WIDGET_TYPES = array(
	'jpa/video-detail-views-performance',
	'jpa/video-detail-embeds',
);

/**
 * Namespace of the widget types that read edge request data, which only exists where the AI and bot traffic surfaces are available.
 */
const AI_TRAFFIC_WIDGET_NAMESPACE = 'ai-traffic/';

/**
 * Returns the current widget support context.
 *
 * @return array{is_wpcom_simple:bool,has_videopress:bool,has_ai_traffic:bool} Widget support context.
 */
function get_widget_support_context() {
	return array(
		'is_wpcom_simple' => ( new Host() )->is_wpcom_simple(),
		'has_videopress'  => is_videopress_available(),
		'has_ai_traffic'  => AI_Traffic::is_available(),
	);
}

/**
 * Returns the widget type names a context cannot serve. A namespace gated as a whole is checked in remove_unsupported_widget_items().
 *
 * @param array{is_wpcom_simple?:bool,has_videopress?:bool,has_ai_traffic?:bool} $context Widget support context; a missing key reads as false.
 * @return string[] Unsupported widget type names.
 */
function get_unsupported_widget_types( $context ) {
	$unsupported = array();

	// File download tracking is served only on WPCOM Simple. Calypso applies
	// the same boundary, which excludes self-hosted Jetpack and Atomic sites.
	if ( empty( $context['is_wpcom_simple'] ) ) {
		$unsupported[] = 'jpa/file-downloads';

		// Share counts are recorded only when WPCOM processes the share click; elsewhere the
		// click never reaches the counter, so `shares_<service>` stays zero. Calypso excludes it too.
		$unsupported[] = 'jpa/shares';
	}

	// Play counts only exist for VideoPress-hosted videos; Calypso gates its Videos module
	// the same way (see videopress-availability.php).
	if ( empty( $context['has_videopress'] ) ) {
		$unsupported = array_merge( $unsupported, VIDEOPRESS_WIDGET_TYPES );
	}

	return $unsupported;
}

/**
 * Removes unsupported widget records.
 *
 * @param array                                                                  $items    Widget records.
 * @param string                                                                 $type_key Record key containing the widget type.
 * @param array{is_wpcom_simple?:bool,has_videopress?:bool,has_ai_traffic?:bool} $context  Widget support context; a missing key reads as false.
 * @return array Filtered and re-indexed widget records.
 */
function remove_unsupported_widget_items( $items, $type_key, $context ) {
	$unsupported      = get_unsupported_widget_types( $context );
	$gates_ai_traffic = empty( $context['has_ai_traffic'] );

	if ( empty( $unsupported ) && ! $gates_ai_traffic ) {
		return $items;
	}

	return array_values(
		array_filter(
			$items,
			static function ( $item ) use ( $type_key, $unsupported, $gates_ai_traffic ) {
				if ( ! is_array( $item ) ) {
					return true;
				}

				$type = $item[ $type_key ] ?? '';

				if ( $gates_ai_traffic && is_string( $type ) && str_starts_with( $type, AI_TRAFFIC_WIDGET_NAMESPACE ) ) {
					return false;
				}

				return ! in_array( $type, $unsupported, true );
			}
		)
	);
}
