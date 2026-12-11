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
 * The IDs of the listed users who bought the plan.
 *
 * @param \WP_User[] $users Users listed on the screen.
 * @return int[]
 */
function wpcom_users_plan_owner_ids( array $users ): array {
	$owner_wpcom_id = Expiry_Owner::plan_owner_id();
	if ( null === $owner_wpcom_id ) {
		return array();
	}

	$owner_ids = array();
	foreach ( $users as $user ) {
		if ( $user instanceof \WP_User && Expiry_Owner::wpcom_id_for_user( $user->ID ) === $owner_wpcom_id ) {
			$owner_ids[] = $user->ID;
		}
	}
	return $owner_ids;
}

/**
 * Append "— Plan Owner" to the owner's username, the way core marks a Super Admin.
 *
 * Core offers no filter for the username cell, so the label is added once the rows are printed.
 */
function wpcom_users_plan_owner_print_label() {
	global $wp_list_table;

	if ( ! $wp_list_table instanceof \WP_Users_List_Table ) {
		return;
	}

	$owner_ids = wpcom_users_plan_owner_ids( (array) $wp_list_table->items );
	if ( empty( $owner_ids ) ) {
		return;
	}

	// Joins core's "— Super Admin" with a comma rather than adding a second dash.
	wp_print_inline_script_tag(
		sprintf(
			'( function ( ids, label ) {
				ids.forEach( function ( id ) {
					var username = document.querySelector( "#user-" + id + " .column-username strong" );
					if ( ! username ) {
						return;
					}
					var last = username.lastChild;
					var hasSuffix = last && last.nodeType === 3 && last.nodeValue.indexOf( "—" ) !== -1;
					username.appendChild( document.createTextNode( ( hasSuffix ? ", " : " — " ) + label ) );
				} );
			} )( %s, %s );',
			wp_json_encode( $owner_ids, JSON_HEX_TAG ),
			wp_json_encode( _x( 'Plan Owner', 'Noun: the person who purchased the site plan', 'jetpack-mu-wpcom' ), JSON_HEX_TAG )
		)
	);
}
add_action( 'admin_print_footer_scripts-users.php', __NAMESPACE__ . '\\wpcom_users_plan_owner_print_label' );
