/**
 * External dependencies
 */
import {
	AI_COMPANY_UNKNOWN_KEY,
	type StatsAiCompanyComparison,
} from '@jetpack-premium-analytics/data';
import { getAiBotLabel, getAiCompanyLabel } from '@jetpack-premium-analytics/widgets-toolkit';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { LeaderboardRowInput } from '@jetpack-premium-analytics/widgets-toolkit';

/** The row the companies past the list's slots fold into. */
export const OTHER_COMPANIES_ID = 'other-companies';

/** The row the rows an opened list has no room for fold into. */
export const MORE_ROWS_ID = 'more-rows';

function toCompanyRow( company: StatsAiCompanyComparison ): LeaderboardRowInput {
	return {
		id: company.key,
		label: getAiCompanyLabel( company ),
		value: company.requests,
		previousValue: company.previousValue,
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
 * @param companies - The companies, most served requests first, with their comparison values.
 * @return One row per company.
 */
export function buildCompanyRows(
	companies: readonly StatsAiCompanyComparison[]
): LeaderboardRowInput[] {
	const unattributed = companies.find( company => company.key === AI_COMPANY_UNKNOWN_KEY );
	const rows = companies.filter( company => company !== unattributed ).map( toCompanyRow );

	if ( unattributed ) {
		rows.push( { ...toCompanyRow( unattributed ), pinned: 'end' } );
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

/**
 * The last row of an opened list when its rows do not all fit: it sums them and leads to the
 * report that lists them all, rather than opening a further level.
 *
 * @param hidden - The rows that do not fit.
 * @param parent - The opened row: Other companies lists companies, a company its bots.
 * @param href   - The AI companies report, or none where the report would count another scope.
 * @return The "N more companies" or "N more bots" row.
 */
export function buildMoreRow(
	hidden: LeaderboardRowInput[],
	parent: LeaderboardRowInput,
	href?: string
): LeaderboardRowInput {
	const label =
		parent.id === OTHER_COMPANIES_ID
			? sprintf(
					/* translators: %d: number of AI companies not shown. */
					_n(
						'%d more company',
						'%d more companies',
						hidden.length,
						'jetpack-premium-analytics-pkg'
					),
					hidden.length
				)
			: sprintf(
					/* translators: %d: number of an AI company's bots not shown. */
					_n( '%d more bot', '%d more bots', hidden.length, 'jetpack-premium-analytics-pkg' ),
					hidden.length
				);

	return {
		id: MORE_ROWS_ID,
		label,
		value: hidden.reduce( ( sum, row ) => sum + row.value, 0 ),
		previousValue: sumPrevious( hidden, row => row.previousValue ),
		figures: {
			blocked: {
				value: hidden.reduce( ( sum, row ) => sum + ( row.figures?.blocked?.value ?? 0 ), 0 ),
				previousValue: sumPrevious( hidden, row => row.figures?.blocked?.previousValue ),
			},
		},
		...( href ? { action: { kind: 'link' as const, href } } : {} ),
	};
}
