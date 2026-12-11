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
 * Which of the given site users bought the plan.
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

	$owner_ids = array();
	foreach ( array_unique( $user_ids ) as $user_id ) {
		// Only this site's users, so the answer never reveals who owns another site's plan.
		if ( is_user_member_of_blog( $user_id ) && Expiry_Owner::wpcom_id_for_user( $user_id ) === $owner_wpcom_id ) {
			$owner_ids[] = $user_id;
		}
	}
	return $owner_ids;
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

	$user_ids = isset( $_POST['userIds'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['userIds'] ) ) : array();
	wp_send_json_success( wpcom_users_plan_owner_ids( $user_ids ), 200, $flags );
}
add_action( 'wp_ajax_wpcom_users_plan_owner', __NAMESPACE__ . '\\wpcom_users_plan_owner_ajax' );

/**
 * Append "— Plan Owner" to the owner's username, the way core marks a Super Admin.
 *
 * Core offers no filter for the username cell, and finding the owner can wait on
 * WordPress.com, so the label is fetched and added after the page loads.
 */
function wpcom_users_plan_owner_print_script(): void {
	global $wp_list_table;

	if ( ! $wp_list_table instanceof \WP_Users_List_Table || empty( $wp_list_table->items ) ) {
		return;
	}

	$config = array(
		'url'     => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'wpcom_users_plan_owner' ),
		'userIds' => array_values( wp_list_pluck( $wp_list_table->items, 'ID' ) ),
		'label'   => _x( 'Plan Owner', 'Noun: the person who purchased the site plan', 'jetpack-mu-wpcom' ),
	);

	// Joins core's "— Super Admin" with a comma rather than adding a second dash.
	wp_print_inline_script_tag(
		sprintf(
			'( function ( config ) {
				var body = new URLSearchParams( { action: "wpcom_users_plan_owner", _ajax_nonce: config.nonce } );
				config.userIds.forEach( function ( id ) {
					body.append( "userIds[]", id );
				} );
				fetch( config.url, { method: "POST", credentials: "same-origin", body: body } )
					.then( function ( response ) {
						return response.json();
					} )
					.then( function ( response ) {
						if ( ! response || ! response.success ) {
							return;
						}
						response.data.forEach( function ( id ) {
							var username = document.querySelector( "#user-" + id + " .column-username strong" );
							if ( ! username ) {
								return;
							}
							var last = username.lastChild;
							var hasSuffix = last && last.nodeType === 3 && last.nodeValue.indexOf( "—" ) !== -1;
							username.appendChild( document.createTextNode( ( hasSuffix ? ", " : " — " ) + config.label ) );
						} );
					} )
					.catch( function () {} );
			} )( %s );',
			wp_json_encode( $config, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES )
		)
	);
}
add_action( 'admin_print_footer_scripts-users.php', __NAMESPACE__ . '\\wpcom_users_plan_owner_print_script' );
