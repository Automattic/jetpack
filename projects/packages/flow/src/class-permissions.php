<?php
/**
 * What the person behind a flow must be allowed to do.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Managing flows takes Flow::CAPABILITY. Each action also takes the capability for doing the same by hand.
 */
class Permissions {

	/**
	 * Arguments that keep a private post type to those who manage flows, also in core's own APIs such as XML-RPC, and out of export files.
	 *
	 * @return array
	 */
	public static function post_type_args() {
		return array(
			'can_export'   => false,
			'map_meta_cap' => false,
			'capabilities' => array_fill_keys(
				array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts' ),
				Flow::CAPABILITY
			),
		);
	}

	/**
	 * The first capability that a step needs and its user lacks.
	 *
	 * @param array $step   Step with `type` and `config`.
	 * @param int   $user   User the step runs for.
	 * @param array $action Action from the catalog, which may name a `capability` of its own.
	 * @return string Empty when the user may run the step.
	 */
	public static function missing( $step, $user, $action = array() ) {
		$needed   = self::needed( (string) $step['type'], (array) ( $step['config'] ?? array() ) );
		$needed[] = (string) ( $action['capability'] ?? '' );
		foreach ( array_filter( $needed ) as $capability ) {
			if ( ! user_can( $user, $capability ) ) {
				return $capability;
			}
		}
		return '';
	}

	/**
	 * Explains a missing capability.
	 *
	 * @param string $capability Capability from missing().
	 * @param string $label      Name of the action.
	 * @return string
	 */
	public static function message( $capability, $label ) {
		/* translators: 1: action name, such as Create a draft post. 2: WordPress capability, such as edit_posts. */
		return sprintf( __( '"%1$s" needs the "%2$s" permission. The person who last saved the flow must have it.', 'jetpack-flow-pkg' ), $label, $capability );
	}

	/**
	 * Capabilities for a built-in action. Those that only send or read something public need none.
	 *
	 * @param string $type   Action ID.
	 * @param array  $config Config of the step.
	 * @return string[]
	 */
	private static function needed( $type, $config ) {
		switch ( $type ) {
			case 'create_draft':
				return array( self::of( 'post', 'create_posts' ) );
			case 'create_draft_page':
				return array( self::of( 'page', 'create_posts' ) );
			case 'podcast_create_episode':
				$publish = 'publish' === ( $config['status'] ?? '' );
				return array( self::of( 'post', 'create_posts' ), $publish ? self::of( 'post', 'publish_posts' ) : '' );
			case 'social_share':
				return array( self::of( 'post', 'publish_posts' ) );
			case 'add_media':
			case 'ai_generate_image':
				return array( 'upload_files' );
			case 'reply_to_comment':
				return array( 'moderate_comments' );
			case 'update_form_response':
				// The same as in Jetpack Forms' own endpoints.
				return array( 'edit_pages', 'trash' === ( $config['change'] ?? '' ) ? 'delete_others_pages' : '' );
			case 'woo_add_order_note':
				return array( 'edit_shop_orders' );
			case 'woo_create_coupon':
				return array( self::of( 'shop_coupon', 'create_posts' ), self::of( 'shop_coupon', 'publish_posts' ) );
			case 'woo_create_product':
				return array( self::of( 'product', 'create_posts' ) );
			case 'sensei_create_course':
				return array( self::of( 'course', 'create_posts' ) );
			case 'sensei_enrol_learner':
				return array( self::of( 'course', 'edit_posts' ) );
			case 'mailpoet_subscribe':
				return array( 'mailpoet_manage_subscribers' );
			case 'crm_add_contact':
				return array( 'admin_zerobs_customers' );
			case 'collect_items':
				return array( self::to_collect( $config ) );
		}
		return array();
	}

	/**
	 * Capability for reading what a "Collect items" step reads.
	 *
	 * @param array $config Config of the step.
	 * @return string
	 */
	private static function to_collect( $config ) {
		switch ( $config['source'] ?? '' ) {
			case 'form_responses':
				return 'edit_pages';
			case 'orders':
				return 'edit_shop_orders';
			case 'custom':
				// Reads private posts and statuses of the type's own too.
				return self::of( sanitize_key( $config['post_type'] ?? '' ), 'read_private_posts' );
		}
		return '';
	}

	/**
	 * A post type's own name for a capability.
	 *
	 * @param string $post_type  Post type.
	 * @param string $capability Property of its `cap` object.
	 * @return string
	 */
	private static function of( $post_type, $capability ) {
		$object = get_post_type_object( $post_type );
		return $object ? (string) $object->cap->$capability : Flow::CAPABILITY;
	}
}
