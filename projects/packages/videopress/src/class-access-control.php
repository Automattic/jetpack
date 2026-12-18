<?php
/**
 * VideoPress Access Control.
 *
 * @package automattic/jetpack-videopress
 */

namespace Automattic\Jetpack\VideoPress;

use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service;
use Automattic\Jetpack\Modules;
use VIDEOPRESS_PRIVACY;
use WP_Post;

/**
 * VideoPress video access control utilities.
 *
 * Note: this is also being used on WordPress.com.
 * Use IS_WPCOM checks for functionality that is specific to WPCOM/Jetpack.
 */
class Access_Control {

	/**
	 * Singleton Access_Control instance.
	 *
	 * @var Access_Control
	 **/
	private static $instance = null;

	/**
	 * Guid to subscription plan, store, for when used inline on a page.
	 *
	 * @var array
	 */
	private $guids_to_subscriptions = array();

	/**
	 * Set that this guid is controlled by a subscription.
	 *
	 * @param string     $guid            The guid to set.
	 * @param string|int $subscription_id The subscription to set.
	 *
	 * @return Access_Control
	 */
	public function set_guid_subscription( $guid, $subscription_id ) {
		$this->guids_to_subscriptions[ $guid ] = $subscription_id;
		return $this;
	}

	/**
	 * Get the subscription for a guid.
	 *
	 * @param string $guid The guid to get.
	 *
	 * @return string|int|false
	 */
	public function get_subscription_plan_id( $guid ) {
		return $this->guids_to_subscriptions[ $guid ] ?? false;
	}

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Determines if Jetpack Memberships are available.
	 *
	 * @return bool
	 */
	private function jetpack_memberships_available() {
		return class_exists( '\Jetpack_Memberships' );
	}

	/**
	 * Determines if Jetpack Subscriptions are available.
	 *
	 * @return bool
	 */
	private function jetpack_subscriptions_available() {
		$is_module_active = ( new Modules() )->is_active( 'subscriptions' );
		if ( ! $is_module_active ) {
			return false;
		}

		if ( function_exists( '\Automattic\Jetpack\Extensions\Premium_Content\subscription_service' ) ) {
			return true;
		}

		if ( ! defined( 'JETPACK__PLUGIN_DIR' ) ) {
			return false;
		}

		$subscription_service_file_path = JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
		if ( ! file_exists( $subscription_service_file_path ) ) {
			return false;
		}

		require_once $subscription_service_file_path;

		return function_exists( '\Automattic\Jetpack\Extensions\Premium_Content\subscription_service' );
	}

	/**
	 * Check default user access. By default, subscribers or higher can view videos.
	 *
	 * @param WP_Post $post_to_check The post to check.
	 *
	 * @return bool
	 **/
	private function get_default_user_capability_for_post( $post_to_check ) {
		if ( ! isset( $post_to_check->ID ) ) {
			return false;
		}

		$default_auth = current_user_can( 'read_post', $post_to_check->ID );

		return $default_auth;
	}

	/**
	 * Determines if the current user can access restricted content and builds the restriction_details array.
	 *
	 * @param string $guid the video guid.
	 * @param int    $embedded_post_id the post id.
	 * @param int    $selected_plan_id the selected plan id if applicable.
	 *
	 * @return array
	 */
	private function build_restriction_details( $guid, $embedded_post_id, $selected_plan_id ) {
		// A missing post ID does not fall back to the global post, as get_post( 0 ) would.
		$post_to_check = $embedded_post_id > 0 ? get_post( $embedded_post_id ) : null;

		// Only a published embedding post can authorize playback.
		if ( ! $post_to_check instanceof WP_Post || 'publish' !== $post_to_check->post_status ) {
			$restriction_details = $this->default_video_restriction_details( false );
			return $this->filter_video_restriction_details( $restriction_details, $guid, $embedded_post_id, $selected_plan_id );
		}

		// Every visitor sees the active theme's templates, but read_post on them needs edit_theme_options.
		if ( self::is_active_theme_template( $post_to_check ) ) {
			$restriction_details = $this->default_video_restriction_details( current_user_can( 'read' ) );
			return $this->check_block_level_access( $restriction_details, $guid, $embedded_post_id, $selected_plan_id, true );
		}

		$default_auth        = $this->get_default_user_capability_for_post( $post_to_check );
		$restriction_details = $this->default_video_restriction_details( $default_auth );
		// Logged-out visitors never have read_post, so a public post admits them on its status alone.
		// Neither check knows about post passwords, which the page enforces for everyone.
		$password_required   = post_password_required( $post_to_check );
		$post_admits_visitor = ( $default_auth || is_post_publicly_viewable( $post_to_check ) )
			&& ! $password_required;

		if ( $this->jetpack_memberships_available() ) {
			$post_access_level = \Jetpack_Memberships::get_post_access_level( $embedded_post_id );
			if ( 'everybody' !== $post_access_level ) {
				$memberships_can_view_post         = is_callable( array( '\Jetpack_Memberships', 'user_has_subscription_access' ) )
					&& \Jetpack_Memberships::user_has_subscription_access( $embedded_post_id );
				$restriction_details               = $this->get_subscriber_only_restriction_details( $default_auth );
				$restriction_details['can_access'] = $memberships_can_view_post;
				$post_admits_visitor               = $post_admits_visitor && $memberships_can_view_post;
			}
		}

		$restriction_details['can_access'] = $restriction_details['can_access'] && ! $password_required;

		return $this->check_block_level_access(
			$restriction_details,
			$guid,
			$embedded_post_id,
			$selected_plan_id,
			$post_admits_visitor
		);
	}

	/**
	 * Determines if the current user can access restricted block content and updates the restriction_details array.
	 *
	 * @param array  $restriction_details the restriction details array.
	 * @param string $guid the video guid.
	 * @param int    $embedded_post_id the post id.
	 * @param int    $selected_plan_id the plan id sent with the request. Only passed on to the filter below.
	 * @param bool   $post_admits_visitor Whether the embedding post itself, and any paywall on it, lets the visitor in.
	 *
	 * @return array
	 */
	private function check_block_level_access( $restriction_details, $guid, $embedded_post_id, $selected_plan_id, $post_admits_visitor ) {
		// Plans come from the stored blocks; null means no Paid Content block wraps the guid.
		$required_plan_id_sets = $this->get_required_plan_id_sets_for_guid( $embedded_post_id, $guid );

		if ( $this->jetpack_subscriptions_available() && null !== $required_plan_id_sets ) {
			$prior_can_access    = $restriction_details['can_access'];
			$restriction_details = $this->get_subscriber_only_restriction_details( $prior_can_access );

			// Every gating block must admit the visitor; one that configures no plan admits no one.
			$can_view = ! empty( $required_plan_id_sets );
			foreach ( $required_plan_id_sets as $required_plan_ids ) {
				if ( empty( $required_plan_ids ) || ! $this->block_gate_grants_access( $required_plan_ids, $embedded_post_id ) ) {
					$can_view = false;
					break;
				}
			}

			// A block grant also requires the post-level decision.
			$restriction_details['can_access'] = $post_admits_visitor && $can_view;
		}

		return $this->filter_video_restriction_details(
			$restriction_details,
			$guid,
			$embedded_post_id,
			$selected_plan_id
		);
	}

	/**
	 * Ask the premium-content block's own gate whether the visitor may view content behind these plans.
	 *
	 * Sharing the gate keeps playback and the page in agreement, including on tier upgrades.
	 *
	 * @param int[] $required_plan_ids Plan ids derived from the block wrapping the guid.
	 * @param int   $embedded_post_id  The post the block lives in; there is no loop post to fall back on here.
	 *
	 * @return bool
	 */
	private function block_gate_grants_access( $required_plan_ids, $embedded_post_id ) {
		// The gate normally loads with the Paid Content block, which a site can have switched off.
		if (
			! function_exists( '\Automattic\Jetpack\Extensions\Premium_Content\visitor_has_subscription_access_to_plan_ids' )
			&& defined( 'JETPACK__PLUGIN_DIR' )
		) {
			$access_check_path = JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/access-check.php';
			if ( file_exists( $access_check_path ) ) {
				require_once $access_check_path;
			}
		}

		if ( function_exists( '\Automattic\Jetpack\Extensions\Premium_Content\visitor_has_subscription_access_to_plan_ids' ) ) {
			return (bool) \Automattic\Jetpack\Extensions\Premium_Content\visitor_has_subscription_access_to_plan_ids( $required_plan_ids, $embedded_post_id );
		}

		// A newer standalone VideoPress can run beside an older Jetpack that lacks the shared gate.
		// Exact plan matching is stricter than the gate for tiers, never more permissive.
		$paywall = \Automattic\Jetpack\Extensions\Premium_Content\subscription_service();

		// Only paid subscribers should be granted access to the premium content.
		$access_level = '';
		if ( class_exists( Abstract_Token_Subscription_Service::class ) ) {
			$access_level = Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS;
		}

		// Deny when the service has no entitlement-only check.
		return is_callable( array( $paywall, 'visitor_has_subscription_access' ) )
			// @phan-suppress-next-line PhanUndeclaredMethod -- Optional method is checked above to support older services.
			&& $paywall->visitor_has_subscription_access( $required_plan_ids, $access_level, $embedded_post_id );
	}

	/**
	 * Returns the default restriction_details for a video.
	 *
	 * @param bool $default_can_access The default auth.
	 *
	 * @return array
	 **/
	private function get_subscriber_only_restriction_details( $default_can_access = false ) {
		return array(
			'provider'             => 'jetpack_memberships',
			'title'                => __( 'This video is subscriber-only', 'jetpack-videopress-pkg' ),
			'unauthorized_message' => __( 'You need to be subscribed to view this video', 'jetpack-videopress-pkg' ),
			'can_access'           => $default_can_access,
		);
	}

	/**
	 * Filters restriction details.
	 *
	 * @param array  $video_restriction_details The restriction details.
	 * @param string $guid The video guid.
	 * @param int    $embedded_post_id The post id.
	 * @param int    $selected_plan_id The selected plan id if applicable.
	 *
	 * @return array
	 */
	private function filter_video_restriction_details( $video_restriction_details, $guid, $embedded_post_id, $selected_plan_id ) {
		/**
		 * Filters the video restriction details.
		 *
		 * @param array  $video_restriction_details The restriction details.
		 * @param string $guid The video guid.
		 * @param int    $embedded_post_id The post id.
		 * @param int    $selected_plan_id The selected plan id if applicable.
		 *
		 * @return array
		 */
		return (array) apply_filters( 'videopress_video_restriction_details', $video_restriction_details, $guid, $embedded_post_id, $selected_plan_id );
	}

	/**
	 * Returns the default restriction_details for a video.
	 *
	 * @param bool $default_can_access The default auth.
	 *
	 * @return array
	 **/
	private function default_video_restriction_details( $default_can_access = false ) {
		$restriction_details = array(
			'version'              => '1',
			'provider'             => 'auth',
			'title'                => __( 'Unauthorized', 'jetpack-videopress-pkg' ),
			'unauthorized_message' => __( 'Unauthorized', 'jetpack-videopress-pkg' ),
			'can_access'           => $default_can_access,
		);

		return $restriction_details;
	}

	/**
	 * How long the per-post GUID list stays cached.
	 *
	 * @var int
	 */
	const GUID_CACHE_EXPIRATION = 12 * HOUR_IN_SECONDS;

	/**
	 * Prefix of the per-post GUID list's transient. Change it to drop lists saved by earlier versions.
	 *
	 * @var string
	 */
	private const GUID_CACHE_KEY_PREFIX = 'videopress_guids_v2_';

	/**
	 * Maximum number of synced-pattern (wp_block) refs resolved per scan.
	 *
	 * @var int
	 */
	const MAX_PATTERN_REFS = 20;

	/**
	 * Maximum number of synced-pattern refs looked up per scan, readable or not.
	 *
	 * @var int
	 */
	const MAX_PATTERN_LOOKUPS = 100;

	/**
	 * Blocks that choose their videos when they render, so the stored post content never names them.
	 *
	 * @var string[]
	 */
	const DYNAMIC_VIDEO_BLOCKS = array( 'videopress/latest-videos-playlist' );

	/**
	 * Build and cache the list of VideoPress GUIDs present in a post.
	 *
	 * Scans the post content for VideoPress video and playlist blocks, shortcodes, and
	 * URLs, then caches the GUID list in a transient for fast lookup during authorization
	 * checks. Synced pattern (core/block) refs are resolved manually: parse_blocks() does
	 * NOT expand them — their content lives in the referenced wp_block post and is only
	 * expanded by WordPress at render time.
	 *
	 * @param int $post_id The post ID to scan.
	 * @return array Array of VideoPress GUIDs found in the post.
	 */
	public static function build_and_cache_post_guids( $post_id ) {
		if ( empty( $post_id ) ) {
			return array();
		}

		$post_id       = absint( $post_id );
		$transient_key = self::GUID_CACHE_KEY_PREFIX . $post_id;

		// Check if already cached.
		$cached_guids = get_transient( $transient_key );
		if ( false !== $cached_guids ) {
			return (array) $cached_guids;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || empty( $post->post_content ) ) {
			set_transient( $transient_key, array(), self::GUID_CACHE_EXPIRATION );
			return array();
		}

		$visited_refs = array();
		$guids        = self::collect_guids_from_content( $post->post_content, $visited_refs );

		// Cache and return unique GUIDs.
		$unique_guids = array_values( array_unique( array_filter( $guids ) ) );
		set_transient( $transient_key, $unique_guids, self::GUID_CACHE_EXPIRATION );

		return $unique_guids;
	}

	/**
	 * Get the post a block is rendering on, for playback authorization.
	 *
	 * Falls back to the current block template on views without a post, such as a 404 page.
	 *
	 * @since 0.64.0
	 *
	 * @param \WP_Block|null $block The block being rendered.
	 * @return int The post ID, or 0 when there is none.
	 */
	public static function get_embedding_post_id( $block = null ) {
		$post_id = $block instanceof \WP_Block && isset( $block->context['postId'] )
			? $block->context['postId']
			: get_the_ID();

		return $post_id ? absint( $post_id ) : self::get_current_template_post_id();
	}

	/**
	 * Get the stored post ID of the block template being rendered.
	 *
	 * Templates still served from theme files have no post, so they return 0.
	 *
	 * @since 0.64.0
	 *
	 * @return int The wp_template post ID, or 0.
	 */
	public static function get_current_template_post_id() {
		global $_wp_current_template_id;

		if ( empty( $_wp_current_template_id ) || ! is_string( $_wp_current_template_id ) || ! function_exists( 'get_block_template' ) ) {
			return 0;
		}

		$template = get_block_template( $_wp_current_template_id, 'wp_template' );

		return $template && ! empty( $template->wp_id ) ? absint( $template->wp_id ) : 0;
	}

	/**
	 * Whether a post is a published template of the active theme.
	 *
	 * @param WP_Post $post The post to check.
	 * @return bool
	 */
	private static function is_active_theme_template( $post ) {
		if ( 'wp_template' !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}

		$themes = get_the_terms( $post, 'wp_theme' );

		return is_array( $themes ) && in_array( get_stylesheet(), wp_list_pluck( $themes, 'name' ), true );
	}

	/**
	 * Ensure the given rendered GUIDs are present in a post's cached GUID list.
	 *
	 * Called from block render callbacks, where the block has already been expanded by
	 * WordPress (synced patterns, templates, template parts, widget areas…). Rendered GUIDs
	 * the static scan cannot see are only added while the request serves this post's own page.
	 *
	 * @param int             $post_id The post ID the block is rendering on.
	 * @param string|string[] $guids   The GUID(s) being rendered.
	 */
	public static function ensure_post_guids_cached( $post_id, $guids ) {
		$post_id = absint( $post_id );
		$guids   = array_filter( (array) $guids, 'is_string' );
		if ( ! $post_id || ! $guids ) {
			return;
		}

		$cached  = self::build_and_cache_post_guids( $post_id );
		$missing = array_diff( $guids, $cached );
		if ( $missing && self::is_serving_page_of( $post_id ) ) {
			set_transient(
				self::GUID_CACHE_KEY_PREFIX . $post_id,
				array_values( array_merge( $cached, $missing ) ),
				self::GUID_CACHE_EXPIRATION
			);
		}
	}

	/**
	 * Whether the current request renders the page of this post, not a loop entry or another view showing it.
	 *
	 * @param int $post_id The post ID a block is rendering on.
	 * @return bool
	 */
	private static function is_serving_page_of( $post_id ) {
		// A submission handled before the page renders, such as a form's, can render content of other pages.
		if ( doing_action( 'template_redirect' ) && 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) {
			return false;
		}

		if ( is_singular() ) {
			return get_queried_object_id() === $post_id;
		}

		// Views without a post render their videos on the block template.
		return 'wp_template' === get_post_type( $post_id ) && self::get_current_template_post_id() === $post_id;
	}

	/**
	 * Collect VideoPress GUIDs from a chunk of post content: blocks (with synced pattern
	 * refs resolved recursively), VideoPress URLs, and legacy shortcodes.
	 *
	 * @param string $content      The post content to scan.
	 * @param array  $visited_refs Accumulator of wp_block ref ids already resolved, keyed by id.
	 * @return array Array of VideoPress GUIDs found.
	 */
	private static function collect_guids_from_content( $content, &$visited_refs ) {
		return array_merge( self::collect_guids_from_blocks( parse_blocks( $content ), $visited_refs ), self::collect_guids_from_markup( $content ) );
	}

	/**
	 * Collect VideoPress GUIDs from the URLs and legacy shortcodes in markup.
	 *
	 * @param string $content The markup to scan.
	 * @return array Array of VideoPress GUIDs found.
	 */
	private static function collect_guids_from_markup( $content ) {
		$guids = array();

		// Scan for VideoPress URLs (oEmbed, core/embed, core/video sources).
		if ( preg_match_all( '#https?://[^\s"\'<>)]+#i', $content, $matches ) ) {
			foreach ( $matches[0] as $url ) {
				$guid = Utils::extract_videopress_guid_from_url( $url );
				if ( $guid ) {
					$guids[] = $guid;
				}
			}
		}

		// Scan for [videopress] and [wpvideo] shortcodes.
		$pattern = get_shortcode_regex( array( 'videopress', 'wpvideo' ) );
		$count   = preg_match_all( '/' . $pattern . '/', $content, $matches, PREG_SET_ORDER );
		if ( false !== $count && $count > 0 ) {
			foreach ( $matches as $match ) {
				$atts = shortcode_parse_atts( $match[3] );
				// Only the positional argument identifies the video; named attributes must not satisfy the binding check.
				if ( is_array( $atts ) && isset( $atts[0] ) && is_string( $atts[0] ) ) {
					$guids[] = $atts[0];
				}
			}
		}

		return $guids;
	}

	/**
	 * Recursively collect VideoPress GUIDs from parsed blocks.
	 *
	 * Handles videopress/video blocks, videopress/playlist entries, and synced patterns:
	 * a core/block ref is resolved by loading the referenced wp_block post and scanning
	 * its content, mirroring render_block_core_block()'s constraints (published, unlocked
	 * wp_block posts only) with a visited guard against cycles.
	 *
	 * @param array $blocks       Array of parsed blocks.
	 * @param array $visited_refs Accumulator of wp_block ref ids already resolved, keyed by id.
	 * @return array Array of VideoPress GUIDs found.
	 */
	private static function collect_guids_from_blocks( $blocks, &$visited_refs ) {
		$guids = array();

		foreach ( $blocks as $block ) {
			$guids = array_merge( $guids, self::collect_guids_from_block_attrs( $block ) );

			// A synced pattern: resolve the wp_block ref, which parse_blocks() leaves unexpanded.
			if ( 'core/block' === ( $block['blockName'] ?? null ) ) {
				$pattern_content = self::resolve_synced_pattern_content( $block['attrs']['ref'] ?? null, $visited_refs );
				if ( '' !== $pattern_content ) {
					$guids = array_merge( $guids, self::collect_guids_from_content( $pattern_content, $visited_refs ) );
				}
			}

			// Recursively check inner blocks.
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$guids = array_merge( $guids, self::collect_guids_from_blocks( $block['innerBlocks'], $visited_refs ) );
			}
		}

		return $guids;
	}

	/**
	 * Collect the VideoPress GUIDs a block names in its own attributes: a video block's GUID, or a playlist's entries.
	 *
	 * @param array $block A parsed block.
	 * @return array Array of VideoPress GUIDs found.
	 */
	private static function collect_guids_from_block_attrs( $block ) {
		$block_name = $block['blockName'] ?? null;
		$attrs      = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		if ( 'videopress/video' === $block_name && isset( $attrs['guid'] ) && is_string( $attrs['guid'] ) ) {
			return array( $attrs['guid'] );
		}

		$guids = array();
		if ( 'videopress/playlist' === $block_name && isset( $attrs['videos'] ) && is_array( $attrs['videos'] ) ) {
			foreach ( $attrs['videos'] as $entry ) {
				if ( is_array( $entry ) && isset( $entry['guid'] ) && is_string( $entry['guid'] ) ) {
					$guids[] = $entry['guid'];
				}
			}
		}

		return $guids;
	}

	/**
	 * Load the content of the synced pattern a core/block ref points to, once per scan.
	 *
	 * Mirrors render_block_core_block()'s constraints: only published, unlocked wp_block posts.
	 * Only refs that resolve count toward MAX_PATTERN_REFS.
	 *
	 * @param mixed $ref          The block's `ref` attribute.
	 * @param array $visited_refs Accumulator of wp_block ref ids already looked up, keyed by id, true when readable.
	 * @return string The pattern content, or an empty string when the ref does not resolve or the budget is spent.
	 */
	private static function resolve_synced_pattern_content( $ref, &$visited_refs ) {
		$ref = is_scalar( $ref ) ? absint( $ref ) : 0;
		if ( ! $ref || isset( $visited_refs[ $ref ] ) || self::pattern_budget_spent( $visited_refs ) ) {
			return '';
		}

		$pattern  = get_post( $ref );
		$readable = $pattern instanceof WP_Post
			&& 'wp_block' === $pattern->post_type
			&& 'publish' === $pattern->post_status
			&& empty( $pattern->post_password );

		$visited_refs[ $ref ] = $readable;

		return $readable ? (string) $pattern->post_content : '';
	}

	/**
	 * Determine whether a scan may resolve no more synced patterns.
	 *
	 * @param array $visited_refs Accumulator of wp_block ref ids already looked up, keyed by id, true when readable.
	 * @return bool
	 */
	private static function pattern_budget_spent( $visited_refs ) {
		return count( array_filter( $visited_refs ) ) >= self::MAX_PATTERN_REFS || count( $visited_refs ) >= self::MAX_PATTERN_LOOKUPS;
	}

	/**
	 * Read the plan ids gating a video guid from the Paid Content blocks in the stored post and its synced patterns.
	 *
	 * Playback is authorized outside any render, so the post's blocks are re-parsed here.
	 *
	 * @param int    $embedded_post_id The post the video is embedded in.
	 * @param string $guid             The video guid.
	 *
	 * @return int[][]|null One plan id list per premium-content block gating the guid, each of which must admit
	 *                      the visitor (a list is empty when its block configures no plan), or null when none gates it.
	 */
	private function get_required_plan_id_sets_for_guid( $embedded_post_id, $guid ) {
		$embedded_post_id = (int) $embedded_post_id;
		if ( ! $embedded_post_id ) {
			return null;
		}

		$post = get_post( $embedded_post_id );
		if ( ! $post || ! preg_match( '#wp:(premium-content/container|block|core/block)\b#', (string) $post->post_content ) ) {
			return null;
		}

		$visited_refs = array();
		$budget_spent = false;
		$blocks       = self::expand_synced_patterns( parse_blocks( $post->post_content ), $visited_refs, $budget_spent );
		$embeds       = array();
		$pickers      = array();
		$this->collect_enclosing_plan_id_sets( $blocks, $guid, array(), $embeds, $pickers );

		// The page shows an embed outside every paywall to everyone.
		if ( in_array( array(), $embeds, true ) ) {
			return null;
		}

		// A pattern past the budget may gate the guid; an empty plan list admits no one.
		if ( $budget_spent ) {
			return array( array() );
		}

		// Any paywalled dynamic block may have picked a guid the content does not embed, so fail closed on all of them.
		$enclosing_sets = $embeds ? $embeds : $pickers;

		return $enclosing_sets ? array_merge( ...$enclosing_sets ) : null;
	}

	/**
	 * Attach each synced pattern's parsed blocks as the inner blocks of the core/block that references it.
	 *
	 * @param array $blocks       Parsed blocks.
	 * @param array $visited_refs Accumulator of wp_block ref ids already looked up, keyed by id, true when readable.
	 * @param bool  $budget_spent Set when a ref is left unread because the budget is spent.
	 * @return array The blocks, with synced patterns expanded.
	 */
	private static function expand_synced_patterns( $blocks, &$visited_refs, &$budget_spent ) {
		foreach ( $blocks as $i => $block ) {
			if ( 'core/block' === ( $block['blockName'] ?? null ) ) {
				$ref                         = $block['attrs']['ref'] ?? null;
				$pattern_content             = self::resolve_synced_pattern_content( $ref, $visited_refs );
				$blocks[ $i ]['innerBlocks'] = '' === $pattern_content ? array() : parse_blocks( $pattern_content );

				$ref = is_scalar( $ref ) ? absint( $ref ) : 0;
				if ( $ref && ! isset( $visited_refs[ $ref ] ) ) {
					$budget_spent = true;
				}
			}

			if ( ! empty( $blocks[ $i ]['innerBlocks'] ) && is_array( $blocks[ $i ]['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = self::expand_synced_patterns( $blocks[ $i ]['innerBlocks'], $visited_refs, $budget_spent );
			}
		}

		return $blocks;
	}

	/**
	 * Collect the plan ids of every paywall around each embed of the guid and around each block that picks its videos at render time.
	 *
	 * Everyone sees a paywall's logged-out view, so that view adds no plan.
	 *
	 * @param array   $blocks    Parsed blocks, with synced patterns expanded.
	 * @param string  $guid      The video guid.
	 * @param int[][] $enclosing Plan ids of the paywalls around $blocks, outermost first.
	 * @param array   $embeds    Accumulator: the enclosing plan id lists of each embed of the guid.
	 * @param array   $pickers   Accumulator: the enclosing plan id lists of each paywalled block that picks videos at render time.
	 */
	private function collect_enclosing_plan_id_sets( $blocks, $guid, $enclosing, &$embeds, &$pickers ) {
		foreach ( $blocks as $block ) {
			$block_name = $block['blockName'] ?? null;

			if ( self::block_embeds_guid( $block, $guid ) ) {
				$embeds[] = $enclosing;
			}

			if ( $enclosing && in_array( $block_name, self::DYNAMIC_VIDEO_BLOCKS, true ) ) {
				$pickers[] = $enclosing;
			}

			$inner_blocks = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();
			foreach ( $inner_blocks as $inner_block ) {
				$inner_enclosing = $enclosing;
				if ( 'premium-content/container' === $block_name && 'premium-content/logged-out-view' !== ( $inner_block['blockName'] ?? null ) ) {
					$inner_enclosing[] = $this->extract_plan_ids( $block['attrs'] ?? array() );
				}
				$this->collect_enclosing_plan_id_sets( array( $inner_block ), $guid, $inner_enclosing, $embeds, $pickers );
			}
		}
	}

	/**
	 * Determine whether a block itself, not its inner blocks, embeds the guid in any form the per-post GUID scan recognises.
	 *
	 * @param array  $block A parsed block.
	 * @param string $guid  The video guid to match.
	 *
	 * @return bool
	 */
	private static function block_embeds_guid( $block, $guid ) {
		$inner_content = isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array();
		$own_markup    = get_comment_delimited_block_content(
			$block['blockName'] ?? null,
			isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array(),
			implode( '', array_filter( $inner_content, 'is_string' ) )
		);

		return in_array( $guid, array_merge( self::collect_guids_from_block_attrs( $block ), self::collect_guids_from_markup( $own_markup ) ), true );
	}

	/**
	 * Normalise a premium-content/container block's plan attributes into a list of plan ids.
	 *
	 * Mirrors the precedence used when rendering the block: the current `selectedPlanIds` array
	 * wins, falling back to the legacy single `selectedPlanId`.
	 *
	 * @param array $attrs The block attributes.
	 *
	 * @return int[] Plan ids, with zero/empty values removed.
	 */
	private function extract_plan_ids( $attrs ) {
		if ( isset( $attrs['selectedPlanIds'] ) && is_array( $attrs['selectedPlanIds'] ) ) {
			return array_values( array_filter( array_map( 'intval', $attrs['selectedPlanIds'] ) ) );
		}

		if ( isset( $attrs['selectedPlanId'] ) ) {
			$plan_id = (int) $attrs['selectedPlanId'];
			return $plan_id ? array( $plan_id ) : array();
		}

		return array();
	}

	/**
	 * Check if a post contains a VideoPress GUID, using the cached GUID list for fast lookup.
	 *
	 * Used to prevent the embedded post id — which arrives from request input — from being
	 * treated as an authorization context when it has no relationship to the requested video.
	 * No attachment, the video's own included, is treated as embedding it: attachment ids
	 * are enumerable via the media REST route and would otherwise provide a second path around
	 * this check whenever the attachment has no parent and falls back to the `read` capability.
	 *
	 * @param int    $embedded_post_id The post id to check.
	 * @param string $guid             The video guid to find.
	 *
	 * @return bool
	 */
	private function post_embeds_videopress_guid_cached( $embedded_post_id, $guid ) {
		if ( empty( $embedded_post_id ) || empty( $guid ) || 'attachment' === get_post_type( $embedded_post_id ) ) {
			return false;
		}

		// Try fast lookup from cache.
		$transient_key = self::GUID_CACHE_KEY_PREFIX . $embedded_post_id;
		$cached_guids  = get_transient( $transient_key );

		if ( false !== $cached_guids ) {
			return in_array( $guid, (array) $cached_guids, true );
		}

		// Cache miss: build and cache the GUID list, then check.
		$guids = self::build_and_cache_post_guids( $embedded_post_id );
		return in_array( $guid, $guids, true );
	}

	/**
	 * Determines if the current user can view the provided video. Only ever gets fired if site-wide private videos are enabled.
	 *
	 * Filterable for 3rd party plugins.
	 *
	 * @param string $guid             The video id being checked.
	 * @param int    $embedded_post_id The post id the video is embedded in or 0.
	 * @param int    $selected_plan_id The plan id the earn block this video is embedded in has.
	 */
	public function is_current_user_authed_for_video( $guid, $embedded_post_id, $selected_plan_id = 0 ) {
		// WordPress.com sites share one videos table, so only decide for videos this site owns.
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$owner_info = video_get_info_by_guid( $guid );
			if ( empty( $owner_info ) || (int) $owner_info->blog_id !== get_current_blog_id() ) {
				return false;
			}
		}

		if ( current_user_can( 'upload_files' ) ) {
			return $this->filter_is_current_user_authed_for_video( true, $guid, $embedded_post_id );
		}

		$attachment = false;
		if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
			$video_info = video_get_info_by_guid( $guid );
			if ( ! empty( $video_info ) ) {
				$attachment = get_blog_post( $video_info->blog_id, $video_info->post_id );
			}
		} else {
			$attachment = videopress_get_post_by_guid( $guid );
		}

		if ( ! $attachment ) {
			return false;
		}

		$video_info = video_get_info_by_blogpostid( get_current_blog_id(), $attachment->ID );
		if ( $guid !== $video_info->guid ) {
			return false;
		}

		/*
		 * Default missing privacy_setting to SITE_DEFAULT to avoid an
		 * undefined-property warning and make the site-level fallback explicit.
		 */
		$privacy_setting = $video_info->privacy_setting ?? VIDEOPRESS_PRIVACY::SITE_DEFAULT;

		$embedded_post_id = (int) $embedded_post_id;
		if (
			$embedded_post_id
			&& VIDEOPRESS_PRIVACY::IS_PUBLIC !== $privacy_setting
			&& ! $this->post_embeds_videopress_guid_cached( $embedded_post_id, $guid )
		) {
			$embedded_post_id = 0;
		}

		$is_user_authed = false;

		// Determine if video is public, private or use site default.
		switch ( $privacy_setting ) {
			case VIDEOPRESS_PRIVACY::IS_PUBLIC:
				$is_user_authed = true;
				break;
			case VIDEOPRESS_PRIVACY::IS_PRIVATE:
				$restriction_details = $this->build_restriction_details( $guid, $embedded_post_id, $selected_plan_id );
				$is_user_authed      = $restriction_details['can_access'];
				break;
			case VIDEOPRESS_PRIVACY::SITE_DEFAULT:
			default:
				$is_videopress_private_for_site = Data::get_videopress_videos_private_for_site();
				$is_user_authed                 = true;
				if ( $is_videopress_private_for_site ) {
					$restriction_details = $this->build_restriction_details( $guid, $embedded_post_id, $selected_plan_id );
					$is_user_authed      = $restriction_details['can_access'];
				}
		}

		/**
		 * Overrides video view authorization for current user.
		 *
		 * Example of making all videos public:
		 *
		 * function jp_example_override_video_auth( $is_user_authed, $guid ) {
		 *  return true
		 * };
		 * add_filter( 'videopress_is_current_user_authed_for_video', 'jp_example_override_video_auth', 10, 2 );
		 *
		 * @param bool     $is_user_authed   The current user authorization state.
		 * @param string   $guid             The video's unique identifier.
		 * @param int|null $embedded_post_id The post the video is embedded..
		 *
		 * @return bool
		 */
		return $this->filter_is_current_user_authed_for_video( $is_user_authed, $guid, $embedded_post_id );
	}

		/**
		 * Overrides video view authorization for current user.
		 *
		 * @param bool     $is_user_authed   The current user authorization state.
		 * @param string   $guid             The video's unique identifier.
		 * @param int|null $embedded_post_id The post the video is embedded..
		 *
		 * @return bool
		 */
	private function filter_is_current_user_authed_for_video( $is_user_authed, $guid, $embedded_post_id ) {
		/**
		 * Overrides video view authorization for current user.
		 *
		 * Example of making all videos public:
		 *
		 * function jp_example_override_video_auth( $is_user_authed, $guid ) {
		 *  return true
		 * };
		 * add_filter( 'videopress_is_current_user_authed_for_video', 'jp_example_override_video_auth', 10, 2 );
		 *
		 * @param bool     $is_user_authed   The current user authorization state.
		 * @param string   $guid             The video's unique identifier.
		 * @param int|null $embedded_post_id The post the video is embedded..
		 *
		 * @return bool
		 */
		return (bool) apply_filters( 'videopress_is_current_user_authed_for_video', $is_user_authed, $guid, $embedded_post_id );
	}

	/**
	 * Returns the proper blog id depending on Jetpack or WP.com
	 *
	 * @return int the blog id
	 */
	public function get_videopress_blog_id() {
		return \Jetpack_Options::get_option( 'id' );
	}
}
