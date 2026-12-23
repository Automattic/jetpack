import jQuery from 'jquery';

const NEWS = 1;
const LOCAL = 2;
const OTHER = 3;
const UNRELATED = 4;
const CORE = 'Core warning';
const news = { id: NEWS, covers: [ NEWS, LOCAL ] };
const other = { id: OTHER, covers: [ OTHER ] };
const RULES = [
	{ terms: [ news, other ], kept: 'Pair kept', emptied: 'Pair gone' },
	{ terms: [ other ], kept: 'Solo kept', emptied: 'Solo gone' },
];

const row = id => `
	<tr><td>
		<input type="checkbox" name="delete_tags[]" value="${ id }" />
		<a class="delete-tag" id="delete-${ id }" href="edit-tags.php?action=delete&amp;tag_ID=${ id }"><span>Delete</span></a>
	</td></tr>`;

const message = ( ...lines ) =>
	`Affected: ${ lines.length }\n\n${ lines.map( line => `• ${ line }` ).join( '\n' ) }\n\nOutro`;

describe( 'Paywall rule warning before deleting terms', () => {
	let deleteTerm;
	let listeners;

	const load = ( rules = RULES ) => {
		window.jetpackPaywallTermDelete = {
			rules,
			intro: 'Affected: %d',
			unreadable: 'Unreadable',
			outro: 'Outro',
		};
		jest.isolateModules( () => require( '../paywall-rules-term-delete.js' ) );
	};
	const clickDelete = id => document.querySelector( `#delete-${ id } span` ).click();
	const submitBulk = ( ids, action = 'delete' ) => {
		const form = document.getElementById( 'posts-filter' );
		form.elements.action.value = action;
		form.querySelectorAll( 'input' ).forEach( input => {
			input.checked = ids.includes( Number( input.value ) );
		} );
		return form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
	};
	const finishRequest = ( id, responseText ) =>
		jQuery( document ).trigger( 'ajaxComplete', [
			{ responseText },
			{ data: `action=delete-tag&tag_ID=${ id }` },
		] );

	beforeEach( () => {
		document.body.innerHTML = `
			<form id="posts-filter">
				<select name="action"><option value="-1"></option><option value="delete"></option></select>
				<table><tbody id="the-list">${ [ NEWS, LOCAL, OTHER, UNRELATED ].map( row ).join( '' ) }</tbody></table>
			</form>
			<form id="edittag"><a class="delete" href="edit-tags.php?action=delete&amp;tag_ID=${ OTHER }">Delete</a></form>`;
		window.jQuery = jQuery;
		jest.spyOn( window, 'confirm' ).mockImplementation( () => true );
		window.showNotice = { warn: () => window.confirm( CORE ) };
		deleteTerm = jest.fn();
		jQuery( '.delete-tag, #edittag .delete' ).on( 'click', () => {
			if ( window.showNotice.warn() ) {
				deleteTerm();
			}
			return false;
		} );

		listeners = [];
		const add = document.addEventListener;
		jest.spyOn( document, 'addEventListener' ).mockImplementation( ( ...args ) => {
			listeners.push( args );
			add.apply( document, args );
		} );
	} );

	afterEach( () => {
		listeners.forEach( args => document.removeEventListener( ...args ) );
		jQuery( document ).off( 'ajaxComplete' );
		jest.restoreAllMocks();
	} );

	it.each( [
		[ 'a term whose rule keeps others', [ NEWS ], [ 'Pair kept' ] ],
		[ 'a sub-category covered through its parent', [ LOCAL ], [ 'Pair kept' ] ],
		[ 'a term that affects two rules', [ OTHER ], [ 'Solo gone', 'Pair kept' ] ],
		[ 'the last two terms together', [ NEWS, OTHER, UNRELATED ], [ 'Pair gone', 'Solo gone' ] ],
	] )( 'warns in bulk about %s', ( name, ids, lines ) => {
		load();
		expect( submitBulk( ids ) ).toBe( true );
		expect( window.confirm.mock.calls ).toEqual( [ [ message( ...lines ) ] ] );
	} );

	it( 'stops a cancelled bulk delete', () => {
		load();
		window.confirm.mockReturnValue( false );
		expect( submitBulk( [ NEWS ] ) ).toBe( false );
	} );

	it.each( [
		[ 'unrelated terms', [ UNRELATED ], 'delete' ],
		[ 'another bulk action', [ NEWS ], '-1' ],
	] )( 'leaves bulk submission alone for %s', ( name, ids, action ) => {
		load();
		expect( submitBulk( ids, action ) ).toBe( true );
		expect( window.confirm ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ true, 1 ],
		[ false, 0 ],
	] )( 'replaces the single delete dialog (confirmed: %s)', ( answer, deletions ) => {
		load();
		window.confirm.mockReturnValue( answer );
		clickDelete( NEWS );
		expect( window.confirm.mock.calls ).toEqual( [ [ message( 'Pair kept' ) ] ] );
		expect( deleteTerm ).toHaveBeenCalledTimes( deletions );
	} );

	it( 'warns on the edit screen', () => {
		load();
		document.querySelector( '#edittag .delete' ).click();
		expect( window.confirm.mock.calls ).toEqual( [ [ message( 'Solo gone', 'Pair kept' ) ] ] );
	} );

	it( "keeps WordPress's dialog for an unrelated term", () => {
		load();
		clickDelete( NEWS );
		clickDelete( UNRELATED );
		expect( window.confirm ).toHaveBeenLastCalledWith( CORE );
		expect( deleteTerm ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'stops covering a sub-category once its listed parent is deleted', () => {
		load();
		clickDelete( NEWS );
		clickDelete( LOCAL );
		expect( window.confirm ).toHaveBeenLastCalledWith( CORE );
	} );

	it.each( [
		[ 'succeeded', true, '1', [ 'Pair gone', 'Solo gone' ] ],
		[ 'failed', true, '0', [ 'Solo gone', 'Pair kept' ] ],
		[ 'was cancelled', false, null, [ 'Solo gone', 'Pair kept' ] ],
	] )( 'accounts for an earlier delete that %s', ( name, answer, response, lines ) => {
		load();
		window.confirm.mockReturnValueOnce( answer );
		clickDelete( NEWS );
		if ( response !== null ) {
			finishRequest( NEWS, response );
		}
		clickDelete( OTHER );
		expect( window.confirm ).toHaveBeenLastCalledWith( message( ...lines ) );
	} );

	it( 'gives a general warning when the rules cannot be read', () => {
		load( null );
		submitBulk( [ UNRELATED ] );
		expect( window.confirm ).toHaveBeenCalledWith( 'Unreadable\n\nOutro' );
	} );
} );
