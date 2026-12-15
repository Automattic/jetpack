<?php
/**
 * Shared helpers for the WordPress Agent teaser tests.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Logs in a user and reads an upgrade link, for the tests of every surface that shows the teaser.
 */
trait WPCOM_Agent_Teaser_Test_Helpers {

	/**
	 * Logs in a new user with the given role.
	 *
	 * @param string $role The user's role.
	 */
	private function log_in_as( $role ) {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'agent_teaser_' . $role,
					'user_pass'  => 'dummy_pass',
					'role'       => $role,
				)
			)
		);
	}

	/**
	 * The query parameters of an upgrade link, decoded.
	 *
	 * @param string $url The upgrade link.
	 * @return array
	 */
	private static function query_of( $url ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		return $query;
	}
}
