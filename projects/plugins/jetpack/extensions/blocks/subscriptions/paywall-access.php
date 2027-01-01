<?php
/**
 * Newsletter access in the post editor.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Extensions\Subscriptions;

use Jetpack_Memberships;
use Jetpack_Memberships_Paywall_Rules as Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the manual choice on the current site.
 */
function register_manual_access_meta() {
	if ( Rules::is_enabled() ) {
		register_post_meta(
			'post',
			META_NAME_FOR_POST_ACCESS_SET_BY_HAND,
			array(
				'show_in_rest'  => true,
				'single'        => true,
				'type'          => 'boolean',
				/* translators: Keep the quoted values and meta keys in English. */
				'description'   => __( 'True when the creator picked this post\'s _jetpack_newsletter_access and _jetpack_newsletter_tier_id by hand, so site-wide paywall rules do not apply to it. False or unset means a paywall rule that covers the post decides who can read it. Set it only for a choice the creator made for this post.', 'jetpack' ),
				'auth_callback' => function () {
					return wp_get_current_user()->has_cap( 'edit_posts' );
				},
			)
		);
	}
}

/**
 * Register editor-only access data after WordPress.com switches to the requested site.
 */
function register_paywall_access() {
	if ( ! Rules::is_enabled() ) {
		return;
	}
	if ( ! registered_meta_key_exists( 'post', META_NAME_FOR_POST_ACCESS_SET_BY_HAND, 'post' ) ) {
		register_manual_access_meta();
	}

	register_rest_field(
		'post',
		'jetpack_newsletter_access',
		array(
			'schema'       => array(
				'type'     => 'object',
				'context'  => array( 'edit' ),
				'readonly' => true,
			),
			'get_callback' => function ( $post, $field, $request ) {
				$id = $post['id'] ?? 0;
				if ( 'edit' !== $request['context'] || ! current_user_can( 'edit_post', $id ) || ! Rules::is_enabled() ) {
					return null;
				}

				$access = Jetpack_Memberships::get_post_access( $id );
				return array(
					'effective'        => $access,
					'rule'             => editor_paywall_rule( $id ),
					'default_category' => 'auto-draft' === get_post_status( $id ) ? (int) get_option( 'default_category' ) : null,
					'can_manage'       => current_user_can( 'manage_options' ),
				);
			},
		)
	);
}

/**
 * Register the preview route on every site: WordPress.com registers routes before switching to the requested site,
 * so the flag can only be checked per request.
 */
function register_access_preview_route() {
	$ids = array(
		'type'     => 'array',
		'items'    => array(
			'type'    => 'integer',
			'minimum' => 1,
		),
		'required' => true,
	);
	register_rest_route(
		'wpcom/v2',
		'/newsletter-access/(?P<id>\d+)/preview',
		array(
			'methods'             => 'POST',
			'show_in_index'       => false,
			'permission_callback' => function ( $request ) {
				return Rules::is_enabled() && 'post' === get_post_type( $request['id'] ) && current_user_can( 'edit_post', $request['id'] );
			},
			'args'                => array(
				'categories' => $ids,
				'tags'       => $ids,
			),
			'callback'            => function ( $request ) {
				$terms = array(
					'category' => $request['categories'],
					'post_tag' => $request['tags'],
				);
				return array( 'rule' => editor_paywall_rule( $request['id'], $terms ) );
			},
		)
	);
}

/**
 * Keep the underlying rule available for “Use the rule” without exposing its term lists.
 *
 * @param int        $id    Post ID.
 * @param array|null $terms Preview terms.
 * @return array|null
 */
function editor_paywall_rule( $id, $terms = null ) {
	$rule = Rules::match( $id, $terms );
	return $rule ? array_intersect_key( $rule, array_flip( array( 'id', 'name', 'access', 'tier_id', 'conflict' ) ) ) : null;
}
