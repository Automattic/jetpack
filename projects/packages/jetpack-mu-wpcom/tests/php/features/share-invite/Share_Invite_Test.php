<?php
/**
 * Tests for the share invitation on Atomic posts.
 *
 * Runs in separate processes because get_wpcom_blog_id() reads IS_ATOMIC via defined().
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/share-invite/share-invite.php';

/**
 * @covers ::wpcom_share_invite_setup
 * @covers ::wpcom_share_invite_clean_request
 * @covers ::wpcom_share_invite_remove_code
 * @covers ::wpcom_share_invite_is_code
 * @covers ::wpcom_share_invite_print_loader
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[CoversFunction( 'wpcom_share_invite_setup' )]
#[CoversFunction( 'wpcom_share_invite_clean_request' )]
#[CoversFunction( 'wpcom_share_invite_remove_code' )]
#[CoversFunction( 'wpcom_share_invite_is_code' )]
#[CoversFunction( 'wpcom_share_invite_print_loader' )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class Share_Invite_Test extends \WorDBless\BaseTestCase {

	const CODE = 'some.user.12345.42.AAAAAAAAAAAAAAAAAAAAAA';

	/**
	 * Makes this an Atomic site with WordPress.com blog ID 12345 and the flag on.
	 */
	public function set_up() {
		parent::set_up();
		define( 'IS_ATOMIC', true );
		update_option( 'jetpack_options', array( 'id' => 12345 ) );
		add_filter( 'jetpack_feature_flag_enabled_newsletter-share-invite', '__return_true' );
	}

	/**
	 * Requests a post or page through a shared link.
	 *
	 * @param string $post_type The post type.
	 * @return int The post ID.
	 */
	private function open_shared_link( $post_type = 'post' ) {
		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Shared',
				'post_status' => 'publish',
				'post_type'   => $post_type,
			)
		);

		$GLOBALS['wp_query']                    = new WP_Query();
		$GLOBALS['wp_query']->is_singular       = true;
		$GLOBALS['wp_query']->queried_object    = get_post( $post_id );
		$GLOBALS['wp_query']->queried_object_id = $post_id;

		$_GET                    = array( 'sb' => self::CODE );
		$_REQUEST                = $_GET;
		$_SERVER['QUERY_STRING'] = 'sb=' . self::CODE;
		$_SERVER['REQUEST_URI']  = '/shared/?sb=' . self::CODE;
		return $post_id;
	}

	/**
	 * Whether the loader is set to print.
	 *
	 * @return bool
	 */
	private function prints_loader() {
		return 0 === has_action( 'wp_head', 'wpcom_share_invite_print_loader' );
	}

	public function test_loader_gets_the_wpcom_blog_id_and_no_code() {
		$post_id = $this->open_shared_link();
		wpcom_share_invite_setup();
		$this->assertTrue( $this->prints_loader() );

		ob_start();
		wpcom_share_invite_print_loader();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( "} )( {\"blogId\":12345,\"postId\":$post_id,", $html );
		$this->assertStringNotContainsString( 'some.user', $html );
	}

	public function test_request_loses_the_code_even_when_the_owner_turned_invitations_off() {
		update_option( 'show_share_invite', 0 );
		$this->open_shared_link();
		wpcom_share_invite_setup();

		$this->assertFalse( $this->prints_loader() );
		$this->assertSame( array(), $_GET );
		$this->assertSame( array(), $_REQUEST );
		$this->assertSame( '', $_SERVER['QUERY_STRING'] );
		$this->assertSame( '/shared/', $_SERVER['REQUEST_URI'] );
	}

	public function test_nothing_changes_with_the_flag_off() {
		remove_filter( 'jetpack_feature_flag_enabled_newsletter-share-invite', '__return_true' );
		$this->open_shared_link();
		wpcom_share_invite_setup();

		$this->assertFalse( $this->prints_loader() );
		$this->assertSame( '/shared/?sb=' . self::CODE, $_SERVER['REQUEST_URI'] );
	}

	public function test_loader_skips_other_post_types() {
		$this->open_shared_link( 'attachment' );
		wpcom_share_invite_setup();
		$this->assertFalse( $this->prints_loader() );
	}

	/**
	 * @dataProvider provide_queries
	 *
	 * @param string $query    The query string.
	 * @param string $expected What should be left.
	 */
	#[DataProvider( 'provide_queries' )]
	public function test_remove_code( $query, $expected ) {
		$this->assertSame( $expected, wpcom_share_invite_remove_code( $query ) );
	}

	/**
	 * Data provider for test_remove_code.
	 *
	 * @return array
	 */
	public static function provide_queries() {
		return array(
			'others keep their encoding' => array( 'a=%3Cb%3E&sb=' . self::CODE . '&c[]=1', 'a=%3Cb%3E&c[]=1' ),
			'encoded name'               => array( 's%62=' . self::CODE, '' ),
			'username with a space'      => array( 'sb=some+user.1.2.AAAAAAAAAAAAAAAAAAAAAA', '' ),
			'not a code'                 => array( 'sb=1&sb[]=2', 'sb=1&sb[]=2' ),
		);
	}
}
