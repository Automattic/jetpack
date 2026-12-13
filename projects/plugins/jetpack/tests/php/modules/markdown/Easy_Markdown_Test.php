<?php
/**
 * Tests for the WPCom_Markdown class.
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'modules/markdown/easy-markdown.php';

/**
 * @group markdown
 * @covers WPCom_Markdown
 */
#[Group( 'markdown' )]
#[CoversClass( WPCom_Markdown::class )]
class Easy_Markdown_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * The parser's constructor runs `jetpack_markdown_preserve_shortcodes`, so a kses call there
	 * stands in for the translation filters that run kses while the parser loads.
	 */
	public function test_wp_kses_allowed_html_skips_while_parser_loads() {
		$parser = new ReflectionProperty( WPCom_Markdown::class, 'parser' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$parser->setAccessible( true );
		}
		$original = $parser->getValue();
		$parser->setValue( null, null );

		$markdown = WPCom_Markdown::get_instance();
		$calls    = 0;
		$nested   = null;
		add_filter(
			'jetpack_markdown_preserve_shortcodes',
			function ( $preserve ) use ( $markdown, &$calls, &$nested ) {
				if ( 1 === ++$calls ) {
					$nested = $markdown->wp_kses_allowed_html( array( 'p' => array() ), 'post' );
				}
				return $preserve;
			}
		);

		try {
			$markdown->get_parser();
		} finally {
			$parser->setValue( null, $original );
		}

		$this->assertSame( array( 'p' => array() ), $nested );
		$tags = $markdown->wp_kses_allowed_html( array( 'p' => array() ), 'post' );
		$this->assertTrue( $tags['p']['markdown'] );
	}

	/**
	 * @dataProvider provide_xmlrpc_get_methods
	 *
	 * @param string $method    XML-RPC method.
	 * @param string $post_type Post type the method reads.
	 * @param string $field     Response field holding the content.
	 * @param string $more      Response field holding the content after the more tag.
	 */
	#[DataProvider( 'provide_xmlrpc_get_methods' )]
	public function test_xmlrpc_get_returns_markdown_without_changing_post_cache( $method, $post_type, $field, $more ) {
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
		update_option( 'wpcom_publish_posts_with_markdown', true );
		$markdown = WPCom_Markdown::get_instance();
		$markdown->add_default_post_type_support();
		$markdown->load_markdown_for_posts();

		$user_id = self::factory()->user->create(
			array(
				'role'      => 'editor',
				'user_pass' => 'password',
			)
		);
		wp_set_current_user( $user_id );
		$post_id = wp_insert_post(
			array(
				'post_type'    => $post_type,
				'post_status'  => 'publish',
				'post_content' => "Sample:\n\n```\n<b>bold</b>\n```\n\n<!--more-->\n\n```\n<i>more</i>\n```\n",
			)
		);
		$this->assertStringNotContainsString( '<b>', get_post( $post_id )->post_content );

		$server                      = new wp_xmlrpc_server();
		$GLOBALS['wp_xmlrpc_server'] = $server; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$server->callbacks           = $server->methods;
		$login                       = get_userdata( $user_id )->user_login;
		$args                        = array(
			'wp.getPost'         => array( 1, $login, 'password', $post_id ),
			'wp.getPage'         => array( 1, $post_id, $login, 'password' ),
			'metaWeblog.getPost' => array( $post_id, $login, 'password' ),
		);

		try {
			$response = $server->call( $method, $args[ $method ] );
		} finally {
			unset( $GLOBALS['wp_xmlrpc_server'] );
		}
		$this->assertIsArray( $response );
		$this->assertStringContainsString( "```\n<b>bold</b>\n```", $response[ $field ] );
		$this->assertStringContainsString( "```\n<i>more</i>\n```", $response[ $more ] );
		$this->assertStringNotContainsString( '<b>', get_post( $post_id )->post_content );
	}

	/**
	 * XML-RPC methods that return a post's source for editing.
	 *
	 * @return array[]
	 */
	public static function provide_xmlrpc_get_methods() {
		return array(
			'wp.getPost'         => array( 'wp.getPost', 'post', 'post_content', 'post_content' ),
			'wp.getPage'         => array( 'wp.getPage', 'page', 'description', 'text_more' ),
			'metaWeblog.getPost' => array( 'metaWeblog.getPost', 'post', 'description', 'mt_text_more' ),
		);
	}
}
