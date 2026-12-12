/**
 * Follows WordPress.com's install of a product, on the page checkout returns to once it is paid for.
 */

import {
	pollPlugins,
	pollTransfer,
	resumeUrl,
	type Deps,
	type Outcome,
} from './included-install.ts';

// Names the product on the page checkout returns to. Marketplace_Catalog::PURCHASED_PARAM in PHP.
export const PURCHASED_PARAM = 'wpcom-marketplace-purchased';

// As long as Calypso's thank-you page waits.
export const PURCHASE_POLL_LIMIT = 5 * 60 * 1000;

export type Purchased = {
	slug: string;
	// On Simple, the purchase moves the site to Atomic, and WordPress.com installs the product after.
	moving: boolean;
	blogId: number;
	activeUrl: string;
	installing: string;
};

/**
 * Waits for the move and the install a purchase started, then goes to the site's active plugins.
 *
 * @param purchased   - The product, from PHP.
 * @param deps        - Fetch, timers and strings.
 * @param page        - Leaves the page.
 * @param page.assign - Goes to a URL.
 * @param show        - Shows a line about the wait. `alert` once the wait has stopped.
 * @return Settles when the wait ends, or once WordPress.com's overlay has taken it over.
 */
export async function followPurchase(
	purchased: Purchased,
	deps: Deps,
	page: { assign: ( url: string ) => void },
	show: ( text: string, alert: boolean ) => void
): Promise< void > {
	const { slug } = purchased;
	let outcome: Outcome;

	if ( purchased.moving ) {
		// Its progress polls through the platform proxy, which survives the move.
		if ( deps.modal?.ownInitiate && purchased.blogId > 0 ) {
			deps.modal.start( {
				blogId: purchased.blogId,
				showModal: false,
				activating: deps.strings.progressTitle,
				// Nothing to start. With no transfer id, the overlay follows the first transfer it sees running.
				initiate: async () => ( {} ),
				// The overlay stays up until the browser has left the page.
				afterTransfer: () => {
					page.assign( resumeUrl( slug, deps, PURCHASED_PARAM ) );

					return new Promise< never >( () => undefined );
				},
			} );
			return;
		}

		show( deps.strings.transferring, false );
		outcome = await pollTransfer( slug, deps, PURCHASED_PARAM );
	} else {
		show( purchased.installing, false );
		outcome = await pollPlugins( slug, deps, { active: true, limit: PURCHASE_POLL_LIMIT } );
	}

	if ( outcome.kind === 'reload' ) {
		page.assign( purchased.activeUrl );
		return;
	}
	if ( outcome.kind === 'navigate' ) {
		page.assign( outcome.url );
		return;
	}

	// A retry would mean buying it again, so a move that failed is support's to finish.
	show( outcome.retry ? deps.strings.purchaseFailed : outcome.text, true );
}
