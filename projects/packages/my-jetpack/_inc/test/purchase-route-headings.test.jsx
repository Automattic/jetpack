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

// Every purchase route, so routes added later are covered too; `/add-license` is not one.
// Optional params are dropped: `/add-protect/:feature?` opens at `/add-protect`.
const purchasePages = Object.entries( MyJetpackRoutes )
	.filter( ( [ name ] ) => name.startsWith( 'Add' ) && name !== 'AddLicense' )
	.map( ( [ , path ] ) => {
		const route = path.replace( /\/:\w+\?$/, '' );
		// `/add-akismet` sells the product whose slug is `anti-spam`.
		const slug = { akismet: 'anti-spam' }[ route.slice( '/add-'.length ) ];
		return [ route, `Title ${ slug ?? route.slice( '/add-'.length ) }` ];
	} );

// `toHaveTextContent` matches substrings, so `Title pro` would also pass on `Title protect`.
const exactly = text => new RegExp( `^${ text.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) }$` );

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
							// Pro is ready only once its catalog loads, unless the site already has it.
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

	it.each( purchasePages )(
		'%s renders one page heading, "%s", outside the page region',
		( route, text ) => {
			const { container } = open( route );

			expect( screen.queryByTestId( 'my-jetpack-screen' ) ).not.toBeInTheDocument();
			const headings = pageHeadings();
			expect( headings ).toHaveLength( 1 );
			expect( headings[ 0 ] ).toHaveTextContent( exactly( text ) );
			/* eslint-disable testing-library/no-node-access, testing-library/no-container -- The shell saves its stand-in header from this region. */
			expect( container.querySelector( '.admin-ui-navigable-region' ) ).toBeInTheDocument();
			expect( headings[ 0 ].closest( '.admin-ui-navigable-region' ) ).toBeNull();
			/* eslint-enable testing-library/no-node-access, testing-library/no-container */
		}
	);

	it( 'keeps the license page to its own one page heading', () => {
		open( MyJetpackRoutes.AddLicense );

		const headings = pageHeadings();
		expect( headings ).toHaveLength( 1 );
		expect( headings[ 0 ] ).toHaveTextContent( exactly( 'Add a license key' ) );
	} );

	it( 'renders no page heading on the Pro page until it is ready', () => {
		open( MyJetpackRoutes.AddPro, { ownsPro: false } );

		expect( screen.queryByTestId( 'my-jetpack-screen' ) ).not.toBeInTheDocument();
		expect( pageHeadings() ).toHaveLength( 0 );
	} );
} );
