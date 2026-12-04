/**
 * Internal dependencies
 */
import { safeParseFloat } from '../../utils/parsing';
import { coerceStatsArray, coerceStatsRecord, requireUaQueriesRows } from './utils';

/** The `company_key` of the bots with no known owner. */
export const AI_COMPANY_UNKNOWN_KEY = 'unknown';

/** The `company_key` of the row the template sums the companies past its limit into: no company to open or filter by. */
export const AI_COMPANY_OTHER_KEY = 'other';

/** The name the template gives a bot the edge could not name. */
export const AI_BOT_UNKNOWN = 'Unknown';

// In both types, `requests` counts served requests; blocked ones are in `blocked`.
export type StatsAiCompanyBot = {
	name: string;
	/** The Bot activity group of the bot, e.g. `ai_training`; empty when it has none. */
	type: string;
	requests: number;
	blocked: number;
};

export type StatsAiCompany = {
	/** Stable slug of the company, e.g. `openai`, or `AI_COMPANY_UNKNOWN_KEY`. */
	key: string;
	name: string;
	requests: number;
	blocked: number;
	/** Most served requests first. */
	bots: StatsAiCompanyBot[];
};

export type StatsAiCompaniesReport = {
	/** Most served requests first. */
	data: StatsAiCompany[];
};

/**
 * Read an `ai-companies` answer of `stats/ua-queries`: one row per company, its bots nested.
 *
 * @param response - The endpoint's rows.
 * @return The companies, in the order the template ranks them.
 */
export function sanitizeStatsAiCompaniesResponse( response: unknown ): StatsAiCompaniesReport {
	return {
		data: requireUaQueriesRows( response, 'ai-companies' ).map( item => {
			const row = coerceStatsRecord( item );
			const key = String( row.company_key ?? '' ) || AI_COMPANY_UNKNOWN_KEY;

			return {
				key,
				name: String( row.company ?? '' ) || key,
				requests: safeParseFloat( row.crawl_requests ),
				blocked: safeParseFloat( row.blocked ),
				bots: coerceStatsArray( row.bots ).map( botItem => {
					const bot = coerceStatsRecord( botItem );

					return {
						name: String( bot.bot_name ?? '' ) || AI_BOT_UNKNOWN,
						type: String( bot.bot_type ?? '' ),
						requests: safeParseFloat( bot.crawl_requests ),
						blocked: safeParseFloat( bot.blocked ),
					};
				} ),
			};
		} ),
	};
}
