/* eslint-disable jest-dom/prefer-in-document, jest-dom/prefer-enabled-disabled -- This Jest project does not load jest-dom. */
import { recordBoostEvent } from '$lib/utils/analytics';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { useLcpState, useOptimizeLcpAction } from './lib/stores/lcp-state';
import Lcp from './lcp';
import type { LcpErrorDetails, LcpState } from './lib/stores/lcp-state-types';
import type { ReactNode } from 'react';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( './status/status.module.scss', () => ( { status: 'status', well: 'well' } ) );
jest.mock( '$features/module/module', () => ( {
	__esModule: true,
	default: ( { children }: { children: ReactNode } ) => <section>{ children }</section>,
} ) );
jest.mock( './lib/stores/lcp-state', () => ( {
	useLcpState: jest.fn(),
	useOptimizeLcpAction: jest.fn(),
} ) );
jest.mock( '$lib/utils/analytics', () => ( { recordBoostEvent: jest.fn() } ) );

const mutate = jest.fn();
const mockState = ( state: LcpState | undefined ) => {
	jest
		.mocked( useLcpState )
		.mockReturnValue( [ { data: state } ] as unknown as ReturnType< typeof useLcpState > );
	jest
		.mocked( useOptimizeLcpAction )
		.mockReturnValue( { mutate } as unknown as ReturnType< typeof useOptimizeLcpAction > );
};

const renderState = ( state: LcpState | undefined ) => {
	mockState( state );
	render( <Lcp /> );
};

test.each( [
	[ 'not_analyzed', "Click the optimize button to start optimizing your Cornerstone Page's LCP." ],
	[ 'pending', "Jetpack Boost is optimizing your Cornerstone Page's LCP…" ],
	[ 'analyzed', /Last optimized/ ],
	[ 'error', "An error occurred while optimizing your Cornerstone Page's LCP. Please try again." ],
] as const )( 'shows %s in the status well and preserves the Optimize action', ( status, text ) => {
	mutate.mockClear();
	renderState( { status, pages: [], updated: 1 } );
	const well = within( screen.getByTestId( 'lcp-status-well' ) );
	const button = well.getByRole( 'button', { name: 'Optimize' } ) as HTMLButtonElement;
	expect( well.getByText( text ) ).toBeTruthy();
	expect( well.queryAllByRole( 'progressbar' ) ).toHaveLength( status === 'pending' ? 1 : 0 );
	expect( button.disabled ).toBe( status === 'pending' );
	// eslint-disable-next-line testing-library/prefer-user-event -- Match the synchronous control tests in this project.
	fireEvent.click( button );
	expect( mutate ).toHaveBeenCalledTimes( status === 'pending' ? 0 : 1 );
} );

test( 'labels pending progress without reporting a completion percentage', () => {
	renderState( { status: 'pending', pages: [] } );
	const progress = screen.getByRole( 'progressbar', {
		name: 'Optimizing LCP images',
	} );
	expect( progress.attributes.getNamedItem( 'aria-valuenow' ) ).toBeNull();
} );

test( 'does not show progress while the LCP state is loading', () => {
	renderState( undefined );
	const well = within( screen.getByTestId( 'lcp-status-well' ) );
	expect( well.queryByRole( 'progressbar' ) ).toBeNull();
} );

test( 'keeps the issues notice and its expandable details beside the analyzed status', () => {
	renderState( {
		status: 'analyzed',
		updated: 1,
		pages: [
			{
				key: 'home',
				url: 'http://localhost/',
				status: 'error',
				errors: [ { type: 'lcp-timeout', meta: {} } ],
			},
		],
	} );
	expect( screen.getByText( 'LCP Optimization issues' ) ).toBeTruthy();
	expect( screen.getByText( '1 page could not be optimized.' ) ).toBeTruthy();
	// eslint-disable-next-line testing-library/prefer-user-event -- Match the synchronous control tests in this project.
	fireEvent.click( screen.getByRole( 'button', { name: 'View details' } ) );
	expect(
		within( screen.getByRole( 'list' ) ).getByText(
			/The page took too long to load during analysis/
		)
	).toBeTruthy();
} );

const renderPageError = ( error: LcpErrorDetails ) => {
	renderState( {
		status: 'analyzed',
		updated: 1,
		pages: [ { key: 'home', url: 'http://localhost/', status: 'error', errors: [ error ] } ],
	} );
	// eslint-disable-next-line testing-library/prefer-user-event -- Match the synchronous control tests in this project.
	fireEvent.click( screen.getByRole( 'button', { name: 'View details' } ) );
};

test( 'shows the page-load failure message', () => {
	renderPageError( { type: 'load-failed', meta: {} } );

	expect(
		within( screen.getByRole( 'list' ) ).getByText(
			'Boost could not load this page. Please check that it opens in a private browser window, then try again.',
			{ exact: false }
		)
	).toBeTruthy();
} );

test( 'links page-load failures to the page availability section', () => {
	renderPageError( { type: 'load-failed', meta: {} } );

	const link = screen.getByRole< HTMLAnchorElement >( 'link', { name: /Learn more/ } );
	expect( new URL( link.href ).searchParams.get( 'anchor' ) ).toBe( 'check-page-availability' );

	// eslint-disable-next-line testing-library/prefer-user-event -- Match the synchronous control tests in this project.
	fireEvent.click( link );
	expect( recordBoostEvent ).toHaveBeenCalledWith( 'lcp_learn_more', {
		error_type: 'load-failed',
	} );
} );

test( 'shows the HTTP error message with the returned status code', () => {
	renderPageError( { type: 'http-error', meta: { code: 500 } } );

	const row = screen.getByRole( 'listitem' );
	expect(
		within( screen.getByRole( 'list' ) ).getByText(
			'Boost encountered an HTTP error when attempting to analyze this page. Please make sure it loads correctly in incognito mode, and try again.',
			{ exact: false }
		)
	).toBeTruthy();
	expect( within( row ).getByText( '500', { selector: 'strong' } ) ).toBeTruthy();
	const link = within( row ).getByRole< HTMLAnchorElement >( 'link', { name: /Learn more/ } );
	expect( new URL( link.href ).searchParams.get( 'anchor' ) ).toBe( 'http-error' );
} );
