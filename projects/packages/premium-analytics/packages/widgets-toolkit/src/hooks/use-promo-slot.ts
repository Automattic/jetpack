import {
	DASHBOARD_PREFERENCES_SCOPE,
	getPromosForPlacement,
	isFinalClose,
	isPromoDismissed,
	pickPromo,
	type Promo,
	type PromoDismissal,
	type PromoPlacement,
} from '@jetpack-premium-analytics/data';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
import { useCallback, useSyncExternalStore } from 'react';

const PREFERENCES_KEY = 'dismissedPromos';

type DismissedPromos = Record< string, PromoDismissal >;

type PreferencesActions = {
	set: ( scope: string, key: string, value: DismissedPromos ) => Promise< void > | void;
};

const EMPTY: DismissedPromos = {};

/**
 * The slot a promo occupies: a placement, and for a `section-footer` promo the section it attaches
 * to, so one section's footer promo does not stand in for another's.
 *
 * @param placement - Where the promo renders.
 * @param target    - The section a `section-footer` promo attaches to.
 * @return The slot key.
 */
export function promoSlotKey( placement: PromoPlacement, target?: string | null ): string {
	return target ? `${ placement }:${ target }` : placement;
}

// Keyed by slot, not slug: marking the closed promo dismissed would make the picker return the next one under the reader's cursor. The next load picks it instead.
const closedSlots = new Set< string >();
const listeners = new Set< () => void >();

const subscribe = ( listener: () => void ) => {
	listeners.add( listener );
	return () => listeners.delete( listener );
};

/**
 * Forget the slots closed this load. Test-only.
 */
export function resetPromoDismissalForTesting() {
	closedSlots.clear();
	listeners.forEach( listener => listener() );
}

const useIsSlotClosed = ( slotKey: string ) =>
	useSyncExternalStore( subscribe, () => closedSlots.has( slotKey ) );

const useStoredDismissals = (): DismissedPromos =>
	useSelect( select => {
		const value = (
			select( preferencesStore ) as unknown as {
				get: ( scope: string, key: string ) => unknown;
			}
		 ).get( DASHBOARD_PREFERENCES_SCOPE, PREFERENCES_KEY );

		return value && typeof value === 'object' && ! Array.isArray( value )
			? ( value as DismissedPromos )
			: EMPTY;
	}, [] );

/**
 * The promo a placement should mount, if any.
 *
 * @param placement - Where the promo renders.
 * @param target    - The section slug a section-footer promo belongs to.
 * @return The promo, or null when none is registered, all are dismissed, or one was closed this load.
 */
export function usePromoSlot( placement: PromoPlacement, target?: string ): Promo | null {
	const isClosed = useIsSlotClosed( promoSlotKey( placement, target ) );
	const dismissed = useStoredDismissals();

	if ( isClosed ) {
		return null;
	}

	return pickPromo( getPromosForPlacement( placement, target ), dismissed, Date.now() );
}

/**
 * One promo's dismissal state. A first close snoozes it, a second is final.
 *
 * @param promo - The promo the card shows.
 * @return `isDismissed` includes the per-load latch on this promo's placement and target, not only a stored dismissal. `willBeFinal` is whether the next close is final. `dismiss` closes the promo.
 */
export function usePromoDismissal( promo: Promo ): {
	isDismissed: boolean;
	willBeFinal: boolean;
	dismiss: () => void;
} {
	const { slug, placement, target, snooze_days: snoozeDays } = promo;
	const slotKey = promoSlotKey( placement, target );
	const isClosed = useIsSlotClosed( slotKey );
	const dismissed = useStoredDismissals();
	const { set } = useDispatch( preferencesStore ) as unknown as PreferencesActions;

	const dismiss = useCallback( () => {
		closedSlots.add( slotKey );
		listeners.forEach( listener => listener() );

		const count = ( dismissed[ slug ]?.count ?? 0 ) + 1;

		void set( DASHBOARD_PREFERENCES_SCOPE, PREFERENCES_KEY, {
			...dismissed,
			[ slug ]: {
				count,
				at: new Date().toISOString(),
				final: isFinalClose( count, snoozeDays ),
			},
		} );
	}, [ slotKey, slug, snoozeDays, dismissed, set ] );

	return {
		isDismissed: isClosed || isPromoDismissed( dismissed[ slug ], snoozeDays, Date.now() ),
		willBeFinal: isFinalClose( ( dismissed[ slug ]?.count ?? 0 ) + 1, snoozeDays ),
		dismiss,
	};
}
