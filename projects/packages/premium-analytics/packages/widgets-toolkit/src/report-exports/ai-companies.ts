/**
 * External dependencies
 */
import {
	AI_BOT_UNKNOWN,
	AI_COMPANY_UNKNOWN_KEY,
	fetchStatsAiCompanies,
	type StatsAiCompany,
} from '@jetpack-premium-analytics/data';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import type { ReportCsvExporter } from './types';

/**
 * A company, or one of its bots, in the AI companies records table.
 */
export type AiCompanyRecord = {
	id: string;
	/** The company row a bot row sits under. */
	parentId?: string;
	/** The company a bot row belongs to. */
	companyLabel?: string;
	label: string;
	/** Served requests. */
	requests: number;
	/** Blocked requests. */
	blocked: number;
	hasChildren?: boolean;
};

/**
 * The name a company is shown under.
 *
 * @param company - The company.
 * @return Its name, or "Unattributed" for the bots with no known owner.
 */
export function getAiCompanyLabel( company: Pick< StatsAiCompany, 'key' | 'name' > ): string {
	return company.key === AI_COMPANY_UNKNOWN_KEY
		? __( 'Unattributed', 'jetpack-premium-analytics-pkg' )
		: company.name;
}

/**
 * The name a bot is shown under.
 *
 * @param bot - The bot.
 * @return Its name, or "Unnamed bots" for the bots the edge could not name.
 */
export function getAiBotLabel( bot: Pick< StatsAiCompany[ 'bots' ][ number ], 'name' > ): string {
	return bot.name === AI_BOT_UNKNOWN
		? __( 'Unnamed bots', 'jetpack-premium-analytics-pkg' )
		: bot.name;
}

/**
 * Flatten the companies into parent-linked rows for DataViews' native hierarchy: each company,
 * then its bots, with the bots nobody owns last.
 *
 * @param companies - The companies, as the template ranks them.
 * @return Company and bot rows in display order.
 */
export function flattenAiCompanyRows( companies: readonly StatsAiCompany[] ): AiCompanyRecord[] {
	const ranked = [
		...companies.filter( company => company.key !== AI_COMPANY_UNKNOWN_KEY ),
		...companies.filter( company => company.key === AI_COMPANY_UNKNOWN_KEY ),
	];

	return ranked.flatMap( company => {
		const companyLabel = getAiCompanyLabel( company );

		return [
			{
				id: company.key,
				label: companyLabel,
				requests: company.requests,
				blocked: company.blocked,
				...( company.bots.length ? { hasChildren: true } : {} ),
			},
			...company.bots.map( bot => ( {
				id: `${ company.key }/${ bot.name }`,
				parentId: company.key,
				companyLabel,
				label: getAiBotLabel( bot ),
				requests: bot.requests,
				blocked: bot.blocked,
			} ) ),
		];
	} );
}

export const aiCompaniesCsvExporter: ReportCsvExporter< AiCompanyRecord, AiCompanyRecord > = {
	filenamePrefix: 'ai-companies',
	hasDateRange: true,
	fetchItems: async reportParams =>
		flattenAiCompanyRows( await fetchStatsAiCompanies( reportParams ) ),
	toCsvRows: items => items,
	getColumns: () => [
		{
			label: __( 'Company', 'jetpack-premium-analytics-pkg' ),
			getValue: row => row.companyLabel ?? row.label,
		},
		{
			label: __( 'Bot', 'jetpack-premium-analytics-pkg' ),
			getValue: row => ( row.parentId ? row.label : '' ),
		},
		{
			label: __( 'Crawl requests', 'jetpack-premium-analytics-pkg' ),
			getValue: row => row.requests,
		},
		{ label: __( 'Blocked', 'jetpack-premium-analytics-pkg' ), getValue: row => row.blocked },
	],
};
