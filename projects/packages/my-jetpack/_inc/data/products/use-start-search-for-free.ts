import { useProductCheckoutWorkflow } from '@automattic/jetpack-connection';
import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { useCallback } from 'react';
import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import { getModuleActivationMessage } from '../../utils/module-benefit-messages';
import { setPendingInfoNotice, setPendingSuccessNotice } from '../../utils/pending-notice';
import { reloadPage } from '../../utils/reload-page';
import { PRODUCT_SLUGS } from '../constants';
import { requestModuleSwitch } from '../module-switch';
import {
	clearRequestedSwitch,
	setRequestedSwitch,
	useRequestedSwitch,
} from '../requested-switch-state';
import { getMyJetpackWindowInitialState } from '../utils/get-my-jetpack-window-state';
import useActivateSearchFreeProduct from './use-activate-search-free-product';
import useProduct from './use-product';

// Shared, so the row and the details window agree, and closing one mid-grant leaves the other busy.
export const START_SEARCH_FREE_KEY = 'product:search-free';

/**
 * Grant the free Search product, then switch the module on and reload so every surface reads the new plan.
 *
 * Not product activation: that installs the standalone plugin beside Jetpack (JETPACK-4356).
 *
 * @return {{start: Function, isBusy: boolean}} The handler, and whether the grant, the switch or the fallback checkout is under way.
 */
export default function useStartSearchForFree() {
	const { isUserConnected } = useMyJetpackConnection();
	const { myJetpackUrl, siteSuffix } = getMyJetpackWindowInitialState();
	const { detail } = useProduct( PRODUCT_SLUGS.SEARCH );
	const { run: runFreeCheckout, hasCheckoutStarted } = useProductCheckoutWorkflow( {
		from: 'my-jetpack',
		productSlug: detail?.pricingForUi?.wpcomFreeProductSlug,
		// Back to Features, where Search is then a switch to turn on.
		redirectUrl: `${ myJetpackUrl }#/features`,
		connectAfterCheckout: ! isUserConnected,
		siteSuffix,
	} );
	const { run } = useActivateSearchFreeProduct( { sendToCheckout: runFreeCheckout } );
	const { updateJetpackModuleStatus } = useDispatch( modulesStore );
	const isStarting = useRequestedSwitch( START_SEARCH_FREE_KEY ) !== null;

	const start = useCallback( () => {
		const token = setRequestedSwitch( START_SEARCH_FREE_KEY, true );
		run( {
			// Stays busy: the page reloads once the switch answers.
			onSuccess: async () => {
				const switched = await requestModuleSwitch( updateJetpackModuleStatus, 'search', true );
				if ( switched ) {
					setPendingSuccessNotice(
						getModuleActivationMessage( 'search', __( 'Search', 'jetpack-my-jetpack' ) )
					);
				} else {
					// The site can still hold its old plan, and the row then comes back locked.
					setPendingInfoNotice(
						__(
							'Your site now has Jetpack Search Free, but it isn’t switched on yet. Check back in a few minutes.',
							'jetpack-my-jetpack'
						)
					);
				}
				reloadPage();
			},
			onError: () => clearRequestedSwitch( START_SEARCH_FREE_KEY, token ),
		} );
	}, [ run, updateJetpackModuleStatus ] );

	return { start, isBusy: isStarting || hasCheckoutStarted };
}
