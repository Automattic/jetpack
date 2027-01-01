<?php
/**
 * Runs in separate processes because get_wpcom_blog_id() needs IS_ATOMIC.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/post-like-from-email/post-like-from-email.php';

/**
 * @covers ::wpcom_handle_post_like_from_email
 * @covers ::wpcom_print_post_like_from_email_script
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[CoversFunction( 'wpcom_handle_post_like_from_email' )]
#[CoversFunction( 'wpcom_print_post_like_from_email_script' )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class Post_Like_From_Email_Test extends \WorDBless\BaseTestCase {

	/**
	 * Requests sent through the HTTP API, as [ url, args ] pairs.
	 *
	 * @var array
	 */
	private $requests = array();

	public function set_up() {
		parent::set_up();
		define( 'IS_ATOMIC', true );
		define( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		update_option( 'jetpack_options', array( 'id' => 12345 ) );
		( new Tokens() )->update_blog_token( 'test.test' );
		$_GET = array(
			'like'       => '1',
			'postid'     => '42',
			'like_actor' => 'actor-token',
			'like_hmac'  => 'signed-hmac',
			'source'     => 'email',
		);
		add_filter( 'pre_http_request', array( $this, 'record_request' ), 10, 3 );
		add_filter(
			'wp_redirect',
			/** @return never */
			static function () {
				throw new RuntimeException( 'redirected' );
			}
		);
	}

	public function record_request( $preempt, $args, $url ) {
		$this->requests[] = array( $url, $args );
		return array(
			'headers'  => array(),
			'body'     => '{}',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	public function test_get_sends_nothing_and_prints_the_script_before_other_head_scripts() {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		// Only these two callbacks, since the package's other wp_head output needs built assets.
		unset( $GLOBALS['wp_filter']['wp_head'] );
		add_action(
			'wp_head',
			static function () {
				echo '<script>window.analytics = location.href;</script>';
			},
			PHP_INT_MIN + 1
		);

		wpcom_handle_post_like_from_email();
		ob_start();
		do_action( 'wp_head' );
		$head = ob_get_clean();

		$this->assertSame( array(), $this->requests );
		$script = strpos( $head, 'url.searchParams.delete( name )' );
		$this->assertIsInt( $script );
		$this->assertLessThan( strpos( $head, 'window.analytics' ), $script );
	}

	public function test_script_refreshes_the_like_button_of_the_wpcom_blog_and_post() {
		ob_start();
		wpcom_print_post_like_from_email_script();
		$script = ob_get_clean();

		$this->assertStringContainsString( '{"event":"refreshPostLikes","blog_id":12345,"post_id":42}', $script );
	}

	public function test_renamed_post_redirect_keeps_only_the_like_parameters() {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_GET['like_actor']        = "o\\'k";
		$_GET['like_hmac']         = 'a+b/c=';
		$_GET['utm_source']        = 'newsletter';

		wpcom_handle_post_like_from_email();

		$this->assertSame(
			'https://example.com/new-slug/?like=1&postid=42&like_actor=o%27k&like_hmac=a%2Bb%2Fc%3D&source=email',
			apply_filters( 'old_slug_redirect_url', 'https://example.com/new-slug/' )
		);
	}

	public function test_like_parameters_leave_the_current_url_after_canonical_redirect_has_seen_them() {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/2026/12/29/post/?like=1&postid=42&like_actor=actor-token&like_hmac=signed-hmac&source=email&utm_source=newsletter';
		$at_canonical              = '';
		unset( $GLOBALS['wp_filter']['template_redirect'] );
		add_action( 'template_redirect', 'wpcom_handle_post_like_from_email', 1 );
		add_action(
			'template_redirect',
			static function () use ( &$at_canonical ) {
				$at_canonical = add_query_arg( array() );
			}
		);

		do_action( 'template_redirect' );

		$this->assertStringContainsString( 'like_hmac=signed-hmac', $at_canonical );
		$this->assertSame( '/2026/12/29/post/?utm_source=newsletter', add_query_arg( array() ) );
	}

	public function test_post_sends_the_post_id_actor_and_signature_to_the_email_like_endpoint() {
		$_SERVER['REQUEST_METHOD'] = 'POST';

		try {
			wpcom_handle_post_like_from_email();
			$this->fail( 'Expected a redirect.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		}

		$this->assertCount( 1, $this->requests );
		list( $url, $args ) = $this->requests[0];
		$this->assertStringContainsString( '/wpcom/v2/sites/12345/email-like', $url );
		$this->assertSame( 'POST', $args['method'] );
		$this->assertSame(
			array(
				'post_id'    => 42,
				'like_actor' => 'actor-token',
				'like_hmac'  => 'signed-hmac',
			),
			json_decode( $args['body'], true )
		);
	}
}
