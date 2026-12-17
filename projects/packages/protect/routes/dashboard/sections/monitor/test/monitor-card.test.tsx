import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useState } from '@wordpress/element';
import MonitorCard from '../monitor-card';
import type { ProtectSettings, ProtectSettingsData } from '../../../data/use-protect-settings';
import type { MonitorState, UptimeDay } from '../types';

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );

const mockApiFetch = apiFetch as unknown as jest.Mock;

// The connect link's query: who sent it, and where it returns.
const connectQuery = ( link: HTMLElement ) =>
	Object.fromEntries( new URL( link.getAttribute( 'href' ), 'https://example.com/' ).searchParams );

const CONNECT_QUERY = {
	page: 'jetpack',
	connect_url_redirect: '1',
	from: 'jetpack_protect_dashboard_monitor',
	redirect_after_auth: window.location.href,
};

const days: UptimeDay[] = [
	{ date: '2026-03-12', status: 'monitor_inactive', downtimeInMinutes: 0 },
	{ date: '2026-03-13', status: 'down', downtimeInMinutes: 12 },
	{ date: '2026-03-14', status: 'up', downtimeInMinutes: 0 },
];

const renderCard = (
	settings: Partial< ProtectSettingsData > = {},
	state: Partial< MonitorState > = {},
	openTab = jest.fn()
) =>
	render(
		<MonitorCard
			state={ {
				available: true,
				active: true,
				uptimeDays: 40,
				siteConnected: true,
				offlineMode: false,
				userConnected: true,
				alertEmail: null,
				hostingMessage: false,
				...state,
			} }
			settings={
				{
					settings: null,
					isSaving: () => false,
					refresh: jest.fn(),
					...settings,
				} as ProtectSettingsData
			}
			openTab={ openTab }
		/>
	);

describe( 'MonitorCard', () => {
	beforeEach( () => {
		mockApiFetch.mockReset();
	} );

	it.each( [
		[ 'up', true, 'Operational' ],
		[ 'down', false, 'Down' ],
		[ 'unknown', null, 'Status unknown' ],
	] )( 'shows the current status when the site is %s', async ( _name, isUp, badge ) => {
		mockApiFetch.mockResolvedValue( { days, isUp } );
		renderCard();

		await expect( screen.findByText( badge ) ).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Last 3 days uptime' ) ).toBeInTheDocument();
		// 12 minutes down out of two monitored days; the day with no data doesn't count.
		expect( screen.getByText( '99.583%' ) ).toBeInTheDocument();
		expect( screen.getAllByRole( 'listitem' ).map( item => item.textContent ) ).toEqual( [
			'March 12, 2026: No data',
			'March 13, 2026: Down for 12 minutes',
			'March 14, 2026: Operational all day',
		] );
		expect( mockApiFetch ).toHaveBeenCalledWith( { path: '/jetpack/v4/protect-dashboard/uptime' } );
	} );

	it.each( [
		[ 'Monitor is unavailable', { available: false }, null, 'Unavailable' ],
		[ 'Monitor is off', { active: false }, null, 'Enable downtime monitoring' ],
		[
			'Monitor was turned off since page load',
			{},
			{ monitor: false },
			'Enable downtime monitoring',
		],
	] )( 'asks for no uptime when %s', ( _name, state, liveSettings, text ) => {
		renderCard( { settings: liveSettings }, state );

		expect( screen.getByText( text ) ).toBeInTheDocument();
		expect( mockApiFetch ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'the site qualifies and was down long enough', true, 16, true ],
		[ 'the site does not qualify', false, 16, false ],
		[ 'the site was not down long enough', true, 15, false ],
	] )(
		'asks about the hosting message only when %s',
		async ( _name, hostingMessage, downtimeInMinutes, asked ) => {
			mockApiFetch.mockResolvedValue( {
				days: [ { date: '2026-03-13', status: 'down', downtimeInMinutes } ],
				isUp: true,
			} );
			renderCard( {}, { hostingMessage } );

			await expect( screen.findByText( 'Operational' ) ).resolves.toBeInTheDocument();
			expect(
				mockApiFetch.mock.calls.some(
					( [ { path } ] ) => path === '/jetpack/v4/protect-dashboard/hosting-message'
				)
			).toBe( asked );
		}
	);

	it( 'offers a retry that skips the remembered failure when WordPress.com fails', async () => {
		mockApiFetch.mockRejectedValueOnce( { code: 'uptime_unavailable' } );
		mockApiFetch.mockResolvedValue( { days, isUp: true } );
		renderCard();

		await expect(
			screen.findByText( 'Uptime history is unavailable right now.' )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Status unknown' ) ).toBeInTheDocument();
		await userEvent.click( screen.getByRole( 'button', { name: 'Try again' } ) );

		await expect( screen.findByText( 'Operational' ) ).resolves.toBeInTheDocument();
		expect( mockApiFetch ).toHaveBeenLastCalledWith( {
			path: '/jetpack/v4/protect-dashboard/uptime?retry=1',
		} );
	} );

	it.each( [
		[ 'at page load', { userConnected: false }, 0 ],
		[ 'since page load', {}, 1 ],
	] )(
		'starts the account connection for a user who is not connected %s',
		async ( _name, state, requests ) => {
			mockApiFetch.mockRejectedValue( { code: 'not_connected' } );
			renderCard( {}, state );

			const link = await screen.findByRole( 'link', { name: 'Connect your account' } );
			expect( connectQuery( link ) ).toMatchObject( CONNECT_QUERY );
			expect( screen.getByText( 'On' ) ).toBeInTheDocument();
			expect(
				screen.getByText( /^Downtime monitoring is on\. .* get alerts/ )
			).toBeInTheDocument();
			expect( screen.queryByText( /days uptime$/ ) ).not.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Try again' } ) ).not.toBeInTheDocument();
			expect( mockApiFetch ).toHaveBeenCalledTimes( requests );
		}
	);

	it( 'keeps Monitor from being turned on until the user connects their account', () => {
		renderCard( {}, { active: false, userConnected: false } );

		const toggle = screen.getByRole( 'switch', { name: 'Enable downtime monitoring' } );
		expect( toggle ).toHaveAttribute( 'aria-disabled', 'true' );
		expect(
			screen.getByText( 'Connect your WordPress.com account to turn on downtime monitoring.' )
		).toBeInTheDocument();
		expect(
			connectQuery( screen.getByRole( 'link', { name: 'Connect your account' } ) )
		).toMatchObject( CONNECT_QUERY );
	} );

	// The direct link would register the site without recording the Terms of Service.
	it( 'sends a site that is not registered to the Connectors card', () => {
		renderCard( {}, { active: false, siteConnected: false, userConnected: false } );

		expect( screen.getByRole( 'link', { name: 'Connect your account' } ) ).toHaveAttribute(
			'href',
			'options-connectors.php?connector=wordpress_com'
		);
	} );

	it( 'offers no connect link in offline mode', () => {
		renderCard( {}, { active: false, userConnected: false, offlineMode: true } );

		expect(
			screen.getByText( 'Connect your WordPress.com account to turn on downtime monitoring.' )
		).toBeInTheDocument();
		expect(
			screen.queryByRole( 'link', { name: 'Connect your account' } )
		).not.toBeInTheDocument();
	} );

	it( 'offers the toggle when the server says Monitor was turned off elsewhere', async () => {
		mockApiFetch.mockRejectedValue( { code: 'monitor_inactive' } );
		const Card = () => {
			const [ live, setLive ] = useState< ProtectSettings | null >( null );
			const refresh = useCallback( async () => setLive( { monitor: false } ), [] );
			return (
				<MonitorCard
					state={ {
						available: true,
						active: true,
						uptimeDays: 40,
						siteConnected: true,
						offlineMode: false,
						userConnected: true,
						alertEmail: null,
						hostingMessage: false,
					} }
					settings={
						{ settings: live, isSaving: () => false, refresh } as unknown as ProtectSettingsData
					}
					openTab={ jest.fn() }
				/>
			);
		};
		render( <Card /> );

		await expect(
			screen.findByRole( 'switch', { name: 'Enable downtime monitoring' } )
		).resolves.not.toBeChecked();
		expect( screen.queryByText( 'Configure downtime monitoring' ) ).not.toBeInTheDocument();
		expect(
			screen.queryByText( 'Uptime history is unavailable right now.' )
		).not.toBeInTheDocument();
	} );

	it( 'waits for a Monitor save to finish before asking for uptime', () => {
		renderCard( { settings: { monitor: true }, isSaving: key => key === 'monitor' } );

		expect( mockApiFetch ).not.toHaveBeenCalled();
	} );

	it( 'opens the Settings tab at its own card', async () => {
		mockApiFetch.mockResolvedValue( { days, isUp: true } );
		const openTab = jest.fn();
		renderCard( {}, {}, openTab );

		await userEvent
			.setup()
			.click( screen.getByRole( 'link', { name: 'Configure downtime monitoring' } ) );

		expect( openTab ).toHaveBeenCalledWith( 'settings', { section: 'monitor' } );
	} );
} );
