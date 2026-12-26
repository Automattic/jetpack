<?php
/**
 * Top Posts & Pages block helper.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\SEO\Content_Gate;
use Automattic\Jetpack\Stats\Plan_Window;
use Automattic\Jetpack\Stats\WPCOM_Stats;

/**
 * Class Jetpack_Top_Posts_Helper
 */
class Jetpack_Top_Posts_Helper {
	/**
	 * Returns user's top posts.
	 *
	 * @param int|string $period      Period of days to draw stats from, or 'all-time'.
	 * @param int        $items_count Optional. Number of items to display.
	 * @param string     $types       Optional. Content types to include.
	 * @return array
	 */
	public static function get_top_posts( $period, $items_count = null, $types = null ) {
		// While we only display ten posts, users can filter out content types.
		// As such, we should obtain a few spare posts from the Stats endpoint.
		$posts_to_obtain_count = 30;

		// We should not override cache when displaying the block on the frontend.
		// But we should allow instant preview of changes when editing the block.
		$is_rendering_block = ! empty( $types );
		$override_cache     = ! $is_rendering_block;

		$query_args = array(
			'max'       => $posts_to_obtain_count,
			'summarize' => true,
			'num'       => $period !== 'all-time' ? $period : self::get_all_time_days(),
			'period'    => 'day',
		);

		// Atomic or self-hosted sites via WPCOM public v1.1 endpoint.
		if ( ! defined( 'IS_WPCOM' ) || ! IS_WPCOM ) {
			$data = ( new WPCOM_Stats() )->get_top_posts( $query_args, $override_cache );
		} else {
			// Directly access posts on WPCOM, as Simple sites run on the same environment.
			require_lib( 'jetpack-stats' );
			if ( class_exists( '\Jetpack\Stats\Top_Posts' ) ) {
				// @phan-suppress-next-line PhanUndeclaredClassMethod
				$data = ( new \Jetpack\Stats\Top_Posts() )->get_top_posts( get_current_blog_id(), $query_args );
			} else {
				$data = array( 'summary' => array( 'postviews' => array() ) );
			}
		}

		if ( is_wp_error( $data ) ) {
			$data = array( 'summary' => array( 'postviews' => array() ) );
		}

		$acceptable_types = $is_rendering_block ? explode( ',', $types ) : array();

		/**
		 * Filters the categories whose posts are excluded from the Top Posts block.
		 *
		 * @module stats
		 *
		 * @since 16.5.1
		 *
		 * @param array      $categories Category IDs or slugs. Default empty.
		 * @param int|string $period     Period of days to draw stats from, or 'all-time'.
		 * @param string     $types      Comma-separated content types the block displays, or empty in the editor.
		 */
		$excluded_categories = (array) apply_filters( 'jetpack_top_posts_excluded_categories', array(), $period, $types );

		/**
		 * Filters the tags whose posts are excluded from the Top Posts block.
		 *
		 * @module stats
		 *
		 * @since 16.5.1
		 *
		 * @param array      $tags   Tag IDs or slugs. Default empty.
		 * @param int|string $period Period of days to draw stats from, or 'all-time'.
		 * @param string     $types  Comma-separated content types the block displays, or empty in the editor.
		 */
		$excluded_tags = (array) apply_filters( 'jetpack_top_posts_excluded_tags', array(), $period, $types );

		// Remove posts that have subsequently been deleted. The endpoint can return more
		// entries than the `max` we asked for, so stop there, then keep only further ones
		// the block can render, so its type filter is never starved.
		$published  = array();
		$renderable = 0;
		$postviews  = (array) ( $data['summary']['postviews'] ?? array() );

		// Load the posts, their terms and their meta together, rather than one by one below.
		_prime_post_caches( array_column( array_slice( $postviews, 0, $posts_to_obtain_count ), 'id' ) );

		foreach ( $postviews as $item ) {
			$capped = $is_rendering_block && count( $published ) >= $posts_to_obtain_count;

			if ( $capped && $renderable >= $items_count ) {
				break;
			}
			if ( get_post_status( $item['id'] ) !== 'publish' ) {
				continue;
			}
			// Skipped before counting, so excluded posts never consume the cap.
			if ( self::is_excluded( $item['id'], $excluded_categories, $excluded_tags ) ) {
				continue;
			}

			$can_render = $is_rendering_block
				&& ! empty( $item['public'] )
				&& in_array( $item['type'] ?? '', $acceptable_types, true );

			if ( $capped && ! $can_render ) {
				continue;
			}

			$published[] = $item;

			if ( $can_render ) {
				++$renderable;
			}
		}

		$data['summary']['postviews'] = $published;
		$posts_retrieved              = count( $published );

		// Fallback to random posts if user does not have enough top content.
		if ( $posts_retrieved < $posts_to_obtain_count ) {
			$args = array(
				'numberposts'      => $posts_to_obtain_count - $posts_retrieved,
				'exclude'          => array_column( $data['summary']['postviews'], 'id' ),
				'orderby'          => 'rand',
				'post_status'      => 'publish',
				// Leave excluded posts out of the query, so they don't take random slots.
				'category__not_in' => self::term_ids( $excluded_categories, 'category' ),
				'tag__not_in'      => self::term_ids( $excluded_tags, 'post_tag' ),
			);

			$random_posts = get_posts( $args );

			foreach ( $random_posts as $post ) {
				if ( self::is_excluded( $post->ID, $excluded_categories, $excluded_tags ) ) {
					continue;
				}

				$random_posts_data = array(
					'id'     => $post->ID,
					'href'   => get_permalink( $post->ID ),
					'date'   => $post->post_date,
					'title'  => $post->post_title,
					'type'   => 'post',
					'public' => true,
				);

				$data['summary']['postviews'][] = $random_posts_data;
			}

			$data['summary']['postviews'] = array_slice( $data['summary']['postviews'], 0, 10 );
		}

		if ( $is_rendering_block ) {
			$data['summary']['postviews'] = array_filter(
				$data['summary']['postviews'],
				function ( $item ) use ( $acceptable_types ) {
					return ! empty( $item['public'] ) && in_array( $item['type'] ?? '', $acceptable_types, true );
				}
			);

			// Look up details only for the posts shown, unless a filter below may need spares to replace the ones it removes.
			if ( ! has_filter( 'jetpack_top_posts_block_posts' ) ) {
				$data['summary']['postviews'] = array_slice( $data['summary']['postviews'], 0, $items_count );
			}
		}

		$top_posts = array();

		foreach ( $data['summary']['postviews'] as $post ) {
			// Non-public entries are discarded, so skip their thumbnail lookups entirely.
			if ( empty( $post['public'] ) ) {
				continue;
			}

			$post_id   = $post['id'];
			$thumbnail = get_the_post_thumbnail_url( $post_id );

			// Attached images belong to the body, unlike the featured image.
			if ( ! $thumbnail && ! Content_Gate::is_gated( $post_id ) ) {
				$post_images = get_attached_media( 'image', $post_id );
				$post_image  = reset( $post_images );
				if ( $post_image ) {
					$thumbnail = wp_get_attachment_url( $post_image->ID );
				}
			}

			$top_post = array(
				'id'        => $post_id,
				'author'    => get_the_author_meta( 'display_name', get_post_field( 'post_author', $post_id ) ),
				'context'   => get_the_category( $post_id ) ? get_the_category( $post_id ) : get_the_tags( $post_id ),
				// Use the local permalink to avoid stale values from the Stats API.
				'href'      => get_permalink( $post_id ),
				'date'      => get_the_date( '', $post_id ),
				'title'     => $post['title'],
				'type'      => $post['type'] ?? '',
				'public'    => $post['public'],
				'views'     => $post['views'] ?? 0,
				'thumbnail' => $thumbnail,
			);

			/**
			 * Allows modifying the title of each individual post returned by the Top Posts helper.
			 *
			 * Applies to both the Top Posts block's front-end output and the REST
			 * response used by the block editor preview.
			 *
			 * @module stats
			 *
			 * @since 15.8
			 *
			 * @param string $post_title Post title.
			 * @param array  $top_post   Information about the post.
			 */
			$top_post['title'] = apply_filters( 'jetpack_top_posts_item_title', $top_post['title'], $top_post );

			$top_posts[] = $top_post;
		}

		/**
		 * Filters the posts returned by the Top Posts helper, before they are trimmed to the block's item count.
		 *
		 * Use it to remove or reorder posts by any criteria. Applies to both the Top Posts
		 * block's front-end output and the REST response used by the block editor preview.
		 *
		 * @module stats
		 *
		 * @since 16.5.1
		 *
		 * @param array      $top_posts   Posts, each an array as passed to `jetpack_top_posts_item_title`.
		 * @param int|string $period      Period of days to draw stats from, or 'all-time'.
		 * @param int|null   $items_count Number of items the block displays, or null in the editor.
		 * @param string     $types       Comma-separated content types the block displays, or empty in the editor.
		 */
		$filtered_posts = apply_filters( 'jetpack_top_posts_block_posts', $top_posts, $period, $items_count, $types );

		if ( is_array( $filtered_posts ) ) {
			$top_posts = array_values( $filtered_posts );
		}

		if ( $is_rendering_block ) {
			$top_posts = array_slice( $top_posts, 0, $items_count );
		}

		return $top_posts;
	}

	/**
	 * Days of Stats the 'all-time' period covers: since the site was created, or as many as its plan allows.
	 *
	 * @return int
	 */
	private static function get_all_time_days() {
		$created = get_option( 'site_created_date' );
		if ( ! $created ) {
			$created = ( new Connection_Manager() )->get_assumed_site_creation_date();
		}

		$days = (int) max( 1, ceil( ( time() - strtotime( $created ) ) / DAY_IN_SECONDS ) );

		// WordPress.com refuses a longer range than the plan covers. Another plugin may have loaded an older Stats package.
		$plan_days = method_exists( Plan_Window::class, 'get_days' ) ? Plan_Window::get_days() : null;

		return null === $plan_days ? $days : min( $days, $plan_days );
	}

	/**
	 * Whether a post belongs to any of the excluded categories or tags.
	 *
	 * @param int   $post_id    Post ID.
	 * @param array $categories Category IDs or slugs.
	 * @param array $tags       Tag IDs or slugs.
	 * @return bool
	 */
	private static function is_excluded( $post_id, $categories, $tags ) {
		return ( $categories && has_term( $categories, 'category', $post_id ) )
			|| ( $tags && has_term( $tags, 'post_tag', $post_id ) );
	}

	/**
	 * IDs of the existing terms among the given term IDs or slugs.
	 *
	 * @param array  $terms    Term IDs or slugs.
	 * @param string $taxonomy Taxonomy name.
	 * @return int[]
	 */
	private static function term_ids( $terms, $taxonomy ) {
		$ids = array();

		foreach ( $terms as $term ) {
			if ( is_numeric( $term ) ) {
				$found = get_term( (int) $term, $taxonomy );
			} elseif ( is_string( $term ) ) {
				$found = get_term_by( 'slug', $term, $taxonomy );
			} else {
				continue;
			}

			if ( $found instanceof WP_Term ) {
				$ids[] = $found->term_id;
			}
		}

		return $ids;
	}
}
