<?php
/**
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\CoversFunction;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/repost-notifications/delayed-repost-pingbacks.php';

/**
 * @covers ::wpcom_delay_repost_pingbacks
 * @covers ::wpcom_send_delayed_repost_pingbacks
 */
#[CoversFunction( 'wpcom_delay_repost_pingbacks' )]
#[CoversFunction( 'wpcom_send_delayed_repost_pingbacks' )]
class Delayed_Repost_Pingbacks_Test extends \WorDBless\BaseTestCase {

	public function test_embedded_post_is_pinged_only_on_the_delayed_run() {
		$embedded = 'https://example.wordpress.com/2025/07/21/all-done/';
		$linked   = 'https://example.com/elsewhere/';

		// Without unfiltered_html, kses rewrites the embed block's markup.
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'repost_admin',
					'user_pass'  => 'password',
					'user_email' => 'repost_admin@example.com',
					'role'       => 'administrator',
				)
			)
		);
		$post_id = wp_insert_post(
			array(
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:embed {"url":"' . $embedded . '","type":"wp-embed"} --><figure class="wp-block-embed"><div class="wp-block-embed__wrapper">' . $embedded . '</div></figure><!-- /wp:embed --><!-- wp:paragraph --><p><a href="' . $linked . '">Elsewhere</a></p><!-- /wp:paragraph -->',
			)
		);
		wp_set_current_user( 0 );

		$links = array( $embedded, $linked );
		$pung  = array();
		wpcom_delay_repost_pingbacks( $links, $pung, $post_id );

		$this->assertSame( array( $linked ), $links );
		$this->assertNotFalse( wp_next_scheduled( 'wpcom_send_delayed_repost_pingbacks', array( $post_id ) ) );

		$sent    = array();
		$capture = function ( $post_links ) use ( &$sent ) {
			$sent = $post_links;
		};
		$offline = static fn() => new WP_Error( 'offline' );
		add_action( 'pre_ping', 'wpcom_delay_repost_pingbacks', 10, 3 );
		add_action( 'pre_ping', $capture, 20 );
		add_filter( 'pre_http_request', $offline );

		wpcom_send_delayed_repost_pingbacks( $post_id );

		remove_action( 'pre_ping', 'wpcom_delay_repost_pingbacks' );
		remove_action( 'pre_ping', $capture, 20 );
		remove_filter( 'pre_http_request', $offline );

		$this->assertContains( $embedded, $sent );
	}
}
