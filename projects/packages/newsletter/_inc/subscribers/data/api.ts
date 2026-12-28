import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import type {
	AddSubscribersResponse,
	BulkRemoveResponse,
	BulkRemoveStatusResponse,
	ImportJob,
	NewsletterCategoriesData,
	RemoveSubscriberPayload,
	RemoveSubscriberResponse,
	SendBounceConfirmationResponse,
	RawSubscriber,
	RawSubscribersResponse,
	SubscribedNewsletterCategories,
	Subscriber,
	SubscriberDetails,
	SubscriberStats,
	SubscribersFilter,
	SubscribersQueryParams,
	SubscribersResponse,
	WelcomeEmailDefault,
} from './types';

/**
 * Restore the display name WP.com's formatter turned into an integer.
 *
 * An all-digits display name arrives as a number, and DataViews calls string methods on whatever
 * the row title resolves to — one such subscriber replaces the entire list with an error boundary.
 *
 * @param subscriber - Raw subscriber row from WP.com.
 * @return Row whose display name is a string.
 */
function normalizeSubscriber< T extends Subscriber >( subscriber: RawSubscriber< T > ): T {
	// Annotated rather than built inline: the `as T` below would otherwise swallow the type error
	// that stops someone deleting this coercion as redundant against `Subscriber`'s own types.
	const display_name: string = String( subscriber.display_name ?? '' );

	return { ...subscriber, display_name } as T;
}

/**
 * WP.com's list and bulk remove routes take `all` for no filter.
 *
 * @param filters - Active filters.
 * @return The filters, or `['all']` when there are none.
 */
function withAll( filters: SubscribersFilter[] ): SubscribersFilter[] {
	return filters.length ? filters : [ 'all' ];
}

/**
 * Fetch the paginated subscribers list from the Jetpack REST proxy
 * (`GET /wpcom/v2/subscribers/list`), which forwards to WP.com.
 *
 * @param params - Query params for the list request.
 * @return Subscribers response.
 */
export function fetchSubscribers( params: SubscribersQueryParams ): Promise< SubscribersResponse > {
	const queryArgs: Record< string, unknown > = {
		page: params.page,
		per_page: params.perPage,
		sort: params.sort,
		sort_order: params.sortOrder,
		use_new_helper: true,
	};

	if ( params.search ) {
		queryArgs.search = params.search;
	}

	const baseUrl = addQueryArgs( '/wpcom/v2/subscribers/list', queryArgs );
	const filterQuery = withAll( params.filters )
		.map( filter => `filters[]=${ encodeURIComponent( filter ) }` )
		.join( '&' );

	return apiFetch< RawSubscribersResponse >( {
		path: `${ baseUrl }&${ filterQuery }`,
		method: 'GET',
	} ).then( response => ( {
		...response,
		subscribers: ( response?.subscribers ?? [] ).map( normalizeSubscriber ),
	} ) );
}

/**
 * Cancel paid subscriptions and delete the WPCOM + email follower records for a single
 * subscriber, mirroring Calypso's `useSubscriberRemoveMutation` cascade. Bulk callers loop and
 * call this per subscriber.
 *
 * @param payload - Subscriber identifiers.
 * @return Per-step success / error report.
 */
export function removeSubscriber(
	payload: RemoveSubscriberPayload
): Promise< RemoveSubscriberResponse > {
	return apiFetch< RemoveSubscriberResponse >( {
		path: '/wpcom/v2/subscribers/remove',
		method: 'POST',
		data: {
			user_id: payload.user_id ?? 0,
			email_subscription_id: payload.email_subscription_id ?? 0,
			paid_subscription_ids: payload.paid_subscription_ids ?? [],
		},
	} );
}

/**
 * Start removing every subscriber that matches `filters` and `search` (everyone with the `all`
 * filter and no search), as a background job on WP.com. WP.com saves a backup first and cancels
 * paid subscriptions, the same as the single remove.
 *
 * WP.com refuses when the list no longer holds `expectedCount` matching subscribers (409
 * `bulk_remove_count_changed`, new count in `data.count`) or when a removal is already running
 * (409 `bulk_remove_in_progress`, the job in `data.job`).
 *
 * @param params               - What to remove.
 * @param params.filters       - List filters, combined with AND, as the list endpoint takes them.
 * @param params.search        - Search term, or an empty string.
 * @param params.expectedCount - The number of subscribers the user confirmed.
 * @return The queued job.
 */
export function startBulkRemove( {
	filters,
	search,
	expectedCount,
}: {
	filters: SubscribersFilter[];
	search: string;
	expectedCount: number;
} ): Promise< BulkRemoveResponse > {
	return apiFetch< BulkRemoveResponse >( {
		path: '/wpcom/v2/subscribers/bulk-remove',
		method: 'POST',
		data: {
			filters: withAll( filters ),
			search,
			expected_count: expectedCount,
			cancel_paid: true,
		},
	} );
}

/**
 * Fetch the running bulk removal, or else the latest one from the last 30 days, or `{ job: null }`.
 * `enabled` says whether the site can start a removal.
 *
 * @return The job, or null, and whether removal is turned on for the site.
 */
export function fetchBulkRemoveStatus(): Promise< BulkRemoveStatusResponse > {
	return apiFetch< BulkRemoveStatusResponse >( {
		path: '/wpcom/v2/subscribers/bulk-remove/status',
		method: 'GET',
	} );
}

/**
 * Send one confirmation email to a bounced subscriber asking them to restart their subscription.
 *
 * @param emailAddress - Email address of the bounced subscriber.
 * @return Success flag plus the updated bounce retry state.
 */
export function sendBounceConfirmation(
	emailAddress: string
): Promise< SendBounceConfirmationResponse > {
	return apiFetch< SendBounceConfirmationResponse >( {
		path: '/wpcom/v2/subscribers/send-bounce-confirmation',
		method: 'POST',
		data: { email_address: emailAddress },
	} );
}

/**
 * Import a list of email addresses as subscribers, mirroring Calypso's Add Subscribers modal
 * (`importCsvSubscribers`). The proxy forwards to `/sites/{id}/subscribers/import`, which starts
 * an async job — no invitation email is sent; WP.com emails a "Subscriber import completed"
 * summary when the job finishes.
 *
 * @param emails           - Email addresses to import.
 * @param categories       - Newsletter category ids to opt the imported subscribers into. Omitted
 *                         from the payload when empty, matching Calypso's behavior when the picker
 *                         is off.
 * @param sendWelcomeEmail - Whether WP.com emails the new subscribers a welcome email. Omitted when
 *                         undefined, so WP.com applies the site's default.
 * @return WP.com response carrying the import job id.
 */
export function addSubscribers(
	emails: string[],
	categories: number[] = [],
	sendWelcomeEmail?: boolean
): Promise< AddSubscribersResponse > {
	const data: { emails: string[]; categories?: number[]; send_welcome_email?: boolean } = {
		emails,
	};
	if ( categories.length > 0 ) {
		data.categories = categories;
	}
	if ( sendWelcomeEmail !== undefined ) {
		data.send_welcome_email = sendWelcomeEmail;
	}

	return apiFetch< AddSubscribersResponse >( {
		path: '/wpcom/v2/subscribers/add',
		method: 'POST',
		data,
	} );
}

/**
 * Fetch the site's newsletter categories and whether the feature is enabled, via the Jetpack proxy
 * (`GET /wpcom/v2/newsletter-categories`). Unlike {@link fetchSubscribedNewsletterCategories} this
 * is not scoped to a subscriber, so it's usable from the import flow where no subscriber exists
 * yet. Mirrors Calypso's `useNewsletterCategories`.
 *
 * @return Site categories plus the `enabled` feature flag.
 */
export function fetchNewsletterCategories(): Promise< NewsletterCategoriesData > {
	return apiFetch< NewsletterCategoriesData >( {
		path: '/wpcom/v2/newsletter-categories',
		method: 'GET',
	} );
}

/**
 * Fetch whether adding subscribers sends them a welcome email by default, and why. WP.com turns it
 * off for private, Coming Soon and staging sites.
 *
 * @return The default and its reason.
 */
export function fetchWelcomeEmailDefault(): Promise< WelcomeEmailDefault > {
	return apiFetch< WelcomeEmailDefault >( {
		path: '/wpcom/v2/subscribers/welcome-email-default',
		method: 'GET',
	} );
}

/**
 * Fetch the site's subscriber import jobs, newest first. Used by the Add Subscribers modal to
 * detect an in-flight or stale import — WP.com runs one import per site at a time.
 *
 * @return Import jobs.
 */
export function fetchImportJobs(): Promise< ImportJob[] > {
	return apiFetch< ImportJob[] >( {
		path: '/wpcom/v2/subscribers/import',
		method: 'GET',
	} );
}

/**
 * Cancel stuck (pending / importing) subscriber import jobs, mirroring Calypso's stale-import
 * "Cancel import" action (`useSubscriberImportStatusReset`). The proxy forwards to
 * `/sites/{id}/subscribers/import/reset_state`.
 *
 * @return WP.com response with the number of jobs reset.
 */
export function resetImportState(): Promise< { reset_count?: number } > {
	return apiFetch( {
		path: '/wpcom/v2/subscribers/import/reset-state',
		method: 'POST',
	} );
}

type IndividualParams = {
	subscription_id?: number;
	user_id?: number;
};

/**
 * Fetch a single subscriber's profile via the Jetpack proxy. Pass `user_id` for WPCOM-mapped
 * subscribers and `subscription_id` for email-only ones (mirrors Calypso).
 *
 * @param params - Subscription identifiers.
 * @return Subscriber profile.
 */
export function fetchSubscriberDetails( params: IndividualParams ): Promise< SubscriberDetails > {
	return apiFetch< RawSubscriber< SubscriberDetails > >( {
		path: addQueryArgs( '/wpcom/v2/subscribers/individual', {
			subscription_id: params.subscription_id ?? 0,
			user_id: params.user_id ?? 0,
		} ),
		method: 'GET',
	} ).then( raw => normalizeSubscriber< SubscriberDetails >( raw ) );
}

/**
 * Fetch a single subscriber's engagement stats (emails sent, opens, clicks).
 *
 * @param params - Subscription identifiers.
 * @return Stats payload.
 */
export function fetchSubscriberStats( params: IndividualParams ): Promise< SubscriberStats > {
	return apiFetch< SubscriberStats >( {
		path: addQueryArgs( '/wpcom/v2/subscribers/individual-stats', {
			subscription_id: params.subscription_id ?? 0,
			user_id: params.user_id ?? 0,
		} ),
		method: 'GET',
	} );
}

/**
 * Fetch the site's newsletter categories annotated with this subscriber's opt-in state, via the
 * Jetpack proxy. Mirrors Calypso's `useSubscribedNewsletterCategories`: WP.com keys the record by
 * subscription id, but accepts a WP.com user id instead when `type=wpcom` is passed, so prefer
 * `user_id` when we have one (an email-only subscriber has no user id).
 *
 * @param params - Subscription identifiers.
 * @return Site categories plus the feature flag and per-category `subscribed` state.
 */
export function fetchSubscribedNewsletterCategories(
	params: IndividualParams
): Promise< SubscribedNewsletterCategories > {
	const userId = params.user_id ?? 0;
	const id = userId || params.subscription_id || 0;
	const path = `/wpcom/v2/newsletter-categories/subscriptions/${ id }`;

	return apiFetch< SubscribedNewsletterCategories >( {
		path: userId ? addQueryArgs( path, { type: 'wpcom' } ) : path,
		method: 'GET',
	} );
}

export type MembershipsProduct = {
	id: number;
	title: string;
	currency?: string;
	// The wpcom proxy sends the price as a preformatted string (e.g. `12.00`), not a number.
	price?: string;
	// Billing cadence, e.g. `1 month` or `1 year`.
	interval?: string;
};

/**
 * Fetch the paid newsletter / membership products configured on this site. Used by the Comp
 * modal so the user can pick which plan to comp the subscriber on.
 *
 * @return Membership products.
 */
export function fetchMembershipsProducts(): Promise< MembershipsProduct[] > {
	return apiFetch< MembershipsProduct[] | { products?: MembershipsProduct[] } >( {
		path: '/wpcom/v2/subscribers/products',
		method: 'GET',
	} ).then( body => {
		if ( Array.isArray( body ) ) {
			return body;
		}
		return body?.products ?? [];
	} );
}

/**
 * Issue a complimentary subscription for a single subscriber on a chosen paid plan, mirroring
 * Calypso's `requestAddComp`. Server-side proxies to
 * `/sites/{id}/memberships/comps/{identifier}/{plan_id}`.
 *
 * Exactly one of `user_id` / `email` identifies the subscriber. Email-only readers have no wpcom
 * account, so WP.com resolves (or creates) one from the address and links the subscriber row.
 *
 * @param payload               - Comp parameters.
 * @param payload.user_id       - WPCOM user id of the subscriber.
 * @param payload.email         - Email address, for subscribers with no wpcom account.
 * @param payload.plan_id       - Membership product id to comp.
 * @param payload.no_expiration - Whether the comp should never expire.
 * @return Raw WP.com response.
 */
export function addComp( payload: {
	user_id?: number;
	email?: string;
	plan_id: number;
	no_expiration?: boolean;
} ): Promise< { id?: number; message?: string } > {
	return apiFetch( {
		path: '/wpcom/v2/subscribers/comp',
		method: 'POST',
		data: payload,
	} );
}

/**
 * Revoke a complimentary subscription for a single subscriber, mirroring Calypso's
 * `requestDeleteComp`. Server-side proxies to `/sites/{id}/memberships/comp/{compId}` (DELETE).
 *
 * @param compId - Comp id to remove (`subscriber.plans[i].comp_id`).
 * @return Raw WP.com response.
 */
export function removeComp( compId: number ): Promise< { message?: string } > {
	return apiFetch( {
		path: '/wpcom/v2/subscribers/remove-comp',
		method: 'POST',
		data: { comp_id: compId },
	} );
}
