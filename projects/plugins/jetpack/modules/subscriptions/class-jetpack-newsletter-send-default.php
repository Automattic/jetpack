<?php
/**
 * The per-post "don't email" flag and the site's "Email new posts to subscribers by default" setting.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Status\Host;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Owns the `_jetpack_dont_email_post_to_subs` post meta.
 *
 * Loaded by the Newsletter module and by the Subscriptions block, as the module doesn't run on WordPress.com Simple.
 */
class Jetpack_Newsletter_Send_Default {
	/**
	 * Post meta that stops a post from being emailed to subscribers.
	 */
	const META_KEY = '_jetpack_dont_email_post_to_subs';

	/**
	 * Registers the meta, its default and its sync. Safe to call more than once.
	 */
	public static function register() {
		register_post_meta(
			'post',
			self::META_KEY,
			array(
				'default'       => self::dont_email_by_default(),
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

		add_filter( 'jetpack_sync_post_meta_whitelist', array( __CLASS__, 'add_to_sync_whitelist' ) );

		// On WordPress.com, public-api and async jobs run `init` on their own blog, so the default registered
		// above isn't the site's. Priority 11 runs after core's filter_default_metadata().
		if ( ( new Host() )->is_wpcom_simple() ) {
			add_filter( 'default_post_metadata', array( __CLASS__, 'filter_default' ), 11, 4 );
		}
	}

	/**
	 * Whether the site leaves new posts out of subscriber emails unless told otherwise.
	 *
	 * @return bool
	 */
	public static function dont_email_by_default() {
		return ! get_option( 'wpcom_newsletter_send_default', true );
	}

	/**
	 * Whether a post is kept out of subscriber emails: its stored flag, else the site default.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_post_excluded( $post_id ) {
		if ( metadata_exists( 'post', $post_id, self::META_KEY ) ) {
			return (bool) get_post_meta( $post_id, self::META_KEY, true );
		}

		return self::dont_email_by_default();
	}

	/**
	 * Stores the site default on a post that has no flag of its own.
	 *
	 * Digests read only the stored flag, and storing it keeps a later change to the setting from reaching this post.
	 *
	 * @param WP_Post $post Post being published.
	 */
	public static function store_default_exclusion( $post ) {
		if ( 'post' !== $post->post_type || metadata_exists( 'post', $post->ID, self::META_KEY ) || ! self::dont_email_by_default() ) {
			return;
		}

		update_post_meta( $post->ID, self::META_KEY, 1 );
	}

	/**
	 * Syncs the flag to WordPress.com.
	 *
	 * @param array $allowed_meta Post meta keys that sync.
	 * @return array
	 */
	public static function add_to_sync_whitelist( $allowed_meta ) {
		$allowed_meta[] = self::META_KEY;
		return array_values( array_unique( $allowed_meta ) );
	}

	/**
	 * Defaults the flag of a post from the newsletter settings of the site the post is read on.
	 *
	 * @param mixed  $value     Default value so far.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key being read.
	 * @param bool   $single    Whether a single value was requested.
	 * @return mixed
	 */
	public static function filter_default( $value, $object_id, $meta_key, $single ) {
		if ( self::META_KEY !== $meta_key || 'post' !== get_post_type( $object_id ) ) {
			return $value;
		}

		$dont_email = self::dont_email_by_default();

		return $single ? $dont_email : array( $dont_email );
	}
}
