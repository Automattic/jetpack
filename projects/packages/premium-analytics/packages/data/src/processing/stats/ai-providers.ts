/**
 * Internal dependencies
 */
import { safeParseFloat } from '../../utils/parsing';
import { coerceStatsArray, coerceStatsRecord, requireUaQueriesRows } from './utils';

/** The name the template gives a bot the edge could not name. */
export const AI_PROVIDER_UNKNOWN = 'Unknown';

/** The `key` of the company holding the bots with no known owner. */
export const AI_PROVIDER_UNKNOWN_KEY = 'unknown';

export type StatsAiProviderBot = {
	name: string;
	/** The bot's Bot activity group, e.g. `ai_training`; empty when it has none. */
	type: string;
	/** Requests the site served. */
	requests: number;
	/** Requests the firewall blocked. */
	blocked: number;
};

export type StatsAiProvider = {
	/** A stable slug, e.g. `openai`; `AI_PROVIDER_UNKNOWN_KEY` for bots with no known owner. */
	key: string;
	name: string;
	/** Requests the site served. */
	requests: number;
	/** Requests the firewall blocked. */
	blocked: number;
	/** Its bots, most requests first. */
	bots: StatsAiProviderBot[];
};

export type StatsAiProvidersReport = {
	/** Most requests first. */
	data: StatsAiProvider[];
};

/**
 * Read an `ai-companies` answer of `stats/ua-queries`.
 *
 * The template returns one row per company, most requests first, as `{ company_key,
 * company, crawl_requests, blocked, bots }`.
 *
 * @param response - The endpoint's rows.
 * @return The companies, each with its bots.
 */
export function sanitizeStatsAiProvidersResponse( response: unknown ): StatsAiProvidersReport {
	return {
		data: requireUaQueriesRows( response, 'ai-companies' ).map( item => {
			const row = coerceStatsRecord( item );
			const key = String( row.company_key ?? '' ) || AI_PROVIDER_UNKNOWN_KEY;

			return {
				key,
				name: String( row.company ?? '' ) || key,
				requests: safeParseFloat( row.crawl_requests ),
				blocked: safeParseFloat( row.blocked ),
				bots: coerceStatsArray( row.bots ).map( botItem => {
					const bot = coerceStatsRecord( botItem );

					return {
						name: String( bot.bot_name ?? '' ) || AI_PROVIDER_UNKNOWN,
						type: String( bot.bot_type ?? '' ),
						requests: safeParseFloat( bot.crawl_requests ),
						blocked: safeParseFloat( bot.blocked ),
					};
				} ),
			};
		} ),
	};
}
