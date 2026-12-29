<?php
/**
 * Catalog of the triggers and actions Jetpack Flow can connect.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Integrations\Short_Links;
use Automattic\Jetpack\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Describes every trigger and action: its label, product, config fields, and whether it is usable on this site.
 */
class Catalog {

	/**
	 * Plugins a trigger or action can depend on, keyed by the slug used in `requires`.
	 *
	 * @return array<string,array{name:string,file:string}>
	 */
	public static function plugins() {
		return array(
			'jetpack'         => array(
				'name' => 'Jetpack',
				'file' => 'jetpack/jetpack.php',
			),
			'woocommerce'     => array(
				'name' => 'WooCommerce',
				'file' => 'woocommerce/woocommerce.php',
			),
			'mailpoet'        => array(
				'name' => 'MailPoet',
				'file' => 'mailpoet/mailpoet.php',
			),
			'akismet'         => array(
				'name' => 'Akismet',
				'file' => 'akismet/akismet.php',
			),
			'zero-bs-crm'     => array(
				'name' => 'Jetpack CRM',
				'file' => 'zero-bs-crm/ZeroBSCRM.php',
			),
			'jetpack-protect' => array(
				'name' => 'Jetpack Protect',
				'file' => 'jetpack-protect/jetpack-protect.php',
			),
			'sensei-lms'      => array(
				'name' => 'Sensei LMS',
				'file' => 'sensei-lms/sensei-lms.php',
			),
		);
	}

	/**
	 * The catalog entry of a trigger of a flow.
	 *
	 * @param string     $id       Trigger ID in the flow.
	 * @param array|null $triggers Result of triggers(), to look up several.
	 * @return array|null
	 */
	public static function trigger( $id, $triggers = null ) {
		return ( $triggers ?? self::triggers() )[ Triggers\Schedules::base( $id ) ] ?? null;
	}

	/**
	 * Values that triggers are known to give, whatever else a visitor or service adds.
	 *
	 * @param string[] $ids Trigger IDs in a flow.
	 * @return string[]
	 */
	public static function trigger_tokens( $ids ) {
		$triggers = self::triggers();
		return array_merge( Triggers\Normalizer::tokens(), ...array_map( static fn( $id ) => array_values( self::trigger( $id, $triggers )['tokens'] ?? array() ), array_values( $ids ) ) );
	}

	/**
	 * Trigger definitions keyed by ID.
	 *
	 * `hook` and `args` wire the trigger to a WordPress action. Triggers without one fire through
	 * `do_action( 'jetpack_flow_event', $id, $payload )`, the inbound events endpoint, or Engine internals.
	 *
	 * @return array<string,array>
	 */
	public static function triggers() {
		$jetpack_forms = class_exists( '\Automattic\Jetpack\Forms\ContactForm\Feedback' );
		$jetpack_news  = class_exists( 'Jetpack_Subscriptions' );
		$podcast       = class_exists( '\Automattic\Jetpack\Podcast\Feed\Customize_Feed' );
		$woo           = class_exists( 'WooCommerce' );
		$crm           = function_exists( 'zeroBSCRM_install_core' ) || defined( 'ZBS_ROOTFILE' );
		$akismet       = class_exists( 'Akismet' );
		$sensei        = class_exists( 'Sensei_Main' );

		$form_tokens  = array( 'name', 'email', 'message', 'form_title', 'entry_id', 'entry_url' );
		$order_tokens = array_merge( array( 'order_id' ), Triggers\Orders::VALUES );
		$page_tokens  = array( 'post_id', 'post_title', 'post_text', 'post_excerpt', 'post_url', 'edit_url', 'author_name', 'author_email' );
		$post_tokens  = array_merge( $page_tokens, array( 'categories', 'tags' ) );
		$spam_tokens  = array( 'comment_id', 'name', 'email', 'website', 'message', 'reply_to', 'post_id', 'post_title', 'post_url' );

		$sensei_tokens = array( 'user_id', 'name', 'email', 'course_title', 'course_url' );

		$triggers = array(
			'post_published'              => array(
				'label'       => __( 'New post published', 'jetpack-flow-pkg' ),
				'description' => __( 'A post is published, or only one in a certain category, with a certain tag or by a certain author.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'hook'        => 'wp_after_insert_post',
				'args'        => 4,
				'tokens'      => $post_tokens,
				'fields'      => Triggers\Post_Triggers::fields( 'post_published' ),
				'available'   => true,
			),
			'page_published'              => array(
				'label'       => __( 'New page published', 'jetpack-flow-pkg' ),
				'description' => __( 'A page is published, or only one by a certain author.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'hook'        => 'wp_after_insert_post',
				'args'        => 4,
				'tokens'      => $page_tokens,
				'fields'      => Triggers\Post_Triggers::fields( 'page_published' ),
				'available'   => true,
			),
			'post_type_published'         => array(
				'label'       => __( 'Custom post type published', 'jetpack-flow-pkg' ),
				'description' => __( 'Something that a plugin or theme adds is published, such as an event or a recipe. Can be limited to a category, tag or author.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'hook'        => 'wp_after_insert_post',
				'args'        => 4,
				'tokens'      => array_merge( array( 'post_type' ), $post_tokens ),
				'fields'      => Triggers\Post_Triggers::fields( 'post_type_published' ),
				'available'   => true,
			),
			'post_pending'                => array(
				'label'       => __( 'Post sent for review', 'jetpack-flow-pkg' ),
				'description' => __( 'Someone submits a post or page for review. {{post_type}} is post or page.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'hook'        => 'transition_post_status',
				'args'        => 3,
				'tokens'      => array_merge( array( 'post_type' ), $post_tokens ),
				'available'   => true,
			),
			'user_registered'             => array(
				'label'       => __( 'New user added', 'jetpack-flow-pkg' ),
				'description' => __( 'A new user account is created.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'hook'        => 'user_register',
				'args'        => 1,
				'tokens'      => array( 'user_id', 'name', 'email', 'username' ),
				'available'   => true,
			),
			Triggers\User_Logins::TRIGGER => array(
				'label'       => __( 'User logs in', 'jetpack-flow-pkg' ),
				'description' => __( 'Someone logs in to the site, or only someone with certain roles. {{device}} is their browser and system, and {{ip}} their internet address.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'hook'        => 'wp_login',
				'args'        => 2,
				'tokens'      => Triggers\User_Logins::TOKENS,
				'fields'      => Triggers\User_Logins::fields(),
				'available'   => true,
			),
			'plugin_update_available'     => array(
				'label'       => __( 'Plugin update available', 'jetpack-flow-pkg' ),
				'description' => __( 'WordPress finds a new version of an installed plugin.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'tokens'      => array( 'plugin', 'version' ),
				'available'   => true,
			),
			'wp_update_available'         => array(
				'label'       => __( 'WordPress update available', 'jetpack-flow-pkg' ),
				'description' => __( 'A new version of WordPress is available.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'tokens'      => array( 'version' ),
				'available'   => true,
			),
			'comment_posted'              => array(
				'label'       => __( 'New comment', 'jetpack-flow-pkg' ),
				'description' => __( 'A visitor leaves a comment, other than a product review. {{comment_status}} is approved, or pending when it waits for you.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'hook'        => 'comment_post',
				'args'        => 2,
				'tokens'      => array( 'comment_id', 'name', 'email', 'website', 'message', 'comment_status', 'reply_to', 'post_id', 'post_title', 'post_url' ),
				'available'   => true,
			),
			'inbound_event'               => array(
				'label'       => __( 'Webhook', 'jetpack-flow-pkg' ),
				'description' => __( 'Starts when another program sends a GET or POST request to a secret URL. The next steps can use every field you send.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'tokens'      => array( 'method' ),
				'available'   => true,
			),
			'form_submitted'              => array(
				'label'       => __( 'Form submitted', 'jetpack-flow-pkg' ),
				'description' => __( 'Someone submits a Jetpack Form. {{all_fields}} holds every question and answer.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'hook'        => 'grunion_after_feedback_post_inserted',
				'args'        => 4,
				'tokens'      => $form_tokens,
				'available'   => $jetpack_forms,
				'requires'    => 'jetpack',
			),
			'newsletter_subscribed'       => array(
				'label'       => __( 'New newsletter subscriber', 'jetpack-flow-pkg' ),
				'description' => __( 'A visitor subscribes through a Jetpack Subscribe form.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'hook'        => 'jetpack_subscriptions_form_submission',
				'args'        => 1,
				'tokens'      => array( 'email' ),
				'available'   => $jetpack_news,
				'requires'    => 'jetpack',
			),
			'podcast_episode_published'   => array(
				'label'       => __( 'New podcast episode published', 'jetpack-flow-pkg' ),
				'description' => __( 'A post is published in your Jetpack Podcast category.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'hook'        => 'transition_post_status',
				'args'        => 3,
				'tokens'      => $post_tokens,
				'available'   => $podcast,
				'requires'    => 'jetpack',
			),
			'site_down'                   => array(
				'label'       => __( 'Site goes down', 'jetpack-flow-pkg' ),
				'description' => __( 'An outside monitoring service reports downtime, by sending the event to the inbound URL shown on the dashboard. The site cannot notice this by itself.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'tokens'      => array( 'site_url', 'reason' ),
				'available'   => true,
				'inbound'     => true,
			),
			'form_spam_caught'            => array(
				'label'       => __( 'Form submission held for spam', 'jetpack-flow-pkg' ),
				'description' => __( 'Akismet flags a Jetpack Form submission as spam.', 'jetpack-flow-pkg' ),
				'product'     => 'akismet',
				'hook'        => 'grunion_after_feedback_post_inserted',
				'args'        => 4,
				'tokens'      => $form_tokens,
				'available'   => $akismet && $jetpack_forms,
				'requires'    => $akismet ? 'jetpack' : 'akismet',
			),
			'comment_spam_caught'         => array(
				'label'       => __( 'Comment held for spam', 'jetpack-flow-pkg' ),
				'description' => __( 'Akismet flags a comment as spam.', 'jetpack-flow-pkg' ),
				'product'     => 'akismet',
				'hook'        => 'comment_post',
				'args'        => 2,
				'priority'    => 20,
				'tokens'      => $spam_tokens,
				'available'   => $akismet,
				'requires'    => 'akismet',
			),
			'sensei_course_enrolled'      => array(
				'label'       => __( 'Learner enrolled in a course', 'jetpack-flow-pkg' ),
				'description' => __( 'A learner starts a Sensei course.', 'jetpack-flow-pkg' ),
				'product'     => 'sensei',
				'hook'        => 'sensei_user_course_start',
				'args'        => 2,
				'tokens'      => $sensei_tokens,
				'available'   => $sensei,
				'requires'    => 'sensei-lms',
			),
			'sensei_course_completed'     => array(
				'label'       => __( 'Learner completes a course', 'jetpack-flow-pkg' ),
				'description' => __( 'A learner finishes a Sensei course.', 'jetpack-flow-pkg' ),
				'product'     => 'sensei',
				'hook'        => 'sensei_user_course_end',
				'args'        => 2,
				'tokens'      => $sensei_tokens,
				'available'   => $sensei,
				'requires'    => 'sensei-lms',
			),
			'sensei_lesson_completed'     => array(
				'label'       => __( 'Learner completes a lesson', 'jetpack-flow-pkg' ),
				'description' => __( 'A learner finishes a Sensei lesson.', 'jetpack-flow-pkg' ),
				'product'     => 'sensei',
				'hook'        => 'sensei_user_lesson_end',
				'args'        => 2,
				'tokens'      => array( 'user_id', 'name', 'email', 'lesson_title', 'lesson_url' ),
				'available'   => $sensei,
				'requires'    => 'sensei-lms',
			),
			'payment_received'            => array(
				'label'       => __( 'Payment received', 'jetpack-flow-pkg' ),
				'description' => __( 'A WooCommerce payment completes.', 'jetpack-flow-pkg' ),
				'product'     => 'woocommerce',
				'hook'        => 'woocommerce_payment_complete',
				'args'        => 1,
				'tokens'      => $order_tokens,
				'available'   => $woo,
				'requires'    => 'woocommerce',
			),
			'woo_product_purchased'       => array(
				'label'       => __( 'Product purchased', 'jetpack-flow-pkg' ),
				'description' => __( 'A WooCommerce order is completed.', 'jetpack-flow-pkg' ),
				'product'     => 'woocommerce',
				'hook'        => 'woocommerce_order_status_completed',
				'args'        => 1,
				'tokens'      => $order_tokens,
				'available'   => $woo,
				'requires'    => 'woocommerce',
			),
			'woo_new_order'               => array(
				'label'       => __( 'New WooCommerce order', 'jetpack-flow-pkg' ),
				'description' => __( 'A WooCommerce order is placed.', 'jetpack-flow-pkg' ),
				'product'     => 'woocommerce',
				'hook'        => 'woocommerce_new_order',
				'args'        => 1,
				'tokens'      => $order_tokens,
				'available'   => $woo,
				'requires'    => 'woocommerce',
			),
			'product_published'           => array(
				'label'       => __( 'New product published', 'jetpack-flow-pkg' ),
				'description' => __( 'A WooCommerce product is published.', 'jetpack-flow-pkg' ),
				'product'     => 'woocommerce',
				'hook'        => 'transition_post_status',
				'args'        => 3,
				'tokens'      => array( 'product_id', 'product_name', 'product_text', 'price', 'currency', 'sku', 'categories', 'product_url', 'edit_url' ),
				'available'   => $woo,
				'requires'    => 'woocommerce',
			),
			'review_posted'               => array(
				'label'       => __( 'New product review', 'jetpack-flow-pkg' ),
				'description' => __( 'A customer reviews a WooCommerce product. {{rating}} is 1 to 5. {{comment_status}} is approved, or pending when it waits for you.', 'jetpack-flow-pkg' ),
				'product'     => 'woocommerce',
				'hook'        => 'comment_post',
				'args'        => 2,
				'tokens'      => array( 'comment_id', 'name', 'email', 'message', 'rating', 'comment_status', 'product_id', 'product_name', 'product_url' ),
				'available'   => $woo,
				'requires'    => 'woocommerce',
			),
			'crm_contact_created'         => array(
				'label'       => __( 'New CRM contact', 'jetpack-flow-pkg' ),
				'description' => __( 'A contact is added in Jetpack CRM.', 'jetpack-flow-pkg' ),
				'product'     => 'crm',
				'hook'        => 'zbs_new_customer',
				'args'        => 1,
				'tokens'      => array( 'contact_id', 'email', 'name' ),
				'available'   => $crm,
				'requires'    => 'zero-bs-crm',
			),
		);

		$triggers += Triggers\Schedules::catalog();
		$triggers += Triggers\Flow_Failures::catalog();
		$triggers += Triggers\Jetpack_Checks::catalog();
		$triggers += Triggers\Jetpack_Events::catalog();
		$triggers += Triggers\Jetpack_Payments::catalog();
		$triggers += Connections\Integrations::triggers();
		// Their values mean what Values says. Other plugins and services may use the same names for something else.
		$triggers  = array_map( static fn( $trigger ) => $trigger + array( 'described' => true ), $triggers );
		$triggers += Triggers\Custom_Triggers::catalog();
		$triggers += Connections\Custom_Services::triggers();

		/**
		 * Filters the Flow trigger catalog.
		 *
		 * @since $$next-version$$
		 *
		 * @param array $triggers Trigger definitions keyed by ID.
		 */
		$triggers = apply_filters( 'jetpack_flow_triggers', $triggers );
		foreach ( $triggers as $id => $trigger ) {
			$tokens = $trigger['tokens'] ?? array();
			$at     = array_search( 'name', $tokens, true );
			// Normalizer works these out for any trigger.
			if ( false !== $at ) {
				array_splice( $tokens, $at + 1, 0, array( 'first_name', 'last_name' ) );
			}
			$triggers[ $id ]['tokens'] = array_values( array_unique( array_merge( $tokens, array( 'all_fields' ) ) ) );
		}
		return $triggers;
	}

	/**
	 * Whether a Jetpack feature can be used, as the keys of a trigger.
	 *
	 * @param string $class  Class that shows its code is on the site.
	 * @param string $module Module that has to be on, if any.
	 * @param string $needs  What to turn on, for the message "X needs …".
	 * @return array
	 */
	public static function jetpack_feature( $class, $module = '', $needs = '' ) {
		if ( ! class_exists( $class ) ) {
			return array(
				'available' => false,
				'requires'  => 'jetpack',
			);
		}
		if ( '' === $module || ( new Modules() )->is_active( $module ) ) {
			return array( 'available' => true );
		}
		return array(
			'available' => false,
			'needs'     => $needs,
		);
	}

	/**
	 * Other words people may search for, by trigger or action ID. Words of the label need no repeating.
	 *
	 * @return array<string,string>
	 */
	private static function keywords() {
		$time = __( 'cron, schedule, timer, recurring, repeat, interval, clock, calendar', 'jetpack-flow-pkg' );
		$chat = __( 'chat, dm, notify, notification, alert', 'jetpack-flow-pkg' );
		return array(
			'schedule_hourly'              => $time . ', ' . __( 'hourly', 'jetpack-flow-pkg' ),
			'schedule_daily'               => $time . ', ' . __( 'daily, midnight, nightly, morning', 'jetpack-flow-pkg' ),
			'schedule_weekly'              => $time . ', ' . __( 'weekly, weekday, monday, biweekly, fortnightly, every other week, every two weeks', 'jetpack-flow-pkg' ),
			'schedule_custom'              => $time . ', ' . __( 'date, month, monthly, yearly, annual, birthday, weekday', 'jetpack-flow-pkg' ),
			'inbound_event'                => __( 'api, http, url, callback, incoming, external', 'jetpack-flow-pkg' ),
			'post_published'               => __( 'blog, article, content', 'jetpack-flow-pkg' ),
			'post_pending'                 => __( 'approval, moderation, draft, editorial', 'jetpack-flow-pkg' ),
			'user_registered'              => __( 'signup, sign up, register, registration, member, account', 'jetpack-flow-pkg' ),
			Triggers\User_Logins::TRIGGER  => __( 'login, log in, sign in, signin, security, new device, session, account', 'jetpack-flow-pkg' ),
			'comment_posted'               => __( 'reply, discussion, feedback', 'jetpack-flow-pkg' ),
			'form_submitted'               => __( 'contact, lead, enquiry, inquiry, response, survey, form submission, submit, message received', 'jetpack-flow-pkg' ),
			'newsletter_subscribed'        => __( 'email, mailing list, follower, signup', 'jetpack-flow-pkg' ),
			'flow_failed'                  => __( 'error, fails, failed, broken, problem, went wrong, alert', 'jetpack-flow-pkg' ),
			'site_down'                    => __( 'offline, outage, downtime, uptime, monitor', 'jetpack-flow-pkg' ),
			'site_recovered'               => __( 'offline, outage, downtime, uptime, monitor, back up, recovered', 'jetpack-flow-pkg' ),
			'payment_received'             => __( 'sale, money, checkout, paid, order', 'jetpack-flow-pkg' ),
			'woo_product_purchased'        => __( 'sale, bought, order, checkout', 'jetpack-flow-pkg' ),
			'woo_new_order'                => __( 'sale, purchase, checkout, shop, store', 'jetpack-flow-pkg' ),
			'review_posted'                => __( 'rating, stars, feedback', 'jetpack-flow-pkg' ),
			'jetpack_threat_found'         => __( 'malware, virus, hacked, vulnerability, scan, protect', 'jetpack-flow-pkg' ),
			'jetpack_backup_failed'        => __( 'restore, vaultpress', 'jetpack-flow-pkg' ),
			'stats_spike'                  => __( 'views, visitors, visits, viral, analytics', 'jetpack-flow-pkg' ),
			'jetpack_post_shared'          => __( 'publicize, facebook, linkedin, instagram', 'jetpack-flow-pkg' ),
			'jetpack_share_failed'         => __( 'publicize, facebook, linkedin, instagram, error', 'jetpack-flow-pkg' ),
			'jetpack_login_blocked'        => __( 'brute force, attack, security, sign in, password', 'jetpack-flow-pkg' ),
			'jetpack_payment_received'     => __( 'sale, money, checkout, paid, stripe', 'jetpack-flow-pkg' ),
			'jetpack_donation_received'    => __( 'tip, support, money, stripe', 'jetpack-flow-pkg' ),
			'jetpack_subscription_started' => __( 'member, membership, plan, recurring payment', 'jetpack-flow-pkg' ),
			'jetpack_subscription_ended'   => __( 'cancel, churn, expired, member, membership', 'jetpack-flow-pkg' ),
			'email_user'                   => __( 'mail, send, send email, send an email, email me, notify, notify me, notification, alert, tell', 'jetpack-flow-pkg' ),
			'add_media'                    => __( 'image, photo, upload, file', 'jetpack-flow-pkg' ),
			'webhook'                      => __( 'api, http, request, integration', 'jetpack-flow-pkg' ),
			'post_to_url'                  => __( 'api, http, request, webhook', 'jetpack-flow-pkg' ),
			'decide'                       => __( 'classify, route, judge, score, sort, if, condition, branch', 'jetpack-flow-pkg' ),
			'continue_if'                  => __( 'filter, stop, condition, rule', 'jetpack-flow-pkg' ),
			'wait'                         => __( 'delay, pause, later, sleep, timer, after days, reminder, follow up', 'jetpack-flow-pkg' ),
			'woo_create_coupon'            => __( 'discount, voucher, promo code, sale', 'jetpack-flow-pkg' ),
			'reply_to_comment'             => __( 'answer, respond, feedback', 'jetpack-flow-pkg' ),
			'update_form_response'         => __( 'submission, entry, feedback, spam, delete', 'jetpack-flow-pkg' ),
			'protect_start_scan'           => __( 'malware, virus, threat, vulnerability', 'jetpack-flow-pkg' ),
			'ai_summarize'                 => __( 'summary, summarise, report, digest, recap, overview, weekly', 'jetpack-flow-pkg' ),
			'ai_sentiment'                 => __( 'mood, feeling, tone, positive, negative, happy, angry, analyse', 'jetpack-flow-pkg' ),
			'ai_urgency'                   => __( 'urgent, priority, important, emergency, triage, asap, severity', 'jetpack-flow-pkg' ),
			'count'                        => __( 'number, how many, total, stats', 'jetpack-flow-pkg' ),
			'collect_items'                => __( 'find, get, fetch, query, list, posts, pages, comments, reviews, products, form responses, subscribers, period, past week', 'jetpack-flow-pkg' ),
			Post_Picker::ACTION            => __( 'choose, select, random, shuffle, rotate, evergreen, old posts, archive, queue, reshare, share again, repost', 'jetpack-flow-pkg' ),
			Short_Links::ACTION            => __( 'short link, shortlink, shortener, wp.me, link, address, sms', 'jetpack-flow-pkg' ),
			'akismet_check'                => __( 'spam', 'jetpack-flow-pkg' ),
			'whatsapp_send_template'       => $chat,
			'whatsapp_send_message'        => $chat,
			'telegram_send_message'        => $chat,
			'messenger_send_message'       => $chat . ', facebook',
			'instagram_send_message'       => $chat,
			'slack_send_message'           => $chat,
			'twilio_send_sms'              => 'twilio, ' . __( 'text message, phone, notify, notification, alert', 'jetpack-flow-pkg' ),
			'social_share'                 => __( 'publicize, facebook, linkedin, instagram', 'jetpack-flow-pkg' ),
			'post_type_published'          => 'CPT, ' . implode( ', ', array_column( Triggers\Post_Triggers::post_types(), 'label' ) ),
			'page_published'               => __( 'content, landing page, publish page', 'jetpack-flow-pkg' ),
			'plugin_update_available'      => __( 'upgrade, new version, outdated, maintenance', 'jetpack-flow-pkg' ),
			'wp_update_available'          => __( 'upgrade, new version, core update, outdated, maintenance', 'jetpack-flow-pkg' ),
			'podcast_episode_published'    => __( 'show, audio, publish episode', 'jetpack-flow-pkg' ),
			'form_spam_caught'             => __( 'contact, junk, akismet, blocked, form submitted, submission', 'jetpack-flow-pkg' ),
			'comment_spam_caught'          => __( 'junk, akismet, blocked, discussion', 'jetpack-flow-pkg' ),
			'sensei_course_enrolled'       => __( 'student, class, lms, enrolment, enrollment, signup, sensei', 'jetpack-flow-pkg' ),
			'sensei_course_completed'      => __( 'student, class, lms, graduate, finish, certificate, sensei', 'jetpack-flow-pkg' ),
			'sensei_lesson_completed'      => __( 'student, class, lms, finish, sensei', 'jetpack-flow-pkg' ),
			'product_published'            => __( 'shop, store, item, launch, publish product', 'jetpack-flow-pkg' ),
			'crm_contact_created'          => __( 'customer, lead, client, person', 'jetpack-flow-pkg' ),
			'create_draft'                 => __( 'write, blog, article, new post, publish', 'jetpack-flow-pkg' ),
			'create_draft_page'            => __( 'write, landing page, new page', 'jetpack-flow-pkg' ),
			'create_user'                  => __( 'register, account, member, add user', 'jetpack-flow-pkg' ),
			'newsletter_subscribe'         => __( 'subscribe, email, mailing list, follower, sign up', 'jetpack-flow-pkg' ),
			'podcast_create_episode'       => __( 'show, audio, publish, new episode', 'jetpack-flow-pkg' ),
			'woo_add_order_note'           => __( 'comment, shop, store', 'jetpack-flow-pkg' ),
			'woo_create_product'           => __( 'shop, store, item, add product, new product', 'jetpack-flow-pkg' ),
			'sensei_enrol_learner'         => __( 'student, class, lms, enroll, add learner', 'jetpack-flow-pkg' ),
			'sensei_create_course'         => __( 'class, lms, lesson, new course', 'jetpack-flow-pkg' ),
			'ai_generate_text'             => __( 'generate, draft, compose, rewrite, translate', 'jetpack-flow-pkg' ),
			'ai_generate_image'            => __( 'picture, photo, illustration, create image, draw', 'jetpack-flow-pkg' ),
			'mailpoet_subscribe'           => __( 'subscribe, newsletter, mailing list, subscriber, email', 'jetpack-flow-pkg' ),
			'crm_add_contact'              => __( 'customer, lead, client, person, create contact', 'jetpack-flow-pkg' ),
			'google_sheet'                 => __( 'spreadsheet, excel, table, drive', 'jetpack-flow-pkg' ),
		);
	}

	/**
	 * AI providers connected on the Connectors page, keyed by provider ID.
	 *
	 * @return array<string,string>
	 */
	public static function ai_providers() {
		$providers = array();

		if ( function_exists( 'wp_get_connectors' ) ) {
			foreach ( (array) wp_get_connectors() as $id => $connector ) {
				if ( 'ai_provider' === ( $connector['type'] ?? '' ) ) {
					$providers[ (string) $id ] = (string) ( $connector['name'] ?? $id );
				}
			}
		}

		// Core lists connectors whose plugin is not installed, so keep only what the AI client can use.
		if ( $providers && class_exists( '\WordPress\AiClient\AiClient' ) ) {
			try {
				$registry = \WordPress\AiClient\AiClient::defaultRegistry();
				foreach ( array_keys( $providers ) as $id ) {
					if ( ! $registry->hasProvider( $id ) || ! $registry->isProviderConfigured( $id ) ) {
						unset( $providers[ $id ] );
					}
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Show every connector if the registry cannot be queried.
			}
		}

		return $providers;
	}

	/**
	 * Whether the site has a general AI to ask.
	 *
	 * @return bool
	 */
	public static function is_ai_ready() {
		return function_exists( 'wp_ai_client_prompt' ) && ( self::ai_providers() || ! function_exists( 'wp_get_connectors' ) );
	}

	/**
	 * Action definitions keyed by ID.
	 *
	 * @return array<string,array>
	 */
	public static function actions() {
		$text = static function ( $name, $label, $required = false, $type = 'text', $extra = array() ) {
			return array_merge(
				array(
					'name'     => $name,
					'label'    => $label,
					'type'     => $type,
					'required' => $required,
				),
				$extra
			);
		};
		$opts = static function ( $pairs ) {
			$out = array();
			foreach ( $pairs as $value => $label ) {
				$out[] = array(
					'value' => (string) $value,
					'label' => $label,
				);
			}
			return $out;
		};

		$http_formats = $opts(
			array(
				'json'       => 'JSON',
				'urlencoded' => 'URL-encoded',
			)
		);

		$address = array(
			'default' => '{{email}}',
			'target'  => true,
		);
		$names   = array(
			$text( 'first_name', __( 'First name', 'jetpack-flow-pkg' ), false, 'text', array( 'default' => '{{first_name}}' ) ),
			$text( 'last_name', __( 'Last name', 'jetpack-flow-pkg' ), false, 'text', array( 'default' => '{{last_name}}' ) ),
		);

		// An analysis reads one collection, or any text with tokens in it.
		$reads  = $text(
			'content',
			__( 'What to read', 'jetpack-flow-pkg' ),
			true,
			'textarea',
			array(
				'default' => '{{all_fields}}',
				'reads'   => true,
				'format'  => 'text with tokens, or {{collected_items}} alone for the items of a collect_items step',
				'help'    => __( 'Use {{collected_items}} to read what a "Collect items" step found.', 'jetpack-flow-pkg' ),
			)
		);
		$custom = array( 'source' => 'custom' );

		$own_id = static function ( $token ) {
			return array(
				'default' => '{{' . $token . '}}',
				'target'  => true,
			);
		};
		$woo    = class_exists( 'WooCommerce' );

		$sensei_courses = array();
		if ( class_exists( 'Sensei_Main' ) ) {
			foreach ( get_posts(
				array(
					'post_type'   => 'course',
					'post_status' => 'publish',
					'numberposts' => 100,
					'orderby'     => 'title',
					'order'       => 'ASC',
				)
			) as $course ) {
				$sensei_courses[ $course->ID ] = $course->post_title;
			}
		}

		$ai_providers = self::ai_providers();
		$ai_ready     = self::is_ai_ready();
		$provider     = $text(
			'provider',
			__( 'AI provider', 'jetpack-flow-pkg' ),
			false,
			'select',
			array(
				'default' => '',
				'options' => $opts( array( '' => __( 'Automatic', 'jetpack-flow-pkg' ) ) + $ai_providers ),
			)
		);

		$actions = array(
			'email_user'             => array(
				'label'       => __( 'Email a user', 'jetpack-flow-pkg' ),
				'description' => __( 'Send an email to any user on this site, a role, or an address.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text(
						'recipient_type',
						__( 'Send to', 'jetpack-flow-pkg' ),
						true,
						'select',
						array(
							'default' => 'user',
							'options' => $opts(
								array(
									'user'          => __( 'A specific user', 'jetpack-flow-pkg' ),
									'role'          => __( 'Everyone with a role', 'jetpack-flow-pkg' ),
									'trigger_email' => __( 'The email from the trigger', 'jetpack-flow-pkg' ),
									'email'         => __( 'An email address', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
					$text(
						'user_id',
						__( 'User', 'jetpack-flow-pkg' ),
						false,
						'user',
						array(
							'showIf'   => array( 'recipient_type' => 'user' ),
							'question' => __( 'Who should get the email?', 'jetpack-flow-pkg' ),
						)
					),
					$text(
						'role',
						__( 'Role', 'jetpack-flow-pkg' ),
						false,
						'role',
						array(
							'showIf'  => array( 'recipient_type' => 'role' ),
							'default' => 'administrator',
						)
					),
					$text(
						'email',
						__( 'Email address', 'jetpack-flow-pkg' ),
						false,
						'email',
						array(
							'showIf'   => array( 'recipient_type' => 'email' ),
							'target'   => true,
							'question' => __( 'To which address should the email be sent?', 'jetpack-flow-pkg' ),
						)
					),
					$text( 'subject', __( 'Subject', 'jetpack-flow-pkg' ), true ),
					$text( 'message', __( 'Message', 'jetpack-flow-pkg' ), true, 'textarea' ),
				),
				'available'   => true,
			),
			'create_draft'           => array(
				'label'       => __( 'Create a draft post', 'jetpack-flow-pkg' ),
				'description' => __( 'Save a draft post with the trigger data.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text( 'title', __( 'Title', 'jetpack-flow-pkg' ), true ),
					$text( 'content', __( 'Content', 'jetpack-flow-pkg' ), false, 'textarea' ),
				),
				'outputs'     => array( 'draft_id', 'draft_url' ),
				'available'   => true,
			),
			'create_draft_page'      => array(
				'label'       => __( 'Create a draft page', 'jetpack-flow-pkg' ),
				'description' => __( 'Save a draft page with the trigger data.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text( 'title', __( 'Title', 'jetpack-flow-pkg' ), true ),
					$text( 'content', __( 'Content', 'jetpack-flow-pkg' ), false, 'textarea' ),
				),
				'outputs'     => array( 'draft_id', 'draft_url' ),
				'available'   => true,
			),
			'add_media'              => array(
				'label'       => __( 'Add new media', 'jetpack-flow-pkg' ),
				'description' => __( 'Download a file from a URL into the media library.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text( 'url', __( 'File URL', 'jetpack-flow-pkg' ), true, 'url', array( 'target' => true ) ),
					$text( 'title', __( 'Title', 'jetpack-flow-pkg' ) ),
				),
				'available'   => true,
			),
			'webhook'                => array(
				'label'       => __( 'Send a webhook', 'jetpack-flow-pkg' ),
				'description' => __( 'Send the trigger data to any HTTPS URL.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text(
						'url',
						__( 'HTTPS URL', 'jetpack-flow-pkg' ),
						true,
						'url',
						array(
							'target'   => true,
							'https'    => true,
							'question' => __( 'To which web address should the data be sent?', 'jetpack-flow-pkg' ),
						)
					),
					$text(
						'method',
						__( 'Method', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => 'POST',
							'options' => $opts(
								array(
									'POST' => 'POST',
									'PUT'  => 'PUT',
									'GET'  => 'GET',
								)
							),
						)
					),
					$text(
						'format',
						__( 'Format', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => 'json',
							'options' => $http_formats,
						)
					),
				),
				'available'   => true,
			),
			'post_to_url'            => array(
				'label'       => __( 'POST to a URL', 'jetpack-flow-pkg' ),
				'description' => __( 'POST the trigger data to any HTTPS URL.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text(
						'url',
						__( 'HTTPS URL', 'jetpack-flow-pkg' ),
						true,
						'url',
						array(
							'target'   => true,
							'https'    => true,
							'question' => __( 'To which web address should the data be sent?', 'jetpack-flow-pkg' ),
						)
					),
					$text(
						'format',
						__( 'Format', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => 'json',
							'options' => $http_formats,
						)
					),
				),
				'available'   => true,
			),
			'newsletter_subscribe'   => array(
				'label'       => __( 'Add Jetpack newsletter subscriber', 'jetpack-flow-pkg' ),
				'description' => __( 'Subscribe an email address to your Jetpack newsletter.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'fields'      => array(
					$text( 'email', __( 'Email', 'jetpack-flow-pkg' ), true, 'text', $address ),
				),
				'available'   => class_exists( 'Jetpack_Subscriptions' ),
				'requires'    => 'jetpack',
			),
			'podcast_create_episode' => array(
				'label'       => __( 'Create a podcast episode', 'jetpack-flow-pkg' ),
				'description' => __( 'Add an episode to your Jetpack Podcast, with an optional audio file.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'fields'      => array(
					$text( 'title', __( 'Episode title', 'jetpack-flow-pkg' ), true ),
					$text( 'description', __( 'Show notes', 'jetpack-flow-pkg' ), false, 'textarea' ),
					$text( 'audio_url', __( 'Audio file URL', 'jetpack-flow-pkg' ), false, 'url', array( 'target' => true ) ),
					$text(
						'status',
						__( 'Status', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => 'draft',
							'options' => $opts(
								array(
									'draft'   => __( 'Draft', 'jetpack-flow-pkg' ),
									'publish' => __( 'Publish', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
				),
				'available'   => class_exists( '\Automattic\Jetpack\Podcast\Feed\Customize_Feed' ),
				'requires'    => 'jetpack',
			),
			'woo_add_order_note'     => array(
				'label'       => __( 'Add a note to an order', 'jetpack-flow-pkg' ),
				'description' => __( 'Add a private note to a WooCommerce order, or one that is emailed to the customer.', 'jetpack-flow-pkg' ),
				'product'     => 'woocommerce',
				'fields'      => array(
					$text( 'order_id', __( 'Order number', 'jetpack-flow-pkg' ), true, 'text', $own_id( 'order_id' ) ),
					$text( 'note', __( 'Note', 'jetpack-flow-pkg' ), true, 'textarea' ),
					$text(
						'audience',
						__( 'Who sees it', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => 'private',
							'options' => $opts(
								array(
									'private'  => __( 'Only your team', 'jetpack-flow-pkg' ),
									'customer' => __( 'The customer, by email', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
				),
				'available'   => $woo,
				'requires'    => 'woocommerce',
			),
			'woo_create_coupon'      => array(
				'label'       => __( 'Create a coupon', 'jetpack-flow-pkg' ),
				'description' => __( 'Create a WooCommerce coupon with a random code. Use {{coupon_code}} in the next step.', 'jetpack-flow-pkg' ),
				'product'     => 'woocommerce',
				'fields'      => array(
					$text(
						'discount_type',
						__( 'Discount', 'jetpack-flow-pkg' ),
						true,
						'select',
						array(
							'default' => 'percent',
							'options' => $opts(
								array(
									'percent'    => __( 'Percentage', 'jetpack-flow-pkg' ),
									'fixed_cart' => __( 'Fixed amount', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
					$text( 'amount', __( 'Amount', 'jetpack-flow-pkg' ), true, 'text', array( 'fixed' => true ) ),
					$text( 'email', __( 'Only for this email address', 'jetpack-flow-pkg' ), false, 'text', $address ),
					$text(
						'days',
						__( 'Days it is valid', 'jetpack-flow-pkg' ),
						false,
						'text',
						array(
							'default' => '30',
							'fixed'   => true,
							'help'    => __( 'Leave empty for no end date.', 'jetpack-flow-pkg' ),
						)
					),
					$text(
						'usage_limit',
						__( 'Times it can be used', 'jetpack-flow-pkg' ),
						true,
						'text',
						array(
							'default' => '1',
							'fixed'   => true,
							'help'    => __( '0 means no limit.', 'jetpack-flow-pkg' ),
						)
					),
				),
				'outputs'     => array( 'coupon_code' ),
				'available'   => $woo,
				'requires'    => 'woocommerce',
			),
			'woo_create_product'     => array(
				'label'       => __( 'Create a draft product', 'jetpack-flow-pkg' ),
				'description' => __( 'Save a draft WooCommerce product to review and publish.', 'jetpack-flow-pkg' ),
				'product'     => 'woocommerce',
				'fields'      => array(
					$text( 'name', __( 'Name', 'jetpack-flow-pkg' ), true ),
					$text( 'description', __( 'Description', 'jetpack-flow-pkg' ), false, 'textarea' ),
					$text( 'price', __( 'Price', 'jetpack-flow-pkg' ) ),
				),
				'outputs'     => array( 'draft_id', 'draft_url' ),
				'available'   => $woo,
				'requires'    => 'woocommerce',
			),
			'reply_to_comment'       => array(
				'label'       => __( 'Reply to a comment or review', 'jetpack-flow-pkg' ),
				'description' => __( 'Reply in your name to a comment or a WooCommerce product review.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text( 'comment_id', __( 'Comment ID', 'jetpack-flow-pkg' ), true, 'text', $own_id( 'comment_id' ) ),
					$text( 'content', __( 'Reply', 'jetpack-flow-pkg' ), true, 'textarea' ),
					$text(
						'status',
						__( 'Status', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => 'hold',
							'options' => $opts(
								array(
									'hold'    => __( 'Wait for approval', 'jetpack-flow-pkg' ),
									'publish' => __( 'Publish', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
				),
				'available'   => true,
			),
			'update_form_response'   => array(
				'label'       => __( 'Update a form response', 'jetpack-flow-pkg' ),
				'description' => __( 'Mark a Jetpack Forms response as read or spam, or move it to the trash.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'fields'      => array(
					$text( 'entry_id', __( 'Response ID', 'jetpack-flow-pkg' ), true, 'text', $own_id( 'entry_id' ) ),
					$text(
						'change',
						__( 'Change', 'jetpack-flow-pkg' ),
						true,
						'select',
						array(
							'default' => 'read',
							'options' => $opts(
								array(
									'read'  => __( 'Mark as read', 'jetpack-flow-pkg' ),
									'spam'  => __( 'Mark as spam', 'jetpack-flow-pkg' ),
									'trash' => __( 'Move to trash', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
				),
				'available'   => class_exists( '\Automattic\Jetpack\Forms\ContactForm\Feedback' ),
				'requires'    => 'jetpack',
			),
			'protect_start_scan'     => array(
				'label'       => __( 'Start a security scan', 'jetpack-flow-pkg' ),
				'description' => __( 'Scan the site for malware with Jetpack Protect. Needs a Jetpack Scan plan.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'fields'      => array(),
				'available'   => Integrations\Site_Actions::can_scan(),
				'requires'    => 'jetpack-protect',
			),
			'sensei_enrol_learner'   => array(
				'label'       => __( 'Enrol a learner in a Sensei course', 'jetpack-flow-pkg' ),
				'description' => __( 'Start an existing user on a Sensei course.', 'jetpack-flow-pkg' ),
				'product'     => 'sensei',
				'fields'      => array(
					$text( 'email', __( 'Learner email', 'jetpack-flow-pkg' ), true, 'text', $address ),
					$text(
						'course_id',
						__( 'Course', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => '',
							'options' => $opts( array( '' => __( 'The course from the trigger', 'jetpack-flow-pkg' ) ) + $sensei_courses ),
						)
					),
				),
				'available'   => class_exists( 'Sensei_Main' ),
				'requires'    => 'sensei-lms',
			),
			'sensei_create_course'   => array(
				'label'       => __( 'Create a draft Sensei course', 'jetpack-flow-pkg' ),
				'description' => __( 'Save a draft course with the trigger data.', 'jetpack-flow-pkg' ),
				'product'     => 'sensei',
				'fields'      => array(
					$text( 'title', __( 'Title', 'jetpack-flow-pkg' ), true ),
					$text( 'content', __( 'Description', 'jetpack-flow-pkg' ), false, 'textarea' ),
				),
				'available'   => class_exists( 'Sensei_Main' ),
				'requires'    => 'sensei-lms',
			),
			'decide'                 => array(
				'label'       => __( 'Decide with AI', 'jetpack-flow-pkg' ),
				'description' => __( 'Answer questions about some text: how likely something is, which option fits, or a score. The conditions of later steps can use the answers.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text( 'content', __( 'Text to judge', 'jetpack-flow-pkg' ), true, 'textarea', array( 'default' => '{{all_fields}}' ) ),
					$text( 'questions', __( 'Questions', 'jetpack-flow-pkg' ), true, 'questions', array( 'format' => Decisions\Question::GUIDE ) ),
				),
				'available'   => '' !== Decisions\Decision_Service::provider(),
			),
			'continue_if'            => array(
				'label'       => __( 'Continue only if', 'jetpack-flow-pkg' ),
				'description' => __( 'End the flow here unless the conditions of this step are met.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(),
				'available'   => true,
			),
			'wait'                   => array(
				'label'       => __( 'Wait', 'jetpack-flow-pkg' ),
				'description' => __( 'Pause the flow, then go on with the next step, for example to follow up a week later.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text(
						'amount',
						__( 'How long', 'jetpack-flow-pkg' ),
						true,
						'number',
						array(
							'default' => '1',
							'fixed'   => true,
							'min'     => 1,
							'max'     => 365,
							'format'  => 'whole number from 1 to 365',
						)
					),
					$text(
						'unit',
						__( 'Unit', 'jetpack-flow-pkg' ),
						true,
						'select',
						array(
							'default' => 'days',
							'options' => $opts(
								array(
									'minutes' => __( 'Minutes', 'jetpack-flow-pkg' ),
									'hours'   => __( 'Hours', 'jetpack-flow-pkg' ),
									'days'    => __( 'Days', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
				),
				'available'   => true,
			),
			'collect_items'          => array(
				'label'       => __( 'Collect items', 'jetpack-flow-pkg' ),
				'description' => __( 'Collect form responses, comments, posts, subscribers and more from a period. Use {{collected_items}} and {{count}} in the next steps.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text(
						'source',
						__( 'What to collect', 'jetpack-flow-pkg' ),
						true,
						'select',
						array(
							'default' => (string) key( Items::sources() ),
							'options' => $opts( Items::sources() ),
						)
					),
					$text(
						'description',
						__( 'Description', 'jetpack-flow-pkg' ),
						false,
						'textarea',
						array(
							'fixed'    => true,
							'optional' => true,
							'finds'    => true,
							'format'   => 'what is collected, in words; only for people to read later',
							'help'     => __( 'Say what to collect and from which plugin.', 'jetpack-flow-pkg' ),
							'showIf'   => array( 'source' => array( 'custom', 'table' ) ),
						)
					),
					$text(
						'query',
						__( 'Where it is', 'jetpack-flow-pkg' ),
						true,
						'query',
						array(
							'fixed'  => true,
							'format' => 'JSON object; jetpack-flow/get-content-types lists tables, columns and the format, and tests it',
							'showIf' => array( 'source' => 'table' ),
						)
					),
					$text(
						'plugin',
						__( 'Plugin', 'jetpack-flow-pkg' ),
						false,
						'plugin',
						array(
							'fixed'    => true,
							'optional' => true,
							'format'   => 'file of the plugin whose data it is, from jetpack-flow/get-content-types; the step stops while it is off',
							'showIf'   => array( 'source' => array( 'custom', 'table' ) ),
						)
					),
					$text(
						'post_type',
						__( 'Post type', 'jetpack-flow-pkg' ),
						true,
						'text',
						array(
							'fixed'   => true,
							'suggest' => 'post_types',
							'format'  => 'post type slug; jetpack-flow/get-content-types lists them',
							'showIf'  => $custom,
						)
					),
					$text(
						'meta_fields',
						__( 'Meta fields to read', 'jetpack-flow-pkg' ),
						false,
						'text',
						array(
							'fixed'    => true,
							'optional' => true,
							'suggest'  => 'meta_fields',
							'format'   => 'comma-separated meta keys; jetpack-flow/get-content-types lists them',
							'help'     => __( 'Separate names with commas. The title and content are always included.', 'jetpack-flow-pkg' ),
							'showIf'   => $custom,
						)
					),
					$text(
						'period',
						__( 'From', 'jetpack-flow-pkg' ),
						true,
						'select',
						array(
							'default' => 'last_run',
							'options' => $opts(
								array(
									'last_run' => __( 'Since the last run', 'jetpack-flow-pkg' ),
									'days'     => __( 'The past days', 'jetpack-flow-pkg' ),
									'all'      => __( 'All time', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
					$text(
						'days',
						__( 'Number of days', 'jetpack-flow-pkg' ),
						true,
						'text',
						array(
							'default' => '7',
							'fixed'   => true,
							'showIf'  => array( 'period' => 'days' ),
						)
					),
				),
				'outputs'     => array( Items::TOKEN, 'count' ),
				'available'   => true,
			),
			Short_Links::ACTION      => array(
				'label'       => __( 'Shorten URLs', 'jetpack-flow-pkg' ),
				'description' => __( 'Replace links to your site\'s posts and pages with short wp.me links, for example before sending an SMS. Links to other sites stay as they are. Use {{short_text}} in the next step.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'fields'      => array(
					$text(
						'content',
						__( 'Text or URL', 'jetpack-flow-pkg' ),
						true,
						'textarea',
						array(
							'question' => __( 'Which text or URL should be shortened?', 'jetpack-flow-pkg' ),
							'help'     => __( 'Works only for URLs of this site\'s homepage, posts, pages, media pages, and custom post types that support shortlinks.', 'jetpack-flow-pkg' ),
						)
					),
				),
				'outputs'     => array( 'short_text' ),
			) + Short_Links::status(),
			Post_Picker::ACTION      => array(
				'label'       => __( 'Pick a post', 'jetpack-flow-pkg' ),
				'description' => __( 'Pick one of your published posts, for example to share it again. Use {{post_title}}, {{post_url}} and other values of the post in the next steps.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$text(
						'category',
						__( 'Category', 'jetpack-flow-pkg' ),
						false,
						'text',
						array(
							'default'     => '',
							'placeholder' => __( 'Any', 'jetpack-flow-pkg' ),
							'fixed'       => true,
							'suggest'     => 'categories',
							'post_type'   => 'post',
							'format'      => 'name of a category',
						)
					),
					$text(
						'tag',
						__( 'Tag', 'jetpack-flow-pkg' ),
						false,
						'text',
						array(
							'default'     => '',
							'placeholder' => __( 'Any', 'jetpack-flow-pkg' ),
							'fixed'       => true,
							'suggest'     => 'tags',
							'post_type'   => 'post',
							'format'      => 'name of a tag',
						)
					),
					$text(
						'age',
						__( 'Age', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => 'any',
							'options' => $opts(
								array(
									'any'   => __( 'Any age', 'jetpack-flow-pkg' ),
									'older' => __( 'Older than', 'jetpack-flow-pkg' ),
									'newer' => __( 'Newer than', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
					$text(
						'age_days',
						__( 'Days since it was published', 'jetpack-flow-pkg' ),
						false,
						'number',
						array(
							'default' => '30',
							'fixed'   => true,
							'min'     => 1,
							'max'     => 3650,
							'format'  => 'whole number from 1 to 3650',
							'showIf'  => array( 'age' => array( 'older', 'newer' ) ),
						)
					),
					$text(
						'order',
						__( 'How to pick', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => 'random',
							'options' => $opts(
								array(
									'random'       => __( 'At random', 'jetpack-flow-pkg' ),
									'least_shared' => __( 'Least recently shared first', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
					$text(
						'rest_days',
						__( 'Days before a post can be picked again', 'jetpack-flow-pkg' ),
						true,
						'number',
						array(
							'default' => (string) Post_Picker::DEFAULT_REST_DAYS,
							'fixed'   => true,
							'min'     => 0,
							'max'     => 365,
							'format'  => 'whole number from 0 to 365',
							'help'    => __( 'Skips posts that Jetpack Social shared, or that any flow picked, in this many days. When no post is left, the flow ends there.', 'jetpack-flow-pkg' ),
						)
					),
				),
				'outputs'     => Post_Picker::outputs(),
				'available'   => true,
			),
			'ai_summarize'           => array(
				'label'       => __( 'Summarize with AI', 'jetpack-flow-pkg' ),
				'description' => __( 'Summarize a text or collected items. Use {{ai_text}} in the next step.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$reads,
					$text(
						'style',
						__( 'Summary style', 'jetpack-flow-pkg' ),
						false,
						'select',
						array(
							'default' => 'sentence',
							'options' => $opts(
								array(
									'sentence'  => __( 'One sentence', 'jetpack-flow-pkg' ),
									'paragraph' => __( 'Short paragraph', 'jetpack-flow-pkg' ),
									'bullets'   => __( 'Bullet points', 'jetpack-flow-pkg' ),
									'report'    => __( 'Report', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
					$text( 'focus', __( 'What to focus on', 'jetpack-flow-pkg' ), false, 'text', array( 'fixed' => true ) ),
					$provider,
				),
				'outputs'     => array( 'ai_text' ),
				'available'   => $ai_ready,
			),
			'ai_sentiment'           => array(
				'label'       => __( 'Analyze sentiment with AI', 'jetpack-flow-pkg' ),
				'description' => __( 'Tell whether a text or collected items are positive, neutral, negative or mixed. Use {{sentiment}} in the next step or in its conditions.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array( $reads, $provider ),
				'outputs'     => array( 'sentiment', 'positive_count', 'neutral_count', 'negative_count', 'mixed_count' ),
				'available'   => $ai_ready,
			),
			'ai_urgency'             => array(
				'label'       => __( 'Judge urgency with AI', 'jetpack-flow-pkg' ),
				'description' => __( 'Tell whether the urgency of a text, or of the most urgent collected item, is high, medium or low. Use {{urgency}} in the next step or in its conditions.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array( $reads, $provider ),
				'outputs'     => array( 'urgency', 'urgent_count' ),
				'available'   => $ai_ready,
			),
			'count'                  => array(
				'label'       => __( 'Count', 'jetpack-flow-pkg' ),
				'description' => __( 'Count collected items, or the words in them or in a text. Use {{counted}} in the next step or in its conditions.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$reads,
					$text(
						'unit',
						__( 'What to count', 'jetpack-flow-pkg' ),
						true,
						'select',
						array(
							'default' => 'items',
							'options' => $opts(
								array(
									'items' => __( 'Items', 'jetpack-flow-pkg' ),
									'words' => __( 'Words', 'jetpack-flow-pkg' ),
								)
							),
						)
					),
					$text( 'mention', __( 'Only those that mention', 'jetpack-flow-pkg' ), false, 'text', array( 'fixed' => true ) ),
				),
				'outputs'     => array( 'counted' ),
				'available'   => true,
			),
			'ai_generate_text'       => array(
				'label'       => __( 'Write text with AI', 'jetpack-flow-pkg' ),
				'description' => __( 'Generate text from a prompt. Use {{ai_text}} in the next step.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$provider,
					$text( 'prompt', __( 'Prompt', 'jetpack-flow-pkg' ), true, 'textarea' ),
				),
				'outputs'     => array( 'ai_text' ),
				'available'   => $ai_ready,
			),
			'ai_generate_image'      => array(
				'label'       => __( 'Generate an image with AI', 'jetpack-flow-pkg' ),
				'description' => __( 'Generate an image and add it to the media library. Use {{ai_image_url}} in the next step.', 'jetpack-flow-pkg' ),
				'product'     => 'wordpress',
				'fields'      => array(
					$provider,
					$text( 'prompt', __( 'Image prompt', 'jetpack-flow-pkg' ), true, 'textarea' ),
				),
				'outputs'     => array( 'ai_image_url', 'ai_image_id' ),
				'available'   => $ai_ready,
			),
			'akismet_check'          => array(
				'label'       => __( 'Check content with Akismet', 'jetpack-flow-pkg' ),
				'description' => __( 'Ask Akismet whether a piece of content is spam, and email a warning if it is.', 'jetpack-flow-pkg' ),
				'product'     => 'akismet',
				'fields'      => array(
					$text( 'content', __( 'Content to check', 'jetpack-flow-pkg' ), true, 'textarea', array( 'default' => '{{message}}' ) ),
					$text( 'email', __( 'Author email', 'jetpack-flow-pkg' ), false, 'text', array( 'default' => '{{email}}' ) ),
					$text( 'name', __( 'Author name', 'jetpack-flow-pkg' ), false, 'text', array( 'default' => '{{name}}' ) ),
					$text( 'notify_email', __( 'Email me if it is spam', 'jetpack-flow-pkg' ), false, 'email', array( 'target' => true ) ),
				),
				'available'   => class_exists( 'Akismet' ),
				'requires'    => 'akismet',
			),
			'mailpoet_subscribe'     => array(
				'label'       => __( 'Add to MailPoet list', 'jetpack-flow-pkg' ),
				'description' => __( 'Subscribe an email address to a MailPoet list.', 'jetpack-flow-pkg' ),
				'product'     => 'mailpoet',
				'fields'      => array(
					$text( 'email', __( 'Email', 'jetpack-flow-pkg' ), true, 'text', $address ),
					...$names,
					$text( 'list_name', __( 'List name', 'jetpack-flow-pkg' ), false, 'text', array( 'target' => true ) ),
				),
				'available'   => class_exists( '\MailPoet\API\API' ),
				'requires'    => 'mailpoet',
			),
			'crm_add_contact'        => array(
				'label'       => __( 'Add CRM contact', 'jetpack-flow-pkg' ),
				'description' => __( 'Create or update a contact in Jetpack CRM.', 'jetpack-flow-pkg' ),
				'product'     => 'crm',
				'fields'      => array(
					$text( 'email', __( 'Email', 'jetpack-flow-pkg' ), true, 'text', $address ),
					...$names,
				),
				'available'   => function_exists( 'zeroBS_integrations_addOrUpdateCustomer' ),
				'requires'    => 'zero-bs-crm',
			),
		);

		$actions += Connections\Integrations::actions();

		/**
		 * Filters the Flow action catalog.
		 *
		 * @since $$next-version$$
		 *
		 * @param array $actions Action definitions keyed by ID.
		 */
		return apply_filters( 'jetpack_flow_actions', $actions );
	}

	/**
	 * Actions with some settings already chosen, keyed by ID. A step only stores the action and its settings.
	 *
	 * @return array<string,array>
	 */
	public static function shortcuts() {
		$forms   = class_exists( '\Automattic\Jetpack\Forms\ContactForm\Feedback' );
		$woo     = class_exists( 'WooCommerce' );
		$collect = static function ( $source, $label, $description, $product, $keywords, $needs = array() ) {
			return array_merge(
				array(
					'action'      => 'collect_items',
					'config'      => array( 'source' => $source ),
					'label'       => $label,
					'description' => $description,
					'product'     => $product,
					'keywords'    => $keywords,
					'available'   => true,
				),
				$needs
			);
		};
		$in_woo  = array(
			'available' => $woo,
			'requires'  => 'woocommerce',
		);

		$shortcuts = array(
			'collect_form_responses' => $collect(
				'form_responses',
				__( 'Collect form responses', 'jetpack-flow-pkg' ),
				__( 'Collect the responses to your Jetpack forms from a period.', 'jetpack-flow-pkg' ),
				'jetpack',
				__( 'form submissions, contact, entries, leads, feedback, survey', 'jetpack-flow-pkg' ),
				array(
					'available' => $forms,
					'requires'  => 'jetpack',
				)
			),
			'collect_subscribers'    => $collect(
				'subscribers',
				__( 'Collect newsletter subscribers', 'jetpack-flow-pkg' ),
				__( 'Collect new subscribers to your Jetpack newsletter from a period, without names or addresses.', 'jetpack-flow-pkg' ),
				'jetpack',
				__( 'email, mailing list, followers, signups, growth', 'jetpack-flow-pkg' )
			),
			'collect_comments'       => $collect(
				'comments',
				__( 'Collect comments', 'jetpack-flow-pkg' ),
				__( 'Collect approved comments from a period.', 'jetpack-flow-pkg' ),
				'wordpress',
				__( 'replies, discussion, feedback', 'jetpack-flow-pkg' )
			),
			'collect_posts'          => $collect(
				'posts',
				__( 'Collect posts', 'jetpack-flow-pkg' ),
				__( 'Collect posts published in a period.', 'jetpack-flow-pkg' ),
				'wordpress',
				__( 'blog, articles, content, digest', 'jetpack-flow-pkg' )
			),
			'collect_pages'          => $collect(
				'pages',
				__( 'Collect pages', 'jetpack-flow-pkg' ),
				__( 'Collect pages published in a period.', 'jetpack-flow-pkg' ),
				'wordpress',
				__( 'content, landing pages', 'jetpack-flow-pkg' )
			),
			'collect_orders'         => $collect(
				'orders',
				__( 'Collect orders', 'jetpack-flow-pkg' ),
				__( 'Collect WooCommerce orders from a period, without contact details of customers.', 'jetpack-flow-pkg' ),
				'woocommerce',
				__( 'sales, purchases, shop, store, revenue', 'jetpack-flow-pkg' ),
				$in_woo
			),
			'collect_products'       => $collect(
				'products',
				__( 'Collect products', 'jetpack-flow-pkg' ),
				__( 'Collect WooCommerce products published in a period.', 'jetpack-flow-pkg' ),
				'woocommerce',
				__( 'shop, store, catalog, new products', 'jetpack-flow-pkg' ),
				$in_woo
			),
			'collect_reviews'        => $collect(
				'reviews',
				__( 'Collect product reviews', 'jetpack-flow-pkg' ),
				__( 'Collect approved WooCommerce product reviews from a period.', 'jetpack-flow-pkg' ),
				'woocommerce',
				__( 'ratings, stars, feedback, shop, store', 'jetpack-flow-pkg' ),
				$in_woo
			),
		);

		// Subscribers need a connection, which installing a plugin does not give.
		if ( ! isset( Items::sources()['subscribers'] ) ) {
			unset( $shortcuts['collect_subscribers'] );
		}
		return $shortcuts;
	}

	/**
	 * Install and activation state of a plugin.
	 *
	 * @param string $file Plugin file.
	 * @return string active, inactive or missing.
	 */
	public static function plugin_status( $file ) {
		if ( ! $file || ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
			return 'missing';
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( $file ) || is_plugin_active_for_network( $file ) ? 'active' : 'inactive';
	}

	/**
	 * Catalog in the shape the dashboard consumes.
	 *
	 * @return array
	 */
	public static function for_rest() {
		$keywords = self::keywords();
		$shape    = static function ( $items ) use ( $keywords ) {
			$out = array();
			foreach ( $items as $id => $item ) {
				unset( $item['hook'], $item['args'], $item['priority'] );
				$out[] = array_merge(
					array(
						'id'       => $id,
						'fields'   => array(),
						'tokens'   => array(),
						'requires' => '',
						'keywords' => $keywords[ $id ] ?? '',
					),
					$item
				);
			}
			return $out;
		};

		$plugins = array();
		foreach ( self::plugins() as $slug => $plugin ) {
			$plugins[ $slug ] = array_merge(
				$plugin,
				array(
					'slug'   => $slug,
					'status' => self::plugin_status( $plugin['file'] ),
				)
			);
		}

		return array(
			'triggers'  => $shape( self::triggers() ),
			'actions'   => $shape( self::actions() ),
			'shortcuts' => $shape( self::shortcuts() ),
			'values'    => Values::all(),
			'clock'     => Clock::values(),
			'plugins'   => $plugins,
		);
	}
}
