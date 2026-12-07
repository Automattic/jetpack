/**
 * External dependencies
 */
import jetpackAnalytics from '@automattic/jetpack-analytics';
import { DASHBOARD_PREFERENCES_SCOPE } from '@jetpack-premium-analytics/data';
import { reportError } from '@jetpack-premium-analytics/error-reporting';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { dispatch } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
/**
 * Internal dependencies
 */
import { makePromo } from '../../../../../../tests/js/promo-test-utils';
import { resetPromoDismissalForTesting } from '../../../hooks';
import { PromoCard, resetPromoViewsForTesting, type PromoCardProps } from '../promo-card';
import type { PromoRenderProps } from '../types';
import type { ComponentType, JSX } from 'react';

jest.mock(
	'@automattic/jetpack-script-data',
	() =>
		jest.requireActual( '../../../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);
jest.mock(
	'@automattic/jetpack-analytics',
	() => jest.requireActual( '../../../../../../tests/js/analytics-test-utils' ).mockJetpackAnalytics
);

jest.mock( '@jetpack-premium-analytics/externals', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/externals' ),
	...jest.requireActual( '../../../../../../tests/js/promo-test-utils' ).mockPromoExternals,
} ) );

jest.mock( '@jetpack-premium-analytics/error-reporting', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/error-reporting' ),
	reportError: jest.fn(),
} ) );

const recordEvent = jest.mocked( jetpackAnalytics.tracks.recordEvent );

const DAY = 86400000;

const observed: { element: Element; callback: IntersectionObserverCallback }[] = [];

class TestIntersectionObserver {
	callback: IntersectionObserverCallback;

	constructor( callback: IntersectionObserverCallback ) {
		this.callback = callback;
	}

	observe( element: Element ) {
		observed.push( { element, callback: this.callback } );
	}

	disconnect() {
		for ( let index = observed.length - 1; index >= 0; index-- ) {
			if ( observed[ index ].callback === this.callback ) {
				observed.splice( index, 1 );
			}
		}
	}

	unobserve() {}

	takeRecords(): IntersectionObserverEntry[] {
		return [];
	}
}

const scrollIntoView = () =>
	act( () => {
		observed
			.slice()
			.forEach( ( { element, callback } ) =>
				callback(
					[ { target: element, isIntersecting: true } as IntersectionObserverEntry ],
					{} as IntersectionObserver
				)
			);
	} );

const seed = ( value: unknown ) =>
	dispatch( preferencesStore ).set(
		DASHBOARD_PREFERENCES_SCOPE,
		'dismissedPromos',
		value as never
	);

const setupUser = () => userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );

function OfferModule( { promo, trackClick }: PromoRenderProps ): JSX.Element {
	return (
		<div>
			<p>{ `Traffic from ${ promo.slug }` }</p>
			<button type="button" onClick={ () => trackClick( 'learn-more' ) }>
				Learn more
			</button>
		</div>
	);
}

function BrokenModule(): JSX.Element {
	throw new Error( 'The module cannot render.' );
}

const resolveTo = ( component: ComponentType< PromoRenderProps > ) => () =>
	Promise.resolve( { default: component } );

const renderWithModule = ( resolveModule: PromoCardProps[ 'resolveModule' ] ) =>
	render(
		<PromoCard
			promo={ makePromo( { render_module: 'acme/offer-card' } ) }
			resolveModule={ resolveModule }
		/>
	);

const settleModule = () => act( async () => undefined );

describe( 'PromoCard', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		observed.length = 0;
		window.IntersectionObserver =
			TestIntersectionObserver as unknown as typeof window.IntersectionObserver;
		resetPromoDismissalForTesting();
		resetPromoViewsForTesting();
		recordEvent.mockClear();
		jest.mocked( reportError ).mockClear();
		seed( {} );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'renders the title, the description and the CTA for a data-only promo', () => {
		render( <PromoCard promo={ makePromo() } /> );

		expect( screen.getAllByRole( 'heading', { name: 'Grow with Acme' } ) ).toHaveLength( 1 );
		expect( screen.getByRole( 'complementary' ) ).toHaveAccessibleName( 'Grow with Acme' );
		expect( screen.getByText( 'Reach more readers.' ) ).toBeInTheDocument();
		const link = screen.getByRole( 'link', { name: /Try Acme/ } );
		expect( link ).toHaveAttribute( 'href', 'https://example.com/acme' );
		expect( link ).toHaveAttribute( 'data-opens-in-new-tab', 'true' );
	} );

	it( 'draws the icon the promo names beside the title', () => {
		render( <PromoCard promo={ makePromo( { title_icon: 'arrow-up-right' } ) } /> );

		expect( screen.getByTestId( 'promo-card-title-icon' ) ).toBeInTheDocument();
	} );

	it( 'draws no icon for a name it does not know', () => {
		render( <PromoCard promo={ makePromo( { title_icon: 'sparkle' } ) } /> );

		expect( screen.queryByTestId( 'promo-card-title-icon' ) ).not.toBeInTheDocument();
	} );

	it( 'renders a filled call to action by default', () => {
		render( <PromoCard promo={ makePromo() } /> );

		expect( screen.getByRole( 'link', { name: /Try Acme/ } ) ).toHaveAttribute(
			'data-variant',
			'solid'
		);
	} );

	it( 'renders an outlined call to action when the promo asks for one', () => {
		render( <PromoCard promo={ makePromo( { cta_variant: 'secondary' } ) } /> );

		expect( screen.getByRole( 'link', { name: /Try Acme/ } ) ).toHaveAttribute(
			'data-variant',
			'outline'
		);
	} );

	it( 'renders no close control when the promo is not dismissible', () => {
		render( <PromoCard promo={ makePromo( { dismissible: false } ) } /> );

		expect( screen.queryByRole( 'button', { name: 'Dismiss' } ) ).not.toBeInTheDocument();
	} );

	it( 'renders nothing once the promo is dismissed', () => {
		seed( { 'acme/offer': { count: 2, at: new Date().toISOString() } } );

		render( <PromoCard promo={ makePromo() } /> );

		expect( screen.queryByText( 'Grow with Acme' ) ).not.toBeInTheDocument();
		expect( recordEvent ).not.toHaveBeenCalled();
	} );

	it( 'records no view until the card is scrolled into view', () => {
		render( <PromoCard promo={ makePromo() } /> );

		expect( recordEvent ).not.toHaveBeenCalled();

		scrollIntoView();

		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_promo_view', {
			slug: 'acme/offer',
			placement: 'settings',
		} );
	} );

	it( 'fires the view event once per page load for a placement', () => {
		const { unmount } = render( <PromoCard promo={ makePromo() } /> );
		scrollIntoView();
		unmount();
		render( <PromoCard promo={ makePromo() } /> );
		scrollIntoView();

		expect( recordEvent ).toHaveBeenCalledTimes( 1 );
		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_promo_view', {
			slug: 'acme/offer',
			placement: 'settings',
		} );
	} );

	it( 'records a view for each section footer, not one for the placement', () => {
		const traffic = makePromo( {
			slug: 'acme/traffic',
			placement: 'section-footer',
			target: 'traffic',
		} );
		const subscribers = makePromo( {
			slug: 'acme/subscribers',
			placement: 'section-footer',
			target: 'subscribers',
		} );
		render(
			<>
				<PromoCard promo={ traffic } />
				<PromoCard promo={ subscribers } />
			</>
		);

		scrollIntoView();

		expect( recordEvent ).toHaveBeenCalledTimes( 2 );
		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_promo_view', {
			slug: 'acme/traffic',
			placement: 'section-footer',
		} );
		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_promo_view', {
			slug: 'acme/subscribers',
			placement: 'section-footer',
		} );
	} );

	it( 'fires the click event with the promo slug and placement', async () => {
		const user = setupUser();
		render( <PromoCard promo={ makePromo() } /> );

		await user.click( screen.getByRole( 'link', { name: /Try Acme/ } ) );

		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_promo_click', {
			slug: 'acme/offer',
			placement: 'settings',
			label: 'cta',
		} );
	} );

	it( 'fires the dismiss event as a snooze on the first close and hides the card', async () => {
		const user = setupUser();
		render( <PromoCard promo={ makePromo() } /> );

		await user.click( screen.getByRole( 'button', { name: 'Dismiss' } ) );

		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_promo_dismiss', {
			slug: 'acme/offer',
			placement: 'settings',
			dismissal: 'snooze',
		} );
		expect( screen.queryByText( 'Grow with Acme' ) ).not.toBeInTheDocument();
	} );

	it( 'parks focus on the surrounding region when the card closes', async () => {
		const user = setupUser();
		const { container } = render( <PromoCard promo={ makePromo() } /> );

		await user.click( screen.getByRole( 'button', { name: 'Dismiss' } ) );

		expect( container ).toHaveFocus();
	} );

	it( 'fires the dismiss event as final on the second close', async () => {
		seed( { 'acme/offer': { count: 1, at: new Date( Date.now() - 100 * DAY ).toISOString() } } );
		const user = setupUser();
		render( <PromoCard promo={ makePromo() } /> );

		await user.click( screen.getByRole( 'button', { name: 'Dismiss' } ) );

		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_promo_dismiss', {
			slug: 'acme/offer',
			placement: 'settings',
			dismissal: 'final',
		} );
	} );

	it( 'renders the label as plain text when the cta_url is not http', () => {
		render( <PromoCard promo={ makePromo( { cta_url: 'javascript:alert(1)' } ) } /> );

		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
		expect( screen.getByText( 'Try Acme' ) ).toBeInTheDocument();
	} );

	it( "renders the module's content when the promo names one", async () => {
		renderWithModule( resolveTo( OfferModule ) );
		await settleModule();

		expect( screen.getByText( 'Traffic from acme/offer' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Reach more readers.' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: /Try Acme/ } ) ).not.toBeInTheDocument();
	} );

	it( 'keeps the heading in the header when a module draws the body', async () => {
		renderWithModule( resolveTo( OfferModule ) );
		await settleModule();

		expect( screen.getAllByRole( 'heading', { name: 'Grow with Acme' } ) ).toHaveLength( 1 );
		expect( screen.getByRole( 'complementary' ) ).toHaveAccessibleName( 'Grow with Acme' );
	} );

	it( 'carries a heading in the instant before the module draws', () => {
		renderWithModule( () => new Promise( () => {} ) );

		expect( screen.getAllByRole( 'heading', { name: 'Grow with Acme' } ) ).toHaveLength( 1 );
		expect( screen.getByRole( 'complementary' ) ).toHaveAccessibleName( 'Grow with Acme' );
	} );

	it( "falls back to the promo's own copy when the module fails to load", async () => {
		const failure = new Error( 'The module is not there.' );
		renderWithModule( () => Promise.reject( failure ) );
		await settleModule();

		expect( screen.getAllByRole( 'heading', { name: 'Grow with Acme' } ) ).toHaveLength( 1 );
		expect( screen.getByText( 'Reach more readers.' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: /Try Acme/ } ) ).toBeInTheDocument();
		expect( jest.mocked( reportError ).mock.calls ).toEqual( [
			[ failure, 'module', { module: 'acme/offer-card' } ],
		] );
		expect( console ).toHaveErrored();
	} );

	it( 'falls back when the module throws while rendering', async () => {
		renderWithModule( resolveTo( BrokenModule ) );
		await settleModule();

		expect( screen.getAllByRole( 'heading', { name: 'Grow with Acme' } ) ).toHaveLength( 1 );
		expect( screen.getByText( 'Reach more readers.' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: /Try Acme/ } ) ).toBeInTheDocument();
		expect( jest.mocked( reportError ).mock.calls ).toEqual( [
			[
				expect.objectContaining( { message: 'The module cannot render.' } ),
				'boundary',
				{ componentStack: expect.stringContaining( 'BrokenModule' ), module: 'acme/offer-card' },
			],
		] );
		expect( console ).toHaveErrored();
	} );

	it( 'keeps the dismiss control with a module', async () => {
		renderWithModule( resolveTo( OfferModule ) );
		await settleModule();

		expect( screen.getByRole( 'button', { name: 'Dismiss' } ) ).toBeInTheDocument();
	} );

	it( 'records one view with a module', async () => {
		renderWithModule( resolveTo( OfferModule ) );
		await settleModule();
		scrollIntoView();

		expect( recordEvent ).toHaveBeenCalledTimes( 1 );
		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_promo_view', {
			slug: 'acme/offer',
			placement: 'settings',
		} );
	} );

	it( 'passes the clicked label to the click event', async () => {
		const user = setupUser();
		renderWithModule( resolveTo( OfferModule ) );
		await settleModule();

		await user.click( screen.getByRole( 'button', { name: 'Learn more' } ) );

		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_promo_click', {
			slug: 'acme/offer',
			placement: 'settings',
			label: 'learn-more',
		} );
	} );

	it( 'draws its own copy when the promo registered an empty render module', async () => {
		const resolveModule = jest.fn( resolveTo( OfferModule ) );
		render(
			<PromoCard promo={ makePromo( { render_module: '' } ) } resolveModule={ resolveModule } />
		);
		await settleModule();

		expect( screen.getByText( 'Reach more readers.' ) ).toBeInTheDocument();
		expect( resolveModule ).not.toHaveBeenCalled();
	} );
} );
