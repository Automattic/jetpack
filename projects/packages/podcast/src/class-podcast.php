<?php
/**
 * Main loader for the Jetpack Podcast package.
 *
 * @package automattic/jetpack-podcast
 */

namespace Automattic\Jetpack\Podcast;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Podcast\Feed\Customize_Feed;
use Automattic\Jetpack\Podcast\Feed\Episode_Block_Tags;
use Automattic\Jetpack\Status\Host;

/**
 * Loads the Jetpack Podcast package.
 */
class Podcast {

	const PACKAGE_VERSION = '2.2.9';

	/**
	 * Whether the class has been initialized.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Limit a posts REST query to posts with an audio or podcast episode block
	 * when the episode dashboard asks for it.
	 *
	 * @param array            $args    WP_Query args.
	 * @param \WP_REST_Request $request REST request.
	 * @return array
	 */
	public static function limit_episode_query( $args, $request ) {
		if ( ! rest_sanitize_boolean( $request->get_param( 'jetpack_podcast_episodes' ) ) ) {
			return $args;
		}

		$args['jetpack_podcast_episodes'] = true;
		return $args;
	}

	/**
	 * Restrict a flagged query to posts whose content has an audio or podcast episode block.
	 *
	 * @param string    $where WHERE clause.
	 * @param \WP_Query $query Query.
	 * @return string
	 */
	public static function limit_episode_where( $where, $query ) {
		if ( ! $query->get( 'jetpack_podcast_episodes' ) ) {
			return $where;
		}

		global $wpdb;
		$audio   = '%' . $wpdb->esc_like( '<!-- wp:audio ' ) . '%';
		$episode = '%' . $wpdb->esc_like( '<!-- wp:jetpack/podcast-episode ' ) . '%';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared below.
		return $where . $wpdb->prepare( " AND ( {$wpdb->posts}.post_content LIKE %s OR {$wpdb->posts}.post_content LIKE %s )", $audio, $episode );
	}

	/**
	 * Add a thumbnail of each episode's own cover art (the episode block's, else the featured image) to posts the episode dashboard lists.
	 *
	 * @since $$next-version$$
	 *
	 * @param \WP_REST_Response $response REST response.
	 * @param \WP_Post          $post     Post object.
	 * @param \WP_REST_Request  $request  REST request.
	 * @return \WP_REST_Response
	 */
	public static function add_episode_cover_art( $response, $post, $request ) {
		if ( ! rest_sanitize_boolean( $request->get_param( 'jetpack_podcast_episodes' ) ) ) {
			return $response;
		}

		$cover = Podcast_Episode_Block::get_cover_art_url( Episode_Block_Tags::get_block_attrs( $post ), 'thumbnail' );
		if ( '' === $cover ) {
			$cover = (string) get_the_post_thumbnail_url( $post, 'thumbnail' );
		}

		$data                              = $response->get_data();
		$data['jetpack_podcast_cover_art'] = $cover;
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Mark posts in the podcast category in the Posts list.
	 *
	 * @param string[] $post_states Post states.
	 * @param \WP_Post $post        Post object.
	 * @return string[]
	 */
	public static function add_episode_post_state( $post_states, $post ) {
		$category_id = (int) get_option( 'podcasting_category_id', 0 );
		if ( $category_id > 0 && has_category( $category_id, $post ) ) {
			$post_states['jetpack_podcast_episode'] = __( 'Podcast episode', 'jetpack-podcast' );
		}

		return $post_states;
	}

	/**
	 * Initialize the package. Loads unconditionally; callers decide whether to.
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		Podcast_Episode_Block::register_hooks();

		Podcast_Stats_Endpoint::init();
		Podcast_Distribution_Endpoint::init();
		Podcast_Settings_Endpoint::init();

		Settings::register();

		// Wire the RSS feed customizations (`<itunes:*>` + `<podcast:*>` tags,
		// stats-tracked enclosure URLs) for the configured podcast category.
		Customize_Feed::init();

		add_filter( 'rest_post_query', array( __CLASS__, 'limit_episode_query' ), 10, 2 );
		add_filter( 'posts_where', array( __CLASS__, 'limit_episode_where' ), 10, 2 );
		add_filter( 'rest_prepare_post', array( __CLASS__, 'add_episode_cover_art' ), 10, 3 );

		Tracks::init();

		Admin_Page::init();

		if ( is_admin() ) {
			New_Episode_Prefill::init();
			add_filter( 'display_post_states', array( __CLASS__, 'add_episode_post_state' ), 10, 2 );
		}

		$host = new Host();
		if ( $host->is_wpcom_simple() || $host->is_woa_site() ) {
			// Register the local REST routes before request-local rollout gates.
			// Requests from public-api.wordpress.com may not satisfy those gates,
			// but the wpcom/v2 routes still need to exist so permission and
			// callback checks can handle the request.
			Posts_To_Podcast_Endpoint::init();

			// Posts to Podcast lives behind its own filter so the Create AI
			// Podcast page can ship independently of the rest of the package.
			//
			// Note: no `is_admin()` guard here. The submenu must also register when
			// Calypso builds its nav via the `wpcom/v2/admin-menu` REST endpoint,
			// which fires `admin_menu` by loading `wp-admin/menu.php` but runs as a
			// REST request where `is_admin()` is false. The hooks `init()` wires
			// (`admin_menu`, `enqueue_block_editor_assets`) self-gate, so this is a
			// no-op on non-admin/non-editor requests.
			if ( self::is_posts_to_podcast_enabled() ) {
				Create_AI_Podcast_Page::init();
			}
		}
	}

	/**
	 * Whether the Posts to Podcast feature (Create AI Podcast page + REST
	 * proxy) is enabled for the current request.
	 *
	 * Defaults to true for connected WordPress.com users, and can be flipped
	 * globally via the `jetpack_posts_to_podcast` filter.
	 */
	public static function is_posts_to_podcast_enabled() {
		/**
		 * Master switch for the Posts to Podcast (Create AI Podcast) feature.
		 *
		 * @since 0.1.0
		 *
		 * @param bool $enabled Whether to enable Posts to Podcast.
		 */
		$enabled = self::is_user_connected( get_current_user_id() );

		return (bool) apply_filters( 'jetpack_posts_to_podcast', $enabled );
	}

	/**
	 * Whether a user is connected to WordPress.com.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private static function is_user_connected( $user_id ) {
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			return true;
		}

		return ( new Connection_Manager( 'jetpack' ) )->is_user_connected( $user_id );
	}
}
