<?php
/**
 * The Subscriptions settings.
 *
 * This is a class that contains helper functions for the Subscriptions settings module.
 *
 * @package automattic/jetpack-subscriptions
 */

namespace Automattic\Jetpack\Modules\Subscriptions;

/**
 * Class Settings
 */
class Settings {
	/**
	 * The default reply-to option.
	 *
	 * @var string
	 */
	public static $default_reply_to = 'comment';

	/**
	 * Option holding the confirmed custom reply-to address. Only WordPress.com writes it, once the address is confirmed.
	 *
	 * Never clear it when switching away from `custom`: WordPress.com only honours `custom` while this matches its confirmed record.
	 *
	 * @var string
	 */
	const REPLY_TO_EMAIL_OPTION = 'jetpack_subscriptions_reply_to_email';

	/**
	 * Validate the reply-to option.
	 *
	 * `custom` is only valid once a reply-to address has been confirmed.
	 *
	 * @param string $reply_to The reply-to option to validate.
	 * @return bool Whether the reply-to option is valid or not.
	 */
	public static function is_valid_reply_to( $reply_to ) {
		if ( 'custom' === $reply_to ) {
			return '' !== self::get_reply_to_email();
		}

		$valid_values = array( 'author', 'no-reply', 'comment' );
		if ( in_array( $reply_to, $valid_values, true ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Get the confirmed custom reply-to address.
	 *
	 * @return string The address, or an empty string when none is confirmed.
	 */
	public static function get_reply_to_email() {
		$email = get_option( self::REPLY_TO_EMAIL_OPTION, '' );
		return is_string( $email ) && is_email( $email ) ? $email : '';
	}
}
