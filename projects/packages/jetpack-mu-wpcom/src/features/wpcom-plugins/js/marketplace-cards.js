/**
 * Finishes each Marketplace card in core's plugin list table, on the tab and in search results, and its details modal.
 *
 * Core fills the bottom strip with WordPress.org stats and has no filter for it, so ours
 * arrives in a template in the description. Jetpack's plugin search hint swaps the strip
 * the same way.
 */
( function () {
	// Checkout takes any tab with an opener for a popup, whose Back only messages it instead of
	// leaving. A tab opened by another page, like the sites dashboard's WP Admin action, has one.
	window.opener = null;

	/**
	 * Replaces core's dependency notice, which has no filter, with one line under the description.
	 *
	 * @param {Element} card - The card.
	 * @param {string}  text - The line, with %s for the plugins' names.
	 */
	function replaceNotice( card, text ) {
		const notice = card.querySelector( '.plugin-dependencies' );
		const description = card.querySelector( '.column-description p' );
		if ( ! notice || ! description ) {
			return;
		}

		// WordPress.org names often end in a tagline, as in "Sensei LMS – Online Courses".
		const names = Array.from( notice.querySelectorAll( '.plugin-dependency' ), dependency => {
			const name = dependency
				.querySelector( '.plugin-dependency-name' )
				.textContent.split( /\s[–—-]\s|:\s/ )[ 0 ]
				.trim();

			// Core's More Details link, which it leaves out for a plugin it has no details for.
			const link = dependency.querySelector( 'a.open-plugin-details-modal' );
			if ( ! link ) {
				return name;
			}
			link.textContent = name;
			return link;
		} );

		const line = document.createElement( 'p' );
		line.className = 'wpcom-marketplace-card__needs';
		const [ before, after = '' ] = text.split( '%s' );
		line.append(
			before,
			...names.flatMap( ( name, i ) => ( i ? [ ', ', name ] : [ name ] ) ),
			after
		);
		description.after( line );
		notice.remove();
	}

	/**
	 * Swaps in every strip still waiting in a template, and tags its card.
	 */
	function finishCards() {
		document
			.querySelectorAll( '#plugin-filter template.wpcom-marketplace-strip' )
			.forEach( function ( template ) {
				const card = template.closest( '.plugin-card' );
				const strip = card && card.querySelector( '.plugin-card-bottom' );

				if ( strip ) {
					strip.replaceChildren( template.content.cloneNode( true ) );

					if ( template.dataset.needs ) {
						replaceNotice( card, template.dataset.needs );
					}

					// What the tab's Tracks and kept details modals read off a card.
					card.classList.add( 'wpcom-marketplace-card' );
					Object.assign( card.dataset, template.dataset );
					// Not a dependency's details link, which is about another plugin.
					card.querySelectorAll( 'a.open-plugin-details-modal' ).forEach( function ( link ) {
						if ( ! link.closest( '.plugin-dependencies, .wpcom-marketplace-card__needs' ) ) {
							link.dataset.wpcomMarketplaceTrack = 'details';
						}
					} );
				}
				template.remove();
			} );
	}

	/**
	 * Fills a Marketplace product's details modal footer, which core leaves empty, from its template.
	 */
	function finishDetails() {
		const template = document.getElementById( 'wpcom-marketplace-details-footer' );
		const footer = document.getElementById( 'plugin-information-footer' );

		if ( template && footer ) {
			footer.replaceChildren( template.content.cloneNode( true ) );
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		finishDetails();

		const results = document.getElementById( 'plugin-filter' );
		if ( ! results ) {
			return;
		}

		finishCards();

		// Core's live search empties #plugin-filter and appends the new results to it.
		new MutationObserver( finishCards ).observe( results, { childList: true, subtree: true } );
	} );
} )();
