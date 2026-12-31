import { useStatsSettings } from '@jetpack-premium-analytics/data';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { reloadPage } from './reload-page';
import { SettingsForm } from './settings-form';

jest.mock( './reload-page', () => ( { reloadPage: jest.fn() } ) );

jest.mock( '@jetpack-premium-analytics/data', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/data' ),
	useStatsSettings: jest.fn(),
} ) );

const mockTrackEvent = jest.fn();
jest.mock( '@jetpack-premium-analytics/widgets-toolkit', () => ( {
	useTrackEvent: () => mockTrackEvent,
} ) );

const mockCreateErrorNotice = jest.fn();
// A spread of the real module reads its lazy exports too early, so only `useDispatch` is swapped.
jest.mock( '@wordpress/data', () => {
	const actual = jest.requireActual( '@wordpress/data' );
	return new Proxy( actual, {
		get: ( target, name ) =>
			name === 'useDispatch'
				? () => ( { createErrorNotice: mockCreateErrorNotice, createSuccessNotice: jest.fn() } )
				: target[ name ],
	} );
} );

const useStatsSettingsMock = useStatsSettings as jest.Mock;

const SETTINGS = {
	admin_bar: true,
	roles: [ 'administrator' ],
	count_roles: [],
};

const ROLES = [
	{ slug: 'administrator', name: 'Administrator', count: null },
	{ slug: 'editor', name: 'Editor', count: null },
];

const setScriptData = ( fields?: string[] ) => {
	window.JetpackScriptData = {
		premium_analytics: {
			stats_settings: {
				fields,
				roles: ROLES,
				features_url: null,
				features_screen: null,
			},
		},
	} as typeof window.JetpackScriptData;
};

describe( 'SettingsForm', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		setScriptData();
	} );

	afterEach( () => {
		delete window.JetpackScriptData;
	} );

	it.each( [
		[
			'the reason the site gave',
			{ code: 'stats_settings_invalid_role', message: 'Unknown role `ghost`.' },
			'Your Stats settings could not be saved: Unknown role `ghost`.',
		],
		[
			'no reason when the request never reached the site',
			{ code: 'offline_error', message: 'You are probably offline.' },
			'Your Stats settings could not be saved.',
		],
	] )( 'reports a refused save with %s', async ( _title, error, notice ) => {
		useStatsSettingsMock.mockReturnValue( {
			settings: SETTINGS,
			isError: false,
			saveChange: jest.fn().mockRejectedValue( error ),
		} );

		render( <SettingsForm /> );
		await userEvent.click(
			screen.getByRole( 'checkbox', { name: 'Include a small chart in admin bar' } )
		);

		expect( mockCreateErrorNotice ).toHaveBeenCalledWith( notice, {
			id: 'stats-settings-save-failed',
			type: 'snackbar',
		} );
	} );

	it.each( [
		[
			'a switch turning off',
			{},
			async () =>
				userEvent.click(
					screen.getByRole( 'checkbox', { name: 'Include a small chart in admin bar' } )
				),
			[ { setting: 'admin_bar', enabled: false } ],
		],
		[
			'a role added',
			{},
			async () => {
				await userEvent.click(
					screen.getByRole( 'combobox', { name: 'Count logged in page views from' } )
				);
				await userEvent.click( await screen.findByRole( 'option', { name: 'Editor' } ) );
			},
			[ { setting: 'count_roles', enabled: true, role: 'editor' } ],
		],
		[
			'a role removed, without the administrator role the field keeps',
			{ roles: [ 'administrator', 'editor' ] },
			async () => userEvent.click( screen.getByRole( 'button', { name: 'Remove' } ) ),
			[ { setting: 'roles', enabled: false, role: 'editor' } ],
		],
	] )( 'records %s', async ( _title, stored, interact, events ) => {
		useStatsSettingsMock.mockReturnValue( {
			settings: { ...SETTINGS, ...stored },
			isError: false,
			saveChange: jest.fn().mockResolvedValue( undefined ),
		} );

		render( <SettingsForm /> );
		await interact();

		expect( mockTrackEvent.mock.calls ).toEqual(
			events.map( event => [ 'jetpack_premium_analytics_settings_changed', event ] )
		);
	} );

	it.each( [
		[ 'reloads the page once the AI tab is saved', 'Show the AI tab', 1 ],
		[ 'stays on the page once another setting is saved', 'Include a small chart in admin bar', 0 ],
	] )( '%s', async ( _title, toggle, reloads ) => {
		setScriptData( [ 'admin_bar', 'ai_tab' ] );
		useStatsSettingsMock.mockReturnValue( {
			settings: { ...SETTINGS, ai_tab: true },
			isError: false,
			saveChange: jest.fn().mockResolvedValue( undefined ),
		} );

		render( <SettingsForm /> );
		await userEvent.click( screen.getByRole( 'checkbox', { name: toggle } ) );

		expect( reloadPage ).toHaveBeenCalledTimes( reloads );
	} );

	it( 'locks every setting while the AI tab saves, and unlocks them with focus back on the switch when the site refuses it', async () => {
		setScriptData( [ 'admin_bar', 'ai_tab', 'roles' ] );
		let refuse = () => {};
		useStatsSettingsMock.mockReturnValue( {
			settings: { ...SETTINGS, ai_tab: true },
			isError: false,
			saveChange: () =>
				new Promise(
					( _resolve, reject ) => ( refuse = () => reject( { code: 'offline_error' } ) )
				),
		} );

		render( <SettingsForm /> );
		const aiTab = screen.getByRole( 'checkbox', { name: 'Show the AI tab' } );
		await userEvent.click( aiTab );
		// jsdom keeps focus on a disabled control, where a browser drops it.
		act( () => aiTab.blur() );
		const adminBar = screen.getByRole( 'checkbox', { name: 'Include a small chart in admin bar' } );
		const roles = screen.getByRole( 'combobox', { name: 'Allow Jetpack Stats to be viewed by' } );
		expect( adminBar ).toBeDisabled();
		expect( roles ).toBeDisabled();

		await act( async () => refuse() );

		expect( adminBar ).toBeEnabled();
		expect( roles ).toBeEnabled();
		expect( aiTab ).toHaveFocus();
	} );

	it( 'records nothing when the site refuses the save', async () => {
		useStatsSettingsMock.mockReturnValue( {
			settings: SETTINGS,
			isError: false,
			saveChange: jest.fn().mockRejectedValue( { code: 'offline_error' } ),
		} );

		render( <SettingsForm /> );
		await userEvent.click(
			screen.getByRole( 'checkbox', { name: 'Include a small chart in admin bar' } )
		);

		expect( mockTrackEvent ).not.toHaveBeenCalled();
	} );

	it( 'says the settings could not be loaded when the site does not return them', () => {
		useStatsSettingsMock.mockReturnValue( {
			settings: undefined,
			isError: true,
			saveChange: jest.fn(),
		} );

		render( <SettingsForm /> );

		// The Notice also announces its text through a live region, so it appears twice.
		expect(
			screen.getAllByText(
				'Your Stats settings could not be loaded. Reload the page to try again.'
			)
		).not.toHaveLength( 0 );
	} );

	it( 'leaves out a card whose settings the site does not offer', () => {
		setScriptData( [ 'admin_bar', 'consent' ] );
		useStatsSettingsMock.mockReturnValue( {
			settings: SETTINGS,
			isError: false,
			saveChange: jest.fn(),
		} );

		render( <SettingsForm /> );

		expect( screen.getByText( 'Admin bar widget' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Manage permissions' ) ).not.toBeInTheDocument();
		expect( useStatsSettingsMock ).toHaveBeenCalledWith( [ 'admin_bar' ] );
	} );

	it( 'draws no form, and no load error, when the site offers no setting', () => {
		setScriptData( [ 'consent' ] );
		useStatsSettingsMock.mockReturnValue( {
			settings: undefined,
			isError: true,
			saveChange: jest.fn(),
		} );

		const { container } = render( <SettingsForm /> );

		expect( container ).toBeEmptyDOMElement();
	} );
} );
