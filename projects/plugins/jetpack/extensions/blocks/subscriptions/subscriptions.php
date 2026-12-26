<?php
/**
 * Subscriptions Block.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Extensions\Subscriptions;

use Automattic\Jetpack\Blocks;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Jetpack_Token_Subscription_Service;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;
use Automattic\Jetpack\Status\Request;
use Automattic\Jetpack\Sync\Settings as Sync_Settings;
use Jetpack_Gutenberg;
use Jetpack_Memberships;
use Jetpack_Subscriptions_Widget;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

require_once __DIR__ . '/class-jetpack-subscription-site.php';
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/paywall-access.php';
require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions/class-jetpack-subscriber-data.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';

/**
 * These block defaults should match ./constants.js
 */
const DEFAULT_BORDER_RADIUS_VALUE = 0;
const DEFAULT_BORDER_WEIGHT_VALUE = 1;
const DEFAULT_FONTSIZE_VALUE      = '16px';
const DEFAULT_PADDING_VALUE       = 15;
const DEFAULT_SPACING_VALUE       = 10;
const DEFAULT_BUTTON_WIDTH        = 'auto';
const PAYWALL_BYPASS_QUERY_ARG    = 'jetpack_paywall_bypass';

/**
 * Registers the block for use in Gutenberg
 * This is done via an action so that we can disable
 * registration if we need to.
 */
function register_block() {
	/*
	 * Disable the feature on P2 blogs
	 */
	if ( function_exists( '\WPForTeams\is_wpforteams_site' ) &&
		\WPForTeams\is_wpforteams_site( get_current_blog_id() ) ) {
		return;
	}

	/*
	 * Do not proceed if the newsletter feature (Subscriptions module) is not enabled
	 */
	if ( ! ( new Modules() )->is_active( 'subscriptions' ) ) {
		Jetpack_Gutenberg::set_extension_unavailable( 'subscriptions', 'missing_module', array( 'module' => 'subscriptions' ) );
		return;
	}

	require_once JETPACK__PLUGIN_DIR . '/modules/memberships/class-jetpack-memberships.php';

	if ( \Jetpack_Memberships::should_enable_monetize_blocks_in_editor() ) {
		Blocks::jetpack_register_block(
			__DIR__,
			array(
				'render_callback'       => __NAMESPACE__ . '\render_block',
				'render_email_callback' => __NAMESPACE__ . '\render_email',
				'supports'              => array(
					'spacing' => array(
						'margin'  => true,
						'padding' => true,
					),
					'align'   => array( 'wide', 'full' ),
				),
			)
		);
	}

	register_post_meta(
		'post',
		META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS,
		array(
			'show_in_rest'      => true,
			'single'            => true,
			'type'              => 'string',
			/* translators: Keep the quoted values, block names and meta keys in English. */
			'description'       => __( 'Who can read the post on the site: "everybody" (the default, also when empty), "subscribers" (free and paid) or "paid_subscribers" (paid only). Anyone without access sees a subscribe prompt instead. "everybody" and "subscribers" posts are emailed to all subscribers, "paid_subscribers" posts only to paid ones; with newsletter categories on, only to those subscribed to one of its categories or to all content. To show a free preview, add a Paywall block (jetpack/paywall) where it should end: everything above it stays public, the post is emailed to all subscribers and cut off at the paywall for anyone without access, and an "everybody" post becomes subscribers-only below the block. "paid_subscribers" works only on sites that already have a paid newsletter tier. Without one, the owner first connects Stripe and adds a tier under Monetize > Payment Settings in the WordPress.com dashboard (Jetpack Cloud on self-hosted sites). If unsure a tier exists, check with the site owner first.', 'jetpack' ),
			// The REST schema already rejects non-strings, but non-REST writers
			// (importers, XML-RPC, WP-CLI, direct update_post_meta, sync) only pass
			// through sanitize_meta(). Coerce anything that isn't a string to ''
			// ("everybody") so a corrupt value can't be persisted and later fatal the
			// strict string-typed access checks.
			'sanitize_callback' => function ( $value ) {
				return is_string( $value ) ? $value : '';
			},
			'auth_callback'     => function () {
				return wp_get_current_user()->has_cap( 'edit_posts' );
			},
		)
	);

	// The meta is a "don't send" flag, so invert the blog option (which defaults to true = "send").
	$dont_email_default = ! get_option( 'wpcom_newsletter_send_default', true );

	register_post_meta(
		'post',
		META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS,
		array(
			'default'       => $dont_email_default,
			'show_in_rest'  => true,
			'single'        => true,
			'type'          => 'boolean',
			/* translators: Keep the quoted values, block names and meta keys in English. */
			'description'   => __( 'Set to true to publish without emailing the post to subscribers. The email is sent once, when the post goes live, so this has to be set in the request that publishes it, or any time before the date of a scheduled post. Once the post is published, changing it neither sends nor recalls the email. The default comes from the site\'s newsletter settings and can be either value, so send it explicitly when the email matters.', 'jetpack' ),
			'auth_callback' => function () {
				return wp_get_current_user()->has_cap( 'edit_posts' );
			},
		)
	);

	register_post_meta(
		'post',
		META_NAME_FOR_POST_TIER_ID_SETTINGS,
		array(
			'show_in_rest'  => true,
			'single'        => true,
			'type'          => 'integer',
			/* translators: Keep the quoted values, block names and meta keys in English. */
			'description'   => __( 'Only applies when _jetpack_newsletter_access is "paid_subscribers": the ID of the monthly paid newsletter tier a reader needs. Subscribers on that tier, its yearly plan or a plan priced the same or higher in the same currency can read the post and get the email. Unset or 0 lets every paid subscriber in, which is the right value unless the site owner names a specific tier. An ID that matches no tier is ignored.', 'jetpack' ),
			'auth_callback' => function () {
				return wp_get_current_user()->has_cap( 'edit_posts' );
			},
		)
	);

	register_manual_access_meta();
	add_action( 'rest_api_init', __NAMESPACE__ . '\register_paywall_access' );
	add_action( 'restapi_theme_init', __NAMESPACE__ . '\register_paywall_access', 20 );

	register_post_meta(
		'post',
		META_NAME_CONTAINS_PAYWALLED_CONTENT,
		array(
			'show_in_rest'  => true,
			'single'        => true,
			'type'          => 'boolean',
			/* translators: Keep the quoted values, block names and meta keys in English. */
			'description'   => __( 'Computed on every save: true when the post has a Paywall block or its _jetpack_newsletter_access is "subscribers" or "paid_subscribers". Any value sent here is overwritten; change _jetpack_newsletter_access or the content instead.', 'jetpack' ),
			'auth_callback' => function () {
				return wp_get_current_user()->has_cap( 'edit_posts' );
			},
		)
	);

	// This ensures Jetpack will sync this post meta to WPCOM.
	add_filter(
		'jetpack_sync_post_meta_whitelist',
		function ( $allowed_meta ) {
			return array_merge(
				$allowed_meta,
				array(
					META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS,
					META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS,
					META_NAME_CONTAINS_PAYWALLED_CONTENT,
					META_NAME_FOR_POST_TIER_ID_SETTINGS,
					META_NAME_CONTAINS_PAID_CONTENT,
				)
			);
		}
	);

	// Runs last, so no other filter can print the footnotes again.
	add_filter( 'render_block_core/footnotes', __NAMESPACE__ . '\hide_gated_footnotes', PHP_INT_MAX, 3 );

	// Hide the content – Priority 8 makes it run before do_blocks gets called for the content,
	// while it still holds the block markup add_paywall() splits on, synced pattern references included.
	add_filter( 'the_content', __NAMESPACE__ . '\add_paywall', 8 );
	add_action( 'rest_api_init', __NAMESPACE__ . '\register_rest_footnotes_gate', PHP_INT_MAX );

	// Close comments on the front-end
	add_filter( 'comments_open', __NAMESPACE__ . '\maybe_close_comments', 10, 2 );
	add_filter( 'pings_open', __NAMESPACE__ . '\maybe_close_comments', 10, 2 );

	// Hide existing comments
	add_filter( 'get_comment', __NAMESPACE__ . '\maybe_gate_existing_comments' );
	add_action(
		'xmlrpc_call',
		static function ( $method ) {
			if ( 'wp.getComments' === $method ) {
				add_action( 'metadata_lazyloader_queued_objects', __NAMESPACE__ . '\prime_xmlrpc_comment_posts', 10, 2 );
			} else {
				remove_action( 'metadata_lazyloader_queued_objects', __NAMESPACE__ . '\prime_xmlrpc_comment_posts' );
			}
		}
	);
	add_filter( 'comment_feed_join', __NAMESPACE__ . '\remember_comment_feed_join', PHP_INT_MAX, 2 );
	add_filter( 'comment_feed_where', __NAMESPACE__ . '\exclude_gated_comments_from_feed', 10, 2 );

	// Add a 'Newsletter' column to the Edit posts page
	// We only display the "Newsletter" column if we have configured the paid newsletter plan
	if ( defined( 'WP_ADMIN' ) && WP_ADMIN && Jetpack_Memberships::has_configured_plans_jetpack_recurring_payments( 'newsletter' ) ) {
		add_action( 'manage_post_posts_columns', __NAMESPACE__ . '\register_newsletter_access_column' );
		add_action( 'manage_post_posts_custom_column', __NAMESPACE__ . '\render_newsletter_access_rows', 10, 2 );
		add_action( 'admin_head', __NAMESPACE__ . '\newsletter_access_column_styles' );
	}

	add_action( 'init', __NAMESPACE__ . '\maybe_prevent_super_cache_caching' );
	add_action( 'template_redirect', __NAMESPACE__ . '\maybe_prevent_caching_author_paywall_view' );

	add_action( 'wp_head', __NAMESPACE__ . '\print_silent_subscriber_check_cleanup', 1 );

	add_action( 'wp_after_insert_post', __NAMESPACE__ . '\add_paywalled_content_post_meta', 99, 2 );

	add_filter( 'rest_pre_insert_post', __NAMESPACE__ . '\reject_unknown_access_level', 10, 2 );

	// On WordPress.com, public-api and async jobs run `init` on their own blog, so the default registered
	// above isn't the site's. Priority 11 runs after core's filter_default_metadata().
	if ( ( new Host() )->is_wpcom_simple() ) {
		add_filter( 'default_post_metadata', __NAMESPACE__ . '\get_dont_email_post_to_subs_default', 11, 4 );
	}

	add_filter(
		'jetpack_options_whitelist',
		function ( $options ) {
			$options[] = 'jetpack_subscriptions_subscribe_post_end_enabled';
			$options[] = 'jetpack_subscriptions_subscribe_navigation_enabled';

			return $options;
		}
	);

	// The WordPress.com Simple JSON API loads the theme late and replays `init` as `restapi_theme_init`.
	if ( ( new Host() )->is_wpcom_simple() && ! Request::is_frontend() ) {
		add_action(
			'restapi_theme_init',
			function () {
				Jetpack_Subscription_Site::init()->handle_subscribe_block_placements();
			}
		);
	} else {
		Jetpack_Subscription_Site::init()->handle_subscribe_block_placements();
	}
}
add_action( 'init', __NAMESPACE__ . '\register_block', 9 );

// The core Latest Posts block prints full post content without `the_content`, so gate it separately.
// WordPress 7.0 prints each queried post's raw `post_content`; 7.1 re-reads it from the cache and runs `do_blocks()` on it.
add_filter( 'render_block_data', __NAMESPACE__ . '\start_full_post_list', PHP_INT_MAX );
add_filter( 'render_block_core/latest-posts', __NAMESPACE__ . '\end_full_post_list', PHP_INT_MIN );
add_filter( 'pre_render_block', __NAMESPACE__ . '\render_full_post_list_block', PHP_INT_MAX, 3 );
add_filter( 'pre_do_shortcode_tag', __NAMESPACE__ . '\skip_full_post_list_shortcode', PHP_INT_MAX );

// Outside register_block(), as Paid Content doesn't need the Subscriptions module.
add_action( 'wp_after_insert_post', __NAMESPACE__ . '\update_gated_content_post_meta_of_pattern_users', 99, 4 );

/**
 * Defaults the "don't email" flag of a post from the newsletter settings of the site the post is read on.
 *
 * @param mixed  $value     Default value so far.
 * @param int    $object_id Post ID.
 * @param string $meta_key  Meta key being read.
 * @param bool   $single    Whether a single value was requested.
 * @return mixed
 */
function get_dont_email_post_to_subs_default( $value, $object_id, $meta_key, $single ) {
	if ( META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS !== $meta_key || 'post' !== get_post_type( $object_id ) ) {
		return $value;
	}

	$dont_email = ! get_option( 'wpcom_newsletter_send_default', true );

	return $single ? $dont_email : array( $dont_email );
}

/**
 * Returns true when in a WP.com environment.
 *
 * @return boolean
 */
function is_wpcom() {
	return defined( 'IS_WPCOM' ) && IS_WPCOM;
}

/**
 * Rejects a REST request that sets an unknown access level, before the post is saved.
 *
 * The access check treats an unknown value as "everybody", so a typo like "paid"
 * would publish a paid post to everyone. This runs here rather than as a schema
 * enum because core checks meta against the schema only after the post is saved.
 *
 * @param \stdClass|\WP_Error $prepared_post Post about to be saved.
 * @param \WP_REST_Request    $request       Request being handled.
 * @return \stdClass|\WP_Error
 */
function reject_unknown_access_level( $prepared_post, $request ) {
	// A missing value is left alone, and null deletes the meta, which core handles.
	if (
		is_wp_error( $prepared_post )
		|| ! $request instanceof \WP_REST_Request
		|| ! isset( $request['meta'][ META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS ] )
	) {
		return $prepared_post;
	}

	// Autosaves never store this meta, and the autosaves controller doesn't check
	// for an error here, so rejecting would drop the author's autosaved edits.
	if ( str_ends_with( strtolower( $request->get_route() ), '/autosaves' ) ) {
		return $prepared_post;
	}

	// PAID_SUBSCRIBERS_ALL_TIERS is left out: no editor or API client sets it, and
	// WordPress.com would email such a post to every subscriber.
	$allowed      = array(
		Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY,
		Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS,
		Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
	);
	$access_level = $request['meta'][ META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS ];
	// REST returns '' for a post with no value set and the editor sends it back on
	// save; the access check reads '' as "everybody".
	if ( '' === $access_level || in_array( $access_level, $allowed, true ) ) {
		return $prepared_post;
	}

	// The editor sends every meta value back on save, so a post that already holds an
	// unknown value must still save as long as the request doesn't change it.
	if ( ! empty( $prepared_post->ID ) && get_post_meta( $prepared_post->ID, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true ) === $access_level ) {
		return $prepared_post;
	}

	return new \WP_Error(
		'rest_invalid_param',
		sprintf(
			/* translators: 1: meta key, 2: comma-separated list of allowed values. Both are displayed in English. */
			__( '%1$s must be one of %2$s.', 'jetpack' ),
			META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS,
			'"' . implode( '", "', $allowed ) . '"'
		),
		array( 'status' => 400 )
	);
}

/**
 * Adds a 'Newsletter' column after the 'Title' column in the post list
 *
 * @param array $columns An array of column names.
 * @return array An array of column names.
 */
function register_newsletter_access_column( $columns ) {
	$position   = array_search( 'title', array_keys( $columns ), true );
	$new_column = array( NEWSLETTER_COLUMN_ID => __( 'Newsletter', 'jetpack' ) );
	return array_merge(
		array_slice( $columns, 0, $position + 1, true ),
		$new_column,
		array_slice( $columns, $position, null, true )
	);
}

/**
 * Add a meta to prevent publication on firehose, ES AI or Reader
 *
 * @param int      $post_id Post id being saved.
 * @param \WP_Post $post Post being saved.
 * @return void
 */
function add_paywalled_content_post_meta( int $post_id, \WP_Post $post ) {
	if ( ! is_post_type_viewable( $post->post_type ) ) {
		return;
	}

	$access_level = get_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true );

	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

	// A Paywall block gates the post whatever the stored access level; see Jetpack_Memberships::get_post_access_level().
	$is_paywalled = Jetpack_Memberships::post_has_block( \Automattic\Jetpack\Extensions\Paywall\BLOCK_NAME, $post );
	switch ( $access_level ) {
		case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS_ALL_TIERS:
		case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS:
		case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS:
			$is_paywalled = true;
	}
	if ( $is_paywalled ) {
		update_post_meta( $post_id, META_NAME_CONTAINS_PAYWALLED_CONTENT, $is_paywalled );
	}
	if ( ! $is_paywalled ) {
		delete_post_meta( $post_id, META_NAME_CONTAINS_PAYWALLED_CONTENT );
	}
}

/**
 * Recompute the gated content meta of the posts that use a synced pattern, directly or through other patterns, when a save adds or removes a gate.
 *
 * Each meta is only recomputed where saving a post computes it.
 *
 * @since 16.5.1
 *
 * @param mixed $post_id     Post id being saved.
 * @param mixed $post        Post being saved, which other code firing the hook may not pass as a post.
 * @param mixed $update      Whether an existing post is being updated.
 * @param mixed $post_before Post before the save, or null for a new post.
 * @return void
 */
function update_gated_content_post_meta_of_pattern_users( $post_id, $post, $update = false, $post_before = null ) {
	global $wpdb;

	if ( ! $post instanceof \WP_Post || 'wp_block' !== $post->post_type ) {
		return;
	}

	$callbacks = array_filter(
		array(
			__NAMESPACE__ . '\add_paywalled_content_post_meta',
			'Automattic\Jetpack\Extensions\Premium_Content\add_paid_content_post_meta',
		),
		static function ( $callback ) {
			return false !== has_action( 'wp_after_insert_post', $callback );
		}
	);
	if ( ! $callbacks ) {
		return;
	}

	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

	// Each gate sets its own meta, so swapping one for the other is a change.
	$gates = static function ( $content ) {
		return array(
			Jetpack_Memberships::content_has_block( \Automattic\Jetpack\Extensions\Paywall\BLOCK_NAME, $content ),
			Jetpack_Memberships::content_has_block( 'premium-content/container', $content ),
		);
	};
	if ( $post_before instanceof \WP_Post && $gates( $post_before->post_content ) === $gates( $post->post_content ) ) {
		return;
	}

	$patterns = array( $post->ID );
	$visited  = array();
	while ( $patterns ) {
		$pattern_id = array_shift( $patterns );
		if ( isset( $visited[ $pattern_id ] ) ) {
			continue;
		}
		$visited[ $pattern_id ] = true;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Core keeps no index of the posts that use a pattern.
		$users = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_type FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_status NOT IN ( 'auto-draft', 'inherit', 'trash' )",
				'%' . $wpdb->esc_like( '"ref":' . $pattern_id ) . '%'
			)
		);
		foreach ( $users as $user ) {
			$user_post = get_post( (int) $user->ID );
			// The LIKE also matches longer IDs that start with this one.
			if ( ! $user_post || ! preg_match( '/"ref":' . $pattern_id . '(?!\d)/', $user_post->post_content ) ) {
				continue;
			}
			if ( 'wp_block' === $user->post_type ) {
				$patterns[] = (int) $user->ID;
				continue;
			}
			foreach ( $callbacks as $callback ) {
				call_user_func( $callback, (int) $user->ID, $user_post );
			}
		}
	}
}

/**
 * Displays the newsletter access level.
 *
 * @param string $column_id The ID of the column to display.
 * @param int    $post_id The current post ID.
 */
function render_newsletter_access_rows( $column_id, $post_id ) {
	if ( NEWSLETTER_COLUMN_ID !== $column_id ) {
		return;
	}

	$access_level = Jetpack_Memberships::get_post_access_level( $post_id );

	switch ( $access_level ) {
		case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS_ALL_TIERS:
			echo esc_html__( 'Paid Subscribers (all plans)', 'jetpack' );
			break;
		case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS:
			echo esc_html__( 'Paid Subscribers', 'jetpack' );
			break;
		case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS:
			echo esc_html__( 'Subscribers', 'jetpack' );
			break;
		case Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY:
			echo esc_html__( 'Everybody', 'jetpack' );
			break;
		default:
			echo '';
	}
}

/**
 * Adds the Newsletter column styles
 */
function newsletter_access_column_styles() {
	echo '<style id="jetpack-newsletter-newsletter-access-column"> table.fixed .column-newsletter_access { width: 10%; } </style>';
}

/**
 * Determine the amount of folks currently subscribed to the blog, splitted out in total_subscribers, email_subscribers, social_followers & paid_subscribers.
 *
 * @return array containing ['value' => ['total_subscribers' => 0, 'email_subscribers' => 0, 'paid_subscribers' => 0, 'social_followers' => 0]]
 */
function fetch_subscriber_counts() {
	return \Jetpack_Subscriber_Data::get_counts();
}

/**
 * Returns subscriber count based on include_social_followers attribute
 *
 * @param bool $include_social_followers Whether to include social followers in the count.
 * @return int
 */
function get_subscriber_count( $include_social_followers ) {
	$counts = fetch_subscriber_counts();

	if ( $include_social_followers ) {
		$subscriber_count = $counts['value']['total_subscribers'] + $counts['value']['social_followers'];
	} else {
		$subscriber_count = $counts['value']['total_subscribers'];
	}
	return $subscriber_count;
}

/**
 * Returns true if the block attributes contain a value for the given key.
 *
 * @param array  $attributes Array containing the block attributes.
 * @param string $key        Block attribute key.
 *
 * @return boolean
 */
function has_attribute( $attributes, $key ) {
	return isset( $attributes[ $key ] ) && $attributes[ $key ] !== 'undefined';
}

/**
 * Returns the value for the given attribute key, with the option of providing a default fallback value.
 *
 * @param array  $attributes Array containing the block attributes.
 * @param string $key        Block attribute key.
 * @param mixed  $default    Optional fallback value in case the key doesn't exist.
 *
 * @return mixed
 */
function get_attribute( $attributes, $key, $default = null ) {
	return has_attribute( $attributes, $key ) ? $attributes[ $key ] : $default;
}

/**
 * Mimics getColorClassName, getFontSizeClass and getGradientClass from @wordpress/block-editor js package.
 *
 * @param string $setting Setting name.
 * @param string $value   Setting value.
 *
 * @return string
 */
function get_setting_class_name( $setting, $value ) {
	if ( ! $setting || ! $value ) {
		return '';
	}

	return sprintf( 'has-%s-%s', $value, $setting );
}

/**
 * Uses block attributes to generate an array containing the classes for various block elements.
 * Based on Jetpack_Subscriptions_Widget::do_subscription_form() which the block was originally using.
 *
 * @param array $attributes Array containing the block attributes.
 *
 * @return array
 */
function get_element_class_names_from_attributes( $attributes ) {
	$text_color_class = get_setting_class_name( 'color', get_attribute( $attributes, 'textColor' ) );
	$font_size_class  = get_setting_class_name( 'font-size', get_attribute( $attributes, 'fontSize' ) );
	$border_class     = get_setting_class_name( 'border-color', get_attribute( $attributes, 'borderColor' ) );

	$button_background_class = get_setting_class_name( 'background-color', get_attribute( $attributes, 'buttonBackgroundColor' ) );
	$button_gradient_class   = get_setting_class_name( 'gradient-background', get_attribute( $attributes, 'buttonGradient' ) );

	$email_field_background_class = get_setting_class_name( 'background-color', get_attribute( $attributes, 'emailFieldBackgroundColor' ) );
	$email_field_gradient_class   = get_setting_class_name( 'gradient-background', get_attribute( $attributes, 'emailFieldGradient' ) );

	$submit_button_classes = array_filter(
		array(
			'wp-block-button__link'  => true,
			'no-border-radius'       => 0 === get_attribute( $attributes, 'borderRadius', 0 ),
			$font_size_class         => true,
			$border_class            => true,
			'has-text-color'         => ! empty( $text_color_class ),
			$text_color_class        => true,
			'has-background'         => ! empty( $button_background_class ) || ! empty( $button_gradient_class ),
			$button_background_class => ! empty( $button_background_class ),
			$button_gradient_class   => ! empty( $button_gradient_class ),
		)
	);

	$email_field_classes = array_filter(
		array(
			'no-border-radius'            => 0 === get_attribute( $attributes, 'borderRadius', 0 ),
			$font_size_class              => true,
			$border_class                 => true,
			$email_field_background_class => true,
			$email_field_gradient_class   => true,
		)
	);

	$block_wrapper_classes = array_filter(
		array(
			'wp-block-jetpack-subscriptions__supports-newline' => true,
			'wp-block-jetpack-subscriptions__use-newline' => (bool) get_attribute( $attributes, 'buttonOnNewLine' ),
			'wp-block-jetpack-subscriptions__show-subs'   => (bool) get_attribute( $attributes, 'showSubscribersTotal' ),
			'wp-block-jetpack-subscriptions__post-end'    => 'subscribe-block-post-end' === get_attribute( $attributes, 'appSource' ),
		)
	);

	return array(
		'block_wrapper' => implode( ' ', array_keys( $block_wrapper_classes ) ),
		'email_field'   => implode( ' ', array_keys( $email_field_classes ) ),
		'submit_button' => implode( ' ', array_keys( $submit_button_classes ) ),
	);
}

/**
 * Checks if block style is "button only"
 *
 * @param string $class_name Block attribute className; multiple names are spearated by space.
 *
 * @return bool
 */
function is_button_only_style( $class_name ) {
	if ( empty( $class_name ) ) {
		return false;
	}

	$class_names = explode( ' ', $class_name );
	return in_array( 'is-style-button', $class_names, true );
}

/**
 * Uses block attributes to generate an array containing the styles for various block elements.
 * Based on Jetpack_Subscriptions_Widget::do_subscription_form() which the block was originally using.
 *
 * @param array $attributes Array containing the block attributes.
 *
 * @return array
 */
function get_element_styles_from_attributes( $attributes ) {
	$is_button_only_style = is_button_only_style( get_attribute( $attributes, 'className', '' ) );

	$button_background_style = ! has_attribute( $attributes, 'buttonBackgroundColor' ) && has_attribute( $attributes, 'customButtonGradient' )
		? get_attribute( $attributes, 'customButtonGradient' )
		: get_attribute( $attributes, 'customButtonBackgroundColor' );

	$email_field_styles           = '';
	$submit_button_wrapper_styles = '';
	$submit_button_styles         = '';

	if ( ! empty( $button_background_style ) ) {
		$submit_button_styles .= sprintf( 'background: %s;', $button_background_style );
	}

	if ( has_attribute( $attributes, 'customTextColor' ) ) {
		$submit_button_styles .= sprintf( 'color: %s;', get_attribute( $attributes, 'customTextColor' ) );
	}

	if ( has_attribute( $attributes, 'buttonWidth' ) ) {
		$submit_button_wrapper_styles .= sprintf( 'width: %s;', get_attribute( $attributes, 'buttonWidth', DEFAULT_BUTTON_WIDTH ) );
		$submit_button_wrapper_styles .= 'max-width: 100%;';

		// Account for custom margins on inline forms.
		$submit_button_styles .= true === get_attribute( $attributes, 'buttonOnNewLine' )
			? 'width: 100%;'
			: sprintf( 'width: calc(100%% - %dpx);', get_attribute( $attributes, 'spacing', DEFAULT_SPACING_VALUE ) );
	}

	$font_size = get_attribute( $attributes, 'customFontSize', DEFAULT_FONTSIZE_VALUE );
	$style     = sprintf( 'font-size: %s%s;', $font_size, is_numeric( $font_size ) ? 'px' : '' );

	$submit_button_styles .= $style;
	$email_field_styles   .= $style;

	$padding = get_attribute( $attributes, 'padding', DEFAULT_PADDING_VALUE );
	$style   = sprintf( 'padding: %1$dpx %2$dpx %1$dpx %2$dpx;', $padding, round( $padding * 1.5 ) );

	$submit_button_styles .= $style;
	$email_field_styles   .= $style;

	if ( ! $is_button_only_style ) {
		$button_spacing = get_attribute( $attributes, 'spacing', DEFAULT_SPACING_VALUE );
		if ( true === get_attribute( $attributes, 'buttonOnNewLine' ) ) {
			$submit_button_styles .= sprintf( 'margin-top: %dpx;', $button_spacing );
		} else {
			$submit_button_styles .= 'margin: 0; '; // Reset Safari's 2px default margin for buttons affecting input and button union
			$submit_button_styles .= sprintf( 'margin-left: %dpx;', $button_spacing );
		}
	}

	if ( has_attribute( $attributes, 'borderColor' ) ) {
		$style                 = sprintf( 'border-color: %s;', get_attribute( $attributes, 'borderColor', '' ) );
		$submit_button_styles .= $style;
		$email_field_styles   .= $style;
	}

	$style                 = sprintf( 'border-radius: %dpx;', get_attribute( $attributes, 'borderRadius', DEFAULT_BORDER_RADIUS_VALUE ) );
	$submit_button_styles .= $style;
	$email_field_styles   .= $style;

	$style                 = sprintf( 'border-width: %dpx;', get_attribute( $attributes, 'borderWeight', DEFAULT_BORDER_WEIGHT_VALUE ) );
	$submit_button_styles .= $style;
	$email_field_styles   .= $style;

	if ( has_attribute( $attributes, 'customBorderColor' ) ) {
		$style = sprintf( 'border-color: %s; border-style: solid;', get_attribute( $attributes, 'customBorderColor' ) );

		$submit_button_styles .= $style;
		$email_field_styles   .= $style;
	}

	if ( ! Request::is_frontend() ) {
		$background_color_style = get_attribute_color( 'buttonBackgroundColor', $attributes, '#113AF5' /* default lettre theme color */ );
		$text_color_style       = get_attribute_color( 'textColor', $attributes, '#FFFFFF' );
		$submit_button_styles  .= sprintf( ' background-color: %s; color: %s;', $background_color_style, $text_color_style );
	}

	return array(
		'email_field'           => $email_field_styles,
		'submit_button'         => $submit_button_styles,
		'submit_button_wrapper' => $submit_button_wrapper_styles,
	);
}

/**
 * Retrieve the resolved color for a given attribute.
 *
 * @param string $attribute_name The name of the attribute to resolve.
 * @param array  $attributes     An array of all attributes.
 * @param string $default_color  A fallback color in case no color can be resolved.
 *
 * @return string Returns the resolved color or the default color if no color is found.
 */
function get_attribute_color( $attribute_name, $attributes, $default_color ) {
	if ( has_attribute( $attributes, $attribute_name ) ) {
		$color_slug     = get_attribute( $attributes, $attribute_name );
		$resolved_color = get_color_from_slug( $color_slug );

		if ( $resolved_color ) {
			return $resolved_color;
		}
	}

	return get_global_style_color( $attribute_name, $default_color );
}

/**
 * Retrieve the global style color based on a provided style key.
 *
 * @param string $style_key     The key for the desired style.
 * @param string $default_color A fallback color in case the global style is not set.
 *
 * @return string Returns the color defined in global styles or the default color if not defined.
 */
function get_global_style_color( $style_key, $default_color ) {
	$global_styles = wp_get_global_styles(
		array( 'color' ),
		array(
			'block_name' => 'core/button',
			'transforms' => array( 'resolve-variables' ),
		)
	);

	if ( isset( $global_styles[ $style_key ] ) ) {
		return $global_styles[ $style_key ];
	}

	return $default_color;
}

/**
 * Convert a color slug into its corresponding color value.
 *
 * @param string $slug The slug representation of the color.
 *
 * @return string|null Returns the color value if found, or null otherwise.
 */
function get_color_from_slug( $slug ) {
	$color_palettes = wp_get_global_settings( array( 'color', 'palette' ) );

	if ( ! is_array( $color_palettes ) ) {
		return null;
	}

	foreach ( $color_palettes as $palette ) {
		if ( is_array( $palette ) ) {
			foreach ( $palette as $color ) {
				if ( isset( $color['slug'] ) && $color['slug'] === $slug && isset( $color['color'] ) ) {
					return $color['color'];
				}
			}
		}
	}

	return null;
}

/**
 * Is the Jetpack_Memberships class loaded.
 */
function is_jetpack_memberships_loaded(): bool {
	return class_exists( '\Jetpack_Memberships' );
}

/**
 * Subscriptions block render callback.
 *
 * @param array $attributes Array containing the block attributes.
 *
 * @return string
 */
function render_block( $attributes ) {
	// If the Subscriptions module is not active, don't render the block.
	if ( ! ( new Modules() )->is_active( 'subscriptions' ) ) {
		return '';
	}

	if ( is_jetpack_memberships_loaded() ) {
		// We only want the sites that have newsletter feature enabled to be graced by this JavaScript.
		Jetpack_Gutenberg::load_assets_as_required( __DIR__ );
	} else {
		Jetpack_Gutenberg::load_styles_as_required( FEATURE_NAME );
	}

	if ( ! class_exists( 'Jetpack_Subscriptions_Widget' ) ) {
		return '';
	}

	// Prefill the email field with the current user's email if they are logged in via Memberships premium content token
	$subscribe_email = Jetpack_Memberships::get_current_user_email();

	// If no email, then prefill the email field with the current user's email if they are logged in
	if ( empty( $subscribe_email ) ) {
		$current_user = wp_get_current_user();
		if ( ! empty( $current_user->user_email ) ) {
			$subscribe_email = $current_user->user_email;
		}
	}

	// The block is using the Jetpack_Subscriptions_Widget backend, hence the need to increase the instance count.
	++Jetpack_Subscriptions_Widget::$instance_count;

	$classes = get_element_class_names_from_attributes( $attributes );
	$styles  = get_element_styles_from_attributes( $attributes );

	// The default value was previously "true" in block.json. We don't want to rely setting "default" in block.json to falsy,
	// because it would change the setting for previously saved blocks. Block editor doesn't store default values in attributes at all.
	// Hence users without this set will still get social counts included in the subscriber counter.
	// Lowering the subscriber count on their behalf with code change would be controversial.
	// We want to disencourage including social count as it's misleading.
	$include_social_followers = isset( $attributes['includeSocialFollowers'] ) ? (bool) get_attribute( $attributes, 'includeSocialFollowers' ) : true;

	$is_paywall_author_preview = ! empty( $attributes['isPaywallAuthorPreview'] ) && should_show_author_paywall_preview();

	$data = array(
		'widget_id'                         => Jetpack_Subscriptions_Widget::$instance_count,
		'subscribe_email'                   => $is_paywall_author_preview ? '' : $subscribe_email,
		'is_paid_subscriber'                => get_attribute( $attributes, 'isPaidSubscriber', false ),
		'is_paywall_author_preview'         => $is_paywall_author_preview,
		'wrapper_attributes'                => get_block_wrapper_attributes(
			array(
				'class' => $classes['block_wrapper'],
			)
		),
		'subscribe_placeholder'             => get_attribute( $attributes, 'subscribePlaceholder', __( 'Type your email…', 'jetpack' ) ),
		'submit_button_text'                => get_attribute( $attributes, 'submitButtonText', __( 'Subscribe', 'jetpack' ) ),
		'submit_button_text_subscribed'     => get_attribute( $attributes, 'submitButtonTextSubscribed', __( 'Subscribed', 'jetpack' ) ),
		'submit_button_text_upgrade'        => get_attribute( $attributes, 'submitButtonTextUpgrade', __( 'Upgrade subscription', 'jetpack' ) ),
		'success_message'                   => get_attribute(
			$attributes,
			'successMessage',
			esc_html__( "Success! An email was just sent to confirm your subscription. Please find the email now and click 'Confirm' to start subscribing.", 'jetpack' )
		),
		'show_subscribers_total'            => (bool) get_attribute( $attributes, 'showSubscribersTotal' ),
		'subscribers_total'                 => get_attribute( $attributes, 'showSubscribersTotal' ) ? get_subscriber_count( $include_social_followers ) : 0,
		'referer'                           => Jetpack_Subscriptions_Widget::get_form_source_url(),
		'source'                            => 'subscribe-block',
		'app_source'                        => get_attribute( $attributes, 'appSource', null ),
		'class_name'                        => get_attribute( $attributes, 'className' ),
		'selected_newsletter_categories'    => get_attribute( $attributes, 'selectedNewsletterCategoryIds', array() ),
		'preselected_newsletter_categories' => get_attribute( $attributes, 'preselectNewsletterCategories', false ),
	);

	// Only render the email version in non-frontend contexts.
	if ( is_feed() || wp_is_xml_request() ||
		( defined( 'REST_REQUEST' ) && REST_REQUEST && ! wp_is_json_request() ) ||
		( defined( 'REST_API_REQUEST' ) && REST_API_REQUEST ) ||
		( defined( 'WP_CLI' ) && WP_CLI ) ||
		wp_is_jsonp_request() ) {
		return render_for_email( $data, $styles );
	}

	return render_for_website( $data, $classes, $styles );
}

/**
 *  Get the post access level for the current post. Defaults to 'everybody' if the query is not for a single post
 *
 * @return string the actual post access level (see projects/plugins/jetpack/extensions/blocks/subscriptions/constants.js for the values).
 */
function get_post_access_level_for_current_post() {
	if ( ! is_singular() ) {
		// There is no "actual" current post.
		return Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY;
	}

	return Jetpack_Memberships::get_post_access_level();
}

/**
 * Renders the subscriptions block at the site.
 *
 * @param array $data    Array containing block view data.
 * @param array $classes Array containing the classes for different block elements.
 * @param array $styles  Array containing the styles for different block elements.
 *
 * @return string
 */
function render_for_website( $data, $classes, $styles ) {
	$lang                 = get_locale();
	$blog_id              = \Jetpack_Options::get_option( 'id' );
	$widget_id_suffix     = Jetpack_Subscriptions_Widget::$instance_count > 1 ? '-' . Jetpack_Subscriptions_Widget::$instance_count : '';
	$form_id              = 'subscribe-blog' . $widget_id_suffix;
	$form_url             = 'https://wordpress.com/email-subscriptions';
	$post_access_level    = get_post_access_level_for_current_post();
	$is_button_only_style = ! empty( $data['class_name'] ) ? is_button_only_style( $data['class_name'] ) : false;

	// Post ID is used for pulling post-specific paid status, and returning to the right post after confirming subscription
	$post_id = null;
	if ( in_the_loop() ) {
		$post_id = get_the_ID();
	} elseif ( is_singular( 'post' ) || is_page() ) {
		$post_id = get_queried_object_id();
	} else {
		$post_id = get_option( 'page_on_front' );
	}

	$is_paywall_author_preview = ! empty( $data['is_paywall_author_preview'] );
	$subscribe_field_id        = apply_filters( 'subscribe_field_id', 'subscribe-field' . $widget_id_suffix, $data['widget_id'] );
	$tier_id                   = get_post_meta( $post_id, META_NAME_FOR_POST_TIER_ID_SETTINGS, true );
	$is_subscribed             = $is_paywall_author_preview ? false : Jetpack_Memberships::is_current_user_subscribed();
	$button_text               = $is_paywall_author_preview ? $data['submit_button_text'] : get_submit_button_text( $data );
	$show_subscriber_count     = $data['show_subscribers_total'] && $data['subscribers_total'] && ! $is_subscribed;
	$has_logged_in_email       = ! $is_subscribed && ! empty( $data['subscribe_email'] );
	$submit_description_id     = $form_id . '-submit-description';

	ob_start();

	Jetpack_Subscriptions_Widget::render_widget_status_messages(
		array(
			'success_message' => $data['success_message'],
		)
	);
	?>
	<div <?php echo wp_kses_data( $data['wrapper_attributes'] ); ?>>
		<div class="wp-block-jetpack-subscriptions__container<?php echo ! $is_subscribed ? ' is-not-subscriber' : ''; ?>">
			<?php if ( ! $is_paywall_author_preview && is_top_subscription() ) : ?>
				<p id="subscribe-submit" class="is-link"
					<?php if ( ! empty( $styles['submit_button_wrapper'] ) ) : ?>
						style="<?php echo esc_attr( $styles['submit_button_wrapper'] ); ?>"
					<?php endif; ?>
				>
						<a
							href="<?php echo esc_url( 'https://wordpress.com/reader/site/subscription/' . $blog_id ); ?>"
							<?php if ( ! empty( $classes['submit_button'] ) ) : ?>
								class="<?php echo esc_attr( $classes['submit_button'] ); ?>"
							<?php endif; ?>
							<?php if ( ! empty( $styles['submit_button'] ) ) : ?>
								style="<?php echo esc_attr( $styles['submit_button'] ); ?>"
							<?php endif; ?>
						>
							<?php echo sanitize_submit_text( $button_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</a>
				</p>
			<?php else : ?>
				<form
					action="<?php echo esc_url( $form_url ); ?>"
					method="post"
					accept-charset="utf-8"
					data-blog="<?php echo esc_attr( $blog_id ); ?>"
					data-post_access_level="<?php echo esc_attr( $post_access_level ); ?>"
					data-subscriber_email="<?php echo esc_attr( $data['subscribe_email'] ); ?>"
					id="<?php echo esc_attr( $form_id ); ?>"
				>
					<div class="wp-block-jetpack-subscriptions__form-elements">
						<?php if ( ! $is_subscribed && ! $is_button_only_style ) : ?>
						<p id="subscribe-email">
							<label
								id="<?php echo esc_attr( $subscribe_field_id . '-label' ); ?>"
								for="<?php echo esc_attr( $subscribe_field_id ); ?>"
								class="screen-reader-text"
							>
								<?php echo esc_html__( 'Email address', 'jetpack' ); ?>
							</label>
							<?php
							printf(
								'<input
									%1$s
									type="email"
									name="email"
									autocomplete="email"
									%2$s
									style="%3$s"
									%4$s
									value="%5$s"
									id="%6$s"
									%7$s
								/>',
								empty( $data['subscribe_email'] ) ? 'aria-required="true"' : '',
								( ! empty( $classes['email_field'] )
									? 'class="' . esc_attr( $classes['email_field'] ) . '"'
									: ''
								),
								( ! empty( $styles['email_field'] )
									? esc_attr( $styles['email_field'] )
									: 'width: 95%; padding: 1px 10px'
								),
								( empty( $data['subscribe_email'] ) && '' !== (string) $data['subscribe_placeholder']
									? 'placeholder="' . esc_attr( $data['subscribe_placeholder'] ) . '"'
									: ''
								),
								esc_attr( $data['subscribe_email'] ),
								esc_attr( $subscribe_field_id ),
								( ! empty( $data['subscribe_email'] )
									? 'disabled title="' . esc_attr__( "You're logged in with this email", 'jetpack' ) . '"'
									: ''
								)
							);
							?>
						</p>
						<?php endif; ?>
						<p id="subscribe-submit"
							<?php if ( ! empty( $styles['submit_button_wrapper'] ) ) : ?>
								style="<?php echo esc_attr( $styles['submit_button_wrapper'] ); ?>"
							<?php endif; ?>
						>
							<input type="hidden" name="action" value="subscribe"/>
							<input type="hidden" name="blog_id" value="<?php echo (int) $blog_id; ?>"/>
							<input type="hidden" name="source" value="<?php echo esc_url( $data['referer'] ); ?>"/>
							<input type="hidden" name="sub-type" value="<?php echo esc_attr( $data['source'] ); ?>"/>
							<input type="hidden" name="app_source" value="<?php echo esc_attr( $data['app_source'] ); ?>"/>
							<input type="hidden" name="redirect_fragment" value="<?php echo esc_attr( $form_id ); ?>"/>
							<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>"/>
							<?php
							wp_nonce_field( 'blogsub_subscribe_' . $blog_id, '_wpnonce', false );

							if ( ! empty( $post_id ) ) {
								echo '<input type="hidden" name="post_id" value="' . esc_attr( $post_id ) . '"/>';
							}

							if ( ! empty( $tier_id ) ) {
								echo '<input type="hidden" name="tier_id" value="' . esc_attr( $tier_id ) . '"/>';
							}

							if ( $data['preselected_newsletter_categories'] && ! empty( $data['selected_newsletter_categories'] ) ) {
								echo '<input type="hidden" name="selected_newsletter_categories" value="' . esc_attr( implode( ',', $data['selected_newsletter_categories'] ) ) . '"/>';
							}
							?>
							<button type="submit"
								<?php if ( ! empty( $classes['submit_button'] ) ) : ?>
									class="<?php echo esc_attr( $classes['submit_button'] ); ?>"
								<?php endif; ?>
								<?php if ( ! empty( $styles['submit_button'] ) ) : ?>
									style="<?php echo esc_attr( $styles['submit_button'] ); ?>"
								<?php endif; ?>
								<?php if ( $has_logged_in_email ) : ?>
									aria-describedby="<?php echo esc_attr( $submit_description_id ); ?>"
								<?php endif; ?>
								name="jetpack_subscriptions_widget"
							>
								<?php echo sanitize_submit_text( $button_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
							<?php if ( $has_logged_in_email ) : ?>
								<span id="<?php echo esc_attr( $submit_description_id ); ?>" hidden>
									<?php
									printf(
										/* translators: %s: logged-in user's email address. */
										esc_html__( "You'll subscribe with %s, the email you're logged in with.", 'jetpack' ),
										esc_html( $data['subscribe_email'] )
									);
									?>
								</span>
							<?php endif; ?>
						</p>
					</div>
				</form>
			<?php endif; ?>
			<?php if ( $show_subscriber_count ) : ?>
				<div class="wp-block-jetpack-subscriptions__subscount">
					<?php echo esc_html( Jetpack_Memberships::get_join_others_text( $data['subscribers_total'] ) ); ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Renders the email version of the subscriptions block.
 *
 * @param array $data    Array containing block view data.
 * @param array $styles  Array containing the styles for different block elements.
 *
 * @return string
 */
function render_for_email( $data, $styles ) {
	$submit_button_wrapper_style = ! empty( $styles['submit_button_wrapper'] ) ? 'style="' . esc_attr( $styles['submit_button_wrapper'] ) . '"' : '';
	$button_text                 = get_submit_button_text( $data );

	$html = '<div ' . wp_kses_data( $data['wrapper_attributes'] ) . '>
		<div>
			<div>
				<div>
					<p ' . $submit_button_wrapper_style . '>
						<a href="' . esc_url( get_post_permalink() ) . '" style="' . esc_attr( $styles['submit_button'] ) . ' text-decoration: none; white-space: nowrap; margin-left: 0">' . sanitize_submit_text( $button_text ) . '</a>
					</p>
				</div>
			</div>
		</div>
	</div>';

	return $html;
}

/**
 * WooCommerce Email Editor render callback for the subscriptions block.
 *
 * @param string $block_content The block content.
 * @param array  $parsed_block  The parsed block data.
 * @param object $rendering_context The email rendering context.
 *
 * @return string
 */
function render_email( $block_content, array $parsed_block, $rendering_context ) {
	if ( ! isset( $parsed_block['attrs'] ) || ! is_array( $parsed_block['attrs'] ) || ! function_exists( '\Automattic\Jetpack\Extensions\Button\render_email' ) || ! class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Button' ) ) {
		return '';
	}

	// Map subscription block attributes to button block attributes
	$button_attributes = array(
		'text'                  => ! empty( $parsed_block['attrs']['submitButtonText'] ) ? sanitize_text_field( $parsed_block['attrs']['submitButtonText'] ) : __( 'Subscribe', 'jetpack' ),
		'url'                   => get_post_permalink(),
		'element'               => 'a',
		// Map background colors
		'backgroundColor'       => $parsed_block['attrs']['buttonBackgroundColor'] ?? null,
		'customBackgroundColor' => $parsed_block['attrs']['customButtonBackgroundColor'] ?? null,
		// Map text colors
		'textColor'             => $parsed_block['attrs']['textColor'] ?? null,
		'customTextColor'       => $parsed_block['attrs']['customTextColor'] ?? null,
		// Map borders
		'borderRadius'          => $parsed_block['attrs']['borderRadius'] ?? 0,
		'borderWeight'          => $parsed_block['attrs']['borderWeight'] ?? 1,
		'borderColor'           => $parsed_block['attrs']['borderColor'] ?? null,
		'customBorderColor'     => $parsed_block['attrs']['customBorderColor'] ?? null,
		// Map typography
		'fontSize'              => $parsed_block['attrs']['fontSize'] ?? null,
		'customFontSize'        => $parsed_block['attrs']['customFontSize'] ?? null,
		// Map spacing
		'padding'               => $parsed_block['attrs']['padding'] ?? null,
	);

	// Create a mock button block structure
	$button_parsed_block = array(
		'attrs'       => $button_attributes,
		'email_attrs' => $parsed_block['email_attrs'] ?? array(),
	);

	// Call the Jetpack button's email rendering
	return \Automattic\Jetpack\Extensions\Button\render_email(
		$block_content,
		$button_parsed_block,
		$rendering_context
	);
}

/**
 * Resolve the target post ID for paywall helpers.
 *
 * @since $$next-version$$
 *
 * @param int|null $post_id Optional post ID. Defaults to the current loop post.
 *
 * @return int
 */
function resolve_paywall_post_id( $post_id = null ): int {
	return null === $post_id ? (int) get_the_ID() : (int) $post_id;
}

/**
 * Whether a post access level is one of the gated newsletter access levels.
 *
 * @since $$next-version$$
 *
 * @param string $access_level Post access level.
 *
 * @return bool
 */
function is_gated_post_access_level( $access_level ): bool {
	return in_array(
		$access_level,
		array(
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS,
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS_ALL_TIERS,
		),
		true
	);
}

/**
 * Whether the current user can bypass the paywall for the given post.
 *
 * @since $$next-version$$
 *
 * @param int|null $post_id Post ID to check. Defaults to the current loop post.
 *
 * @return bool
 */
function can_current_user_bypass_paywall( $post_id = null ): bool {
	$post_id = resolve_paywall_post_id( $post_id );
	if ( $post_id <= 0 || ! is_user_logged_in() || \Automattic\Jetpack\Extensions\Premium_Content\is_rendering_for_activitypub() ) {
		return false;
	}

	return current_user_can( 'edit_post', $post_id );
}

/**
 * Whether the current request is a singular front-end view of the given post suitable for the author paywall preview.
 *
 * @since $$next-version$$
 *
 * @param int|null $post_id Post ID to check. Defaults to the current loop post.
 *
 * @return bool
 */
function is_author_paywall_preview_context( $post_id = null ): bool {
	$post_id = resolve_paywall_post_id( $post_id );

	return Request::is_frontend( false )
		&& ! wp_doing_cron()
		&& ! Constants::is_true( 'WPCOM_JOBS' )
		&& ! Constants::is_true( 'WPCOM_SENDING_POST_TO_SUBSCRIBERS' )
		&& ! doing_filter( 'get_the_excerpt' )
		&& ! is_embed()
		&& is_singular()
		&& $post_id > 0
		&& $post_id === (int) get_queried_object_id();
}

/**
 * Whether the current request asks to bypass the author paywall preview.
 *
 * @since $$next-version$$
 *
 * @return bool
 */
function is_author_paywall_bypass_requested(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view toggle; edit_post capability is enforced separately.
	return isset( $_GET[ PAYWALL_BYPASS_QUERY_ARG ] ) && '1' === $_GET[ PAYWALL_BYPASS_QUERY_ARG ];
}

/**
 * Whether to show the paywall preview with an author bypass link for the current request.
 *
 * @since $$next-version$$
 *
 * @param int|null $post_id Post ID to check. Defaults to the current loop post.
 *
 * @return bool
 */
function should_show_author_paywall_preview( $post_id = null ): bool {
	return ! is_author_paywall_bypass_requested()
		&& is_author_paywall_preview_context( $post_id )
		&& can_current_user_bypass_paywall( $post_id );
}

/**
 * Prevent page caches from storing an author's paywall preview or bypassed gated content.
 *
 * Runs on `template_redirect` so cache flags and `nocache_headers()` apply before output starts,
 * including for non-admin editors and authors whom `is_user_auth()` does not cover on self-hosted sites.
 *
 * @since $$next-version$$
 *
 * @return bool Whether caching was disabled for this request.
 */
function maybe_prevent_caching_author_paywall_view(): bool {
	$post_id = (int) get_queried_object_id();
	if ( ! is_author_paywall_preview_context( $post_id ) || ! can_current_user_bypass_paywall( $post_id ) ) {
		return false;
	}

	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
	if ( ! is_gated_post_access_level( Jetpack_Memberships::get_post_access_level( $post_id ) ) ) {
		return false;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	if ( function_exists( 'batcache_cancel' ) ) {
		// @phan-suppress-next-line PhanUndeclaredFunction -- Optional Batcache API, guarded above.
		batcache_cancel();
	}
	if ( ! headers_sent() ) {
		nocache_headers();
	}

	return true;
}

/**
 * Build the URL that bypasses the paywall preview for an author or administrator.
 *
 * @since $$next-version$$
 *
 * @param int|null $post_id Post ID to build the URL for. Defaults to the current loop post.
 *
 * @return string
 */
function get_paywall_author_bypass_url( $post_id = null ): string {
	$post_id = resolve_paywall_post_id( $post_id );
	if ( $post_id <= 0 ) {
		return '';
	}

	$base_url = '';
	if ( is_preview() ) {
		$preview_args = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserves autosave preview mode for an authorized editor; fresh nonce is minted below.
		if ( isset( $_GET['preview_id'] ) && (int) $_GET['preview_id'] === $post_id ) {
			$preview_args['preview_id']    = $post_id;
			$preview_args['preview_nonce'] = wp_create_nonce( 'post_preview_' . $post_id );
		}
		$base_url = get_preview_post_link( $post_id, $preview_args );
	}
	if ( ! is_string( $base_url ) || '' === $base_url ) {
		$base_url = get_permalink( $post_id );
	}
	if ( ! is_string( $base_url ) || '' === $base_url ) {
		return '';
	}

	$current_page = (int) ( $GLOBALS['page'] ?? 1 );
	if ( $current_page > 1 ) {
		$base_url = add_query_arg( 'page', $current_page, $base_url );
	}

	return add_query_arg( PAYWALL_BYPASS_QUERY_ARG, '1', $base_url );
}

/**
 * Render the author paywall bypass notice block.
 *
 * @since $$next-version$$
 *
 * @param int|null $post_id Post ID to link to. Defaults to the current loop post.
 *
 * @return string
 */
function get_paywall_author_bypass_block( $post_id = null ): string {
	$bypass_url = get_paywall_author_bypass_url( $post_id );
	if ( '' === $bypass_url ) {
		return '';
	}

	$message = sprintf(
		/* translators: %1$s and %2$s are opening and closing HTML link tags. */
		esc_html__( "You're an author on this site. %1\$sContinue reading%2\$s.", 'jetpack' ),
		'<a href="' . esc_url( $bypass_url ) . '">',
		'</a>'
	);

	return '<!-- wp:paragraph {"align":"center","className":"jetpack-subscribe-paywall__author-bypass","style":{"typography":{"fontSize":"14px"},"spacing":{"margin":{"top":"16px","bottom":"0"}}}} -->
<p class="has-text-align-center jetpack-subscribe-paywall__author-bypass" style="margin-top:16px;margin-bottom:0;font-size:14px">' . $message . '</p>
<!-- /wp:paragraph -->';
}

/**
 * Gate access to posts
 *
 * @param string $the_content Post content.
 *
 * @return string
 */
function add_paywall( $the_content ) {
	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

	$post_access_level = Jetpack_Memberships::get_post_access_level();

	if ( Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY === $post_access_level ) {
		return $the_content;
	}

	$is_author_preview = false;
	if ( is_gated_post_access_level( $post_access_level ) && is_author_paywall_preview_context() && can_current_user_bypass_paywall() ) {
		if ( is_author_paywall_bypass_requested() ) {
			do_action(
				'earn_track_paywalled_post_view',
				array(
					'post_id' => get_the_ID(),
				)
			);
			return $the_content;
		}
		$is_author_preview = true;
	} elseif ( Jetpack_Memberships::user_can_view_post() ) {
		do_action(
			'earn_track_paywalled_post_view',
			array(
				'post_id' => get_the_ID(),
			)
		);
		return $the_content;
	}

	// A paginated post comes here one page at a time, so a Paywall on an earlier page gates this whole page.
	$current_page = (int) ( $GLOBALS['page'] ?? 1 );
	$post_pages   = $GLOBALS['pages'] ?? null;
	if ( $current_page > 1 && is_array( $post_pages ) && ! doing_filter( 'get_the_excerpt' ) ) {
		foreach ( array_slice( $post_pages, 0, $current_page - 1 ) as $earlier_page ) {
			if ( Jetpack_Memberships::content_has_block( \Automattic\Jetpack\Extensions\Paywall\BLOCK_NAME, $earlier_page ) ) {
				return get_paywall_content( $is_author_preview );
			}
		}
	}

	return apply_paywall( $the_content, get_paywall_content( $is_author_preview ) );
}

/**
 * Keep the content above the first Paywall block, placed in the post or held by a synced pattern, and append the paywall.
 * Excerpts keep only that part. Without a Paywall, the paywall replaces the content.
 *
 * @since 16.5.1
 *
 * @param string            $content           Post content.
 * @param string            $paywalled_content Paywall markup shown to visitors without access.
 * @param int|\WP_Post|null $post              Post the content belongs to. Defaults to the global post.
 *
 * @return string
 */
function apply_paywall( $content, $paywalled_content, $post = null ) {
	// A pattern holding a Paywall can sit above a Paywall placed in the post, so these cuts come first.
	if ( has_block( 'core/block', $content ) ) {
		$blocks_above = get_blocks_above_synced_paywall( $content );
		if ( null !== $blocks_above ) {
			return serialize_blocks( $blocks_above ) . $paywalled_content;
		}
	}
	$post_content = doing_filter( 'get_the_excerpt' ) ? (string) get_post_field( 'post_content', $post ) : '';
	if ( has_block( 'core/block', $post_content ) || str_contains( $post_content, '<!--nextpage-->' ) ) {
		// excerpt_remove_blocks() has dropped any synced pattern but kept the post's blocks below it, and a later page
		// of a paginated post is excerpted on its own, so cut the post's own markup.
		$blocks_above = get_blocks_above_synced_paywall( $post_content );
		if ( null !== $blocks_above ) {
			return excerpt_remove_blocks( strip_shortcodes( serialize_blocks( $blocks_above ) ) );
		}
	}

	if ( has_block( \Automattic\Jetpack\Extensions\Paywall\BLOCK_NAME, $post ) ) {
		if ( strpos( $content, \Automattic\Jetpack\Extensions\Paywall\BLOCK_HTML ) ) {
			return strstr( $content, \Automattic\Jetpack\Extensions\Paywall\BLOCK_HTML, true ) . $paywalled_content;
		}
		// WordPress generates excerpts by either rendering or stripping blocks before invoking the `the_content` filter.
		// In the context of generating an excerpt, the Paywall block specifically renders THE_EXCERPT_BLOCK.
		if ( strpos( $content, \Automattic\Jetpack\Extensions\Paywall\THE_EXCERPT_BLOCK ) ) {
			return strstr( $content, \Automattic\Jetpack\Extensions\Paywall\THE_EXCERPT_BLOCK, true );
		}
	}

	return $paywalled_content;
}

/**
 * State shared by the Latest Posts filters below.
 *
 * `lists` has one entry per Latest Posts block being rendered: null without full content, otherwise
 * the content each listed post may show, keyed by post ID and emptied once printed. `rendering`
 * holds the IDs of posts being rendered, so a post listing itself doesn't recurse.
 *
 * @since 16.5.1
 *
 * @return array{lists: array<int, array<int, string>|null>, rendering: int[]}
 */
function &get_full_post_list_state() {
	static $state = array(
		'lists'     => array(),
		'rendering' => array(),
	);

	return $state;
}

/**
 * Track a Latest Posts block, and gate the posts it queries when it shows full content.
 *
 * @since 16.5.1
 *
 * @param array $parsed_block Block being rendered.
 * @return array
 */
function start_full_post_list( $parsed_block ) {
	if ( ! is_array( $parsed_block ) || 'core/latest-posts' !== ( $parsed_block['blockName'] ?? null ) ) {
		return $parsed_block;
	}

	$attributes = $parsed_block['attrs'] ?? array();
	$full_post  = ! empty( $attributes['displayPostContent'] )
		&& 'full_post' === ( $attributes['displayPostContentRadio'] ?? '' );

	$state            = &get_full_post_list_state();
	$state['lists'][] = $full_post ? array() : null;
	if ( $full_post ) {
		// Gate every query that runs while the block renders. The block's own query can't be told apart
		// from one that another filter runs first, so all of them are gated.
		add_filter( 'the_posts', __NAMESPACE__ . '\gate_full_post_list_posts', PHP_INT_MAX );
	}

	return $parsed_block;
}

/**
 * Stop tracking the Latest Posts block that just rendered.
 *
 * @since 16.5.1
 *
 * @param string $block_content Rendered block.
 * @return string
 */
function end_full_post_list( $block_content ) {
	$state = &get_full_post_list_state();
	array_pop( $state['lists'] );
	if ( ! in_array( true, array_map( 'is_array', $state['lists'] ), true ) ) {
		remove_filter( 'the_posts', __NAMESPACE__ . '\gate_full_post_list_posts', PHP_INT_MAX );
	}

	return $block_content;
}

/**
 * Replace the content of listed posts the visitor may only partly see.
 *
 * @since 16.5.1
 *
 * @param \WP_Post[] $posts Posts the block queried.
 * @return \WP_Post[]
 */
function gate_full_post_list_posts( $posts ) {
	$state = &get_full_post_list_state();
	$list  = array_key_last( $state['lists'] );
	if ( null === $list || ! is_array( $state['lists'][ $list ] ) || ! is_array( $posts ) ) {
		return $posts;
	}

	foreach ( $posts as $index => $post ) {
		if ( ! $post instanceof \WP_Post ) {
			continue;
		}

		$content = $state['lists'][ $list ][ $post->ID ] ?? get_full_post_list_content( $post );
		if ( null === $content ) {
			continue;
		}

		$state['lists'][ $list ][ $post->ID ] = $content;

		$posts[ $index ]               = clone $post;
		$posts[ $index ]->post_content = $content;
	}

	return $posts;
}

/**
 * Print a gated listed post's visible content in place of its first top-level block, and drop the rest.
 *
 * Runs last and overrides other filters' output, which could otherwise come from the gated part.
 *
 * @since 16.5.1
 *
 * @param string|null    $pre_render   Content another filter already rendered.
 * @param array          $parsed_block Block being rendered.
 * @param \WP_Block|null $parent_block Parent of a nested block.
 * @return string|null
 */
function render_full_post_list_block( $pre_render, $parsed_block, $parent_block = null ) {
	$post_id = null === $parent_block ? get_gated_full_post_list_post_id() : 0;
	if ( ! $post_id ) {
		return $pre_render;
	}

	$state                               = &get_full_post_list_state();
	$list                                = array_key_last( $state['lists'] );
	$content                             = $state['lists'][ $list ][ $post_id ] ?? '';
	$state['lists'][ $list ][ $post_id ] = '';

	return $content;
}

/**
 * Skip shortcodes in a gated listed post: core runs them before its blocks, and one that resets
 * the global post would hide which post those blocks belong to.
 *
 * @since 16.5.1
 *
 * @param false|string $output Shortcode output another filter already returned.
 * @return false|string
 */
function skip_full_post_list_shortcode( $output ) {
	return get_gated_full_post_list_post_id() ? '' : $output;
}

/**
 * ID of the current post when the innermost Latest Posts block lists it with replaced content.
 *
 * @since 16.5.1
 *
 * @return int
 */
function get_gated_full_post_list_post_id() {
	$state = &get_full_post_list_state();
	$list  = array_key_last( $state['lists'] );
	if ( null === $list || ! is_array( $state['lists'][ $list ] ) ) {
		return 0;
	}

	$post_id = (int) get_the_ID();

	return isset( $state['lists'][ $list ][ $post_id ] ) ? $post_id : 0;
}

/**
 * Render the part of a listed post the current visitor may see.
 *
 * The access level applies only where `add_paywall()` gates the post's own page.
 *
 * @since 16.5.1
 *
 * @param \WP_Post $post Listed post.
 * @return string|null Rendered content, or null when the post can be printed as is.
 */
function get_full_post_list_content( \WP_Post $post ) {
	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

	$gated = false !== has_filter( 'the_content', __NAMESPACE__ . '\add_paywall' )
		&& ! Jetpack_Memberships::user_can_view_post( $post->ID );
	if ( ! $gated && ! has_block( 'premium-content/container', $post ) ) {
		return null;
	}

	$state = &get_full_post_list_state();
	if ( in_array( $post->ID, $state['rendering'], true ) ) {
		return '';
	}

	// Access checks and the paywall copy read the global post.
	$previous_post        = $GLOBALS['post'] ?? null;
	$GLOBALS['post']      = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	$state['rendering'][] = $post->ID;

	try {
		$content = $gated ? apply_paywall( $post->post_content, get_paywall_content(), $post ) : $post->post_content;

		return do_blocks( do_shortcode( shortcode_unautop( $content ) ) );
	} finally {
		array_pop( $state['rendering'] );
		$GLOBALS['post'] = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}
}

/**
 * The top-level blocks above the first one that holds a Paywall, directly or through synced patterns.
 *
 * @since 16.5.1
 *
 * @param string $content Block markup.
 * @return array|null Parsed blocks, or null when no top-level block holds a Paywall.
 */
function get_blocks_above_synced_paywall( $content ) {
	$blocks = parse_blocks( $content );
	foreach ( $blocks as $index => $block ) {
		if ( Jetpack_Memberships::blocks_have_block( \Automattic\Jetpack\Extensions\Paywall\BLOCK_NAME, array( $block ) ) ) {
			return array_slice( $blocks, 0, $index );
		}
	}
	return null;
}

/**
 * Gate access to comments. We want to close comments on private sites.
 *
 * @param bool $default_comments_open Default state of the comments_open filter.
 * @param int  $post_id Current post id.
 *
 * @return bool
 */
function maybe_close_comments( $default_comments_open, $post_id ) {
	if ( ! $default_comments_open || ! $post_id ) {
		return $default_comments_open;
	}

	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
	return Jetpack_Memberships::user_can_view_post( (int) $post_id );
}

/**
 * WP_Comment_Query queues comment metadata before get_comment() checks access, but primes posts afterwards.
 *
 * @since 16.6
 * @param int[]  $ids  Queued object IDs.
 * @param string $type Object type.
 */
function prime_xmlrpc_comment_posts( $ids, $type ) {
	if ( 'comment' !== $type ) {
		return;
	}
	remove_action( 'metadata_lazyloader_queued_objects', __FUNCTION__ );
	// A single comment already costs one post lookup.
	if ( count( $ids ) < 2 || is_reading_comments_in_background() ) {
		return;
	}

	_prime_comment_caches( $ids, false );
	$post_ids = array_unique( array_column( wp_cache_get_multiple( $ids, 'comment' ), 'comment_post_ID' ) );
	if ( $post_ids ) {
		_prime_post_caches( $post_ids, \Jetpack_Memberships_Paywall_Rules::is_enabled(), true );
	}
}

/**
 * Hide a comment from visitors who cannot view the post it belongs to.
 *
 * @param \WP_Comment $comment The comment.
 *
 * @return \WP_Comment|string The comment, or an empty string when it is hidden.
 */
function maybe_gate_existing_comments( $comment ) {
	if ( ! $comment instanceof \WP_Comment || ! $comment->comment_post_ID || is_reading_comments_in_background() ) {
		return $comment;
	}

	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
	if ( Jetpack_Memberships::user_can_view_post( (int) $comment->comment_post_ID ) ) {
		return $comment;
	}
	return '';
}

/**
 * Whether comments are being read by a background task, such as Sync, cron or WP-CLI, rather than for a visitor.
 *
 * @since 16.5.1
 *
 * @return bool
 */
function is_reading_comments_in_background() {
	if ( wp_doing_cron() || Constants::is_true( 'WP_CLI' ) || Constants::is_true( 'WPCOM_JOBS' ) ) {
		return true;
	}
	if ( ! class_exists( Sync_Settings::class ) || ! Sync_Settings::is_syncing() ) {
		return false;
	}
	return ! ( Constants::is_true( 'REST_API_REQUEST' ) && ( new Host() )->is_wpcom_simple() );
}

/**
 * Leave comments on posts the visitor cannot view out of comment feeds, which keep the empty entries `get_comment()` returns for them.
 *
 * @since 16.5.1
 *
 * @param string    $where WHERE clause of the comment feed query.
 * @param \WP_Query $query Feed query.
 * @return string
 */
function exclude_gated_comments_from_feed( $where, $query ) {
	global $wpdb;

	if ( is_reading_comments_in_background() ) {
		return $where;
	}

	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
	if ( $query->is_singular ) {
		$post = get_post( $query->posts[0] ?? 0 );
		return $post && ! Jetpack_Memberships::user_can_view_post( $post->ID ) ? "$where AND 0 = 1" : $where;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the cheaper query; access is checked below either way.
	if ( ! is_user_logged_in() && ! isset( $_GET['token'] ) && ! isset( $_COOKIE[ Abstract_Token_Subscription_Service::JWT_AUTH_TOKEN_COOKIE_NAME ] ) ) {
		$is_gated = $wpdb->prepare(
			"( gated.meta_key = %s AND gated.meta_value IN ( %s, %s, %s ) ) OR ( gated.meta_key = %s AND gated.meta_value = '1' )",
			META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS,
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS,
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS_ALL_TIERS,
			META_NAME_CONTAINS_PAYWALLED_CONTENT
		);
		$where   .= " AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS gated WHERE gated.post_id = {$wpdb->comments}.comment_post_ID AND ( $is_gated ) )";
	}

	// Pages and posts flagged before they got a Paywall slip past the meta, so check the posts behind the comments this feed shows.
	$joins    = &get_comment_feed_joins();
	$join     = $joins[ spl_object_id( $query ) ] ?? "JOIN {$wpdb->posts} ON ( {$wpdb->comments}.comment_post_ID = {$wpdb->posts}.ID )";
	$group_by = $query->is_archive || $query->is_search ? "GROUP BY {$wpdb->comments}.comment_ID" : '';
	$limit    = max( 1, (int) get_option( 'posts_per_rss' ) );
	unset( $joins[ spl_object_id( $query ) ] );

	// Only the SQL results are cached; access is still checked for the current reader below.
	$last_changed = wp_cache_get_last_changed( 'comment' ) . ':' . wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( 'terms' );
	$checked      = array();
	$hidden       = array();
	for ( $round = 0; $round < 10; $round++ ) {
		$not_in    = $hidden ? " AND {$wpdb->comments}.comment_post_ID NOT IN (" . implode( ',', $hidden ) . ')' : '';
		$sql       = "SELECT {$wpdb->comments}.comment_post_ID FROM {$wpdb->comments} $join $where $not_in $group_by ORDER BY comment_date_gmt DESC LIMIT $limit";
		$cache_key = 'jetpack_gated_comment_feed:' . md5( $sql ) . ":$last_changed";
		$found     = wp_cache_get( $cache_key, 'comment-queries' );
		if ( ! is_array( $found ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared -- The feed's own clauses, plus integer IDs.
			$found = $wpdb->get_col( $sql );
			// A failed query also returns an empty array, which would skip the access check until the next change.
			if ( '' === $wpdb->last_error ) {
				wp_cache_set( $cache_key, $found, 'comment-queries' );
			}
		}
		$post_ids = array_diff( array_unique( array_map( 'intval', $found ) ), $checked );
		if ( ! $post_ids ) {
			break;
		}

		$checked = array_merge( $checked, $post_ids );
		_prime_post_caches( $post_ids, \Jetpack_Memberships_Paywall_Rules::is_enabled(), true );
		$newly_hidden = array();
		foreach ( $post_ids as $post_id ) {
			if ( ! Jetpack_Memberships::user_can_view_post( $post_id ) ) {
				$newly_hidden[] = $post_id;
			}
		}
		if ( ! $newly_hidden ) {
			break;
		}
		$hidden = array_merge( $hidden, $newly_hidden );
	}

	return $hidden ? $where . " AND {$wpdb->comments}.comment_post_ID NOT IN (" . implode( ',', $hidden ) . ')' : $where;
}

/**
 * JOIN clauses of the comment feed queries being built, keyed by query.
 *
 * @since 16.5.1
 *
 * @return array<int, string>
 */
function &get_comment_feed_joins() {
	static $joins = array();

	return $joins;
}

/**
 * Keep a comment feed query's JOIN clause, which archive and search feeds need to run their WHERE clause.
 *
 * @since 16.5.1
 *
 * @param string    $join  JOIN clause.
 * @param \WP_Query $query Query being built.
 * @return string
 */
function remember_comment_feed_join( $join, $query ) {
	$joins                            = &get_comment_feed_joins();
	$joins[ spl_object_id( $query ) ] = $join;

	return $join;
}

/**
 * Gate the footnotes of every post type in REST, once custom post types and core's footnotes meta are registered.
 *
 * Hooked last on `rest_api_init`, so post types registered on that hook are covered too.
 *
 * @since 16.5.1
 */
function register_rest_footnotes_gate() {
	foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
		// Runs last, so no other filter can put the footnotes back.
		add_filter( "rest_prepare_{$post_type}", __NAMESPACE__ . '\hide_footnotes_from_rest', PHP_INT_MAX, 2 );
	}
}

/**
 * Blank the footnotes of a post the current user can't read, since add_paywall() only gates the content.
 *
 * @since 16.5.1
 *
 * @param \WP_REST_Response|mixed $response Response for the post.
 * @param \WP_Post|mixed          $post     Post being prepared.
 * @return \WP_REST_Response|mixed
 */
function hide_footnotes_from_rest( $response, $post ) {
	if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post ) {
		return $response;
	}

	$data = $response->get_data();
	if ( empty( $data['meta']['footnotes'] ) ) {
		return $response;
	}

	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
	if ( Jetpack_Memberships::user_can_view_post( $post->ID ) ) {
		return $response;
	}

	$data['meta']['footnotes'] = '';
	$response->set_data( $data );
	return $response;
}

/**
 * Is the Jetpack_Token_Subscription_Service class loaded
 *
 * @return bool
 */
function is_jetpack_token_subscription_service_loaded(): bool {
	return class_exists( 'Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Jetpack_Token_Subscription_Service' );
}

/**
 * Adds support for WP Super cache and Boost cache
 */
function maybe_prevent_super_cache_caching() {
	// Prevents cached page to be served if the Membership cookie is present
	if ( is_jetpack_token_subscription_service_loaded() ) {
		do_action( 'wpsc_add_cookie', Jetpack_Token_Subscription_Service::JWT_AUTH_TOKEN_COOKIE_NAME );
	}

	if ( is_user_auth() ) {
		// Do not cache the page if user is auth with Membership token
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}
}

/**
 * Returns paywall content blocks.
 *
 * @param bool|null $is_author_preview Optional flag when caller already determined author preview state.
 *
 * @return string
 */
function get_paywall_content( $is_author_preview = null ) {
	$is_author_preview = null === $is_author_preview ? should_show_author_paywall_preview() : (bool) $is_author_preview;
	if ( $is_author_preview ) {
		return get_paywall_blocks( true );
	}
	if ( Jetpack_Memberships::user_is_pending_subscriber() ) {
		return get_paywall_blocks_subscribe_pending();
	}
	if ( doing_filter( 'get_the_excerpt' ) ) {
		return '';
	}
	return get_paywall_blocks( false );
}

/**
 * Returns the current URL.
 *
 * TODO: Copied from https://github.com/Automattic/jetpack/blob/bb885061dc3ee7a80a78a5f0116ab3fcebfddb09/projects/packages/boost-core/src/lib/class-url.php#L39
 * TODO: Move to a shared package
 *
 * @return string
 */
function get_current_url() {
	// Fallback to the site URL if we're unable to determine the URL from $_SERVER global.
	$current_url = site_url();

	if ( isset( $_SERVER ) && is_array( $_SERVER ) ) {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitization happens at the end
		$scheme = isset( $_SERVER['HTTPS'] ) && 'on' === $_SERVER['HTTPS'] ? 'https' : 'http';
		$host   = ! empty( $_SERVER['HTTP_HOST'] ) ? wp_unslash( $_SERVER['HTTP_HOST'] ) : null;
		$path   = ! empty( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';

		// Support for local plugin development and testing using ngrok.
		if ( ! empty( $_SERVER['HTTP_X_ORIGINAL_HOST'] ) && str_contains( $_SERVER['HTTP_X_ORIGINAL_HOST'], 'ngrok.io' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- This is validating.
			$host = wp_unslash( $_SERVER['HTTP_X_ORIGINAL_HOST'] );
		}
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( $host ) {
			$current_url = esc_url_raw( sprintf( '%s://%s%s', $scheme, $host, $path ) );
		}
	}

	return $current_url;
}

/**
 * Get the submit button text based on the subscription status.
 *
 * @param array $data Array containing block view data.
 *
 * @return string
 */
function get_submit_button_text( $data ) {
	if ( ! Jetpack_Memberships::is_current_user_subscribed() ) {
		return $data['submit_button_text'];
	}
	if ( ! Jetpack_Memberships::user_can_view_post() ) {
		return $data['submit_button_text_upgrade'];
	}
	return '✓ ' . $data['submit_button_text_subscribed'];
}

/**
 * Returns true if there are no more tiers to upgrade to.
 *
 * @return boolean
 */
function is_top_subscription() {
	if ( ! Jetpack_Memberships::is_current_user_subscribed() ) {
		return false;
	}
	if ( ! Jetpack_Memberships::user_can_view_post() ) {
		return false;
	}
	return true;
}

/**
 * Sanitize the submit button text.
 *
 * @param string $text String containing the submit button text.
 *
 * @return string
 */
function sanitize_submit_text( $text ) {
	return wp_kses(
		html_entity_decode( $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ),
		Jetpack_Subscriptions_Widget::$allowed_html_tags_for_submit_button
	);
}

/**
 * Returns paywall content blocks.
 *
 * @param bool|null $is_author_preview Optional flag when caller already determined author preview state.
 *
 * @return string
 */
function get_paywall_blocks( $is_author_preview = null ) {
	$is_author_preview = null === $is_author_preview ? should_show_author_paywall_preview() : (bool) $is_author_preview;
	$custom_paywall    = apply_filters( 'jetpack_custom_paywall_blocks', false );
	if ( ! empty( $custom_paywall ) ) {
		if ( $is_author_preview && is_string( $custom_paywall ) ) {
			return $custom_paywall . get_paywall_author_bypass_block();
		}
		return $custom_paywall;
	}

	if ( ! Request::is_frontend() ) { // emails
		return get_paywall_simple();
	}

	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
	$is_paid_post       = is_paid_post();
	$is_paid_subscriber = $is_author_preview ? false : Jetpack_Memberships::user_is_paid_subscriber();

	$access_heading = $is_paid_subscriber
		? esc_html__( 'Upgrade to continue reading', 'jetpack' )
		: esc_html__( 'Subscribe to continue reading', 'jetpack' );

	$subscribe_text = $is_paid_post
		// translators: %s is the name of the site.
		? (
			$is_paid_subscriber
				? esc_html__( 'Upgrade to get access to the rest of this post and other exclusive content.', 'jetpack' )
				: esc_html__( 'Become a paid subscriber to get access to the rest of this post and other exclusive content.', 'jetpack' )
		)
		// translators: %s is the name of the site.
		: esc_html__( 'Subscribe to get access to the rest of this post and other subscriber-only content.', 'jetpack' );

	$login_block = '';

	if ( $is_author_preview ) {
		$login_block = get_paywall_author_bypass_block();
	} elseif ( is_user_auth() ) {
		if ( ( new Host() )->is_wpcom_simple() ) {
			// We cannot use wpcom_logmein_redirect_url since it returns redirect URL when user is already logged in.
			$login_link           = add_query_arg(
				array(
					'redirect_to' => rawurlencode( get_current_url() ),
					'blog_id'     => get_current_blog_id(),
				),
				'https://wordpress.com/log-in/link'
			);
			$switch_accounts_link = wp_logout_url( $login_link );
			$login_block          = '<!-- wp:paragraph {"align":"center","style":{"typography":{"fontSize":"14px"}}} -->
<p class="has-text-align-center" style="font-size:14px">
	<a href="' . $switch_accounts_link . '">' . __( 'Switch accounts', 'jetpack' ) . '</a>
</p>
<!-- /wp:paragraph -->';
		}
	} else {
		add_action( 'wp_footer', __NAMESPACE__ . '\print_silent_subscriber_check' );

		$access_question = $is_paid_post ? esc_html__( 'Already a paid subscriber?', 'jetpack' ) : esc_html__( 'Already a subscriber?', 'jetpack' );
		$login_block     = '<!-- wp:group {"style":{"typography":{"fontSize":"14px"}},"layout":{"type":"flex","justifyContent":"center"}} -->
<div class="wp-block-group" style="font-size:14px">
	<!-- wp:jetpack/subscriber-login {"logInLabel":"' . $access_question . '"} /-->
</div>
<!-- /wp:group -->';
	}

	$lock_svg                   = plugins_url( 'images/lock-paywall.svg', JETPACK__PLUGIN_FILE );
	$subscriptions_preview_attr = $is_author_preview ? ',"isPaywallAuthorPreview":true' : '';

	return '
<!-- wp:group {"style":{"border":{"width":"1px","radius":"4px"},"spacing":{"padding":{"top":"32px","bottom":"32px","left":"32px","right":"32px"}}},"borderColor":"primary","className":"jetpack-subscribe-paywall","layout":{"type":"constrained","contentSize":"400px"}} -->
<div class="wp-block-group jetpack-subscribe-paywall has-border-color has-primary-border-color" style="border-width:1px;border-radius:4px;padding-top:32px;padding-right:32px;padding-bottom:32px;padding-left:32px">
<!-- wp:image {"align":"center","width":24,"height":24,"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image aligncenter size-large is-resized"><img src="' . $lock_svg . '" alt="" width="24" height="24"/></figure>
<!-- /wp:image -->

<!-- wp:heading {"textAlign":"center","style":{"typography":{"fontStyle":"normal","fontWeight":"600","fontSize":"24px"},"layout":{"selfStretch":"fit"}}} -->
<h2 class="wp-block-heading has-text-align-center" style="font-size:24px;font-style:normal;font-weight:600">' . $access_heading . '</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"center","style":{"typography":{"fontSize":"14px"},"spacing":{"margin":{"top":"10px","bottom":"10px"}}}} -->
<p class="has-text-align-center" style="margin-top:10px;margin-bottom:10px;font-size:14px">' . $subscribe_text . '</p>
<!-- /wp:paragraph -->

<!-- wp:jetpack/subscriptions {"borderRadius":50,"borderColor":"primary","className":"is-style-compact","isPaidSubscriber":' . ( $is_paid_subscriber ? 'true' : 'false' ) . $subscriptions_preview_attr . '} /-->
' . $login_block . '
</div>
<!-- /wp:group -->
';
}

/**
 * Returns true if user is auth for subscriptions check, otherwise returns false.
 *
 * @return bool
 */
function is_user_auth(): bool {
	if ( ( new Host() )->is_wpcom_simple() && is_user_logged_in() ) {
		return true;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}

	if ( is_jetpack_token_subscription_service_loaded() ) {
		if ( Jetpack_Token_Subscription_Service::has_token_from_cookie() ) {
			return true;
		}
	}
	return false;
}

/**
 * Prints a script that checks once a day whether a paywalled visitor already subscribes through WordPress.com.
 *
 * A custom domain can't see the WordPress.com login, so the script sends the visitor there and back (NL-267).
 *
 * @since 16.5
 */
function print_silent_subscriber_check() {
	// The visitor is on the way back from a check, so never send them round again.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks that the marker is present.
	if ( isset( $_GET['jp_sub_check'] ) ) {
		return;
	}

	/**
	 * Filters whether the paywall checks for a WordPress.com subscriber without a click.
	 *
	 * @since 16.5
	 *
	 * @param bool $enabled Whether to run the check. Default true.
	 */
	if ( ! apply_filters( 'jetpack_subscriptions_silent_subscriber_check', true ) ) {
		return;
	}

	$home = wp_parse_url( home_url( '/' ) );
	// WordPress.com only issues a silent token over https.
	if ( 'https' !== ( $home['scheme'] ?? '' ) ) {
		return;
	}
	$home_host = $home['host'] ?? '';

	if ( ( new Host() )->is_wpcom_simple() ) {
		// A *.wordpress.com address already shares the WordPress.com login.
		if ( str_ends_with( $home_host, '.wordpress.com' ) ) {
			return;
		}
		$site_id   = get_current_blog_id();
		$auth_base = '';
	} else {
		$site_id = (int) \Jetpack_Options::get_option( 'id' );
		$status  = new Status();
		// A staging copy or a site with a mismatched address would send visitors to the wrong host.
		if ( ! $site_id || $status->is_offline_mode() || $status->in_safe_mode() || Status::is_development_site() ) {
			return;
		}
		$auth_base = add_query_arg( 'silent', '1', rest_url( 'jetpack/v4/subscribers/auth' ) );
	}

	$config = array(
		'host'        => $home_host,
		'tokenCookie' => Abstract_Token_Subscription_Service::JWT_AUTH_TOKEN_COOKIE_NAME,
		'pauseCookie' => Abstract_Token_Subscription_Service::SILENT_SUBSCRIBER_CHECK_COOKIE,
		'jwtBase'     => add_query_arg(
			array(
				'site_id' => $site_id,
				'silent'  => '1',
			),
			Abstract_Token_Subscription_Service::REST_URL_ORIGIN . 'memberships/jwt/'
		),
		'authBase'    => $auth_base,
	);

	$script = <<<'JS'
( function ( c ) {
	try {
		if ( window.top !== window.self || document.prerendering || navigator.webdriver || location.hostname !== c.host ) {
			return;
		}
		if ( /bot|crawl|spider|slurp|facebookexternalhit|lighthouse|preview/i.test( navigator.userAgent ) ) {
			return;
		}
		var hasCookie = function ( name ) {
			return new RegExp( '(^|; )' + name + '=' ).test( document.cookie );
		};
		if ( hasCookie( c.tokenCookie ) || hasCookie( c.pauseCookie ) ) {
			return;
		}
		document.cookie = c.pauseCookie + '=1; max-age=86400; path=/; SameSite=Lax; secure';
		if ( ! hasCookie( c.pauseCookie ) ) {
			return;
		}
		var back = new URL( location.href );
		back.searchParams.set( 'jp_sub_check', '1' );
		var url = back.toString();
		if ( c.authBase ) {
			url = c.authBase + '&redirect_url=' + encodeURIComponent( url );
		}
		location.replace( c.jwtBase + '&redirect_url=' + encodeURIComponent( url ) );
	} catch ( e ) {}
} )( %s );
JS;

	wp_print_inline_script_tag( sprintf( $script, wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) ) );
}

/**
 * Removes the silent check's marker and token from the address bar after the visitor comes back.
 *
 * @since 16.5
 */
function print_silent_subscriber_check_cleanup() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks that the marker is present.
	if ( ! isset( $_GET['jp_sub_check'] ) ) {
		return;
	}

	$script = <<<'JS'
( function () {
	try {
		var u = new URL( location.href );
		u.searchParams.delete( 'jp_sub_check' );
		u.searchParams.delete( 'token' );
		history.replaceState( history.state, '', u.toString() );
	} catch ( e ) {}
} )();
JS;

	wp_print_inline_script_tag( $script );
}

/**
 * Returns `true` if the post is a paid post.
 */
function is_paid_post(): bool {
	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

	// Make sure Stripe is connected and the post is marked for paid subscribers.
	if ( Jetpack_Memberships::has_connected_account() && is_jetpack_token_subscription_service_loaded() ) {
		return Jetpack_Memberships::get_post_access_level() === Jetpack_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS;
	}

	return false;
}

/**
 * Returns true if the post is a subscribers post.
 */
function is_subscribers_post(): bool {
	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

	// Make sure Stripe is connected and the post is marked for paid subscribers.
	if ( Jetpack_Memberships::has_connected_account() && is_jetpack_token_subscription_service_loaded() ) {
		return Jetpack_Memberships::get_post_access_level() === Jetpack_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS;
	}

	return false;
}

/**
 * Returns paywall content blocks when email confirmation is pending
 *
 * @return string
 */
function get_paywall_blocks_subscribe_pending() {
	$subscribe_email = Jetpack_Memberships::get_current_user_email();

	/** This filter is documented in \Automattic\Jetpack\Forms\ContactForm\Contact_Form */
	if ( is_wpcom() || false !== apply_filters( 'jetpack_auto_fill_logged_in_user', false ) ) {
		$current_user = wp_get_current_user();
		if ( ! empty( $current_user->user_email ) ) {
			$subscribe_email = $current_user->user_email;
		}
	}

	$access_heading = esc_html__( 'Confirm your subscription to continue reading', 'jetpack' );

	/* translators: %s: email address */
	$subscribe_text = sprintf( esc_html__( 'Head to your inbox and confirm your email address %s.', 'jetpack' ), $subscribe_email );

	$lock_svg = plugins_url( 'images/lock-paywall.svg', JETPACK__PLUGIN_FILE );

	return '
<!-- wp:group {"style":{"border":{"width":"1px","radius":"4px"},"spacing":{"padding":{"top":"32px","bottom":"32px","left":"32px","right":"32px"}}},"borderColor":"primary","className":"jetpack-subscribe-paywall","layout":{"type":"constrained","contentSize":"400px"}} -->
<div class="wp-block-group jetpack-subscribe-paywall has-border-color has-primary-border-color" style="border-width:1px;border-radius:4px;padding-top:32px;padding-right:32px;padding-bottom:32px;padding-left:32px">
<!-- wp:image {"align":"center","width":24,"height":24,"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image aligncenter size-large is-resized"><img src="' . $lock_svg . '" alt="" width="24" height="24"/></figure>
<!-- /wp:image -->

<!-- wp:heading {"textAlign":"center","style":{"typography":{"fontStyle":"normal","fontWeight":"600","fontSize":"24px", "maxWidth":"initial"},"layout":{"selfStretch":"fit"}}} -->
<h2 class="wp-block-heading has-text-align-center" style="font-size:24px;font-style:normal;font-weight:600;max-width:initial">' . $access_heading . '</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"center","style":{"typography":{"fontSize":"14px"},"spacing":{"margin":{"top":"10px","bottom":"10px"}}}} -->
<p class="has-text-align-center" style="margin-top:10px;margin-bottom:10px;font-size:14px">' . $subscribe_text . '</p>
<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
';
}

/**
 * Return content for non frontend views like Reader, emails.
 */
function get_paywall_simple(): string {
	$is_paid_post        = is_paid_post();
	$is_subscribers_post = is_subscribers_post();
	$is_subscriber       = is_jetpack_memberships_loaded() && Jetpack_Memberships::is_current_user_subscribed();
	$paywall_heading     = esc_html__( 'Subscribe to keep reading', 'jetpack' );

	if ( $is_subscribers_post && ! $is_subscriber ) {
		$paywall_description = esc_html__( "It's a subscribers only post. Subscribe to get access to the rest of this post and other subscriber-only content.", 'jetpack' );
		$paywall_action_btn  = esc_html__( 'Subscribe', 'jetpack' );
	} elseif ( $is_paid_post && $is_subscriber ) {
		$paywall_description = esc_html__( "You're currently a free subscriber. Upgrade your subscription to get access to the rest of this post and other paid-subscriber only content.", 'jetpack' );
		$paywall_action_btn  = esc_html__( 'Upgrade subscription', 'jetpack' );
	} else {
		// - For paid post when the user is not a subscriber.
		// - Default for all other cases.
		$paywall_description = esc_html__( 'Become a paid subscriber to get access to the rest of this post and other exclusive content.', 'jetpack' );
		$paywall_action_btn  = esc_html__( 'Subscribe', 'jetpack' );
	}

	return '
<!-- wp:columns -->
<div class="wp-block-columns jetpack-paywall-simple" style="display: inline-block; width: 90%">
    <!-- wp:column -->
    <div class="wp-block-column" style="background-color: #F6F7F7; padding: 32px; 24px;">
        <!-- wp:heading -->
        <h2 class="has-text-align-center" style="margin: 0 0 12px; font-weight: 600;">' . $paywall_heading . '</h2>
        <!-- /wp:heading -->
        <!-- wp:paragraph -->
        <p class="has-text-align-center"
           style="text-align: center;
                  color: #50575E;
                  font-weight: 400;
                  font-size: 16px;
                  font-family: \'SF Pro Text\', sans-serif;
                  line-height: 28.8px;">
        ' . $paywall_description . '
        </p>
        <!-- /wp:paragraph -->
        <!-- wp:buttons -->
        <div class="wp-block-buttons" style="text-align: center;">
            <!-- wp:button -->
            <div class="wp-block-button" style="display: inline-block; margin: 10px 0; border-style: none; padding: 0;">
                <a href="' . esc_url( get_post_permalink() ) . '" class="wp-block-button__link wp-element-button"
                   data-wpcom-track data-tracks-link-desc="paywall-email-click"
                   style="display: inline-block;
                          padding: 12px 15px;
                          background-color: #3858e9;
                          color: #FFFFFF;
                          text-decoration: none;
                          border-radius: 5px;
                          font-family: \'SF Pro Display\', sans-serif;
                          font-weight: 500;
                          font-size: 16px;
                          text-align: center;">' . $paywall_action_btn . '</a>
            </div>
            <!-- /wp:button -->
        </div>
        <!-- /wp:buttons -->
    </div>
    <!-- /wp:column -->
</div>
<!-- /wp:columns -->
';
}

/**
 * Hide the Footnotes block from visitors who can't view the post, since add_paywall() only gates the content.
 *
 * @since 16.5.1
 *
 * @param string          $block_content Rendered Footnotes block.
 * @param array           $parsed_block  Parsed block.
 * @param \WP_Block|mixed $block         Block instance.
 * @return string
 */
function hide_gated_footnotes( $block_content, $parsed_block, $block ) {
	if ( '' === $block_content || ! $block instanceof \WP_Block || empty( $block->context['postId'] ) ) {
		return $block_content;
	}

	require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

	return Jetpack_Memberships::user_can_view_post( (int) $block->context['postId'] ) ? $block_content : '';
}
