<?php
/**
 * Adds podcast tags + tracked enclosure URLs to the RSS feed for the
 * configured podcast category.
 *
 * @package automattic/jetpack-podcast
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Podcast\Feed;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Podcast\Settings;
use Automattic\Jetpack\SEO\Content_Gate;
use WP_Post;

/**
 * Hooks into RSS2 rendering when the current request is the podcast category
 * feed, adding `<itunes:*>` + `<podcast:*>` tags at channel and item level
 * and rewriting `<enclosure>` URLs through the WPCOM stats endpoint.
 */
class Customize_Feed {

	/**
	 * Whether `init()` has wired its hooks.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Enclosure URLs already emitted in the current feed render, keyed by post
	 * ID then URL. Reset on `rss2_head` so each feed starts clean — see
	 * {@see self::reset_render_state()}.
	 *
	 * @var array<int, array<string, true>>
	 */
	private static $seen_enclosures = array();

	/**
	 * The `<description>` most recently rendered, as `[ post ID, value ]`, for
	 * {@see self::output_item_tags()} to reuse. One slot: the template emits
	 * `<description>` immediately before `rss2_item` fires for the same item.
	 * Reset per render — see {@see self::reset_render_state()} — so a template
	 * that skips `<description>` can't match a previous render's post ID.
	 *
	 * @var array{0: int, 1: string}
	 */
	private static $item_summary = array( 0, '' );

	/**
	 * Wire the late-binding `wp` action that decides whether to register the
	 * feed-modification hooks for this request. Idempotent.
	 */
	public static function init() {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		add_action( 'wp', array( __CLASS__, 'maybe_register_feed_hooks' ) );

		// Redirect on `wp_headers` (after `query_posts()` and before
		// `WP::send_headers()` exits with 304 Not Modified on conditional GETs),
		// so podcast apps polling with `If-None-Match` / `If-Modified-Since`
		// receive the 301 even when no new posts have been published.
		add_filter( 'wp_headers', array( __CLASS__, 'maybe_redirect_feed' ) );

		// These hooks fire during query execution — before the `wp` action — so
		// they're registered up-front and self-gated to the podcast feed query,
		// rather than wired conditionally in `maybe_register_feed_hooks`.
		//
		// `posts_where` constrains the SQL itself so LIMIT/OFFSET paginate over
		// episodes that actually have an enclosure; `the_posts` is a cheap final
		// guard for the rare row the SQL constraint can't reach.
		//
		// `pre_get_posts` runs last so the gate reads the category every other
		// callback has finished rewriting — and so `get_queried_object()` doesn't
		// memoize a term ahead of them, which `posts_where` would then inherit.
		add_action( 'pre_get_posts', array( __CLASS__, 'apply_feed_limit' ), PHP_INT_MAX );
		add_filter( 'posts_where', array( __CLASS__, 'constrain_feed_query' ), 10, 2 );
		add_filter( 'the_posts', array( __CLASS__, 'filter_posts_with_enclosure' ), 10, 2 );

		add_action( 'added_post_meta', array( __CLASS__, 'touch_episode_on_enclosure' ), 10, 3 );
	}

	/**
	 * Bump an episode's modified time when cron adds its enclosure. The feed
	 * leaves the episode out until then, and its `Last-Modified` would otherwise
	 * stay put, so podcast apps that fetched in between get 304s indefinitely.
	 *
	 * @param int    $meta_id  Meta ID.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 */
	public static function touch_episode_on_enclosure( $meta_id, $post_id, $meta_key ) {
		if ( 'enclosure' !== $meta_key || 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		$category_id = self::resolve_category_id();
		if ( 0 === $category_id || ! has_category( $category_id, $post_id ) ) {
			return;
		}

		wp_update_post( array( 'ID' => $post_id ) );
	}

	/**
	 * Register the RSS2 hooks if this request is the configured podcast feed.
	 * Also fires `Feed_Detection` while we're here — same gating, no need to
	 * walk the post query twice.
	 */
	public static function maybe_register_feed_hooks() {
		if ( ! is_feed() ) {
			return;
		}
		$category_id = self::resolve_category_id();
		if ( 0 === $category_id || ! is_category( $category_id ) ) {
			return;
		}

		// Strip channel-level tags that conflict with the iTunes-compliant
		// header: blavatar / site-icon `<image>` duplicates `<itunes:image>`,
		// and `<cloud …/>` from rsscloud isn't part of the podcast spec.
		remove_action( 'rss2_head', 'rss2_blavatar' );
		remove_action( 'rss2_head', 'rss2_site_icon' );
		remove_action( 'rss2_head', 'rsscloud_add_rss_cloud_element' );

		add_action( 'rss2_ns', array( __CLASS__, 'output_namespaces' ) );
		add_filter( 'wp_title_rss', array( __CLASS__, 'feed_title' ) );
		add_filter( 'bloginfo_rss', array( __CLASS__, 'feed_description' ), 10, 2 );
		add_action( 'rss2_head', array( __CLASS__, 'reset_render_state' ), 0 );
		add_action( 'rss2_head', array( __CLASS__, 'output_channel_tags' ) );
		add_action( 'rss2_item', array( __CLASS__, 'output_item_tags' ) );
		add_filter( 'rss_enclosure', array( __CLASS__, 'rewrite_enclosure' ) );
		// Last, so the captured value is what `<description>` actually printed —
		// a filter above priority 10 would otherwise leave us caching an
		// intermediate string and `<itunes:summary>` disagreeing with it.
		add_filter( 'the_excerpt_rss', array( __CLASS__, 'capture_item_summary' ), PHP_INT_MAX );

		add_filter( 'option_rss_use_excerpt', '__return_false' );
		// Request-scoped to the feed: only the queried episodes render here, so
		// this never touches block output outside the podcast feed response.
		add_filter( 'pre_render_block', array( __CLASS__, 'skip_block_in_feed' ), 10, 2 );
		add_filter( 'comments_open', '__return_false' );
		add_filter( 'get_comments_number', '__return_zero' );
		add_filter( 'the_category_rss', '__return_empty_string' );
		remove_action( 'rss2_item', 'mrss_item', 10 );
		remove_action( 'rss2_item', 'mrss_news_item' );

		Feed_Detection::detect_and_record();
	}

	/**
	 * Redirect the podcast category feed to the configured new feed URL with
	 * HTTP 301 Moved Permanently.
	 *
	 * Hooked on `wp_headers` so conditional GET requests (with `If-None-Match`
	 * or `If-Modified-Since`) receive the 301 instead of exiting with 304 Not
	 * Modified before `wp` / `template_redirect` run.
	 *
	 * Passing `?redirect=false` bypasses the HTTP redirect so feed validators
	 * and podcast owners can still inspect the raw XML (including
	 * `<itunes:new-feed-url>`).
	 *
	 * @since $$next-version$$
	 *
	 * @param array<string, string> $headers HTTP headers about to be sent.
	 * @return array<string, string> Unmodified headers when not redirecting.
	 */
	public static function maybe_redirect_feed( $headers = array() ) {
		if ( ! is_feed() ) {
			return $headers;
		}

		$category_id = self::resolve_category_id();
		if ( 0 === $category_id || ! is_category( $category_id ) ) {
			return $headers;
		}

		$redirect_url = Settings::redirect_url();
		if ( '' === $redirect_url ) {
			return $headers;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public feed query parameter to bypass the 301 and inspect `<itunes:new-feed-url>`.
		if ( isset( $_GET['redirect'] ) && 'false' === sanitize_text_field( wp_unslash( $_GET['redirect'] ) ) ) {
			return $headers;
		}

		// Guard against redirect loops on alias hosts (e.g. `*.wordpress.com` on
		// a custom-domain site) or non-canonical request URLs.
		if ( self::is_current_request_url( $redirect_url ) ) {
			return $headers;
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External podcast host URL is validated by Settings::validate_redirect_url().
		if ( wp_redirect( $redirect_url, 301, 'Jetpack Podcast' ) ) {
			exit; // @codeCoverageIgnore -- tests unwind from the wp_redirect filter before this line.
		}

		return $headers;
	}

	/**
	 * Whether `$target_url` matches the current HTTP request URL (host + path +
	 * query), used to break self-redirect loops on alias domains or alternate
	 * feed paths.
	 *
	 * @param string $target_url Validated destination URL.
	 * @return bool
	 */
	private static function is_current_request_url( string $target_url ): bool {
		if ( empty( $_SERVER['HTTP_HOST'] ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		$host = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) );
		$uri  = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		if ( '' === $host || '' === $uri ) {
			return false;
		}

		$scheme = is_ssl() ? 'https://' : 'http://';
		return Settings::urls_match( $target_url, $scheme . $host . $uri );
	}

	/**
	 * Add iTunes and Podcasting 2.0 XML namespaces to the `<rss>` open tag.
	 */
	public static function output_namespaces() {
		echo "\n\t" . 'xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"' . "\n";
		echo "\t" . 'xmlns:podcast="https://podcastindex.org/namespace/1.0"' . "\n";
	}

	/**
	 * Override the feed title with `podcasting_title`, falling back to
	 * `Blog Name » Category Name`.
	 *
	 * @param string $title Existing title.
	 * @return string
	 */
	public static function feed_title( $title ) {
		$override = (string) get_option( 'podcasting_title', '' );
		if ( '' !== $override ) {
			return esc_xml( $override );
		}

		$category = get_category( self::resolve_category_id() );
		if ( $category && ! is_wp_error( $category ) ) {
			return esc_xml( get_bloginfo( 'name' ) ) . ' &#187; ' . esc_xml( $category->name );
		}
		return esc_xml( $title );
	}

	/**
	 * Replace the `bloginfo_rss('description')` value with `podcasting_summary`.
	 *
	 * `bloginfo_rss()` echoes the filter return value directly, so we strip and
	 * escape here — matches the channel-level `<itunes:summary>` treatment and
	 * keeps stray markup in the option from leaking into `<description>`.
	 *
	 * @param string $value Existing value.
	 * @param string $field Field being requested.
	 * @return string
	 */
	public static function feed_description( $value, $field ) {
		if ( 'description' !== $field ) {
			return $value;
		}
		return esc_xml( wp_strip_all_tags( (string) get_option( 'podcasting_summary', '' ) ) );
	}

	/**
	 * Channel-level podcast tags (rss2_head).
	 */
	public static function output_channel_tags() {
		$summary = (string) get_option( 'podcasting_summary', '' );
		if ( '' !== $summary ) {
			echo '<itunes:summary>' . esc_xml( wp_strip_all_tags( $summary ) ) . "</itunes:summary>\n";
		}

		$author = (string) get_option( 'podcasting_talent_name', '' );
		if ( '' !== $author ) {
			echo '<itunes:author>' . esc_xml( wp_strip_all_tags( $author ) ) . "</itunes:author>\n";
		}

		$email = wp_strip_all_tags( (string) get_option( 'podcasting_email', '' ) );
		if ( '' !== $email ) {
			echo '<itunes:owner><itunes:email>' . esc_xml( $email ) . "</itunes:email></itunes:owner>\n";
		}

		$copyright = (string) get_option( 'podcasting_copyright', '' );
		if ( '' !== $copyright ) {
			echo '<copyright>' . esc_xml( wp_strip_all_tags( $copyright ) ) . "</copyright>\n";
		}

		/**
		 * Explicit content flag
		 */
		echo '<itunes:explicit>' . esc_html( self::explicit_string() ) . "</itunes:explicit>\n";

		echo '<itunes:type>' . esc_html( Settings::show_type() ) . "</itunes:type>\n";

		$image = self::show_image_url();
		if ( '' !== $image ) {
			echo '<itunes:image href="' . esc_url( $image ) . '" />' . "\n";
		}

		echo self::category_tag( (string) get_option( 'podcasting_category_1', '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped XML fragment.
		echo self::category_tag( (string) get_option( 'podcasting_category_2', '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped XML fragment.
		echo self::category_tag( (string) get_option( 'podcasting_category_3', '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped XML fragment.

		$redirect_url = Settings::redirect_url();
		if ( '' !== $redirect_url ) {
			echo '<itunes:new-feed-url>' . esc_xml( $redirect_url ) . "</itunes:new-feed-url>\n";
		}
	}

	/**
	 * Item-level podcast tags (rss2_item).
	 */
	public static function output_item_tags() {
		global $post;

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$author = get_the_author();
		if ( '' === $author ) {
			$author = (string) get_option( 'podcasting_talent_name', '' );
		}
		if ( '' !== $author ) {
			echo '<itunes:author>' . esc_xml( wp_strip_all_tags( $author ) ) . "</itunes:author>\n";
		}

		// Reuse the string `<description>` just emitted for this item; rebuilding
		// it costs a second `wp_trim_excerpt()` pass over the whole post body.
		// The fallback covers a feed template that skips `<description>`.
		$excerpt = self::$item_summary[0] === (int) $post->ID
			? self::$item_summary[1]
			: (string) apply_filters( 'the_excerpt_rss', get_the_excerpt() );
		if ( '' !== $excerpt ) {
			echo '<itunes:summary>' . esc_xml( wp_strip_all_tags( $excerpt ) ) . "</itunes:summary>\n";
		}

		// Per-item cover art: prefer the block's `coverArt`, fall back to the
		// post's featured image. Either way, photon-resize to 3000×3000 to
		// honour Apple's square-cover requirement. When neither is present
		// the channel-level `<itunes:image>` applies as default per spec.
		$attrs      = Episode_Block_Tags::get_block_attrs( $post );
		$cover_url  = isset( $attrs['coverArt']['url'] ) ? trim( (string) $attrs['coverArt']['url'] ) : '';
		$item_image = '' !== $cover_url ? self::maybe_photon( $cover_url ) : self::episode_image_url( $post->ID );
		if ( '' !== $item_image ) {
			echo '<itunes:image href="' . esc_url( $item_image ) . '" />' . "\n";
		}

		// Block-driven iTunes + Podcasting 2.0 tags. Legacy audio posts
		// without the block contribute nothing — they keep their pre-block
		// behavior intact aside from the cover art handled above.
		if ( ! empty( $attrs ) ) {
			Episode_Block_Tags::render_from_attrs( $attrs );
		}
	}

	/**
	 * Keep the episode, feed-player, and subscribe blocks out of
	 * `<content:encoded>`, leaving the surrounding show-note prose.
	 *
	 * Short-circuits on `pre_render_block` rather than blanking the output on
	 * `render_block`, which runs the callback first and throws the result away.
	 * That callback is expensive per item: the episode block resolves DNS via
	 * `wp_http_validate_url()`, the player block fetches a feed over HTTP.
	 *
	 * @param string|null $pre_render   Short-circuit value; `null` renders normally.
	 * @param array       $parsed_block Parsed block, including its `blockName`.
	 * @return string|null
	 */
	public static function skip_block_in_feed( $pre_render, $parsed_block ) {
		if ( isset( $parsed_block['blockName'] ) && in_array(
			$parsed_block['blockName'],
			array( 'jetpack/podcast-episode', 'jetpack/podcast-player', 'jetpack/subscriptions' ),
			true
		) ) {
			return '';
		}
		return $pre_render;
	}

	/**
	 * Stash the item's rendered `<description>` for `<itunes:summary>` to reuse.
	 * Pass-through — the value is never modified.
	 *
	 * @param string $excerpt Filtered item excerpt.
	 * @return string
	 */
	public static function capture_item_summary( $excerpt ) {
		self::$item_summary = array( (int) get_the_ID(), (string) $excerpt );
		return $excerpt;
	}

	/**
	 * Rewrite the enclosure URL through the WPCOM stats endpoint and append
	 * `<itunes:duration>` when resolvable. Duration is looked up against the
	 * *original* attachment URL — the stats URL is synthetic.
	 *
	 * A podcast item is only valid with a single `<enclosure>`, but core
	 * `rss_enclosure()` emits one per `enclosure` post-meta row and posts
	 * routinely accumulate several (URL drift across re-uploads / CDN hosts
	 * that `do_enclose()`'s dedup treats as distinct). Rewriting keys on
	 * post ID, so those rows all collapse to the same stats URL — we track
	 * emitted URLs per item and drop repeats so the feed carries exactly one.
	 *
	 * @param string $enclosure Generated enclosure markup.
	 * @return string
	 */
	public static function rewrite_enclosure( $enclosure ) {
		global $post;

		if ( ! preg_match( '/url="([^"]*)"/i', $enclosure, $match ) ) {
			return $enclosure;
		}

		$original_url = $match[1];
		$final_url    = $original_url;
		$post_obj     = $post instanceof WP_Post ? $post : null;

		/**
		 * Whether to rewrite the enclosure through the WPCOM stats endpoint.
		 * Token-gated feeds (notably WPCOM's `private-podcasts.php`) opt out
		 * — the stats URL is a deterministic public endpoint that would
		 * bypass any token gating on the feed itself.
		 *
		 * @param bool         $enable Default true.
		 * @param WP_Post|null $post   The post being rendered.
		 */
		$enable = (bool) apply_filters( 'wpcom_podcasting_enable_play_tracking', true, $post_obj );

		// Skip rewrite for externally hosted enclosures — the stats endpoint 404s anything that isn't a local attachment.
		$attachment_id = Episode_Media_Cache::attachment_id( $original_url );

		if ( null !== $post_obj && $enable && $attachment_id > 0 ) {
			// `null` when the site isn't connected; passed through so the filter can still inject a value.
			$default_blog_id = Connection_Manager::get_site_id( true );

			/**
			 * Override the blog ID baked into the stats URL.
			 *
			 * @param int|null $blog_id Default Jetpack connection site ID, or null when unavailable.
			 * @param WP_Post  $post    The post being rendered.
			 */
			$blog_id = (int) apply_filters( 'wpcom_podcasting_tracked_blog_id', $default_blog_id, $post_obj );

			// Bail when we can't resolve a real blog ID — emit the original URL rather than a guaranteed-404 stats URL.
			if ( $blog_id > 0 ) {
				$final_url = esc_url( self::build_stats_url( $blog_id, (int) $post_obj->ID, $original_url ) );
				$enclosure = preg_replace_callback(
					'/url="[^"]*"/i',
					/**
					 * Replace the matched `url="…"` attribute with the stats URL.
					 * `$matches` is required by `preg_replace_callback`'s callable
					 * signature but ignored — we always emit the same value.
					 *
					 * @param array $matches Regex matches.
					 * @return string
					 */
					static function ( array $matches ) use ( $final_url ) {
						unset( $matches );
						return 'url="' . $final_url . '"';
					},
					$enclosure,
					1
				);
			}
		}

		// Drop repeats: rows keyed per post, by final URL, so distinct enclosures
		// survive while the duplicate stats URLs collapse to one. Registry is
		// cleared per render — see `reset_render_state()`.
		$post_id = null !== $post_obj ? (int) $post_obj->ID : 0;
		if ( isset( self::$seen_enclosures[ $post_id ][ $final_url ] ) ) {
			return '';
		}
		self::$seen_enclosures[ $post_id ][ $final_url ] = true;

		if ( 0 === $attachment_id ) {
			return $enclosure;
		}

		$metadata = wp_get_attachment_metadata( $attachment_id );
		$duration = is_array( $metadata ) ? absint( $metadata['length'] ?? 0 ) : 0;

		return 0 === $duration
			? $enclosure
			: $enclosure . '<itunes:duration>' . $duration . "</itunes:duration>\n";
	}

	/**
	 * Clear the per-render statics. Hooked on `rss2_head` (at priority 0, before
	 * any item renders) so re-generating a feed within a single long-lived
	 * process — WP-CLI, a warm worker — starts fresh instead of dropping every
	 * enclosure as already-seen or reusing the last render's summary.
	 */
	public static function reset_render_state() {
		self::$seen_enclosures = array();
		self::$item_summary    = array( 0, '' );
	}

	/**
	 * Cap the podcast feed at the configured number of episodes. Core reads the
	 * `posts_per_rss` *query var* before the site option of the same name, so the
	 * podcast feed gets its own length and every other feed keeps the site's.
	 *
	 * @param \WP_Query $query Query about to run.
	 */
	public static function apply_feed_limit( $query ) {
		if ( ! self::is_podcast_feed_query( $query ) ) {
			return;
		}

		$query->set( 'posts_per_rss', Settings::feed_limit() );
	}

	/**
	 * Constrain the podcast feed's main query to episodes that carry an
	 * `enclosure` meta row, so the SQL `LIMIT`/`OFFSET` paginate over valid
	 * episodes only. Without this the enclosure filter runs on `the_posts` —
	 * after pagination — so a nominal ten-item page could come back short or
	 * empty while older valid episodes sit stranded on later pages.
	 *
	 * A correlated `EXISTS` subquery (semi-join) is used rather than a
	 * `meta_query` clause on purpose: episodes routinely accumulate several
	 * `enclosure` meta rows (see {@see self::rewrite_enclosure()}), and a
	 * single-clause `meta_query` INNER JOIN would multiply those into duplicate
	 * posts, breaking the `LIMIT` count all over again.
	 *
	 * @param string    $where The `WHERE` clause of the query.
	 * @param \WP_Query $query Query about to run.
	 * @return string
	 */
	public static function constrain_feed_query( $where, $query ) {
		if ( ! self::is_podcast_feed_query( $query ) ) {
			return $where;
		}

		global $wpdb;

		// Table names come from `$wpdb`; `meta_key` runs through `prepare()`.
		$where .= $wpdb->prepare(
			" AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} WHERE {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID AND {$wpdb->postmeta}.meta_key = %s )",
			'enclosure'
		);

		return $where . self::ungated_episodes_clause();
	}

	/**
	 * SQL keeping out the episodes Content_Gate::is_gated() withholds, so they don't count toward the page either.
	 *
	 * @return string
	 */
	private static function ungated_episodes_clause() {
		if ( ! class_exists( Content_Gate::class ) ) {
			return '';
		}

		global $wpdb;

		// Table names come from `$wpdb`; every value runs through `prepare()`.
		return $wpdb->prepare(
			" AND {$wpdb->posts}.post_password = ''
			AND {$wpdb->posts}.post_content NOT LIKE %s
			AND {$wpdb->posts}.post_content NOT LIKE %s
			AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} WHERE {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID AND (
				( {$wpdb->postmeta}.meta_key = %s AND {$wpdb->postmeta}.meta_value NOT IN ( '', %s ) )
				OR ( {$wpdb->postmeta}.meta_key IN ( %s, %s ) AND {$wpdb->postmeta}.meta_value NOT IN ( '', '0' ) )
			) )",
			'%' . $wpdb->esc_like( '<!-- wp:' . Content_Gate::BLOCK_PAYWALL . ' ' ) . '%',
			'%' . $wpdb->esc_like( '<!-- wp:' . Content_Gate::BLOCK_PREMIUM_CONTENT . ' ' ) . '%',
			Content_Gate::META_NEWSLETTER_ACCESS,
			Content_Gate::ACCESS_LEVEL_EVERYBODY,
			Content_Gate::META_CONTAINS_PAID_CONTENT,
			Content_Gate::META_CONTAINS_PAYWALLED_CONTENT
		);
	}

	/**
	 * A podcast item without an enclosure is invalid per Apple's spec and can
	 * take down the whole submission. The `enclosure` post meta is what
	 * `rss_enclosure()` reads, so it's the authoritative signal here too.
	 *
	 * The SQL constraint in {@see self::constrain_feed_query()} already excludes
	 * these at query time; this stays as a cheap final guard.
	 *
	 * Doubles as the warm-up point for the render: this is the first hook that
	 * sees the whole page of episodes, so {@see Episode_Media_Cache::prime()}
	 * resolves their media here rather than leaving it to per-item lookups.
	 *
	 * @param WP_Post[] $posts Posts about to be looped over.
	 * @param \WP_Query $query Query that produced them.
	 * @return WP_Post[]
	 */
	public static function filter_posts_with_enclosure( $posts, $query ) {
		if ( ! self::is_podcast_feed_query( $query ) ) {
			return $posts;
		}

		Episode_Media_Cache::prime( $posts );

		return array_values(
			array_filter(
				$posts,
				static function ( $post ) {
					return $post instanceof WP_Post
						&& ! empty( get_post_meta( $post->ID, 'enclosure', false ) )
						// A gated episode's audio is withheld, which would leave it without an enclosure.
						&& ! ( class_exists( Content_Gate::class ) && Content_Gate::is_gated( $post ) );
				}
			)
		);
	}

	/**
	 * Whether `$query` is the main podcast category feed query — the shared gate
	 * for the two query-time hooks ({@see self::constrain_feed_query()} and
	 * {@see self::filter_posts_with_enclosure()}), which fire before the `wp`
	 * action and so can't lean on `maybe_register_feed_hooks()`.
	 *
	 * @param \WP_Query $query Query to inspect.
	 * @return bool
	 */
	private static function is_podcast_feed_query( $query ): bool {
		if ( ! $query->is_main_query() || ! $query->is_feed() || ! $query->is_category() ) {
			return false;
		}
		$category_id = self::resolve_category_id();
		if ( 0 === $category_id ) {
			return false;
		}
		$queried = $query->get_queried_object();
		return $queried && isset( $queried->term_id ) && (int) $queried->term_id === $category_id;
	}

	/**
	 * Stored explicit value, normalized to the `'true'`/`'false'` strings the
	 * iTunes spec requires. Reuses `Settings::sanitize_explicit`
	 * so legacy `'yes'`/`'no'`/`'clean'` and modern boolean storage both work.
	 *
	 * @return string
	 */
	public static function explicit_string(): string {
		return Settings::sanitize_explicit( get_option( 'podcasting_explicit', false ) ) ? 'true' : 'false';
	}

	/**
	 * Show-level cover image URL — `Settings::raw_show_image_url()` routed
	 * through Photon at 3000×3000 when available.
	 *
	 * @return string
	 */
	private static function show_image_url(): string {
		$url = Settings::raw_show_image_url();
		return '' === $url ? '' : self::maybe_photon( $url );
	}

	/**
	 * Build the WPCOM stats URL for a given episode. The endpoint redirects
	 * to the audio file after recording the play — the package never serves
	 * it, only points at it. Audio extensions outside the recognized set
	 * fall back to `mp3` to keep the URL shape uniform (matches the Podtrac
	 * / Megaphone / Art19 convention).
	 *
	 * @param int    $blog_id      WPCOM blog ID (Atomic should override via the
	 *                             `wpcom_podcasting_tracked_blog_id` filter).
	 * @param int    $post_id      Episode post ID.
	 * @param string $original_url Original enclosure URL — extension is pulled from here.
	 * @return string
	 */
	private static function build_stats_url( int $blog_id, int $post_id, string $original_url ): string {
		$path = (string) wp_parse_url( $original_url, PHP_URL_PATH );
		$ext  = (string) preg_replace( '/[^a-z0-9]/', '', strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) ) );
		if ( ! in_array( $ext, array( 'mp3', 'm4a', 'm4b', 'aac', 'ogg', 'oga', 'opus', 'wav', 'flac', 'mp4', 'm4v', 'mov' ), true ) ) {
			$ext = 'mp3';
		}
		return sprintf(
			'https://public-api.wordpress.com/wpcom/v2/sites/%d/podcast-play/%d.%s',
			$blog_id,
			$post_id,
			$ext
		);
	}

	/**
	 * Resolve the configured podcast category ID. Prefers the numeric
	 * `podcasting_category_id`, falling back to a slug lookup against the
	 * legacy `podcasting_archive` option — older sites pre-date numeric
	 * storage and only have the slug. Returns 0 when neither resolves.
	 *
	 * A numeric ID whose term was deleted means "not configured" — the slug
	 * is not consulted in that case.
	 *
	 * @return int
	 */
	public static function resolve_category_id(): int {
		$category_id = (int) get_option( 'podcasting_category_id', 0 );
		if ( $category_id > 0 ) {
			$category = get_category( $category_id );
			return ( $category && ! is_wp_error( $category ) && isset( $category->term_id ) ) ? (int) $category->term_id : 0;
		}

		$slug = (string) get_option( 'podcasting_archive', '' );
		if ( '' === $slug ) {
			return 0;
		}

		$term = get_term_by( 'slug', $slug, 'category' );
		return ( $term && ! is_wp_error( $term ) && isset( $term->term_id ) ) ? (int) $term->term_id : 0;
	}

	/**
	 * Episode-level image URL — the post's featured image, Photon-resized,
	 * or `''` when no featured image is set. Used as the fallback per-item
	 * cover when the block doesn't supply its own.
	 *
	 * @param int $post_id Episode post ID.
	 * @return string
	 */
	private static function episode_image_url( int $post_id ): string {
		if ( ! has_post_thumbnail( $post_id ) ) {
			return '';
		}
		$src = wp_get_attachment_image_src( get_post_thumbnail_id( $post_id ), 'full' );
		if ( ! is_array( $src ) || empty( $src[0] ) ) {
			return '';
		}
		return self::maybe_photon( $src[0] );
	}

	/**
	 * Route through Photon at exactly 3000×3000 so the feed always serves a
	 * square cover, regardless of the source aspect ratio. `resize` center-crops
	 * (unlike `fit`, which only constrains within the box); Apple's spec wants
	 * 1400–3000 px square art and rejects non-square covers.
	 *
	 * @param string $url Image URL.
	 * @return string
	 */
	public static function maybe_photon( string $url ): string {
		if ( ! function_exists( 'jetpack_photon_url' ) ) {
			return $url;
		}
		// @phan-suppress-next-line PhanUndeclaredFunction -- Provided by Jetpack's Photon module at runtime; guarded by `function_exists` above.
		return (string) jetpack_photon_url( $url, array( 'resize' => '3000,3000' ), 'https' );
	}

	/**
	 * Build a single `<itunes:category>` tag from a stored option value. The
	 * stored format is one of:
	 *   - `''` (no category)
	 *   - `'Foo'` → single category
	 *   - `'Foo,Bar'` → category Foo with subcategory Bar
	 *
	 * Includes a back-compat translation pass for a few legacy values that were
	 * stored in non-canonical shapes before validation tightened.
	 *
	 * @param string $stored Raw option value.
	 * @return string Empty string if no category, otherwise an XML fragment.
	 */
	public static function category_tag( string $stored ): string {
		static $legacy_aliases = array(
			'Education,Education'                => 'Education',
			'Education,Education Technology'     => 'Education,Educational Technology',
			'Tech News'                          => 'Technology,Tech News',
			'Sports &amp; Recreation,Technology' => 'Technology',
			'Sports &amp; Recreation,Gadgets'    => 'Technology,Gadgets',
			'Sports,Football'                    => 'Sports,American Football',
			'Sports,Soccer'                      => 'Sports,Football (Soccer)',
		);
		$category              = $legacy_aliases[ $stored ] ?? $stored;

		if ( '' === $category ) {
			return '';
		}

		// `ent2ncr()` normalises named HTML entities (e.g. `&nbsp;`, `&copy;`) into
		// numeric character references so an attribute value containing them stays
		// well-formed XML after esc_attr().
		$splits = explode( ',', $category );
		if ( 2 === count( $splits ) ) {
			return '<itunes:category text="' . ent2ncr( esc_attr( $splits[0] ) ) . '">' . "\n"
				. "\t" . '<itunes:category text="' . ent2ncr( esc_attr( $splits[1] ) ) . '" />' . "\n"
				. "</itunes:category>\n";
		}
		return '<itunes:category text="' . ent2ncr( esc_attr( $category ) ) . '" />' . "\n";
	}
}
