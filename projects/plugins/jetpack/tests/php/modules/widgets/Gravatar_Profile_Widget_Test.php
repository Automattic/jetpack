<?php

use PHPUnit\Framework\Attributes\CoversClass;

require_once JETPACK__PLUGIN_DIR . 'modules/widgets/gravatar-profile.php';

/**
 * Test class for the Gravatar Profile Widget.
 *
 * @covers Jetpack_Gravatar_Profile_Widget
 */
#[CoversClass( Jetpack_Gravatar_Profile_Widget::class )]
class Gravatar_Profile_Widget_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function test_update_resolves_email_of_site_member() {
		$user_id  = self::factory()->user->create( array( 'user_email' => 'member@example.com' ) );
		$instance = ( new Jetpack_Gravatar_Profile_Widget() )->update( array( 'email_user' => $user_id ), array() );

		$this->assertSame( $user_id, $instance['email_user'] );
		$this->assertSame( 'member@example.com', $instance['email'] );
	}

	public function test_update_ignores_user_not_on_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Site membership only restricts users on multisite.' );
		}

		$user_id = self::factory()->user->create( array( 'user_email' => 'outsider@example.com' ) );
		remove_user_from_blog( $user_id, get_current_blog_id() );

		$this->assert_falls_back_to_custom_email( $user_id );
	}

	public function test_update_ignores_unknown_user() {
		$this->assert_falls_back_to_custom_email( PHP_INT_MAX );
	}

	/**
	 * Saving the widget with this user ID must not expose any email but the submitted one.
	 *
	 * @param int $user_id User ID submitted as `email_user`.
	 */
	private function assert_falls_back_to_custom_email( $user_id ) {
		$widget   = new Jetpack_Gravatar_Profile_Widget();
		$instance = $widget->update(
			array(
				'email_user' => $user_id,
				'email'      => 'custom@example.com',
			),
			array()
		);

		$this->assertSame( -1, $instance['email_user'] );
		$this->assertSame( 'custom@example.com', $instance['email'] );
	}
}
