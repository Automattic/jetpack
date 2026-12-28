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
		$past     = static fn( $source ) => $step(
			'collect_items',
			array(
				'source' => $source,
				'period' => 'days',
				'days'   => '7',
			)
		);

		// Words in double braces, such as {{name}}, are replaced when a flow runs and must stay as they are.
		$examples = array(
			'form-leads'       => array(
				'name'     => __( 'Turn form submissions into leads', 'jetpack-flow-pkg' ),
				'triggers' => array( 'form_submitted' ),
				'steps'    => array(
					$step( 'crm_add_contact', array( 'first_name' => '{{first_name}}' ) ),
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( "New lead: {{name}} ({{email}})\n{{message}}", 'jetpack-flow-pkg' ) ) ),
				),
			),
			'slack-orders'     => array(
				'name'     => __( 'Celebrate new orders in Slack', 'jetpack-flow-pkg' ),
				'triggers' => array( 'woo_new_order' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'slack_send_message', array( 'message' => __( 'New order #{{order_id}}: {{products}} for {{order_total}} {{currency}}', 'jetpack-flow-pkg' ) ) ),
				),
			),
			'telegram-posts'   => array(
				'name'     => __( 'Announce new posts on Telegram', 'jetpack-flow-pkg' ),
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					$step( 'telegram_send_message', array( 'message' => "{{post_title}}\n{{post_url}}" ) ),
				),
			),
			'unhappy-comments' => array(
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
			'review-thanks'    => array(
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
			'subscribers-sync' => array(
				'name'     => __( 'Keep newsletter subscribers in sync', 'jetpack-flow-pkg' ),
				'triggers' => array( 'newsletter_subscribed' ),
				'steps'    => array( $step( 'mailpoet_subscribe' ), $step( 'crm_add_contact' ) ),
			),
			'social-posts'     => array(
				'name'     => __( 'Share new posts with a caption by AI', 'jetpack-flow-pkg' ),
				'triggers' => array( 'post_published' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'ai_generate_text', array( 'prompt' => __( 'Write a short, friendly social media caption for this blog post, without hashtags. Title: {{post_title}}. Text: {{post_text}}', 'jetpack-flow-pkg' ) ) ),
					$step( 'social_share', array( 'message' => '{{ai_text}}' ) ),
				),
			),
			'weekly-roundup'   => array(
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
			'security-threats' => array(
				'name'     => __( 'Get a text message about security threats', 'jetpack-flow-pkg' ),
				'triggers' => array( 'jetpack_threat_found' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$step( 'twilio_send_sms', array( 'message' => __( 'Security threats found on your site: {{threat_count}}', 'jetpack-flow-pkg' ) ) ),
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( 'Security threats found: {{threat_count}}', 'jetpack-flow-pkg' ), '{{threats}}' ),
				),
			),
			'form-summary'     => array(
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
			'course-completed' => array(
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
			'review-requests'  => array(
				'name'     => __( 'Know when a post is ready for review', 'jetpack-flow-pkg' ),
				'triggers' => array( 'post_pending' ),
				'steps'    => array(
					/* translators: Keep the words in double braces as they are. */
					$email_me( __( 'Ready for review: {{post_title}}', 'jetpack-flow-pkg' ), __( '{{author_name}} sent “{{post_title}}” for review: {{edit_url}}', 'jetpack-flow-pkg' ) ),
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
