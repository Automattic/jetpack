import { useEffect, useSyncExternalStore } from 'react';

const LOADER_URL = 'https://www.gstatic.com/charts/loader.js';
const MAX_RETRIES = 3;
const RETRY_DELAY_MS = 1000;

// react-google-charts never retries a failed script tag and waits on it forever, and it never renders
// `errorElement` for one, so the page moves every map to a URL no failed tag holds.
let pageAttempt = 0;
const listeners = new Set< () => void >();
const watchedScripts = new WeakSet< HTMLScriptElement >();

const getLoaderUrl = ( attempt: number ) =>
	attempt === 0 ? LOADER_URL : `${ LOADER_URL }?retry=${ attempt }`;

const subscribe = ( listener: () => void ) => {
	listeners.add( listener );
	return () => listeners.delete( listener );
};

const getAttempt = () => pageAttempt;

const retry = ( failedAttempt: number ) => {
	// Another bundle's copy of the loader may have run since; loading it again would run it twice.
	if (
		failedAttempt !== pageAttempt ||
		pageAttempt >= MAX_RETRIES ||
		( window as { google?: { charts?: unknown } } ).google?.charts
	) {
		return;
	}
	pageAttempt++;
	listeners.forEach( listener => listener() );
};

const watchLoaderScript = ( attempt: number ) => {
	const script = document.querySelector< HTMLScriptElement >(
		`script[src="${ getLoaderUrl( attempt ) }"]`
	);
	if ( ! script || watchedScripts.has( script ) ) {
		return;
	}
	watchedScripts.add( script );
	script.addEventListener( 'error', () =>
		setTimeout( () => retry( attempt ), RETRY_DELAY_MS * ( attempt + 1 ) )
	);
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

	return { attempt, loaderUrl: getLoaderUrl( attempt ) };
}
