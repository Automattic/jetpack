<?php
/**
 * What the values of a flow mean.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Post_Triggers;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Describes the {{tokens}} of Flow's own triggers and actions, for people, for AI, and for checking conditions.
 */
class Values {

	/**
	 * Values that a visitor, a customer or another service writes, so they may hold anything.
	 */
	const FROM_OUTSIDE = array( 'name', 'first_name', 'last_name', 'username', 'email', 'phone', 'website', 'message', 'reply_to', 'customer_note', 'shipping_address', 'all_fields', 'title', 'content', 'url', 'reason', 'error', 'tag', 'list_name' );

	/**
	 * Descriptions by name. A name that is missing here has no fixed meaning.
	 *
	 * @return array<string,array{type:string,description:string,options:array[],outside:bool}> Type is text, number, email, url or choice.
	 */
	public static function all() {
		$text   = array(
			'site_name'        => __( 'Name of this site.', 'jetpack-flow-pkg' ),
			'post_title'       => __( 'Title of the post or page.', 'jetpack-flow-pkg' ),
			'post_text'        => __( 'All text of the post or page.', 'jetpack-flow-pkg' ),
			'post_excerpt'     => __( 'Excerpt, empty when nobody wrote one.', 'jetpack-flow-pkg' ),
			'author_name'      => __( 'Who wrote the post.', 'jetpack-flow-pkg' ),
			'categories'       => __( 'Categories, separated by commas.', 'jetpack-flow-pkg' ),
			'tags'             => __( 'Tags, separated by commas.', 'jetpack-flow-pkg' ),
			'name'             => __( 'Full name of the person this is about.', 'jetpack-flow-pkg' ),
			'first_name'       => __( 'First name, which may be empty.', 'jetpack-flow-pkg' ),
			'last_name'        => __( 'Last name, which may be empty.', 'jetpack-flow-pkg' ),
			'username'         => __( 'Name the user signs in with.', 'jetpack-flow-pkg' ),
			'phone'            => __( 'Phone number the person typed, not checked.', 'jetpack-flow-pkg' ),
			'message'          => __( 'What the person wrote.', 'jetpack-flow-pkg' ),
			'reply_to'         => __( 'The comment this one answers, empty when it answers none.', 'jetpack-flow-pkg' ),
			'all_fields'       => __( 'Every value, one on each line with its name.', 'jetpack-flow-pkg' ),
			'form_title'       => __( 'Name of the form or of the page it is on.', 'jetpack-flow-pkg' ),
			'order_number'     => __( 'Order number the customer sees.', 'jetpack-flow-pkg' ),
			'order_date'       => __( 'Day the order was placed, as written on this site.', 'jetpack-flow-pkg' ),
			'products'         => __( 'Products and quantities, such as "Mug × 2, Hat".', 'jetpack-flow-pkg' ),
			'coupons_used'     => __( 'Coupon codes used, separated by commas.', 'jetpack-flow-pkg' ),
			'payment_method'   => __( 'Payment method the customer chose.', 'jetpack-flow-pkg' ),
			'shipping_method'  => __( 'Shipping method the customer chose.', 'jetpack-flow-pkg' ),
			'shipping_address' => __( 'Where the order is sent, on several lines.', 'jetpack-flow-pkg' ),
			'customer_note'    => __( 'Note the customer left at checkout.', 'jetpack-flow-pkg' ),
			'last_order_date'  => __( 'Day of the customer\'s latest other order, empty when there is none.', 'jetpack-flow-pkg' ),
			'currency'         => __( 'Currency code, such as EUR.', 'jetpack-flow-pkg' ),
			'product_name'     => __( 'Name of the product.', 'jetpack-flow-pkg' ),
			'product_text'     => __( 'Description of the product.', 'jetpack-flow-pkg' ),
			'sku'              => __( 'Stock code of the product.', 'jetpack-flow-pkg' ),
			'course_title'     => __( 'Name of the course.', 'jetpack-flow-pkg' ),
			'lesson_title'     => __( 'Name of the lesson.', 'jetpack-flow-pkg' ),
			'plan'             => __( 'Name of the payment plan.', 'jetpack-flow-pkg' ),
			'interval'         => __( 'How often the payment repeats, such as "1 month", or "one-time".', 'jetpack-flow-pkg' ),
			'reason'           => __( 'What went wrong, in words.', 'jetpack-flow-pkg' ),
			'error'            => __( 'What went wrong, in words.', 'jetpack-flow-pkg' ),
			'flow_name'        => __( 'Name of the flow that failed.', 'jetpack-flow-pkg' ),
			'failed_step'      => __( 'The action that failed, empty when the flow failed before its first one.', 'jetpack-flow-pkg' ),
			'threats'          => __( 'The threats found, one on each line.', 'jetpack-flow-pkg' ),
			'date'             => __( 'Today, as written on this site.', 'jetpack-flow-pkg' ),
			'time'             => __( 'The time now, as written on this site.', 'jetpack-flow-pkg' ),
			'weekday'          => __( 'Today\'s weekday, in the language of this site.', 'jetpack-flow-pkg' ),
			'ai_text'          => __( 'What the AI wrote.', 'jetpack-flow-pkg' ),
			'plugin'           => __( 'File of the plugin, such as akismet/akismet.php.', 'jetpack-flow-pkg' ),
			'version'          => __( 'The new version.', 'jetpack-flow-pkg' ),
			'method'           => __( 'How the request was sent: GET or POST.', 'jetpack-flow-pkg' ),
			'backup_status'    => __( 'Jetpack\'s code for what went wrong, such as not-accessible.', 'jetpack-flow-pkg' ),
			'started'          => __( 'When the backup started.', 'jetpack-flow-pkg' ),
			'went_down_at'     => __( 'When the site went down.', 'jetpack-flow-pkg' ),
			'service'          => __( 'Social network the post was shared to.', 'jetpack-flow-pkg' ),
			'account'          => __( 'Account the post was shared with.', 'jetpack-flow-pkg' ),
			'ip'               => __( 'Internet address the login or the blocked attempts came from.', 'jetpack-flow-pkg' ),
			'device'           => __( 'Browser and system used to log in, such as "Firefox, Windows". The browser reports it, so it can be made up.', 'jetpack-flow-pkg' ),
			'login_time'       => __( 'When the person logged in, as written on this site.', 'jetpack-flow-pkg' ),
			'tag'              => __( 'Name of the tag that was added.', 'jetpack-flow-pkg' ),
			'list_id'          => __( 'The service\'s ID of the mailing list or audience.', 'jetpack-flow-pkg' ),
			'list_name'        => __( 'Name of the mailing list or audience, which may be empty.', 'jetpack-flow-pkg' ),
			'short_text'       => __( 'The text with short wp.me links in place of long ones.', 'jetpack-flow-pkg' ),
			'coupon_code'      => __( 'Code of the coupon that was made.', 'jetpack-flow-pkg' ),
		);
		$number = array(
			'order_total'     => __( 'Total of the order.', 'jetpack-flow-pkg' ),
			'item_count'      => __( 'How many items the order has.', 'jetpack-flow-pkg' ),
			'customer_orders' => __( 'How many orders the customer has placed, this one included. Refunded and cancelled ones do not count.', 'jetpack-flow-pkg' ),
			'customer_spent'  => __( 'What the customer has paid in all orders.', 'jetpack-flow-pkg' ),
			'later_orders'    => __( 'How many orders the customer has placed since this one. 0 means they have not come back.', 'jetpack-flow-pkg' ),
			'price'           => __( 'Price of the product.', 'jetpack-flow-pkg' ),
			'rating'          => __( 'Stars of the review, 1 to 5.', 'jetpack-flow-pkg' ),
			'amount'          => __( 'Amount of money this is about.', 'jetpack-flow-pkg' ),
			'total_paid'      => __( 'What the person has paid so far.', 'jetpack-flow-pkg' ),
			'threat_count'    => __( 'How many threats were found.', 'jetpack-flow-pkg' ),
			'severity'        => __( 'How serious the worst threat is. A higher number is worse.', 'jetpack-flow-pkg' ),
			'views'           => __( 'Views in this period.', 'jetpack-flow-pkg' ),
			'usual_views'     => __( 'Views the site usually has in such a period.', 'jetpack-flow-pkg' ),
			'times_usual'     => __( 'How many times the usual views, such as 3.5.', 'jetpack-flow-pkg' ),
			'post_views'      => __( 'Views of the most popular post.', 'jetpack-flow-pkg' ),
			'blocked_count'   => __( 'How many attempts were blocked.', 'jetpack-flow-pkg' ),
			'count'           => __( 'How many items were collected.', 'jetpack-flow-pkg' ),
			'urgent_count'    => __( 'How many of the items are of high urgency.', 'jetpack-flow-pkg' ),
			'counted'         => __( 'What the step counted.', 'jetpack-flow-pkg' ),
		);
		$url    = array(
			'site_url'    => __( 'Address of the site.', 'jetpack-flow-pkg' ),
			'post_url'    => __( 'Address of the post or page.', 'jetpack-flow-pkg' ),
			'edit_url'    => __( 'Where to edit it in WordPress, for people who work on the site.', 'jetpack-flow-pkg' ),
			'order_url'   => __( 'Where the customer sees the order. Empty for guests, who have no account.', 'jetpack-flow-pkg' ),
			'product_url' => __( 'Address of the product.', 'jetpack-flow-pkg' ),
			'website'     => __( 'Website the person typed.', 'jetpack-flow-pkg' ),
			'course_url'  => __( 'Address of the course.', 'jetpack-flow-pkg' ),
			'lesson_url'  => __( 'Address of the lesson.', 'jetpack-flow-pkg' ),
			'flow_url'    => __( 'Where to look at the flow that failed and edit it, empty when it was deleted.', 'jetpack-flow-pkg' ),
			'entry_url'   => __( 'Address of the saved form response.', 'jetpack-flow-pkg' ),
			'share_url'   => __( 'Address of the shared post on the social network.', 'jetpack-flow-pkg' ),
			'draft_url'   => __( 'Where to edit the draft.', 'jetpack-flow-pkg' ),
		);
		$choice = array(
			'order_status'     => array( __( 'Status of the order. After a wait, it is the status at that time.', 'jetpack-flow-pkg' ), self::order_statuses() ),
			'comment_status'   => array(
				__( 'Whether the comment is shown. Pending means it waits for you.', 'jetpack-flow-pkg' ),
				array(
					'approved' => __( 'Approved', 'jetpack-flow-pkg' ),
					'pending'  => __( 'Pending', 'jetpack-flow-pkg' ),
					'spam'     => __( 'Spam', 'jetpack-flow-pkg' ),
				),
			),
			'payment_type'     => array(
				__( 'Whether the money is a payment or a donation.', 'jetpack-flow-pkg' ),
				array(
					'payment'  => __( 'Payment', 'jetpack-flow-pkg' ),
					'donation' => __( 'Donation', 'jetpack-flow-pkg' ),
				),
			),
			'sentiment'        => array(
				__( 'The most common mood of what was read.', 'jetpack-flow-pkg' ),
				array(
					'positive' => __( 'Positive', 'jetpack-flow-pkg' ),
					'neutral'  => __( 'Neutral', 'jetpack-flow-pkg' ),
					'negative' => __( 'Negative', 'jetpack-flow-pkg' ),
					'mixed'    => __( 'Mixed', 'jetpack-flow-pkg' ),
					'none'     => __( 'Nothing to read', 'jetpack-flow-pkg' ),
				),
			),
			'urgency'          => array(
				__( 'How soon someone has to act on the most urgent thing that was read.', 'jetpack-flow-pkg' ),
				array(
					'high'   => __( 'High', 'jetpack-flow-pkg' ),
					'medium' => __( 'Medium', 'jetpack-flow-pkg' ),
					'low'    => __( 'Low', 'jetpack-flow-pkg' ),
					'none'   => __( 'Nothing to read', 'jetpack-flow-pkg' ),
				),
			),
			'mailchimp_status' => array(
				__( 'Whether the person gets emails from the Mailchimp audience.', 'jetpack-flow-pkg' ),
				array(
					'subscribed'    => __( 'Subscribed', 'jetpack-flow-pkg' ),
					'unsubscribed'  => __( 'Unsubscribed', 'jetpack-flow-pkg' ),
					'pending'       => __( 'Has not confirmed yet', 'jetpack-flow-pkg' ),
					'cleaned'       => __( 'Address does not work', 'jetpack-flow-pkg' ),
					'transactional' => __( 'Never subscribed', 'jetpack-flow-pkg' ),
					'archived'      => __( 'Archived', 'jetpack-flow-pkg' ),
					'none'          => __( 'Not in the audience', 'jetpack-flow-pkg' ),
				),
			),
			'post_type'        => array( __( 'What kind of content it is.', 'jetpack-flow-pkg' ), self::post_types() ),
		);

		$values = array();
		foreach ( compact( 'text', 'number', 'url' ) as $type => $descriptions ) {
			foreach ( $descriptions as $name => $description ) {
				$values[ $name ] = self::value( $name, $type, $description );
			}
		}
		$values['email']        = self::value( 'email', 'email', __( 'Email address the person gave, not checked.', 'jetpack-flow-pkg' ) );
		$values['author_email'] = self::value( 'author_email', 'email', __( 'Email address of who wrote the post.', 'jetpack-flow-pkg' ) );
		foreach ( $choice as $name => list( $description, $options ) ) {
			$values[ $name ] = self::value( $name, $options ? 'choice' : 'text', $description, $options );
		}
		return $values;
	}

	/**
	 * Descriptions of what a flow's triggers give, leaving out names that another plugin or service may use in its own way.
	 *
	 * @param string[] $triggers Trigger IDs.
	 * @return array<string,array>
	 */
	public static function of_triggers( $triggers ) {
		$catalog = Catalog::triggers();
		$known   = array();
		$foreign = array();
		foreach ( $triggers as $id ) {
			$trigger = Catalog::trigger( $id, $catalog ) ?? array();
			$tokens  = $trigger['tokens'] ?? array();
			if ( empty( $trigger['described'] ) ) {
				$foreign = array_merge( $foreign, $tokens );
			} else {
				$known = array_merge( $known, $tokens );
			}
		}
		return array_intersect_key( self::all(), array_flip( array_diff( $known, $foreign ) ) );
	}

	/**
	 * One description.
	 *
	 * @param string               $name        Name.
	 * @param string               $type        Type.
	 * @param string               $description Description.
	 * @param array<string,string> $options     Labels by possible value.
	 * @return array
	 */
	private static function value( $name, $type, $description, $options = array() ) {
		return array(
			'type'        => $type,
			'description' => $description,
			'options'     => array_map(
				static fn( $value, $label ) => array(
					'value' => (string) $value,
					'label' => $label,
				),
				array_keys( $options ),
				$options
			),
			'outside'     => in_array( $name, self::FROM_OUTSIDE, true ),
		);
	}

	/**
	 * Order statuses, also those that other plugins add.
	 *
	 * @return array<string,string>
	 */
	private static function order_statuses() {
		$statuses = array();
		foreach ( function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array() as $status => $label ) {
			$statuses[ (string) preg_replace( '/^wc-/', '', $status ) ] = $label;
		}
		return $statuses;
	}

	/**
	 * Post types that can start a flow.
	 *
	 * @return array<string,string>
	 */
	private static function post_types() {
		return array(
			'post' => __( 'Post', 'jetpack-flow-pkg' ),
			'page' => __( 'Page', 'jetpack-flow-pkg' ),
		) + array_column( Post_Triggers::post_types(), 'label', 'value' );
	}
}
