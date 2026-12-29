<?php
/**
 * What a run is about: an order, a product, a post, a comment or a user.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Decisions\Decision_Service;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Reads the subject of a run as it is now, so that a run only has to store its ID.
 */
class Subjects {

	/**
	 * The value that holds the ID of each kind.
	 */
	const IDS = array(
		'order'   => 'order_id',
		'product' => 'product_id',
		'post'    => 'post_id',
		'comment' => 'comment_id',
		'user'    => 'user_id',
	);

	/**
	 * Kind by trigger. Other triggers bring data that cannot be looked up later.
	 */
	const TRIGGERS = array(
		'payment_received'          => 'order',
		'woo_product_purchased'     => 'order',
		'woo_new_order'             => 'order',
		'product_published'         => 'product',
		'post_published'            => 'post',
		'page_published'            => 'post',
		'post_type_published'       => 'post',
		'post_pending'              => 'post',
		'podcast_episode_published' => 'post',
		'comment_posted'            => 'comment',
		'comment_spam_caught'       => 'comment',
		'review_posted'             => 'comment',
		'user_registered'           => 'user',
		User_Logins::TRIGGER        => 'user',
		'sensei_course_enrolled'    => 'user',
		'sensei_course_completed'   => 'user',
		'sensei_lesson_completed'   => 'user',
	);

	/**
	 * Names of the values that read() can give for each kind.
	 */
	const VALUES = array(
		'order'   => Orders::VALUES,
		'product' => array( 'product_name', 'product_text', 'price', 'currency', 'sku', 'categories', 'product_url', 'edit_url' ),
		'post'    => array( 'post_type', 'post_title', 'post_text', 'post_excerpt', 'post_url', 'edit_url', 'author_name', 'author_email', 'categories', 'tags' ),
		'comment' => array( 'name', 'email', 'website', 'message', 'comment_status', 'reply_to', 'post_id', 'post_title', 'post_url', 'product_id', 'product_name', 'product_url', 'rating' ),
		'user'    => array( 'name', 'first_name', 'last_name', 'email', 'username' ),
	);

	/**
	 * What a run is about.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $payload Values of the run.
	 * @return array{kind:string,id:int}|null Null when nothing can be looked up.
	 */
	public static function of( $trigger, $payload ) {
		$kind = self::TRIGGERS[ $trigger ] ?? '';
		$id   = '' === $kind ? 0 : (int) ( $payload[ self::IDS[ $kind ] ] ?? 0 );
		return $id > 0 ? compact( 'kind', 'id' ) : null;
	}

	/**
	 * Values of a subject as it is now.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   ID.
	 * @return array|null Null when it was deleted or is in the trash.
	 */
	public static function read( $kind, $id ) {
		switch ( $kind ) {
			case 'order':
				return Orders::read( $id );
			case 'product':
				return self::product( $id );
			case 'post':
				return self::post( $id );
			case 'comment':
				return self::comment( $id );
			case 'user':
				$user = get_userdata( $id );
				return $user ? array(
					'name'       => $user->display_name,
					'first_name' => $user->first_name,
					'last_name'  => $user->last_name,
					'email'      => $user->user_email,
					'username'   => $user->user_login,
				) : null;
		}
		return null;
	}

	/**
	 * Values of a product.
	 *
	 * @param int $id Product ID.
	 * @return array|null
	 */
	private static function product( $id ) {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
		if ( ! $product || 'trash' === $product->get_status() ) {
			return null;
		}
		return array(
			'product_name' => $product->get_name(),
			'product_text' => self::plain( $product->get_short_description() . "\n" . $product->get_description() ),
			'price'        => $product->get_price(),
			'currency'     => get_woocommerce_currency(),
			'sku'          => $product->get_sku(),
			'categories'   => self::terms( $id, 'product_cat' ),
			'product_url'  => get_permalink( $id ),
			'edit_url'     => self::edit_url( $id ),
		);
	}

	/**
	 * Values of a post, page or other content.
	 *
	 * @param int $id Post ID.
	 * @return array|null
	 */
	private static function post( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'trash' === $post->post_status ) {
			return null;
		}
		$author = get_userdata( (int) $post->post_author );
		$is_own = in_array( $post->post_type, array( 'post', 'page' ), true );
		return array(
			'post_type'    => $post->post_type,
			'post_title'   => get_the_title( $post ),
			'post_text'    => self::plain( $post->post_content ),
			'post_excerpt' => self::plain( $post->post_excerpt ),
			'post_url'     => get_permalink( $post ),
			'edit_url'     => self::edit_url( $id ),
			'author_name'  => $author ? $author->display_name : '',
			'author_email' => $author ? $author->user_email : '',
			'categories'   => $is_own ? self::terms( $id, 'category' ) : implode( ', ', Post_Triggers::terms_of( $id, 'category' ) ),
			'tags'         => $is_own ? self::terms( $id, 'post_tag' ) : implode( ', ', Post_Triggers::terms_of( $id, 'tag' ) ),
		);
	}

	/**
	 * Values of a comment or a product review.
	 *
	 * @param int $id Comment ID.
	 * @return array|null
	 */
	private static function comment( $id ) {
		$comment = get_comment( $id );
		if ( ! $comment || in_array( $comment->comment_approved, array( 'trash', 'post-trashed' ), true ) ) {
			return null;
		}
		$known  = array(
			'1'    => 'approved',
			'spam' => 'spam',
		);
		$parent = $comment->comment_parent ? get_comment( (int) $comment->comment_parent ) : null;
		$on     = (int) $comment->comment_post_ID;
		$about  = 'review' === $comment->comment_type
			? array(
				'product_id'   => $on,
				'product_name' => get_the_title( $on ),
				'product_url'  => get_permalink( $on ),
				'rating'       => (int) get_comment_meta( $id, 'rating', true ),
			)
			: array(
				'post_id'    => $on,
				'post_title' => get_the_title( $on ),
				'post_url'   => get_permalink( $on ),
			);
		return array(
			'name'           => $comment->comment_author,
			'email'          => $comment->comment_author_email,
			'website'        => $comment->comment_author_url,
			'message'        => $comment->comment_content,
			'comment_status' => $known[ $comment->comment_approved ] ?? 'pending',
			'reply_to'       => $parent ? $parent->comment_author . ': ' . wp_trim_words( $parent->comment_content, 20 ) : '',
		) + $about;
	}

	/**
	 * Names of terms, separated by commas.
	 *
	 * @param int    $id       Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	private static function terms( $id, $taxonomy ) {
		$terms = get_the_terms( $id, $taxonomy );
		return is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '';
	}

	/**
	 * Post content as plain text, for messages and for AI.
	 *
	 * @param string $content Content with blocks and shortcodes.
	 * @return string
	 */
	private static function plain( $content ) {
		// Ends of blocks become line breaks, or the last and first words of two paragraphs would join.
		$content = preg_replace( '#</(p|h[1-6]|li|div|blockquote|td|figcaption)>|<br\s*/?>#i', "$0\n", strip_shortcodes( (string) $content ) );
		$content = html_entity_decode( wp_strip_all_tags( (string) $content ), ENT_QUOTES, 'UTF-8' );
		return mb_substr( trim( (string) preg_replace( '/\s*\n\s*/', "\n", $content ) ), 0, Decision_Service::MAX_LENGTH );
	}

	/**
	 * Where to edit a post. Unlike get_edit_post_link(), it does not depend on who is signed in.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	public static function edit_url( $id ) {
		return admin_url( 'post.php?post=' . (int) $id . '&action=edit' );
	}
}
