/**
 * Internal dependencies
 */
import { safeParseFloat } from '../../utils/parsing';
import {
	coerceStatsArray,
	coerceStatsRecord,
	mergeStatsComparisonRows,
	requireUaQueriesRows,
} from './utils';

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

// The `previous*` fields are `undefined` when the row is not in the comparison period.
export type StatsAiCompanyComparisonBot = StatsAiCompanyBot & {
	/** Requests served in the comparison period. */
	previousValue?: number;
	/** Requests blocked in the comparison period. */
	previousBlocked?: number;
};

export type StatsAiCompanyComparison = Omit< StatsAiCompany, 'bots' > & {
	/** Requests served in the comparison period. */
	previousValue?: number;
	/** Requests blocked in the comparison period. */
	previousBlocked?: number;
	bots: StatsAiCompanyComparisonBot[];
	/** Whether any of its bots has a comparison value. */
	botsHaveComparison: boolean;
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

/**
 * Pair each company of the selected period, and each of its bots, with its served and blocked
 * requests in the comparison period.
 *
 * @param primaryReport    - The selected period's companies.
 * @param comparisonReport - The comparison period's companies.
 * @return The selected period's companies, and whether any has a comparison value.
 */
export function mergeStatsAiCompaniesComparisonRows(
	primaryReport: StatsAiCompaniesReport | undefined,
	comparisonReport: StatsAiCompaniesReport | undefined
): { rows: StatsAiCompanyComparison[]; hasComparison: boolean } {
	return mergeStatsComparisonRows< StatsAiCompany, StatsAiCompany, StatsAiCompanyComparison >( {
		primaryRows: primaryReport?.data ?? [],
		comparisonRows: comparisonReport?.data ?? [],
		getPrimaryKey: company => company.key,
		getComparisonKey: company => company.key,
		getComparisonValue: company => company.requests,
		mapRow: ( company, { previousValue, comparisonItem } ) => {
			const bots = mergeStatsComparisonRows<
				StatsAiCompanyBot,
				StatsAiCompanyBot,
				StatsAiCompanyComparisonBot
			>( {
				primaryRows: company.bots,
				comparisonRows: comparisonItem?.bots ?? [],
				getPrimaryKey: bot => bot.name,
				getComparisonKey: bot => bot.name,
				getComparisonValue: bot => bot.requests,
				mapRow: ( bot, context ) => ( {
					...bot,
					previousValue: context.previousValue,
					previousBlocked: context.comparisonItem?.blocked,
				} ),
			} );

			return {
				...company,
				previousValue,
				previousBlocked: comparisonItem?.blocked,
				bots: bots.rows,
				botsHaveComparison: bots.hasComparison,
			};
		},
	} );
}
