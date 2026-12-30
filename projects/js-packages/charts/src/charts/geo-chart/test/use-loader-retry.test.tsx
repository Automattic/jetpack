import type { GeoChartUnresponsive as GeoChartComponent } from '../geo-chart';
import type { useLoaderRetry as UseLoaderRetry } from '../private/use-loader-retry';
import type * as TestingLibrary from '@testing-library/react';

const LOADER_URL = 'https://www.gstatic.com/charts/loader.js';

let useLoaderRetry: typeof UseLoaderRetry;
let GeoChart: typeof GeoChartComponent;
let render: typeof TestingLibrary.render;
let renderHook: typeof TestingLibrary.renderHook;
let act: typeof TestingLibrary.act;
let cleanup: typeof TestingLibrary.cleanup;

/* eslint-disable testing-library/no-node-access -- The loader is a script tag in <head>, which no query reaches. */
const findLoaderScript = ( url: string ) => document.querySelector( `script[src="${ url }"]` );

const addLoaderScript = ( url: string ) => {
	if ( ! findLoaderScript( url ) ) {
		const script = document.createElement( 'script' );
		script.src = url;
		document.head.append( script );
	}
};
/* eslint-enable testing-library/no-node-access */

// Stands in for react-google-charts, which adds or reuses the tag before the hook's effect runs.
const renderMap = () =>
	renderHook( () => {
		const result = useLoaderRetry();
		addLoaderScript( result.loaderUrl );
		return result;
	} );

const failLoader = ( url: string ) =>
	act( () => {
		findLoaderScript( url ).dispatchEvent( new Event( 'error' ) );
		jest.runAllTimers();
	} );

describe( 'useLoaderRetry', () => {
	beforeEach( async () => {
		jest.useFakeTimers();
		// Fresh page state each test, since the attempt is shared by every map on the page.
		jest.resetModules();
		( { render, renderHook, act, cleanup } = await import( '@testing-library/react/pure' ) );
		( { useLoaderRetry } = await import( '../private/use-loader-retry' ) );
		( { GeoChartUnresponsive: GeoChart } = await import( '../geo-chart' ) );
	} );

	afterEach( () => {
		cleanup();
		jest.useRealTimers();
		document.head.replaceChildren();
		delete ( window as { google?: unknown } ).google;
	} );

	it( 'loads a fresh loader script for the GeoChart after a load error', () => {
		render( <GeoChart data={ [ [ 'Country', 'Value' ] ] } width={ 400 } height={ 200 } /> );

		failLoader( LOADER_URL );

		expect( findLoaderScript( `${ LOADER_URL }?retry=1` ) ).toBeInTheDocument();
		expect( console ).toHaveErrored();
	} );

	it( 'moves every map, including one mounted later, to a fresh loader URL after a load error', () => {
		const { result: first } = renderMap();
		const { result: second } = renderMap();

		failLoader( LOADER_URL );

		const { result: later } = renderMap();
		for ( const result of [ first, second, later ] ) {
			expect( result.current ).toEqual( { attempt: 1, loaderUrl: `${ LOADER_URL }?retry=1` } );
		}
	} );

	it.each( [
		[ 'another map mounts', () => renderMap() ],
		[ 'the browser comes back online', () => window.dispatchEvent( new Event( 'online' ) ) ],
		[ 'the tab becomes visible', () => document.dispatchEvent( new Event( 'visibilitychange' ) ) ],
	] )( 'stops after three retries, and starts a new round once %s', ( _, trigger ) => {
		const { result } = renderMap();

		for ( let i = 0; i < 5; i++ ) {
			failLoader( result.current.loaderUrl );
		}
		expect( result.current.attempt ).toBe( 3 );

		act( () => void trigger() );
		act( () => void trigger() );
		expect( result.current.attempt ).toBe( 4 );
	} );

	it( 'retries even when another copy of the loader already defined google.charts', () => {
		const { result } = renderMap();
		( window as { google?: unknown } ).google = { charts: {} };

		failLoader( LOADER_URL );

		expect( result.current.attempt ).toBe( 1 );
	} );
} );
