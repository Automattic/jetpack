import assert from 'node:assert/strict';
import { before, describe, it } from 'node:test';
import { JSDOM } from 'jsdom';

/**
 * A card as core's plugin list table prints it, needing Sensei LMS.
 *
 * @param slug  - Plugin slug.
 * @param strip - Our strip template's attributes, or '' for a WordPress.org card.
 * @return The card's markup.
 */
function card( slug: string, strip: string ) {
	const template = strip
		? `<template class="wpcom-marketplace-strip" data-plugin="${ slug }" ${ strip }><div class="price">$10</div></template>`
		: '';

	return `<div class="plugin-card plugin-card-${ slug }">
		<div class="plugin-card-top">
			<div class="name column-name"><h3><a class="thickbox open-plugin-details-modal" href="#${ slug }">${ slug }</a></h3></div>
			<div class="desc column-description"><p>About ${ slug }.${ template }</p></div>
			<div class="plugin-dependencies">
				<p class="plugin-dependencies-explainer-text"><strong>Additional plugins are required</strong></p>
				<div class="plugin-dependency"><span class="plugin-dependency-name">Sensei LMS – Online Courses</span> <a class="thickbox open-plugin-details-modal" href="#sensei-lms">More Details</a></div>
				<div class="plugin-dependency"><span class="plugin-dependency-name">unlisted</span></div>
			</div>
		</div>
		<div class="plugin-card-bottom"><div class="vers column-rating">Rating</div></div>
	</div>`;
}

const dom = new JSDOM( `<!doctype html><form id="plugin-filter"><div id="the-list">
	${ card( 'bookings', 'data-installed="false" data-needs="Comes with %s"' ) }
	${ card( 'nelio', 'data-installed="false"' ) }
	${ card( 'akismet', '' ) }
</div></form>
<div id="plugin-information-footer"></div>
<template id="wpcom-marketplace-details-footer"><a class="button" target="_parent">Purchase</a></template>` );
const { document } = dom.window;
const parsed = new Promise( resolve => document.addEventListener( 'DOMContentLoaded', resolve ) );

/**
 * The first element matching a selector.
 *
 * @param selector - CSS selector.
 * @return The element.
 */
function query( selector: string ) {
	return document.querySelector( selector ) as HTMLElement;
}

// A tab opened by another page.
const tab = { opener: {} };

describe( 'Marketplace cards', () => {
	before( async () => {
		// jsdom fires its own DOMContentLoaded too early for the script, so the page is loaded again once it is in.
		await parsed;
		Object.assign( globalThis, {
			document,
			MutationObserver: dom.window.MutationObserver,
			window: tab,
		} );
		await import( './marketplace-cards.js' );
		document.dispatchEvent( new dom.window.Event( 'DOMContentLoaded' ) );
	} );

	it( "drops the tab's opener, so checkout's Back leaves instead of messaging it", () => {
		assert.equal( tab.opener, null );
	} );

	it( 'swaps our strip into Marketplace cards and leaves WordPress.org cards alone', () => {
		const bookings = query( '.plugin-card-bookings' );

		assert.equal(
			bookings.querySelector( '.plugin-card-bottom' )?.innerHTML,
			'<div class="price">$10</div>'
		);
		assert.ok( bookings.classList.contains( 'wpcom-marketplace-card' ) );
		assert.equal( bookings.dataset.plugin, 'bookings' );
		assert.equal( bookings.dataset.installed, 'false' );
		assert.equal( bookings.querySelector( 'template' ), null );

		assert.ok( query( '.plugin-card-akismet .plugin-card-bottom .column-rating' ) );
		assert.ok( ! query( '.plugin-card-akismet' ).classList.contains( 'wpcom-marketplace-card' ) );
	} );

	it( "keeps a dependency's More Details link out of the card's own details clicks", () => {
		const [ own, dependency ] = query( '.plugin-card-nelio' ).querySelectorAll< HTMLElement >(
			'a.open-plugin-details-modal'
		);

		assert.equal( own.dataset.wpcomMarketplaceTrack, 'details' );
		assert.equal( dependency.dataset.wpcomMarketplaceTrack, undefined );
	} );

	it( "puts one line in place of core's dependency notice only on cards that carry it", () => {
		assert.equal(
			query( '.plugin-card-bookings .column-description' ).textContent,
			'About bookings.Comes with Sensei LMS, unlisted'
		);
		const link = query( '.wpcom-marketplace-card__needs a.thickbox.open-plugin-details-modal' );
		assert.equal( link.textContent, 'Sensei LMS' );
		assert.equal( link.getAttribute( 'href' ), '#sensei-lms' );
		assert.equal( link.dataset.wpcomMarketplaceTrack, undefined, "Not the card's own details." );
		assert.equal( query( '.plugin-card-bookings .plugin-dependencies' ), null );
		assert.ok( query( '.plugin-card-nelio .plugin-dependencies' ) );
	} );

	it( "fills a details modal's empty footer from its template", () => {
		assert.equal(
			query( '#plugin-information-footer' ).innerHTML,
			'<a class="button" target="_parent">Purchase</a>'
		);
	} );

	it( 'finishes the cards live search brings in', async () => {
		query( '#plugin-filter' ).innerHTML =
			`<div id="the-list">${ card( 'jobs', 'data-installed="true"' ) }</div>`;
		await new Promise( resolve => setTimeout( resolve ) );

		assert.ok( query( '.plugin-card-jobs' ).classList.contains( 'wpcom-marketplace-card' ) );
	} );
} );
