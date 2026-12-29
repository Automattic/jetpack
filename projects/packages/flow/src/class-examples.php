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
	 * What the examples can be about.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	public static function categories() {
		$labels = array(
			'content'  => __( 'Content', 'jetpack-flow-pkg' ),
			'comments' => __( 'Comments', 'jetpack-flow-pkg' ),
			'forms'    => __( 'Forms', 'jetpack-flow-pkg' ),
			'audience' => __( 'Audience and members', 'jetpack-flow-pkg' ),
			'shop'     => __( 'Shop', 'jetpack-flow-pkg' ),
			'courses'  => __( 'Courses', 'jetpack-flow-pkg' ),
			'site'     => __( 'Security and site care', 'jetpack-flow-pkg' ),
		);
		return array_map( static fn( $value, $label ) => compact( 'value', 'label' ), array_keys( $labels ), $labels );
	}

	/**
	 * All examples, in the order to show them.
	 *
	 * @return array<int,array{id:string,name:string,category:string,triggers:string[],trigger_config:array,steps:array[]}>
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
		$author   = static fn( $subject, $message ) => $step(
			'email_user',
			array(
				'recipient_type' => 'email',
				'email'          => '{{author_email}}',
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
		$monthly  = array(
			'schedule_custom' => array(
				'month'   => 'any',
				'day'     => '1',
				'weekday' => 'any',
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
		/* translators: Keep the words in double braces as they are. */
		$login  = array( 'message' => __( "New login to {{site_name}}\n{{name}} logged in on {{login_time}}.\n\nDevice: {{device}}\nIP address: {{ip}}\n\nIf this wasn't them, set a new password and log them out everywhere: {{edit_url}}", 'jetpack-flow-pkg' ) );
		$admins = array( Triggers\User_Logins::TRIGGER => array( 'roles' => 'administrator' ) );
		$kept   = $step( 'continue_if', array(), $when( 'order_status', 'is', 'completed' ) );

		// Words in double braces, such as {{name}}, are replaced when a flow runs and must stay as they are.
		$examples = array(
			'form-leads'        => array(
				'name'     => __( 'Turn form submissions into leads', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step( 'crm_add_contact' ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( "New lead: {{name}} ({{email}})\n{{message}}", 'jetpack-flow-pkg' ) ) ),
				),
			),
			'slack-orders'      => array(
				'name'     => __( 'Celebrate new orders in Slack', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( 'New order #{{order_id}}: {{products}} for {{order_total}} {{currency}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'telegram-posts'    => array(
				'name'     => __( 'Announce new posts on Telegram', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$step( 'telegram_send_message', array( 'message' => "{{post_title}}\n{{post_url}}" ) ),
				),
			),
			'unhappy-comments'  => array(
				'name'     => __( 'Catch unhappy comments early', 'jetpack-flow-pkg' ),
				'category' => 'comments',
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
				'category' => 'shop',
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
				'category' => 'audience',
				'triggers' => array( 'newsletter_subscribed' ),
				'steps'    => array( $step( 'mailpoet_subscribe' ), $step( 'crm_add_contact' ) ),
			),
			'social-posts'      => array(
				'name'     => __( 'Share new posts with a caption by AI', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'ai_generate_text', array( 'prompt' => __( 'Write a short, friendly social media caption for this blog post, without hashtags. Title: {{post_title}}. Text: {{post_text}}', 'jetpack-flow-pkg' ) ) ),
					$step( 'social_share', array( 'message' => '{{ai_text}}' ) ),
				),
			),
			'weekly-roundup'    => array(
				'name'           => __( 'Draft a weekly roundup of your posts', 'jetpack-flow-pkg' ),
				'category'       => 'content',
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
				'category' => 'site',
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
				'category'       => 'forms',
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
				'category' => 'courses',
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
				'category' => 'content',
				'triggers' => array( 'post_pending' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( 'Ready for review: {{post_title}}', 'jetpack-flow-pkg' ), __( '{{author_name}} sent “{{post_title}}” for review: {{edit_url}}', 'jetpack-flow-pkg' ) ),
				),
			),
			'form-reply'        => array(
				'name'     => __( 'Reply to form submissions right away', 'jetpack-flow-pkg' ),
				'category' => 'forms',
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
				'category' => 'shop',
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'telegram_send_message', array( 'message' => __( 'Big order #{{order_id}} from {{name}}: {{order_total}} {{currency}}', 'jetpack-flow-pkg' ) ), $when( 'order_total', 'at_least', '500' ) ),
				),
			),
			'donation-thanks'   => array(
				'name'     => __( 'Thank donors personally', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'jetpack_donation_received' ),
				'steps'    => array(
					$thank(
						__( 'Thank you for your donation', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nThank you for your donation of {{amount}} {{currency}}. It keeps this site going.", 'jetpack-flow-pkg' )
					),
					$step( 'crm_add_contact' ),
				),
			),
			'site-down'         => array(
				'name'     => __( 'Get a text message when your site goes down', 'jetpack-flow-pkg' ),
				'category' => 'site',
				'triggers' => array( 'site_down' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'twilio_send_sms', array( 'message' => __( 'Your site is down: {{site_url}} {{reason}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'comment-replies'   => array(
				'name'     => __( 'Draft replies to comments with AI', 'jetpack-flow-pkg' ),
				'category' => 'comments',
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
				'category' => 'content',
				'triggers' => array( 'stats_spike' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( "{{views}} views in the last hour, {{times_usual}} times the usual. Most read: {{post_title}}\n{{post_url}}", 'jetpack-flow-pkg' ) ) ),
				),
			),
			'weekly-sales'      => array(
				'name'           => __( 'Get a weekly sales report', 'jetpack-flow-pkg' ),
				'category'       => 'shop',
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
				'category' => 'audience',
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
				'category' => 'content',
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
				'category' => 'shop',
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
				'category' => 'site',
				'triggers' => array( 'jetpack_backup_failed' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( 'The backup of the site failed: {{reason}}', 'jetpack-flow-pkg' ) ) ),
					$email_me( __( 'Backup failed', 'jetpack-flow-pkg' ), '{{all_fields}}' ),
				),
			),
			'welcome-users'     => array(
				'name'     => __( 'Welcome new users', 'jetpack-flow-pkg' ),
				'category' => 'audience',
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
				'category' => 'content',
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
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step( 'ai_sentiment', array( 'content' => '{{message}}' ) ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'twilio_send_sms', array( 'message' => __( '{{name}} ({{email}}) sounds unhappy. Read the message: {{entry_url}}', 'jetpack-flow-pkg' ) ), $when( 'sentiment', 'is', 'negative' ) ),
				),
			),
			'urgent-forms'      => array(
				'name'     => __( 'Get a text message about urgent form submissions', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step( 'ai_urgency', array( 'content' => '{{message}}' ) ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'twilio_send_sms', array( 'message' => __( 'Urgent message from {{name}} ({{email}}): {{entry_url}}', 'jetpack-flow-pkg' ) ), $when( 'urgency', 'is', 'high' ) ),
				),
			),
			'new-products'      => array(
				'name'     => __( 'Announce new products on Telegram', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'product_published' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'ai_generate_text', array( 'prompt' => __( 'Write one or two upbeat sentences that announce this new product, using only these facts. Name: {{product_name}}. Price: {{price}} {{currency}}. Description: {{product_text}}', 'jetpack-flow-pkg' ) ) ),
					$step( 'telegram_send_message', array( 'message' => "{{ai_text}}\n{{product_url}}" ) ),
				),
			),
			'member-feedback'   => array(
				'name'     => __( 'Ask members why they left', 'jetpack-flow-pkg' ),
				'category' => 'audience',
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
				'category'       => 'comments',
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
				'category' => 'shop',
				'triggers' => array( 'woo_product_purchased' ),
				'steps'    => array( $step( 'crm_add_contact' ) ),
			),
			'update-alerts'     => array(
				'name'     => __( 'Hear about updates to install', 'jetpack-flow-pkg' ),
				'category' => 'site',
				'triggers' => array( 'plugin_update_available', 'wp_update_available' ),
				'steps'    => array(
					$email_me( __( 'An update is ready for your site', 'jetpack-flow-pkg' ), '{{all_fields}}' ),
				),
			),
			'learner-welcome'   => array(
				'name'     => __( 'Welcome learners to a course', 'jetpack-flow-pkg' ),
				'category' => 'courses',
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
				'category'       => 'content',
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
				'category' => 'site',
				'triggers' => array( 'inbound_event' ),
				'steps'    => array( $step( 'slack_send_message', array( 'message' => '{{all_fields}}' ) ) ),
			),
			'share-failed'      => array(
				'name'     => __( 'Know when a post was not shared', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'jetpack_share_failed' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( 'Not shared on {{service}}: {{post_title}}', 'jetpack-flow-pkg' ), "{{error}}\n\n{{post_url}}" ),
				),
			),
			'login-telegram'    => array(
				'name'           => __( 'Get new logins on Telegram', 'jetpack-flow-pkg' ),
				'category'       => 'site',
				'triggers'       => array( Triggers\User_Logins::TRIGGER ),
				'trigger_config' => $admins,
				'steps'          => array( $step( 'telegram_send_message', $login ) ),
			),
			'login-slack'       => array(
				'name'           => __( 'Get new logins in Slack', 'jetpack-flow-pkg' ),
				'category'       => 'site',
				'triggers'       => array( Triggers\User_Logins::TRIGGER ),
				'trigger_config' => $admins,
				'steps'          => array( $step( 'slack_send_message', $login ) ),
			),
			'login-attacks'     => array(
				'name'     => __( 'Get a warning about login attacks', 'jetpack-flow-pkg' ),
				'category' => 'site',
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
				'category' => 'shop',
				'triggers' => array( 'woo_product_purchased' ),
				'steps'    => array(
					$wait( '7' ),
					$kept,
					$thank(
						__( 'How do you like your order?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are, but translate "there": it replaces a missing name. */
						__( "Hi {{first_name | fallback: 'there'}},\n\nYou have had {{products}} for a week now. Would you leave a review? It helps other customers choose.\n\n{{site_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'next-order'        => array(
				'name'     => __( 'Bring customers back with a coupon', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'woo_product_purchased' ),
				'steps'    => array(
					$wait( '30' ),
					$kept,
					$step( 'continue_if', array(), $when( 'later_orders', 'below', '1' ) ),
					$coupon,
					$thank(
						/* translators: Keep the words in double braces as they are. */
						__( 'A thank-you from {{site_name}}', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are, but translate "there": it replaces a missing name. */
						__( "Hi {{first_name | fallback: 'there'}},\n\nThank you for your order last month. Here is 10% off your next one: {{coupon_code}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'subscriber-series' => array(
				'name'     => __( 'Welcome new subscribers with a series of emails', 'jetpack-flow-pkg' ),
				'category' => 'audience',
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
				'category' => 'courses',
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
				'category' => 'audience',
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
				'category' => 'forms',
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
				'category' => 'audience',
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
				'category' => 'content',
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$wait( '30' ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'social_share', array( 'message' => __( 'In case you missed it: {{post_title}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'keep-sharing'      => array(
				'name'           => __( 'Keep sharing your older posts, three a day', 'jetpack-flow-pkg' ),
				'category'       => 'content',
				'triggers'       => array( 'schedule_daily', 'schedule_daily-2', 'schedule_daily-3' ),
				'trigger_config' => array(
					'schedule_daily'   => array( 'time' => '09:00' ),
					'schedule_daily-2' => array( 'time' => '13:00' ),
					'schedule_daily-3' => array( 'time' => '17:00' ),
				),
				'steps'          => array(
					$step(
						Post_Picker::ACTION,
						array(
							'age'      => 'older',
							'age_days' => '30',
						)
					),
					$step( 'social_share' ),
				),
			),
			'slack-posts'       => array(
				'name'     => __( 'Tell the team about new posts in Slack', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$step(
						'slack_send_message',
						array(
							/* translators: Keep the words in double braces as they are. */
							'message' => __( "New post by {{author_name}}: {{post_title}}\n{{post_url}}", 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'post-translation'  => array(
				'name'     => __( 'Draft a translation of every new post', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Translate this blog post into Spanish. Keep its meaning, tone and paragraphs. Text: {{post_text}}', 'jetpack-flow-pkg' ),
						)
					),
					$step(
						'create_draft',
						array(
							/* translators: Keep the words in double braces as they are. */
							'title'   => __( 'Spanish: {{post_title}}', 'jetpack-flow-pkg' ),
							'content' => '{{ai_text}}',
						)
					),
				),
			),
			'post-titles'       => array(
				'name'     => __( 'Get better titles for posts in review', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'post_pending' ),
				'steps'    => array(
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Suggest five clear, specific titles for this blog post, and one description of at most 155 characters for search engines. Current title: {{post_title}}. Text: {{post_text}}', 'jetpack-flow-pkg' ),
						)
					),
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( 'Title ideas for “{{post_title}}”', 'jetpack-flow-pkg' ),
						"{{ai_text}}\n\n{{edit_url}}"
					),
				),
			),
			'post-image'        => array(
				'name'     => __( 'Get an image for posts in review', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'post_pending' ),
				'steps'    => array(
					$step(
						'ai_generate_image',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'A simple, friendly illustration without any text for a blog post called “{{post_title}}”', 'jetpack-flow-pkg' ),
						)
					),
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( 'An image for “{{post_title}}”', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "The image is in your media library: {{ai_image_url}}\n\nAdd it to the post: {{edit_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'author-thanks'     => array(
				'name'     => __( 'Tell authors that their post is live', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$author(
						/* translators: Keep the words in double braces as they are. */
						__( 'Your post is live: {{post_title}}', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{author_name}},\n\nYour post has just been published. Share it with your friends: {{post_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'author-comments'   => array(
				'name'     => __( 'Remind authors to answer comments', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$wait( '3' ),
					$author(
						/* translators: Keep the words in double braces as they are. */
						__( 'Any comments on “{{post_title}}”?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{author_name}},\n\nYour post has been live for three days. See if readers have left a comment to answer: {{post_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'post-refresh'      => array(
				'name'     => __( 'Update your posts once a year', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$wait( '365' ),
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( 'Is “{{post_title}}” still up to date?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( 'You published this post a year ago. Check its facts, links and images: {{edit_url}}', 'jetpack-flow-pkg' )
					),
				),
			),
			'page-published'    => array(
				'name'     => __( 'Know when a page goes live', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'page_published' ),
				'steps'    => array(
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( 'New page: {{post_title}}', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( '{{author_name}} published a page: {{post_url}}', 'jetpack-flow-pkg' )
					),
				),
			),
			'quiet-week'        => array(
				'name'           => __( 'Get a nudge after a week without posts', 'jetpack-flow-pkg' ),
				'category'       => 'content',
				'triggers'       => array( 'schedule_weekly' ),
				'trigger_config' => $weekly( 'friday' ),
				'steps'          => array(
					$past( 'posts', '7' ),
					$email_me(
						__( 'No new posts this week', 'jetpack-flow-pkg' ),
						__( 'You have not published anything in the past seven days. A short post is enough to keep your readers coming back.', 'jetpack-flow-pkg' ),
						$when( 'count', 'below', '1' )
					),
				),
			),
			'monthly-recap'     => array(
				'name'           => __( 'Draft a monthly recap of your posts', 'jetpack-flow-pkg' ),
				'category'       => 'content',
				'triggers'       => array( 'schedule_custom' ),
				'trigger_config' => $monthly,
				'steps'          => array(
					$past( 'posts', '30' ),
					$step( 'continue_if', array(), $when( 'count', 'at_least', '1' ) ),
					$step(
						'ai_summarize',
						array(
							'content' => '{{collected_items}}',
							'style'   => 'report',
							'focus'   => __( 'The main points of each post', 'jetpack-flow-pkg' ),
						)
					),
					$step(
						'create_draft',
						array(
							'title'   => __( 'This month on the blog', 'jetpack-flow-pkg' ),
							'content' => '{{ai_text}}',
						)
					),
				),
			),
			'pages-checkup'     => array(
				'name'           => __( 'Check your pages for old information every year', 'jetpack-flow-pkg' ),
				'category'       => 'content',
				'triggers'       => array( 'schedule_custom' ),
				'trigger_config' => array(
					'schedule_custom' => array(
						'month'   => 'january',
						'day'     => '10',
						'weekday' => 'any',
						'time'    => '09:00',
					),
				),
				'steps'          => array(
					$step(
						'collect_items',
						array(
							'source' => 'pages',
							'period' => 'all',
						)
					),
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'List the pages below that seem out of date, such as ones that mention past years, events or prices, and say why in one sentence each. Pages: {{collected_items}}', 'jetpack-flow-pkg' ),
						)
					),
					$email_me(
						__( 'Pages that may need an update', 'jetpack-flow-pkg' ),
						'{{ai_text}}'
					),
				),
			),
			'podcast-notes'     => array(
				'name'     => __( 'Draft show notes for new episodes', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'podcast_episode_published' ),
				'steps'    => array(
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Write show notes for this podcast episode: a short introduction, then the topics as a list. Use only what the description says. Title: {{post_title}}. Description: {{post_text}}', 'jetpack-flow-pkg' ),
						)
					),
					$step(
						'create_draft',
						array(
							/* translators: Keep the words in double braces as they are. */
							'title'   => __( 'Show notes: {{post_title}}', 'jetpack-flow-pkg' ),
							'content' => '{{ai_text}}',
						)
					),
				),
			),
			'comment-translate' => array(
				'name'     => __( 'Read comments in English', 'jetpack-flow-pkg' ),
				'category' => 'comments',
				'triggers' => array( 'comment_posted' ),
				'steps'    => array(
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Translate this comment into English and say which language it was in. If it is in English already, repeat it. Comment: {{message}}', 'jetpack-flow-pkg' ),
						)
					),
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( '{{name}} commented on {{post_title}}', 'jetpack-flow-pkg' ),
						"{{ai_text}}\n\n{{post_url}}"
					),
				),
			),
			'comment-ideas'     => array(
				'name'           => __( 'Turn comments into ideas for posts', 'jetpack-flow-pkg' ),
				'category'       => 'comments',
				'triggers'       => array( 'schedule_weekly' ),
				'trigger_config' => $weekly( 'monday' ),
				'steps'          => array(
					$past( 'comments', '7' ),
					$step( 'continue_if', array(), $when( 'count', 'at_least', '1' ) ),
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Suggest up to five blog posts that answer what readers ask or discuss in these comments. Give each a title and one sentence. Comments: {{collected_items}}', 'jetpack-flow-pkg' ),
						)
					),
					$email_me(
						__( 'What your readers want to know', 'jetpack-flow-pkg' ),
						'{{ai_text}}'
					),
				),
			),
			'comment-faq'       => array(
				'name'           => __( 'Draft an FAQ page from comments', 'jetpack-flow-pkg' ),
				'category'       => 'comments',
				'triggers'       => array( 'schedule_custom' ),
				'trigger_config' => $monthly,
				'steps'          => array(
					$past( 'comments', '30' ),
					$step( 'continue_if', array(), $when( 'count', 'at_least', '1' ) ),
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Write a list of frequently asked questions from these comments. Use only answers that the comments give, and write “To be answered” for the rest. Comments: {{collected_items}}', 'jetpack-flow-pkg' ),
						)
					),
					$step(
						'create_draft_page',
						array(
							'title'   => __( 'Frequently asked questions', 'jetpack-flow-pkg' ),
							'content' => '{{ai_text}}',
						)
					),
				),
			),
			'user-tips'         => array(
				'name'     => __( 'Help new users get started after a few days', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'user_registered' ),
				'steps'    => array(
					$wait( '3' ),
					$thank(
						__( 'How are you getting on?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nYou joined {{site_name}} three days ago. Have a look around, and reply to this email if you have any questions: {{site_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'user-contacts'     => array(
				'name'     => __( 'Add new users to your CRM', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'user_registered' ),
				'steps'    => array(
					$step( 'crm_add_contact' ),
				),
			),
			'wp-update-wait'    => array(
				'name'     => __( 'Update WordPress a week after a release', 'jetpack-flow-pkg' ),
				'category' => 'site',
				'triggers' => array( 'wp_update_available' ),
				'steps'    => array(
					$wait( '7' ),
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( 'Time to update to WordPress {{version}}', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( 'WordPress {{version}} has been out for a week. Make a backup, then update your site if you have not done so yet: {{site_url}}', 'jetpack-flow-pkg' )
					),
				),
			),
			'webhook-summary'   => array(
				'name'     => __( 'Get a plain summary of events from other apps', 'jetpack-flow-pkg' ),
				'category' => 'site',
				'triggers' => array( 'inbound_event' ),
				'steps'    => array(
					$step(
						'ai_summarize',
						array(
							'content' => '{{all_fields}}',
							'style'   => 'paragraph',
							'focus'   => __( 'What happened and whether anything needs to be done', 'jetpack-flow-pkg' ),
						)
					),
					$email_me(
						__( 'Something happened in another app', 'jetpack-flow-pkg' ),
						'{{ai_text}}'
					),
				),
			),
			'site-back'         => array(
				'name'     => __( 'Tell the team that the site is back', 'jetpack-flow-pkg' ),
				'category' => 'site',
				'triggers' => array( 'site_recovered' ),
				'steps'    => array(
					$step(
						'slack_send_message',
						array(
							/* translators: Keep the words in double braces as they are. */
							'message' => __( '{{site_url}} is back up. It went down at {{went_down_at}}.', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'login-scan'        => array(
				'name'     => __( 'Scan your site after a login attack', 'jetpack-flow-pkg' ),
				'category' => 'site',
				'triggers' => array( 'jetpack_login_blocked' ),
				'steps'    => array(
					$step(
						'protect_start_scan',
						array(),
						$when( 'blocked_count', 'at_least', '50' )
					),
				),
			),
			'nightly-scan'      => array(
				'name'           => __( 'Scan your site every night', 'jetpack-flow-pkg' ),
				'category'       => 'site',
				'triggers'       => array( 'schedule_daily' ),
				'trigger_config' => array( 'schedule_daily' => array( 'time' => '03:00' ) ),
				'steps'          => array(
					$step( 'protect_start_scan' ),
				),
			),
			'spike-follow-up'   => array(
				'name'     => __( 'Draft a follow-up when a post takes off', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'stats_spike' ),
				'steps'    => array(
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'A blog post called “{{post_title}}” is getting far more visitors than usual. Write an outline for a follow-up post that its readers would want next.', 'jetpack-flow-pkg' ),
						)
					),
					$step(
						'create_draft',
						array(
							/* translators: Keep the words in double braces as they are. */
							'title'   => __( 'Follow-up: {{post_title}}', 'jetpack-flow-pkg' ),
							'content' => '{{ai_text}}',
						)
					),
				),
			),
			'shared-slack'      => array(
				'name'     => __( 'Ask the team to like new social posts', 'jetpack-flow-pkg' ),
				'category' => 'content',
				'triggers' => array( 'jetpack_post_shared' ),
				'steps'    => array(
					$step(
						'slack_send_message',
						array(
							/* translators: Keep the words in double braces as they are. */
							'message' => __( '“{{post_title}}” is now on {{service}}. Give it a like: {{share_url}}', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'form-telegram'     => array(
				'name'     => __( 'Get form submissions on Telegram', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step(
						'telegram_send_message',
						array(
							/* translators: Keep the words in double braces as they are. */
							'message' => __( "{{form_title}}: {{name}} ({{email}})\n{{message}}", 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'form-draft-reply'  => array(
				'name'     => __( 'Draft answers to form submissions with AI', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Draft a short, helpful answer to this message from {{name}}. Do not promise anything, and mark what is missing with [brackets]. Message: {{message}}', 'jetpack-flow-pkg' ),
						)
					),
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( 'Draft answer to {{name}}', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "To: {{email}}\n\n{{ai_text}}\n\nTheir message:\n{{message}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'form-testimonial'  => array(
				'name'     => __( 'Turn praise into testimonials', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step(
						'ai_sentiment',
						array(
							'content' => '{{message}}',
						)
					),
					$step(
						'create_draft',
						array(
							/* translators: Keep the words in double braces as they are. */
							'title'   => __( 'Testimonial from {{name}}', 'jetpack-flow-pkg' ),
							'content' => '{{message}}',
						),
						$when( 'sentiment', 'is', 'positive' )
					),
				),
			),
			'form-topics'       => array(
				'name'           => __( 'See what people ask about most each month', 'jetpack-flow-pkg' ),
				'category'       => 'forms',
				'triggers'       => array( 'schedule_custom' ),
				'trigger_config' => $monthly,
				'steps'          => array(
					$past( 'form_responses', '30' ),
					$step( 'continue_if', array(), $when( 'count', 'at_least', '1' ) ),
					$step(
						'ai_summarize',
						array(
							'content' => '{{collected_items}}',
							'style'   => 'report',
							'focus'   => __( 'The most common topics, and how often each came up', 'jetpack-flow-pkg' ),
						)
					),
					$email_me(
						__( 'What people asked about this month', 'jetpack-flow-pkg' ),
						'{{ai_text}}'
					),
				),
			),
			'form-translate'    => array(
				'name'     => __( 'Translate form submissions for your team', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Translate this message into English and say which language it was in. Message: {{message}}', 'jetpack-flow-pkg' ),
						)
					),
					$step(
						'slack_send_message',
						array(
							/* translators: Keep the words in double braces as they are. */
							'message' => __( "{{name}} ({{email}}) wrote:\n{{ai_text}}", 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'form-spam-check'   => array(
				'name'     => __( 'Rescue real messages from spam', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_spam_caught' ),
				'steps'    => array(
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( 'Is this message from {{name}} spam?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "{{name}} ({{email}}) wrote:\n\n{{message}}\n\nIf it is real, move it out of spam: {{entry_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'subscriber-slack'  => array(
				'name'     => __( 'Celebrate new subscribers in Slack', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'newsletter_subscribed' ),
				'steps'    => array(
					$step(
						'slack_send_message',
						array(
							/* translators: Keep the words in double braces as they are. */
							'message' => __( 'Someone new subscribed to the newsletter of {{site_name}}.', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'payment-slack'     => array(
				'name'     => __( 'See new payments in Slack', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'jetpack_payment_received' ),
				'steps'    => array(
					$step(
						'slack_send_message',
						array(
							/* translators: Keep the words in double braces as they are. */
							'message' => __( '{{name}} paid {{amount}} {{currency}} for {{plan}}.', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'big-donations'     => array(
				'name'     => __( 'Get a text message about big donations', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'jetpack_donation_received' ),
				'steps'    => array(
					$step(
						'twilio_send_sms',
						array(
							/* translators: Keep the words in double braces as they are. */
							'message' => __( '{{name}} just donated {{amount}} {{currency}}.', 'jetpack-flow-pkg' ),
						),
						$when( 'amount', 'at_least', '100' )
					),
				),
			),
			'member-return'     => array(
				'name'     => __( 'Invite former members back after a month', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'jetpack_subscription_ended' ),
				'steps'    => array(
					$wait( '30' ),
					$thank(
						__( 'We would love to have you back', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nIt has been a month since your {{plan}} membership ended. See what is new, and join again whenever you like: {{site_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'order-thanks'      => array(
				'name'     => __( 'Reward customers for big orders', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					$step( 'continue_if', array(), $when( 'order_total', 'at_least', '200' ) ),
					$coupon,
					$thank(
						__( 'Thank you for your order', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nThank you for such a generous order. Here is 10% off your next one: {{coupon_code}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'order-notes'       => array(
				'name'     => __( 'Mark big orders for special care', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					$step(
						'woo_add_order_note',
						array(
							'note' => __( 'Big order: check it twice and add a thank-you card.', 'jetpack-flow-pkg' ),
						),
						$when( 'order_total', 'at_least', '500' )
					),
				),
			),
			'product-tips'      => array(
				'name'     => __( 'Help customers get the most out of a purchase', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'woo_product_purchased' ),
				'steps'    => array(
					$wait( '2' ),
					$kept,
					$thank(
						__( 'Questions about your order?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are, but translate "there": it replaces a missing name. */
						__( "Hi {{first_name | fallback: 'there'}},\n\nWe hope you enjoy {{products}}. If anything is unclear or not as you expected, just reply to this email and we will help.", 'jetpack-flow-pkg' )
					),
				),
			),
			'review-replies'    => array(
				'name'     => __( 'Draft replies to product reviews with AI', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'review_posted' ),
				'steps'    => array(
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Write a short, friendly reply from the shop to this review of {{product_name}} by {{name}}, who gave it {{rating}} out of 5 stars. Do not promise anything. Review: {{message}}', 'jetpack-flow-pkg' ),
						)
					),
					$step(
						'reply_to_comment',
						array(
							'content' => '{{ai_text}}',
							'status'  => 'hold',
						)
					),
				),
			),
			'review-apology'    => array(
				'name'     => __( 'Make up for a bad experience', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'review_posted' ),
				'steps'    => array(
					$step( 'continue_if', array(), $when( 'rating', 'below', '3' ) ),
					$coupon,
					$thank(
						__( 'We are sorry', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nWe are sorry that {{product_name}} let you down. Reply to this email and tell us how to put it right. Here is also 10% off your next order: {{coupon_code}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'product-post'      => array(
				'name'     => __( 'Draft a blog post about every new product', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'product_published' ),
				'steps'    => array(
					$step(
						'ai_generate_text',
						array(
							/* translators: Keep the words in double braces as they are. */
							'prompt' => __( 'Write a short, friendly blog post that introduces this product. Use only the facts given. Product: {{product_name}}. Description: {{product_text}}', 'jetpack-flow-pkg' ),
						)
					),
					$step(
						'create_draft',
						array(
							/* translators: Keep the words in double braces as they are. */
							'title'   => __( 'New in the shop: {{product_name}}', 'jetpack-flow-pkg' ),
							'content' => "{{ai_text}}\n\n{{product_url}}",
						)
					),
				),
			),
			'daily-orders'      => array(
				'name'           => __( 'See yesterday’s orders in Slack each morning', 'jetpack-flow-pkg' ),
				'category'       => 'shop',
				'triggers'       => array( 'schedule_daily' ),
				'trigger_config' => array( 'schedule_daily' => array( 'time' => '09:00' ) ),
				'steps'          => array(
					$past( 'orders', '1' ),
					$step(
						'slack_send_message',
						array(
							/* translators: Keep the words in double braces as they are. */
							'message' => __( 'Orders in the past day: {{count}}', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'quiet-shop'        => array(
				'name'           => __( 'Get a warning when no orders come in', 'jetpack-flow-pkg' ),
				'category'       => 'shop',
				'triggers'       => array( 'schedule_daily' ),
				'trigger_config' => array( 'schedule_daily' => array( 'time' => '10:00' ) ),
				'steps'          => array(
					$past( 'orders', '1' ),
					$email_me(
						__( 'No orders in the past day', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( 'Your shop had no orders in the past 24 hours. If that is unusual, place a test order to check that the checkout works: {{site_url}}', 'jetpack-flow-pkg' ),
						$when( 'count', 'below', '1' )
					),
				),
			),
			'lesson-praise'     => array(
				'name'     => __( 'Cheer learners on after every lesson', 'jetpack-flow-pkg' ),
				'category' => 'courses',
				'triggers' => array( 'sensei_lesson_completed' ),
				'steps'    => array(
					$thank(
						__( 'Well done!', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nYou have finished “{{lesson_title}}”. Keep going, the next lesson is waiting for you: {{site_url}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'course-feedback'   => array(
				'name'     => __( 'Ask learners what they thought of a course', 'jetpack-flow-pkg' ),
				'category' => 'courses',
				'triggers' => array( 'sensei_course_completed' ),
				'steps'    => array(
					$wait( '1' ),
					$thank(
						/* translators: Keep the words in double braces as they are. */
						__( 'What did you think of {{course_title}}?', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( "Hi {{name}},\n\nCongratulations on finishing the course! What did you like, and what could be better? Just reply to this email.", 'jetpack-flow-pkg' )
					),
				),
			),
			'form-mailchimp'    => array(
				'name'     => __( 'Invite people who write to you to your Mailchimp newsletter', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step(
						'mailchimp_subscribe',
						array(
							'tags'    => __( 'Website form', 'jetpack-flow-pkg' ),
							'confirm' => 'yes',
						)
					),
				),
			),
			'mailchimp-buyers'  => array(
				'name'     => __( 'Invite customers to your Mailchimp newsletter', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'woo_product_purchased' ),
				'steps'    => array(
					$step(
						'mailchimp_subscribe',
						array(
							'tags'    => __( 'Customer', 'jetpack-flow-pkg' ),
							'confirm' => 'yes',
						)
					),
				),
			),
			'mailchimp-vip'     => array(
				'name'     => __( 'Tag your best customers in Mailchimp', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					$step( 'continue_if', array(), $when( 'customer_spent', 'at_least', '500' ) ),
					$step( 'mailchimp_check_contact' ),
					$step( 'mailchimp_update_tags', array( 'add' => 'VIP' ), $when( 'mailchimp_status', 'is', 'subscribed' ) ),
				),
			),
			'mailchimp-winback' => array(
				'name'     => __( 'Tag customers in Mailchimp who have not come back', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					$wait( '90' ),
					$step( 'continue_if', array(), $when( 'later_orders', 'below', '1' ) ),
					$step( 'mailchimp_check_contact' ),
					$step( 'mailchimp_update_tags', array( 'add' => __( 'Win back', 'jetpack-flow-pkg' ) ), $when( 'mailchimp_status', 'is', 'subscribed' ) ),
				),
			),
			'mailchimp-new'     => array(
				'name'     => __( 'Add new Mailchimp subscribers to your CRM', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'mailchimp_subscribed' ),
				'steps'    => array(
					$step( 'crm_add_contact' ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( 'New subscriber to {{list_name}}: {{email}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'mailchimp-left'    => array(
				'name'     => __( 'Know when someone leaves your Mailchimp audience', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'mailchimp_unsubscribed' ),
				'steps'    => array(
					$email_me(
						/* translators: Keep the words in double braces as they are. */
						__( '{{email}} unsubscribed', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are. */
						__( '{{name}} ({{email}}) no longer gets emails from {{list_name}}.', 'jetpack-flow-pkg' )
					),
				),
			),
			'unsubscribe-both'  => array(
				'name'     => __( 'Unsubscribe people from ActiveCampaign when they leave Mailchimp', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'mailchimp_unsubscribed' ),
				'steps'    => array( $step( 'activecampaign_unsubscribe' ) ),
			),
			'campaign-leads'    => array(
				'name'     => __( 'Turn form submissions into ActiveCampaign contacts', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array( $step( 'activecampaign_add_contact', array( 'tags' => __( 'Website lead', 'jetpack-flow-pkg' ) ) ) ),
			),
			'campaign-learners' => array(
				'name'     => __( 'Tag learners in ActiveCampaign when they finish a course', 'jetpack-flow-pkg' ),
				'category' => 'courses',
				'triggers' => array( 'sensei_course_completed' ),
				'steps'    => array( $step( 'activecampaign_add_contact', array( 'tags' => __( 'Finished a course', 'jetpack-flow-pkg' ) ) ) ),
			),
			'campaign-members'  => array(
				'name'     => __( 'Tag new members in ActiveCampaign', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'jetpack_subscription_started' ),
				'steps'    => array( $step( 'activecampaign_add_contact', array( 'tags' => __( 'Member', 'jetpack-flow-pkg' ) ) ) ),
			),
			'campaign-former'   => array(
				'name'     => __( 'Update tags in ActiveCampaign when a member leaves', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'jetpack_subscription_ended' ),
				'steps'    => array(
					$step(
						'activecampaign_update_tags',
						array(
							'add'    => __( 'Former member', 'jetpack-flow-pkg' ),
							'remove' => __( 'Member', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'campaign-coupon'   => array(
				'name'     => __( 'Send a coupon when a contact gets a tag in ActiveCampaign', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'activecampaign_tag_added' ),
				'steps'    => array(
					$step( 'continue_if', array(), $when( 'tag', 'is', 'VIP' ) ),
					$coupon,
					$thank(
						__( 'A thank-you from us', 'jetpack-flow-pkg' ),
						/* translators: Keep the words in double braces as they are, but translate "there": it replaces a missing name. */
						__( "Hi {{first_name | fallback: 'there'}},\n\nYou are one of our best customers. Here is 10% off your next order: {{coupon_code}}", 'jetpack-flow-pkg' )
					),
				),
			),
			'monitor-sync'      => array(
				'name'     => __( 'Copy newsletter subscribers to Campaign Monitor', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'newsletter_subscribed' ),
				'steps'    => array( $step( 'campaign_monitor_subscribe' ) ),
			),
			'monitor-telegram'  => array(
				'name'     => __( 'Hear about new Campaign Monitor subscribers on Telegram', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'campaign_monitor_subscribed' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'telegram_send_message', array( 'message' => __( 'New subscriber to {{list_name}}: {{email}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'mesh-leads'        => array(
				'name'     => __( 'Remember who wrote to you in Mesh', 'jetpack-flow-pkg' ),
				'category' => 'forms',
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'mesh_add_contact', array( 'note' => __( "Wrote on {{site_name}}:\n{{message}}", 'jetpack-flow-pkg' ) ) ),
				),
			),
			'mesh-customers'    => array(
				'name'     => __( 'Get to know your best customers in Mesh', 'jetpack-flow-pkg' ),
				'category' => 'shop',
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					$step( 'continue_if', array(), $when( 'customer_spent', 'at_least', '500' ) ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'mesh_add_contact', array( 'note' => __( 'Ordered {{products}} for {{order_total}} {{currency}}. Orders so far: {{customer_orders}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'mesh-donors'       => array(
				'name'     => __( 'Keep in touch with donors through Mesh', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'jetpack_donation_received' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'mesh_add_contact', array( 'note' => __( 'Donated {{amount}} {{currency}}.', 'jetpack-flow-pkg' ) ) ),
					$step( 'mesh_set_reminder', array( 'cadence' => 'quarterly' ) ),
				),
			),
			'mesh-members'      => array(
				'name'     => __( 'Keep a group of your members in Mesh', 'jetpack-flow-pkg' ),
				'category' => 'audience',
				'triggers' => array( 'jetpack_subscription_started' ),
				'steps'    => array( $step( 'mesh_add_contact' ), $step( 'mesh_update_group' ) ),
			),
		);

		$all = array();
		foreach ( $examples as $id => $example ) {
			$all[] = compact( 'id' ) + $example + array( 'trigger_config' => array() );
		}
		return $all;
	}
}
