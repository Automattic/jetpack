/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
import restApi from '@automattic/jetpack-api';
import { isSimpleSite } from '@automattic/jetpack-script-data';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import PaywallRulesSection from '../src/settings/sections/paywall-rules-section';
import type { PaywallRule, PaywallState } from '../src/settings/types';

jest.mock( '@wordpress/a11y', () => ( { speak: jest.fn() } ) );
jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '@automattic/jetpack-api', () => ( {
	updateSettings: jest.fn(),
	fetchSettings: jest.fn(),
} ) );
jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteData: () => ( { admin_url: 'https://example.com/wp-admin/', wpcom: { blog_id: 123 } } ),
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
		{ id: 9, name: 'Bronze' },
		{ id: 10, name: 'Platinum' },
	],
};
const fiveTierOptions = { ...options, tiers: [ ...options.tiers, { id: 42, name: 'Founders' } ] };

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
	expect( screen.queryByText( 'Add a rule' ) ).not.toBeInTheDocument();
	fireEvent.click( screen.getByRole( 'button', { name: 'Remove Travel' } ) );
	expect( restApi.updateSettings ).not.toHaveBeenCalled();
	fireEvent.click( await screen.findByRole( 'button', { name: 'Remove rule' } ) );
	await waitFor( () => expect( onChange ).toHaveBeenCalledWith( next ) );
	expect( restApi.updateSettings ).toHaveBeenCalledWith( {
		jetpack_paywall_rules: { revision: 'r1', rules: [ other ] },
	} );
} );

it( 'returns focus to the same rule when removal is cancelled', async () => {
	render( <PaywallRulesSection state={ state } options={ options } onChange={ jest.fn() } /> );
	const remove = screen.getByRole( 'button', { name: 'Remove Travel' } );
	remove.focus();
	fireEvent.click( remove );
	const cancel = await screen.findByRole( 'button', { name: 'Cancel' } );
	cancel.focus();
	fireEvent.click( cancel );
	await waitFor( () => expect( remove ).toHaveFocus() );
} );

it( 'shows the name error without taking focus back until submit', async () => {
	render( <PaywallRulesSection state={ state } options={ options } onChange={ jest.fn() } /> );
	fireEvent.click( screen.getByRole( 'button', { name: 'Add a rule' } ) );
	const name = await screen.findByRole( 'textbox', { name: /Name/ } );
	const save = screen.getByRole( 'button', { name: 'Add rule' } );
	await act( async () => {
		name.focus();
		save.focus();
	} );
	await expect( screen.findByText( 'Enter a name.' ) ).resolves.toBeInTheDocument();
	expect( save ).toHaveFocus();
	fireEvent.click( save );
	expect( name ).toHaveFocus();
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
	fireEvent.click( screen.getByRole( 'button', { name: 'Add a rule' } ) );
	const save = await screen.findByRole( 'button', { name: 'Add rule' } );
	fireEvent.click( save );
	await expect( screen.findByText( 'Enter a name.' ) ).resolves.toBeInTheDocument();
	expect( restApi.updateSettings ).not.toHaveBeenCalled();
	fireEvent.change( screen.getByRole( 'textbox', { name: /Name/ } ), {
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
		const save = await screen.findByRole( 'button', { name: 'Save changes' } );
		expect( screen.getByRole( 'textbox', { name: /Name/ } ) ).toHaveValue( 'Price < 5' );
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
		const button = status === 409 ? 'Reload rules' : 'Save changes';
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
	const save = await screen.findByRole( 'button', { name: 'Save changes' } );
	fireEvent.change( screen.getByRole( 'textbox', { name: /Name/ } ), {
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

it( 'keeps draft tier changes until the administrator confirms discard', async () => {
	render( <PaywallRulesSection state={ state } options={ options } onChange={ jest.fn() } /> );
	fireEvent.click( screen.getByRole( 'button', { name: 'Edit Travel' } ) );
	const silver = await screen.findByRole( 'radio', { name: 'Silver' } );
	fireEvent.click( silver );
	fireEvent.click( screen.getByRole( 'button', { name: 'Cancel' } ) );
	fireEvent.click( await screen.findByRole( 'button', { name: 'Keep editing' } ) );
	await waitFor( () => expect( screen.queryByRole( 'alertdialog' ) ).not.toBeInTheDocument() );
	expect( silver ).toBeChecked();
	fireEvent.keyDown( silver, { key: 'Escape' } );
	fireEvent.click( await screen.findByRole( 'button', { name: 'Discard changes' } ) );
	await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
	expect( restApi.updateSettings ).not.toHaveBeenCalled();
} );

it( 'shows the price comparison only while a specific tier is selected', async () => {
	render( <PaywallRulesSection state={ state } options={ options } onChange={ jest.fn() } /> );
	fireEvent.click( screen.getByRole( 'button', { name: 'Edit Travel' } ) );
	const all = await screen.findByRole( 'radio', { name: 'All paid subscribers' } );
	fireEvent.click( all );
	expect( screen.queryByText( /Subscribers on other tiers/ ) ).not.toBeInTheDocument();
	fireEvent.click( screen.getByRole( 'radio', { name: 'Silver' } ) );
	await expect( screen.findByText( /Subscribers on other tiers/ ) ).resolves.toBeInTheDocument();
} );

it( 'searches five tiers and saves the selected tier ID', async () => {
	const next = { ...state, rules: [ { ...rule, tier_id: 42 }, other ] };
	const onChange = jest.fn();
	jest.mocked( restApi.updateSettings ).mockResolvedValue( { jetpack_paywall_rules: next } );
	render(
		<PaywallRulesSection state={ state } options={ fiveTierOptions } onChange={ onChange } />
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Edit Travel' } ) );
	const picker = await screen.findByRole( 'combobox', { name: 'Newsletter tier' } );
	expect( picker ).toHaveTextContent( 'Gold' );
	expect( screen.getByText( /Subscribers on other tiers/ ) ).toBeInTheDocument();
	fireEvent.click( picker );
	fireEvent.change( await screen.findByPlaceholderText( 'Search' ), {
		target: { value: 'found' },
	} );
	expect( screen.queryByRole( 'option', { name: 'Gold' } ) ).not.toBeInTheDocument();
	fireEvent.click( await screen.findByRole( 'option', { name: 'Founders' } ) );
	fireEvent.click( screen.getByRole( 'button', { name: 'Save changes' } ) );
	await waitFor( () => expect( onChange ).toHaveBeenCalledWith( next ) );
	expect( restApi.updateSettings ).toHaveBeenCalledWith( {
		jetpack_paywall_rules: { revision: 'r1', rules: next.rules },
	} );
} );

it( 'requires an explicit selection to replace a deleted tier with all paid subscribers', async () => {
	const current = { ...state, rules: [ { ...rule, tier_id: 99 } ] };
	const next = { ...state, rules: [ { ...rule, tier_id: 0 } ] };
	jest.mocked( restApi.updateSettings ).mockResolvedValue( { jetpack_paywall_rules: next } );
	render(
		<PaywallRulesSection state={ current } options={ fiveTierOptions } onChange={ jest.fn() } />
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Edit Travel' } ) );
	const picker = await screen.findByRole( 'combobox', { name: 'Newsletter tier' } );
	const save = screen.getByRole( 'button', { name: 'Save changes' } );
	expect( screen.getByText( /This plan is unavailable/ ) ).toBeInTheDocument();
	expect( screen.queryByText( /Subscribers on other tiers/ ) ).not.toBeInTheDocument();
	expect( save ).toHaveAttribute( 'aria-disabled', 'true' );
	fireEvent.click( picker );
	fireEvent.click( await screen.findByRole( 'option', { name: 'All paid subscribers' } ) );
	expect( screen.queryByText( /Subscribers on other tiers/ ) ).not.toBeInTheDocument();
	fireEvent.click( save );
	await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
	expect( restApi.updateSettings ).toHaveBeenCalledWith( {
		jetpack_paywall_rules: { revision: 'r1', rules: next.rules },
	} );
} );

it( 'keeps a failed removal open and reloads stale rules without reporting a removal', async () => {
	const onChange = jest.fn();
	const onSuccess = jest.fn();
	jest.mocked( restApi.updateSettings ).mockRejectedValue( { status: 409, message: 'Conflict' } );
	jest.mocked( restApi.fetchSettings ).mockResolvedValue( { jetpack_paywall_rules: state } );
	render(
		<PaywallRulesSection
			state={ state }
			options={ options }
			onChange={ onChange }
			onSuccess={ onSuccess }
		/>
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Remove Travel' } ) );
	fireEvent.click( await screen.findByRole( 'button', { name: 'Remove rule' } ) );
	fireEvent.click( await screen.findByRole( 'button', { name: 'Reload rules' } ) );
	await waitFor( () => expect( onChange ).toHaveBeenCalledWith( state ) );
	expect( onSuccess ).not.toHaveBeenCalled();
	expect( restApi.updateSettings ).toHaveBeenCalledTimes( 1 );
} );

it( 'blocks an include filter with a deleted tag even when another tag resolves', async () => {
	jest.mocked( apiFetch ).mockResolvedValue( [ { id: 1, name: 'Europe' } ] );
	const tagged = { ...rule, tags: { mode: 'include' as const, terms: [ 1, 2 ] } };
	render(
		<PaywallRulesSection
			state={ { ...state, rules: [ tagged ] } }
			options={ options }
			onChange={ jest.fn() }
		/>
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Edit Travel' } ) );
	await expect(
		screen.findByText( /Remove or replace deleted terms/ )
	).resolves.toBeInTheDocument();
	expect( screen.getByRole( 'button', { name: 'Save changes' } ) ).toHaveAttribute(
		'aria-disabled',
		'true'
	);
} );

it( 'retains the saved filter if a lookup fails during a rename', async () => {
	jest.mocked( apiFetch ).mockRejectedValue( new Error( 'Unavailable' ) );
	const tagged = { ...rule, tags: { mode: 'exclude' as const, terms: [ 8 ] } };
	jest.mocked( restApi.updateSettings ).mockResolvedValue( { jetpack_paywall_rules: state } );
	render(
		<PaywallRulesSection
			state={ { ...state, rules: [ tagged ] } }
			options={ options }
			onChange={ jest.fn() }
		/>
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Edit Travel' } ) );
	fireEvent.change( await screen.findByRole( 'textbox', { name: /Name/ } ), {
		target: { value: 'Trips' },
	} );
	const save = screen.getByRole( 'button', { name: 'Save changes' } );
	await waitFor( () => expect( save ).not.toHaveAttribute( 'aria-disabled', 'true' ) );
	fireEvent.click( save );
	await waitFor( () =>
		expect( restApi.updateSettings ).toHaveBeenCalledWith( {
			jetpack_paywall_rules: { revision: 'r1', rules: [ { ...tagged, name: 'Trips' } ] },
		} )
	);
} );

it( 'links to plan setup and disables paid access when there are no paid plans', async () => {
	render(
		<PaywallRulesSection
			state={ { ...state, rules: [] } }
			options={ { ...options, hasActivePlan: false, tiers: [] } }
			plansUrl="https://example.com/plans"
			onChange={ jest.fn() }
		/>
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Add a rule' } ) );
	const paid = await screen.findByRole( 'radio', { name: 'Paid subscribers' } );
	expect( paid ).toHaveAttribute( 'aria-disabled', 'true' );
	expect( paid ).toHaveAccessibleDescription( /Only paid subscribers can read them/ );
	const setup = screen.getByRole( 'link', { name: /Turn on paid subscribers/ } );
	expect( setup ).toHaveAttribute( 'href', 'https://example.com/plans#add-tier-plan' );
	expect( paid.compareDocumentPosition( setup ) ).toBe( Node.DOCUMENT_POSITION_FOLLOWING );
} );

const confirmation = ( count: number, confirm: string, key = 'code' ) => ( {
	status: 428,
	response: { [ key ]: 'paywall_rules_confirm', message: 'Confirm', data: { count, confirm } },
} );

it( 'links each rule to its posts, also after a downgrade', () => {
	render(
		<PaywallRulesSection
			state={ state }
			options={ { ...options, canEdit: false } }
			onChange={ jest.fn() }
		/>
	);
	expect( screen.getByRole( 'link', { name: /View posts.*Travel/ } ) ).toHaveAttribute(
		'href',
		'https://example.com/wp-admin/edit.php?post_type=post&paywall_rule=travel'
	);
} );

it( 'shows the affected posts before a removal that opens them', async () => {
	const onChange = jest.fn();
	const next = { ...state, rules: [ other ], revision: 'r2' };
	jest
		.mocked( restApi.updateSettings )
		.mockRejectedValueOnce( confirmation( 2, 'abc' ) )
		.mockRejectedValueOnce( confirmation( 3, 'def' ) )
		.mockResolvedValueOnce( { jetpack_paywall_rules: next } );
	render( <PaywallRulesSection state={ state } options={ options } onChange={ onChange } /> );
	fireEvent.click( screen.getByRole( 'button', { name: 'Remove Travel' } ) );
	fireEvent.click( await screen.findByRole( 'button', { name: 'Remove rule' } ) );

	await expect(
		screen.findByText( 'Removing “Travel” lets more people read 2 published or scheduled posts.' )
	).resolves.toBeInTheDocument();
	expect( screen.getByRole( 'link', { name: /View affected posts/ } ) ).toHaveAttribute(
		'href',
		'https://example.com/wp-admin/edit.php?post_type=post&paywall_opened=abc'
	);
	expect( onChange ).not.toHaveBeenCalled();

	const confirm = screen.getByRole( 'button', { name: 'Remove and open posts' } );
	await waitFor( () => expect( confirm ).toBeEnabled() );
	fireEvent.click( confirm );
	await expect( screen.findByText( /read 3 published/ ) ).resolves.toBeInTheDocument();
	await waitFor( () => expect( confirm ).toBeEnabled() );
	fireEvent.click( confirm );
	await waitFor( () => expect( onChange ).toHaveBeenCalledWith( next ) );
	expect( restApi.updateSettings ).toHaveBeenLastCalledWith( {
		jetpack_paywall_rules: { revision: 'r1', rules: [ other ], confirm: 'def' },
	} );
} );

it( 'keeps the draft when the administrator declines, and confirms only the last warning', async () => {
	jest.mocked( isSimpleSite ).mockReturnValue( true );
	const respond = ( body: unknown ) => ( { json: async () => body } );
	const saves: unknown[] = [];
	jest
		.mocked( apiFetch )
		.mockImplementation( async ( { method, data }: { method?: string; data?: unknown } ) => {
			if ( method !== 'POST' ) {
				return [];
			}
			saves.push( data );
			if ( saves.length < 4 ) {
				const { status, response } = confirmation( saves.length, `c${ saves.length }`, 'error' );
				throw { status, json: async () => response };
			}
			return respond( { updated: { jetpack_paywall_rules: state } } );
		} );
	const onChange = jest.fn();
	render( <PaywallRulesSection state={ state } options={ options } onChange={ onChange } /> );
	fireEvent.click( screen.getByRole( 'button', { name: 'Edit Travel' } ) );
	fireEvent.click( await screen.findByRole( 'radio', { name: 'Subscribers' } ) );
	fireEvent.click( screen.getByRole( 'button', { name: 'Save changes' } ) );
	await expect(
		screen.findByText( 'Saving this rule lets more people read 1 published or scheduled post.' )
	).resolves.toBeInTheDocument();

	fireEvent.click( screen.getByRole( 'button', { name: 'Keep editing' } ) );
	await waitFor( () => expect( screen.queryByText( /lets more people/ ) ).not.toBeInTheDocument() );
	expect( screen.getByRole( 'radio', { name: 'Subscribers' } ) ).toBeChecked();
	fireEvent.click( screen.getByRole( 'button', { name: 'Save changes' } ) );
	const confirm = await screen.findByRole( 'button', { name: 'Save and open posts' } );
	expect( speak ).not.toHaveBeenCalled();
	fireEvent.click( confirm );
	await waitFor( () =>
		expect( speak ).toHaveBeenCalledWith(
			'Saving this rule lets more people read 3 published or scheduled posts.',
			'assertive'
		)
	);
	await waitFor( () => expect( confirm ).toBeEnabled() );
	fireEvent.click( confirm );
	await waitFor( () => expect( onChange ).toHaveBeenCalledWith( state ) );

	const edited = { ...rule, access: 'subscribers', tier_id: 0 };
	const change = { revision: 'r1', rules: [ edited, other ] };
	expect( saves ).toEqual( [
		{ jetpack_paywall_rules: change },
		{ jetpack_paywall_rules: change },
		{ jetpack_paywall_rules: { ...change, confirm: 'c2' } },
		{ jetpack_paywall_rules: { ...change, confirm: 'c3' } },
	] );
} );
