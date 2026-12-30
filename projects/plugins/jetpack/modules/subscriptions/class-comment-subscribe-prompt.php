<?php
/**
 * Answers the comment form's hooks about offering a newsletter subscription to the commenter.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Modules\Subscriptions;

use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service;
use Automattic\Jetpack\Status\Host;
use Jetpack;
use Jetpack_Memberships;
use Jetpack_Options;
use WP_Post;

/**
 * Hooks for the subscribe prompt on the comment form.
 *
 * @since $$next-version$$
 */
class Comment_Subscribe_Prompt {

	/**
	 * The subscribe request the comment form sends, and how to read the `subscribe` result of its redirect.
	 *
	 * @param mixed $config Config from earlier callbacks.
	 * @param mixed $post   The post being commented on.
	 * @return mixed The config, or the input when the prompt does not apply.
	 */
	public static function get_prompt_config( $config, $post = null ) {
		if ( ! $post instanceof WP_Post || ! self::is_enabled() || ! self::is_promptable( $post ) ) {
			return $config;
		}

		return array(
			'knock'        => array(
				'fields' => array(
					'jetpack_subscriptions_widget' => '1',
					'sub-type'                     => 'jetpack-comments-modal',
					'_wpnonce'                     => wp_create_nonce( 'blogsub_subscribe_' . Jetpack_Options::get_option( 'id' ) ),
				),
			),
			'result_param' => 'subscribe',
			'results'      => array(
				'success' => 'check_inbox',
				'pending' => 'check_inbox',
				'already' => 'subscribed',
			),
		);
	}

	/**
	 * Whether the commenter already follows the site or awaits confirming a subscription.
	 *
	 * @param mixed $is_subscribed Answer from earlier callbacks.
	 * @return mixed
	 */
	public static function is_commenter_subscribed( $is_subscribed ) {
		require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
		if ( Jetpack_Memberships::is_current_user_subscribed() || Jetpack_Memberships::user_is_pending_subscriber() ) {
			return true;
		}

		return $is_subscribed;
	}

	/**
	 * Hook the two answers.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_filter( 'jetpack_comments_subscribe_prompt', array( self::class, 'get_prompt_config' ), 10, 2 );
		add_filter( 'jetpack_comments_commenter_is_subscribed', array( self::class, 'is_commenter_subscribed' ) );
	}

	/**
	 * Whether the site is connected and the prompt is on. It defaults on for Atomic and off elsewhere.
	 *
	 * @return bool
	 */
	private static function is_enabled() {
		return Jetpack::is_connection_ready()
			&& (bool) get_option( 'jetpack_verbum_subscription_modal', ( new Host() )->is_woa_site() );
	}

	/**
	 * Whether the post is a public, published post that anyone can read.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function is_promptable( WP_Post $post ) {
		if ( 'post' !== $post->post_type || 'publish' !== $post->post_status || post_password_required( $post ) ) {
			return false;
		}

		require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
		$access_level = get_post_meta( $post->ID, '_jetpack_newsletter_access', true );
		return empty( $access_level ) || Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY === $access_level;
	}
}

Comment_Subscribe_Prompt::register_hooks();
