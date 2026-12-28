<?php
/**
 * Flows to start from.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Ready-made flows for the Examples tab. The chat asks for what is left out, such as an account or a recipient.
 */
class Examples {

	/**
	 * All examples, in the order to show them.
	 *
	 * @return array<int,array{id:string,name:string,triggers:string[],trigger_config:array,steps:array[]}>
	 */
	public static function all() {
		$step     = static fn( $type, $config = array(), $only_if = array() ) => compact( 'type', 'config', 'only_if' );
		$email_me = static fn( $subject, $message, $only_if = array() ) => $step(
			'email_user',
			array(
				'recipient_type' => 'user',
				'user_id'        => (string) get_current_user_id(),
				'subject'        => $subject,
				'message'        => $message,
			),
			$only_if
		);
		$thank    = static fn( $subject, $message ) => $step(
			'email_user',
			array(
				'recipient_type' => 'trigger_email',
				'subject'        => $subject,
				'message'        => $message,
			)
		);
		$coupon   = $step( 'woo_create_coupon', array( 'amount' => '10' ) );
		$weekly   = static fn( $weekday ) => array(
			'schedule_weekly' => array(
				'weekday' => $weekday,
				'time'    => '09:00',
			),
		);
		$past     = static fn( $source, $days = '7' ) => $step(
			'collect_items',
			array(
				'source' => $source,
				'period' => 'days',
				'days'   => $days,
			)
		);
		$wait     = static fn( $amount, $unit = 'days' ) => $step( 'wait', compact( 'amount', 'unit' ) );
		$when     = static fn( $value, $is, $to ) => array( compact( 'value', 'is', 'to' ) );

		// Words in double braces, such as {{name}}, are replaced when a flow runs and must stay as they are.
		$examples = array(
			'form-leads'        => array(
				'name'     => __( 'Turn form submissions into leads', 'jetpack-flow-pkg' ),
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step( 'crm_add_contact', array( 'first_name' => '{{first_name}}' ) ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( "New lead: {{name}} ({{email}})\n{{message}}", 'jetpack-flow-pkg' ) ) ),
				),
			),
			'slack-orders'      => array(
				'name'     => __( 'Celebrate new orders in Slack', 'jetpack-flow-pkg' ),
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( 'New order #{{order_id}}: {{products}} for {{order_total}} {{currency}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'telegram-posts'    => array(
				'name'     => __( 'Announce new posts on Telegram', 'jetpack-flow-pkg' ),
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$step( 'telegram_send_message', array( 'message' => "{{post_title}}\n{{post_url}}" ) ),
				),
			),
			'unhappy-comments'  => array(
				'name'     => __( 'Catch unhappy comments early', 'jetpack-flow-pkg' ),
				'triggers' => array( 'comment_posted' ),
				'steps'    => array(
					$step( 'ai_sentiment', array( 'content' => '{{message}}' ) ),
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( 'Unhappy comment on {{post_title}}', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "{{name}} wrote:\n\n{{message}}\n\n{{post_url}}", 'jetpack-flow-pkg' ),
						array(
							array(
								'value' => 'sentiment',
								'is'    => 'is',
								'to'    => 'negative',
							),
						)
					),
				),
			),
			'review-thanks'     => array(
				'name'     => __( 'Thank customers for good reviews', 'jetpack-flow-pkg' ),
				'triggers' => array( 'review_posted' ),
				'steps'    => array(
					$step(
						'continue_if',
						array(),
						array(
							array(
								'value' => 'rating',
								'is'    => 'at_least',
								'to'    => '4',
							),
						)
					),
					$coupon,
					$thank(
						__( 'Thank you for your review', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nThank you for reviewing {{product_name}}. Here is 10% off your next order: {{coupon_code}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'subscribers-sync'  => array(
				'name'     => __( 'Keep newsletter subscribers in sync', 'jetpack-flow-pkg' ),
				'triggers' => array( 'newsletter_subscribed' ),
				'steps'    => array( $step( 'mailpoet_subscribe' ), $step( 'crm_add_contact' ) ),
			),
			'social-posts'      => array(
				'name'     => __( 'Share new posts with a caption by AI', 'jetpack-flow-pkg' ),
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'ai_generate_text', array( 'prompt' => __( 'Write a short, friendly social media caption for this blog post, without hashtags. Title: {{post_title}}. Text: {{post_text}}', 'jetpack-flow-pkg' ) ) ),
					$step( 'social_share', array( 'message' => '{{ai_text}}' ) ),
				),
			),
			'weekly-roundup'    => array(
				'name'           => __( 'Draft a weekly roundup of your posts', 'jetpack-flow-pkg' ),
				'triggers'       => array( 'schedule_weekly' ),
				'trigger_config' => $weekly( 'friday' ),
				'steps'          => array(
					$past( 'posts' ),
					$step(
						'ai_summarize',
						array(
							'content' => '{{collected_items}}',
							'style'   => 'report',
							'focus'   => __( 'What readers may have missed', 'jetpack-flow-pkg' ),
						)
					),
					$step(
						'create_draft',
						array(
							'title'   => __( 'This week on the blog', 'jetpack-flow-pkg' ),
							'content' => '{{ai_text}}',
						)
					),
				),
			),
			'security-threats'  => array(
				'name'     => __( 'Get a text message about security threats', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_threat_found' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'twilio_send_sms', array( 'message' => __( 'Security threats found on your site: {{threat_count}}', 'jetpack-flow-pkg' ) ) ),
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( 'Security threats found: {{threat_count}}', 'jetpack-flow-pkg' ), '{{threats}}' ),
				),
			),
			'form-summary'      => array(
				'name'           => __( 'Get a weekly summary of form responses', 'jetpack-flow-pkg' ),
				'triggers'       => array( 'schedule_weekly' ),
				'trigger_config' => $weekly( 'monday' ),
				'steps'          => array(
					$past( 'form_responses' ),
					$step(
						'ai_summarize',
						array(
							'content' => '{{collected_items}}',
							'style'   => 'bullets',
						)
					),
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( '{{count}} form responses this week', 'jetpack-flow-pkg' ), '{{ai_text}}' ),
				),
			),
			'course-completed'  => array(
				'name'     => __( 'Reward learners who finish a course', 'jetpack-flow-pkg' ),
				'triggers' => array( 'sensei_course_completed' ),
				'steps'    => array(
					$coupon,
					$thank(
						/* translators: Keep the words in double braces as they are. */
						__( 'You finished {{course_title}}', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Congratulations, {{name}}!\n\nHere is 10% off your next course: {{coupon_code}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'review-requests'   => array(
				'name'     => __( 'Know when a post is ready for review', 'jetpack-flow-pkg' ),
				'triggers' => array( 'post_pending' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( 'Ready for review: {{post_title}}', 'jetpack-flow-pkg' ), __( '{{author_name}} sent “{{post_title}}” for review: {{edit_url}}', 'jetpack-flow-pkg' ) ),
				),
			),
			'form-reply'        => array(
				'name'     => __( 'Reply to form submissions right away', 'jetpack-flow-pkg' ),
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$thank(
						__( 'We got your message', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nThank you for writing to us. We will reply as soon as we can.\n\nYour message:\n{{message}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'big-orders'        => array(
				'name'     => __( 'Hear about big orders on Telegram', 'jetpack-flow-pkg' ),
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'telegram_send_message', array( 'message' => __( 'Big order #{{order_id}} from {{name}}: {{order_total}} {{currency}}', 'jetpack-flow-pkg' ) ), $when( 'order_total', 'at_least', '500' ) ),
				),
			),
			'donation-thanks'   => array(
				'name'     => __( 'Thank donors personally', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_donation_received' ),
				'steps'    => array(
					$thank(
						__( 'Thank you for your donation', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nThank you for your donation of {{amount}} {{currency}}. It keeps this site going.", 'jetpack-flow-pkg' )
					),
					$step( 'crm_add_contact', array( 'first_name' => '{{name}}' ) ),
				),
			),
			'site-down'         => array(
				'name'     => __( 'Get a text message when your site goes down', 'jetpack-flow-pkg' ),
				'triggers' => array( 'site_down' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'twilio_send_sms', array( 'message' => __( 'Your site is down: {{site_url}} {{reason}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'comment-replies'   => array(
				'name'     => __( 'Draft replies to comments with AI', 'jetpack-flow-pkg' ),
				'triggers' => array( 'comment_posted' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'ai_generate_text', array( 'prompt' => __( 'Write a short, friendly reply from the author of the post “{{post_title}}” to this comment by {{name}}. Do not promise anything. Comment: {{message}}', 'jetpack-flow-pkg' ) ) ),
					$step(
						'reply_to_comment',
						array(
							'content' => '{{ai_text}}',
							'status'  => 'hold',
						)
					),
				),
			),
			'traffic-spike'     => array(
				'name'     => __( 'Know when a post takes off', 'jetpack-flow-pkg' ),
				'triggers' => array( 'stats_spike' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( "{{views}} views in the last hour, {{times_usual}} times the usual. Most read: {{post_title}}\n{{post_url}}", 'jetpack-flow-pkg' ) ) ),
				),
			),
			'weekly-sales'      => array(
				'name'           => __( 'Get a weekly sales report', 'jetpack-flow-pkg' ),
				'triggers'       => array( 'schedule_weekly' ),
				'trigger_config' => $weekly( 'monday' ),
				'steps'          => array(
					$past( 'orders' ),
					$step(
						'ai_summarize',
						array(
							'content' => '{{collected_items}}',
							'style'   => 'report',
							'focus'   => __( 'Total sales, best sellers and anything unusual', 'jetpack-flow-pkg' ),
						)
					),
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( '{{count}} orders this week', 'jetpack-flow-pkg' ), '{{ai_text}}' ),
				),
			),
			'member-welcome'    => array(
				'name'     => __( 'Welcome new paying members', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_subscription_started' ),
				'steps'    => array(
					$thank(
						__( 'Welcome, and thank you', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nThank you for joining {{plan}}. Reply to this email if you need anything.", 'jetpack-flow-pkg' )
					),
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( 'New member: {{name}}, {{plan}}, {{amount}} {{currency}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'post-proofread'    => array(
				'name'     => __( 'Proofread posts before you review them', 'jetpack-flow-pkg' ),
				'triggers' => array( 'post_pending' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'ai_generate_text', array( 'prompt' => __( 'Proofread this blog post. List spelling, grammar and clarity problems, each with a suggested fix, and nothing else. Title: {{post_title}}. Text: {{post_text}}', 'jetpack-flow-pkg' ) ) ),
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( 'Proofread: {{post_title}}', 'jetpack-flow-pkg' ), "{{ai_text}}\n\n{{edit_url}}" ),
				),
			),
			'bad-reviews'       => array(
				'name'     => __( 'Act on bad reviews quickly', 'jetpack-flow-pkg' ),
				'triggers' => array( 'review_posted' ),
				'steps'    => array(
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( '{{rating}} out of 5 for {{product_name}}', 'jetpack-flow-pkg' ),
						"{{name}} ({{email}}):\n\n{{message}}\n\n{{product_url}}",
						$when( 'rating', 'below', '3' )
					),
				),
			),
			'backup-failed'     => array(
				'name'     => __( 'Tell the team when a backup fails', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_backup_failed' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( 'The backup of the site failed: {{reason}}', 'jetpack-flow-pkg' ) ) ),
					$email_me( __( 'Backup failed', 'jetpack-flow-pkg' ), '{{all_fields}}' ),
				),
			),
			'welcome-users'     => array(
				'name'     => __( 'Welcome new users', 'jetpack-flow-pkg' ),
				'triggers' => array( 'user_registered' ),
				'steps'    => array(
					$thank(
						__( 'Welcome!', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nYour account is ready. Your username is {{username}}.", 'jetpack-flow-pkg' )
					),
				),
			),
			'podcast-episodes'  => array(
				'name'     => __( 'Share new podcast episodes', 'jetpack-flow-pkg' ),
				'triggers' => array( 'podcast_episode_published' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'social_share', array( 'message' => __( 'New episode: {{post_title}}', 'jetpack-flow-pkg' ) ) ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'telegram_send_message', array( 'message' => __( "New episode: {{post_title}}\n{{post_url}}", 'jetpack-flow-pkg' ) ) ),
				),
			),
			'unhappy-forms'     => array(
				'name'     => __( 'Get a text message about unhappy customers', 'jetpack-flow-pkg' ),
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step( 'ai_sentiment', array( 'content' => '{{message}}' ) ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'twilio_send_sms', array( 'message' => __( '{{name}} ({{email}}) sounds unhappy. Read the message: {{entry_url}}', 'jetpack-flow-pkg' ) ), $when( 'sentiment', 'is', 'negative' ) ),
				),
			),
			'new-products'      => array(
				'name'     => __( 'Announce new products on Telegram', 'jetpack-flow-pkg' ),
				'triggers' => array( 'product_published' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'ai_generate_text', array( 'prompt' => __( 'Write one or two upbeat sentences that announce this new product, using only these facts. Name: {{product_name}}. Price: {{price}} {{currency}}. Description: {{product_text}}', 'jetpack-flow-pkg' ) ) ),
					$step( 'telegram_send_message', array( 'message' => "{{ai_text}}\n{{product_url}}" ) ),
				),
			),
			'member-feedback'   => array(
				'name'     => __( 'Ask members why they left', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_subscription_ended' ),
				'steps'    => array(
					$thank(
						__( 'Sorry to see you go', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nYour {{plan}} has ended. What could we have done better? Just reply to this email.", 'jetpack-flow-pkg' )
					),
				),
			),
			'daily-comments'    => array(
				'name'           => __( 'Start the day with a summary of comments', 'jetpack-flow-pkg' ),
				'triggers'       => array( 'schedule_daily' ),
				'trigger_config' => array( 'schedule_daily' => array( 'time' => '08:00' ) ),
				'steps'          => array(
					$past( 'comments', '1' ),
					$step( 'continue_if', array(), $when( 'count', 'at_least', '1' ) ),
					$step(
						'ai_summarize',
						array(
							'content' => '{{collected_items}}',
							'style'   => 'bullets',
							'focus'   => __( 'Questions that need an answer', 'jetpack-flow-pkg' ),
						)
					),
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( 'Yesterday’s comments: {{count}}', 'jetpack-flow-pkg' ), '{{ai_text}}' ),
				),
			),
			'customer-contacts' => array(
				'name'     => __( 'Add customers to your CRM', 'jetpack-flow-pkg' ),
				'triggers' => array( 'woo_product_purchased' ),
				'steps'    => array( $step( 'crm_add_contact', array( 'first_name' => '{{name}}' ) ) ),
			),
			'update-alerts'     => array(
				'name'     => __( 'Hear about updates to install', 'jetpack-flow-pkg' ),
				'triggers' => array( 'plugin_update_available', 'wp_update_available' ),
				'steps'    => array(
					$email_me( __( 'An update is ready for your site', 'jetpack-flow-pkg' ), '{{all_fields}}' ),
				),
			),
			'learner-welcome'   => array(
				'name'     => __( 'Welcome learners to a course', 'jetpack-flow-pkg' ),
				'triggers' => array( 'sensei_course_enrolled' ),
				'steps'    => array(
					$thank(
						/* translators: Keep the words in double braces as they are. */
						__( 'Welcome to {{course_title}}', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nYou can start whenever you like: {{course_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'post-ideas'        => array(
				'name'           => __( 'Get ideas for posts every month', 'jetpack-flow-pkg' ),
				'triggers'       => array( 'schedule_custom' ),
				'trigger_config' => array(
					'schedule_custom' => array(
						'month'   => 'any',
						'day'     => '1',
						'weekday' => 'any',
						'time'    => '09:00',
					),
				),
				'steps'          => array(
					$past( 'posts', '90' ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'ai_generate_text', array( 'prompt' => __( 'Suggest ten ideas for new blog posts that follow on from these recent ones without repeating them. Give each a title and one sentence. Recent posts: {{collected_items}}', 'jetpack-flow-pkg' ) ) ),
					$email_me( __( 'Ideas for this month’s posts', 'jetpack-flow-pkg' ), '{{ai_text}}' ),
				),
			),
			'webhook-slack'     => array(
				'name'     => __( 'Send events from other apps to Slack', 'jetpack-flow-pkg' ),
				'triggers' => array( 'inbound_event' ),
				'steps'    => array( $step( 'slack_send_message', array( 'message' => '{{all_fields}}' ) ) ),
			),
			'share-failed'      => array(
				'name'     => __( 'Know when a post was not shared', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_share_failed' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( 'Not shared on {{service}}: {{post_title}}', 'jetpack-flow-pkg' ), "{{error}}\n\n{{post_url}}" ),
				),
			),
			'login-attacks'     => array(
				'name'     => __( 'Get a warning about login attacks', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_login_blocked' ),
				'steps'    => array(
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( '{{blocked_count}} logins blocked', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( 'Jetpack blocked {{blocked_count}} attempts to log in. The latest came from {{ip}}.', 'jetpack-flow-pkg' ),
						$when( 'blocked_count', 'at_least', '10' )
					),
				),
			),
			'ask-review'        => array(
				'name'     => __( 'Ask for a review a week after a purchase', 'jetpack-flow-pkg' ),
				'triggers' => array( 'woo_product_purchased' ),
				'steps'    => array(
					$wait( '7' ),
					$thank(
						__( 'How do you like your order?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nYou have had {{products}} for a week now. Would you leave a review? It helps other customers choose.\n\n{{site_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'next-order'        => array(
				'name'     => __( 'Bring customers back with a coupon', 'jetpack-flow-pkg' ),
				'triggers' => array( 'woo_product_purchased' ),
				'steps'    => array(
					$wait( '30' ),
					$coupon,
					$thank(
						/* translators: Keep the words in double braces as they are. */
						__( 'A thank-you from {{site_name}}', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nThank you for your order last month. Here is 10% off your next one: {{coupon_code}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'subscriber-series' => array(
				'name'     => __( 'Welcome new subscribers with a series of emails', 'jetpack-flow-pkg' ),
				'triggers' => array( 'newsletter_subscribed' ),
				'steps'    => array(
					$thank(
						/* translators: Keep the words in double braces as they are. */
						__( 'Welcome to {{site_name}}', 'jetpack-flow-pkg' ),
						__( "Hi,\n\nThank you for subscribing. Over the next week, we will send you two more emails to help you get started.", 'jetpack-flow-pkg' )
					),
					$wait( '3' ),
					$thank(
						__( 'A good place to start', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi,\n\nNew here? Have a look around, starting with our latest posts: {{site_url}}", 'jetpack-flow-pkg' )
					),
					$wait( '4' ),
					$thank(
						__( 'What would you like to read about?', 'jetpack-flow-pkg' ),
						__( "Hi,\n\nYou have been with us for a week. Which topics would you like more of? Just reply to this email.", 'jetpack-flow-pkg' )
					),
				),
			),
			'course-reminder'   => array(
				'name'     => __( 'Encourage learners to keep going', 'jetpack-flow-pkg' ),
				'triggers' => array( 'sensei_course_enrolled' ),
				'steps'    => array(
					$wait( '3' ),
					$thank(
						/* translators: Keep the words in double braces as they are. */
						__( 'How is {{course_title}} going?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nA little every day goes a long way. Pick up where you left off: {{course_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'member-check-in'   => array(
				'name'     => __( 'Check in with members after a month', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_subscription_started' ),
				'steps'    => array(
					$wait( '30' ),
					$thank(
						__( 'How is your first month?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nYou joined a month ago. Is there anything we could do better? Just reply to this email.", 'jetpack-flow-pkg' )
					),
				),
			),
			'form-follow-up'    => array(
				'name'     => __( 'Remember to follow up on form submissions', 'jetpack-flow-pkg' ),
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$wait( '2' ),
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( 'Did you answer {{name}}?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "{{name}} ({{email}}) wrote two days ago:\n\n{{message}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'donation-year'     => array(
				'name'     => __( 'Thank donors again after a year', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_donation_received' ),
				'steps'    => array(
					$wait( '365' ),
					$thank(
						__( 'A year ago, you helped us', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nA year ago today, you donated to {{site_name}}. Thank you, it still makes a difference. See what we have been up to: {{site_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'share-again'       => array(
				'name'     => __( 'Share posts again after a month', 'jetpack-flow-pkg' ),
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$wait( '30' ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'social_share', array( 'message' => __( 'In case you missed it: {{post_title}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
		);

		$all = array();
		foreach ( $examples as $id => $example ) {
			$all[] = compact( 'id' ) + $example + array( 'trigger_config' => array() );
		}
		return $all;
	}
}
