<?php
/**
 * Overrides `usleep()` in the package's namespace so tests don't wait for real retry delays.
 *
 * @package automattic/jetpack-paypal-payments
 */

namespace Automattic\Jetpack\PaypalPayments;

/**
 * Skip the delay.
 *
 * @param int $microseconds Unused.
 */
function usleep( $microseconds ) {} // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
