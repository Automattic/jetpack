const ownerId = 1;
const currentUserId = 5;
let mockTransferProps = null;

jest.mock( '@automattic/jetpack-connection', () => ( {
	CONNECTION_STORE_ID: 'jetpack-connection',
	TransferConnectionOwnership: props => {
		mockTransferProps = props;
		return null;
	},
	initializeTracksIdentity: jest.fn(),
	trackConnectionEvent: jest.fn(),
} ) );
jest.mock( '@wordpress/data', () => ( {
	select: () => ( {
		getUserConnectionData: () => ( { currentUser: { id: currentUserId } } ),
	} ),
} ) );

/**
 * Print the notice as the server does.
 *
 * @param {boolean} demote - Whether it's the hidden notice for a role change.
 * @return {string} The notice markup.
 */
function noticeHtml( demote ) {
	const attributes = demote
		? `hidden data-owner-id="${ ownerId }" data-admin-roles='["administrator","shop_admin"]'`
		: '';
	return `
		<div class="notice notice-warning" id="jetpack-notice-switch-connection-owner" ${ attributes }>
			<p class="jetpack-notice-switch-connection-owner__warning">Warning!</p>
			<div id="jetpack-delete-owner-notice-transfer" data-exclude-candidates="[2,3]"></div>
		</div>`;
}

const roleOptions = `
	<option value="">Change role to…</option>
	<option value="administrator">Administrator</option>
	<option value="shop_admin">Shop admin</option>
	<option value="editor">Editor</option>`;

const usersScreen = `
	<form id="posts-filter">
		<select id="new_role">${ roleOptions }</select>
		<input type="submit" id="changeit" value="Change" />
		<input type="submit" id="doaction" value="Apply" />
		<input type="checkbox" name="users[]" value="${ ownerId }" />
		<input type="checkbox" name="users[]" value="2" />
		<input type="checkbox" name="users[]" value="${ currentUserId }" />
		<select id="new_role2">${ roleOptions }</select>
		<input type="submit" id="changeit2" value="Change" />
	</form>`;

/**
 * The owner's profile.
 *
 * @param {string} savedRole - The owner's role when the page loads.
 * @return {string} The form markup.
 */
const profileScreen = ( savedRole = 'administrator' ) => `
	<form id="your-profile">
		<select id="role">
			${ [ 'administrator', 'shop_admin', 'editor' ]
				.map(
					role =>
						`<option value="${ role }" ${ role === savedRole ? 'selected' : '' }>${ role }</option>`
				)
				.join( '' ) }
		</select>
		<input type="submit" id="submit" value="Update User" />
	</form>`;

describe( 'Connection owner notice', () => {
	let listeners;
	let submitted;
	let act;
	let trackConnectionEvent;

	/**
	 * Load the script on a page with the given markup.
	 *
	 * @param {string} html - The page body.
	 */
	function load( html ) {
		document.body.innerHTML = html;
		document.querySelector( 'form' )?.addEventListener( 'submit', event => {
			submitted.push( ! event.defaultPrevented );
			event.preventDefault();
		} );
		// The script reads the page when it loads, so each test loads it afresh, with React and the mocks it uses.
		jest.resetModules();
		( { act } = require( 'react' ) );
		( { trackConnectionEvent } = require( '@automattic/jetpack-connection' ) );
		act( () => require( '../delete-owner-notice' ) );
	}

	/**
	 * Submit the form with the given button, after setting its fields.
	 *
	 * @param {string}   buttonId - The submit button.
	 * @param {object}   fields   - Values by field ID.
	 * @param {number[]} checked  - The users to tick on the Users screen.
	 * @return {boolean} Whether the submit went through.
	 */
	function submit( buttonId, fields = {}, checked = [] ) {
		Object.entries( fields ).forEach( ( [ id, value ] ) => {
			document.getElementById( id ).value = value;
		} );
		document.querySelectorAll( 'input[name="users[]"]' ).forEach( input => {
			input.checked = checked.includes( Number( input.value ) );
		} );
		act( () =>
			document.querySelector( 'form' ).requestSubmit( document.getElementById( buttonId ) )
		);
		return submitted.at( -1 );
	}

	const notice = () => document.getElementById( 'jetpack-notice-switch-connection-owner' );

	beforeAll( () => {
		globalThis.IS_REACT_ACT_ENVIRONMENT = true;
		// jsdom doesn't implement it.
		Element.prototype.scrollIntoView = () => {};
	} );

	beforeEach( () => {
		listeners = [];
		submitted = [];
		const addEventListener = document.addEventListener.bind( document );
		jest.spyOn( document, 'addEventListener' ).mockImplementation( ( ...args ) => {
			listeners.push( args );
			addEventListener( ...args );
		} );
	} );

	afterEach( () => {
		listeners.forEach( args => document.removeEventListener( ...args ) );
		jest.restoreAllMocks();
		jest.clearAllMocks();
		document.body.innerHTML = '';
		mockTransferProps = null;
	} );

	afterAll( () => {
		delete Element.prototype.scrollIntoView;
	} );

	it.each( [
		[
			'the top bulk action',
			usersScreen,
			'changeit',
			{ new_role: 'editor' },
			[ ownerId, 2, currentUserId ],
			[ ownerId, 2 ],
		],
		[
			'the bottom bulk action',
			usersScreen,
			'changeit2',
			{ new_role: 'administrator', new_role2: 'editor' },
			[ ownerId ],
			[ ownerId ],
		],
		[ "the owner's profile", profileScreen(), 'submit', { role: 'editor' }, [], [ ownerId ] ],
	] )(
		'stops a demotion from %s and offers the transfer',
		( _, html, buttonId, fields, checked, excluded ) => {
			load( noticeHtml( true ) + html );
			expect( mockTransferProps ).toBeNull();

			expect( submit( buttonId, fields, checked ) ).toBe( false );

			expect( notice() ).toBeVisible();
			expect( notice() ).toHaveFocus();
			expect( document.getElementById( buttonId ) ).toHaveValue( 'Change role anyway' );
			expect( mockTransferProps.excludeCandidateIds ).toEqual( excluded );
			expect( trackConnectionEvent ).toHaveBeenCalledWith(
				'jetpack_demote_connection_owner_notice_view',
				'users',
				{ placement: 'page_notice' }
			);
		}
	);

	it.each( [
		[
			'a promotion to another administrator role',
			usersScreen,
			'changeit',
			{ new_role: 'shop_admin' },
			[ ownerId ],
		],
		[ 'a demotion of other users', usersScreen, 'changeit', { new_role: 'editor' }, [ 2 ] ],
		[ 'a role change with no role picked', usersScreen, 'changeit', {}, [ ownerId ] ],
		[ 'another bulk action', usersScreen, 'doaction', { new_role: 'editor' }, [ ownerId ] ],
		[
			'a profile save that keeps a role without administrator',
			profileScreen( 'editor' ),
			'submit',
			{},
			[],
		],
		[
			'a profile change to another administrator role',
			profileScreen(),
			'submit',
			{ role: 'shop_admin' },
			[],
		],
	] )( 'lets %s through', ( _, html, buttonId, fields, checked ) => {
		load( noticeHtml( true ) + html );

		expect( submit( buttonId, fields, checked ) ).toBe( true );

		expect( notice() ).not.toBeVisible();
		expect( trackConnectionEvent ).not.toHaveBeenCalled();
	} );

	it( 'lets the second submit through and restores the button once the owner changes', () => {
		load( noticeHtml( true ) + usersScreen );
		submit( 'changeit', { new_role: 'editor' }, [ ownerId ] );

		act( () => mockTransferProps.onTransferred() );

		expect( notice() ).toHaveClass( 'notice-success' );
		expect( notice() ).not.toHaveTextContent( 'Warning!' );
		expect( document.getElementById( 'changeit' ) ).toHaveValue( 'Change' );
		expect( submit( 'changeit', {}, [ ownerId ] ) ).toBe( true );
	} );

	it( 'offers the transfer straight away on the delete screen', () => {
		load( noticeHtml( false ) );

		expect( mockTransferProps.excludeCandidateIds ).toEqual( [ 2, 3 ] );
	} );
} );
