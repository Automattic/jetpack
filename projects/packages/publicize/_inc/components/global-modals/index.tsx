import { useSelect } from '@wordpress/data';
import { lazy, Suspense } from 'react';
import { store as socialStore } from '../../social-store';
import { UnifiedModal } from '../unified-modal';

const ManageConnectionsModal = lazy( () =>
	import( '../manage-connections-modal' ).then( module => ( {
		default: module.ThemedConnectionsModal,
	} ) )
);

export const GlobalModals = () => {
	const isConnectionsModalOpen = useSelect(
		select => select( socialStore ).isConnectionsModalOpen(),
		[]
	);

	return (
		<>
			<UnifiedModal />
			{ isConnectionsModalOpen && (
				<Suspense fallback={ null }>
					<ManageConnectionsModal />
				</Suspense>
			) }
		</>
	);
};
