import { useCallback } from '@wordpress/element';
import { useNavigate } from '@wordpress/route';

/**
 * Switch the Social dashboard to its Readers tab.
 *
 * @return Opens the tab.
 */
export default function useOpenEngagementTab(): () => void {
	const navigate = useNavigate();

	return useCallback( () => {
		navigate( { search: { tab: 'readers' } } as unknown as Parameters< typeof navigate >[ 0 ] );
	}, [ navigate ] );
}
