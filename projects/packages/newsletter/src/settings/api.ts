/**
 * API utilities for newsletter settings
 *
 * On WordPress.com Simple sites, the Jetpack REST API is not directly accessible.
 * Instead, we use the WordPress.com REST API endpoint via `@wordpress/api-fetch`:
 * /rest/v1.4/sites/{SITE_ID}/settings
 */

import restApi from '@automattic/jetpack-api';
import { getSiteData, isSimpleSite } from '@automattic/jetpack-script-data';
import apiFetch from '@wordpress/api-fetch';
import type { PaywallState, ReplyToStatus } from './types';

let apiInitialized = false;

/**
 * Initialize the REST API with data from JetpackScriptData.
 * Only needed for non-Simple sites. Call this before making API requests.
 */
export function initializeApi(): void {
	if ( apiInitialized || isSimpleSite() ) {
		return;
	}

	const siteData = getSiteData();
	if ( siteData?.rest_root && siteData?.rest_nonce ) {
		restApi.setApiRoot( siteData.rest_root );
		restApi.setApiNonce( siteData.rest_nonce );
		apiInitialized = true;
	}
}

/**
 * Get the blog ID from JetpackScriptData.
 *
 * @return {number} The blog ID
 */
function getBlogId(): number {
	return getSiteData()?.wpcom?.blog_id ?? 0;
}

/**
 * Fetch settings from the Jetpack REST API.
 * On Simple sites, uses the WordPress.com REST API.
 *
 * @return {Promise<Record<string, unknown>>} The settings object
 */
export async function fetchSettings(): Promise< Record< string, unknown > > {
	const blogId = getBlogId();
	if ( isSimpleSite() && blogId ) {
		return fetchSettingsViaWpcomApi( blogId );
	}

	// For non-Simple sites, use the standard API
	initializeApi();
	return restApi.fetchSettings();
}

/**
 * Update settings via the Jetpack REST API.
 * On Simple sites, uses the WordPress.com REST API.
 *
 * @param {Record<string, unknown>} updates - The settings to update
 * @return {Promise<Record<string, unknown>>} The response
 */
export async function updateSettings(
	updates: Record< string, unknown >
): Promise< Record< string, unknown > > {
	const blogId = getBlogId();
	if ( isSimpleSite() && blogId ) {
		return updateSettingsViaWpcomApi( updates, blogId );
	}

	// For non-Simple sites, use the standard API
	initializeApi();
	return restApi.updateSettings( updates );
}

/**
 * Fetch settings via the WordPress.com REST API.
 * Uses `@wordpress/api-fetch` which handles authentication on Simple sites.
 *
 * @param {number} blogId - The blog ID
 * @return {Promise<Record<string, unknown>>} The settings object
 */
async function fetchSettingsViaWpcomApi( blogId: number ): Promise< Record< string, unknown > > {
	const result = ( await apiFetch( {
		path: `/rest/v1.4/sites/${ blogId }/settings`,
		method: 'GET',
	} ) ) as { settings?: Record< string, unknown > };

	const settings = result.settings || result;

	// WordPress.com Simple sites don't return a `subscriptions` key,
	// but subscriptions are always enabled on Simple sites.
	return { subscriptions: true, ...settings };
}

/**
 * Update settings via the WordPress.com REST API.
 * Uses apiFetch which handles authentication on Simple sites.
 *
 * @param {Record<string, unknown>} updates - The settings to update
 * @param {number}                  blogId  - The blog ID
 * @return {Promise<Record<string, unknown>>} The response
 */
async function updateSettingsViaWpcomApi(
	updates: Record< string, unknown >,
	blogId: number
): Promise< Record< string, unknown > > {
	const result = ( await apiFetch( {
		path: `/rest/v1.4/sites/${ blogId }/settings`,
		method: 'POST',
		data: updates,
	} ) ) as { updated?: Record< string, unknown > };

	return result.updated || result;
}

/**
 * Category type used by the API.
 */
export interface Category {
	id: number;
	name: string;
	parent?: number;
}

/**
 * Fetch all categories, handling pagination.
 * On Simple sites, uses the WordPress.com REST API.
 *
 * @return {Promise<Category[]>} Array of categories
 */
export async function fetchCategories(): Promise< Category[] > {
	const blogId = getBlogId();
	if ( isSimpleSite() && blogId ) {
		return fetchCategoriesViaWpcomApi( blogId );
	}

	return fetchCategoriesViaWpApi();
}

/**
 * Fetch categories via the WordPress.com REST API.
 * Uses `@wordpress/api-fetch` which handles authentication on Simple sites.
 *
 * @param {number} blogId - The blog ID
 * @return {Promise<Category[]>} Array of categories
 */
async function fetchCategoriesViaWpcomApi( blogId: number ): Promise< Category[] > {
	const allCategories: Category[] = [];
	let page = 1;
	let hasMore = true;

	while ( hasMore ) {
		const result = ( await apiFetch( {
			path: `/rest/v1.1/sites/${ blogId }/taxonomies/category/terms?page=${ page }&number=100`,
			method: 'GET',
		} ) ) as { terms?: Array< { ID: number; name: string; parent: number } >; found?: number };

		const terms = result.terms || [];
		// WordPress.com API returns ID (uppercase), normalize to id (lowercase)
		allCategories.push( ...terms.map( ( { ID, name, parent } ) => ( { id: ID, name, parent } ) ) );

		// Check if there are more pages
		const found = result.found || 0;
		hasMore = allCategories.length < found;
		page++;
	}

	return allCategories;
}

/**
 * Fetch categories via the WordPress REST API.
 * Uses `@wordpress/api-fetch` for consistent handling.
 *
 * @return {Promise<Category[]>} Array of categories
 */
async function fetchCategoriesViaWpApi(): Promise< Category[] > {
	const allCategories: Category[] = [];
	let page = 1;
	let hasMore = true;

	while ( hasMore ) {
		const result = ( await apiFetch( {
			path: `/wp/v2/categories?per_page=100&page=${ page }`,
			method: 'GET',
			parse: false, // Get raw response to access headers
		} ) ) as Response;

		const categories: Category[] = await result.json();
		allCategories.push( ...categories.map( ( { id, name, parent } ) => ( { id, name, parent } ) ) );

		// Check if there are more pages
		const totalPages = parseInt( result.headers.get( 'X-WP-TotalPages' ) || '1', 10 );
		hasMore = page < totalPages;
		page++;
	}

	return allCategories;
}

/**
 * Create a new category via the WordPress REST API (`/wp/v2/categories`).
 *
 * This endpoint works on both self-hosted and WordPress.com Simple sites — in the
 * wp-admin context the request is proxied to WordPress.com — and, crucially, it
 * returns errors in the standard WP-REST shape (`{ code: 'term_exists', … }`)
 * that `@wordpress/api-fetch` parses natively. The older
 * `/rest/v1.1/…/taxonomies/category/terms/new` endpoint returns wpcom-format
 * errors (`{ error: 'duplicate' }`) that apiFetch can't parse, so it collapses
 * them to a generic `unknown_error` and the duplicate signal is lost before we
 * can read it — hence we use `/wp/v2/categories` everywhere here.
 *
 * @param {string} name - The name of the category to create.
 * @return {Promise<Category>} The created category.
 */
export async function createCategory( name: string ): Promise< Category > {
	const category = await createCategoryViaWpApi( name );

	// Guard against an unexpected success payload: without a numeric id the caller
	// would select a bogus token (e.g. `String( undefined )`). Surface it as a
	// normal failure instead.
	if ( typeof category.id !== 'number' || ! Number.isFinite( category.id ) ) {
		throw new Error( 'Unexpected response while creating the category.' );
	}

	return category;
}

/**
 * Create a category via the WordPress REST API.
 *
 * @param {string} name - The name of the category to create.
 * @return {Promise<Category>} The created category.
 */
async function createCategoryViaWpApi( name: string ): Promise< Category > {
	const category = ( await apiFetch( {
		path: '/wp/v2/categories',
		method: 'POST',
		data: { name },
	} ) ) as { id: number; name: string };

	return { id: category.id, name: category.name };
}

const REPLY_TO_PATH = '/wpcom/v2/newsletter/reply-to';

/**
 * Fetch the custom reply-to state. On Simple, wp-admin's apiFetch middleware adds the site to the path.
 *
 * @return {Promise<ReplyToStatus>} The reply-to state.
 */
export async function fetchReplyToStatus(): Promise< ReplyToStatus > {
	return apiFetch< ReplyToStatus >( { path: REPLY_TO_PATH } );
}

/**
 * Email a confirmation link to the address, or resend it.
 *
 * @param {string} email - The address to confirm.
 * @return {Promise<ReplyToStatus>} The reply-to state, now pending.
 */
export async function sendReplyToConfirmation( email: string ): Promise< ReplyToStatus > {
	return apiFetch< ReplyToStatus >( {
		path: `${ REPLY_TO_PATH }/confirmation`,
		method: 'POST',
		data: { email },
	} );
}

/**
 * Cancel the pending confirmation so its link stops working.
 *
 * @return {Promise<ReplyToStatus>} The reply-to state, with nothing pending.
 */
export async function cancelReplyToConfirmation(): Promise< ReplyToStatus > {
	return apiFetch< ReplyToStatus >( { path: `${ REPLY_TO_PATH }/confirmation`, method: 'DELETE' } );
}

/**
 * Fetch a taxonomy's terms: the first 100, those matching a search, or the ones with given IDs.
 *
 * @param {string}   restBase     - The taxonomy's REST base, e.g. `tags`.
 * @param {object}   query        - What to fetch.
 * @param {string}   query.search - Text the term names contain.
 * @param {number[]} query.ids    - Term IDs.
 * @return {Promise<Category[]>} Matching terms.
 */
export async function fetchTerms(
	restBase: string,
	query: { search?: string; ids?: number[] } = {}
): Promise< Category[] > {
	const limit = 100;
	if ( query.ids && query.ids.length > limit ) {
		const requests = [];
		for ( let i = 0; i < query.ids.length; i += limit ) {
			requests.push( fetchTerms( restBase, { ...query, ids: query.ids.slice( i, i + limit ) } ) );
		}
		return ( await Promise.all( requests ) ).flat();
	}
	const params = new URLSearchParams( { per_page: String( limit ), _fields: 'id,name' } );
	if ( query.search ) {
		params.set( 'search', query.search );
	}
	if ( query.ids ) {
		params.set( 'include', query.ids.join( ',' ) );
	}
	const terms = ( await apiFetch( { path: `/wp/v2/${ restBase }?${ params }` } ) ) as Category[];
	return terms.map( term => ( { id: term.id, name: term.name } ) );
}

/** A taxonomy the subscribe form rules can use, with the labels the Edit rules dialog shows. */
export type RuleTaxonomy = {
	slug: string;
	restBase: string;
	hierarchical: boolean;
	name: string;
	allItems: string;
	searchItems: string;
};

type RestTaxonomy = {
	slug: string;
	rest_base: string;
	hierarchical: boolean;
	name: string;
	labels?: { all_items?: string; search_items?: string };
	visibility?: { public?: boolean };
};

/**
 * Fetch the public taxonomies on posts, which Subscribe_Form_Rules::is_usable_taxonomy() accepts.
 *
 * @return {Promise<RuleTaxonomy[]>} The taxonomies.
 */
export async function fetchRuleTaxonomies(): Promise< RuleTaxonomy[] > {
	const taxonomies = ( await apiFetch( {
		path: '/wp/v2/taxonomies?type=post&context=edit',
	} ) ) as Record< string, RestTaxonomy >;

	return (
		Object.values( taxonomies )
			// Post formats follow the theme, not the post's subject, so they make poor rules.
			.filter( taxonomy => taxonomy.visibility?.public && 'post_format' !== taxonomy.slug )
			.map( taxonomy => ( {
				slug: taxonomy.slug,
				restBase: taxonomy.rest_base,
				hierarchical: taxonomy.hierarchical,
				name: taxonomy.name,
				allItems: taxonomy.labels?.all_items ?? taxonomy.name,
				searchItems: taxonomy.labels?.search_items ?? taxonomy.name,
			} ) )
	);
}

/**
 * Save paywall rules independently of other Newsletter settings.
 *
 * @param payload          - Settings update.
 * @param payload.revision - Last saved revision.
 * @param payload.rules    - Ordered rules to save.
 * @return The saved rules, revision and conflicts.
 */
export async function savePaywallRules( {
	revision,
	rules,
}: Pick< PaywallState, 'revision' | 'rules' > ): Promise< PaywallState > {
	const data = { jetpack_paywall_rules: { revision, rules } };
	const blogId = getBlogId();
	if ( isSimpleSite() && blogId ) {
		// Simple normalizes parsed errors and drops the server's conflict details.
		const response = await apiFetch( {
			path: `/rest/v1.4/sites/${ blogId }/settings`,
			method: 'POST',
			data,
			parse: false,
		} ).catch( async error => {
			if ( typeof error?.json !== 'function' ) {
				throw error;
			}
			const body = await error.json();
			throw Object.assign( new Error( body.message ), { status: error.status, response: body } );
		} );
		const body = await response.json();
		return ( body.updated ?? body ).jetpack_paywall_rules;
	}
	const result = await updateSettings( data );
	return result.jetpack_paywall_rules as PaywallState;
}
