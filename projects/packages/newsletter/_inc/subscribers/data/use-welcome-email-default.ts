import { useQuery } from '@tanstack/react-query';
import { fetchWelcomeEmailDefault } from './api';
import type { WelcomeEmailDefault } from './types';

/**
 * Whether adding subscribers sends a welcome email by default on this site, and why. The Subscribers
 * page warms this on load, and the modal reuses that result instead of fetching again.
 *
 * @param enabled - Whether the query should run (modal open).
 * @return React-Query result.
 */
export function useWelcomeEmailDefault( enabled: boolean ) {
	return useQuery< WelcomeEmailDefault, Error >( {
		queryKey: [ 'welcome-email-default' ],
		queryFn: fetchWelcomeEmailDefault,
		enabled,
		staleTime: Infinity,
		// A failure hides the checkbox and leaves WP.com's default in charge; retrying won't help.
		retry: false,
		retryOnMount: false,
	} );
}
