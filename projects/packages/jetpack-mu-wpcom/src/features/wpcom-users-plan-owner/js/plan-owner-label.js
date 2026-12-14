/* global wpcomUsersPlanOwner */

( () => {
	const rows = document.querySelectorAll( '#the-list tr[id^="user-"]' );
	if ( ! rows.length ) {
		return;
	}

	const body = new URLSearchParams( {
		action: 'wpcom_users_plan_owner',
		_ajax_nonce: wpcomUsersPlanOwner.nonce,
	} );
	rows.forEach( row => body.append( 'userIds[]', row.id.replace( 'user-', '' ) ) );

	fetch( wpcomUsersPlanOwner.url, { method: 'POST', credentials: 'same-origin', body } )
		.then( response => response.json() )
		.then( response => {
			if ( ! response?.success ) {
				return;
			}
			response.data.forEach( id => {
				const username = document.querySelector( `#user-${ id } .column-username strong` );
				if ( ! username ) {
					return;
				}
				// Joins core's "— Super Admin" with a comma rather than adding a second dash.
				const last = username.lastChild;
				const hasSuffix = last?.nodeType === Node.TEXT_NODE && last.nodeValue.includes( '—' );
				username.append( ( hasSuffix ? ', ' : ' — ' ) + wpcomUsersPlanOwner.label );
			} );
		} )
		.catch( () => {} );
} )();
