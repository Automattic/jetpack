import { isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useQueryClient } from '@tanstack/react-query';
import { useSelect } from '@wordpress/data';
import { useEffect } from 'react';
import { AI_USAGE_CHANGE_EVENT } from '../components/header-controls/slot';
import useMyJetpackConnection from '../hooks/use-my-jetpack-connection';
import { QUERY_AI_USAGE_KEY, REST_API_AI_USAGE_ENDPOINT } from './constants';
import useSimpleQuery, { getSimpleQueryKey } from './use-simple-query';
import { getMyJetpackWindowInitialState } from './utils/get-my-jetpack-window-state';

/** The parts of the `ai-assistant-feature` payload the meter reads. */
interface AiAssistantFeature {
	'current-tier'?: { value?: number; limit?: number } | null;
	'is-over-limit'?: boolean;
	'requests-count'?: number;
	'requests-limit'?: number;
	'usage-period'?: {
		'requests-count'?: number;
		'next-start'?: string;
		'fair-usage-limit'?: number;
	} | null;
}

export interface AiUsage {
	/** Requests still available: of the one-time allowance on the free plan, of this period's on a paid one. */
	available: number;
	limit: number;
	/** When a paid plan's count starts over; null on the free plan, whose requests never renew. */
	resetsOn: string | null;
	isFree: boolean;
	/** Whether no requests are left: the server's verdict on the unlimited tier, the count's on the others. */
	isOverLimit: boolean;
}

const AI_USAGE_QUERY = { path: REST_API_AI_USAGE_ENDPOINT };

// Tier values as `usePlanType()` in shared-extension-utils reads them.
const TIER_FREE = 0;
const TIER_UNLIMITED = 1;

/**
 * A paid plan's requests this period against its fair-usage limit.
 *
 * @param data - The `ai-assistant-feature` payload.
 * @return The usage, or null for a payload without the count or the limit.
 */
function normalizeFairUsage( data: AiAssistantFeature ): AiUsage | null {
	const period = data[ 'usage-period' ];
	const used = period?.[ 'requests-count' ];
	const limit = period?.[ 'fair-usage-limit' ];
	if ( typeof used !== 'number' || typeof limit !== 'number' || limit <= 0 ) {
		return null;
	}

	const isOverLimit = data[ 'is-over-limit' ] === true;
	return {
		available: isOverLimit ? 0 : Math.min( Math.max( 0, limit - used ), limit ),
		limit,
		resetsOn: period?.[ 'next-start' ] || null,
		isFree: false,
		isOverLimit,
	};
}

/**
 * The requests available and allowed, or null where there is nothing to meter: an unreadable payload, a paid plan on
 * WordPress.com, or a paid plan whose payload leaves out its limit.
 *
 * @param data - The `ai-assistant-feature` payload.
 * @return The usage, or null.
 */
function normalizeAiUsage( data: AiAssistantFeature | null | undefined ): AiUsage | null {
	const tier = data?.[ 'current-tier' ];
	if ( ! tier || typeof tier.value !== 'number' ) {
		return null;
	}
	if ( tier.value === TIER_UNLIMITED ) {
		// On WordPress.com the count also covers work paid for with AI credits, which the limit does not block.
		return isWpcomPlatformSite() ? null : normalizeFairUsage( data );
	}

	const isFree = tier.value === TIER_FREE;
	const period = data[ 'usage-period' ];
	const used = isFree ? data[ 'requests-count' ] : period?.[ 'requests-count' ];
	const limit = isFree ? data[ 'requests-limit' ] : tier.limit;

	if ( typeof used !== 'number' || typeof limit !== 'number' || limit <= 0 ) {
		return null;
	}

	const available = Math.min( Math.max( 0, limit - used ), limit );
	return {
		available,
		limit,
		resetsOn: ( ! isFree && period?.[ 'next-start' ] ) || null,
		isFree,
		isOverLimit: available <= 0,
	};
}

/**
 * Whether Jetpack AI is off on this site: by its host, by custom code, or by the site's own switch.
 *
 * @return True while AI is off.
 */
export function useIsAiOff(): boolean {
	const { aiForcedOff, aiHeldOff, hostAllowsAi, showAiModuleToggle } =
		getMyJetpackWindowInitialState( 'myJetpackFlags' );
	// Where the site has the switch, a module list already loaded is newer than page data.
	// Reading it sooner would request it.
	const isAiModuleOn = useSelect(
		select =>
			showAiModuleToggle && select( modulesStore ).hasFinishedResolution( 'getJetpackModules' )
				? select( modulesStore ).getJetpackModules()?.ai?.activated
				: undefined,
		[ showAiModuleToggle ]
	);
	// The list does not show every way custom code holds AI off, so that flag is checked first.
	return (
		! hostAllowsAi ||
		!! aiForcedOff ||
		( typeof isAiModuleOn === 'boolean' ? ! isAiModuleOn : !! aiHeldOff )
	);
}

/**
 * The site's Jetpack AI requests, fetched for a connected user where the Jetpack plugin runs and AI is on.
 *
 * @param options           - Options.
 * @param options.enabled   - Whether to fetch yet, on top of the checks above.
 * @param options.staleTime - How long, in ms, a cached answer counts as fresh.
 * @return The usage, or null while it may not be fetched, loads, fails, or has nothing to meter.
 */
export default function useAiUsage( {
	enabled = true,
	staleTime,
}: { enabled?: boolean; staleTime?: number } = {} ): AiUsage | null {
	const queryClient = useQueryClient();
	const { isSiteConnected, isUserConnected } = useMyJetpackConnection();
	const hasEndpoint = !! getMyJetpackWindowInitialState( 'isJetpackPluginActive' );
	const isAiOff = useIsAiOff();
	// The endpoint answers 403 to a user whose own account is not connected.
	const canFetch = !! isSiteConnected && !! isUserConnected && hasEndpoint && ! isAiOff;
	const { data } = useSimpleQuery< AiAssistantFeature >( {
		name: QUERY_AI_USAGE_KEY,
		query: AI_USAGE_QUERY,
		options: { enabled: canFetch && enabled, staleTime },
	} );

	// Keeps the Jetpack AI Overview and other header roots, each with its own copy, on the same answer.
	useEffect( () => {
		if ( ! canFetch ) {
			return;
		}
		const queryKey = getSimpleQueryKey( { name: QUERY_AI_USAGE_KEY, query: AI_USAGE_QUERY } );
		// Own requests only: a received answer is stored as a manual update, so it is never sent on.
		const stopSending = queryClient.getQueryCache().subscribe( event => {
			if (
				event.type === 'updated' &&
				event.action.type === 'success' &&
				! event.action.manual &&
				event.query.queryKey[ 0 ] === QUERY_AI_USAGE_KEY
			) {
				window.dispatchEvent(
					new CustomEvent( AI_USAGE_CHANGE_EVENT, { detail: { data: event.action.data } } )
				);
			}
		} );
		const onUsageChange = ( event: Event ) => {
			const received = ( event as CustomEvent< { data?: unknown } > ).detail?.data;
			if ( received && typeof received === 'object' && ! Array.isArray( received ) ) {
				// A request still out would otherwise replace the received answer when it lands.
				void queryClient.cancelQueries( { queryKey, exact: true } );
				queryClient.setQueryData( queryKey, received );
			}
		};
		window.addEventListener( AI_USAGE_CHANGE_EVENT, onUsageChange );
		return () => {
			stopSending();
			window.removeEventListener( AI_USAGE_CHANGE_EVENT, onUsageChange );
		};
	}, [ canFetch, queryClient ] );

	return canFetch ? normalizeAiUsage( data ) : null;
}
