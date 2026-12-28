import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { act, render, screen } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { resolveSelect } from '@wordpress/data';
import useProduct from '../../../data/products/use-product';
import JetpackAiProductPage from '../jetpack-ai/product-page';

jest.mock( '@wordpress/api-fetch' );
jest.mock( '../../../data/products/use-product' );
jest.mock( '../../../hooks/use-go-back', () => ( { useGoBack: () => ( {} ) } ) );
jest.mock( '../../../hooks/use-my-jetpack-connection', () => () => ( { isRegistered: true } ) );
jest.mock( '../../../hooks/use-my-jetpack-navigate', () => () => jest.fn() );
jest.mock( '../../go-back-link', () => () => null );
jest.mock( '../../product-interstitial-modal', () => ( {
	ProductInterstitialMyJetpack: ( { modalTriggerButtonLabel } ) => (
		<button>{ modalTriggerButtonLabel }</button>
	),
} ) );
jest.mock( '@automattic/jetpack-components', () => ( {
	AdminPage: ( { children } ) => <div>{ children }</div>,
	AiIcon: () => null,
	Col: ( { children } ) => <div>{ children }</div>,
	Container: ( { children } ) => <div>{ children }</div>,
	getRedirectUrl: slug => `https://jetpack.com/redirect/?source=${ slug }`,
} ) );

const FREE = { currentTier: { value: 0 }, requestsCount: 17, isOverLimit: false };
const FREE_OVER_LIMIT = { currentTier: { value: 0 }, requestsCount: 20, isOverLimit: true };
const PAID = {
	currentTier: { value: 1 },
	requestsCount: 1234,
	usagePeriod: { requestsCount: 56, nextStart: '2027-01-01 00:00:00' },
	tierPlansEnabled: false,
};

const renderPage = ( aiAssistantFeature, flags = {} ) => {
	window.myJetpackInitialState = {
		myJetpackFlags: {
			hostAllowsAi: true,
			aiHeldOff: false,
			aiForcedOff: false,
			showAiModuleToggle: false,
			...flags,
		},
	};
	useProduct.mockReturnValue( {
		detail: { description: 'Jetpack AI', aiAssistantFeature },
		isLoading: false,
	} );
	return render( <JetpackAiProductPage /> );
};

// React warns once per file about the page's own <script> tags, and any console error fails a test.
beforeAll( () => {
	// eslint-disable-next-line testing-library/no-render-in-lifecycle
	renderPage( FREE ).unmount();
	// eslint-disable-next-line no-console
	console.error.mockClear();
} );

const OFF_STATES = [
	[ 'the site holds AI off', { aiHeldOff: true } ],
	[ 'custom code forces AI off', { aiForcedOff: true } ],
	[ 'the host turns AI off', { hostAllowsAi: false } ],
];

it( 'shows the free requests left while AI is on', () => {
	renderPage( FREE );
	expect( screen.getByText( 'Free requests available' ) ).toBeInTheDocument();
	expect( screen.getByText( '3' ) ).toBeInTheDocument();
} );

it.each( OFF_STATES )( 'hides the free requests card while %s', ( _, flags ) => {
	renderPage( FREE, flags );
	expect( screen.queryByText( 'Free requests available' ) ).not.toBeInTheDocument();
} );

it( 'shows both paid cards while AI is on', () => {
	renderPage( PAID );
	expect( screen.getByText( 'Requests this month' ) ).toBeInTheDocument();
	expect( screen.getByText( 'All-time requests used' ) ).toBeInTheDocument();
} );

it.each( OFF_STATES )( 'hides both paid cards while %s', ( _, flags ) => {
	renderPage( PAID, flags );
	expect( screen.queryByText( 'Requests this month' ) ).not.toBeInTheDocument();
	expect( screen.queryByText( 'All-time requests used' ) ).not.toBeInTheDocument();
} );

const OVER_LIMIT_NOTICES = [
	[ 'free', FREE_OVER_LIMIT, "You've used all your free requests" ],
	[ 'paid', { ...PAID, isOverLimit: true }, "You've reached your request limit for this month" ],
];

it.each( OVER_LIMIT_NOTICES )(
	'shows the %s over-limit notice while AI is on',
	( _, usage, title ) => {
		renderPage( usage );
		expect( screen.getByText( title ) ).toBeInTheDocument();
	}
);

it.each( OVER_LIMIT_NOTICES )(
	'hides the %s over-limit notice while AI is off',
	( _, usage, title ) => {
		renderPage( usage, { aiHeldOff: true } );
		expect( screen.queryByText( title ) ).not.toBeInTheDocument();
	}
);

it( 'keeps the rest of the page while AI is off', () => {
	renderPage( FREE, { aiHeldOff: true } );
	expect( screen.getByRole( 'heading', { name: 'Jetpack AI' } ) ).toBeInTheDocument();
	expect( screen.getByRole( 'button', { name: 'Get more requests' } ) ).toBeInTheDocument();
	expect( screen.getByRole( 'heading', { name: 'AI Features' } ) ).toBeInTheDocument();
} );

it( 'hides the cards once a module list loaded elsewhere says AI is off', async () => {
	renderPage( FREE, { showAiModuleToggle: true } );
	expect( screen.getByText( 'Free requests available' ) ).toBeInTheDocument();

	apiFetch.mockResolvedValue( { ai: { activated: false } } );
	await act( () => resolveSelect( modulesStore ).getJetpackModules() );
	expect( screen.queryByText( 'Free requests available' ) ).not.toBeInTheDocument();
} );
