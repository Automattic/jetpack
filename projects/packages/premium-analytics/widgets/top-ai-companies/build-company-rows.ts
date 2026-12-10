/**
 * External dependencies
 */
import {
	AI_COMPANY_UNKNOWN_KEY,
	type StatsAiCompanyComparison,
} from '@jetpack-premium-analytics/data';
import {
	aiCompanyDetailLinkProps,
	getAiBotLabel,
	getAiCompanyLabel,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
import type { LeaderboardRowInput } from '@jetpack-premium-analytics/widgets-toolkit';

/** The row the companies past the list's slots fold into. */
export const OTHER_COMPANIES_ID = 'other-companies';

type LinkSearch = Record< string, unknown >;

/**
 * The action of a company's row: its name opens the company's page.
 *
 * @param company    - The company.
 * @param linkSearch - The window and the dashboard tab the company's page opens with.
 * @return The row action, or none for the bots no company owns and for the summed overflow.
 */
function companyPageAction(
	company: StatsAiCompanyComparison,
	linkSearch: LinkSearch
): LeaderboardRowInput[ 'action' ] {
	const link = aiCompanyDetailLinkProps( company.key );

	return link ? { kind: 'static', link: { ...link, search: linkSearch } } : undefined;
}

function toCompanyRow(
	company: StatsAiCompanyComparison,
	linkSearch: LinkSearch
): LeaderboardRowInput {
	return {
		id: company.key,
		label: getAiCompanyLabel( company ),
		value: company.requests,
		previousValue: company.previousValue,
		action: companyPageAction( company, linkSearch ),
		figures: { blocked: { value: company.blocked, previousValue: company.previousBlocked } },
		childrenLabel: __( 'Bots', 'jetpack-premium-analytics-pkg' ),
		childrenHaveComparison: company.botsHaveComparison,
		children: company.bots.map( bot => ( {
			id: `${ company.key }/${ bot.name }`,
			label: getAiBotLabel( bot ),
			value: bot.requests,
			previousValue: bot.previousValue,
			figures: { blocked: { value: bot.blocked, previousValue: bot.previousBlocked } },
		} ) ),
	};
}

/**
 * A sum over the folded rows in the comparison period, counting a row missing there as none;
 * `undefined` when none of them is there.
 */
function sumPrevious(
	rows: readonly LeaderboardRowInput[],
	getPrevious: ( row: LeaderboardRowInput ) => number | undefined
) {
	if ( ! rows.some( row => getPrevious( row ) !== undefined ) ) {
		return undefined;
	}
	return rows.reduce( ( sum, row ) => sum + ( getPrevious( row ) ?? 0 ), 0 );
}

/**
 * The rows of the Top AI companies list: every company, and the bots nobody owns pinned last.
 *
 * @param companies  - The companies, most served requests first, with their comparison values.
 * @param linkSearch - The window and the dashboard tab a company's page opens with.
 * @return One row per company.
 */
export function buildCompanyRows(
	companies: readonly StatsAiCompanyComparison[],
	linkSearch: LinkSearch
): LeaderboardRowInput[] {
	const toRow = ( company: StatsAiCompanyComparison ) => toCompanyRow( company, linkSearch );
	const unattributed = companies.find( company => company.key === AI_COMPANY_UNKNOWN_KEY );
	const rows = companies.filter( company => company !== unattributed ).map( toRow );

	if ( unattributed ) {
		rows.push( { ...toRow( unattributed ), pinned: 'end' } );
	}

	return rows;
}

/**
 * The row the companies the tile has no room for fold into.
 *
 * @param hidden - The rows of the companies that do not fit.
 * @return The "Other companies" row, opening onto them.
 */
export function buildOtherCompaniesRow( hidden: LeaderboardRowInput[] ): LeaderboardRowInput {
	return {
		id: OTHER_COMPANIES_ID,
		label: __( 'Other companies', 'jetpack-premium-analytics-pkg' ),
		value: hidden.reduce( ( sum, row ) => sum + row.value, 0 ),
		previousValue: sumPrevious( hidden, row => row.previousValue ),
		figures: {
			blocked: {
				value: hidden.reduce( ( sum, row ) => sum + ( row.figures?.blocked?.value ?? 0 ), 0 ),
				previousValue: sumPrevious( hidden, row => row.figures?.blocked?.previousValue ),
			},
		},
		childrenLabel: __( 'Companies', 'jetpack-premium-analytics-pkg' ),
		// Unattributed folds in when the tile is too short to keep it; inside, it is just another row.
		children: hidden.map( row => ( { ...row, pinned: undefined } ) ),
		childrenHaveComparison: hidden.some( row => row.previousValue !== undefined ),
	};
}
