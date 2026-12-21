/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import {
	DEFAULT_RULES,
	type RulesPlacement,
	type SubscribeFormRules,
	type TermRule,
} from '../src/settings/sections/placement-rules';
import PlacementRulesDialog from '../src/settings/sections/placement-rules-dialog';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const mockGetSiteData = jest.fn();
jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteData: () => mockGetSiteData(),
} ) );

describe( 'PlacementRulesDialog', () => {
	const name = 'Also show on your homepage, pages and archives';
	const include = { taxonomy: 'post_tag', mode: 'include' as const, ids: [ 3 ] };
	const renderRules = (
		rules: SubscribeFormRules,
		placement: RulesPlacement = 'floating_button',
		readOnly = false
	) => {
		const onSave = jest.fn();
		const { unmount } = render(
			<PlacementRulesDialog
				placement={ placement }
				rules={ rules }
				taxonomies={ [] }
				onSave={ onSave }
				onClose={ jest.fn() }
				readOnly={ readOnly }
			/>
		);
		return { onSave, unmount };
	};

	afterEach( () => {
		jest.restoreAllMocks();
	} );

	it.each( [
		[ 'floating_button', { terms: [ { ...include, ids: [] } ] } ],
		[ 'floating_button', { terms: [ { ...include, mode: 'exclude' } ] } ],
		[ 'modal', { ...DEFAULT_RULES.modal, terms: [ include ] } ],
	] satisfies [ RulesPlacement, SubscribeFormRules ][] )(
		'omits the other pages option for %s with %j',
		async ( placement, rules ) => {
			const { onSave } = renderRules( rules, placement );
			fireEvent.click( await screen.findByRole( 'button', { name: 'Save rules' } ) );
			expect( screen.queryByRole( 'checkbox', { name } ) ).not.toBeInTheDocument();
			expect( onSave ).toHaveBeenCalledWith( rules );
		}
	);

	it.each( [
		[ {}, true ],
		[ { show_on_other_pages: true }, false ],
	] as const )(
		'saves and restores the other pages choice starting from %j',
		async ( saved, next ) => {
			const terms = [ include ];
			const { onSave, unmount } = renderRules( { terms, ...saved } );
			fireEvent.click( await screen.findByRole( 'checkbox', { name, checked: ! next } ) );
			fireEvent.click( screen.getByRole( 'button', { name: 'Save rules' } ) );
			expect( onSave ).toHaveBeenCalledWith( { terms, show_on_other_pages: next } );

			unmount();
			renderRules( onSave.mock.calls[ 0 ][ 0 ] );
			await expect(
				screen.findByRole( 'checkbox', { name, checked: next } )
			).resolves.toBeInTheDocument();
		}
	);

	it( 'shows the saved choice disabled in the read-only dialog', async () => {
		renderRules( { terms: [ include ], show_on_other_pages: true }, 'floating_button', true );
		await expect(
			screen.findByRole( 'checkbox', { name, checked: true } )
		).resolves.toHaveAttribute( 'aria-disabled', 'true' );
		expect( screen.queryByRole( 'button', { name: 'Save rules' } ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'overlay', { suffix: 'example.com', wpcom: { blog_id: 123 } }, 'example.com' ],
		[ 'modal', { suffix: 'example.com::blog' }, 'example.com::blog' ],
		[ 'floating_button', { suffix: '', wpcom: { blog_id: 456 } }, '456' ],
		[ 'floating_button', { wpcom: { blog_id: 0 } }, '' ],
		[ 'floating_button', undefined, '' ],
	] as const )( 'opens Plans from %s with site data %j', async ( placement, site, expected ) => {
		mockGetSiteData.mockReturnValue( site );
		const open = jest.spyOn( window, 'open' ).mockReturnValue( null );
		renderRules( DEFAULT_RULES[ placement ], placement, true );

		fireEvent.click( await screen.findByRole( 'button', { name: 'Upgrade to Business' } ) );
		expect( open ).toHaveBeenCalledWith( `https://wordpress.com/plans/${ expected }`, '_blank' );
	} );
} );

const tags = {
	slug: 'post_tag',
	restBase: 'tags',
	hierarchical: false,
	name: 'Tags',
	allItems: 'All tags',
	searchItems: 'Search tags',
};

describe( 'Where it shows', () => {
	const saved: TermRule = { taxonomy: 'post_tag', mode: 'include', ids: [ 9 ] };
	const renderRules = ( placement: 'modal' | 'floating_button', terms: TermRule[] ) => {
		const onSave = jest.fn();
		const { unmount } = render(
			<PlacementRulesDialog
				placement={ placement }
				rules={ { ...DEFAULT_RULES[ placement ], terms } }
				taxonomies={ [ tags ] }
				onSave={ onSave }
				onClose={ jest.fn() }
			/>
		);
		return { onSave, unmount };
	};
	const save = () => screen.getByRole( 'button', { name: 'Save rules' } );
	const mode = () => screen.getByRole( 'combobox', { name: 'Tag filter' } );
	const selectMode = async ( name: string ) => {
		fireEvent.keyDown( mode(), { key: 'ArrowDown' } );
		const option = await screen.findByRole( 'option', { name } );
		fireEvent.pointerDown( option );
		fireEvent.click( option );
		await waitFor( () => expect( mode() ).toHaveTextContent( name ) );
	};
	const waitForSave = () =>
		waitFor( () => expect( save() ).not.toHaveAttribute( 'aria-disabled', 'true' ) );
	const picker = () => screen.getByRole( 'combobox', { name: 'Tags' } );

	beforeEach( () => {
		jest.mocked( apiFetch ).mockReset().mockResolvedValue( [] );
	} );

	it.each( [
		[ 'modal', 'include', /No posts match this rule/ ],
		[ 'floating_button', 'include', /No posts match this rule/ ],
		[ 'modal', 'exclude', /No posts are excluded by this rule/ ],
	] as const )(
		'keeps the %s rule with only deleted %s terms until the creator chooses All',
		async ( placement, selection, message ) => {
			const { onSave, unmount } = renderRules( placement, [ { ...saved, mode: selection } ] );
			await expect( screen.findByText( 'Deleted (#9)' ) ).resolves.toBeInTheDocument();
			expect( screen.getByText( message ) ).toBeInTheDocument();
			expect( save() ).toHaveAttribute( 'aria-disabled', 'true' );
			fireEvent.click( save() );
			expect( onSave ).not.toHaveBeenCalled();
			await selectMode( 'All tags' );
			expect( picker() ).toBeDisabled();
			fireEvent.click( save() );
			expect( onSave ).toHaveBeenCalledWith(
				placement === 'modal' ? DEFAULT_RULES.modal : { terms: [] }
			);
			unmount();

			renderRules( placement, onSave.mock.calls[ 0 ][ 0 ].terms );
			await waitFor( () => expect( mode() ).toBeEnabled() );
			expect( mode() ).toHaveTextContent( 'All tags' );
			expect( picker() ).toBeDisabled();
		}
	);

	it.each( [ 'Include', 'Exclude' ] )( 'requires a valid tag for %s', async label => {
		jest.mocked( apiFetch ).mockResolvedValue( [ { id: 5, name: 'Featured' } ] );
		const { onSave } = renderRules( 'floating_button', [ { ...saved, ids: [] } ] );
		await waitFor( () => expect( mode() ).toBeEnabled() );
		expect( mode() ).toHaveTextContent( 'All tags' );
		expect( picker() ).toBeDisabled();
		await selectMode( label );
		expect( save() ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( picker() ).toBeEnabled();
		const input = picker();
		fireEvent.keyDown( input, { key: 'ArrowDown' } );
		fireEvent.click( await screen.findByRole( 'option', { name: 'Featured' } ) );
		fireEvent.keyDown( input, { key: 'Escape' } );
		await waitForSave();
		fireEvent.click( save() );
		expect( onSave ).toHaveBeenCalledWith( {
			terms: [ { ...saved, mode: label.toLowerCase(), ids: [ 5 ] } ],
			...( label === 'Include' && { show_on_other_pages: true } ),
		} );
	} );

	it( 'waits for the saved tags before allowing a save', async () => {
		jest
			.mocked( apiFetch )
			.mockResolvedValueOnce( [] )
			.mockReturnValueOnce( new Promise( () => {} ) );
		const { onSave } = renderRules( 'floating_button', [ saved ] );
		await expect( screen.findByPlaceholderText( 'Loading terms…' ) ).resolves.toBeInTheDocument();
		fireEvent.click( save() );
		expect( onSave ).not.toHaveBeenCalled();
	} );

	it( 'saves only surviving tags when a selection includes deleted tags', async () => {
		jest.mocked( apiFetch ).mockResolvedValue( [ { id: 5, name: 'Featured' } ] );
		const { onSave } = renderRules( 'floating_button', [ { ...saved, ids: [ 9, 5 ] } ] );
		await expect( screen.findByText( 'Deleted (#9)' ) ).resolves.toBeInTheDocument();
		await waitForSave();
		fireEvent.click( save() );
		expect( onSave ).toHaveBeenCalledWith( {
			terms: [ { ...saved, ids: [ 5 ] } ],
			show_on_other_pages: false,
		} );
	} );

	it( 'preserves saved tags and hidden rules on lookup failure and retries on reopen', async () => {
		const terms = [
			saved,
			{ ...saved, taxonomy: 'genre' },
			{ ...saved, taxonomy: 'series', ids: [] },
		];
		jest
			.mocked( apiFetch )
			.mockResolvedValueOnce( [] )
			.mockRejectedValueOnce( new Error( 'Offline' ) );
		const { onSave, unmount } = renderRules( 'modal', terms );
		await expect(
			screen.findByPlaceholderText( 'Failed to load terms' )
		).resolves.toBeInTheDocument();
		expect( screen.queryByText( 'Deleted (#9)' ) ).not.toBeInTheDocument();
		expect( mode() ).toBeDisabled();
		expect( picker() ).toBeDisabled();
		await waitForSave();
		fireEvent.click( save() );
		expect( onSave ).toHaveBeenCalledWith( { ...DEFAULT_RULES.modal, terms } );
		unmount();

		jest.mocked( apiFetch ).mockResolvedValue( [ { id: 9, name: 'Travel' } ] );
		renderRules( 'modal', onSave.mock.calls[ 0 ][ 0 ].terms );
		await expect( screen.findByText( 'Travel' ) ).resolves.toBeInTheDocument();
		expect( mode() ).toBeEnabled();
		await waitForSave();
	} );
} );
