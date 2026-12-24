<?php
/**
 * Send the invites to a site's agents and channels as WordPress.com invites.
 *
 * Agents API keeps what an invite gives. People need a WordPress.com account connected to the site
 * to chat there, and accepting a WordPress.com invite makes that connection.
 *
 * @package wpcomsh
 */

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager;

/**
 * Call the site's WordPress.com invites endpoints as the current user.
 *
 * @param string $action Endpoint: `new`, `are-users-invited` or `delete`.
 * @param array  $body   Request body.
 * @return array|WP_Error Decoded response.
 */
function wpcomsh_agent_invites_request( $action, $body ) {
	$site_id = Manager::get_site_id( true );
	if ( ! $site_id ) {
		return new WP_Error( 'wpcom_invite_failed', __( 'This site is not connected to WordPress.com.', 'wpcomsh' ) );
	}
	$response = Client::wpcom_json_api_request_as_user( "/sites/$site_id/invites/$action", '2', array( 'method' => 'POST' ), $body );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$result = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( 200 === wp_remote_retrieve_response_code( $response ) && is_array( $result ) ) {
		return $result;
	}
	return new WP_Error( 'wpcom_invite_failed', $result['message'] ?? __( 'WordPress.com could not complete the request.', 'wpcomsh' ) );
}

/**
 * Invite someone new to the site through WordPress.com. People already on the site get Agents API's own email.
 *
 * @param true|WP_Error|null $delivered Whether the invite was already sent.
 * @param array              $invite    Agents API invite.
 * @return true|WP_Error|null
 */
function wpcomsh_deliver_agent_invite( $delivered, $invite ) {
	if ( null !== $delivered || '' === $invite['role'] || email_exists( $invite['email'] ) ) {
		return $delivered;
	}
	$result = wpcomsh_agent_invites_request(
		'new',
		array(
			'invitees' => array(
				array(
					'email_or_username' => $invite['email'],
					'role'              => $invite['role'],
					'message'           => \AgentsAPI\Core\Database\Chat\agents_invite_summary( $invite ),
				),
			),
		)
	);
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( ! empty( $result[0]['success'] ) ) {
		return true;
	}
	$messages = array_merge( ...array_values( $result[0]['errors'] ?? array() ) );
	return new WP_Error( 'wpcom_invite_failed', $messages[0] ?? __( 'WordPress.com could not send the invite.', 'wpcomsh' ) );
}
add_filter( 'agents_api_deliver_invite', 'wpcomsh_deliver_agent_invite', 10, 2 );

/**
 * Withdraw someone's WordPress.com invites once no invite to the site's agents is left for them.
 *
 * @param array $invite Cancelled Agents API invite.
 */
function wpcomsh_withdraw_agent_invite( $invite ) {
	$email = $invite['email'];
	if ( '' === $email || email_exists( $email ) || ( new \AgentsAPI\Core\Database\Chat\WP_Agent_Channel_Invite_Store() )->pending_for_email( $email ) ) {
		return;
	}
	// Each lookup finds one invite, and every invite to a channel sent its own.
	for ( $i = 0; $i < 10; $i++ ) {
		$found = wpcomsh_agent_invites_request( 'are-users-invited', array( 'users' => array( $email ) ) );
		if ( is_wp_error( $found ) || empty( $found[0]['invite_code'] ) || is_wp_error( wpcomsh_agent_invites_request( 'delete', array( 'invite_ids' => array( $found[0]['invite_code'] ) ) ) ) ) {
			return;
		}
	}
}
add_action( 'agents_api_invite_cancelled', 'wpcomsh_withdraw_agent_invite' );

/**
 * Give a person what they were invited to once WordPress.com connects their account.
 *
 * @param int $user_id User whose WordPress.com account was connected.
 */
function wpcomsh_accept_agent_invites( $user_id ) {
	$user = get_userdata( $user_id );
	if ( $user && function_exists( '\AgentsAPI\Core\Database\Chat\agents_accept_invites_by_email' ) ) {
		\AgentsAPI\Core\Database\Chat\agents_accept_invites_by_email( $user );
	}
}
add_action( 'jetpack_updated_user_token', 'wpcomsh_accept_agent_invites' );

// An account made on the site itself has no WordPress.com account to chat with.
add_filter( 'agents_api_invite_creates_accounts', '__return_false' );
