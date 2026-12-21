import { useProductCheckoutWorkflow } from '@automattic/jetpack-connection';
import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useDispatch } from '@wordpress/data';
import { useCallback, useState } from 'react';
import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import { getModuleActivationMessage } from '../../utils/module-benefit-messages';
import { setPendingSuccessNotice } from '../../utils/pending-notice';
import { reloadPage } from '../../utils/reload-page';
import { requestModuleSwitch } from '../module-switch';
import { getMyJetpackWindowInitialState } from '../utils/get-my-jetpack-window-state';
import useActivateSearchFreeProduct from './use-activate-search-free-product';

/**
 * Grant the free Search product, then switch the module on and reload so every surface reads the new plan.
 *
 * Not product activation: that installs the standalone plugin beside Jetpack (JETPACK-4356).
 *
 * @return {{start: Function, isBusy: boolean}} The handler, and whether the grant or the switch is running.
 */
export default function useStartSearchForFree() {
	const { isUserConnected } = useMyJetpackConnection();
	const { myJetpackUrl, siteSuffix } = getMyJetpackWindowInitialState();
	const { run: runFreeCheckout } = useProductCheckoutWorkflow( {
		from: 'my-jetpack',
		productSlug: 'jetpack_search_free',
		redirectUrl: myJetpackUrl,
		connectAfterCheckout: ! isUserConnected,
		siteSuffix,
	} );
	const { run, isPending } = useActivateSearchFreeProduct( { sendToCheckout: runFreeCheckout } );
	const { updateJetpackModuleStatus } = useDispatch( modulesStore );
	// Never cleared: the page reloads once the switch answers.
	const [ isSwitching, setIsSwitching ] = useState( false );

	const start = useCallback( () => {
		run( {
			onSuccess: async () => {
				setIsSwitching( true );
				const switched = await requestModuleSwitch( updateJetpackModuleStatus, 'search', true );
				if ( switched ) {
					setPendingSuccessNotice( getModuleActivationMessage( 'search', 'Search' ) );
				}
				reloadPage();
			},
		} );
	}, [ run, updateJetpackModuleStatus ] );

	return { start, isBusy: isPending || isSwitching };
}
