<?php
/**
 * Stand-ins for what the invites use of Agents API, which the site's own plugins provide.
 *
 * @package wpcomsh
 */

// phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable, WordPress.Files.FileName.InvalidClassFileName, Universal.Files.SeparateFunctionsFromOO.Mixed

namespace AgentsAPI\Core\Database\Chat;

/**
 * Describe an invite.
 *
 * @param array $invite Invite.
 * @return string
 */
function agents_invite_summary( array $invite ): string {
	return 'You are invited to #team.';
}

/**
 * Accept the invites sent to a user's address.
 *
 * @param \WP_User $user User.
 * @return int Invites accepted.
 */
function agents_accept_invites_by_email( \WP_User $user ): int {
	return 0;
}

/**
 * Invite storage.
 */
class WP_Agent_Channel_Invite_Store {
	/**
	 * Open invites for an address.
	 *
	 * @param string $email Address.
	 * @return array
	 */
	public function pending_for_email( string $email ): array {
		return array();
	}
}
