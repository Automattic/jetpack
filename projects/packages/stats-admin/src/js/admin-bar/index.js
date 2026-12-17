import { parseVisits } from './visits';
import './style.scss';

// The sparkline's drawing units; CSS sets its size on the page.
const WIDTH = 88;
const HEIGHT = 20;
const STROKE_WIDTH = 1.5;
const CACHE_TTL = 5 * 60 * 1000;
// Premium Analytics' Traffic summary fires it after saving a chart type.
const CHART_TYPE_CHANGE_EVENT = 'jetpack-stats-chart-type-change';

/**
 * Fetch daily views and visitors, reusing a copy from the last few minutes so moving between pages doesn't refetch.
 *
 * @param {string} url   - The visits endpoint, with its query string.
 * @param {string} nonce - The REST API nonce.
 * @param {number} days  - How many days to return.
 * @return {Promise<{views: number[], visitors: number[]}>} Daily values, oldest first.
 */
async function fetchVisits( url, nonce, days ) {
	const cacheKey = `jetpack-stats-admin-bar:${ url }`;
	try {
		const cached = JSON.parse( window.sessionStorage.getItem( cacheKey ) );
		if ( cached && Date.now() - cached.time < CACHE_TTL ) {
			return cached.visits;
		}
	} catch {
		// Storage can be unavailable or hold something unreadable; fetch instead.
	}

	const response = await fetch( url, {
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': nonce },
	} );
	if ( ! response.ok ) {
		const body = await response.json().catch( () => null );
		throw new Error( body?.code ?? `HTTP ${ response.status }` );
	}

	const visits = parseVisits( await response.json(), days );
	try {
		window.sessionStorage.setItem( cacheKey, JSON.stringify( { time: Date.now(), visits } ) );
	} catch {
		// Without storage the next page fetches again.
	}
	return visits;
}

/**
 * Make a number formatter for the page's language, falling back to the browser's when the page's isn't valid.
 *
 * @param {object} options - Intl.NumberFormat options.
 * @return {Function} The formatter.
 */
function numberFormatter( options ) {
	try {
		return new Intl.NumberFormat( document.documentElement.lang || undefined, options ).format;
	} catch {
		return new Intl.NumberFormat( undefined, options ).format;
	}
}

/**
 * Build the path of a monotone cubic curve through evenly spaced points, so it never overshoots them.
 *
 * @param {number[]} ys - The y of each point.
 * @param {number}   h  - The horizontal distance between points.
 * @return {string} The path data.
 */
function monotonePath( ys, h ) {
	const n = ys.length;
	const secants = ys.slice( 1 ).map( ( y, i ) => ( y - ys[ i ] ) / h );
	const tangents = ys.map( ( _, i ) => {
		if ( i === 0 || i === n - 1 ) {
			return 0;
		}
		const [ s0, s1 ] = [ secants[ i - 1 ], secants[ i ] ];
		return (
			( Math.sign( s0 ) + Math.sign( s1 ) ) *
				Math.min( Math.abs( s0 ), Math.abs( s1 ), Math.abs( s0 + s1 ) / 4 ) || 0
		);
	} );
	tangents[ 0 ] = ( 3 * secants[ 0 ] - tangents[ 1 ] ) / 2;
	tangents[ n - 1 ] = ( 3 * secants[ n - 2 ] - tangents[ n - 2 ] ) / 2;

	const round = value => Math.round( value * 100 ) / 100;
	let d = `M0,${ round( ys[ 0 ] ) }`;
	for ( let i = 1; i < n; i++ ) {
		const x0 = ( i - 1 ) * h;
		d += `C${ round( x0 + h / 3 ) },${ round( ys[ i - 1 ] + ( tangents[ i - 1 ] * h ) / 3 ) },${ round(
			x0 + ( 2 * h ) / 3
		) },${ round( ys[ i ] - ( tangents[ i ] * h ) / 3 ) },${ round( x0 + h ) },${ round( ys[ i ] ) }`;
	}
	return d;
}

/**
 * Draw a sparkline: a line with a fading fill under it, in the text color, stretched to fit.
 *
 * @param {HTMLElement} el         - Where the sparkline renders.
 * @param {number[]}    values     - Daily values, oldest first.
 * @param {string}      gradientId - A page-unique ID for its fill.
 */
function drawSparkline( el, values, gradientId ) {
	const min = Math.min( ...values );
	const range = Math.max( ...values ) - min || 1;
	const inset = STROKE_WIDTH / 2;
	const ys = values.map(
		value => inset + ( 1 - ( value - min ) / range ) * ( HEIGHT - STROKE_WIDTH )
	);
	const line = monotonePath( ys, WIDTH / ( values.length - 1 ) );

	el.innerHTML = `<svg width="100%" height="100%" viewBox="0 0 ${ WIDTH } ${ HEIGHT }" preserveAspectRatio="none" focusable="false">
		<defs><linearGradient id="${ gradientId }" x1="0" y1="0" x2="0" y2="1">
			<stop offset="0" stop-color="currentColor" stop-opacity="0.5"/>
			<stop offset="1" stop-color="currentColor" stop-opacity="0"/>
		</linearGradient></defs>
		<path d="${ line }L${ WIDTH },${ HEIGHT }L0,${ HEIGHT }Z" fill="url(#${ gradientId })"/>
		<path d="${ line }" fill="none" stroke="currentColor" stroke-width="${ STROKE_WIDTH }" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
	</svg>`;
}

/**
 * Draw daily values as a row of bars, scaled to the busiest day.
 *
 * @param {HTMLElement} el        - The bars container.
 * @param {number[]}    values    - Daily values, oldest first.
 * @param {string}      className - The class each bar gets.
 */
function drawBars( el, values, className ) {
	const max = Math.max( ...values, 1 );
	el.replaceChildren(
		...values.map( ( value, index ) => {
			const bar = document.createElement( 'span' );
			bar.className = className;
			bar.style.blockSize = `${ Math.max( ( value / max ) * 100, 4 ) }%`;
			bar.style.setProperty( '--jp-stats-bar-index', index );
			return bar;
		} )
	);
}

/**
 * The browser storage key the Stats traffic chart saves its chart type under, per site.
 *
 * @param {number} blogId - The WordPress.com blog ID.
 * @return {string} The key.
 */
function chartTypeKey( blogId ) {
	return `jetpack_stats_chart_type_${ blogId }`;
}

/**
 * The chart type the viewer last picked on this site's Stats traffic chart, which defaults to bars.
 *
 * @param {number} blogId - The WordPress.com blog ID the choice is saved under.
 * @return {string} 'bar' or 'line'.
 */
function readChartType( blogId ) {
	try {
		return window.localStorage.getItem( chartTypeKey( blogId ) ) === 'line' ? 'line' : 'bar';
	} catch {
		return 'bar';
	}
}

/**
 * Fill in the toolbar chart and the hover panel from the visits the host supplied, or fetch them.
 */
function init() {
	const chartEl = document.getElementById( 'jetpack-stats-admin-bar-chart' );
	const panelEl = document.getElementById( 'jetpack-stats-admin-bar-panel' );
	const { restUrl, nonce, days, visits, blogId } = window.jetpackStatsAdminBar ?? {};

	if ( ! chartEl || ! panelEl ) {
		return;
	}

	// The node has no child nodes, so core leaves these out; its admin-bar.js then keeps aria-expanded in sync.
	const linkEl = chartEl.closest( 'a' );
	linkEl.setAttribute( 'aria-haspopup', 'true' );
	linkEl.setAttribute( 'aria-expanded', 'false' );

	const loadVisits = () => {
		if ( visits ) {
			return Promise.resolve( visits );
		}
		return restUrl
			? fetchVisits( restUrl, nonce, days )
			: Promise.reject( new Error( 'The host supplied no valid visits.' ) );
	};

	loadVisits()
		.then( ( { views, visitors } ) => {
			// Shortened like Stats does: 999, then 1K, 1.2K, 13.8M.
			const formatCompact = numberFormatter( { notation: 'compact', maximumFractionDigits: 1 } );
			const format = numberFormatter();
			const sum = values => values.reduce( ( total, value ) => total + value, 0 );
			const showMetric = ( name, values ) => {
				const el = panelEl.querySelector( `[data-metric="${ name }"]` );
				const total = sum( values );
				el.textContent = formatCompact( total );
				el.title = format( total );
			};

			const panelChartEl = panelEl.querySelector( '.jp-stats-admin-bar-panel__bars' );
			const drawCharts = () => {
				const isLine = readChartType( blogId ) === 'line';
				chartEl.classList.toggle( 'is-bars', ! isLine );
				panelChartEl.classList.toggle( 'is-line', isLine );
				if ( isLine ) {
					drawSparkline( chartEl, views, 'jp-stats-admin-bar-fill' );
					drawSparkline( panelChartEl, views, 'jp-stats-admin-bar-panel-fill' );
				} else {
					drawBars( chartEl, views, 'jp-stats-admin-bar-chart__bar' );
					drawBars( panelChartEl, views, 'jp-stats-admin-bar-panel__bar' );
				}
			};
			drawCharts();
			// Follow a switch on the Stats page in this window, or in another tab.
			window.addEventListener( CHART_TYPE_CHANGE_EVENT, drawCharts );
			window.addEventListener( 'storage', event => {
				// A null key means another tab cleared storage.
				if ( event.key === null || event.key === chartTypeKey( blogId ) ) {
					drawCharts();
				}
			} );
			// The visible label stands in while loading and after a failure.
			linkEl.querySelector( '.jp-stats-admin-bar-label' ).classList.add( 'screen-reader-text' );
			showMetric( 'views', views );
			showMetric( 'visitors', visitors );
		} )
		.catch( error => {
			// eslint-disable-next-line no-console
			console.warn( 'Jetpack Stats admin bar:', error );
			panelEl.querySelector( '.jp-stats-admin-bar-panel__bars' ).hidden = true;
			panelEl.querySelector( '.jp-stats-admin-bar-panel__metrics' ).hidden = true;
			panelEl.querySelector( '.jp-stats-admin-bar-panel__error' ).hidden = false;
		} );
}

// Themes without wp_body_open get the admin bar printed after footer scripts, so wait for it.
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', init );
} else {
	init();
}
