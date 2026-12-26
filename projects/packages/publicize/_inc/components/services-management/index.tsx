import { ThemeProvider } from '@automattic/jetpack-components';
import { useSelect } from '@wordpress/data';
import { Tooltip } from '@wordpress/ui';
import { store } from '../../social-store';
import { ManageConnectionsModal } from '../manage-connections-modal';
import { ServicesList } from '../services/services-list';

/**
 * Every social network with its accounts, directly on a page. A dialog opens only to confirm a new account.
 *
 * @return The list.
 */
export default function ServicesManagement() {
	const isConfirming = useSelect( select => Boolean( select( store ).getKeyringResult()?.ID ), [] );

	return (
		<Tooltip.Provider delay={ 0 }>
			<ServicesList />
			<ThemeProvider targetDom={ document.body }>
				{ isConfirming ? <ManageConnectionsModal /> : null }
			</ThemeProvider>
		</Tooltip.Provider>
	);
}
