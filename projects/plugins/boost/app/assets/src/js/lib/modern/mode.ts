/**
 * Runtime boundary between this webpack app and the wp-build chassis it mounts into.
 */

import {
	SETTINGS_SLOT_ID,
	SUBPAGE_SLOT_ID,
	TOP_NOTICE_SLOT_ID,
} from '../../../../../../_inc/runtime-contract';

export const MODERN_ROOT_ID = 'jetpack-boost-dashboard-wp-admin-app';

export type ModernSlots = {
	settings: HTMLElement;
	subpage: HTMLElement;
	topNotice: HTMLElement;
};

/**
 * Find the chassis slots, if they are already rendered.
 *
 * @param doc - Document to inspect.
 * @return The slots, or null while any is missing.
 */
function findSlots( doc: Document ): ModernSlots | null {
	const settings = doc.getElementById( SETTINGS_SLOT_ID );
	const subpage = doc.getElementById( SUBPAGE_SLOT_ID );
	const topNotice = doc.getElementById( TOP_NOTICE_SLOT_ID );

	return settings && subpage && topNotice ? { settings, subpage, topNotice } : null;
}

/**
 * Resolve once the chassis has created its slots.
 *
 * This app can boot before the chassis renders, so the modern mount waits rather
 * than assuming the slots exist. There is deliberately no timeout: without a
 * chassis there is no dashboard to render into either.
 *
 * @param doc - Document to observe.
 * @return The slots.
 */
export function waitForSlots( doc: Document = document ): Promise< ModernSlots > {
	const present = findSlots( doc );
	if ( present ) {
		return Promise.resolve( present );
	}

	return new Promise( resolve => {
		const observer = new MutationObserver( () => {
			const slots = findSlots( doc );
			if ( slots ) {
				observer.disconnect();
				resolve( slots );
			}
		} );

		observer.observe( doc.body, { childList: true, subtree: true } );
	} );
}
