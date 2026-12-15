<?php
/**
 * Who may see the stats of a single post.
 *
 * @package automattic/jetpack-stats
 */

namespace Automattic\Jetpack\Stats;

/**
 * Stats access can go to any role, so a post's own stats follow who may open the post on the site.
 *
 * @since 0.27.0
 */
class Post_Access {

	/**
	 * Keys of the WPCOM stats lists that name posts, with each row's post ID field: top posts, an author's
	 * posts, commented and emailed posts, a UTM value's posts and video plays (`data` with `complete_stats`).
	 */
	private const POST_LISTS = array(
		'postviews' => 'id',
		'posts'     => 'id',
		'top_posts' => 'id',
		'plays'     => 'post_id',
		'data'      => 'post_id',
	);

	/**
	 * Keys of the WPCOM stats fields that hold a single post, such as the comments' most commented post.
	 */
	private const POST_ENTRIES = array(
		'most_commented_post' => 'id',
	);

	/**
	 * Keys of the WPCOM stats lists that name pages by URL, such as the pages a video played on, with
	 * each row's URL field, or '' for a list of bare URLs.
	 */
	private const PAGE_URL_LISTS = array(
		'pages'        => '',
		'pages_detail' => 'url',
	);

	/**
	 * Whether the current user may open a post on the site.
	 *
	 * @since 0.27.0
	 *
	 * @param mixed $post The post, or whatever get_post() returned.
	 * @return bool False for anything that is not a post.
	 */
	public static function can_open( $post ): bool {
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		// `read_post` has no rules for a type nothing registers any more, such as Portfolio once it is turned off.
		if ( ! post_type_exists( $post->post_type ) ) {
			return current_user_can( 'edit_others_posts' );
		}

		// A published post passes `read_post` on plain `read`, so a type with no public page is out first.
		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return false;
		}

		return is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Whether the current user may see the stats of the post with this ID.
	 *
	 * A post this site no longer holds passes, since its stats outlive it.
	 *
	 * @since 0.27.0
	 *
	 * @param int $post_id The post ID from the request.
	 * @return bool
	 */
	public static function can_view_post_stats( $post_id ): bool {
		$post_id = (int) $post_id;

		// ID 0 is the "latest posts" homepage; get_post( 0 ) would read the global post instead.
		$post = $post_id > 0 ? get_post( $post_id ) : null;

		return ! $post || self::can_open( $post );
	}

	/**
	 * Whether the current user may see what a WPCOM stats path returns, when it names posts.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $path  The stats path after the site, such as `stats/post/12` or `stats/utm/utm_source`.
	 * @param array  $query The query params sent with it.
	 * @return bool
	 */
	public static function can_view_request_stats( string $path, array $query = array() ): bool {
		if ( preg_match( '#^/*stats/+(?:post|video|[^/]+/+emails)/+(\d+)#i', $path, $matches ) && ! self::can_view_post_stats( (int) $matches[1] ) ) {
			return false;
		}

		// `stats/views/posts` takes a comma-separated `post_ids`.
		foreach ( array( 'post_id', 'post_ids' ) as $param ) {
			if ( ! isset( $query[ $param ] ) ) {
				continue;
			}
			if ( ! is_scalar( $query[ $param ] ) ) {
				return false;
			}
			foreach ( explode( ',', (string) $query[ $param ] ) as $post_id ) {
				if ( ! self::can_view_post_stats( (int) $post_id ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Remove the posts the current user may not open from the post lists in a WPCOM stats response.
	 *
	 * Leaves the response it was given untouched, since a cache can share its objects.
	 *
	 * @since $$next-version$$
	 *
	 * @param mixed $data A decoded stats response, as arrays or objects.
	 * @return mixed
	 */
	public static function remove_hidden_posts( $data ) {
		if ( is_wp_error( $data ) || ( ! is_array( $data ) && ! is_object( $data ) ) ) {
			return $data;
		}

		$copy = is_object( $data ) ? clone $data : $data;
		foreach ( $data as $key => $value ) {
			if ( isset( self::POST_LISTS[ $key ] ) ) {
				$value = self::filter_post_list( $value, self::POST_LISTS[ $key ] );
			} elseif ( isset( self::POST_ENTRIES[ $key ] ) && null !== $value ) {
				$field = self::POST_ENTRIES[ $key ];
				$id    = is_object( $value ) ? $value->$field ?? 0 : ( is_array( $value ) ? $value[ $field ] ?? 0 : 0 );
				$value = is_scalar( $id ) && self::can_view_post_stats( (int) $id ) ? $value : null;
			} elseif ( isset( self::PAGE_URL_LISTS[ $key ] ) && is_array( $value ) && array_values( $value ) === $value ) {
				$field = self::PAGE_URL_LISTS[ $key ];
				$value = array_values(
					array_filter(
						$value,
						static function ( $row ) use ( $field ) {
							$url = '' === $field ? $row : ( is_object( $row ) ? $row->$field ?? null : ( is_array( $row ) ? $row[ $field ] ?? null : null ) );
							return self::can_view_page_url( $url );
						}
					)
				);
			}
			$value = self::remove_hidden_posts( $value );
			if ( is_object( $copy ) ) {
				$copy->$key = $value;
			} else {
				$copy[ $key ] = $value;
			}
		}

		return $copy;
	}

	/**
	 * Whether the current user may see a page URL that WPCOM recorded, such as where a video played.
	 *
	 * @param mixed $url The URL.
	 * @return bool True for anything off this site and for the home page.
	 */
	private static function can_view_page_url( $url ): bool {
		if ( ! is_string( $url ) ) {
			return true;
		}

		$host      = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $host || preg_replace( '/^www\./', '', $host ) !== preg_replace( '/^www\./', '', $home_host ) ) {
			return true;
		}

		$is_home = untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) === untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( ( $is_home && null === wp_parse_url( $url, PHP_URL_QUERY ) ) || current_user_can( 'edit_others_posts' ) ) {
			return true;
		}

		// url_to_postid() reads a pretty URL as the current user, so a private post's resolves to 0 like an unknown path.
		$post_id = url_to_postid( $url );

		return $post_id > 0 && self::can_view_post_stats( $post_id );
	}

	/**
	 * Drop the rows of a post list, or of each list in a map of them, that the current user may not open.
	 *
	 * @param mixed  $rows     The list.
	 * @param string $id_field The field holding each row's post ID.
	 * @return mixed
	 */
	private static function filter_post_list( $rows, string $id_field ) {
		if ( is_object( $rows ) || ( is_array( $rows ) && array_values( $rows ) !== $rows ) ) {
			// UTM top posts are keyed by UTM value.
			$copy = is_object( $rows ) ? clone $rows : $rows;
			foreach ( $rows as $key => $list ) {
				if ( is_array( $list ) ) {
					if ( is_object( $copy ) ) {
						$copy->$key = self::filter_post_list( $list, $id_field );
					} else {
						$copy[ $key ] = self::filter_post_list( $list, $id_field );
					}
				}
			}
			return $copy;
		}

		if ( ! is_array( $rows ) ) {
			return $rows;
		}

		$ids = array();
		foreach ( $rows as $index => $row ) {
			if ( ! self::is_row_list( $row ) ) {
				$ids[ $index ] = (int) ( is_object( $row ) ? $row->$id_field ?? 0 : $row[ $id_field ] ?? 0 );
			}
		}
		_prime_post_caches( array_filter( $ids ), false, false );

		$kept = array();
		foreach ( $rows as $index => $row ) {
			if ( ! isset( $ids[ $index ] ) ) {
				// A map keyed by UTM values "0", "1"... decodes to a list, so its lists arrive here as rows.
				$kept[] = self::filter_post_list( $row, $id_field );
			} elseif ( self::can_view_post_stats( $ids[ $index ] ) ) {
				$kept[] = $row;
			}
		}

		return $kept;
	}

	/**
	 * Whether a value is a list of rows rather than one row.
	 *
	 * @param mixed $value The value.
	 * @return bool
	 */
	private static function is_row_list( $value ): bool {
		if ( ! is_array( $value ) || array_values( $value ) !== $value ) {
			return false;
		}
		foreach ( $value as $item ) {
			if ( ! is_array( $item ) && ! is_object( $item ) ) {
				return false;
			}
		}
		return true;
	}
}
