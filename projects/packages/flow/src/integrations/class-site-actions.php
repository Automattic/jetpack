<?php
/**
 * Actions on this site's orders, coupons, products, comments, form responses and security scans.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Integrations;

use Automattic\Jetpack\Forms\ContactForm\Feedback;
use Automattic\Jetpack\Protect\Dashboard;
use Automattic\Jetpack\Protect\Sections\Scan;

/**
 * Each method takes the step's config with tokens replaced, and returns the values the step made.
 */
class Site_Actions {

	/**
	 * Add a note to a WooCommerce order.
	 *
	 * @param array $c Config: `order_id`, `note`, `audience`.
	 * @return array|\WP_Error
	 */
	public static function add_order_note( $c ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $c['order_id'] ?? 0 ) ) : null;
		if ( ! $order instanceof \WC_Order ) {
			return new \WP_Error( 'no_order', __( 'No order has that number.', 'jetpack-flow-pkg' ) );
		}
		$note = trim( wp_kses_post( $c['note'] ?? '' ) );
		if ( '' === $note ) {
			return new \WP_Error( 'empty_note', __( 'The note is empty.', 'jetpack-flow-pkg' ) );
		}
		return $order->add_order_note( $note, 'customer' === ( $c['audience'] ?? '' ) ? 1 : 0 )
			? array()
			: new \WP_Error( 'note_failed', __( 'Could not add the note.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Create a WooCommerce coupon with a random code.
	 *
	 * @param array $c Config: `discount_type`, `amount`, `email`, `days`, `usage_limit`.
	 * @return array|\WP_Error
	 */
	public static function create_coupon( $c ) {
		if ( ! class_exists( 'WC_Coupon' ) ) {
			return self::woo_missing();
		}
		$type   = 'fixed_cart' === ( $c['discount_type'] ?? '' ) ? 'fixed_cart' : 'percent';
		$amount = trim( $c['amount'] ?? '' );
		if ( ! is_numeric( $amount ) || $amount <= 0 || ( 'percent' === $type && $amount > 100 ) ) {
			return new \WP_Error( 'invalid_amount', __( 'Enter the discount as a number, such as 10.', 'jetpack-flow-pkg' ) );
		}
		$email = trim( $c['email'] ?? '' );
		if ( ! is_email( $email ) && '' !== trim( $c['email_template'] ?? '' ) ) {
			// Without this, a missing address would leave a coupon that anyone can use.
			return new \WP_Error( 'invalid_email', __( 'Invalid email address.', 'jetpack-flow-pkg' ) );
		}

		$code = strtoupper( wp_generate_password( 12, false ) );
		try {
			$coupon = new \WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( $type );
			$coupon->set_amount( $amount );
			$limit = trim( $c['usage_limit'] ?? '' );
			$coupon->set_usage_limit( '' === $limit ? 1 : absint( $limit ) );
			$coupon->set_email_restrictions( '' === $email ? array() : array( $email ) );
			$days = absint( $c['days'] ?? 0 );
			$coupon->set_date_expires( $days ? time() + $days * DAY_IN_SECONDS : null );
			$coupon->set_description( __( 'Created by Jetpack Flow.', 'jetpack-flow-pkg' ) );
			$coupon->save();
		} catch ( \Exception $e ) {
			return new \WP_Error( 'coupon_failed', $e->getMessage() );
		}
		return $coupon->get_id()
			? array( 'coupon_code' => $code )
			: new \WP_Error( 'coupon_failed', __( 'Could not create the coupon.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Create a draft WooCommerce product.
	 *
	 * @param array $c     Config: `name`, `description`, `price`.
	 * @param int   $owner Author of the draft.
	 * @return array|\WP_Error
	 */
	public static function create_product( $c, $owner ) {
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			return self::woo_missing();
		}
		$price = trim( $c['price'] ?? '' );
		if ( '' !== $price && ( ! is_numeric( $price ) || $price < 0 ) ) {
			return new \WP_Error( 'invalid_price', __( 'Enter the price as a number, such as 19.99.', 'jetpack-flow-pkg' ) );
		}
		try {
			$product = new \WC_Product_Simple();
			$product->set_name( sanitize_text_field( $c['name'] ?? '' ) );
			$product->set_description( wp_kses_post( $c['description'] ?? '' ) );
			$product->set_regular_price( $price );
			$product->set_status( 'draft' );
			$id = $product->save();
		} catch ( \Exception $e ) {
			return new \WP_Error( 'product_failed', $e->getMessage() );
		}
		if ( ! $id ) {
			return new \WP_Error( 'product_failed', __( 'Could not create the product.', 'jetpack-flow-pkg' ) );
		}
		wp_update_post(
			array(
				'ID'          => $id,
				'post_author' => $owner,
			)
		);
		return array(
			'draft_id'  => $id,
			'draft_url' => admin_url( 'post.php?post=' . $id . '&action=edit' ),
		);
	}

	/**
	 * Reply to a comment or product review.
	 *
	 * @param array $c     Config: `comment_id`, `content`, `status`.
	 * @param int   $owner Whose name the reply carries.
	 * @return array|\WP_Error
	 */
	public static function reply_to_comment( $c, $owner ) {
		$parent = get_comment( absint( $c['comment_id'] ?? 0 ) );
		if ( ! $parent || ! in_array( $parent->comment_type, array( 'comment', 'review' ), true ) ) {
			return new \WP_Error( 'no_comment', __( 'No comment or review has that ID.', 'jetpack-flow-pkg' ) );
		}
		$publish = 'publish' === ( $c['status'] ?? '' );
		if ( $publish && 'approved' !== wp_get_comment_status( $parent ) ) {
			return new \WP_Error( 'not_approved', __( 'Approve the comment before publishing a reply to it.', 'jetpack-flow-pkg' ) );
		}
		$content = trim( wp_kses_post( $c['content'] ?? '' ) );
		if ( '' === $content ) {
			return new \WP_Error( 'empty_reply', __( 'The reply is empty.', 'jetpack-flow-pkg' ) );
		}
		$author = get_userdata( $owner );
		$id     = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => (int) $parent->comment_post_ID,
					'comment_parent'       => (int) $parent->comment_ID,
					'comment_type'         => 'comment',
					'comment_content'      => $content,
					'comment_approved'     => $publish ? 1 : 0,
					'comment_author'       => $author ? $author->display_name : '',
					'comment_author_email' => $author ? $author->user_email : '',
					'comment_author_url'   => $author ? $author->user_url : '',
					'user_id'              => $owner,
				)
			)
		);
		return $id ? array() : new \WP_Error( 'reply_failed', __( 'Could not add the reply.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Mark a form response as read or spam, or move it to the trash.
	 *
	 * @param array $c Config: `entry_id`, `change`.
	 * @return array|\WP_Error
	 */
	public static function update_form_response( $c ) {
		$id = absint( $c['entry_id'] ?? 0 );
		if ( 'feedback' !== get_post_type( $id ) ) {
			return new \WP_Error( 'no_response', __( 'No form response has that ID.', 'jetpack-flow-pkg' ) );
		}
		$change = $c['change'] ?? '';
		$done   = false;
		// Saving would filter the visitor's stored answers again and could alter them.
		kses_remove_filters();
		try {
			if ( 'spam' === $change ) {
				$done = wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'spam',
					)
				);
			} elseif ( 'trash' === $change ) {
				$done = wp_trash_post( $id );
			} else {
				$response = class_exists( Feedback::class ) ? Feedback::get( $id ) : null;
				$done     = $response && $response->mark_as_read();
			}
		} finally {
			kses_init_filters();
		}
		return $done ? array() : new \WP_Error( 'response_failed', __( 'Could not update the form response.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Whether Jetpack Protect is here and new enough to start a scan.
	 *
	 * @return bool
	 */
	public static function can_scan() {
		return class_exists( Scan::class ) && method_exists( Scan::class, 'start_scan' ) && method_exists( Dashboard::class, 'has_scan_plan' );
	}

	/**
	 * Start a malware scan on WordPress.com.
	 *
	 * @return array|\WP_Error
	 */
	public static function start_scan() {
		if ( ! self::can_scan() ) {
			return new \WP_Error( 'protect_missing', __( 'Jetpack Protect is not active.', 'jetpack-flow-pkg' ) );
		}
		if ( ! Dashboard::has_scan_plan() ) {
			return new \WP_Error( 'plan_required', __( 'Starting a scan needs a Jetpack Scan plan.', 'jetpack-flow-pkg' ) );
		}
		$report = Scan::start_scan();
		return is_wp_error( $report ) ? $report : array();
	}

	/**
	 * Error for a site without WooCommerce.
	 *
	 * @return \WP_Error
	 */
	private static function woo_missing() {
		return new \WP_Error( 'woo_missing', __( 'WooCommerce is not active.', 'jetpack-flow-pkg' ) );
	}
}
