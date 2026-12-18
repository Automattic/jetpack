import { render, screen } from 'test/test-utils';
import { Traffic } from '../index';

jest.mock( 'components/data/query-site', () => () => null );
jest.mock( 'components/pointer-card', () => ( {
	FeaturesPointer: ( { search } ) => `${ search } pointer`,
} ) );
jest.mock( '../blaze', () => () => 'blaze card' );
jest.mock( '../google-analytics', () => ( { GoogleAnalytics: () => 'ga card' } ) );
jest.mock( '../google-analytics-moved', () => ( {
	GoogleAnalyticsMoved: ( { href, upgrade } ) => (
		<a href={ href }>{ upgrade ? 'ga upgrade pointer' : 'ga pointer' }</a>
	),
} ) );
jest.mock( '../related-posts', () => ( { RelatedPosts: () => 'related-posts card' } ) );
jest.mock( '../related-posts-moved', () => ( {
	RelatedPostsMoved: () => 'related-posts pointer',
} ) );
jest.mock( '../seo', () => () => 'legacy SEO settings' );
jest.mock( '../shortlinks', () => () => 'shortlinks card' );
jest.mock( '../site-stats', () => ( {
	SiteStats: ( { settingsOnStatsPage } ) =>
		settingsOnStatsPage ? 'stats pointer' : 'stats card',
} ) );
jest.mock( '../sitemaps', () => () => 'legacy sitemap settings' );
jest.mock( '../verification-services', () => ( {
	VerificationServices: () => 'legacy verification settings',
} ) );

// Module scope keeps the prop reference stable (react/jsx-no-bind).
const findsOnlySitemaps = module => module === 'sitemaps';
const findsLegacy = Object.fromEntries(
	[ 'seo-tools', 'sitemaps', 'verification-tools' ].map( module => [
		module,
		candidate => candidate === module,
	] )
);
const findsOnly = {
	'related-posts': module => module === 'related-posts',
	blaze: module => module === 'blaze',
	shortlinks: module => module === 'shortlinks',
	stats: module => module === 'stats',
	ga: () => false,
};

const PANEL_URL = 'admin.php?page=my-jetpack&p=%2Ffeatures%3Fconfigure%3Dgoogle-analytics';
const UPGRADE_URL = 'admin.php?page=my-jetpack#/features?search=google%20analytics';

describe( 'Traffic settings', () => {
	it.each( [
		[ 'seo-tools', 'legacy SEO settings' ],
		[ 'sitemaps', 'legacy sitemap settings' ],
		[ 'verification-tools', 'legacy verification settings' ],
	] )( 'preserves %s on hosts using the legacy Traffic page', ( module, text ) => {
		window.JetpackScriptData = { seo: { surface_visible: false } };
		try {
			render( <Traffic active isModuleFound={ findsLegacy[ module ] } /> );
			expect( screen.getByText( text ) ).toBeInTheDocument();
		} finally {
			delete window.JetpackScriptData;
		}
	} );

	it( 'renders nothing when a search finds only sections that moved to the SEO dashboard', () => {
		window.JetpackScriptData = { seo: { surface_visible: true } };
		try {
			const { container } = render(
				<Traffic searchTerm="sitemap" isModuleFound={ findsOnlySitemaps } />
			);

			expect( container ).toBeEmptyDOMElement();
		} finally {
			delete window.JetpackScriptData;
		}
	} );

	it.each( [
		[ 'related-posts', 'off, in the tab', false, '', [ 'related-posts card' ], '' ],
		[ 'related-posts', 'off, in a search', false, 'related', [ 'related-posts card' ], '' ],
		[ 'related-posts', 'on, in the tab', true, '', [], '' ],
		[ 'related-posts', 'on, in a search', true, 'related', [ 'related-posts pointer' ], '' ],
		[ 'blaze', 'off, in the tab', false, '', [ 'blaze card' ], '' ],
		[ 'blaze', 'on, in the tab', true, '', [], '' ],
		[ 'blaze', 'on, in a search', true, 'blaze', [ 'blaze pointer' ], '' ],
		[ 'blaze', 'on, in a search on WoA', true, 'blaze', [], 'woa' ],
		[ 'shortlinks', 'off, in the tab', false, '', [ 'shortlinks card' ], '' ],
		[ 'shortlinks', 'on, in the tab', true, '', [], '' ],
		[ 'shortlinks', 'on, in a search', true, 'shortlinks', [ 'shortlinks pointer' ], '' ],
		[ 'ga', 'off, in the tab', false, '', [ 'ga card' ], 'woa' ],
		[ 'ga', 'on, in the tab', true, '', [], 'woa' ],
		[ 'ga', 'on, in a search', true, 'analytics', [ 'ga pointer' ], 'woa' ],
		[ 'ga', 'on, in another search', true, 'sitemap', [], 'woa' ],
		[ 'ga', 'on without the panel', true, '', [ 'ga card' ], 'woa', false ],
		[ 'ga', 'on without the panel, in a search', true, 'analytics', [ 'ga card' ], 'woa', false ],
		[ 'ga', 'on without the panel, in another search', true, 'sitemap', [], 'woa', false ],
		[ 'ga', 'on where Features sells it', true, '', [], 'woa', false, UPGRADE_URL ],
	] )(
		'shows %s with the settings flag %s',
		( module, _when, flag, searchTerm, expected, host, gaPanel = PANEL_URL, gaUpgrade = false ) => {
			window.JetpackScriptData = {
				myJetpack: {
					settingsConsolidation: flag,
					googleAnalyticsPanel: gaPanel,
					googleAnalyticsUpgrade: gaUpgrade,
				},
				site: { host },
			};
			try {
				render(
					<Traffic active searchTerm={ searchTerm } isModuleFound={ findsOnly[ module ] } />
				);

				const shown = [ `${ module } card`, `${ module } pointer` ].filter( text =>
					screen.queryByText( text )
				);
				expect( shown ).toEqual( expected );
			} finally {
				delete window.JetpackScriptData;
			}
		}
	);

	it.each( [
		[ 'keeps the Stats card while its settings stay here', false, '', [ 'stats card' ] ],
		[ 'hides the Stats card once its settings have their own page', true, '', [] ],
		[ 'points a search to the Stats settings page', true, 'stats', [ 'stats pointer' ] ],
	] )( '%s', ( _name, movedOut, searchTerm, expected ) => {
		render(
			<Traffic
				active
				searchTerm={ searchTerm }
				isModuleFound={ findsOnly.stats }
				statsSettingsMovedOut={ movedOut }
			/>
		);

		const shown = [ 'stats card', 'stats pointer' ].filter( text => screen.queryByText( text ) );
		expect( shown ).toEqual( expected );
	} );
} );

it.each( [
	[ 'panel', { googleAnalyticsPanel: PANEL_URL }, 'ga pointer', PANEL_URL ],
	[
		'upgrade row',
		{ googleAnalyticsPanel: false, googleAnalyticsUpgrade: UPGRADE_URL },
		'ga upgrade pointer',
		UPGRADE_URL,
	],
] )(
	'links the Google Analytics pointer to the %s URL from My Jetpack',
	( _target, gaUrls, pointer, href ) => {
		window.JetpackScriptData = {
			myJetpack: { settingsConsolidation: true, ...gaUrls },
			site: { host: 'woa' },
		};
		try {
			render( <Traffic active searchTerm="google" isModuleFound={ findsOnly.ga } /> );

			expect( screen.getByRole( 'link', { name: pointer } ) ).toHaveAttribute( 'href', href );
		} finally {
			delete window.JetpackScriptData;
		}
	}
);
