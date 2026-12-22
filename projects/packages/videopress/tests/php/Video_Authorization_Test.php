<?php
/**
 * Tests for VideoPress playback authorization.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use WorDBless\BaseTestCase;

/**
 * Authorization test suite for Access_Control::is_current_user_authed_for_video.
 */
class Video_Authorization_Test extends BaseTestCase {

	/**
	 * Set up before each test.
	 */
	protected function set_up() {
		/*
		 * The WorDBless write pipeline stores the kses-slashed content verbatim, which
		 * corrupts block-attribute JSON ({"ref":1} becomes {\"ref\":1}). Real inserts by
		 * users with unfiltered_html skip these filters, so removing them here keeps the
		 * stored content faithful without changing what is being tested.
		 */
		kses_remove_filters();
	}

	/**
	 * Clean up after each test.
	 */
	protected function tear_down() {
		wp_set_current_user( 0 );
		$GLOBALS['wp_query'] = $GLOBALS['wp_the_query'];
		remove_all_filters( 'stylesheet' );
		remove_all_filters( 'get_the_terms' );
		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ], $GLOBALS['__vp_memberships_access_level'], $GLOBALS['__vp_memberships_has_access'] );
		unregister_post_type( 'vp_test_unlisted' );
		\WorDBless\Posts::init()->clear_all_posts();
		// Clear cached GUID-list transients: post ids are reused across tests once the
		// posts table is emptied, so a stale videopress_guids_v2_{id} entry from one test
		// would otherwise satisfy (or poison) the lookup in the next.
		\WorDBless\Options::init()->clear_options();
	}

	/**
	 * A subscriber passing a post_id that has no relationship to the requested guid
	 * must not be authorized, even though the user can read that post.
	 */
	public function test_subscriber_with_unrelated_post_id_is_denied_for_private_video() {
		$guid = 'aBcDeF12';
		$this->create_private_videopress_attachment( $guid );
		$unrelated = wp_insert_post(
			array(
				'post_title'   => 'Unrelated',
				'post_content' => 'No video embedded here.',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $unrelated ) );
	}

	/**
	 * A post whose content contains a [videopress GUID] shortcode is a legitimate embedding context.
	 */
	public function test_subscriber_with_shortcode_embedded_post_id_is_authorized_for_private_video() {
		$guid = 'sHoRt123';
		$this->create_private_videopress_attachment( $guid );
		$embedding = wp_insert_post(
			array(
				'post_title'   => 'Shortcode embed',
				'post_content' => 'Intro [videopress ' . $guid . '] trailing.',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * A core/embed block whose URL points at a VideoPress video is a legitimate embedding context.
	 */
	public function test_subscriber_with_videopress_url_embed_post_id_is_authorized_for_private_video() {
		$guid = 'eMbEd123';
		$this->create_private_videopress_attachment( $guid );
		$embedding = wp_insert_post(
			array(
				'post_title'   => 'oEmbed VideoPress URL',
				'post_content' => '<figure><div>https://videopress.com/v/' . $guid . '</div></figure>',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * A file-host VideoPress URL (as produced by the core [video] shortcode override) is a legitimate embedding context.
	 */
	public function test_subscriber_with_file_host_videopress_url_embed_post_id_is_authorized_for_private_video() {
		$guid = 'fIleUrl1';
		$this->create_private_videopress_attachment( $guid );
		$embedding = wp_insert_post(
			array(
				'post_title'   => 'File-host VideoPress URL',
				'post_content' => '<figure><div>https://videos.videopress.com/' . $guid . '/original.mp4</div></figure>',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * A guid that appears only as a substring of an unrelated URL must not be accepted as proof.
	 */
	public function test_subscriber_is_denied_when_guid_appears_only_in_unrelated_url() {
		$guid = 'uRlOnly1';
		$this->create_private_videopress_attachment( $guid );
		$embedding = wp_insert_post(
			array(
				'post_title'   => 'Unrelated URL',
				'post_content' => 'See https://example.com/path/' . $guid . '/extra for details.',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * The [wpvideo GUID] legacy shortcode is also a legitimate embedding context.
	 */
	public function test_subscriber_with_wpvideo_shortcode_embedded_post_id_is_authorized_for_private_video() {
		$guid = 'wPvDo123';
		$this->create_private_videopress_attachment( $guid );
		$embedding = wp_insert_post(
			array(
				'post_title'   => 'Legacy shortcode',
				'post_content' => '[wpvideo ' . $guid . ']',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * A shortcode that carries the requested guid as a named attribute (not the positional
	 * video id) must not be accepted as proof of embedding.
	 */
	public function test_subscriber_is_denied_when_guid_appears_only_as_named_shortcode_attribute() {
		$guid = 'nAmEd123';
		$this->create_private_videopress_attachment( $guid );
		$post_with_guid_as_attr_name = wp_insert_post(
			array(
				'post_title'   => 'Guid as attribute name',
				'post_content' => '[videopress other-video ' . $guid . '="1"]',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $post_with_guid_as_attr_name ) );
	}

	/**
	 * A guid whose shortcode appears inside post content but for a DIFFERENT guid
	 * must not authorize a forged request.
	 */
	public function test_subscriber_with_post_embedding_different_guid_is_denied() {
		$target_guid = 'tArGet12';
		$other_guid  = 'oThEr123';
		$this->create_private_videopress_attachment( $target_guid );
		$this->create_private_videopress_attachment( $other_guid );
		$post_with_other_video = wp_insert_post(
			array(
				'post_title'   => 'Embeds a different video',
				'post_content' => '[videopress ' . $other_guid . ']',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $target_guid, $post_with_other_video ) );
	}

	/**
	 * Supplying post_id = 0 against a private video must deny access.
	 */
	public function test_subscriber_with_zero_post_id_is_denied_for_private_video() {
		$guid = 'zEr01234';
		$this->create_private_videopress_attachment( $guid );
		$this->set_current_user_role( 'subscriber' );

		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, 0 ) );
	}

	/**
	 * Public videos must remain accessible no matter what post_id the caller supplies.
	 */
	public function test_public_video_is_authorized_regardless_of_post_id() {
		$guid = 'pUbL1234';
		$this->create_public_videopress_attachment( $guid );
		$unrelated = wp_insert_post(
			array(
				'post_title'   => 'Unrelated',
				'post_content' => 'Nothing.',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $unrelated ) );
	}

	/**
	 * Users with upload_files continue to short-circuit to authorized for any guid.
	 */
	public function test_author_with_upload_files_is_authorized_via_shortcut() {
		$guid = 'aUtHr123';
		$this->create_private_videopress_attachment( $guid );
		$unrelated = wp_insert_post(
			array(
				'post_title'   => 'Unrelated',
				'post_content' => 'No video.',
				'post_status'  => 'publish',
			)
		);
		$this->set_current_user_role( 'author' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $unrelated ) );
	}

	/**
	 * When the guid does not correspond to any known attachment, access is denied.
	 */
	public function test_unknown_guid_is_denied() {
		$this->set_current_user_role( 'subscriber' );

		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( 'nOwHeRe0', 0 ) );
	}

	/**
	 * On WordPress.com, where sites share one videos table, uploaders are authorized only for the current site's videos.
	 *
	 * @dataProvider wpcom_video_owner_provider
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param int  $owner_offset 0 when the current site owns the video, 1 for another site.
	 * @param bool $expected     Whether playback is authorized.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'wpcom_video_owner_provider' )]
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_wpcom_authorizes_only_videos_of_the_current_site( $owner_offset, $expected ) {
		define( 'IS_WPCOM', true );
		require_once __DIR__ . '/stubs/wpcom-video-lookups.php';
		// The videos table returns blog_id as a string.
		$GLOBALS['vp_channel_test_video_info'] = (object) array(
			'guid'    => 'wPcOm123',
			'blog_id' => (string) ( get_current_blog_id() + $owner_offset ),
			'post_id' => '6',
		);
		$this->set_current_user_role( 'author' );

		$this->assertSame( $expected, Access_Control::instance()->is_current_user_authed_for_video( 'wPcOm123', 0 ) );
	}

	/**
	 * Which site owns the video, for an uploader on the current site.
	 *
	 * @return array
	 */
	public static function wpcom_video_owner_provider() {
		return array(
			'another site\'s video' => array( 1, false ),
			'this site\'s video'    => array( 0, true ),
		);
	}

	/**
	 * @dataProvider unpublished_embedding_provider
	 * @param string $post_status The embedding post status.
	 * @param int    $privacy_setting The video's privacy setting.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'unpublished_embedding_provider' )]
	public function test_unpublished_embed_does_not_authorize_private_video( $post_status, $privacy_setting ) {
		$guid = 'dRaFt123';
		$this->create_videopress_attachment( $guid, $privacy_setting );
		update_option( 'videopress_private_enabled_for_site', true );
		$this->set_current_user_role( 'contributor' );
		kses_remove_filters();
		$embedding = wp_insert_post(
			array(
				'post_author'  => get_current_user_id(),
				'post_content' => '<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->',
				'post_status'  => $post_status,
				'post_date'    => 'future' === $post_status ? gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) : '',
			)
		);

		$this->assertFalse( current_user_can( 'upload_files' ) );
		$this->assertSame( $post_status, get_post_status( $embedding ) );
		$this->assertTrue( current_user_can( 'read_post', $embedding ) );
		$this->assertContains( $guid, Access_Control::build_and_cache_post_guids( $embedding ) );
		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding, 123 ) );
	}

	/**
	 * Unpublished embedding states for explicit and site-default private videos.
	 *
	 * @return array
	 */
	public static function unpublished_embedding_provider() {
		$cases = array();
		foreach ( array( 'draft', 'pending', 'auto-draft', 'future', 'private', 'trash' ) as $status ) {
			$cases[ $status . '-private' ]      = array( $status, \VIDEOPRESS_PRIVACY::IS_PRIVATE );
			$cases[ $status . '-site-default' ] = array( $status, \VIDEOPRESS_PRIVACY::SITE_DEFAULT );
		}
		return $cases;
	}

	/**
	 * The post status must be checked even when the embedding GUID list is cached.
	 */
	public function test_previously_published_embed_does_not_authorize_after_unpublishing() {
		$guid = 'uNpUb123';
		$this->create_private_videopress_attachment( $guid );
		$embedding = $this->create_embedding_post( '[videopress ' . $guid . ']' );
		$this->set_current_user_role( 'contributor' );
		wp_update_post(
			array(
				'ID'          => $embedding,
				'post_author' => get_current_user_id(),
			)
		);
		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );

		wp_update_post(
			array(
				'ID'          => $embedding,
				'post_status' => 'draft',
			)
		);
		set_transient( 'videopress_guids_v2_' . $embedding, array( $guid ), HOUR_IN_SECONDS );
		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	public function test_invalid_embedding_context_does_not_use_global_post() {
		$guid = 'gLoBa123';
		$this->create_private_videopress_attachment( $guid );
		$embedding = $this->create_embedding_post( '[videopress ' . $guid . ']' );
		$unrelated = $this->create_embedding_post( 'Unrelated content.' );
		$this->set_current_user_role( 'subscriber' );
		$original_post   = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = get_post( $embedding );

		try {
			$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, 0 ) );
			$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $unrelated ) );
		} finally {
			$GLOBALS['post'] = $original_post;
		}
	}

	/**
	 * A page that embeds the video only through a synced pattern (core/block ref) is a
	 * legitimate embedding context: parse_blocks() does not expand the ref, so the
	 * authorization scan must resolve it manually.
	 */
	public function test_subscriber_with_synced_pattern_embedded_post_id_is_authorized_for_private_video() {
		$guid = 'sYnCed12';
		$this->create_private_videopress_attachment( $guid );
		$pattern_id = $this->create_synced_pattern(
			'<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->'
		);
		$embedding  = $this->create_embedding_post( '<!-- wp:block {"ref":' . $pattern_id . '} /-->' );
		$this->set_current_user_role( 'subscriber' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * A synced pattern nested inside another synced pattern is still resolved.
	 */
	public function test_subscriber_with_nested_synced_pattern_embedded_post_id_is_authorized_for_private_video() {
		$guid = 'nEsTed12';
		$this->create_private_videopress_attachment( $guid );
		$inner_id  = $this->create_synced_pattern(
			'<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->'
		);
		$outer_id  = $this->create_synced_pattern(
			'<!-- wp:block {"ref":' . $inner_id . '} /-->'
		);
		$embedding = $this->create_embedding_post( '<!-- wp:block {"ref":' . $outer_id . '} /-->' );
		$this->set_current_user_role( 'subscriber' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * A self-referencing synced pattern must terminate and deny when the guid is absent.
	 */
	public function test_self_referencing_synced_pattern_terminates_and_denies_unrelated_guid() {
		$guid = 'cYcLe123';
		$this->create_private_videopress_attachment( $guid );
		$pattern_id = $this->create_synced_pattern( 'placeholder' );
		wp_update_post(
			array(
				'ID'           => $pattern_id,
				'post_content' => '<!-- wp:block {"ref":' . $pattern_id . '} /-->',
			)
		);
		$embedding = $this->create_embedding_post( '<!-- wp:block {"ref":' . $pattern_id . '} /-->' );
		$this->set_current_user_role( 'subscriber' );

		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * A ref pointing at a non-published pattern is not proof of embedding — core skips
	 * rendering those, so authorization must not accept them either.
	 */
	public function test_subscriber_with_trashed_synced_pattern_is_denied() {
		$guid = 'tRaShd12';
		$this->create_private_videopress_attachment( $guid );
		$pattern_id = $this->create_synced_pattern(
			'<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->'
		);
		wp_update_post(
			array(
				'ID'          => $pattern_id,
				'post_status' => 'trash',
			)
		);
		$embedding = $this->create_embedding_post( '<!-- wp:block {"ref":' . $pattern_id . '} /-->' );
		$this->set_current_user_role( 'subscriber' );

		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * A page embedding the video through a Video Playlist block is a legitimate embedding
	 * context: the guid lives in the playlist block's videos attribute, not in a
	 * videopress/video block.
	 */
	public function test_subscriber_with_playlist_block_embedded_post_id_is_authorized_for_private_video() {
		$guid = 'pLaYls12';
		$this->create_private_videopress_attachment( $guid );
		$embedding = $this->create_embedding_post(
			'<!-- wp:videopress/playlist {"videos":[{"guid":"' . $guid . '","durationMs":1000,"height":720}]} /-->'
		);
		$this->set_current_user_role( 'subscriber' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * A playlist block inside a synced pattern combines both resolution paths.
	 */
	public function test_subscriber_with_playlist_block_inside_synced_pattern_is_authorized_for_private_video() {
		$guid = 'pLpAtt12';
		$this->create_private_videopress_attachment( $guid );
		$pattern_id = $this->create_synced_pattern(
			'<!-- wp:videopress/playlist {"videos":[{"guid":"' . $guid . '","durationMs":1000,"height":720}]} /-->'
		);
		$embedding  = $this->create_embedding_post( '<!-- wp:block {"ref":' . $pattern_id . '} /-->' );
		$this->set_current_user_role( 'subscriber' );

		$this->assertTrue( Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * @dataProvider password_protected_post_provider
	 * @param array $post     Overrides for the embedding post: access_level, password, post_type, privacy.
	 * @param array $visitor  Overrides for the visitor: role (null when logged out), membership, entered_password.
	 * @param bool  $expected Whether playback is allowed.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'password_protected_post_provider' )]
	public function test_password_protected_post_requires_the_password_for_private_video( $post, $visitor, $expected ) {
		require_once __DIR__ . '/mocks/class-jetpack-memberships.php';
		$post    = array_merge(
			array(
				'access_level' => 'everybody',
				'password'     => 'secret',
				'post_type'    => 'post',
				'privacy'      => \VIDEOPRESS_PRIVACY::IS_PRIVATE,
			),
			$post
		);
		$visitor = array_merge(
			array(
				'role'             => 'subscriber',
				'membership'       => true,
				'entered_password' => false,
			),
			$visitor
		);

		$guid = 'pAsSwd12';
		$this->create_videopress_attachment( $guid, $post['privacy'] );
		update_option( 'videopress_private_enabled_for_site', true );
		if ( ! post_type_exists( $post['post_type'] ) ) {
			register_post_type( $post['post_type'], array( 'public' => false ) );
		}
		$embedding = wp_insert_post(
			array(
				'post_title'    => 'Password protected',
				'post_content'  => '[videopress ' . $guid . ']',
				'post_status'   => 'publish',
				'post_type'     => $post['post_type'],
				'post_password' => $post['password'],
			)
		);

		$GLOBALS['__vp_memberships_access_level'] = $post['access_level'];
		$GLOBALS['__vp_memberships_has_access']   = $visitor['membership'];
		if ( $visitor['entered_password'] ) {
			require_once ABSPATH . WPINC . '/class-phpass.php';
			$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = ( new \PasswordHash( 8, true ) )->HashPassword( 'secret' );
		}
		if ( null !== $visitor['role'] ) {
			$this->set_current_user_role( $visitor['role'] );
		}

		$this->assertSame( $expected, Access_Control::instance()->is_current_user_authed_for_video( $guid, $embedding ) );
	}

	/**
	 * Post and visitor states around the post password, for a post open to everybody and a subscriber-only post.
	 *
	 * @return array
	 */
	public static function password_protected_post_provider() {
		$subscriber_only = array( 'access_level' => 'subscribers' );
		$entered         = array( 'entered_password' => true );
		return array(
			'open post, password not entered'            => array( array(), array(), false ),
			'open post, password entered'                => array( array(), $entered, true ),
			'subscriber-only post, password not entered' => array( $subscriber_only, array(), false ),
			'subscriber-only post, password entered'     => array( $subscriber_only, $entered, true ),
			'subscriber-only post without a password, member' => array( $subscriber_only + array( 'password' => '' ), array(), true ),
			'subscriber-only post, password entered, not member' => array( $subscriber_only, $entered + array( 'membership' => false ), false ),
			'site-default private video, password not entered' => array( array( 'privacy' => \VIDEOPRESS_PRIVACY::SITE_DEFAULT ), array(), false ),
			'non-public post type without a password, logged-out member' => array(
				$subscriber_only + array(
					'password'  => '',
					'post_type' => 'vp_test_unlisted',
				),
				array( 'role' => null ),
				true,
			),
		);
	}

	/**
	 * @dataProvider rendered_guid_provider
	 * @param string $queried  The request's queried post: 'self', 'other' or 'none'.
	 * @param bool   $expected Whether playback is allowed.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'rendered_guid_provider' )]
	public function test_rendered_guid_authorizes_only_on_the_page_of_its_post( $queried, $expected ) {
		$guid     = 'rEnDrd12';
		$post_id  = $this->create_embedding_post( 'No video embedded here.' );
		$other_id = $this->create_embedding_post( 'Another page.' );
		$this->create_private_videopress_attachment( $guid );
		$queried_ids = array(
			'self'  => $post_id,
			'other' => $other_id,
			'none'  => 0,
		);
		$this->serve( $queried_ids[ $queried ] );

		Access_Control::ensure_post_guids_cached( $post_id, $guid );
		$this->set_current_user_role( 'subscriber' );

		$this->assertSame( $expected, Access_Control::instance()->is_current_user_authed_for_video( $guid, $post_id ) );
	}

	/**
	 * Where a block rendering a video sits, relative to the request.
	 *
	 * @return array
	 */
	public static function rendered_guid_provider() {
		return array(
			'post page'                  => array( 'self', true ),
			'loop entry on another page' => array( 'other', false ),
			'loop entry on an archive'   => array( 'none', false ),
		);
	}

	/**
	 * Content rendered while a submission is handled, before the page itself renders, does not vouch for its videos.
	 *
	 * @dataProvider request_method_provider
	 * @param string $method   The request method.
	 * @param bool   $expected Whether playback is allowed.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'request_method_provider' )]
	public function test_guid_rendered_on_template_redirect_authorizes_only_outside_submissions( $method, $expected ) {
		$guid    = 'sUbMit12';
		$post_id = $this->create_embedding_post( 'No video embedded here.' );
		$this->create_private_videopress_attachment( $guid );
		$this->serve( $post_id );

		$previous_method           = $_SERVER['REQUEST_METHOD'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$_SERVER['REQUEST_METHOD'] = $method;
		remove_all_actions( 'template_redirect' );
		add_action(
			'template_redirect',
			function () use ( $post_id, $guid ) {
				Access_Control::ensure_post_guids_cached( $post_id, $guid );
			}
		);
		do_action( 'template_redirect' );
		$_SERVER['REQUEST_METHOD'] = $previous_method;

		$this->set_current_user_role( 'subscriber' );

		$this->assertSame( $expected, Access_Control::instance()->is_current_user_authed_for_video( $guid, $post_id ) );
	}

	/**
	 * A GUID list saved under an earlier version's key, which a submission could have filled, is ignored.
	 *
	 * @dataProvider guid_cache_key_provider
	 * @param string $prefix   The transient key prefix the list was saved under.
	 * @param bool   $expected Whether playback is allowed.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'guid_cache_key_provider' )]
	public function test_guid_list_saved_by_earlier_version_is_ignored( $prefix, $expected ) {
		$guid    = 'oLdKey12';
		$post_id = $this->create_embedding_post( 'No video embedded here.' );
		$this->create_private_videopress_attachment( $guid );
		set_transient( $prefix . $post_id, array( $guid ), HOUR_IN_SECONDS );
		$this->set_current_user_role( 'subscriber' );

		$this->assertSame( $expected, Access_Control::instance()->is_current_user_authed_for_video( $guid, $post_id ) );
	}

	/**
	 * Transient key prefixes for test_guid_list_saved_by_earlier_version_is_ignored.
	 *
	 * @return array
	 */
	public static function guid_cache_key_provider() {
		return array(
			'earlier version' => array( 'videopress_guids_', false ),
			'current version' => array( 'videopress_guids_v2_', true ),
		);
	}

	/**
	 * Request methods for test_guid_rendered_on_template_redirect_authorizes_only_outside_submissions.
	 *
	 * @return array
	 */
	public static function request_method_provider() {
		return array(
			'submission'                           => array( 'POST', false ),
			'page a plugin renders from this hook' => array( 'GET', true ),
		);
	}

	/**
	 * A GUID list cached for the video's own attachment, as an earlier version recorded it, is not trusted.
	 */
	public function test_cached_guid_on_own_attachment_does_not_authorize() {
		$guid          = 'oWnAtt12';
		$attachment_id = $this->create_private_videopress_attachment( $guid );
		set_transient( 'videopress_guids_v2_' . $attachment_id, array( $guid ), HOUR_IN_SECONDS );
		$this->set_current_user_role( 'subscriber' );

		$this->assertFalse( Access_Control::instance()->is_current_user_authed_for_video( $guid, $attachment_id ) );
	}

	/**
	 * @dataProvider block_template_provider
	 * @param string      $theme    The theme the template belongs to.
	 * @param string      $status   The template's post status.
	 * @param string|null $role     The visitor's role, or null when logged out.
	 * @param bool        $expected Whether playback is allowed.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'block_template_provider' )]
	public function test_private_video_in_block_template( $theme, $status, $role, $expected ) {
		$guid = 'tEmPlt12';
		$this->create_private_videopress_attachment( $guid );
		$template_id = (int) wp_insert_post(
			array(
				'post_title'   => '404',
				'post_name'    => '404',
				'post_content' => '<!-- wp:videopress/video {"guid":"' . $guid . '"} /-->',
				'post_status'  => $status,
				'post_type'    => 'wp_template',
			)
		);
		// WorDBless stores no terms and has no theme, so supply both.
		add_filter( 'stylesheet', fn () => 'active-theme' );
		add_filter(
			'get_the_terms',
			fn ( $terms, $post_id, $taxonomy ) => 'wp_theme' === $taxonomy && $template_id === $post_id ? array( (object) array( 'name' => $theme ) ) : $terms,
			10,
			3
		);
		if ( null !== $role ) {
			$this->set_current_user_role( $role );
		}

		$this->assertSame( $expected, Access_Control::instance()->is_current_user_authed_for_video( $guid, $template_id ) );
	}

	/**
	 * Template and visitor states for a private video placed in a block template.
	 *
	 * @return array
	 */
	public static function block_template_provider() {
		return array(
			'active theme, subscriber'     => array( 'active-theme', 'publish', 'subscriber', true ),
			'active theme, logged out'     => array( 'active-theme', 'publish', null, false ),
			'active theme, draft template' => array( 'active-theme', 'draft', 'subscriber', false ),
			'inactive theme, subscriber'   => array( 'other-theme', 'publish', 'subscriber', false ),
		);
	}

	/**
	 * Create a synced pattern (wp_block post) with the given content.
	 *
	 * @param string $content The pattern content.
	 * @return int The pattern post id.
	 */
	private function create_synced_pattern( $content ) {
		return (int) wp_insert_post(
			array(
				'post_title'   => 'Synced pattern',
				'post_content' => $content,
				'post_status'  => 'publish',
				'post_type'    => 'wp_block',
			)
		);
	}

	/**
	 * Create a published post embedding the given (possibly block-comment) content.
	 *
	 * @param string $content The post content.
	 * @return int The post id.
	 */
	private function create_embedding_post( $content ) {
		return (int) wp_insert_post(
			array(
				'post_title'   => 'Embedding post',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);
	}

	/**
	 * Create a VideoPress attachment with a given privacy setting.
	 *
	 * @param string $guid            The VideoPress guid to associate.
	 * @param int    $privacy_setting The privacy setting constant to seed.
	 * @return int The attachment post id.
	 */
	private function create_videopress_attachment( $guid, $privacy_setting ) {
		$attachment_id = (int) wp_insert_post(
			array(
				'post_title'     => $guid,
				'post_status'    => 'inherit',
				'post_type'      => 'attachment',
				'post_mime_type' => 'video/videopress',
			)
		);
		update_post_meta( $attachment_id, 'videopress_guid', $guid );
		wp_update_attachment_metadata(
			$attachment_id,
			array(
				'videopress' => array(
					'privacy_setting' => $privacy_setting,
				),
			)
		);

		// WorDBless does not fully emulate WP_Query meta_query; seed the guid->id cache that
		// videopress_get_post_id_by_guid() consults before querying.
		set_transient( 'videopress_get_post_id_by_guid_' . $guid, $attachment_id, HOUR_IN_SECONDS );
		wp_cache_delete( 'get_post_by_guid_' . $guid, 'videopress' );

		return $attachment_id;
	}

	/**
	 * Create a private VideoPress attachment.
	 *
	 * @param string $guid The VideoPress guid.
	 * @return int The attachment post id.
	 */
	private function create_private_videopress_attachment( $guid ) {
		return $this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PRIVATE );
	}

	/**
	 * Create a public VideoPress attachment.
	 *
	 * @param string $guid The VideoPress guid.
	 * @return int The attachment post id.
	 */
	private function create_public_videopress_attachment( $guid ) {
		return $this->create_videopress_attachment( $guid, \VIDEOPRESS_PRIVACY::IS_PUBLIC );
	}

	/**
	 * Make the request a singular view of a post, or a view without one.
	 *
	 * @param int $post_id The queried post, or 0.
	 */
	private function serve( $post_id ) {
		$GLOBALS['wp_query'] = new \WP_Query();
		if ( $post_id ) {
			$GLOBALS['wp_query']->is_singular       = true;
			$GLOBALS['wp_query']->queried_object    = get_post( $post_id );
			$GLOBALS['wp_query']->queried_object_id = $post_id;
		}
	}

	/**
	 * Create a user with the given role and set as current user.
	 *
	 * @param string $role The user role.
	 */
	private function set_current_user_role( $role ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => $role . '_user',
				'user_pass'  => 'pass',
				'user_email' => $role . '@test.com',
				'role'       => $role,
			)
		);
		wp_set_current_user( $user_id );
	}
}
