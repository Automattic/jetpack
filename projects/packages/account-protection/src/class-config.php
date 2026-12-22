<?php
/**
 * Class used to define Config.
 *
 * @package automattic/jetpack-account-protection
 */

namespace Automattic\Jetpack\Account_Protection;

/**
 * Class Config
 */
class Config {
	public const PREFIX                               = 'jetpack_account_protection';
	public const SUPPORT_LINK                         = 'https://jetpack.com/?post_type=jetpack_support&p=324199';
	public const RECENT_PASSWORD_HASHES_USER_META_KEY = self::PREFIX . '_recent_password_hashes';

	// Password Detection Constants
	public const PASSWORD_DETECTION_EMAIL_SENT_EXPIRATION          = 600; // 10 minutes
	public const PASSWORD_DETECTION_EMAIL_REQUEST_LIMIT            = 4;
	public const PASSWORD_DETECTION_FAILED_ATTEMPT_LIMIT           = 5;
	public const PASSWORD_DETECTION_USER_FAILED_ATTEMPT_LIMIT      = 20;
	public const PASSWORD_DETECTION_USER_FAILED_ATTEMPT_EXPIRATION = 3600; // 1 hour
	public const PASSWORD_DETECTION_ATTEMPT_LOCK_EXPIRATION        = 30;
	public const PASSWORD_DETECTION_VERIFIED_LOGIN_EXPIRATION      = 600; // 10 minutes
	// Some hosts, such as Pantheon, pass only certain cookie names through their page cache to WordPress.
	// Names starting with wordpress_ get through, so the next login can read this cookie.
	public const PASSWORD_DETECTION_VERIFIED_LOGIN_COOKIE = 'wordpress_' . self::PREFIX . '_verified';

	// Password Manager Constants
	public const PASSWORD_MANAGER_RECENT_PASSWORDS_LIMIT = 10;

	// Validation Service Constants
	public const VALIDATION_SERVICE_MIN_LENGTH = 6;
	public const VALIDATION_SERVICE_MAX_LENGTH = 150;
}
