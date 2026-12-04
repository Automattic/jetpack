/**
 * External dependencies
 */
import { AI_COMPANY_UNKNOWN_KEY, type StatsAiCompany } from '@jetpack-premium-analytics/data';
import { getAiBotLabel, getAiCompanyLabel } from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
import type { LeaderboardRowInput } from '@jetpack-premium-analytics/widgets-toolkit';

/** The row the companies past the list's slots fold into. */
export const OTHER_COMPANIES_ID = 'other-companies';

function toCompanyRow( company: StatsAiCompany ): LeaderboardRowInput {
	return {
		id: company.key,
		label: getAiCompanyLabel( company ),
		value: company.requests,
		figures: { blocked: { value: company.blocked } },
		childrenLabel: __( 'Bots', 'jetpack-premium-analytics-pkg' ),
		children: company.bots.map( bot => ( {
			id: `${ company.key }/${ bot.name }`,
			label: getAiBotLabel( bot ),
			value: bot.requests,
			figures: { blocked: { value: bot.blocked } },
		} ) ),
	};
}

/**
 * The rows of the Top AI companies list: every company, and the bots nobody owns pinned last.
 *
 * @param companies - The companies, most served requests first.
 * @return One row per company.
 */
export function buildCompanyRows( companies: readonly StatsAiCompany[] ): LeaderboardRowInput[] {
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
		figures: {
			blocked: {
				value: hidden.reduce( ( sum, row ) => sum + ( row.figures?.blocked?.value ?? 0 ), 0 ),
			},
		},
		childrenLabel: __( 'Companies', 'jetpack-premium-analytics-pkg' ),
		children: hidden,
	};
}
