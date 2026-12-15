<?php
/**
 * Label the account that bought the site's plan in the Users list, so other
 * users know whom to ask for an upgrade.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Expiry_Notices\Expiry_Owner;

require_once __DIR__ . '/../expiry-notices/expiry-notices.php';

/**
 * The given site user who bought the plan, if any.
 *
 * @param array $user_ids Site user IDs.
 * @return int[]
 */
function wpcom_users_plan_owner_ids( array $user_ids ): array {
	$user_ids = array_filter( array_map( 'absint', $user_ids ) );
	if ( empty( $user_ids ) ) {
		return array();
	}

	$owner_wpcom_id = Expiry_Owner::plan_owner_id();
	if ( null === $owner_wpcom_id ) {
		return array();
	}

	// Lowest IDs first: the owner is usually one of the site's first users. 999 is the most the Users list shows.
	$user_ids = array_unique( $user_ids );
	sort( $user_ids );
	$unlinked = array();
	foreach ( array_slice( $user_ids, 0, 999 ) as $user_id ) {
		// Only this site's users, so the answer never reveals who owns another site's plan.
		if ( ! is_user_member_of_blog( $user_id ) ) {
			continue;
		}
		$stored_wpcom_id = Expiry_Owner::wpcom_id_for_user( $user_id, false );
		if ( $stored_wpcom_id === $owner_wpcom_id ) {
			return array( $user_id );
		}
		if ( null === $stored_wpcom_id ) {
			$unlinked[] = $user_id;
		}
	}

	// The connection only after every stored link, and for at most 10 users: each lookup can wait on WordPress.com.
	foreach ( array_slice( $unlinked, 0, 10 ) as $user_id ) {
		if ( Expiry_Owner::wpcom_id_for_user( $user_id ) === $owner_wpcom_id ) {
			return array( $user_id );
		}
	}
	return array();
}

/**
 * The admin-ajax action the Users list asks for its plan owner.
 */
function wpcom_users_plan_owner_ajax(): void {
	check_ajax_referer( 'wpcom_users_plan_owner' );
	$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS;
	if ( ! current_user_can( 'list_users' ) ) {
		wp_send_json_error( null, 403, $flags );
	}

	// One comma-separated field, so a long list stays under PHP's max_input_vars.
	$user_ids = isset( $_POST['userIds'] ) ? wp_parse_id_list( sanitize_text_field( wp_unslash( $_POST['userIds'] ) ) ) : array();
	wp_send_json_success( wpcom_users_plan_owner_ids( $user_ids ), 200, $flags );
}
add_action( 'wp_ajax_wpcom_users_plan_owner', __NAMESPACE__ . '\\wpcom_users_plan_owner_ajax' );

/**
 * Append "— Plan Owner" to the owner's username, the way core marks a Super Admin.
 *
 * Core offers no filter for the username cell, and finding the owner can wait on
 * WordPress.com, so the label is fetched and added after the page loads.
 *
 * @param string $hook_suffix The current admin page.
 */
function wpcom_users_plan_owner_enqueue_script( $hook_suffix ): void {
	global $wp_list_table;

	if ( 'users.php' !== $hook_suffix || ! $wp_list_table instanceof \WP_Users_List_Table || empty( $wp_list_table->items ) ) {
		return;
	}

	wp_enqueue_script(
		'wpcom-users-plan-owner',
		plugins_url( 'js/plan-owner-label.js', __FILE__ ),
		array(),
		\Automattic\Jetpack\Jetpack_Mu_Wpcom::PACKAGE_VERSION,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
	wp_localize_script(
		'wpcom-users-plan-owner',
		'wpcomUsersPlanOwner',
		array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'wpcom_users_plan_owner' ),
			'label' => _x( 'Plan Owner', 'Noun: the person who purchased the site plan', 'jetpack-mu-wpcom' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\wpcom_users_plan_owner_enqueue_script' );
