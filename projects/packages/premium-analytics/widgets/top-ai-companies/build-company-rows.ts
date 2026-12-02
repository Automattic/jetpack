/**
 * External dependencies
 */
import {
	AI_COMPANY_OTHER_KEY,
	AI_COMPANY_UNKNOWN_KEY,
	type StatsAiCompany,
} from '@jetpack-premium-analytics/data';
import { getAiBotLabel, getAiCompanyLabel } from '@jetpack-premium-analytics/widgets-toolkit';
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
	company: StatsAiCompany,
	linkSearch: LinkSearch
): LeaderboardRowInput[ 'action' ] {
	if ( company.key === AI_COMPANY_UNKNOWN_KEY || company.key === AI_COMPANY_OTHER_KEY ) {
		return undefined;
	}

	return {
		kind: 'static',
		link: {
			to: '/report/$kind/$id',
			params: { kind: 'ai-company', id: company.key },
			search: linkSearch,
		},
	};
}

function toCompanyRow( company: StatsAiCompany, linkSearch: LinkSearch ): LeaderboardRowInput {
	return {
		id: company.key,
		label: getAiCompanyLabel( company ),
		value: company.requests,
		action: companyPageAction( company, linkSearch ),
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
 * The rows of the Top AI companies list: the companies with the most served requests, the
 * rest folded into one row, and the bots nobody owns last.
 *
 * @param companies  - The companies, most served requests first.
 * @param maxRows    - Rows the list shows.
 * @param linkSearch - The window and the dashboard tab a company's page opens with.
 * @return The rows, at most `maxRows` of them.
 */
export function buildCompanyRows(
	companies: readonly StatsAiCompany[],
	maxRows: number,
	linkSearch: LinkSearch
): LeaderboardRowInput[] {
	const toRow = ( company: StatsAiCompany ) => toCompanyRow( company, linkSearch );
	const unattributed = companies.find( company => company.key === AI_COMPANY_UNKNOWN_KEY );
	const owned = companies.filter( company => company !== unattributed );
	const slots = maxRows - ( unattributed ? 1 : 0 );
	const folds = owned.length > slots;
	const rows = owned.slice( 0, folds ? slots - 1 : slots ).map( toRow );

	if ( folds ) {
		const rest = owned.slice( slots - 1 );
		rows.push( {
			id: OTHER_COMPANIES_ID,
			label: __( 'Other companies', 'jetpack-premium-analytics-pkg' ),
			value: rest.reduce( ( sum, company ) => sum + company.requests, 0 ),
			figures: {
				blocked: { value: rest.reduce( ( sum, company ) => sum + company.blocked, 0 ) },
			},
			childrenLabel: __( 'Companies', 'jetpack-premium-analytics-pkg' ),
			children: rest.map( toRow ),
		} );
	}

	if ( unattributed ) {
		rows.push( toRow( unattributed ) );
	}

	return rows;
}
