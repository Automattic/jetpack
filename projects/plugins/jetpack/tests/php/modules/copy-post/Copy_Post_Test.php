<?php
/**
 * Tests for Copy Post module.
 *
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once JETPACK__PLUGIN_DIR . 'modules/copy-post.php';

/**
 * Test class for Jetpack_Copy_Post.
 *
 * @group copy-post
 * @covers Jetpack_Copy_Post::copy_footnotes
 * @covers Jetpack_Copy_Post::copy_to_draft
 * @covers Jetpack_Copy_Post::update_post_data
 * @covers Jetpack_Copy_Post::can_copy
 */
#[Group( 'copy-post' )]
#[CoversMethod( Jetpack_Copy_Post::class, 'copy_footnotes' )]
#[CoversMethod( Jetpack_Copy_Post::class, 'copy_to_draft' )]
#[CoversMethod( Jetpack_Copy_Post::class, 'update_post_data' )]
#[CoversMethod( Jetpack_Copy_Post::class, 'can_copy' )]
class Copy_Post_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Test that copy_to_draft copies what the Copy link copies into a draft owned by the current user.
	 */
	public function test_copy_to_draft_copies_the_post_into_a_draft() {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$category_id    = self::factory()->category->create();
		$source_post_id = self::factory()->post->create(
			array(
				'post_author'    => self::factory()->user->create( array( 'role' => 'author' ) ),
				'post_title'     => 'Holiday hours',
				'post_content'   => '<p>Closed on the 25th.</p>',
				'post_excerpt'   => 'Our holiday hours.',
				'post_status'    => 'publish',
				'comment_status' => 'closed',
				'post_category'  => array( $category_id ),
				'tags_input'     => array( 'holidays' ),
			)
		);
		$thumbnail_id   = self::factory()->attachment->create();
		update_post_meta( $source_post_id, '_thumbnail_id', $thumbnail_id );
		set_post_format( $source_post_id, 'aside' );
		update_post_meta( $source_post_id, 'switch_like_status', '0' );
		update_post_meta( $source_post_id, 'sharing_disabled', '1' );

		$copied = array();
		add_action(
			'jetpack_copy_post',
			static function ( $source_post, $target_post_id ) use ( &$copied ) {
				$copied = array( $source_post->ID, $target_post_id );
			},
			10,
			2
		);

		$draft_id = ( new Jetpack_Copy_Post() )->copy_to_draft( get_post( $source_post_id ) );

		$this->assertIsInt( $draft_id );
		$draft = get_post( $draft_id );
		$this->assertSame( 'draft', $draft->post_status );
		$this->assertSame( $editor_id, (int) $draft->post_author );
		$this->assertSame( 'Holiday hours', $draft->post_title );
		$this->assertSame( '<p>Closed on the 25th.</p>', $draft->post_content );
		$this->assertSame( 'Our holiday hours.', $draft->post_excerpt );
		$this->assertSame( 'closed', $draft->comment_status );
		$this->assertEquals( array( $category_id ), wp_get_post_categories( $draft_id ) );
		$this->assertSame( array( 'holidays' ), wp_get_post_tags( $draft_id, array( 'fields' => 'names' ) ) );
		$this->assertSame( $thumbnail_id, get_post_thumbnail_id( $draft_id ) );
		$this->assertSame( 'aside', get_post_format( $draft_id ) );
		$this->assertSame( '0', get_post_meta( $draft_id, 'switch_like_status', true ) );
		$this->assertSame( '1', get_post_meta( $draft_id, 'sharing_disabled', true ) );
		$this->assertSame( array( $source_post_id, $draft_id ), $copied, 'Extensions copy their own data on jetpack_copy_post.' );
		$this->assertSame( 'publish', get_post_status( $source_post_id ) );
	}

	/**
	 * Test that copying a post preserves Jetpack SEO metadata (title, description, noindex, schema type).
	 */
	public function test_copy_post_copies_seo_meta() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$source_post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Original Post',
				'post_content' => '<p>Body</p>',
				'post_status'  => 'publish',
			)
		);
		update_post_meta( $source_post_id, 'jetpack_seo_html_title', 'Sample SEO title' );
		update_post_meta( $source_post_id, 'advanced_seo_description', 'Sample SEO description' );
		update_post_meta( $source_post_id, 'jetpack_seo_noindex', '1' );
		update_post_meta( $source_post_id, 'jetpack_seo_schema_type', 'article' );

		$draft_id = ( new Jetpack_Copy_Post() )->copy_to_draft( get_post( $source_post_id ) );

		$this->assertIsInt( $draft_id );
		$this->assertSame( 'Sample SEO title', get_post_meta( $draft_id, 'jetpack_seo_html_title', true ) );
		$this->assertSame( 'Sample SEO description', get_post_meta( $draft_id, 'advanced_seo_description', true ) );
		$this->assertSame( '1', get_post_meta( $draft_id, 'jetpack_seo_noindex', true ) );
		$this->assertSame( 'article', get_post_meta( $draft_id, 'jetpack_seo_schema_type', true ) );
	}

	/**
	 * Test that copying a post without SEO metadata does not create empty SEO meta rows.
	 */
	public function test_copy_post_omits_unset_seo_meta() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$source_post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Plain Post',
				'post_content' => '<p>Body</p>',
			)
		);

		$draft_id = ( new Jetpack_Copy_Post() )->copy_to_draft( get_post( $source_post_id ) );

		$this->assertIsInt( $draft_id );
		$this->assertFalse( metadata_exists( 'post', $draft_id, 'jetpack_seo_html_title' ) );
		$this->assertFalse( metadata_exists( 'post', $draft_id, 'advanced_seo_description' ) );
		$this->assertFalse( metadata_exists( 'post', $draft_id, 'jetpack_seo_noindex' ) );
		$this->assertFalse( metadata_exists( 'post', $draft_id, 'jetpack_seo_schema_type' ) );
	}

	/**
	 * Test that copy_to_draft returns an error, and leaves no post behind, when the content can't be copied.
	 */
	public function test_copy_to_draft_fails_when_the_content_copy_fails() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$source_post_id = self::factory()->post->create( array( 'post_title' => 'Holiday hours' ) );
		$target_post_id = 0;
		// wp_update_post() refuses a post with no title, content or excerpt.
		add_filter(
			'jetpack_copy_post_data',
			static function ( $data, $source_post, $id ) use ( &$target_post_id ) {
				$target_post_id = $id;
				return array_merge(
					$data,
					array(
						'post_title'   => '',
						'post_content' => '',
						'post_excerpt' => '',
					)
				);
			},
			10,
			3
		);

		$result = ( new Jetpack_Copy_Post() )->copy_to_draft( get_post( $source_post_id ) );

		$this->assertWPError( $result );
		$this->assertSame( 'jetpack_copy_post_failed', $result->get_error_code() );
		$this->assertGreaterThan( 0, $target_post_id );
		$this->assertNull( get_post( $target_post_id ) );
	}

	/**
	 * Test that the Copy link still copies the source post into the auto-draft post-new.php creates.
	 */
	public function test_update_post_data_copies_into_the_new_post() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$source_post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Holiday hours',
				'post_content' => '<p>Closed on the 25th.</p>',
			)
		);
		$target_post_id = self::factory()->post->create( array( 'post_status' => 'auto-draft' ) );

		$_GET['jetpack-copy'] = (string) $source_post_id;
		try {
			( new Jetpack_Copy_Post() )->update_post_data( $target_post_id, get_post( $target_post_id ), false );
		} finally {
			unset( $_GET['jetpack-copy'] );
		}

		$target_post = get_post( $target_post_id );
		$this->assertSame( 'Holiday hours', $target_post->post_title );
		$this->assertSame( '<p>Closed on the 25th.</p>', $target_post->post_content );
	}

	/**
	 * Cases for can_copy().
	 *
	 * @return array[] Role of the current user, whether they wrote the post, post type, expected result.
	 */
	public static function provide_can_copy_cases() {
		return array(
			'author copying their own post'       => array( 'author', true, 'post', true ),
			'author copying another user\'s post' => array( 'author', false, 'post', false ),
			'administrator copying a pattern'     => array( 'administrator', false, 'wp_block', false ),
		);
	}

	/**
	 * Test that can_copy() allows only posts the user can edit, of post types Copy Post supports.
	 *
	 * @dataProvider provide_can_copy_cases
	 *
	 * @param string $role      Role of the current user.
	 * @param bool   $is_author Whether the current user wrote the post.
	 * @param string $post_type Post type of the post.
	 * @param bool   $expected  Whether the user can copy it.
	 */
	#[DataProvider( 'provide_can_copy_cases' )]
	public function test_can_copy( $role, $is_author, $post_type, $expected ) {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => $post_type,
				'post_status' => 'publish',
				'post_author' => $is_author ? $user_id : self::factory()->user->create( array( 'role' => 'editor' ) ),
			)
		);
		wp_set_current_user( $user_id );

		$this->assertSame( $expected, ( new Jetpack_Copy_Post() )->can_copy( get_post( $post_id ) ) );
	}

	/**
	 * Test that copy_footnotes copies and regenerates footnote IDs.
	 */
	public function test_copy_footnotes_regenerates_ids() {
		$copy_post = new Jetpack_Copy_Post();

		// Create source post with footnotes.
		$old_id         = 'abc12345-1234-1234-1234-123456789abc';
		$source_post_id = self::factory()->post->create();
		$source_post    = get_post( $source_post_id );

		$footnotes_meta = wp_json_encode(
			array(
				array(
					'id'      => $old_id,
					'content' => 'Test footnote',
				),
			),
			JSON_UNESCAPED_SLASHES
		);
		update_post_meta( $source_post_id, 'footnotes', $footnotes_meta );

		// Create target post.
		$target_post_id = self::factory()->post->create();

		// Prepare data array as the filter would receive it.
		$data = array(
			'ID'           => $target_post_id,
			'post_content' => '<p>Text with footnote<sup data-fn="' . $old_id . '" class="fn"><a href="#' . $old_id . '" id="' . $old_id . '-link">1</a></sup></p>',
		);

		// Call the method.
		$result = $copy_post->copy_footnotes( $data, $source_post, $target_post_id );

		// Assert old ID is not in content.
		$this->assertStringNotContainsString( $old_id, $result['post_content'] );

		// Assert footnotes meta is queued for the target.
		$target_footnotes = $result['meta_input']['footnotes'];
		$this->assertNotEmpty( $target_footnotes );

		// Assert new ID is a valid UUID and different from old.
		$decoded = json_decode( $target_footnotes, true );
		$this->assertIsArray( $decoded );
		$new_id = $decoded[0]['id'];
		$this->assertNotEquals( $old_id, $new_id );
		$this->assertMatchesRegularExpression(
			'/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
			$new_id
		);

		// Assert new ID is in content.
		$this->assertStringContainsString( 'data-fn="' . $new_id . '"', $result['post_content'] );
		$this->assertStringContainsString( 'href="#' . $new_id . '"', $result['post_content'] );
		$this->assertStringContainsString( 'id="' . $new_id . '-link"', $result['post_content'] );
	}

	/**
	 * Test that copy_footnotes returns unmodified data when no footnotes exist.
	 */
	public function test_copy_footnotes_no_footnotes() {
		$copy_post = new Jetpack_Copy_Post();

		$source_post_id = self::factory()->post->create();
		$source_post    = get_post( $source_post_id );
		$target_post_id = self::factory()->post->create();

		$data = array(
			'ID'           => $target_post_id,
			'post_content' => '<p>No footnotes here</p>',
		);

		$result = $copy_post->copy_footnotes( $data, $source_post, $target_post_id );

		$this->assertEquals( $data, $result );
	}

	/**
	 * Test that copy_footnotes handles empty footnotes meta.
	 */
	public function test_copy_footnotes_empty_meta() {
		$copy_post = new Jetpack_Copy_Post();

		$source_post_id = self::factory()->post->create();
		$source_post    = get_post( $source_post_id );
		update_post_meta( $source_post_id, 'footnotes', '' );

		$target_post_id = self::factory()->post->create();

		$data = array(
			'ID'           => $target_post_id,
			'post_content' => '<p>Content</p>',
		);

		$result = $copy_post->copy_footnotes( $data, $source_post, $target_post_id );

		$this->assertEquals( $data, $result );
	}

	/**
	 * Test that copy_footnotes handles invalid JSON gracefully.
	 */
	public function test_copy_footnotes_invalid_json() {
		$copy_post = new Jetpack_Copy_Post();

		$source_post_id = self::factory()->post->create();
		$source_post    = get_post( $source_post_id );
		update_post_meta( $source_post_id, 'footnotes', 'not valid json' );

		$target_post_id = self::factory()->post->create();

		$data = array(
			'ID'           => $target_post_id,
			'post_content' => '<p>Content</p>',
		);

		$result = $copy_post->copy_footnotes( $data, $source_post, $target_post_id );

		$this->assertEquals( $data, $result );
	}

	/**
	 * Test that copy_footnotes handles empty array gracefully.
	 */
	public function test_copy_footnotes_empty_array() {
		$copy_post = new Jetpack_Copy_Post();

		$source_post_id = self::factory()->post->create();
		$source_post    = get_post( $source_post_id );
		update_post_meta( $source_post_id, 'footnotes', '[]' );

		$target_post_id = self::factory()->post->create();

		$data = array(
			'ID'           => $target_post_id,
			'post_content' => '<p>Content</p>',
		);

		$result = $copy_post->copy_footnotes( $data, $source_post, $target_post_id );

		$this->assertEquals( $data, $result );
	}

	/**
	 * Test that multiple footnotes each get unique IDs.
	 */
	public function test_copy_footnotes_multiple_footnotes() {
		$copy_post = new Jetpack_Copy_Post();

		$old_id_1 = 'id111111-1111-1111-1111-111111111111';
		$old_id_2 = 'id222222-2222-2222-2222-222222222222';

		$source_post_id = self::factory()->post->create();
		$source_post    = get_post( $source_post_id );

		$footnotes_meta = wp_json_encode(
			array(
				array(
					'id'      => $old_id_1,
					'content' => 'First footnote',
				),
				array(
					'id'      => $old_id_2,
					'content' => 'Second footnote',
				),
			),
			JSON_UNESCAPED_SLASHES
		);
		update_post_meta( $source_post_id, 'footnotes', $footnotes_meta );

		$target_post_id = self::factory()->post->create();

		$data = array(
			'ID'           => $target_post_id,
			'post_content' => '<p>First<sup data-fn="' . $old_id_1 . '" class="fn"><a href="#' . $old_id_1 . '" id="' . $old_id_1 . '-link">1</a></sup> Second<sup data-fn="' . $old_id_2 . '" class="fn"><a href="#' . $old_id_2 . '" id="' . $old_id_2 . '-link">2</a></sup></p>',
		);

		$result = $copy_post->copy_footnotes( $data, $source_post, $target_post_id );

		// Get the new IDs from meta.
		$target_footnotes = json_decode( $result['meta_input']['footnotes'], true );
		$this->assertIsArray( $target_footnotes );
		$new_id_1 = $target_footnotes[0]['id'];
		$new_id_2 = $target_footnotes[1]['id'];

		// Assert both IDs are unique and different from originals.
		$this->assertNotEquals( $old_id_1, $new_id_1 );
		$this->assertNotEquals( $old_id_2, $new_id_2 );
		$this->assertNotEquals( $new_id_1, $new_id_2 );

		// Assert old IDs are not in content.
		$this->assertStringNotContainsString( $old_id_1, $result['post_content'] );
		$this->assertStringNotContainsString( $old_id_2, $result['post_content'] );

		// Assert content has new IDs.
		$this->assertStringContainsString( 'data-fn="' . $new_id_1 . '"', $result['post_content'] );
		$this->assertStringContainsString( 'data-fn="' . $new_id_2 . '"', $result['post_content'] );
	}

	/**
	 * Test that footnote content is preserved.
	 */
	public function test_copy_footnotes_preserves_content() {
		$copy_post = new Jetpack_Copy_Post();

		$old_id           = 'abc12345-1234-1234-1234-123456789abc';
		$footnote_content = 'This is <em>important</em> footnote content.';

		$source_post_id = self::factory()->post->create();
		$source_post    = get_post( $source_post_id );

		$footnotes_meta = wp_json_encode(
			array(
				array(
					'id'      => $old_id,
					'content' => $footnote_content,
				),
			),
			JSON_UNESCAPED_SLASHES
		);
		update_post_meta( $source_post_id, 'footnotes', $footnotes_meta );

		$target_post_id = self::factory()->post->create();

		$data = array(
			'ID'           => $target_post_id,
			'post_content' => '<p>Text<sup data-fn="' . $old_id . '"></sup></p>',
		);

		$result = $copy_post->copy_footnotes( $data, $source_post, $target_post_id );

		// Assert footnote content is preserved.
		$target_footnotes = json_decode( $result['meta_input']['footnotes'], true );
		$this->assertIsArray( $target_footnotes );
		$this->assertEquals( $footnote_content, $target_footnotes[0]['content'] );
	}

	/**
	 * Test that update_content saves footnotes whose content has quotes and backslashes.
	 */
	public function test_update_content_preserves_footnotes_with_link() {
		$copy_post = new Jetpack_Copy_Post();

		$footnote_content = 'See <a href="https://example.com">this link</a> and C:\\path.';

		$source_post_id = self::factory()->post->create();
		$footnotes_meta = wp_json_encode(
			array(
				array(
					'id'      => 'abc12345-1234-1234-1234-123456789abc',
					'content' => $footnote_content,
				),
			),
			JSON_UNESCAPED_SLASHES
		);
		update_post_meta( $source_post_id, 'footnotes', wp_slash( $footnotes_meta ) );
		$target_post_id = self::factory()->post->create();

		$method = new ReflectionMethod( Jetpack_Copy_Post::class, 'update_content' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$method->invoke( $copy_post, get_post( $source_post_id ), $target_post_id );

		$target_footnotes = json_decode( get_post_meta( $target_post_id, 'footnotes', true ), true );
		$this->assertIsArray( $target_footnotes );
		$this->assertSame( $footnote_content, $target_footnotes[0]['content'] );
	}

	/**
	 * Test that update_content preserves backslashes in post fields.
	 */
	public function test_update_content_preserves_backslashes() {
		$copy_post = new Jetpack_Copy_Post();

		$source_content = "Code: \\t is a tab, \\n is a newline, \\\\ is a backslash";
		$source_excerpt = "Excerpt with \\t tab";
		$source_title   = "Title with \\t tab";

		$source_post_id = self::factory()->post->create(
			wp_slash(
				array(
					'post_content' => $source_content,
					'post_excerpt' => $source_excerpt,
					'post_title'   => $source_title,
				)
			)
		);
		$source_post    = get_post( $source_post_id );
		$target_post_id = self::factory()->post->create();

		$method = new ReflectionMethod( Jetpack_Copy_Post::class, 'update_content' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$method->invoke( $copy_post, $source_post, $target_post_id );

		$target_post = get_post( $target_post_id );
		$this->assertSame( $source_content, $target_post->post_content, 'Backslashes in post_content should be preserved' );
		$this->assertSame( $source_excerpt, $target_post->post_excerpt, 'Backslashes in post_excerpt should be preserved' );
		$this->assertSame( $source_title, $target_post->post_title, 'Backslashes in post_title should be preserved' );
	}
}
