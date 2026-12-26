import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

const setupBulkEdit = statuses => {
	const toPosts = list => list.map( ( status, i ) => ( { id: i + 1, status } ) );
	const itemsHtml = items =>
		items
			.map( p => `<li><button type="button" id="_${ p.id }" class="ntdelbutton">x</button></li>` )
			.join( '' );

	let active = toPosts( statuses );
	document.body.innerHTML = `
		${ active.map( p => `<div id="inline_${ p.id }"><div class="_status">${ p.status }</div></div>` ).join( '' ) }
		<form aria-label="Posts bulk edit">
			<div id="bulk-edit">
				<div id="bulk-titles" data-testid="bulk-titles"><ul>${ itemsHtml( active ) }</ul></div>
				<div class="inline-edit-col">
					<label>Status<select name="_status"><option value="-1">No Change</option><option value="publish">Published</option></select></label>
				</div>
			</div>
		</form>
		<div id="jp-bulk-email" hidden>
			<div data-jp-bulk-mode="multiple" hidden>
				<p>Multiple warning</p>
				<label><input type="hidden" name="jetpack_bulk_email" value="skip" disabled /><input type="checkbox" name="jetpack_bulk_email" value="send" disabled /> Send a separate email for each post</label>
				<p>Posts to publish: <span class="jp-bulk-email-count"></span></p>
			</div>
			<div data-jp-bulk-mode="single" hidden>
				<p>Single warning</p>
				<label><input type="hidden" name="jetpack_bulk_email" value="send" disabled /><input type="checkbox" name="jetpack_bulk_email" value="skip" disabled /> Don't email subscribers</label>
			</div>
		</div>
	`;

	jest.isolateModules( () => require( '../bulk-edit.js' ) );

	const list = screen.getByTestId( 'bulk-titles' );
	return {
		removePost: id => {
			active = active.filter( p => p.id !== id );
			screen.getByRole( 'list' ).innerHTML = itemsHtml( active );
		},
		replacePosts: next => {
			active = toPosts( next );
			list.innerHTML = `<ul>${ itemsHtml( active ) }</ul>`;
		},
	};
};

const submittedEmailChoice = () =>
	new FormData( screen.getByRole( 'form' ) ).getAll( 'jetpack_bulk_email' ).at( -1 );

describe( 'Bulk Edit newsletter email notice', () => {
	afterEach( () => {
		document.body.innerHTML = '';
	} );

	it.each( [
		[ '2+ unpublished posts default to skip', [ 'draft', 'pending' ], null, 'skip' ],
		[ '1 unpublished with 1 published defaults to send', [ 'publish', 'draft' ], null, 'send' ],
		[
			'multiple opts in to send',
			[ 'draft', 'draft' ],
			'Send a separate email for each post',
			'send',
		],
		[ 'single opts out to skip', [ 'draft' ], "Don't email subscribers", 'skip' ],
	] )( '%s', async ( _label, statuses, checkboxName, expected ) => {
		const user = userEvent.setup();
		setupBulkEdit( statuses );

		await user.selectOptions( screen.getByLabelText( 'Status' ), 'publish' );
		if ( checkboxName ) {
			await user.click( screen.getByRole( 'checkbox', { name: checkboxName } ) );
		}

		expect( submittedEmailChoice() ).toBe( expected );
	} );

	it( 'switches from multiple to single mode when a title is removed', async () => {
		const user = userEvent.setup();
		const { removePost } = setupBulkEdit( [ 'draft', 'draft' ] );
		await user.selectOptions( screen.getByLabelText( 'Status' ), 'publish' );

		removePost( 2 );

		await waitFor( () => {
			expect( submittedEmailChoice() ).toBe( 'send' );
		} );
	} );

	it( 'resets opt-in checkbox when a new bulk selection replaces the list', async () => {
		const user = userEvent.setup();
		const { replacePosts } = setupBulkEdit( [ 'draft', 'draft' ] );
		await user.selectOptions( screen.getByLabelText( 'Status' ), 'publish' );
		const checkbox = screen.getByRole( 'checkbox', {
			name: 'Send a separate email for each post',
		} );
		await user.click( checkbox );

		replacePosts( [ 'draft', 'draft' ] );

		await waitFor( () => {
			expect( checkbox ).not.toBeChecked();
		} );
		expect( submittedEmailChoice() ).toBe( 'skip' );
	} );
} );
