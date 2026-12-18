import useMyJetpackConnection from '../hooks/use-my-jetpack-connection';
import { QUERY_AI_USAGE_KEY, REST_API_AI_USAGE_ENDPOINT } from './constants';
import useSimpleQuery from './use-simple-query';
import { getMyJetpackWindowInitialState } from './utils/get-my-jetpack-window-state';

/** The parts of the `ai-assistant-feature` payload the meter reads. */
interface AiAssistantFeature {
	'current-tier'?: { value?: number; limit?: number } | null;
	'requests-count'?: number;
	'requests-limit'?: number;
	'usage-period'?: { 'requests-count'?: number; 'next-start'?: string } | null;
}

export interface AiUsage {
	/** Requests still available: of the one-time allowance on the free plan, of this period's on a tiered one. */
	available: number;
	limit: number;
	/** When a tiered plan's count starts over; null on the free plan, whose requests never renew. */
	resetsOn: string | null;
	isFree: boolean;
}

// Tier values as `usePlanType()` in shared-extension-utils reads them.
const TIER_FREE = 0;
const TIER_UNLIMITED = 1;

/**
 * The requests available and allowed, or null where there is nothing to meter: an unlimited plan or an unreadable payload.
 *
 * @param data - The `ai-assistant-feature` payload.
 * @return The usage, or null.
 */
function normalizeAiUsage( data: AiAssistantFeature | null | undefined ): AiUsage | null {
	const tier = data?.[ 'current-tier' ];
	if ( ! tier || typeof tier.value !== 'number' || tier.value === TIER_UNLIMITED ) {
		return null;
	}

	const isFree = tier.value === TIER_FREE;
	const period = data[ 'usage-period' ];
	const used = isFree ? data[ 'requests-count' ] : period?.[ 'requests-count' ];
	const limit = isFree ? data[ 'requests-limit' ] : tier.limit;

	if ( typeof used !== 'number' || typeof limit !== 'number' || limit <= 0 ) {
		return null;
	}

	return {
		available: Math.min( Math.max( 0, limit - used ), limit ),
		limit,
		resetsOn: ( ! isFree && period?.[ 'next-start' ] ) || null,
		isFree,
	};
}

/**
 * The site's Jetpack AI requests, fetched for a connected user where the Jetpack plugin runs and the host allows AI.
 *
 * @param options           - Options.
 * @param options.enabled   - Whether to fetch yet, on top of the checks above.
 * @param options.staleTime - How long, in ms, a cached answer counts as fresh.
 * @return The usage, or null while it loads, fails, or has nothing to meter.
 */
export default function useAiUsage( {
	enabled = true,
	staleTime,
}: { enabled?: boolean; staleTime?: number } = {} ): AiUsage | null {
	const { isSiteConnected, isUserConnected } = useMyJetpackConnection();
	const hasEndpoint = !! getMyJetpackWindowInitialState( 'isJetpackPluginActive' );
	const hostAllowsAi = !! getMyJetpackWindowInitialState( 'myJetpackFlags' ).hostAllowsAi;
	// The endpoint answers 403 to a user whose own account is not connected.
	const canFetch = !! isSiteConnected && !! isUserConnected && hasEndpoint && hostAllowsAi;
	const { data } = useSimpleQuery< AiAssistantFeature >( {
		name: QUERY_AI_USAGE_KEY,
		query: { path: REST_API_AI_USAGE_ENDPOINT },
		options: { enabled: canFetch && enabled, staleTime },
	} );

	return normalizeAiUsage( data );
}
