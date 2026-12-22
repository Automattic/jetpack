/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
import restApi from '@automattic/jetpack-api';
import { isSimpleSite } from '@automattic/jetpack-script-data';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import PaywallRulesSection from '../src/settings/sections/paywall-rules-section';
import type { PaywallRule, PaywallState } from '../src/settings/types';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '@automattic/jetpack-api', () => ( {
	updateSettings: jest.fn(),
	fetchSettings: jest.fn(),
} ) );
jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteData: () => ( { wpcom: { blog_id: 123 } } ),
	isSimpleSite: jest.fn(),
} ) );

const rule: PaywallRule = {
	id: 'travel',
	name: 'Travel',
	post_type: 'post',
	categories: null,
	tags: null,
	access: 'paid_subscribers',
	tier_id: 7,
};
const other = { ...rule, id: 'news', name: 'Price &lt; 5' };
const state: PaywallState = { revision: 'r1', rules: [ rule, other ], conflicts: [] };
const options = {
	hasActivePlan: true,
	canEdit: true,
	tiers: [
		{ id: 7, name: 'Gold' },
		{ id: 8, name: 'Silver' },
	],
};

beforeEach( () => {
	jest.resetAllMocks();
	jest.mocked( apiFetch ).mockResolvedValue( [] );
} );

it( 'preserves the remaining rules on downgrade and waits for confirmation', async () => {
	const onChange = jest.fn();
	const next = { ...state, rules: [ other ], revision: 'r2' };
	jest.mocked( restApi.updateSettings ).mockResolvedValue( { jetpack_paywall_rules: next } );
	render(
		<PaywallRulesSection
			state={ state }
			options={ { ...options, canEdit: false } }
			onChange={ onChange }
		/>
	);
	expect( screen.queryByText( 'Edit' ) ).not.toBeInTheDocument();
	expect( screen.queryByText( 'Add rule' ) ).not.toBeInTheDocument();
	fireEvent.click( screen.getByRole( 'button', { name: 'Remove Travel' } ) );
	expect( restApi.updateSettings ).not.toHaveBeenCalled();
	fireEvent.click( await screen.findByRole( 'button', { name: 'Remove rule' } ) );
	await waitFor( () => expect( onChange ).toHaveBeenCalledWith( next ) );
	expect( restApi.updateSettings ).toHaveBeenCalledWith( {
		jetpack_paywall_rules: { revision: 'r1', rules: [ other ] },
	} );
} );

it( 'adds a subscriber rule without sending other settings or conflicts', async () => {
	const onChange = jest.fn();
	jest.mocked( restApi.updateSettings ).mockResolvedValue( { jetpack_paywall_rules: state } );
	render(
		<PaywallRulesSection
			state={ { ...state, rules: [] } }
			options={ options }
			onChange={ onChange }
		/>
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Add rule' } ) );
	const save = await screen.findByRole( 'button', { name: 'Save rule' } );
	expect( save ).toHaveAttribute( 'aria-disabled', 'true' );
	fireEvent.change( screen.getByRole( 'textbox', { name: /Rule name/ } ), {
		target: { value: 'Travel' },
	} );
	fireEvent.click( save );
	await waitFor( () => expect( onChange ).toHaveBeenCalledWith( state ) );
	expect( restApi.updateSettings ).toHaveBeenCalledWith( {
		jetpack_paywall_rules: {
			revision: 'r1',
			rules: [ { ...rule, id: '', access: 'subscribers', tier_id: 0 } ],
		},
	} );
} );

it.each( [
	[ 403, 'Editing is paused.' ],
	[ 409, 'Rules changed.' ],
	[ 400, 'Travel and Price &lt; 5 use different currencies.' ],
] as const )(
	'keeps the original Simple %i message and the saved list',
	async ( status, message ) => {
		jest.mocked( isSimpleSite ).mockReturnValue( true );
		const onChange = jest.fn();
		render( <PaywallRulesSection state={ state } options={ options } onChange={ onChange } /> );
		fireEvent.click( screen.getByRole( 'button', { name: 'Edit Price < 5' } ) );
		const save = await screen.findByRole( 'button', { name: 'Save rule' } );
		expect( screen.getByRole( 'textbox', { name: /Rule name/ } ) ).toHaveValue( 'Price < 5' );
		jest.mocked( apiFetch ).mockRejectedValueOnce( { status, json: async () => ( { message } ) } );
		fireEvent.click( save );
		await expect(
			screen.findByText( message.replace( '&lt;', '<' ) )
		).resolves.toBeInTheDocument();
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/rest/v1.4/sites/123/settings',
			method: 'POST',
			parse: false,
			data: { jetpack_paywall_rules: { revision: 'r1', rules: state.rules } },
		} );
		expect( onChange ).not.toHaveBeenCalled();
		const button = status === 409 ? 'Reload rules' : 'Save rule';
		expect( screen.getByRole( 'button', { name: button } ) ).toBeInTheDocument();
	}
);

it( 'allows all paid subscribers when the site only has yearly plans', async () => {
	const yearly = { ...rule, tier_id: 0 };
	const onChange = jest.fn();
	jest.mocked( restApi.updateSettings ).mockResolvedValue( { jetpack_paywall_rules: state } );
	render(
		<PaywallRulesSection
			state={ { ...state, rules: [ yearly ] } }
			options={ { ...options, tiers: [] } }
			onChange={ onChange }
		/>
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Edit Travel' } ) );
	const save = await screen.findByRole( 'button', { name: 'Save rule' } );
	fireEvent.change( screen.getByRole( 'textbox', { name: /Rule name/ } ), {
		target: { value: 'Trips' },
	} );
	fireEvent.click( save );
	await waitFor( () => expect( onChange ).toHaveBeenCalledWith( state ) );
	expect( restApi.updateSettings ).toHaveBeenCalledWith( {
		jetpack_paywall_rules: { revision: 'r1', rules: [ { ...yearly, name: 'Trips' } ] },
	} );
} );

it.each( [
	[ 'Free sample', 'Free sample +1' ],
	[ 'a'.repeat( 40 ), 'a'.repeat( 36 ) + '… +1' ],
] )(
	'names conflicting rules and keeps exclusion labels when %s overflows',
	async ( name, expected ) => {
		jest.mocked( apiFetch ).mockResolvedValue( [
			{ id: 1, name },
			{ id: 2, name: 'A very long tag that will not fit here' },
		] );
		render(
			<PaywallRulesSection
				state={ {
					...state,
					rules: [ { ...rule, tags: { mode: 'exclude', terms: [ 1, 2 ] } }, other ],
					conflicts: [ [ 0, 1 ] ],
				} }
				options={ options }
				onChange={ jest.fn() }
			/>
		);
		await expect( screen.findByText( 'Excluded tags: ' + expected ) ).resolves.toBeInTheDocument();
		expect(
			screen.getByText( /“Travel” and “Price < 5” cover the same posts/ )
		).toBeInTheDocument();
		expect( screen.getAllByText( 'Paid subscribers (Gold)' ) ).toHaveLength( 2 );
	}
);
