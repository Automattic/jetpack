import { render, screen } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import App from '../app';
import { MyJetpackRoutes } from '../constants';
import useMyJetpackConnection from '../hooks/use-my-jetpack-connection';
import { queryClient } from '../providers';

jest.mock( '@wordpress/api-fetch' );
// A trimmed copy of app.test.jsx's boot-router stand-in: the route lives in `?p=`.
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
// Each is named for its product; the license page keeps the licensing screen's own heading.
const pages = Object.entries( MyJetpackRoutes )
	.filter( ( [ name ] ) => name.startsWith( 'Add' ) )
	.map( ( [ , path ] ) => {
		const route = path.replace( /\/:\w+\?$/, '' );
		const name = route.slice( '/add-'.length );
		return name === 'license'
			? [ route, 'Add a license key', true ]
			: [ route, `Title ${ { akismet: 'anti-spam' }[ name ] ?? name }`, false ];
	} );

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

	const open = ( route, { ownsPro = true } = {} ) => {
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
							has_paid_plan_for_product: slug === 'pro' && ownsPro,
						},
					] )
				),
			},
		};
		const url = new URL( window.location.href );
		url.searchParams.set( 'p', route );
		window.history.replaceState( null, '', url );
		return render( <App /> );
	};
	// `hidden: true` also counts h1s that are not shown, as the shell does.
	const pageHeadings = () => screen.queryAllByRole( 'heading', { level: 1, hidden: true } );

	beforeEach( () => {
		window.scrollTo = () => {};
		useMyJetpackConnection.mockReturnValue( {} );
		// Products never finish loading, so no purchase page redirects away for want of its product.
		apiFetch.mockImplementation( () => new Promise( () => {} ) );
	} );

	afterEach( () => {
		queryClient.clear();
		window.myJetpackInitialState = initialState;
		window.JetpackScriptData = scriptData;
	} );

	it.each( pages )(
		'%s renders one page heading, "%s", inside the page region: %s',
		( route, text, inRegion ) => {
			const { container } = open( route );

			expect( screen.queryByTestId( 'my-jetpack-screen' ) ).not.toBeInTheDocument();
			const headings = pageHeadings();
			expect( headings ).toHaveLength( 1 );
			expect( headings[ 0 ] ).toHaveTextContent( text );
			/* eslint-disable testing-library/no-node-access, testing-library/no-container -- The shell saves its stand-in header from this region. */
			expect( container.querySelector( '.admin-ui-navigable-region' ) ).toBeInTheDocument();
			expect( Boolean( headings[ 0 ].closest( '.admin-ui-navigable-region' ) ) ).toBe( inRegion );
			/* eslint-enable testing-library/no-node-access, testing-library/no-container */
		}
	);

	it( 'renders no page heading while the hidden Pro page waits for its catalog', () => {
		open( MyJetpackRoutes.AddPro, { ownsPro: false } );

		expect( screen.queryByTestId( 'my-jetpack-screen' ) ).not.toBeInTheDocument();
		expect( pageHeadings() ).toHaveLength( 0 );
	} );
} );
