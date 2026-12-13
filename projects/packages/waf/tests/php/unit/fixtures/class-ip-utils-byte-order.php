<?php
/**
 * A stand-in for the IP package that compares hyphenated ranges by byte order alone.
 *
 * @package automattic/jetpack-waf
 */

namespace Automattic\Jetpack\IP;

/**
 * Stand-in for `Automattic\Jetpack\IP\Utils`.
 */
class Utils {

	/**
	 * Checks whether an address sorts between two others.
	 *
	 * @param string      $ip         IP address.
	 * @param string      $range_low  Range low.
	 * @param string|null $range_high Range high.
	 * @return bool
	 */
	public static function ip_address_is_in_range( $ip, $range_low, $range_high = null ) {
		if ( null === $range_high ) {
			return false;
		}

		$packed = (string) inet_pton( $ip );
		return strcmp( $packed, (string) inet_pton( $range_low ) ) >= 0 && strcmp( $packed, (string) inet_pton( $range_high ) ) <= 0;
	}
}
