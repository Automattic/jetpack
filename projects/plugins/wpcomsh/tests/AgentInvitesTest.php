<?php
/**
 * Agent invites test file.
 *
 * @package wpcomsh
 */

namespace AgentsAPI\Core\Database\Chat;

if ( ! function_exists( __NAMESPACE__ . '\agents_invite_summary' ) ) {
	/**
	 * Stand-in for the Agents API function, which the site's own plugin provides.
	 */
	function agents_invite_summary() {
		return 'You are invited to #team.';
	}
}

/**
 * Tests sending an Agents API invite through WordPress.com.
 *
 * @covers ::wpcomsh_deliver_agent_invite
 */
#[\PHPUnit\Framework\Attributes\CoversFunction( 'wpcomsh_deliver_agent_invite' )]
class AgentInvitesTest extends \WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Someone new is invited on WordPress.com, someone on the site is not, and a refusal reaches the inviter.
	 */
	public function test_people_new_to_the_site_are_invited_on_wordpress_com() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		\Jetpack_Options::update_option( 'id', 123 );
		\Jetpack_Options::update_option( 'user_tokens', array( $admin => "key.secret.$admin" ) );
		$requests = array();
		$result   = array( 'success' => true );
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) use ( &$requests, &$result ) {
				$requests[ wp_parse_url( $url, PHP_URL_PATH ) ] = json_decode( $args['body'], true );
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( array( $result ) ),
				);
			},
			10,
			3
		);
		$deliver = function ( $email ) {
			return apply_filters(
				'agents_api_deliver_invite',
				null,
				array(
					'email'      => $email,
					'role'       => 'editor',
					'invited_by' => get_current_user_id(),
					'channel_id' => 1,
					'agents'     => array(),
				)
			);
		};

		$this->assertNull( $deliver( wp_get_current_user()->user_email ) );
		$this->assertSame( array(), $requests );

		$this->assertTrue( $deliver( 'new@example.com' ) );
		$this->assertSame( array( '/wpcom/v2/sites/123/invites/new' ), array_keys( $requests ) );
		$invitee = current( $requests )['invitees'][0];
		$this->assertSame( array( 'new@example.com', 'editor' ), array( $invitee['email_or_username'], $invitee['role'] ) );

		$result = array(
			'success' => false,
			'errors'  => array( 'invite-validate-email-blocked' => array( 'The user has blocked invite emails.' ) ),
		);
		$this->assertSame( 'The user has blocked invite emails.', $deliver( 'new@example.com' )->get_error_message() );
	}
}
