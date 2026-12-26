import { getRedirectUrl } from '@automattic/jetpack-components';
import { render, screen } from '@testing-library/react';
import { getAnalyticsUrl, hasAnalyticsDashboard } from '../../../../_inc/shared/analytics-url';
import { NewsletterWidget, NewsletterWidgetProps } from '../src/components/newsletter-widget';
import { TRACKS_EVENT_NAME_PREFIX } from '../src/constants';

// The analytics destination is resolved from script data, which wp-admin prints
// and this test does not. Mock it: the URL grammar is covered where the helper
// lives, so these assertions only care that the widget links to what it returns.
const ANALYTICS_URL =
	'https://example.com/wp-admin/admin.php?page=analytics&p=%2F%3Fsection%3Dsubscribers';
const WP_ADMIN_SUBSCRIBERS_URL =
	'https://example.com/wp-admin/admin.php?page=jetpack-newsletter&p=%2F%3Ftab%3Dsubscribers';

jest.mock( '../../../../_inc/shared/analytics-url', () => ( {
	getAnalyticsUrl: jest.fn(),
	hasAnalyticsDashboard: jest.fn( () => true ),
} ) );

jest.mock( '@wordpress/components', () => {
	const actualModule = jest.requireActual( '@wordpress/components' );
	const mockModule = {
		Icon: jest.fn( () => null ),
	};

	return new Proxy( actualModule, {
		get: ( target, property ) => mockModule[ property ] ?? target[ property ],
	} );
} );

jest.mock( '@wordpress/ui', () => ( {
	Link: jest.fn( ( { href, openInNewTab, children } ) => (
		<a href={ href } target={ openInNewTab ? '_blank' : undefined } rel="noreferrer">
			{ children }
		</a>
	) ),
} ) );

jest.mock( '@wordpress/icons', () => ( {
	envelope: 'envelope-icon-mock',
	payment: 'payment-icon-mock',
} ) );

const mockRecordEvent = jest.fn();
const mockTracks = { recordEvent: mockRecordEvent };

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: mockTracks } ),
} ) );

const originalScriptData = window.JetpackScriptData;

describe( 'NewsletterWidget', () => {
	const defaultProps: NewsletterWidgetProps = {
		site: 'example.com',
		adminUrl: 'https://example.com/wp-admin/',
		isWpcomSite: true,
		isStatsModuleActive: true,
		emailSubscribers: 100,
		allSubscribers: 150,
		paidSubscribers: 50,
		subscriberTotalsByDate: {
			'2021-01-01': {
				all: 10,
				paid: 5,
			},
		},
		showHeader: true,
		showChart: true,
		newsletterSettingsUrl: 'https://wordpress.com/settings/newsletter/example.com',
	};

	beforeEach( () => {
		mockRecordEvent.mockClear();
		jest.mocked( hasAnalyticsDashboard ).mockReturnValue( true );
		jest.mocked( getAnalyticsUrl ).mockReturnValue( ANALYTICS_URL );
	} );

	afterEach( () => {
		window.JetpackScriptData = originalScriptData;
	} );

	it( 'records the widget view once when several links render', () => {
		render( <NewsletterWidget { ...defaultProps } /> );

		const viewCalls = mockRecordEvent.mock.calls.filter(
			( [ eventName ] ) => eventName === `${ TRACKS_EVENT_NAME_PREFIX }_view`
		);
		expect( viewCalls ).toHaveLength( 1 );
	} );

	it( 'renders', () => {
		render( <NewsletterWidget { ...defaultProps } /> );
		expect( screen.getByText( 'Quick Links' ) ).toBeInTheDocument();

		// Check for subscriptions label
		expect(
			screen.getByText(
				`${ defaultProps.allSubscribers } subscribers (${ defaultProps.emailSubscribers } via email)`
			)
		).toBeInTheDocument();

		// Check for paid subscriptions label
		expect(
			screen.getByText( `${ defaultProps.paidSubscribers } paid subscribers` )
		).toBeInTheDocument();

		// Check for chart label
		expect( screen.getByText( 'Total Subscribers' ) ).toBeInTheDocument();
	} );

	it( 'renders correct quick links when hosted on WordPress.com', () => {
		const redirectDomain = 'wordpress.com';
		const newsletterUrl = 'https://wordpress.com/settings/newsletter/example.com';
		render( <NewsletterWidget { ...defaultProps } newsletterSettingsUrl={ newsletterUrl } /> );

		const expectedLinks = [
			{
				text: 'Learn more',
				href: 'https://wordpress.com/learn/courses/newsletters-101/wordpress-com-newsletter',
			},
			{
				text: 'Publish your next post',
				href: 'https://example.com/wp-admin/post-new.php',
			},
			{
				text: 'View subscriber stats',
				href: ANALYTICS_URL,
			},
			{
				text: 'Import subscribers',
				href: getRedirectUrl( `https://${ redirectDomain }/subscribers/${ defaultProps.site }`, {
					anchor: 'add-subscribers',
				} ),
			},
			{
				text: 'Manage subscribers',
				href: getRedirectUrl( `https://${ redirectDomain }/subscribers/${ defaultProps.site }` ),
			},
			{
				text: 'Monetize',
				href: getRedirectUrl( `https://${ redirectDomain }/earn/${ defaultProps.site }` ),
			},
			{
				text: 'Newsletter settings',
				href: newsletterUrl,
			},
		];

		expectedLinks.forEach( ( { text, href } ) => {
			const link = screen.getByText( text );
			expect( link ).toBeInTheDocument();
			expect( link ).toHaveAttribute( 'href', href );
		} );
	} );

	it( 'renders correct quick links when self-hosted (and stats module is active)', () => {
		const redirectDomain = 'cloud.jetpack.com';
		const selfHostedNewsletterUrl = `https://${ defaultProps.site }/wp-admin/admin.php?page=jetpack#/newsletter`;
		render(
			<NewsletterWidget
				{ ...defaultProps }
				isWpcomSite={ false }
				isStatsModuleActive={ true }
				newsletterSettingsUrl={ selfHostedNewsletterUrl }
			/>
		);

		const expectedLinks = [
			{
				text: 'Learn more',
				href: `https://jetpack.com/support/newsletter`,
			},
			{
				text: 'Publish your next post',
				href: `https://${ defaultProps.site }/wp-admin/post-new.php`,
			},
			{
				text: 'View subscriber stats',
				href: ANALYTICS_URL,
			},
			{
				text: 'Import subscribers',
				href: getRedirectUrl( `https://${ redirectDomain }/subscribers/${ defaultProps.site }`, {
					anchor: 'add-subscribers',
				} ),
			},
			{
				text: 'Manage subscribers',
				href: getRedirectUrl( `https://${ redirectDomain }/subscribers/${ defaultProps.site }` ),
			},
			{
				text: 'Monetize',
				href: getRedirectUrl( `https://${ redirectDomain }/monetize/${ defaultProps.site }` ),
			},
			{
				text: 'Newsletter settings',
				href: selfHostedNewsletterUrl,
			},
		];

		expectedLinks.forEach( ( { text, href } ) => {
			const link = screen.getByText( text );
			expect( link ).toBeInTheDocument();
			expect( link ).toHaveAttribute( 'href', href );
		} );
	} );

	it.each( [ true, false ] )(
		'links Monetize to the wp-admin page where it can open (WordPress.com: %s)',
		isWpcomSite => {
			const monetizeUrl = 'https://example.com/wp-admin/admin.php?page=jetpack-monetize';
			render(
				<NewsletterWidget
					{ ...defaultProps }
					isWpcomSite={ isWpcomSite }
					monetizeUrl={ monetizeUrl }
				/>
			);

			expect( screen.getByText( 'Monetize' ) ).toHaveAttribute( 'href', monetizeUrl );
		}
	);

	it( 'renders newsletter settings link with provided URL', () => {
		const customNewsletterUrl = 'https://example.com/wp-admin/admin.php?page=jetpack-newsletter';
		render(
			<NewsletterWidget { ...defaultProps } newsletterSettingsUrl={ customNewsletterUrl } />
		);

		const link = screen.getByText( 'Newsletter settings' );
		expect( link ).toHaveAttribute( 'href', customNewsletterUrl );
	} );

	it( 'does not render newsletter settings link when URL is not provided', () => {
		render( <NewsletterWidget { ...defaultProps } newsletterSettingsUrl={ undefined } /> );

		expect( screen.queryByText( 'Newsletter settings' ) ).not.toBeInTheDocument();
	} );

	describe( 'Stats display conditions', () => {
		it( 'hides stats when showHeader = false', () => {
			render( <NewsletterWidget { ...defaultProps } showHeader={ false } /> );

			expect( screen.queryByText( /subscribers \(\d+ via email\)/ ) ).not.toBeInTheDocument();

			expect( screen.queryByText( /paid subscribers/ ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'Chart display conditions', () => {
		it( 'hides chart when showChart = false', () => {
			const props: NewsletterWidgetProps = {
				...defaultProps,
				showChart: false,
			};

			render( <NewsletterWidget { ...props } /> );
			expect( screen.queryByText( 'Total Subscribers' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'Stats module inactive behavior', () => {
		it( 'hides subscriber stats link when stats module is inactive', () => {
			render( <NewsletterWidget { ...defaultProps } isStatsModuleActive={ false } /> );

			expect( screen.queryByText( 'View subscriber stats' ) ).not.toBeInTheDocument();
		} );
	} );

	it.each( [
		{
			label: 'wp-admin Subscribers page on WordPress.com',
			wpAdminUrl: WP_ADMIN_SUBSCRIBERS_URL,
			isWpcomSite: true,
			expectedHref: WP_ADMIN_SUBSCRIBERS_URL,
			expectedTarget: '',
		},
		{
			label: 'wp-admin Subscribers page on self-hosted',
			wpAdminUrl: WP_ADMIN_SUBSCRIBERS_URL,
			isWpcomSite: false,
			expectedHref: WP_ADMIN_SUBSCRIBERS_URL,
			expectedTarget: '',
		},
		{
			label: 'WordPress.com redirect fallback',
			wpAdminUrl: null,
			isWpcomSite: true,
			expectedHref: getRedirectUrl( 'https://wordpress.com/subscribers/example.com' ),
			expectedTarget: '',
		},
		{
			label: 'Jetpack Cloud redirect fallback',
			wpAdminUrl: null,
			isWpcomSite: false,
			expectedHref: getRedirectUrl( 'https://cloud.jetpack.com/subscribers/example.com' ),
			expectedTarget: '_blank',
		},
	] )(
		'links subscriber counts to the $label',
		( { wpAdminUrl, isWpcomSite, expectedHref, expectedTarget } ) => {
			window.JetpackScriptData = {
				...originalScriptData,
				newsletter: { subscribersUrl: wpAdminUrl },
			};

			render( <NewsletterWidget { ...defaultProps } isWpcomSite={ isWpcomSite } /> );

			const linkNames = [
				`${ defaultProps.allSubscribers } subscribers (${ defaultProps.emailSubscribers } via email)`,
				`${ defaultProps.paidSubscribers } paid subscribers`,
			];

			for ( const name of linkNames ) {
				const link = screen.getByRole( 'link', { name } );
				expect( link ).toHaveAttribute( 'href', expectedHref );
				expect( link ).toHaveProperty( 'target', expectedTarget );
			}
		}
	);

	// The helper returns null where the dashboard is the analytics UI and the
	// current user cannot open it — they fail the Stats page's capability too, so
	// the widget hides the stats quick link rather than falling back.
	describe( 'without access to analytics', () => {
		beforeEach( () => {
			jest.mocked( getAnalyticsUrl ).mockReturnValue( null );
		} );

		it( 'drops the subscriber stats quick link', () => {
			render( <NewsletterWidget { ...defaultProps } /> );

			expect( screen.queryByText( 'View subscriber stats' ) ).not.toBeInTheDocument();
		} );
	} );
} );
