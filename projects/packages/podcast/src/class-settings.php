<?php
/**
 * Podcast settings: option schema, sanitizers, and Jetpack Sync opt-in.
 *
 * @package automattic/jetpack-podcast
 */

namespace Automattic\Jetpack\Podcast;

/**
 * Registers the `podcasting_*` options with their `sanitize_callback`s so writes
 * through any path stay validated. The dashboard reads and writes them through the
 * dedicated {@see Podcast_Settings_Endpoint} (`wpcom/v2/podcast/settings`); they
 * are intentionally not exposed through core `/wp/v2/settings`.
 *
 * Array-shaped options merge against stored values on sanitize, not replace —
 * the SPA can PATCH partial entries without losing the rest.
 */
class Settings {

	/**
	 * Per-podcatcher hostname allowlist for `podcasting_show_urls`. `www.` is
	 * stripped before comparison.
	 *
	 * @var array<string, string[]>
	 */
	const SHOW_URL_HOSTS = array(
		'pocketcasts'  => array( 'pca.st', 'pocketcasts.com' ),
		'apple'        => array( 'podcasts.apple.com' ),
		'spotify'      => array( 'open.spotify.com' ),
		'youtube'      => array( 'youtube.com', 'm.youtube.com', 'youtu.be', 'music.youtube.com' ),
		'amazon'       => array(
			'music.amazon.com',
			'music.amazon.co.uk',
			'music.amazon.de',
			'music.amazon.co.jp',
			'music.amazon.com.au',
			'music.amazon.fr',
			'music.amazon.ca',
			'music.amazon.es',
		),
		'iheartradio'  => array( 'iheart.com' ),
		'podcastindex' => array( 'podcastindex.org' ),
	);

	const SHOW_URL_MAX_LENGTH     = 2048;
	const REDIRECT_URL_MAX_LENGTH = 2048;

	/**
	 * Fallback when neither `podcasting_feed_limit` nor `posts_per_rss` is set.
	 */
	const FEED_LIMIT_DEFAULT = 300;

	/**
	 * Ceiling for `podcasting_feed_limit`. Sized against measured feed generation.
	 */
	const FEED_LIMIT_MAX = 500;

	/**
	 * Drives `register_settings()` and the sync whitelist.
	 *
	 * @var string[]
	 */
	const OPTION_NAMES = array(
		'podcasting_category_id',
		'podcasting_title',
		'podcasting_talent_name',
		'podcasting_summary',
		'podcasting_copyright',
		'podcasting_explicit',
		'podcasting_show_type',
		'podcasting_image',
		'podcasting_image_id',
		'podcasting_category_1',
		'podcasting_category_2',
		'podcasting_category_3',
		'podcasting_email',
		'podcasting_show_urls',
		'podcasting_show_states',
		'podcasting_feed_limit',
		'podcasting_redirect_url',
	);

	/**
	 * Wire option registrations + Jetpack Sync opt-in. Idempotent: every
	 * callback is named, so WordPress dedupes repeat calls.
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'jetpack_sync_options_whitelist', array( __CLASS__, 'add_to_sync_whitelist' ) );
		add_action( 'add_option_podcasting_redirect_url', array( __CLASS__, 'purge_feed_cache' ), 10, 0 );
		add_action( 'update_option_podcasting_redirect_url', array( __CLASS__, 'purge_feed_cache' ), 10, 0 );
		add_action( 'delete_option_podcasting_redirect_url', array( __CLASS__, 'purge_feed_cache' ), 10, 0 );
	}

	/**
	 * Add the podcast options to the Jetpack Sync whitelist.
	 *
	 * @param string[] $options Whitelisted option names.
	 * @return string[]
	 */
	public static function add_to_sync_whitelist( $options ) {
		return array_merge( $options, self::OPTION_NAMES );
	}

	/**
	 * `register_setting()` calls. Hooked on `admin_init` and `rest_api_init`.
	 */
	public static function register_settings() {
		$media_settings = array(
			array( 'podcasting_category_id', 'integer', 0, 'absint' ),
			array( 'podcasting_title', 'string', '', 'sanitize_text_field' ),
			array( 'podcasting_talent_name', 'string', '', 'sanitize_text_field' ),
			array( 'podcasting_summary', 'string', '', 'sanitize_textarea_field' ),
			array( 'podcasting_copyright', 'string', '', 'sanitize_text_field' ),
			array( 'podcasting_category_1', 'string', '', 'sanitize_text_field' ),
			array( 'podcasting_category_2', 'string', '', 'sanitize_text_field' ),
			array( 'podcasting_category_3', 'string', '', 'sanitize_text_field' ),
		);

		// Registered under WP core's `media` group to match WPCOM's legacy Media
		// Settings form, so it keeps accepting these.
		foreach ( $media_settings as list( $name, $type, $default, $sanitize ) ) {
			register_setting(
				'media',
				$name,
				array(
					'type'              => $type,
					'default'           => $default,
					'sanitize_callback' => $sanitize,
				)
			);
		}

		register_setting(
			'media',
			'podcasting_image',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'esc_url_raw',
			)
		);

		register_setting(
			'media',
			'podcasting_explicit',
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_explicit' ),
			)
		);

		register_setting(
			'media',
			'podcasting_show_type',
			array(
				'type'              => 'string',
				'default'           => 'episodic',
				'sanitize_callback' => array( __CLASS__, 'sanitize_show_type' ),
			)
		);

		// Registered under WP core's `options` group: settings WPCOM never wired
		// into a Settings API form.
		register_setting(
			'options',
			'podcasting_email',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_email',
			)
		);

		register_setting(
			'options',
			'podcasting_image_id',
			array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => 'absint',
			)
		);

		register_setting(
			'options',
			'podcasting_show_urls',
			array(
				'type'              => 'object',
				'default'           => array(),
				'sanitize_callback' => array( __CLASS__, 'sanitize_show_urls' ),
			)
		);

		register_setting(
			'options',
			'podcasting_show_states',
			array(
				'type'              => 'object',
				'default'           => array(),
				'sanitize_callback' => array( __CLASS__, 'sanitize_show_states' ),
			)
		);

		// Default is the unset sentinel, not `FEED_LIMIT_DEFAULT`: `update_option()`
		// compares against the default-backed read and bails before creating the
		// row, so any other default would make that exact value unsavable.
		register_setting(
			'options',
			'podcasting_feed_limit',
			array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => array( __CLASS__, 'sanitize_feed_limit' ),
			)
		);

		register_setting(
			'options',
			'podcasting_redirect_url',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( __CLASS__, 'sanitize_redirect_url' ),
			)
		);
	}

	/**
	 * Stable, fully-padded settings payload for the REST endpoint. Every
	 * `OPTION_NAMES` key is present; the two podcatcher maps are padded to all
	 * known directories with empty strings so the SPA always sees a fixed shape.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$empty_map   = array_fill_keys( array_keys( self::SHOW_URL_HOSTS ), '' );
		$show_urls   = (array) get_option( 'podcasting_show_urls', array() );
		$show_states = (array) get_option( 'podcasting_show_states', array() );

		return array(
			'podcasting_category_id'  => (int) get_option( 'podcasting_category_id', 0 ),
			'podcasting_title'        => (string) get_option( 'podcasting_title', '' ),
			'podcasting_talent_name'  => (string) get_option( 'podcasting_talent_name', '' ),
			'podcasting_summary'      => (string) get_option( 'podcasting_summary', '' ),
			'podcasting_copyright'    => (string) get_option( 'podcasting_copyright', '' ),
			'podcasting_explicit'     => self::sanitize_explicit( get_option( 'podcasting_explicit', false ) ),
			'podcasting_show_type'    => self::show_type(),
			'podcasting_image'        => self::raw_show_image_url(),
			'podcasting_image_id'     => (int) get_option( 'podcasting_image_id', 0 ),
			'podcasting_category_1'   => (string) get_option( 'podcasting_category_1', '' ),
			'podcasting_category_2'   => (string) get_option( 'podcasting_category_2', '' ),
			'podcasting_category_3'   => (string) get_option( 'podcasting_category_3', '' ),
			'podcasting_email'        => (string) get_option( 'podcasting_email', '' ),
			'podcasting_show_urls'    => array_merge( $empty_map, array_intersect_key( $show_urls, $empty_map ) ),
			'podcasting_show_states'  => array_merge( $empty_map, array_intersect_key( $show_states, $empty_map ) ),
			'podcasting_feed_limit'   => self::feed_limit(),
			'podcasting_feed_url'     => self::feed_url(),
			'podcasting_redirect_url' => self::redirect_url(),
		);
	}

	/**
	 * Episodes the podcast feed should carry. Until the site sets one this seeds
	 * from core's `posts_per_rss`, so existing feeds keep their current length.
	 *
	 * Sanitized on read because Sync writes on shadow blogs never hit the
	 * registered `sanitize_callback`.
	 *
	 * @return int
	 */
	public static function feed_limit(): int {
		return self::sanitize_feed_limit( get_option( 'podcasting_feed_limit', 0 ) );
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
	 * @since $$next-version$$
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
	 * Canonical RSS feed URL for the configured podcast category. Derived
	 * read-only field on the settings payload — not a stored option.
	 *
	 * Built with WordPress's own {@see get_term_feed_link()} so it stays correct
	 * across every permalink structure (pretty, plain `?cat=N`, no trailing
	 * slash) and is identical on WPCOM and self-hosted. This is the URL the
	 * category feed is actually served at — the SPA must not reconstruct it by
	 * string-appending `feed/` to the archive link.
	 *
	 * @param int|null $category_id Optional category ID; defaults to {@see self::resolve_category_id()}.
	 * @return string Feed URL, or '' when no valid category is configured.
	 */
	public static function feed_url( ?int $category_id = null ): string {
		$category_id = null === $category_id ? self::resolve_category_id() : $category_id;
		if ( $category_id <= 0 ) {
			return '';
		}
		$link = get_term_feed_link( $category_id, 'category' );
		if ( false === $link ) {
			return '';
		}
		// get_term_feed_link() HTML-escapes the query separator (`&amp;`) in the
		// plain-permalink form because core builds it for HTML attributes. The
		// dashboard copies this straight into a directory submission field, so
		// decode it back to a literal URL — otherwise `?feed=rss2&amp;cat=N` loses
		// the `cat` filter and serves the whole-site feed instead of the category.
		return html_entity_decode( $link, ENT_QUOTES );
	}

	/**
	 * Podcast feed URLs (canonical and common WordPress feed variants) to purge
	 * from page and edge caches when the feed redirect changes.
	 *
	 * @since $$next-version$$
	 * @param int|null $category_id Optional category ID; defaults to {@see self::resolve_category_id()}.
	 * @return string[]
	 */
	public static function feed_cache_urls( ?int $category_id = null ): array {
		$resolved_id = null === $category_id ? self::resolve_category_id() : $category_id;
		$feed_url    = self::feed_url( $resolved_id );
		if ( '' === $feed_url ) {
			return array();
		}

		$urls = array( $feed_url );
		$path = (string) wp_parse_url( $feed_url, PHP_URL_PATH );
		if ( 1 === preg_match( '#/feed/?$#', $path ) ) {
			$no_slash = untrailingslashit( $feed_url );
			$urls[]   = $no_slash;
			foreach ( array( 'rss2', 'atom', 'rss', 'rdf' ) as $format ) {
				$urls[] = $no_slash . '/' . $format . '/';
				$urls[] = $no_slash . '/' . $format;
			}
		} else {
			foreach ( array( 'atom', 'rss', 'rdf' ) as $format ) {
				$variant = get_term_feed_link( $resolved_id, 'category', $format );
				if ( is_string( $variant ) && '' !== $variant ) {
					$urls[] = html_entity_decode( $variant, ENT_QUOTES );
				}
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Purge cached podcast feed responses from Batcache and the host edge cache.
	 *
	 * @since $$next-version$$
	 * @param int|null $category_id Optional category ID; defaults to {@see self::resolve_category_id()}.
	 * @return string[] Purged URLs.
	 */
	public static function purge_feed_cache( ?int $category_id = null ): array {
		$urls = self::feed_cache_urls( $category_id );
		if ( empty( $urls ) ) {
			return array();
		}

		$clear_url = function_exists( 'batcache_clear_url' ) ? 'batcache_clear_url' : null;
		if ( ! $clear_url && function_exists( 'pcm_flush_batcache_url' ) ) {
			$clear_url = 'pcm_flush_batcache_url';
		}
		if ( $clear_url ) {
			foreach ( $urls as $cached_url ) {
				// @phan-suppress-next-line PhanUndeclaredFunctionInCallable -- Optional Batcache/Pressable cache API, guarded by function_exists() above.
				$clear_url( $cached_url );
			}
		}

		/**
		 * Purge specific URLs from the host's edge cache when the podcast feed redirect changes.
		 *
		 * Handled by the WP Cloud / Atomic edge-cache mu-plugin; a no-op where not hooked.
		 *
		 * @since $$next-version$$
		 * @param string[] $urls Podcast feed URLs to purge.
		 */
		do_action( 'edge_cache_purge_uris', $urls );

		return $urls;
	}

	/**
	 * Per-key type map for the endpoint's update args. Type coercion only — the
	 * registered `sanitize_callback`s do the real validation on write, so a single
	 * bad field can't 400 the whole partial patch.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function rest_schema_properties(): array {
		return array(
			'podcasting_category_id'  => array( 'type' => 'integer' ),
			'podcasting_title'        => array( 'type' => 'string' ),
			'podcasting_talent_name'  => array( 'type' => 'string' ),
			'podcasting_summary'      => array( 'type' => 'string' ),
			'podcasting_copyright'    => array( 'type' => 'string' ),
			'podcasting_explicit'     => array( 'type' => array( 'boolean', 'string' ) ),
			'podcasting_show_type'    => array( 'type' => 'string' ),
			'podcasting_image'        => array( 'type' => 'string' ),
			'podcasting_image_id'     => array( 'type' => 'integer' ),
			'podcasting_category_1'   => array( 'type' => 'string' ),
			'podcasting_category_2'   => array( 'type' => 'string' ),
			'podcasting_category_3'   => array( 'type' => 'string' ),
			'podcasting_email'        => array( 'type' => 'string' ),
			'podcasting_show_urls'    => array( 'type' => 'object' ),
			'podcasting_show_states'  => array( 'type' => 'object' ),
			'podcasting_feed_limit'   => array( 'type' => 'integer' ),
			'podcasting_redirect_url' => array( 'type' => 'string' ),
		);
	}

	/**
	 * Show cover image URL: `podcasting_image_id` resolved to its attachment
	 * URL when it points at an image, otherwise the raw `podcasting_image`
	 * option. Never Photon-routed — feed rendering applies its own resize.
	 *
	 * @return string Image URL, or '' when not configured.
	 */
	public static function raw_show_image_url(): string {
		$image_id = (int) get_option( 'podcasting_image_id', 0 );
		if ( $image_id > 0 && wp_attachment_is_image( $image_id ) ) {
			$url = wp_get_attachment_url( $image_id );
			if ( false !== $url ) {
				return $url;
			}
		}
		return (string) get_option( 'podcasting_image', '' );
	}

	/**
	 * `'yes'` (any case) or boolean true → true; everything else → false. The
	 * feed only emits true/false; the legacy `'clean'` value collapses to false
	 * because the WPCOM feed builder already treats it that way.
	 *
	 * @param mixed $value Raw input.
	 * @return bool
	 */
	public static function sanitize_explicit( $value ) {
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( 'yes', 'true', '1' ), true );
		}
		return true === $value || 1 === $value;
	}

	/**
	 * `'serial'` (any case) stays serial; everything else is `'episodic'`.
	 *
	 * @param mixed $value Raw input.
	 * @return string
	 */
	public static function sanitize_show_type( $value ) {
		return is_string( $value ) && 'serial' === strtolower( $value ) ? 'serial' : 'episodic';
	}

	/**
	 * Stored show type, sanitized on read because Sync writes on shadow blogs
	 * never hit the registered `sanitize_callback`.
	 *
	 * @return string
	 */
	public static function show_type(): string {
		return self::sanitize_show_type( get_option( 'podcasting_show_type', 'episodic' ) );
	}

	/**
	 * Validate a feed redirect URL without DNS lookups (HTTP/HTTPS, <= REDIRECT_URL_MAX_LENGTH,
	 * dot-separated host, no credentials, and not pointing at this site's own podcast feed).
	 *
	 * @since $$next-version$$
	 * @param mixed $value Candidate URL.
	 * @return string Sanitized URL, or `''` if invalid.
	 */
	public static function validate_redirect_url( $value ): string {
		$trimmed = is_string( $value ) ? trim( $value ) : '';
		$scheme  = '' !== $trimmed && strlen( $trimmed ) <= self::REDIRECT_URL_MAX_LENGTH ? wp_parse_url( $trimmed, PHP_URL_SCHEME ) : '';
		if ( ! is_string( $scheme ) || ! in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		$cleaned = esc_url_raw( $trimmed, array( 'http', 'https' ) );
		$parsed  = '' !== $cleaned && false !== filter_var( $cleaned, FILTER_VALIDATE_URL ) ? wp_parse_url( $cleaned ) : false;
		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) || isset( $parsed['user'] ) || isset( $parsed['pass'] ) ) {
			return '';
		}
		$host = rtrim( strtolower( (string) $parsed['host'] ), '.' );
		if ( '' === $host || false === strpos( $host, '.' ) || 0 === strpos( $host, '.' ) || false !== strpos( $host, '..' ) || false !== strpbrk( $host, ':#?[]' ) ) {
			return '';
		}
		$current_feed = self::feed_url();
		return '' !== $current_feed && self::points_to_current_feed( $cleaned, $current_feed ) ? '' : $cleaned;
	}

	/**
	 * Normalized hostnames belonging to this site (used to block redirect loops
	 * through primary or alias domains).
	 *
	 * @since $$next-version$$
	 * @param string $current_feed Optional canonical podcast feed URL.
	 * @return string[]
	 */
	public static function site_hosts( string $current_feed = '' ): array {
		$hosts = array();
		foreach ( array( $current_feed, home_url(), site_url() ) as $url ) {
			$host = '' !== $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
			if ( is_string( $host ) && '' !== $host ) {
				$hosts[] = $host;
			}
		}
		$site = is_multisite() ? get_site() : null;
		if ( $site instanceof \WP_Site && '' !== $site->domain ) {
			$hosts[] = $site->domain;
		}

		/**
		 * Filters the hostnames treated as belonging to this site when checking
		 * whether a podcast feed redirect URL would loop back to the same site.
		 *
		 * Hosts are normalized (`www.` stripped, lowercased, trailing dots removed)
		 * after filtering. Hosting platforms with mapped domains or aliases (such as
		 * WordPress.com) can append those hostnames here.
		 *
		 * @since $$next-version$$
		 * @param string[] $hosts        Hostnames belonging to the site.
		 * @param string   $current_feed Canonical podcast feed URL.
		 */
		$filtered = (array) apply_filters( 'jetpack_podcast_redirect_site_hosts', $hosts, $current_feed );

		$normalized = array();
		foreach ( $filtered as $host ) {
			$clean = is_string( $host ) ? self::normalize_host( $host ) : '';
			if ( '' !== $clean ) {
				$normalized[] = $clean;
			}
		}

		return array_values( array_unique( $normalized ) );
	}

	/**
	 * Whether `$url` points back to `$current_feed` (including `www.`, alias hosts, and WordPress canonical feed variants).
	 *
	 * @param string $url          Candidate redirect URL.
	 * @param string $current_feed Canonical podcast feed URL.
	 * @return bool
	 */
	private static function points_to_current_feed( string $url, string $current_feed ): bool {
		$candidate = self::normalize_url_for_comparison( $url );
		$current   = self::normalize_url_for_comparison( $current_feed );
		if ( null === $candidate || null === $current || $candidate['port'] !== $current['port'] ) {
			return false;
		}
		if ( ! in_array( $candidate['host'], self::site_hosts( $current_feed ), true ) ) {
			return false;
		}
		if ( $candidate['path'] === $current['path'] && $candidate['query'] === $current['query'] ) {
			return true;
		}
		$feed_param = $candidate['query']['feed'] ?? null;
		$t_path     = strtolower( rawurldecode( $candidate['path'] ) );
		$has_feed   = ( is_scalar( $feed_param ) && '' !== (string) $feed_param ) || 1 === preg_match( '#/(?:feed|rdf|rss|rss2|atom)$#', $t_path );
		if ( '' !== $current['path'] ) {
			$c_path  = strtolower( rawurldecode( $current['path'] ) );
			$archive = '/feed' === substr( $c_path, -5 ) ? substr( $c_path, 0, -5 ) : '';
			if ( $t_path === $c_path || ( '' !== $archive && $has_feed && $t_path === $archive ) || 0 === strpos( $t_path, ( '' !== $archive ? $archive : $c_path ) . '/' ) ) {
				return true;
			}
		}
		$category_id = self::resolve_category_id();
		if ( $category_id <= 0 || ! $has_feed ) {
			return false;
		}
		$cat_name = $candidate['query']['category_name'] ?? null;
		$term     = is_scalar( $cat_name ) ? get_category( $category_id ) : null;
		return ( isset( $candidate['query']['cat'] ) && is_scalar( $candidate['query']['cat'] ) && (int) $candidate['query']['cat'] === $category_id ) ||
			( $term instanceof \WP_Term && sanitize_title( wp_basename( (string) $cat_name ) ) === strtolower( $term->slug ) );
	}

	/**
	 * Sanitize `podcasting_redirect_url` on write (empty clears; invalid preserves existing).
	 *
	 * @since $$next-version$$
	 * @param mixed $value Raw input.
	 * @return string
	 */
	public static function sanitize_redirect_url( $value ): string {
		if ( is_string( $value ) && '' === trim( $value ) ) {
			return '';
		}
		$validated = self::validate_redirect_url( $value );
		return '' !== $validated ? $validated : self::redirect_url();
	}

	/**
	 * Stored feed redirect URL, validated on read (Sync writes skip sanitizers).
	 *
	 * @since $$next-version$$
	 * @return string
	 */
	public static function redirect_url(): string {
		return self::validate_redirect_url( get_option( 'podcasting_redirect_url', '' ) );
	}

	/**
	 * Whether two URLs match after normalizing scheme, `www.`, default ports, trailing slashes, and `redirect`.
	 *
	 * @since $$next-version$$
	 * @param string $url_a First URL.
	 * @param string $url_b Second URL.
	 * @return bool
	 */
	public static function urls_match( string $url_a, string $url_b ): bool {
		$norm_a = self::normalize_url_for_comparison( $url_a );
		return null !== $norm_a && $norm_a === self::normalize_url_for_comparison( $url_b );
	}

	/**
	 * Normalize a URL into a comparable tuple (omitting scheme and `www.` to catch canonical loops).
	 *
	 * @param string $url URL to normalize.
	 * @return array{host: string, port: int|null, path: string, query: array<string, mixed>}|null
	 */
	private static function normalize_url_for_comparison( string $url ): ?array {
		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) ) {
			return null;
		}
		$port  = isset( $parsed['port'] ) ? (int) $parsed['port'] : null;
		$query = array();
		if ( ! empty( $parsed['query'] ) ) {
			wp_parse_str( (string) $parsed['query'], $query );
			unset( $query['redirect'] );
			ksort( $query );
		}
		return array(
			'host'  => self::normalize_host( (string) $parsed['host'] ),
			'port'  => ( 80 === $port || 443 === $port ) ? null : $port,
			'path'  => untrailingslashit( (string) ( $parsed['path'] ?? '' ) ),
			'query' => $query,
		);
	}

	/**
	 * Normalize a hostname (or full URL) to lowercase with `www.` and trailing dots removed.
	 *
	 * @param string $host Hostname or URL.
	 * @return string
	 */
	private static function normalize_host( string $host ): string {
		$host = trim( $host );
		if ( false !== strpos( $host, '://' ) ) {
			$parsed = wp_parse_url( $host, PHP_URL_HOST );
			$host   = is_string( $parsed ) ? $parsed : '';
		}
		return (string) preg_replace( '/^www\./', '', rtrim( strtolower( $host ), '.' ) );
	}

	/**
	 * Clamp the feed episode limit to 1–{@see self::feed_limit_max()}. Cleared and
	 * junk input resolves the way an unset option does — the site's own
	 * `posts_per_rss` — rather than emptying the feed or jumping it to a default
	 * far above whatever the site was already serving.
	 *
	 * @param mixed $value Raw input.
	 * @return int
	 */
	public static function sanitize_feed_limit( $value ) {
		$value = (int) $value;
		if ( $value < 1 ) {
			$value = (int) get_option( 'posts_per_rss', self::FEED_LIMIT_DEFAULT );
		}

		return min( $value < 1 ? self::FEED_LIMIT_DEFAULT : $value, self::feed_limit_max() );
	}

	/**
	 * Most episodes the podcast feed will carry.
	 *
	 * @return int
	 */
	public static function feed_limit_max(): int {
		/**
		 * Filters the ceiling for the podcast feed's episode limit. Raising it
		 * renders that many items in one request, so only where the host can
		 * absorb it.
		 *
		 * @since 1.5.0
		 *
		 * @param int $max Maximum episodes a podcast feed may carry.
		 */
		$max = (int) apply_filters( 'jetpack_podcast_feed_limit_max', self::FEED_LIMIT_MAX );

		return max( 1, $max );
	}

	/**
	 * Merge a partial show-URLs patch into the stored value. Empty string for a
	 * known key removes that entry; URLs failing the per-podcatcher hostname
	 * allowlist are silently dropped (the SPA validates the same allowlist).
	 *
	 * @param mixed $input Incoming patch.
	 * @return array<string, string>
	 */
	public static function sanitize_show_urls( $input ) {
		$current = array_filter(
			array_intersect_key( (array) get_option( 'podcasting_show_urls', array() ), self::SHOW_URL_HOSTS ),
			static function ( $value ) {
				return is_string( $value ) && '' !== $value;
			}
		);

		if ( ! is_array( $input ) ) {
			return $current;
		}

		foreach ( array_intersect_key( $input, self::SHOW_URL_HOSTS ) as $key => $value ) {
			$value = is_string( $value ) ? trim( $value ) : '';

			if ( '' === $value ) {
				unset( $current[ $key ] );
				continue;
			}

			$cleaned = self::sanitize_show_url( $key, $value );
			if ( null !== $cleaned ) {
				$current[ $key ] = $cleaned;
			}
		}

		return $current;
	}

	/**
	 * Merge a partial show-states patch into the stored value. Values outside
	 * the allowed `'pending'`/`'active'` set are dropped; empty string clears a
	 * stored entry. `'active'` → `'pending'` is
	 * refused so a stale SPA cache can't downgrade a state that `Feed_Detection`
	 * promoted via real UA evidence (explicit `''` clears still work).
	 *
	 * @param mixed $input Incoming patch.
	 * @return array<string, string>
	 */
	public static function sanitize_show_states( $input ) {
		$current = array_filter(
			array_intersect_key( (array) get_option( 'podcasting_show_states', array() ), self::SHOW_URL_HOSTS ),
			static function ( $value ) {
				return is_string( $value ) && '' !== $value;
			}
		);

		if ( ! is_array( $input ) ) {
			return $current;
		}

		foreach ( array_intersect_key( $input, self::SHOW_URL_HOSTS ) as $key => $value ) {
			$value = is_string( $value ) ? trim( $value ) : '';

			if ( '' === $value ) {
				unset( $current[ $key ] );
				continue;
			}

			if ( ! in_array( $value, array( 'pending', 'active' ), true ) ) {
				continue;
			}

			if ( 'pending' === $value && isset( $current[ $key ] ) && 'active' === $current[ $key ] ) {
				continue;
			}

			$current[ $key ] = $value;
		}

		return $current;
	}

	/**
	 * Validate a URL against the per-podcatcher hostname allowlist.
	 *
	 * @param string $key Podcatcher key.
	 * @param string $url Candidate URL.
	 * @return string|null Cleaned URL, or null if the host isn't in the allowlist.
	 */
	private static function sanitize_show_url( $key, $url ) {
		if ( ! isset( self::SHOW_URL_HOSTS[ $key ] ) ) {
			return null;
		}

		if ( ! is_string( $url ) || strlen( $url ) > self::SHOW_URL_MAX_LENGTH ) {
			return null;
		}

		$cleaned = esc_url_raw( $url, array( 'https' ) );
		if ( '' === $cleaned ) {
			return null;
		}

		if ( ! wp_http_validate_url( $cleaned ) ) {
			return null;
		}

		$host = wp_parse_url( $cleaned, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return null;
		}

		$host = strtolower( $host );
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}

		return in_array( $host, self::SHOW_URL_HOSTS[ $key ], true ) ? $cleaned : null;
	}
}
