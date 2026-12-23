/**
 * Read-only AI usage data for the Overview view. Off WPCOM the endpoint
 * proxies to WordPress.com server-side, so loading/error states matter here.
 * The wordpress-com/plans store fetches the same endpoint but swallows
 * failures (its catch only logs), so the fetch stays local until the store
 * exposes an error state the card's error notice can render.
 */

import { AI_USAGE_CHANGE_EVENT } from '@automattic/jetpack-my-jetpack/header-controls';
import {
	PLAN_TYPE_FREE,
	PLAN_TYPE_UNLIMITED,
	usePlanType as getPlanType,
} from '@automattic/jetpack-shared-extension-utils';
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

const ENDPOINT = '/wpcom/v2/jetpack-ai/ai-assistant-feature';

/**
 * Pin a date string without timezone information to UTC.
 *
 * @param {string} value - Date string, e.g. "2026-09-01" or "2026-09-01 00:00:00".
 * @return {string} The same instant with an explicit UTC offset.
 */
export function anchorDateToUtc( value ) {
	// Only the two shapes the endpoint is known to send are anchored; anything
	// else passes through untouched rather than risk assembling a bad string.
	if (
		typeof value !== 'string' ||
		! /^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}:\d{2})?$/.test( value )
	) {
		return value;
	}
	const [ date, time = '00:00:00' ] = value.split( /[ T]/ );
	return `${ date }T${ time }+00:00`;
}

/**
 * Normalize the ai-assistant-feature payload for display from the live entitlement, since billing
 * metadata can lag behind migrations. Free gets a meter and an upgrade offer. The unlimited tier
 * gets this period's count against its fair-usage limit. The card shows what is AVAILABLE
 * (limit − used), so that is derived here.
 *
 * @param {object} data - Raw endpoint payload (dash-cased keys).
 * @return {object} { isFree, isUnlimited, requestsCount, requestsLimit, requestsAvailable, resetsOn, isOverLimit, showUpgrade }
 */
export function normalizeUsage( data ) {
	const planType = getPlanType( data?.[ 'current-tier' ] ?? null );
	// A payload that doesn't positively identify the free or unlimited tier
	// gets no card rather than a guessed meter.
	const isFree = planType === PLAN_TYPE_FREE;
	const isUnlimited = planType === PLAN_TYPE_UNLIMITED;
	const period = isUnlimited ? data?.[ 'usage-period' ] : null;
	// The server's verdict, so the card agrees with what it enforces.
	const isOverLimit = isUnlimited && data?.[ 'is-over-limit' ] === true;
	// The server sends false for a count it failed to read, and older payloads leave out the limit.
	const periodCount = period?.[ 'requests-count' ];
	const periodLimit = period?.[ 'fair-usage-limit' ];
	const paidCount = typeof periodCount === 'number' ? periodCount : null;
	const paidLimit = typeof periodLimit === 'number' && periodLimit > 0 ? periodLimit : null;

	const requestsCount = ( isFree ? data?.[ 'requests-count' ] : paidCount ) ?? null;
	const requestsLimit = ( isFree ? data?.[ 'requests-limit' ] : paidLimit ) ?? null;
	const requestsAvailable =
		requestsCount !== null && requestsLimit !== null
			? Math.max( 0, requestsLimit - requestsCount )
			: null;

	return {
		isFree,
		isUnlimited,
		requestsCount,
		requestsLimit,
		requestsAvailable: isOverLimit ? 0 : requestsAvailable,
		resetsOn: period?.[ 'next-start' ] ?? null,
		isOverLimit,
		// Free is upgradable by definition, whatever the payload says about tiers.
		showUpgrade: isFree,
	};
}

/**
 * Fetch the AI usage data once, when enabled, then follow the answers the header menu sends.
 *
 * @param {boolean} [enabled] - Whether to ask at all; off, nothing loads.
 * @return {object} { isLoading, data, error }
 */
export function useAiUsage( enabled = true ) {
	const [ isLoading, setIsLoading ] = useState( enabled );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		if ( ! enabled ) {
			return;
		}
		// Set on unmount and when an answer arrives in the event; either way, this request's result is dropped.
		let cancelled = false;
		const onUsageChange = event => {
			const received = event.detail?.data;
			if ( ! received || typeof received !== 'object' || Array.isArray( received ) ) {
				return;
			}
			cancelled = true;
			setData( received );
			setError( null );
			setIsLoading( false );
		};
		window.addEventListener( AI_USAGE_CHANGE_EVENT, onUsageChange );
		setIsLoading( true );
		apiFetch( { path: ENDPOINT } )
			.then( response => {
				if ( ! cancelled ) {
					setData( response );
					setError( null );
					window.dispatchEvent(
						new CustomEvent( AI_USAGE_CHANGE_EVENT, { detail: { data: response } } )
					);
				}
			} )
			.catch( err => {
				if ( ! cancelled ) {
					setError( err?.message ?? __( 'Failed to load AI usage data.', 'jetpack' ) );
				}
			} )
			.finally( () => {
				if ( ! cancelled ) {
					setIsLoading( false );
				}
			} );
		return () => {
			cancelled = true;
			window.removeEventListener( AI_USAGE_CHANGE_EVENT, onUsageChange );
		};
	}, [ enabled ] );

	return { isLoading, data, error };
}
