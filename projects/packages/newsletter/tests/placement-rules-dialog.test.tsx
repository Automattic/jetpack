/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
import { fireEvent, render, screen } from '@testing-library/react';
import {
	DEFAULT_RULES,
	type RulesPlacement,
	type SubscribeFormRules,
} from '../src/settings/sections/placement-rules';
import PlacementRulesDialog from '../src/settings/sections/placement-rules-dialog';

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
