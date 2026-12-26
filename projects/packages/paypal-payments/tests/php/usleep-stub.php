<?php
/**
 * Replaces `usleep()` for code in the package's namespace, so tests don't wait for real retry delays.
 *
 * PHP resolves an unqualified call to the namespaced function first. Requested delays are collected
 * in `$GLOBALS['jetpack_paypal_test_sleeps']`, in microseconds.
 *
 * @package automattic/jetpack-paypal-payments
 */

namespace Automattic\Jetpack\PaypalPayments;

/**
 * Record a delay without waiting.
 *
 * @param int $microseconds Requested delay.
 */
function usleep( $microseconds ) {
	$GLOBALS['jetpack_paypal_test_sleeps'][] = $microseconds;
}
