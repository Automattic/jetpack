import { useSelect } from '@wordpress/data';
import { lazy, Suspense } from 'react';
import { store as socialStore } from '../../social-store';

const ThemedUnifiedModal = lazy( () => import( './themed-unified-modal' ) );

/**
 * Unified Modal for Social UI
 *
 * @return - React element
 */
export function UnifiedModal() {
	const shouldModalBeOpen = useSelect( select => select( socialStore ).isUnifiedModalOpen(), [] );

	if ( ! shouldModalBeOpen ) {
		return null;
	}

	return (
		<Suspense fallback={ null }>
			<ThemedUnifiedModal />
		</Suspense>
	);
}
