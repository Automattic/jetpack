import { readFileSync } from 'node:fs';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
	bell,
	chartBar,
	border,
	drafts,
	envelope,
	postCommentsForm,
	published,
} from '@wordpress/icons';
import { Children, isValidElement } from 'react';
import useAnalytics from '../../../../hooks/use-analytics';
import { isWanted, startBenefits } from '../lib';
import { Wizard } from '../wizard';
import type { UserEvent } from '@testing-library/user-event';
import type { ReactElement, ReactNode } from 'react';

/*
 * The slice of `useConnection` the wizard reads. Held in a mutable object rather
 * than re-mocked per test, because the hook hands the same object back on every
 * render: a test moves it and re-renders, the way the store would.
 */
const mockConnection: {
	handleRegisterSite: jest.Mock< Promise< unknown >, [] >;
	siteIsRegistering: boolean;
	userIsConnecting: boolean;
	isRegistered: boolean;
	isUserConnected: boolean;
	connectError: Record< string, unknown > | false;
	known: boolean;
} = {
	handleRegisterSite: jest.fn(),
	siteIsRegistering: false,
	userIsConnecting: false,
	isRegistered: false,
	isUserConnected: false,
	connectError: false,
	known: true,
};

const mockUseConnection = jest.fn( () => mockConnection );

jest.mock( '@automattic/jetpack-connection', () => ( {
	__esModule: true,
	CONNECTION_FROM: jest.requireActual( '@automattic/jetpack-connection' ).CONNECTION_FROM,
	useConnection: ( ...args: unknown[] ) => mockUseConnection( ...( args as [] ) ),
	// The real helper: what counts as a mapped message is part of what is under test.
	getRegistrationErrorDisplay: jest.requireActual( '@automattic/jetpack-connection' )
		.getRegistrationErrorDisplay,
} ) );

jest.mock( '../use-connection-known', () => ( {
	__esModule: true,
	useConnectionKnown: () => mockConnection.known,
} ) );

// Defaults to false: only the arrival test turns it on.
const mockJustConnected = jest.fn( () => false );

jest.mock( '../use-just-connected', () => ( {
	__esModule: true,
	useJustConnected: () => mockJustConnected(),
	markConnecting: jest.fn(),
} ) );

const mockRecordEvent = jest.mocked( jest.mocked( useAnalytics )().recordEvent );

/*
 * What the feature step offers, mocked rather than driven through the modules store.
 * These tests are about the shell and the way through it, and two modules start on
 * and two off so a run can switch more than one in either direction.
 */
const mockModules = [
	{
		slug: 'stats',
		name: 'Jetpack Stats',
		description: 'Traffic insights.',
		icon: chartBar,
		activated: true,
		locked: false,
	},
	{
		slug: 'subscriptions',
		name: 'Subscriptions',
		description: 'Sends new posts out by email.',
		icon: envelope,
		activated: true,
		locked: false,
	},
	{
		slug: 'monitor',
		name: 'Downtime Monitor',
		description: 'Alerts if it goes down.',
		icon: bell,
		activated: false,
		locked: false,
	},
	{
		slug: 'contact-form',
		name: 'Contact Form',
		description: 'A form people can write in.',
		icon: postCommentsForm,
		activated: false,
		locked: false,
	},
];

const mockApply = jest.fn( ( modules: typeof mockModules, wanted: Record< string, boolean > ) =>
	Promise.resolve(
		modules.map( module => {
			const want = isWanted( wanted, module );

			// As the real one does: a module already in the wanted state is not asked
			// to change, and must not be counted as though it had.
			return {
				slug: module.slug,
				name: module.name,
				wanted: want,
				ok: true,
				changed: want !== module.activated,
			};
		} )
	)
);

// Moved per test: the modules on offer, whether they are still loading, and whether an apply runs.
const mockSetup: { modules: typeof mockModules; isLoading: boolean; isApplying: boolean } = {
	modules: mockModules,
	isLoading: false,
	isApplying: false,
};

jest.mock( '../use-setup-modules', () => ( {
	__esModule: true,
	useSetupModules: () => ( { modules: mockSetup.modules, isLoading: mockSetup.isLoading } ),
	useApplySetupModules: () => ( { apply: mockApply, isApplying: mockSetup.isApplying } ),
} ) );

type MockProduct = {
	title?: string;
	hasPaidPlanForProduct?: boolean;
	hostPurchaseUrl?: string | null;
	pricingForUi?: { available?: boolean; catalogAvailable?: boolean; fullPrice?: number };
};

// The products request, answered with nothing on sale unless a test says otherwise.
const mockProducts: {
	data: Record< string, MockProduct >;
	isLoading: boolean;
	isError: boolean;
} = { data: {}, isLoading: false, isError: false };

const mockUseAllProducts = jest.fn( () => mockProducts );

jest.mock( '../../../../data/products/use-all-products', () => ( {
	__esModule: true,
	useAllProducts: () => mockUseAllProducts(),
} ) );

const mockApiFetch = jest.fn( () => Promise.resolve( {} ) );

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: ( ...args: unknown[] ) => mockApiFetch( ...( args as [] ) ),
} ) );

const exitUrl = 'http://example.com/wp-admin/admin.php?page=my-jetpack';
const dashboardUrl = 'http://example.com/wp-admin/';
const featuresUrl = `${ exitUrl }&p=%2Ffeatures`;

// Where the wizard sent the browser, which is the only thing jsdom lets us see.
const mockAssignLocation = jest.fn();

jest.mock( '../../../../hooks/use-notification-watcher/assignLocation', () => ( {
	__esModule: true,
	assignLocation: ( url: string ) => mockAssignLocation( url ),
} ) );

const assignedHref = () => mockAssignLocation.mock.calls.at( -1 )?.[ 0 ] ?? null;

// The run as session storage holds it, so a test can see it survive or go.
const savedRun = () => window.sessionStorage.getItem( 'jetpack-onboarding-run' );

// The start screen's restore callback, so a test can play Back from WordPress.com.
let mockOnRestore: () => void = () => {};

jest.mock( '../use-restored-connection', () => ( {
	__esModule: true,
	useRestoredConnection: ( onRestore: () => void ) => {
		mockOnRestore = onRestore;
	},
} ) );

beforeEach( () => {
	mockAssignLocation.mockClear();
	mockApiFetch.mockClear();
	mockApiFetch.mockResolvedValue( {} );
	mockRecordEvent.mockClear();
	mockUseConnection.mockClear();
	mockConnection.handleRegisterSite.mockReset();
	mockConnection.handleRegisterSite.mockResolvedValue( undefined );
	mockConnection.siteIsRegistering = false;
	mockConnection.userIsConnecting = false;
	mockConnection.isRegistered = false;
	mockConnection.isUserConnected = false;
	mockConnection.connectError = false;
	mockConnection.known = true;
	mockSetup.modules = mockModules;
	mockSetup.isLoading = false;
	mockSetup.isApplying = false;
	mockJustConnected.mockReturnValue( false );
	mockApply.mockClear();
	mockUseAllProducts.mockClear();
	mockProducts.data = {};
	mockProducts.isLoading = false;
	mockProducts.isError = false;
	// The run is kept in session storage now, so one test's answers would
	// otherwise be the next one's starting point.
	window.sessionStorage.clear();
	window.location.hash = '';
} );

/**
 * Render the wizard.
 *
 * @param options                 - How the wizard is opened.
 * @param options.isUserConnected - Whether the user has already been to WordPress.com.
 * @param options.isRegistered    - Whether the site is connected, which a connected user implies.
 * @return The user-event instance and a re-render that keeps the same props.
 */
const setupWizard = ( { isUserConnected = false, isRegistered = isUserConnected } = {} ) => {
	mockConnection.isUserConnected = isUserConnected;
	mockConnection.isRegistered = isRegistered;

	const user = userEvent.setup();
	const { rerender, unmount } = render(
		<Wizard exitUrl={ exitUrl } featuresUrl={ featuresUrl } dashboardUrl={ dashboardUrl } />
	);

	return {
		user,
		// Standing in for a reload: the run is read once per mount.
		unmount,
		// Re-renders with the same props, so a move in the connection mock reaches
		// the component the way a store update would.
		refresh: () =>
			rerender(
				<Wizard exitUrl={ exitUrl } featuresUrl={ featuresUrl } dashboardUrl={ dashboardUrl } />
			),
	};
};

const getStarted = () => screen.getByRole( 'button', { name: 'Get started' } );

const heading = () => screen.getByRole( 'heading', { level: 1 } );

// A rail row, found by its label rather than by position.
const railStep = ( name: string ) =>
	within( screen.getByRole( 'navigation', { name: 'Setup steps' } ) ).getByRole( 'button', {
		name,
	} );

// The first path of an icon from `@wordpress/icons`, read off the package rather
// than copied into the test, so the two cannot drift apart. It is enough to tell
// the three status glyphs apart: `published` leads with its ring, `drafts` with
// its half fill, and `border` has only its dashed ring.
const firstPath = ( icon: ReactElement ): string => {
	// Not a DOM node: this is the React element the icon module exports, read
	// before it is ever rendered.
	// eslint-disable-next-line testing-library/no-node-access
	const [ first ] = Children.toArray( ( icon.props as { children?: ReactNode } ).children );
	return isValidElement( first ) ? ( first.props as { d: string } ).d : '';
};

const GLYPH_BY_PATH: Record< string, string > = {
	[ firstPath( published ) ]: 'done',
	[ firstPath( drafts ) ]: 'current',
	[ firstPath( border ) ]: 'upcoming',
};

// Which status glyph a rail row is showing: 'done', 'current', or 'upcoming'.
// The glyph is aria-hidden, as a decorative status marker should be, so there
// is no accessible query for it and the path has to be read off the SVG.
const railGlyph = ( name: string ) =>
	// eslint-disable-next-line testing-library/no-node-access
	GLYPH_BY_PATH[ railStep( name ).querySelector( 'svg path' )?.getAttribute( 'd' ) ?? '' ];

// A question step needs a choice before Continue is live; the feature step starts
// with every row answered. The start step is not advanced this way: it leaves
// wp-admin entirely.
const settleCalls = () =>
	mockApiFetch.mock.calls.filter( call => JSON.stringify( call ).includes( 'onboarding/settled' ) );

const advance = async ( user: UserEvent, times: number ) => {
	for ( let i = 0; i < times; i++ ) {
		const radios = screen.queryAllByRole( 'radio' );
		if ( radios.length ) {
			await user.click( radios[ 0 ] );
		}
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		// Leaving the feature step switches the modules, so the next one arrives async.
		await waitFor( () => expect( screen.getByRole( 'heading', { level: 1 } ) ).toBeVisible() );
	}
};

describe( 'Wizard start screen', () => {
	it( 'opens on the start screen while nobody is connected', () => {
		setupWizard();

		expect( heading() ).toHaveTextContent( 'Start with Jetpack for free' );
		// The start screen shows no progress of its own, so only the rail counts.
		expect( screen.getByText( 'Step 1 of 4' ) ).toBeInTheDocument();
		expect( railGlyph( 'Connect' ) ).toBe( 'current' );
	} );

	it( 'leaves one control on it: the account question is not asked here', () => {
		setupWizard();

		// One control, not two: WordPress.com asks whether they already have an
		// account, so this screen does not have to.
		expect(
			screen.queryByRole( 'button', { name: 'I already have an account' } )
		).not.toBeInTheDocument();
		expect( getStarted() ).toBeInTheDocument();
	} );

	// skipPricingPage is load-bearing, not a preference: the plans page drops
	// redirect_after_auth, so without it the user never comes back here.
	it( 'asks the connection to bring the user back to the wizard', () => {
		setupWizard();

		expect( mockUseConnection ).toHaveBeenCalledWith( {
			from: 'my_jetpack_onboarding',
			redirectUri: 'admin.php?page=my-jetpack&step=onboarding',
			skipPricingPage: true,
			trackingCallback: expect.any( Function ),
			trackingContext: 'my-jetpack',
			trackingPlacement: 'onboarding',
		} );
	} );

	it( 'registers on its primary and hands off without advancing by itself', async () => {
		const { user } = setupWizard();

		await user.click( getStarted() );

		expect( mockConnection.handleRegisterSite ).toHaveBeenCalledTimes( 1 );
		// One name across both onboarding flows, told apart by the flow property.
		expect( mockRecordEvent ).toHaveBeenCalledWith(
			'jetpack_my_jetpack_onboarding_click',
			expect.objectContaining( { flow: 'wizard', step: 'start' } )
		);
		// The whole list, so the hand-off resolving cannot add an event back:
		// it is not the same thing as anyone having connected.
		expect( mockRecordEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
			'jetpack_my_jetpack_onboarding_wizard_step_view',
			'jetpack_my_jetpack_onboarding_click',
		] );
		// The browser is on its way to WordPress.com; the step does not move here.
		expect( heading() ).toHaveTextContent( 'Start with Jetpack for free' );
	} );

	it( 'disables the primary while connecting, so a second click cannot register twice', async () => {
		const { user, refresh } = setupWizard();

		// Never settles: the button has to hold the busy state on its own.
		mockConnection.handleRegisterSite.mockImplementation( () => new Promise( () => {} ) );

		await user.click( getStarted() );

		mockConnection.siteIsRegistering = true;
		refresh();

		expect( getStarted() ).toHaveAttribute( 'aria-disabled', 'true' );

		await user.click( getStarted() );

		expect( mockConnection.handleRegisterSite ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'stays busy while the browser is being sent to WordPress.com', () => {
		mockConnection.userIsConnecting = true;
		setupWizard();

		expect( getStarted() ).toHaveAttribute( 'aria-disabled', 'true' );
	} );

	it( 'takes Get started again once Back brings the page back mid-hand-off', async () => {
		const { user } = setupWizard();

		mockConnection.handleRegisterSite.mockImplementation( () => new Promise( () => {} ) );

		await user.click( getStarted() );
		act( () => mockOnRestore() );
		await user.click( getStarted() );

		expect( mockConnection.handleRegisterSite ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'holds on the start screen when it fails, and says what happened', async () => {
		const error = {
			message: 'Site is inaccessible (Status 403)',
			response: { code: 'site_inaccessible' },
			name: 'ApiError',
		};
		mockConnection.handleRegisterSite.mockRejectedValue( error );

		const { user, refresh } = setupWizard();

		await user.click( getStarted() );

		await waitFor( () =>
			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_my_jetpack_onboarding_connect_error',
				expect.objectContaining( { error_code: 'site_inaccessible' } )
			)
		);

		mockConnection.connectError = error;
		refresh();

		// It does not advance, and the button comes back so they can retry.
		expect( heading() ).toHaveTextContent( 'Start with Jetpack for free' );
		expect( getStarted() ).not.toHaveAttribute( 'aria-disabled', 'true' );

		expect( screen.getByText( 'We could not connect this site.' ) ).toBeInTheDocument();
		expect( screen.getByText( /couldn’t reach your site to verify it/ ) ).toBeInTheDocument();

		// The message interpolates the server's prose; only the code is reported.
		expect( mockRecordEvent ).not.toHaveBeenCalledWith(
			'jetpack_my_jetpack_onboarding_connect_error',
			expect.objectContaining( { error: expect.anything() } )
		);
	} );

	it( 'reports a hand-off failure and lets the user retry', async () => {
		// Fetching the authorization URL failed, so `connectError` stays empty.
		const error = { message: '', name: 'JsonParseError' };
		mockConnection.handleRegisterSite.mockRejectedValue( error );

		const { user, refresh } = setupWizard();

		await user.click( getStarted() );

		await waitFor( () =>
			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_my_jetpack_onboarding_connect_error',
				expect.objectContaining( { error_code: 'JsonParseError' } )
			)
		);

		mockConnection.connectError = error;
		refresh();

		expect( screen.getByText( /Your site sent an unexpected response/ ) ).toBeInTheDocument();
		expect( screen.getByText( 'We could not connect this site.' ) ).toBeInTheDocument();
		expect( getStarted() ).not.toHaveAttribute( 'aria-disabled', 'true' );

		await user.click( getStarted() );

		expect( mockConnection.handleRegisterSite ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'keeps the retry instruction when the server sends text for an unmapped code', async () => {
		const error = {
			name: 'ApiError',
			response: { code: 'upstream_failed', message: 'Upstream request failed.' },
		};
		mockConnection.handleRegisterSite.mockRejectedValue( error );

		const { user, refresh } = setupWizard();

		await user.click( getStarted() );
		mockConnection.connectError = error;
		refresh();

		expect( screen.getByText( 'Upstream request failed.' ) ).toBeInTheDocument();
		expect(
			screen.getByText( 'We could not connect this site. Please try again.' )
		).toBeInTheDocument();
	} );

	it( 'names what Jetpack does, one free feature group per row', () => {
		setupWizard();

		const benefits = startBenefits();

		expect( screen.getByRole( 'img', { name: 'Jetpack Logo' } ) ).toBeInTheDocument();
		expect(
			screen.getByText( 'One plugin, and your site can do the things it usually takes five to do.' )
		).toBeInTheDocument();

		expect( benefits ).toHaveLength( 4 );
		for ( const benefit of benefits ) {
			expect( screen.getByText( benefit.text ) ).toBeInTheDocument();
		}

		// Both are paid, and this screen cannot promise what sits behind a plan.
		expect( screen.queryByText( /VideoPress|Backup/ ) ).not.toBeInTheDocument();
	} );

	it( 'names the button the terms are about', () => {
		setupWizard();

		expect( screen.getByText( /By clicking/ ) ).toHaveTextContent(
			screen.getByRole( 'button', { name: 'Get started' } ).textContent as string
		);
	} );

	// My Jetpack needs at least the site connection, so skipping waits for the terms.
	it.each( [
		[ 'hides Skip setup before the terms are accepted', false ],
		[ 'offers Skip setup on a site-only connection', true ],
	] )( '%s', ( _name, isRegistered ) => {
		setupWizard( { isRegistered } );

		expect( screen.queryByRole( 'link', { name: 'Skip setup' } ) !== null ).toBe( isRegistered );
		expect( screen.queryByRole( 'button', { name: 'Continue' } ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Back' } ) ).not.toBeInTheDocument();
	} );
} );

describe( 'Wizard resume after connecting', () => {
	it( 'opens at the site-type step once the user is connected', () => {
		setupWizard( { isUserConnected: true } );

		expect( heading() ).toHaveTextContent( "What's this site for?" );
		// The rail is the only thing that counts the steps; the question column
		// carries the question and nothing else. It counts the rows it lists, so a
		// connected site is on step 2 of 4, under a ticked Connect.
		expect( screen.getAllByText( 'Step 2 of 4' ) ).toHaveLength( 1 );
		expect( screen.queryByRole( 'button', { name: 'Get started' } ) ).not.toBeInTheDocument();
	} );

	it( 'shows Connect as done, because connecting is what step one is', () => {
		setupWizard( { isUserConnected: true } );

		expect( railGlyph( 'Connect' ) ).toBe( 'done' );
		expect( railGlyph( 'Your site' ) ).toBe( 'current' );
		// The trap: a step the user has never seen must never take the tick.
		expect( railGlyph( 'What you need' ) ).toBe( 'upcoming' );
		expect( railGlyph( 'Finish' ) ).toBe( 'upcoming' );
	} );

	// A connection that changes after mount must still move the user off the connect
	// screen, whose only button would register the site again.
	it( 'moves off the connect screen when the connection answers late', () => {
		const { refresh } = setupWizard( { isUserConnected: false } );

		expect( heading() ).toHaveTextContent( 'Start with Jetpack for free' );

		mockConnection.isUserConnected = true;
		refresh();

		expect( heading() ).toHaveTextContent( "What's this site for?" );
	} );

	it( 'says the connection worked on the step it lands on', () => {
		mockJustConnected.mockReturnValue( true );

		setupWizard( { isUserConnected: true } );

		expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Your site is connected' );
	} );

	/*
	 * The flag behind it is cached for the page, and the column is keyed by step,
	 * so an unpinned notice is re-inserted on every step change — which a live
	 * region announces again, the last time on the finish screen.
	 */
	it( 'says it once, on that step and no other', async () => {
		mockJustConnected.mockReturnValue( true );
		const { user } = setupWizard( { isUserConnected: true } );

		expect( screen.getByRole( 'status' ) ).toBeInTheDocument();

		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		expect( screen.queryByRole( 'status' ) ).not.toBeInTheDocument();
	} );

	it( 'says nothing to someone who was already connected when they arrived', () => {
		setupWizard( { isUserConnected: true } );

		expect( screen.queryByRole( 'status' ) ).not.toBeInTheDocument();
	} );

	// The flag is consumed on the first read, or the arrival is announced again on
	// every step and every reload for the rest of the session.
	it( 'reads the arrival flag once and takes it away', () => {
		jest.isolateModules( () => {
			window.sessionStorage.setItem( 'jetpack-onboarding-connecting', '1' );

			// requireActual, because this file mocks the module for every other test;
			// isolateModules is synchronous, so import() cannot be awaited inside it.
			const { useJustConnected } = jest.requireActual( '../use-just-connected' );

			expect( useJustConnected() ).toBe( true );
			expect( window.sessionStorage.getItem( 'jetpack-onboarding-connecting' ) ).toBeNull();
			// Cached for the page load, so a remount does not lose the moment.
			expect( useJustConnected() ).toBe( true );
		} );
	} );

	// The floor is enforced in the click handler, so a row below it that does not
	// say so takes focus, announces as available, and then swallows the click.
	it( 'marks the rail rows it will not move to, below the floor as well as above', () => {
		setupWizard( { isUserConnected: true } );

		expect( railStep( 'Connect' ) ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( railStep( 'What you need' ) ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( railStep( 'Your site' ) ).not.toHaveAttribute( 'aria-disabled', 'true' );
	} );
} );

/*
 * The two compositions are injected as raw markup and marked aria-hidden, as
 * decoration should be, so there is no accessible query for either. Both are
 * counted off the DOM by the id their own stylesheets target.
 */
const onScreen = ( id: string ) =>
	// eslint-disable-next-line testing-library/no-node-access -- See above.
	document.querySelectorAll( `#${ id }` ).length;

const isDecorative = ( id: string ) =>
	// eslint-disable-next-line testing-library/no-node-access -- See above.
	Boolean( document.querySelector( `#${ id }` )?.closest( '[aria-hidden="true"]' ) );

describe( 'What the brand panel is showing', () => {
	/*
	 * The panel takes the subject of the step beside it: a site being run on the
	 * step that asks what the site is for, the plugins feeding the screen on the
	 * step that asks which to switch on.
	 */
	it( 'shows a site being run on the step that asks what the site is for', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		expect( onScreen( 'ev-scene' ) ).toBe( 1 );
		expect( isDecorative( 'ev-scene' ) ).toBe( true );

		await advance( user, 1 );
		expect( onScreen( 'ev-scene' ) ).toBe( 0 );
	} );

	it( 'takes the brand messages in turn under the mark, one at a time', async () => {
		const { user } = setupWizard();
		// Every message is in the DOM; the ones not showing are hidden from assistive tech.
		const showing = ( text: string ) =>
			screen.queryByText( text, { ignore: '[aria-hidden="true"] *, script, style' } );
		const dots = screen.getByRole( 'button', { name: /^Message \d of 3\. Show the next one\.$/ } );

		expect( dots ).toHaveAccessibleName( 'Message 1 of 3. Show the next one.' );
		expect( showing( 'Grow your audience.' ) ).toBeInTheDocument();
		expect( showing( 'Set up in minutes.' ) ).not.toBeInTheDocument();

		await user.click( dots );

		expect( dots ).toHaveAccessibleName( 'Message 2 of 3. Show the next one.' );
		expect( showing( 'Set up in minutes.' ) ).toBeInTheDocument();
		expect( showing( 'Grow your audience.' ) ).not.toBeInTheDocument();

		// From the last message, the next one is the first again.
		await user.click( dots );
		await user.click( dots );

		expect( showing( 'Grow your audience.' ) ).toBeInTheDocument();
	} );

	it( 'shows the plugins feeding the screen on the feature step, and only there', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		expect( onScreen( 'di-scene' ) ).toBe( 0 );

		await advance( user, 1 );
		expect( onScreen( 'di-scene' ) ).toBe( 1 );
		expect( isDecorative( 'di-scene' ) ).toBe( true );

		await advance( user, 1 );
		expect( onScreen( 'di-scene' ) ).toBe( 0 );
	} );

	/*
	 * Read off the source, not the DOM: Jest stubs the Sass module, so no rule of
	 * ours is ever applied. The loop is the design's call, so nothing here may cap `--flow-runs`.
	 */
	it( 'keeps the composition’s flow looping beside the form', () => {
		const sheet = readFileSync( `${ __dirname }/../styles.module.scss`, 'utf8' );
		const from = sheet.indexOf( '.data-in {' );

		expect( from ).toBeGreaterThan( -1 );

		// Count braces from the rule's OWN opening one to its match. Stopping at the
		// first `}` instead stops at the end of the nested `svg` block, so
		// `--flow-runs` set anywhere after it went unnoticed.
		const open = sheet.indexOf( '{', from );
		let depth = 0;
		let end = open;

		while ( end < sheet.length ) {
			if ( sheet[ end ] === '{' ) {
				depth++;
			} else if ( sheet[ end ] === '}' ) {
				depth--;

				if ( depth === 0 ) {
					break;
				}
			}

			end++;
		}

		const rule = sheet.slice( from, end + 1 );

		expect( rule ).toMatch( /svg\s*\{/ );
		expect( rule ).not.toMatch( /--flow-runs/ );
	} );
} );

describe( 'Wizard shell', () => {
	// The window-sized takeover styles hang off this class; the single screen must not get them.
	it( 'marks the page as the wizard only while it is open', () => {
		const { unmount } = setupWizard();

		expect( document.body ).toHaveClass( 'jetpack-onboarding-wizard' );

		unmount();

		expect( document.body ).not.toHaveClass( 'jetpack-onboarding-wizard' );
	} );

	it( 'sends the rail out to WordPress and the footer back to My Jetpack', () => {
		setupWizard( { isRegistered: true } );

		const railExit = screen.getByRole( 'link', { name: 'Go to the Dashboard' } );
		const skip = screen.getByRole( 'link', { name: 'Skip setup' } );

		expect( railExit ).toHaveAttribute( 'href', dashboardUrl );
		expect( skip ).toHaveAttribute( 'href', exitUrl );
	} );

	it( 'lists every step in the rail, marking the current one', () => {
		setupWizard( { isUserConnected: true } );

		const rail = screen.getByRole( 'navigation', { name: 'Setup steps' } );
		expect( within( rail ).getByRole( 'list' ) ).toBeInTheDocument();
		expect(
			within( rail )
				.getAllByRole( 'button' )
				.map( row => row.textContent )
		).toEqual( [ 'Connect', 'Your site', 'What you need', 'Finish' ] );

		// Core marks the current row aria-current="true", not "step".
		expect( railStep( 'Your site' ) ).toHaveAttribute( 'aria-current', 'true' );
		expect( railStep( 'Connect' ) ).not.toHaveAttribute( 'aria-current' );
	} );

	it( 'shows the current step half filled and every step ahead of it dashed', () => {
		setupWizard();

		expect( railGlyph( 'Connect' ) ).toBe( 'current' );
		expect( railGlyph( 'Your site' ) ).toBe( 'upcoming' );
		expect( railGlyph( 'What you need' ) ).toBe( 'upcoming' );
		expect( railGlyph( 'Finish' ) ).toBe( 'upcoming' );
	} );

	it( 'reads the glyphs off the current step, not off the furthest one reached', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await advance( user, 1 );
		expect( railGlyph( 'What you need' ) ).toBe( 'current' );

		await user.click( railStep( 'Your site' ) );

		// Ground already covered stays clickable, but it is ahead of the user
		// again, so it is dashed rather than ticked.
		expect( railStep( 'What you need' ) ).not.toHaveAttribute( 'aria-disabled', 'true' );
		expect( railGlyph( 'Your site' ) ).toBe( 'current' );
		expect( railGlyph( 'What you need' ) ).toBe( 'upcoming' );
	} );

	it( 'marks unreached steps aria-disabled, never disabled, and keeps them focusable', () => {
		setupWizard();

		const unreached = railStep( 'Your site' );
		expect( unreached ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( unreached ).toBeEnabled();

		unreached.focus();
		expect( unreached ).toHaveFocus();
	} );

	it( 'ignores a click on a step beyond the furthest reached', async () => {
		const { user } = setupWizard();

		await user.click( railStep( 'What you need' ) );

		expect( heading() ).toHaveTextContent( 'Start with Jetpack for free' );
	} );

	it( 'goes back to a step already reached when its rail row is clicked', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await advance( user, 1 );
		expect( heading() ).toHaveTextContent( 'What we recommend' );

		await user.click( railStep( 'Your site' ) );
		expect( heading() ).toHaveTextContent( "What's this site for?" );

		// Ground already covered stays reachable after stepping back.
		expect( railStep( 'What you need' ) ).not.toHaveAttribute( 'aria-disabled', 'true' );
	} );

	/*
	 * The finish step takes the whole sheet: the rail counts steps that are all
	 * behind you and the panel sells a flow you have just finished.
	 */
	it( 'drops the rail and the panel on the finish step', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		expect( screen.getByRole( 'navigation' ) ).toBeInTheDocument();

		await advance( user, 2 );

		expect( screen.queryByRole( 'navigation' ) ).not.toBeInTheDocument();
	} );

	it( 'opens the next step at the top after the last one was scrolled', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await advance( user, 1 );
		const panel = screen.getByRole( 'region', { name: 'What we recommend' } );
		panel.scrollTop = 120;
		await advance( user, 1 );

		expect( panel ).toHaveAccessibleName( "You're all set" );
		expect( panel.scrollTop ).toBe( 0 );
	} );

	/*
	 * Connecting is done and cannot be undone here. The connect screen's only
	 * button registers the site, so reaching it again would offer to do that twice.
	 */
	it( 'will not let a connected user back onto the connect screen', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		expect( screen.queryByRole( 'button', { name: 'Back' } ) ).not.toBeInTheDocument();

		await user.click( railStep( 'Connect' ) );
		expect( heading() ).toHaveTextContent( "What's this site for?" );

		await advance( user, 1 );
		await user.click( screen.getByRole( 'button', { name: 'Back' } ) );
		expect( heading() ).toHaveTextContent( "What's this site for?" );
		expect( screen.queryByRole( 'button', { name: 'Get started' } ) ).not.toBeInTheDocument();
	} );

	it( 'gates Continue on the question steps', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		const cont = screen.getByRole( 'button', { name: 'Continue' } );
		expect( cont ).toHaveAttribute( 'aria-disabled', 'true' );

		await user.click( screen.getAllByRole( 'radio' )[ 0 ] );
		expect( cont ).not.toHaveAttribute( 'aria-disabled', 'true' );
	} );

	it( 'marks the chosen option as checked', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		const [ first, second ] = screen.getAllByRole( 'radio' );
		expect( first ).not.toBeChecked();

		await user.click( second );
		expect( second ).toBeChecked();
		expect( first ).not.toBeChecked();
	} );

	it( 'offers Back only once a step has been left', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await advance( user, 1 );
		await user.click( screen.getByRole( 'button', { name: 'Back' } ) );

		expect( heading() ).toHaveTextContent( "What's this site for?" );
	} );

	it( 'hands the last step its own two ways out instead of the footer’s', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await advance( user, 2 );

		expect( screen.queryByRole( 'button', { name: 'Continue' } ) ).not.toBeInTheDocument();

		expect( screen.getByRole( 'link', { name: 'Go to Jetpack features' } ) ).toHaveAttribute(
			'href',
			featuresUrl
		);
		expect( screen.getByRole( 'link', { name: 'Go to the Dashboard' } ) ).toHaveAttribute(
			'href',
			dashboardUrl
		);

		// Features is the primary, so it leads. The class that styles it as one is
		// stubbed out under Jest, which leaves the order as what can be asserted.
		expect( screen.getAllByRole( 'link' ).map( link => link.textContent ) ).toEqual( [
			'Go to Jetpack features',
			'Go to the Dashboard',
		] );
	} );
} );

describe( 'The site-type question', () => {
	const siteTypeStep = () => setupWizard( { isUserConnected: true } );

	const detailField = () =>
		screen.queryByRole( 'textbox', { name: 'Tell us what this site is for' } );

	it( 'offers the five answers, in the prototype’s order', () => {
		siteTypeStep();

		/*
		 * Named by the label alone. The line under it lives inside the control, so
		 * left to itself it joins the name and every answer announces as both run
		 * together.
		 */
		const radios = screen.getAllByRole( 'radio' );

		[
			'A blog or publication',
			'An online store',
			'A portfolio or personal site',
			'A business or brochure site',
			'Something else…',
		].forEach( ( name, index ) => expect( radios[ index ] ).toHaveAccessibleName( name ) );

		// And the line written for each of them is on screen, and is its description.
		expect( radios[ 1 ] ).toHaveAccessibleDescription( 'Selling products or taking orders.' );
	} );

	it( 'keeps the field shut until the answer that needs it is chosen', async () => {
		const { user } = siteTypeStep();

		expect( detailField() ).not.toBeInTheDocument();

		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		expect( detailField() ).not.toBeInTheDocument();
	} );

	it( 'opens the field on Something else, with focus already in it', async () => {
		const { user } = siteTypeStep();

		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );

		expect( detailField() ).toBeInTheDocument();
		expect( detailField() ).toHaveFocus();
	} );

	it( 'shuts the field again when another answer is chosen', async () => {
		const { user } = siteTypeStep();

		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );
		await user.type( detailField() as HTMLElement, 'A recipe site' );
		expect( detailField() ).toHaveValue( 'A recipe site' );

		await user.click( screen.getByRole( 'radio', { name: 'An online store' } ) );
		expect( detailField() ).not.toBeInTheDocument();
	} );

	// The one answer that is not from a fixed set, so it is the one that must not
	// be reported. Nothing is sent yet; this guards the shape when it is.
	it( 'holds what was typed without recording it', async () => {
		const { user } = siteTypeStep();

		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );
		await user.type( detailField() as HTMLElement, 'A recipe site' );

		expect(
			mockRecordEvent.mock.calls.some( call => JSON.stringify( call ).includes( 'recipe' ) )
		).toBe( false );
	} );
} );

describe( 'Leaving setup', () => {
	// A slow settle must not be sent twice, and no step may move after the exit was recorded.
	it( 'holds every control once an exit is under way', async () => {
		mockApiFetch.mockReturnValueOnce( new Promise( () => {} ) );
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'link', { name: 'Skip setup' } ) );
		await user.click( screen.getByRole( 'link', { name: 'Skip setup' } ) );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
		expect( screen.getByRole( 'link', { name: 'Skip setup' } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
		expect( screen.getByRole( 'button', { name: 'Continue' } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
	} );

	// bfcache brings the page back exactly as it was left: mid-exit, every control waiting.
	it( 'takes the controls back when Back restores the page', async () => {
		mockApiFetch.mockReturnValueOnce( new Promise( () => {} ) );
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'link', { name: 'Skip setup' } ) );
		act( () => {
			window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) );
		} );

		expect( screen.getByRole( 'link', { name: 'Skip setup' } ) ).not.toHaveAttribute(
			'aria-disabled',
			'true'
		);
		await user.click( screen.getByRole( 'radio', { name: 'An online store' } ) );
		expect( screen.getByRole( 'button', { name: 'Continue' } ) ).not.toHaveAttribute(
			'aria-disabled',
			'true'
		);
		// And the run is kept again, so a reload from here still has it.
		expect( savedRun() ).not.toBeNull();
	} );

	// Leaving mid-apply would abandon the module requests still queued.
	it.each( [ 'Skip setup', 'Go to the Dashboard' ] )(
		'ignores %s while modules are being switched',
		async name => {
			mockSetup.isApplying = true;
			const { user } = setupWizard( { isUserConnected: true } );

			await user.click( screen.getByRole( 'link', { name } ) );

			expect( screen.getByRole( 'link', { name } ) ).toHaveAttribute( 'aria-disabled', 'true' );
			expect( mockApiFetch ).not.toHaveBeenCalled();
			expect( mockAssignLocation ).not.toHaveBeenCalled();
		}
	);

	it( 'records a skip, then leaves', async () => {
		const { user } = setupWizard( { isRegistered: true } );

		await user.click( screen.getByRole( 'link', { name: 'Skip setup' } ) );

		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/my-jetpack/v1/site/onboarding/settled',
			method: 'POST',
			data: { outcome: 'skipped' },
		} );
	} );

	it( 'records a finish rather than a skip', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		// Walk to the last step, which carries the only exits that record a finish.
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		// The rail's exit has the same name and records a skip, so wait for the finish step first.
		await expect(
			screen.findByRole( 'link', { name: 'Go to Jetpack features' } )
		).resolves.toBeVisible();
		await user.click( screen.getByRole( 'link', { name: 'Go to the Dashboard' } ) );

		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/my-jetpack/v1/site/onboarding/settled',
			method: 'POST',
			data: { outcome: 'completed' },
		} );

		// And it goes where the link says.
		await waitFor( () => expect( mockAssignLocation ).toHaveBeenCalledWith( dashboardUrl ) );
	} );

	// wp-admin is the one door the takeover does not watch.
	it( 'sends a disconnected user out by a door that does not redirect back', async () => {
		mockApiFetch.mockRejectedValueOnce( new Error( 'nope' ) );
		const { user } = setupWizard( { isRegistered: true } );

		await user.click( screen.getByRole( 'link', { name: 'Skip setup' } ) );

		await waitFor( () => expect( assignedHref() ).toBe( dashboardUrl ) );
	} );

	// Only the disconnected get diverted: everyone else asked for a particular door.
	it( 'still follows the link a connected user clicked when the record fails', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		// Rejected only now, so nothing on the way here is answered with it.
		mockApiFetch.mockRejectedValueOnce( new Error( 'nope' ) );
		await user.click( await screen.findByRole( 'link', { name: 'Go to Jetpack features' } ) );

		await waitFor( () => expect( assignedHref() ).toBe( featuresUrl ) );
	} );

	it( 'is not an exit when a middle click opens the link somewhere else', async () => {
		const { user } = setupWizard( { isRegistered: true } );
		const held = savedRun();
		expect( held ).not.toBeNull();

		await user.pointer( {
			keys: '[MouseMiddle]',
			target: screen.getByRole( 'link', { name: 'Skip setup' } ),
		} );

		expect( mockApiFetch ).not.toHaveBeenCalled();
		expect( mockAssignLocation ).not.toHaveBeenCalled();
		expect( savedRun() ).toBe( held );
	} );

	it( 'is not an exit when all that opened is the context menu', async () => {
		const { user } = setupWizard( { isRegistered: true } );

		await user.pointer( {
			keys: '[MouseRight]',
			target: screen.getByRole( 'link', { name: 'Skip setup' } ),
		} );

		expect( mockApiFetch ).not.toHaveBeenCalled();
		expect( mockAssignLocation ).not.toHaveBeenCalled();
	} );

	it( 'leaves a modified click to the browser and changes nothing', async () => {
		const user = userEvent.setup();
		// A hash is the only href jsdom will follow, so arriving at it is the only way
		// to see that the default action was left alone.
		mockConnection.isRegistered = true;
		render(
			<Wizard exitUrl="#skipped" featuresUrl={ featuresUrl } dashboardUrl={ dashboardUrl } />
		);

		const held = savedRun();
		expect( held ).not.toBeNull();

		await user.keyboard( '{Meta>}' );
		await user.click( screen.getByRole( 'link', { name: 'Skip setup' } ) );
		await user.keyboard( '{/Meta}' );

		expect( window.location.hash ).toBe( '#skipped' );
		expect( mockApiFetch ).not.toHaveBeenCalled();
		expect( mockAssignLocation ).not.toHaveBeenCalled();
		expect( savedRun() ).toBe( held );
	} );

	// It sits beside Skip setup and leads out of Jetpack, so the two have to record
	// the same thing, and nothing before the site is connected.
	it.each( [
		[ 'records the exit by the rail, as the footer does', true ],
		[ 'records nothing for the rail exit before the terms are accepted', false ],
	] )( '%s', async ( _name, isRegistered ) => {
		const { user } = setupWizard( { isRegistered } );

		await user.click( screen.getByRole( 'link', { name: 'Go to the Dashboard' } ) );

		const skips = mockApiFetch.mock.calls.filter( call =>
			JSON.stringify( call ).includes( '"outcome":"skipped"' )
		);
		expect( skips ).toHaveLength( isRegistered ? 1 : 0 );
		await waitFor( () => expect( assignedHref() ).toBe( dashboardUrl ) );
		expect( savedRun() ).toBeNull();
	} );

	it( 'is not an exit when the finish step’s own links are middle-clicked', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );

		for ( const name of [ 'Go to Jetpack features', 'Go to the Dashboard' ] ) {
			await user.pointer( { keys: '[MouseMiddle]', target: screen.getByRole( 'link', { name } ) } );
		}

		expect( settleCalls() ).toHaveLength( 0 );
		expect( mockAssignLocation ).not.toHaveBeenCalled();
	} );
} );

describe( 'Clicking Continue twice', () => {
	/*
	 * Continue is in the same place on every step, so the second press of a double
	 * click landed on the NEXT step's Continue: double-clicking the site question
	 * applied all six modules without ever showing them.
	 */
	it( 'does not carry the second press through to the next step', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.dblClick( screen.getByRole( 'button', { name: 'Continue' } ) );

		expect( heading() ).toHaveTextContent( 'What we recommend' );
		expect( mockApply ).not.toHaveBeenCalled();
	} );

	// A second, deliberate click is not a double click, and must still work.
	it( 'still advances on two separate clicks', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await waitFor( () => expect( heading() ).toHaveTextContent( "You're all set" ) );
	} );
} );

describe( 'Coming back to a run in progress', () => {
	/*
	 * A reload used to drop every answer and put the user back at the first step,
	 * which on a flow this short is doing the whole thing again.
	 */
	it( 'picks the run back up where it was left', async () => {
		const { user, unmount } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'An online store' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		unmount();
		setupWizard( { isUserConnected: true } );

		expect( heading() ).toHaveTextContent( 'What we recommend' );
		expect( screen.getByText( /A store loses sales/ ) ).toBeInTheDocument();
	} );

	// Subdirectory sites share one origin, and so one session storage.
	it( 'keeps each site’s run to that site', async () => {
		const scoped = ( runScope: string ) =>
			( window.myJetpackInitialState.onboardingWizard = {
				exitUrl,
				featuresUrl,
				dashboardUrl,
				runScope,
			} );

		try {
			scoped( 'site-a' );
			const { user, unmount } = setupWizard( { isUserConnected: true } );
			await user.click( screen.getByRole( 'radio', { name: 'An online store' } ) );
			await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
			unmount();

			scoped( 'site-b' );
			setupWizard( { isUserConnected: true } ).unmount();
			expect( window.sessionStorage.getItem( 'jetpack-onboarding-run:site-a' ) ).toContain(
				'"step":2'
			);
			expect( window.sessionStorage.getItem( 'jetpack-onboarding-run:site-b' ) ).toContain(
				'"step":1'
			);

			scoped( 'site-a' );
			setupWizard( { isUserConnected: true } );
			expect( heading() ).toHaveTextContent( 'What we recommend' );
		} finally {
			delete window.myJetpackInitialState.onboardingWizard;
		}
	} );

	// Each answer reaches a request or a Tracks event, so nothing comes back that
	// the wizard could not have written.
	it( 'drops restored answers it could not have given', () => {
		window.sessionStorage.setItem(
			'jetpack-onboarding-run',
			JSON.stringify( {
				step: 2,
				furthestStep: 2,
				choices: { 1: 'blog', 9: 'store', 2: { nested: true } },
				freeText: '',
				wanted: { monitor: true, stats: 'off', 'contact-form': 1 },
			} )
		);

		setupWizard( { isUserConnected: true } );

		expect( screen.getByText( /Stats show which posts find readers/ ) ).toBeInTheDocument();
		expect( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) ).toBeChecked();
		// Neither of these was a switch the user moved, so both keep what the site has.
		expect( screen.getByRole( 'switch', { name: 'Jetpack Stats' } ) ).toBeChecked();
		expect( screen.getByRole( 'switch', { name: 'Contact Form' } ) ).not.toBeChecked();
	} );

	it( 'keeps the switches the user moved', async () => {
		const { user, unmount } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'switch', { name: 'Jetpack Stats' } ) );

		unmount();
		setupWizard( { isUserConnected: true } );

		expect( screen.getByRole( 'switch', { name: 'Jetpack Stats' } ) ).not.toBeChecked();
	} );

	// Leaving ends the run, so the next visit must not be handed a finished one.
	it( 'forgets the run once setup is left', async () => {
		const { user, unmount } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'An online store' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'link', { name: 'Skip setup' } ) );

		await waitFor( () => expect( assignedHref() ).toBe( exitUrl ) );

		unmount();
		setupWizard( { isUserConnected: true } );

		expect( heading() ).toHaveTextContent( "What's this site for?" );
	} );

	// A saved run can outlive the connection, and every later step needs one.
	it.each( [
		[ 'goes back to the connect step once the user is known not to be connected', true, true ],
		[ 'waits for the connection to be known before moving it', false, false ],
	] )( '%s', ( _name, known, backToConnect ) => {
		window.sessionStorage.setItem(
			'jetpack-onboarding-run',
			JSON.stringify( {
				step: 2,
				furthestStep: 2,
				choices: { 1: 'blog' },
				freeText: '',
				wanted: {},
			} )
		);
		mockConnection.known = known;

		setupWizard( { isRegistered: true } );

		expect( screen.queryByRole( 'button', { name: 'Get started' } ) !== null ).toBe(
			backToConnect
		);
	} );

	// The finish step reports an apply, and after a reload there is none to report.
	it( 'keeps the Finish row closed after a reload', () => {
		window.sessionStorage.setItem(
			'jetpack-onboarding-run',
			JSON.stringify( {
				step: 2,
				furthestStep: 3,
				choices: { 1: 'blog' },
				freeText: '',
				wanted: {},
			} )
		);

		setupWizard( { isUserConnected: true } );

		expect( railStep( 'Finish' ) ).toHaveAttribute( 'aria-disabled', 'true' );
	} );

	it( 'reopens the finish step with the summary it had before a reload', () => {
		window.sessionStorage.setItem(
			'jetpack-onboarding-run',
			JSON.stringify( {
				step: 3,
				furthestStep: 3,
				choices: { 1: 'blog' },
				freeText: '',
				wanted: { monitor: true },
				results: [
					{ slug: 'monitor', name: 'Downtime Monitor', wanted: true, ok: true, changed: true },
				],
			} )
		);

		setupWizard( { isUserConnected: true } );

		expect( heading() ).toHaveTextContent( "You're all set" );
		expect( mockApply ).not.toHaveBeenCalled();
	} );

	// A step index that is not a step would land the wizard on a screen that is
	// not there, so anything unrecognizable is thrown away rather than trusted.
	it( 'ignores a saved run it cannot read', () => {
		window.sessionStorage.setItem( 'jetpack-onboarding-run', '{"step":"nonsense"}' );

		setupWizard( { isUserConnected: true } );

		expect( heading() ).toHaveTextContent( "What's this site for?" );
	} );
} );

describe( 'What the finish screen claims', () => {
	it( 'counts only what this run actually changed', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		// The two already on are left alone; the two that were off are switched on.
		await user.click( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) );
		await user.click( screen.getByRole( 'switch', { name: 'Contact Form' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		const note = await screen.findByText( 'Setup switched on 2 features.' );

		// Below the rows it would read as their total. `getAllByText` is in document order.
		expect( screen.getAllByText( /^Setup switched|^On$/ )[ 0 ] ).toBe( note );
	} );

	it( 'counts one in the singular', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await user.click( screen.getByRole( 'switch', { name: 'Contact Form' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await expect(
			screen.findByText( 'Setup switched on 1 feature.' )
		).resolves.toBeInTheDocument();
	} );

	it( 'says nothing was needed when nothing was', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		// Every switch left where the site already has it.
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await expect(
			screen.findByText( 'Nothing needed changing on this site.' )
		).resolves.toBeInTheDocument();
	} );

	// Two one way and one the other, so each number has to decline its own noun.
	it( 'names both directions when the run went both ways', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await user.click( screen.getByRole( 'switch', { name: 'Jetpack Stats' } ) );
		await user.click( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) );
		await user.click( screen.getByRole( 'switch', { name: 'Contact Form' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await expect(
			screen.findByText( 'Setup switched on 2 features and switched off 1 feature.' )
		).resolves.toBeInTheDocument();
	} );

	// Switching something off is not switching something on.
	it( 'does not call a deactivation an activation', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		for ( const name of [ 'Jetpack Stats', 'Subscriptions' ] ) {
			await user.click( screen.getByRole( 'switch', { name } ) );
		}
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await expect(
			screen.findByText( 'Setup switched off 2 features.' )
		).resolves.toBeInTheDocument();
		expect( screen.queryByText( /switched on/ ) ).not.toBeInTheDocument();
	} );
} );

describe( 'What the wizard reports', () => {
	/*
	 * The one thing that must never leave the browser. Asserted over every call
	 * rather than over the one event that handles it, because the guarantee is
	 * about the whole flow and a future event could carry it by accident.
	 */
	it( 'never sends what the user typed about their own site', async () => {
		const secret = 'Smith family wiki at smith-family.example';
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );
		await user.type( screen.getByRole( 'textbox' ), secret );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		const sent = JSON.stringify( mockRecordEvent.mock.calls );

		expect( sent ).not.toContain( 'Smith' );
		expect( sent ).not.toContain( 'example' );
		expect( sent ).toContain( 'length_bucket' );
	} );

	it( 'reports the site type as a slug, and the run as one id', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'radio', { name: 'An online store' } ) );

		expect( mockRecordEvent ).toHaveBeenCalledWith(
			'jetpack_my_jetpack_onboarding_wizard_site_type_select',
			expect.objectContaining( { site_type: 'store', step: 'site-type' } )
		);

		// One id for the whole run, or the two halves of a connection cannot be joined.
		const ids = new Set( mockRecordEvent.mock.calls.map( ( [ , props ] ) => props?.flow_id ) );

		expect( ids.size ).toBe( 1 );
	} );

	// The run is restored on reload, and a second report would double-count the field.
	it( 'reports the typed answer once, even across a reload', async () => {
		const { user, unmount } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );
		await user.type( screen.getByRole( 'textbox' ), 'A wiki' );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		unmount();
		setupWizard( { isUserConnected: true } );

		const detail = mockRecordEvent.mock.calls.filter(
			( [ name ] ) => name === 'jetpack_my_jetpack_onboarding_wizard_site_type_detail'
		);
		expect( detail ).toHaveLength( 1 );
	} );

	// From here the switches decide, so a later skip must not switch the held-back defaults on.
	it( 'forgets the held-back defaults once the switches apply, without settling', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );

		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/my-jetpack/v1/site/onboarding/held-modules',
			method: 'DELETE',
		} );
		expect( settleCalls() ).toHaveLength( 0 );
	} );

	// A later skip must not switch on what the user declined, so the finish waits for the record to go.
	it( 'waits for the held-back defaults to be forgotten before the finish step', async () => {
		let answer: () => void = () => {};
		mockApiFetch.mockImplementation(
			() => new Promise( resolve => ( answer = () => resolve( {} ) ) )
		);
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 1 );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await waitFor( () => expect( mockApiFetch ).toHaveBeenCalled() );
		expect( heading() ).not.toHaveTextContent( "You're all set" );

		answer();
		await waitFor( () => expect( heading() ).toHaveTextContent( "You're all set" ) );
	} );

	it( 'does not hold the finish step on a request that never answers', async () => {
		mockApiFetch.mockImplementation( () => new Promise( () => {} ) );
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 1 );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await waitFor( () => expect( heading() ).toHaveTextContent( "You're all set" ), {
			timeout: 5_000,
		} );
	} );

	// Two of the four mock modules ship on; leaving them on is not switching them on.
	it( 'counts only what the run switched on', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await waitFor( () =>
			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_my_jetpack_onboarding_wizard_apply_result',
				expect.objectContaining( { offered: 4, switched_on: 1, switched_off: 0, failed: 0 } )
			)
		);
	} );

	// Turning a module off is a change too, and was only visible per switch.
	it( 'counts what the run switched off', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'switch', { name: 'Jetpack Stats' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await waitFor( () =>
			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_my_jetpack_onboarding_wizard_apply_result',
				expect.objectContaining( { switched_on: 0, switched_off: 1, failed: 0 } )
			)
		);
	} );

	// Tracks drops an event whose property keys miss its rule, and says nothing.
	it( 'sends only property keys Tracks will take', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );
		await user.type( screen.getByRole( 'textbox' ), 'A wiki' );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( await screen.findByRole( 'link', { name: 'Go to Jetpack features' } ) );

		const keys = mockRecordEvent.mock.calls.flatMap( ( [ , props ] ) => Object.keys( props ) );

		expect( keys ).toEqual(
			expect.arrayContaining( [ 'length_bucket', 'module', 'switched_on' ] )
		);
		keys.forEach( key => expect( key ).toMatch( /^[a-z_][a-z0-9_]*$/ ) );
	} );

	// A double click, or both finish links, must not report and settle twice.
	it( 'records one exit per run, and ends its id', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );

		await user.click( screen.getByRole( 'link', { name: 'Go to Jetpack features' } ) );
		await user.click( screen.getByRole( 'link', { name: 'Go to the Dashboard' } ) );

		const exits = mockRecordEvent.mock.calls.filter( ( [ name ] ) =>
			/_wizard_(complete|skip)$/.test( name )
		);
		expect( exits ).toHaveLength( 1 );
		expect( settleCalls() ).toHaveLength( 1 );
		expect( window.sessionStorage.getItem( 'jetpack-onboarding-flow-id' ) ).toBeNull();
	} );

	// randomUUID() exists only in secure contexts, and wp-admin can be plain HTTP.
	it( 'still gives the run an id where randomUUID is missing', () => {
		const randomUUID = window.crypto.randomUUID;
		Object.defineProperty( window.crypto, 'randomUUID', { value: undefined, configurable: true } );

		try {
			setupWizard( { isUserConnected: true } );
		} finally {
			Object.defineProperty( window.crypto, 'randomUUID', {
				value: randomUUID,
				configurable: true,
			} );
		}

		expect( mockRecordEvent ).toHaveBeenCalledWith(
			expect.any( String ),
			expect.objectContaining( { flow_id: expect.stringMatching( /^[0-9a-f]{32}$/ ) } )
		);
	} );

	// The field is left open by one option only, and the text survives switching
	// away from it, so a run that typed and changed its mind used no field.
	it( 'says nothing about the field when the answer was not the one that opens it', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );
		await user.type( screen.getByRole( 'textbox' ), 'A wiki' );
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		expect( mockRecordEvent ).not.toHaveBeenCalledWith(
			'jetpack_my_jetpack_onboarding_wizard_site_type_detail',
			expect.anything()
		);
	} );
} );

describe( 'The feature step', () => {
	const featureStep = async ( user: UserEvent ) => {
		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
	};

	/*
	 * The answer to the site-type question has to show somewhere, or it is a click
	 * that buys nothing. It buys the order, and this line saying so. The order
	 * itself is the hook's, and is tested where it lives.
	 */
	it( 'names what the user said the site was for', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );

		expect( screen.getByText( /Stats show which posts find readers/ ) ).toBeInTheDocument();
	} );

	it( 'says something different for a store', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'An online store' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		expect( screen.getByText( /A store loses sales/ ) ).toBeInTheDocument();
	} );

	// Free text is not a site type, so there is nothing to order by and nothing to
	// claim about the order.
	it( 'claims nothing when the answer was typed', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );
		await user.type( screen.getByRole( 'textbox' ), 'A wiki' );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		expect(
			screen.getByText( 'Switch on what you want. Anything already running stays on.' )
		).toBeInTheDocument();
	} );

	// Downtime Monitor sends email, so it is not switched on for anyone who did not ask.
	it( 'starts each switch at what the site already runs', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );

		expect( screen.getByRole( 'switch', { name: 'Jetpack Stats' } ) ).toBeChecked();
		expect( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) ).not.toBeChecked();
	} );

	// A request to move a host-forced module fails, as it does in Jetpack settings.
	it( 'locks a module the host forces', async () => {
		mockSetup.modules = mockModules.map( module =>
			module.slug === 'monitor' ? { ...module, locked: true } : module
		);
		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );

		expect( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
		// A dimmed switch alone says nothing about why, to the eye or to a screen reader.
		expect(
			screen.getByRole( 'switch', { name: 'Downtime Monitor' } )
		).toHaveAccessibleDescription( 'Alerts if it goes down. Set by a site administrator' );
	} );

	it( 'holds every switch while the modules are being switched', async () => {
		const { user, refresh } = setupWizard( { isUserConnected: true } );
		await featureStep( user );
		mockRecordEvent.mockClear();
		mockSetup.isApplying = true;
		refresh();

		for ( const module of mockModules ) {
			expect( screen.getByRole( 'switch', { name: module.name } ) ).toHaveAttribute(
				'aria-disabled',
				'true'
			);
		}

		await user.click( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) );

		expect( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) ).not.toBeChecked();
		expect( mockRecordEvent ).not.toHaveBeenCalledWith(
			'jetpack_my_jetpack_onboarding_wizard_module_toggle',
			expect.anything()
		);
	} );

	// Continue before the list arrives would apply nothing and report nothing changed.
	it( 'waits for the modules before Continue', async () => {
		mockSetup.isLoading = true;
		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );

		expect( screen.getByRole( 'button', { name: 'Continue' } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
	} );

	/*
	 * Two things carrying the module's name is two announcements a row: the
	 * visible words, and a switch repeating them as its own aria-label.
	 */
	it( 'gives each module exactly one control, named by the row’s own words', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );

		const toggle = screen.getByRole( 'switch', { name: 'Jetpack Stats' } );

		expect( screen.getAllByRole( 'switch', { name: 'Jetpack Stats' } ) ).toHaveLength( 1 );
		expect( screen.getAllByText( 'Jetpack Stats' ) ).toHaveLength( 1 );
		expect( toggle ).not.toHaveAttribute( 'aria-label' );
		// The line under the name stays a description rather than joining the name.
		expect( toggle ).toHaveAccessibleDescription( 'Traffic insights.' );

		// The whole row is the target, not the 32x16 input.
		await user.click( screen.getByText( 'Jetpack Stats' ) );
		expect( toggle ).not.toBeChecked();
	} );

	it( 'asks for what the switches say, not for what the site already does', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );

		await user.click( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		expect( mockApply ).toHaveBeenCalledWith( mockModules, { monitor: true } );
	} );

	// The worst thing this flow could do is tick a module that never came on.
	it( 'says which modules could not be changed', async () => {
		mockApply.mockResolvedValueOnce( [
			{ slug: 'stats', name: 'Jetpack Stats', wanted: true, ok: true, changed: true },
			{ slug: 'monitor', name: 'Downtime Monitor', wanted: true, ok: false, changed: true },
		] );

		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await waitFor( () =>
			expect( heading() ).toHaveTextContent( 'Some features need another look' )
		);
		expect( screen.getByText( 'Not changed' ) ).toBeInTheDocument();
		expect( screen.getByText( /Your other changes went through/ ) ).toBeInTheDocument();
	} );

	// "Your other changes went through" is only true when some of them did.
	it( 'does not call the rest ready when none of the changes went through', async () => {
		mockApply.mockResolvedValueOnce( [
			{ slug: 'stats', name: 'Jetpack Stats', wanted: true, ok: true, changed: false },
			{ slug: 'monitor', name: 'Downtime Monitor', wanted: true, ok: false, changed: true },
		] );

		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await expect(
			screen.findByText(
				"Your changes didn't go through. You can try them again in Jetpack settings."
			)
		).resolves.toBeInTheDocument();
		expect( screen.queryByText( /Your other changes went through/ ) ).not.toBeInTheDocument();
		expect( screen.queryByText( 'Nothing needed changing on this site.' ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'switching modules off is a change', true, "You're all set" ],
		[ 'nothing moved and nothing on', false, 'Nothing changed on your site' ],
	] )( 'heads the finish screen by what happened: %s', async ( _name, changed, title ) => {
		mockApply.mockResolvedValueOnce( [
			{ slug: 'stats', name: 'Jetpack Stats', wanted: false, ok: true, changed },
			{ slug: 'monitor', name: 'Downtime Monitor', wanted: false, ok: true, changed: false },
		] );

		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await waitFor( () => expect( heading() ).toHaveTextContent( title ) );
	} );

	it( 'says so plainly when every one of them is on', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await waitFor( () => expect( heading() ).toHaveTextContent( "You're all set" ) );
	} );

	// Safari drops the list role off a `list-style: none` list, so the summary
	// has to say it or its rows read as loose text with no count.
	it( 'lists only what the run switched on, as a list', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );
		await user.click( screen.getByRole( 'switch', { name: 'Downtime Monitor' } ) );
		await user.click( screen.getByRole( 'switch', { name: 'Jetpack Stats' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		const list = await screen.findByRole( 'list' );

		expect( list ).toHaveAttribute( 'role', 'list' );
		expect(
			within( list )
				.getAllByRole( 'listitem' )
				.map( item => item.textContent )
		).toEqual( [ 'Downtime MonitorOn' ] );
	} );

	it( 'leaves the list out when the run switched nothing on', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await featureStep( user );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await expect(
			screen.findByText( 'Nothing needed changing on this site.' )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'list' ) ).not.toBeInTheDocument();
	} );
} );

describe( 'The paid plan on the finish screen', () => {
	const admin = 'http://example.com/wp-admin/';
	const { JetpackScriptData: scriptData, myJetpackInitialState: initialState } = window;

	const onSale = ( title: string ): MockProduct => ( {
		title,
		hasPaidPlanForProduct: false,
		hostPurchaseUrl: null,
		pricingForUi: { available: true, catalogAvailable: true, fullPrice: 120 },
	} );
	// The catalog since Pro launched: Security is retired and Pro replaces it.
	const catalog = (): Record< string, MockProduct > => ( {
		pro: onSale( 'Jetpack Pro' ),
		complete: onSale( 'Jetpack Complete' ),
		security: { ...onSale( 'Jetpack Security' ), pricingForUi: { available: false } },
		backup: { hostPurchaseUrl: null },
		protect: { hostPurchaseUrl: null },
	} );

	const card = () =>
		screen.queryByRole( 'heading', { name: 'Want backups and malware scanning?' } );
	const upsellEvents = () =>
		mockRecordEvent.mock.calls.filter( ( [ name ] ) => name.includes( '_upsell_' ) );

	beforeEach( () => {
		mockProducts.data = catalog();
		window.JetpackScriptData = { site: { admin_url: admin } } as typeof scriptData;
		window.myJetpackInitialState = {
			planUrls: { purchase: '', manage: '' },
		} as typeof initialState;
	} );

	afterEach( () => {
		window.JetpackScriptData = scriptData;
		window.myJetpackInitialState = initialState;
	} );

	it( 'offers the bundle on sale by its own name, and reports it once', async () => {
		const { user, refresh } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );
		refresh();

		expect( card() ).toBeInTheDocument();
		expect( screen.getByText( 'Both come with Jetpack Pro.' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'See Jetpack Pro' } ) ).toHaveAttribute(
			'href',
			`${ admin }admin.php?page=my-jetpack&p=%2Fadd-pro`
		);
		expect( upsellEvents() ).toEqual( [
			[
				'jetpack_my_jetpack_onboarding_wizard_upsell_view',
				{ flow_id: expect.any( String ), step: 'done', product: 'pro' },
			],
		] );
	} );

	it.each< [ string, () => void ] >( [
		[ 'the products request failed', () => ( mockProducts.isError = true ) ],
		[
			'no bundle can be bought',
			() => {
				mockProducts.data.pro.pricingForUi = { available: false, catalogAvailable: true };
				mockProducts.data.complete.pricingForUi = { available: false };
			},
		],
		[
			'the server could not read the catalog',
			() => {
				mockProducts.data.pro.pricingForUi = { available: false, catalogAvailable: false };
				mockProducts.data.security.pricingForUi = { available: true };
			},
		],
		[ 'the site has Pro', () => ( mockProducts.data.pro.hasPaidPlanForProduct = true ) ],
		[ 'the site has Complete', () => ( mockProducts.data.complete.hasPaidPlanForProduct = true ) ],
		[ 'the site has Security', () => ( mockProducts.data.security.hasPaidPlanForProduct = true ) ],
		[
			'the host sells its own plans',
			() => ( window.myJetpackInitialState.planUrls.purchase = 'https://host.example/plans' ),
		],
		[
			'the host has no plan left to sell',
			() => ( window.myJetpackInitialState.planUrls.purchase = false ),
		],
		[ 'the host sells no backups', () => ( mockProducts.data.backup.hostPurchaseUrl = '' ) ],
		[
			'the host sells its own scanning',
			() => ( mockProducts.data.protect.hostPurchaseUrl = 'https://host.example/scan' ),
		],
		[
			'the site pays for both Backup and Scan',
			() => {
				mockProducts.data.backup.hasPaidPlanForProduct = true;
				mockProducts.data.protect.hasPaidPlanForProduct = true;
			},
		],
		[ 'the site is a multisite', () => ( window.JetpackScriptData.site.is_multisite = true ) ],
	] )( 'offers nothing when %s', async ( _name, arrange ) => {
		arrange();
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );

		expect( heading() ).toHaveTextContent( "You're all set" );
		expect( card() ).not.toBeInTheDocument();
		expect( upsellEvents() ).toHaveLength( 0 );
	} );

	it.each( [ 'backup', 'protect' ] )( 'still offers it when only %s is paid', async slug => {
		mockProducts.data[ slug ].hasPaidPlanForProduct = true;
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );

		expect( card() ).toBeInTheDocument();
	} );

	it( 'offers Complete when Pro cannot be bought', async () => {
		mockProducts.data.pro.pricingForUi.available = false;
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );

		expect( screen.getByText( 'Both come with Jetpack Complete.' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'See Jetpack Complete' } ) ).toHaveAttribute(
			'href',
			`${ admin }admin.php?page=my-jetpack&p=%2Fadd-complete`
		);
		expect( upsellEvents() ).toEqual( [
			[
				'jetpack_my_jetpack_onboarding_wizard_upsell_view',
				expect.objectContaining( { product: 'complete' } ),
			],
		] );
	} );

	it( 'offers nothing beside a switch that failed', async () => {
		mockApply.mockResolvedValueOnce( [
			{ slug: 'monitor', name: 'Downtime Monitor', wanted: true, ok: false, changed: true },
		] );
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );

		expect( heading() ).toHaveTextContent( 'Some features need another look' );
		expect( card() ).not.toBeInTheDocument();
		expect( upsellEvents() ).toHaveLength( 0 );
	} );

	it.each( [
		[ 'stays away when the products answer late', true, false ],
		[ 'stays put when a later refresh fails', false, true ],
	] )( '%s', async ( _name, isLoading, isShown ) => {
		mockProducts.isLoading = isLoading;
		const { user, refresh } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );

		mockProducts.isLoading = false;
		mockProducts.isError = isShown;
		refresh();

		expect( card() !== null ).toBe( isShown );
		expect( upsellEvents() ).toHaveLength( isShown ? 1 : 0 );
	} );

	it.each( [
		[ 'asks for the products from the first question on', true, false, true ],
		[ 'asks for no products before the user connects', false, false, false ],
		[ 'asks for no products on a multisite', true, true, false ],
	] )( '%s', ( _name, isUserConnected, isMultisite, asks ) => {
		window.JetpackScriptData.site.is_multisite = isMultisite;
		setupWizard( { isUserConnected, isRegistered: true } );

		expect( mockUseAllProducts.mock.calls.length > 0 ).toBe( asks );
	} );

	it( 'finishes setup on the way to the plan, reporting the click before the exit', async () => {
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );
		const flow = window.sessionStorage.getItem( 'jetpack-onboarding-flow-id' );
		mockRecordEvent.mockClear();

		await user.click( screen.getByRole( 'link', { name: 'See Jetpack Pro' } ) );

		await waitFor( () =>
			expect( assignedHref() ).toBe( `${ admin }admin.php?page=my-jetpack&p=%2Fadd-pro` )
		);
		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/my-jetpack/v1/site/onboarding/settled',
			method: 'POST',
			data: { outcome: 'completed' },
		} );
		expect( mockRecordEvent.mock.calls ).toEqual( [
			[
				'jetpack_my_jetpack_onboarding_wizard_upsell_click',
				{ flow_id: flow, step: 'done', product: 'pro' },
			],
			[
				'jetpack_my_jetpack_onboarding_wizard_complete',
				expect.objectContaining( { flow_id: flow } ),
			],
		] );
	} );

	it( 'counts a double click that opens new tabs once, without leaving setup', async () => {
		window.JetpackScriptData.site.admin_url = '#';
		const { user } = setupWizard( { isUserConnected: true } );
		await advance( user, 2 );
		mockRecordEvent.mockClear();

		await user.keyboard( '{Meta>}' );
		await user.dblClick( screen.getByRole( 'link', { name: 'See Jetpack Pro' } ) );
		await user.keyboard( '{/Meta}' );

		expect( mockRecordEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
			'jetpack_my_jetpack_onboarding_wizard_upsell_click',
		] );
	} );
} );

describe( 'Guards on the way through', () => {
	// The wizard focuses you into a field; it should not then let you walk past it
	// and record "other" with nothing after it.
	it( 'will not commit Something else with nothing typed', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );
		// @wordpress/ui marks a blocked button aria-disabled and keeps it focusable,
		// rather than using the native attribute.
		expect( screen.getByRole( 'button', { name: 'Continue' } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);

		await user.type(
			screen.getByRole( 'textbox', { name: 'Tell us what this site is for' } ),
			'A recipe site'
		);
		expect( screen.getByRole( 'button', { name: 'Continue' } ) ).not.toHaveAttribute(
			'aria-disabled',
			'true'
		);
	} );

	it( 'treats whitespace as nothing typed', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );
		await user.type(
			screen.getByRole( 'textbox', { name: 'Tell us what this site is for' } ),
			'   '
		);

		expect( screen.getByRole( 'button', { name: 'Continue' } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
	} );

	// Skipping records this person as having declined and never writes the
	// site-wide completion, so it must not be the way out of a finished flow.
	it( 'drops Skip setup once the work is done', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		expect( screen.getByRole( 'link', { name: 'Skip setup' } ) ).toBeInTheDocument();

		await advance( user, 2 );

		expect( screen.queryByRole( 'link', { name: 'Skip setup' } ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Go to the Dashboard' } ) ).toBeInTheDocument();
	} );

	// Every switch reports its own outcome, so a rejection is the request layer
	// itself giving out. The step must still move rather than sit on a spinner.
	it( 'still reaches the finish screen when switching blows up', async () => {
		mockApply.mockRejectedValueOnce( new Error( 'nope' ) );
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'radio', { name: 'A blog or publication' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );

		await waitFor( () => expect( heading() ).toHaveTextContent( 'Nothing changed on your site' ) );
	} );
} );

describe( 'Keyboard on the site-type question', () => {
	// Arrowing onto the row only previews it. Taking focus there is a trap: the
	// arrow keys belong to the radio group, and a text field swallows them.
	it( 'leaves focus on the row when Something else is arrowed onto', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		const radios = screen.getAllByRole( 'radio' );
		radios[ 3 ].focus();
		await user.keyboard( '{ArrowDown}' );

		expect( screen.getByRole( 'radio', { name: 'Something else…' } ) ).toHaveFocus();

		// And the list still wraps, which it cannot do from inside a text field.
		await user.keyboard( '{ArrowDown}' );
		expect( screen.getByRole( 'radio', { name: 'A blog or publication' } ) ).toHaveFocus();
	} );

	it( 'still moves focus into the field when the row is clicked', async () => {
		const { user } = setupWizard( { isUserConnected: true } );

		await user.click( screen.getByRole( 'radio', { name: 'Something else…' } ) );

		expect(
			screen.getByRole( 'textbox', { name: 'Tell us what this site is for' } )
		).toHaveFocus();
	} );
} );
