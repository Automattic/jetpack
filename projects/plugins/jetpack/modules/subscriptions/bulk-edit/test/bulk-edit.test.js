import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

const renderBulkEditDom = posts => {
	const inlineRows = posts
		.map(
			post =>
				`<div class="hidden" id="inline_${ post.id }"><div class="_status">${ post.status }</div></div>`
		)
		.join( '' );

	const renderItems = items =>
		items
			.map(
				post =>
					`<li class="ntdelitem"><button type="button" id="_${ post.id }" class="button-link ntdelbutton">Remove ${ post.title }</button><span class="ntdeltitle">${ post.title }</span></li>`
			)
			.join( '' );

	let activePosts = [ ...posts ];

	document.body.innerHTML = `
		${ inlineRows }
		<form aria-label="Posts bulk edit">
			<table>
				<tbody>
					<tr id="bulk-edit">
						<td>
							<fieldset class="inline-edit-col-left">
								<div id="bulk-titles" data-testid="bulk-titles">
									<ul id="bulk-titles-list">${ renderItems( activePosts ) }</ul>
								</div>
							</fieldset>
							<fieldset class="inline-edit-col-right">
								<div class="inline-edit-col">
									<label class="inline-edit-status">
										<span class="title">Status</span>
										<select name="_status">
											<option value="-1">— No Change —</option>
											<option value="publish">Published</option>
											<option value="draft">Draft</option>
										</select>
									</label>
								</div>
							</fieldset>
						</td>
					</tr>
				</tbody>
			</table>
		</form>
		<div id="jp-bulk-email" class="notice notice-warning inline" style="clear:both" hidden>
			<div data-jp-bulk-mode="multiple" hidden>
				<p>These posts won't be emailed to your subscribers unless you check the box below.</p>
				<p><label><input type="hidden" name="jetpack_bulk_email" value="skip" disabled /><input type="checkbox" name="jetpack_bulk_email" value="send" disabled /> Send a separate email for each post</label></p>
				<p>Posts to publish: <span class="jp-bulk-email-count"></span></p>
			</div>
			<div data-jp-bulk-mode="single" hidden>
				<p>This post will be emailed to your subscribers unless you check the box below.</p>
				<p><label><input type="hidden" name="jetpack_bulk_email" value="send" disabled /><input type="checkbox" name="jetpack_bulk_email" value="skip" disabled /> Don't email subscribers</label></p>
			</div>
			<p data-jp-bulk-subs hidden>Total email subscribers: <span></span></p>
		</div>
	`;

	const list = screen.getByTestId( 'bulk-titles' );

	return {
		removePost: id => {
			activePosts = activePosts.filter( post => post.id !== id );
			if ( activePosts.length ) {
				screen.getByRole( 'list' ).innerHTML = renderItems( activePosts );
			} else {
				list.innerHTML = '';
			}
		},
		replacePosts: nextPosts => {
			activePosts = [ ...nextPosts ];
			list.innerHTML = activePosts.length
				? `<ul id="bulk-titles-list">${ renderItems( activePosts ) }</ul>`
				: '';
		},
	};
};

const loadScript = () => {
	jest.isolateModules( () => {
		require( '../bulk-edit.js' );
	} );
};

const getSubmittedData = () =>
	Object.fromEntries( new FormData( screen.getByRole( 'form', { name: 'Posts bulk edit' } ) ) );

describe( 'Bulk Edit newsletter email notice', () => {
	let apiFetchMock;
	let speakMock;

	beforeEach( () => {
		apiFetchMock = jest.fn().mockResolvedValue( {
			counts: { email_subscribers: 1250 },
		} );
		speakMock = jest.fn();
		window.wp = { apiFetch: apiFetchMock, a11y: { speak: speakMock } };
	} );

	afterEach( () => {
		delete window.wp;
		jest.restoreAllMocks();
		document.body.innerHTML = '';
	} );

	it( 'exits cleanly when required Bulk Edit elements are missing', () => {
		document.body.innerHTML = '<div id="jp-bulk-email" hidden></div>';
		expect( () => loadScript() ).not.toThrow();
	} );

	it( 'moves box into Status column, toggles 2+ opt-in fields, and announces message', async () => {
		const user = userEvent.setup();
		renderBulkEditDom( [
			{ id: 10, status: 'draft', title: 'Draft One' },
			{ id: 11, status: 'pending', title: 'Pending Two' },
		] );
		loadScript();

		expect( getSubmittedData() ).toStrictEqual( { _status: '-1' } );
		expect( apiFetchMock ).not.toHaveBeenCalled();

		await user.selectOptions( screen.getByLabelText( 'Status' ), 'publish' );

		expect(
			screen.getByText(
				"These posts won't be emailed to your subscribers unless you check the box below."
			)
		).toBeVisible();
		expect( screen.getByText( /Posts to publish:/ ) ).toHaveTextContent( 'Posts to publish: 2' );
		const checkbox = screen.getByRole( 'checkbox', {
			name: 'Send a separate email for each post',
		} );
		expect( checkbox ).not.toBeChecked();
		expect( getSubmittedData() ).toStrictEqual( {
			_status: 'publish',
			jetpack_bulk_email: 'skip',
		} );
		expect( speakMock ).toHaveBeenCalledWith(
			"These posts won't be emailed to your subscribers unless you check the box below.",
			'polite'
		);

		await user.click( checkbox );
		expect( getSubmittedData() ).toStrictEqual( {
			_status: 'publish',
			jetpack_bulk_email: 'send',
		} );
	} );

	it( 'shows single-post opt-out notice and submits skip when checked', async () => {
		const user = userEvent.setup();
		renderBulkEditDom( [
			{ id: 30, status: 'publish', title: 'Already Live' },
			{ id: 40, status: 'draft', title: 'Draft 1' },
		] );
		loadScript();

		await user.selectOptions( screen.getByLabelText( 'Status' ), 'publish' );

		expect(
			screen.getByText(
				'This post will be emailed to your subscribers unless you check the box below.'
			)
		).toBeVisible();
		const singleBox = screen.getByRole( 'checkbox', { name: "Don't email subscribers" } );
		expect( singleBox ).not.toBeChecked();
		expect( getSubmittedData() ).toStrictEqual( {
			_status: 'publish',
			jetpack_bulk_email: 'send',
		} );

		await user.click( singleBox );
		expect( getSubmittedData() ).toStrictEqual( {
			_status: 'publish',
			jetpack_bulk_email: 'skip',
		} );
	} );

	it( 'updates count on title removal, switches to single mode, and hides at zero unpublished', async () => {
		const user = userEvent.setup();
		const { removePost } = renderBulkEditDom( [
			{ id: 30, status: 'publish', title: 'Already Live' },
			{ id: 40, status: 'draft', title: 'Draft 1' },
			{ id: 41, status: 'draft', title: 'Draft 2' },
			{ id: 42, status: 'draft', title: 'Draft 3' },
		] );
		loadScript();

		await user.selectOptions( screen.getByLabelText( 'Status' ), 'publish' );
		const multipleBox = screen.getByRole( 'checkbox', {
			name: 'Send a separate email for each post',
		} );
		await user.click( multipleBox );

		removePost( 42 );
		await waitFor( () => {
			expect( screen.getByText( /Posts to publish:/ ) ).toHaveTextContent( 'Posts to publish: 2' );
		} );
		expect( multipleBox ).toBeChecked();

		removePost( 41 );
		await waitFor( () => {
			expect( screen.getByRole( 'checkbox', { name: "Don't email subscribers" } ) ).toBeVisible();
		} );
		expect( screen.getByRole( 'checkbox', { name: "Don't email subscribers" } ) ).not.toBeChecked();

		removePost( 40 );
		await waitFor( () => {
			expect( getSubmittedData() ).toStrictEqual( { _status: 'publish' } );
		} );
		expect(
			screen.queryByRole( 'checkbox', { name: "Don't email subscribers" } )
		).not.toBeInTheDocument();
	} );

	it( 'resets checkbox when status changes or a new bulk selection replaces the list', async () => {
		const user = userEvent.setup();
		const { replacePosts } = renderBulkEditDom( [
			{ id: 12, status: 'draft', title: 'Draft One' },
			{ id: 13, status: 'draft', title: 'Draft Two' },
		] );
		loadScript();

		const statusSelect = screen.getByLabelText( 'Status' );
		await user.selectOptions( statusSelect, 'publish' );
		const checkbox = screen.getByRole( 'checkbox', {
			name: 'Send a separate email for each post',
		} );
		await user.click( checkbox );

		replacePosts( [
			{ id: 12, status: 'draft', title: 'Draft One' },
			{ id: 13, status: 'draft', title: 'Draft Two' },
		] );
		await waitFor( () => {
			expect( checkbox ).not.toBeChecked();
		} );

		await user.click( checkbox );
		await user.selectOptions( statusSelect, '-1' );
		expect( getSubmittedData() ).toStrictEqual( { _status: '-1' } );

		await user.selectOptions( statusSelect, 'publish' );
		expect( checkbox ).not.toBeChecked();
		expect( getSubmittedData() ).toStrictEqual( {
			_status: 'publish',
			jetpack_bulk_email: 'skip',
		} );
	} );

	it( 'fetches subscriber count once and reveals subscriber line when positive', async () => {
		const user = userEvent.setup();
		renderBulkEditDom( [
			{ id: 60, status: 'draft', title: 'Draft 1' },
			{ id: 61, status: 'draft', title: 'Draft 2' },
		] );
		loadScript();

		const statusSelect = screen.getByLabelText( 'Status' );
		await user.selectOptions( statusSelect, 'publish' );

		const subsLine = screen.getByText( /Total email subscribers:/ );
		await waitFor( () => {
			expect( subsLine ).toBeVisible();
		} );
		expect( subsLine ).toHaveTextContent(
			`Total email subscribers: ${ ( 1250 ).toLocaleString() }`
		);

		await user.selectOptions( statusSelect, '-1' );
		await user.selectOptions( statusSelect, 'publish' );
		expect( apiFetchMock ).toHaveBeenCalledTimes( 1 );
		expect( apiFetchMock ).toHaveBeenCalledWith( { path: '/wpcom/v2/subscribers/counts' } );
	} );

	it.each( [
		[ 'zero count', () => Promise.resolve( { counts: { email_subscribers: 0 } } ) ],
		[ 'fetch failure', () => Promise.reject( new Error( 'network' ) ) ],
	] )( 'keeps subscriber line hidden on %s', async ( _label, makeResponse ) => {
		const user = userEvent.setup();
		let fetchPromise;
		apiFetchMock.mockImplementation( () => {
			fetchPromise = makeResponse();
			return fetchPromise;
		} );
		renderBulkEditDom( [
			{ id: 62, status: 'draft', title: 'Draft 1' },
			{ id: 63, status: 'draft', title: 'Draft 2' },
		] );
		loadScript();

		await user.selectOptions( screen.getByLabelText( 'Status' ), 'publish' );
		await waitFor( () => {
			expect( window.wp.apiFetch ).toHaveBeenCalledTimes( 1 );
		} );
		await fetchPromise.catch( () => {} );

		expect( screen.getByText( /Total email subscribers:/ ) ).not.toBeVisible();
	} );
} );
