( function () {
	const { rules, intro, unreadable, outro } = window.jetpackPaywallTermDelete;
	const deleted = new Set();
	const coreWarn = window.showNotice.warn;
	let clicked = [];

	/**
	 * Describe how deleting terms together affects the paywall rules.
	 *
	 * @param {number[]} ids - Terms about to be deleted.
	 * @return {string} The warning, or an empty string when no rule is affected.
	 */
	function getWarning( ids ) {
		if ( ! ids.length ) {
			return '';
		}
		if ( ! rules ) {
			return [ unreadable, outro ].join( '\n\n' );
		}
		const emptied = [];
		const kept = [];
		rules.forEach( rule => {
			const remaining = rule.terms.filter( ( { id } ) => ! deleted.has( id ) );
			if ( ! remaining.some( ( { covers } ) => covers.some( id => ids.includes( id ) ) ) ) {
				return;
			}
			if ( remaining.every( ( { id } ) => ids.includes( id ) ) ) {
				emptied.push( `• ${ rule.emptied }` );
			} else {
				kept.push( `• ${ rule.kept }` );
			}
		} );
		const lines = [ ...emptied, ...kept ];
		return lines.length
			? [ intro.replace( '%d', lines.length ), lines.join( '\n' ), outro ].join( '\n\n' )
			: '';
	}

	/**
	 * Ask before deleting terms, falling back to the screen's usual behavior.
	 *
	 * @param {number[]} ids      - Terms about to be deleted.
	 * @param {Function} fallback - Decides when no rule is affected.
	 * @return {boolean} Whether to go ahead.
	 */
	function confirmDelete( ids, fallback ) {
		const warning = getWarning( ids );
		if ( ! warning ) {
			return fallback();
		}

		const confirmed = window.confirm( warning );
		if ( confirmed ) {
			ids.forEach( id => deleted.add( id ) );
		}
		return confirmed;
	}

	document.addEventListener(
		'click',
		event => {
			const link = event.target.closest?.( '#the-list .delete-tag, #edittag .delete' );
			clicked = link ? [ Number( new URL( link.href ).searchParams.get( 'tag_ID' ) ) ] : [];
		},
		true
	);
	window.showNotice.warn = () => confirmDelete( clicked, coreWarn );

	document.getElementById( 'posts-filter' )?.addEventListener( 'submit', event => {
		const data = new FormData( event.currentTarget );
		if ( data.get( 'action' ) !== 'delete' ) {
			return;
		}
		if ( ! confirmDelete( data.getAll( 'delete_tags[]' ).map( Number ), () => true ) ) {
			event.preventDefault();
		}
	} );

	// Core deletes a single term without a reload and restores its row on failure.
	window.jQuery( document ).on( 'ajaxComplete', ( event, xhr, settings ) => {
		const data = new URLSearchParams( settings.data );
		if ( data.get( 'action' ) === 'delete-tag' && xhr.responseText !== '1' ) {
			deleted.delete( Number( data.get( 'tag_ID' ) ) );
		}
	} );
} )();
