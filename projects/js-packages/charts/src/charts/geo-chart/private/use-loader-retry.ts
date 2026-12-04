import { useEffect, useSyncExternalStore } from 'react';

const LOADER_URL = 'https://www.gstatic.com/charts/loader.js';
const MAX_RETRIES = 3;
const RETRY_DELAY_MS = 1000;

// react-google-charts never retries a failed script tag and waits on it forever, and it never renders
// `errorElement` for one, so the page moves every map to a URL no failed tag holds.
let pageAttempt = 0;
let handledAttempt = -1;
let retriesLeft = MAX_RETRIES;
let isStalled = false;
const listeners = new Set< () => void >();

const getLoaderUrl = ( attempt: number ) =>
	attempt === 0 ? LOADER_URL : `${ LOADER_URL }?retry=${ attempt }`;

const subscribe = ( listener: () => void ) => {
	listeners.add( listener );
	return () => listeners.delete( listener );
};

const getAttempt = () => pageAttempt;

const advance = () => {
	pageAttempt++;
	listeners.forEach( listener => listener() );
};

// Once the retries run out, a new map, the browser coming back online, or the tab returning starts a new round.
const startNewRound = () => {
	if ( ! isStalled || document.visibilityState === 'hidden' ) {
		return;
	}
	isStalled = false;
	retriesLeft = MAX_RETRIES;
	window.removeEventListener( 'online', startNewRound );
	document.removeEventListener( 'visibilitychange', startNewRound );
	advance();
};

const handleLoaderError = ( attempt: number ) => {
	// Another bundle's copy of the loader may have run since; loading it again would run it twice.
	if (
		attempt !== pageAttempt ||
		attempt === handledAttempt ||
		( window as { google?: { charts?: unknown } } ).google?.charts
	) {
		return;
	}
	handledAttempt = attempt;

	if ( retriesLeft === 0 ) {
		isStalled = true;
		window.addEventListener( 'online', startNewRound );
		document.addEventListener( 'visibilitychange', startNewRound );
		return;
	}
	retriesLeft--;
	setTimeout( advance, RETRY_DELAY_MS * ( MAX_RETRIES - retriesLeft ) );
};

const watchLoaderScript = ( attempt: number ) => {
	document
		.querySelector( `script[src="${ getLoaderUrl( attempt ) }"]` )
		?.addEventListener( 'error', () => handleLoaderError( attempt ) );
};

/**
 * Retries Google's chart loader script for every map on the page after it fails to load.
 *
 * @return The attempt, to remount the chart with, and the loader URL for it.
 */
export function useLoaderRetry() {
	const attempt = useSyncExternalStore( subscribe, getAttempt, getAttempt );

	// Runs after the chart's own effect has added the script tag for this URL.
	useEffect( () => watchLoaderScript( attempt ), [ attempt ] );

	useEffect( startNewRound, [] );

	return { attempt, loaderUrl: getLoaderUrl( attempt ) };
}
