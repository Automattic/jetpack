import { act, createEvent, fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { resetLocaleData, setLocaleData } from '@wordpress/i18n';
import { ServicesManager } from '../services/services-manager';
import {
	apiCalls,
	baseSettings,
	baseStatus,
	notices,
	renderWithData,
	setScriptData,
} from './helpers';
import type { Services, Settings, Status } from '../types';

jest.mock( '@wordpress/api-fetch' );
const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const services: Services = {
	visible: [ 'facebook', 'x' ],
	hidden: [ 'email' ],
	services: [
		{ id: 'facebook', name: 'Facebook', custom: false, deprecated: false },
		{ id: 'x', name: 'X', custom: false, deprecated: false },
		{ id: 'email', name: 'Email', custom: false, deprecated: false },
		{ id: 'mastodon', name: 'Mastodon', custom: false, deprecated: false },
		{ id: 'acme', name: 'Acme', custom: false, deprecated: false },
	],
};

const lobsters = {
	id: 'custom-1',
	name: 'Lobsters',
	custom: true,
	deprecated: false,
	url: 'https://l.example/?u=%post_url%',
	icon: 'https://l.example/i.png',
};

const withLobsters: Services = {
	...services,
	visible: [ 'facebook', lobsters.id ],
	services: [ ...services.services, lobsters ],
};

/**
 * Answer the services routes with the given list, and echo saved lists back.
 *
 * @param list - Services.
 */
function respond( list: Services = services ) {
	mockApiFetch.mockImplementation( ( { path, method, data } ) => {
		if ( path?.includes( '/services/custom/' ) ) {
			return Promise.resolve(
				method === 'DELETE'
					? { deleted: true, id: path.split( '/' ).pop() }
					: { ...lobsters, ...( data as object ) }
			);
		}
		if ( path?.endsWith( '/services/custom' ) ) {
			return Promise.resolve( {
				id: 'custom-1',
				custom: true,
				deprecated: false,
				...( data as object ),
			} );
		}
		if ( path?.endsWith( '/services' ) ) {
			return Promise.resolve( method === 'PUT' ? { ...list, ...( data as object ) } : list );
		}
		return Promise.resolve( path?.endsWith( '/settings' ) ? baseSettings : baseStatus );
	} );
}

/**
 * Render the manager once its services have loaded.
 *
 * @param data          - Store contents.
 * @param data.status   - Status.
 * @param data.settings - Settings.
 * @return Render result.
 */
async function renderManager( data: { status?: Status; settings?: Settings } = {} ) {
	const view = renderWithData( <ServicesManager />, data );
	await expect(
		screen.findByRole( 'group', { name: 'Shown as buttons' } )
	).resolves.toBeInTheDocument();
	return view;
}

/**
 * Names of the service buttons in a row, in order.
 *
 * @param row - Row label.
 * @return Names.
 */
function rowNames( row: string ): string[] {
	return within( screen.getByRole( 'group', { name: row } ) )
		.getAllByRole( 'button' )
		.map( button => button.getAttribute( 'aria-label' ) ?? button.textContent ?? '' )
		.filter( name => ! name.startsWith( 'Add' ) );
}

/**
 * Select a service's button, then click one of its toolbar's buttons.
 *
 * @param user    - User event instance.
 * @param service - Service name.
 * @param action  - Toolbar button label.
 */
async function runToolbarAction(
	user: ReturnType< typeof userEvent.setup >,
	service: string,
	action: string
) {
	await user.click( screen.getByRole( 'button', { name: service } ) );
	const toolbar = await screen.findByRole( 'group', { name: `${ service } options` } );
	await user.click( within( toolbar ).getByRole( 'button', { name: action } ) );
}

beforeEach( () => {
	mockApiFetch.mockReset();
	setScriptData();
	respond();
} );

afterEach( () => {
	resetLocaleData();
	delete ( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData;
} );

describe( 'ServicesManager', () => {
	it.each( [
		[ 'icon-text', true, /^Facebook$/ ],
		[ 'icon', true, /^$/ ],
		[ 'text', false, /^Facebook$/ ],
	] as const )(
		'shows each row in order, with the %s button style',
		async ( buttonStyle, hasIcon, text ) => {
			await renderManager( { settings: { ...baseSettings, button_style: buttonStyle } } );

			expect( rowNames( 'Shown as buttons' ) ).toEqual( [ 'Facebook', 'X' ] );
			expect( rowNames( 'Behind the More button' ) ).toEqual( [ 'Email' ] );
			const facebook = screen.getByRole( 'button', { name: 'Facebook' } );
			expect( facebook ).toHaveTextContent( text );
			// eslint-disable-next-line testing-library/no-node-access -- The logo has no role to query by.
			expect( !! facebook.querySelector( 'svg' ) ).toBe( hasIcon );
		}
	);

	it( 'moves a selected button and saves the new order', async () => {
		const user = userEvent.setup();
		await renderManager();

		await runToolbarAction( user, 'X', 'Move left' );

		await waitFor( () =>
			expect( apiCalls( 'PUT' ) ).toEqual( [
				{
					path: '/wpcom/v2/sharing-likes/services',
					method: 'PUT',
					data: { visible: [ 'x', 'facebook' ], hidden: [ 'email' ] },
				},
			] )
		);
	} );

	it.each( [
		[
			'drops a button just after itself without saving',
			'Facebook',
			'Shown as buttons',
			120,
			null,
		],
		[
			'drags a button from behind More to the front of the buttons',
			'Email',
			'Shown as buttons',
			10,
			{ visible: [ 'email', 'facebook', 'x' ], hidden: [] },
		],
	] as const )( '%s', async ( _name, service, row, clientX, saved ) => {
		// No layout in jsdom: lay each row's buttons out 100px apart, 80px wide.
		jest.spyOn( Element.prototype, 'getBoundingClientRect' ).mockImplementation( function (
			this: Element
		) {
			// eslint-disable-next-line testing-library/no-node-access -- Fake layout needs each button's place in its row.
			const siblings = Array.from( this.parentElement?.children ?? [] ).filter( el =>
				el.hasAttribute( 'data-service-id' )
			);
			const left = siblings.indexOf( this ) * 100;
			return { left, right: left + 80, width: 80, top: 0, bottom: 40, height: 40 } as DOMRect;
		} );
		await renderManager();
		const dataTransfer = { setData: jest.fn(), effectAllowed: '', dropEffect: '' };

		fireEvent.dragStart( screen.getByRole( 'button', { name: service } ), { dataTransfer } );
		// The button lifts out of the row on the next tick.
		await act( () => new Promise( resolve => setTimeout( resolve ) ) );
		const target = screen.getByRole( 'group', { name: row } );
		// jsdom's drag events carry no pointer position, so set it on the event.
		const over = createEvent.dragOver( target, { dataTransfer } );
		Object.defineProperties( over, { clientX: { value: clientX }, clientY: { value: 10 } } );
		fireEvent( target, over );
		fireEvent.drop( target, { dataTransfer } );

		await act( () => Promise.resolve() );
		expect( apiCalls( 'PUT' ) ).toEqual(
			saved ? [ { path: '/wpcom/v2/sharing-likes/services', method: 'PUT', data: saved } ] : []
		);
		jest.restoreAllMocks();
	} );

	it( 'removes a button dropped on the trash, with Undo, and shows the trash only while dragging', async () => {
		await renderManager();
		const dataTransfer = { setData: jest.fn(), effectAllowed: '', dropEffect: '' };
		expect( screen.queryByText( 'Drag here to remove' ) ).not.toBeInTheDocument();

		fireEvent.dragStart( screen.getByRole( 'button', { name: 'Email' } ), { dataTransfer } );
		await act( () => new Promise( resolve => setTimeout( resolve ) ) );
		const trash = screen.getByText( 'Drag here to remove' );
		fireEvent.dragOver( trash, { dataTransfer } );
		fireEvent.drop( trash, { dataTransfer } );

		await waitFor( () =>
			expect( apiCalls( 'PUT' ) ).toEqual( [
				{
					path: '/wpcom/v2/sharing-likes/services',
					method: 'PUT',
					data: { visible: [ 'facebook', 'x' ], hidden: [] },
				},
			] )
		);
		await waitFor( () =>
			expect( notices() ).toContainEqual(
				expect.objectContaining( {
					content: 'Email removed.',
					actions: [ expect.objectContaining( { label: 'Undo' } ) ],
				} )
			)
		);
		expect( screen.queryByText( 'Drag here to remove' ) ).not.toBeInTheDocument();
	} );

	it( 'mirrors the movers in a right-to-left language, as the block editor does', async () => {
		setLocaleData( { 'text direction\u0004ltr': [ 'rtl' ] } );
		const user = userEvent.setup();
		await renderManager();

		await user.click( screen.getByRole( 'button', { name: 'Facebook' } ) );
		const toolbar = await screen.findByRole( 'group', { name: 'Facebook options' } );
		// The row is mirrored, so the first button sits on the right.
		expect( within( toolbar ).getAllByRole( 'button' )[ 0 ] ).toHaveAccessibleName( 'Move right' );
		await user.click( within( toolbar ).getByRole( 'button', { name: 'Move left' } ) );

		await waitFor( () =>
			expect( apiCalls( 'PUT' )[ 0 ] ).toMatchObject( { data: { visible: [ 'x', 'facebook' ] } } )
		);
	} );

	it( 'removes a button, with an Undo that puts it back', async () => {
		const user = userEvent.setup();
		await renderManager();

		await runToolbarAction( user, 'X', 'Remove' );
		await waitFor( () => expect( apiCalls( 'PUT' ) ).toHaveLength( 1 ) );
		const notice = notices().find( ( { content } ) => content === 'X removed.' );
		await act( async () => notice?.actions?.[ 0 ]?.onClick?.() );

		await waitFor( () =>
			expect( apiCalls( 'PUT' ).map( call => call.data ) ).toEqual( [
				{ visible: [ 'facebook' ], hidden: [ 'email' ] },
				{ visible: [ 'facebook', 'x' ], hidden: [ 'email' ] },
			] )
		);
	} );

	it( 'asks before removing the last button on a block theme, and saves nothing on Cancel', async () => {
		respond( { ...services, visible: [ 'x' ], hidden: [] } );
		const user = userEvent.setup();
		await renderManager( {
			status: {
				...baseStatus,
				sharing: { ...baseStatus.sharing, state: 'configure_with_block_nudge' },
			},
		} );

		await runToolbarAction( user, 'X', 'Remove' );
		const dialog = await screen.findByRole( 'alertdialog' );
		expect( dialog ).toHaveTextContent( 'With no buttons left, sharing buttons turn off.' );
		await user.click( within( dialog ).getByRole( 'button', { name: 'Cancel' } ) );

		await waitFor( () => expect( screen.getByRole( 'button', { name: 'X' } ) ).toHaveFocus() );
		expect( apiCalls( 'PUT' ) ).toEqual( [] );
	} );

	it( 'stops asking about the last button once a failed removal puts another back', async () => {
		respond( { ...services, visible: [ 'facebook', 'x' ], hidden: [] } );
		const echo = mockApiFetch.getMockImplementation()!;
		let failFirstSave: ( error: Error ) => void = () => undefined;
		mockApiFetch.mockImplementation( options =>
			options.method === 'PUT' && apiCalls( 'PUT' ).length === 1
				? new Promise( ( _resolve, reject ) => ( failFirstSave = reject ) )
				: echo( options )
		);
		const user = userEvent.setup();
		await renderManager( {
			status: {
				...baseStatus,
				sharing: { ...baseStatus.sharing, state: 'configure_with_block_nudge' },
			},
		} );

		await runToolbarAction( user, 'Facebook', 'Remove' );
		await runToolbarAction( user, 'X', 'Remove' );
		await expect( screen.findByRole( 'alertdialog' ) ).resolves.toBeInTheDocument();
		await act( async () => failFirstSave( new Error( 'Nope' ) ) );

		await waitFor( () => expect( screen.queryByRole( 'alertdialog' ) ).not.toBeInTheDocument() );
		expect( rowNames( 'Shown as buttons' ) ).toEqual( [ 'Facebook', 'X' ] );
		expect( apiCalls( 'PUT' ) ).toHaveLength( 1 );
	} );

	it( 'asks before removing the last button while a custom service it leaves is being deleted', async () => {
		respond( { ...withLobsters, hidden: [] } );
		const echo = mockApiFetch.getMockImplementation()!;
		mockApiFetch.mockImplementation( options =>
			options.method === 'DELETE' ? new Promise( () => undefined ) : echo( options )
		);
		const user = userEvent.setup();
		await renderManager( {
			status: {
				...baseStatus,
				sharing: { ...baseStatus.sharing, state: 'configure_with_block_nudge' },
			},
		} );

		await runToolbarAction( user, 'Lobsters', 'Delete custom service' );
		await user.click(
			within( await screen.findByRole( 'alertdialog' ) ).getByRole( 'button', { name: 'Delete' } )
		);
		await waitFor( () => expect( apiCalls( 'DELETE' ) ).toHaveLength( 1 ) );
		await runToolbarAction( user, 'Facebook', 'Remove' );

		await expect( screen.findByRole( 'alertdialog' ) ).resolves.toHaveTextContent(
			'Remove your last sharing button?'
		);
	} );

	it( 'keeps showing the buttons when a failed save cannot reread them', async () => {
		const user = userEvent.setup();
		await renderManager();
		mockApiFetch.mockRejectedValue( new Error( 'Offline' ) );

		await runToolbarAction( user, 'X', 'Move left' );

		await waitFor( () =>
			expect( apiCalls().filter( call => call.path?.endsWith( '/services' ) ) ).toHaveLength( 2 )
		);
		expect( rowNames( 'Shown as buttons' ) ).toEqual( [ 'Facebook', 'X' ] );
	} );

	it( 'notes the restriction on a private site', async () => {
		setScriptData( { private_site: true } );
		await renderManager();

		expect(
			screen.getByText(
				'Some sharing services aren’t available while your site is private.',
				// The notice also announces itself through the a11y-speak live region.
				{ ignore: 'script, style, .a11y-speak-region' }
			)
		).toBeInTheDocument();
	} );

	it.each( [
		[ 'Add sharing buttons', { visible: [ 'facebook', 'x', 'mastodon' ], hidden: [ 'email' ] } ],
		[ 'Add to the More button', { visible: [ 'facebook', 'x' ], hidden: [ 'email', 'mastodon' ] } ],
	] )( '"%s" adds a service at the end of its row', async ( label, data ) => {
		const user = userEvent.setup();
		await renderManager();

		await user.click( screen.getByRole( 'button', { name: label } ) );
		await user.click(
			within( await screen.findByRole( 'dialog' ) ).getByRole( 'button', { name: 'Mastodon' } )
		);

		await waitFor( () =>
			expect( apiCalls( 'PUT' ) ).toEqual( [
				{ path: '/wpcom/v2/sharing-likes/services', method: 'PUT', data },
			] )
		);
	} );

	it( 'offers only services the site does not use, and none that shut down or are legacy', async () => {
		respond( {
			...services,
			visible: [ 'facebook' ],
			services: [
				...services.services,
				{ id: 'pocket', name: 'Pocket', custom: false, deprecated: true },
				{ id: 'twitter', name: 'X', custom: false, deprecated: false, legacy: true },
			],
		} );
		const user = userEvent.setup();
		await renderManager();

		await user.click( screen.getByRole( 'button', { name: 'Add sharing buttons' } ) );
		const dialog = await screen.findByRole( 'dialog' );

		expect( within( dialog ).getByRole( 'button', { name: 'Mastodon' } ) ).toBeInTheDocument();
		expect( within( dialog ).getByRole( 'button', { name: 'Acme' } ) ).toBeInTheDocument();
		expect(
			within( dialog ).queryByRole( 'button', { name: 'Facebook' } )
		).not.toBeInTheDocument();
		expect( within( dialog ).queryByRole( 'button', { name: 'Pocket' } ) ).not.toBeInTheDocument();
		// The legacy Twitter service is named X too.
		expect( within( dialog ).getAllByRole( 'button', { name: 'X' } ) ).toHaveLength( 1 );

		await user.click( within( dialog ).getByRole( 'button', { name: 'X' } ) );
		await waitFor( () =>
			expect( apiCalls( 'PUT' ) ).toEqual( [
				{
					path: '/wpcom/v2/sharing-likes/services',
					method: 'PUT',
					data: { visible: [ 'facebook', 'x' ], hidden: [ 'email' ] },
				},
			] )
		);
	} );

	it( 'creates a custom service once every field is filled in', async () => {
		const user = userEvent.setup();
		await renderManager();

		await user.click( screen.getByRole( 'button', { name: 'Add sharing buttons' } ) );
		await user.click(
			within( await screen.findByRole( 'dialog' ) ).getByRole( 'button', {
				name: 'Custom service',
			} )
		);
		await user.type( screen.getByLabelText( 'Service name' ), 'Lobsters' );
		await user.type( screen.getByLabelText( 'Sharing URL' ), 'https://l.example/?u=%post_url%' );
		expect( screen.getByRole( 'button', { name: 'Create and add' } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
		await user.type( screen.getByLabelText( 'Icon URL' ), 'https://l.example/i.png' );
		await user.click( screen.getByRole( 'button', { name: 'Create and add' } ) );

		await waitFor( () =>
			expect( apiCalls( 'POST' ) ).toEqual( [
				{
					path: '/wpcom/v2/sharing-likes/services/custom',
					method: 'POST',
					data: {
						name: 'Lobsters',
						url: 'https://l.example/?u=%post_url%',
						icon: 'https://l.example/i.png',
					},
				},
			] )
		);
	} );

	it( 'edits a custom service', async () => {
		respond( withLobsters );
		const user = userEvent.setup();
		await renderManager();

		await runToolbarAction( user, 'Lobsters', 'Edit custom service' );
		const name = await screen.findByLabelText( 'Service name' );
		await user.clear( name );
		await user.type( name, 'Lobste.rs' );
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		await waitFor( () =>
			expect( apiCalls( 'PUT' ) ).toContainEqual( {
				path: '/wpcom/v2/sharing-likes/services/custom/custom-1',
				method: 'PUT',
				data: { name: 'Lobste.rs', url: lobsters.url, icon: lobsters.icon },
			} )
		);
		await expect(
			screen.findByRole( 'button', { name: 'Lobste.rs' } )
		).resolves.toBeInTheDocument();
	} );

	it( 'deletes a custom service only once confirmed', async () => {
		respond( withLobsters );
		const user = userEvent.setup();
		await renderManager();

		await runToolbarAction( user, 'Lobsters', 'Delete custom service' );
		const dialog = await screen.findByRole( 'alertdialog' );
		expect( apiCalls( 'DELETE' ) ).toEqual( [] );
		await user.click( within( dialog ).getByRole( 'button', { name: 'Delete' } ) );

		await waitFor( () =>
			expect( apiCalls( 'DELETE' ) ).toEqual( [
				{ path: '/wpcom/v2/sharing-likes/services/custom/custom-1', method: 'DELETE' },
			] )
		);
	} );

	it( 'keeps keyboard focus in the row after removing a button', async () => {
		const user = userEvent.setup();
		await renderManager();

		await runToolbarAction( user, 'Facebook', 'Remove' );

		await waitFor( () => expect( screen.getByRole( 'button', { name: 'X' } ) ).toHaveFocus() );
	} );

	it( 'moves focus to the next service after adding one from the dialog', async () => {
		const user = userEvent.setup();
		await renderManager();

		await user.click( screen.getByRole( 'button', { name: 'Add sharing buttons' } ) );
		const dialog = await screen.findByRole( 'dialog' );
		await user.click( within( dialog ).getByRole( 'button', { name: 'Mastodon' } ) );

		await waitFor( () =>
			expect( within( dialog ).getByRole( 'button', { name: 'Acme' } ) ).toHaveFocus()
		);
	} );

	it( 'keeps focus in the Add dialog when moving between its steps', async () => {
		const user = userEvent.setup();
		await renderManager();

		await user.click( screen.getByRole( 'button', { name: 'Add sharing buttons' } ) );
		const dialog = await screen.findByRole( 'dialog' );
		await user.click( within( dialog ).getByRole( 'button', { name: 'Custom service' } ) );
		await waitFor( () => expect( screen.getByLabelText( 'Service name' ) ).toHaveFocus() );
		await user.click( within( dialog ).getByRole( 'button', { name: 'Back' } ) );

		await waitFor( () =>
			expect( within( dialog ).getByRole( 'button', { name: 'Custom service' } ) ).toHaveFocus()
		);
	} );

	it( 'moves a button among the services the site still has', async () => {
		respond( { ...services, visible: [ 'gone', 'facebook', 'x' ] } );
		const user = userEvent.setup();
		await renderManager();

		await runToolbarAction( user, 'X', 'Move left' );

		await waitFor( () =>
			expect( apiCalls( 'PUT' )[ 0 ] ).toMatchObject( { data: { visible: [ 'x', 'facebook' ] } } )
		);
	} );

	it( 'says Share in the Add dialog when no service is shown as a button', async () => {
		respond( { ...services, visible: [], hidden: [ 'email' ] } );
		const user = userEvent.setup();
		await renderManager();

		await user.click( screen.getByRole( 'button', { name: 'Add to the Share button' } ) );

		expect(
			within( await screen.findByRole( 'dialog' ) ).getByText(
				'Choose a service to add it behind the Share button.'
			)
		).toBeInTheDocument();
	} );
} );
