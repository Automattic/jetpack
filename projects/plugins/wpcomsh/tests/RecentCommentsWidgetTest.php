<?php
/**
 * Recent Comments widget test file.
 *
 * @package wpcomsh
 */

declare( strict_types = 1 );

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Class RecentCommentsWidgetTest.
 *
 * @covers \WPCOM_Widget_Recent_Comments
 */
#[CoversClass( WPCOM_Widget_Recent_Comments::class )]
class RecentCommentsWidgetTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Render a widget that shows the two most recent comments of the given types.
	 *
	 * @param array $post_types Post types to list.
	 * @return string
	 */
	private function render( $post_types = array( 'post', 'attachment' ) ) {
		$widget = new WPCOM_Widget_Recent_Comments();
		$args   = array_fill_keys( array( 'before_widget', 'after_widget', 'before_title', 'after_title' ), '' );

		ob_start();
		$widget->widget(
			$args,
			array(
				'number'     => 2,
				'post_types' => $post_types,
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * Put the widget in a sidebar, since it only hooks its cache flushes while it is in one.
	 */
	private function add_to_sidebar() {
		add_filter(
			'sidebars_widgets',
			function () {
				return array( 'sidebar-1' => array( 'recent-comments-2' ) );
			}
		);
	}

	/**
	 * Add an approved comment.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $author  Comment author.
	 * @param string $date    Comment date.
	 */
	private function add_comment( $post_id, $author, $date ) {
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $post_id,
				'comment_author'   => $author,
				'comment_approved' => '1',
				'comment_date'     => $date,
				'comment_date_gmt' => $date,
			)
		);
	}

	/**
	 * Comments on a post that is no longer public, or on its media, give way to older public ones.
	 *
	 * @dataProvider provide_hidden_posts
	 *
	 * @param int   $media_depth 0 for a comment on the post, 1 for one on its media, 2 for one on media attached to that.
	 * @param array $changes     Post fields that hide the post.
	 */
	#[DataProvider( 'provide_hidden_posts' )]
	public function test_drops_comments_on_hidden_posts( $media_depth, $changes ) {
		$post_id    = self::factory()->post->create();
		$comment_on = $post_id;
		for ( $i = 0; $i < $media_depth; $i++ ) {
			$comment_on = self::factory()->attachment->create( array( 'post_parent' => $comment_on ) );
		}
		$public_id = self::factory()->post->create();
		$this->add_comment( $comment_on, 'Newest', '2026-01-03 00:00:00' );
		$this->add_comment( $public_id, 'Middle', '2026-01-02 00:00:00' );
		$this->add_comment( $public_id, 'Oldest', '2026-01-01 00:00:00' );

		$html = $this->render();
		$this->assertStringContainsString( 'Newest', $html );
		$this->assertStringNotContainsString( 'Oldest', $html );

		if ( array( 'post_status' => 'trash' ) === $changes ) {
			wp_trash_post( $post_id );
		} else {
			wp_update_post( array( 'ID' => $post_id ) + $changes );
		}

		$html = $this->render();
		$this->assertStringNotContainsString( 'Newest', $html, 'Cached list' );
		$this->assertStringContainsString( 'Oldest', $html, 'Cached list' );

		wp_cache_flush();
		$html = $this->render();
		$this->assertStringNotContainsString( 'Newest', $html, 'Fresh list' );
		$this->assertStringContainsString( 'Oldest', $html, 'Fresh list' );
	}

	/**
	 * Ways to hide a post, for a comment on the post and on its media.
	 *
	 * @return array
	 */
	public static function provide_hidden_posts() {
		return array(
			'private post'                   => array( 0, array( 'post_status' => 'private' ) ),
			'password-protected post'        => array( 0, array( 'post_password' => 'secret' ) ),
			'media on a private post'        => array( 1, array( 'post_status' => 'private' ) ),
			'media on a trashed post'        => array( 1, array( 'post_status' => 'trash' ) ),
			'nested media on a trashed post' => array( 2, array( 'post_status' => 'trash' ) ),
			'media on a protected post'      => array( 1, array( 'post_password' => 'secret' ) ),
		);
	}

	/**
	 * Comments on media are listed once it is public, although the list was cached while it was hidden.
	 *
	 * @dataProvider provide_ways_to_publish_media
	 *
	 * @param bool  $on_media Whether the changes are to the media, not to its post.
	 * @param array $changes  Post fields that make the media public.
	 */
	#[DataProvider( 'provide_ways_to_publish_media' )]
	public function test_lists_comments_once_media_is_public( $on_media, $changes ) {
		$this->add_to_sidebar();

		$post_id  = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$media_id = self::factory()->attachment->create( array( 'post_parent' => $post_id ) );
		$this->add_comment( $media_id, 'Newest', '2026-01-03 00:00:00' );
		$this->add_comment( self::factory()->post->create(), 'Middle', '2026-01-02 00:00:00' );

		$html = $this->render();
		$this->assertStringContainsString( 'Middle', $html );
		$this->assertStringNotContainsString( 'Newest', $html );

		wp_update_post( array( 'ID' => $on_media ? $media_id : $post_id ) + $changes );
		$this->assertStringContainsString( 'Newest', $this->render() );
	}

	/**
	 * Ways to make media on a private post public.
	 *
	 * @return array
	 */
	public static function provide_ways_to_publish_media() {
		return array(
			'post is published' => array( false, array( 'post_status' => 'publish' ) ),
			'media is detached' => array( true, array( 'post_parent' => 0 ) ),
		);
	}

	/**
	 * A change to a post flushes the cached list only if the widget can list that type.
	 *
	 * @dataProvider provide_post_types
	 *
	 * @param string $post_type Post type.
	 * @param bool   $flushes   Whether the cache should be flushed.
	 */
	#[DataProvider( 'provide_post_types' )]
	public function test_flushes_only_for_types_it_can_list( $post_type, $flushes ) {
		$this->add_to_sidebar();
		$post_id = self::factory()->post->create( array( 'post_type' => $post_type ) );
		$this->render();

		wp_cache_set( 'recent-comments-cache-buster', 'unchanged', 'widget' );
		clean_post_cache( $post_id );
		$this->assertSame( $flushes, 'unchanged' !== wp_cache_get( 'recent-comments-cache-buster', 'widget' ) );
	}

	/**
	 * A post change during init doesn't leave out custom types registered later in init.
	 */
	public function test_post_change_during_init_keeps_later_custom_types() {
		global $wp_actions;
		$this->add_to_sidebar();
		$post_id = self::factory()->post->create();
		$this->render();

		\Closure::bind(
			/** @phan-closure-scope WPCOM_Widget_Recent_Comments */
			function () {
				self::$allowed_post_types = null;
			},
			null,
			WPCOM_Widget_Recent_Comments::class
		)();
		$wp_loaded = $wp_actions['wp_loaded'];
		unset( $wp_actions['wp_loaded'] );
		clean_post_cache( $post_id );
		$wp_actions['wp_loaded'] = $wp_loaded; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		register_post_type(
			'rc_custom',
			array(
				'public'   => true,
				'supports' => array( 'title', 'comments' ),
			)
		);
		$this->add_comment( self::factory()->post->create( array( 'post_type' => 'rc_custom' ) ), 'Custom', '2026-01-03 00:00:00' );
		$this->assertStringContainsString( 'Custom', $this->render( array( 'rc_custom' ) ) );
	}

	/**
	 * Post types the widget can and can't list.
	 *
	 * @return array
	 */
	public static function provide_post_types() {
		return array(
			'post'      => array( 'post', true ),
			'revision'  => array( 'revision', false ),
			'menu item' => array( 'nav_menu_item', false ),
		);
	}

	/**
	 * Media without a parent post is listed, whatever page the widget is on.
	 *
	 * @dataProvider provide_missing_parents
	 *
	 * @param int $post_parent Parent post ID.
	 */
	#[DataProvider( 'provide_missing_parents' )]
	public function test_lists_media_without_a_parent( $post_parent ) {
		$media_id = self::factory()->attachment->create( array( 'post_parent' => $post_parent ) );
		$this->add_comment( $media_id, 'Newest', '2026-01-03 00:00:00' );

		$GLOBALS['post'] = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertStringContainsString( 'Newest', $this->render() );
	}

	/**
	 * Parent IDs that don't lead to a post.
	 *
	 * @return array
	 */
	public static function provide_missing_parents() {
		return array(
			'unattached'     => array( 0 ),
			'deleted parent' => array( PHP_INT_MAX ),
		);
	}
}
