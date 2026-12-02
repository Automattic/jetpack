import { render, screen } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import App from '../app';
import { MyJetpackRoutes } from '../constants';
import useMyJetpackConnection from '../hooks/use-my-jetpack-connection';
import { queryClient } from '../providers';

jest.mock( '@wordpress/api-fetch' );
// The boot router keeps the route in `?p=`; navigating re-renders, so redirects land.
jest.mock( '@wordpress/route', () => {
	const { useSyncExternalStore } = jest.requireActual( 'react' );
	const listeners = new Set();
	const subscribe = listener => {
		listeners.add( listener );
		return () => listeners.delete( listener );
	};
	const useRoute = () =>
		new URL( useSyncExternalStore( subscribe, () => globalThis.location.href ) ).searchParams.get(
			'p'
		) || '/';
	const navigate = ( { href } ) => {
		const url = new URL( globalThis.location.href );
		url.searchParams.set( 'p', href );
		globalThis.history.replaceState( null, '', url );
		listeners.forEach( listener => listener() );
	};
	return {
		useNavigate: () => navigate,
		useParams: () => ( { _splat: useRoute().slice( 1 ) } ),
		useSearch: () => ( {} ),
	};
} );
jest.mock( '../hooks/use-my-jetpack-connection' );
jest.mock( '../hooks/use-paid-menu-sync', () => ( { usePaidMenuSync: jest.fn() } ) );
// Under Jest a stylesheet imports as a string, so its `styles.link` is String.prototype.link.
jest.mock( '../components/go-back-link', () => () => <a href="#back">My Jetpack</a> );
jest.mock( '../components/my-jetpack-screen', () => () => <div data-testid="my-jetpack-screen" /> );

// Every purchase page, including ones added later: `/add-protect/:feature?` opens at `/add-protect`.
const routes = Object.entries( MyJetpackRoutes )
	.filter( ( [ name ] ) => name.startsWith( 'Add' ) )
	.map( ( [ , path ] ) => path.replace( /\/:\w+\?$/, '' ) );

const slugs = [
	'anti-spam',
	'backup',
	'boost',
	'complete',
	'crm',
	'extras',
	'growth',
	'jetpack-ai',
	'pro',
	'protect',
	'scan',
	'search',
	'security',
	'social',
	'stats',
	'videopress',
];

describe( 'purchase routes', () => {
	const initialState = window.myJetpackInitialState;
	const scriptData = window.JetpackScriptData;

	beforeEach( () => {
		window.scrollTo = () => {};
		useMyJetpackConnection.mockReturnValue( {} );
		// Products never finish loading, so no route redirects away before it renders.
		apiFetch.mockImplementation( () => new Promise( () => {} ) );
		window.JetpackScriptData = { site: { admin_url: 'https://example.org/wp-admin/', suffix: '' } };
		window.myJetpackInitialState = {
			loadAddLicenseScreen: true,
			products: {
				items: Object.fromEntries(
					slugs.map( slug => [
						slug,
						{
							slug,
							title: `Title ${ slug }`,
							disclaimers: [],
							features: [],
							// Pro shows only once its catalog loads, unless the site already has it.
							has_paid_plan_for_product: slug === 'pro',
						},
					] )
				),
			},
		};
	} );

	afterEach( () => {
		queryClient.clear();
		window.myJetpackInitialState = initialState;
		window.JetpackScriptData = scriptData;
	} );

	// The admin shell keeps its loading bar up until the page shows an h1.
	it.each( routes )( '%s renders one page heading with text', route => {
		const url = new URL( window.location.href );
		url.searchParams.set( 'p', route );
		window.history.replaceState( null, '', url );

		render( <App /> );

		expect( screen.queryByTestId( 'my-jetpack-screen' ) ).not.toBeInTheDocument();
		const headings = screen.getAllByRole( 'heading', { level: 1 } );
		expect( headings ).toHaveLength( 1 );
		expect( headings[ 0 ].textContent.trim() ).not.toBe( '' );
	} );
} );
