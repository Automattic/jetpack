/**
 * External dependencies
 */
import { AI_COMPANY_OTHER_KEY, AI_COMPANY_UNKNOWN_KEY } from '@jetpack-premium-analytics/data';
import { pickReportNavigationParams } from '@jetpack-premium-analytics/routing';
/**
 * Internal dependencies
 */
import { InternalLink } from '../internal-link';
import type { JSX, ReactNode } from 'react';

type AiCompanyDetailLinkProps = {
	/**
	 * The company's `company_key`, as the edge templates report it.
	 */
	companyKey: string;

	children: ReactNode;
};

// No report origin: the company page's breadcrumb always leads back to AI companies.
const aiCompanyDetailSearch = ( current: Record< string, unknown > ) =>
	pickReportNavigationParams( current );

/**
 * The route, params and search of an AI company's page link, carrying the report window.
 *
 * @param companyKey - The company's `company_key`.
 * @return Props for an `InternalLink`, or undefined for the bots no company owns and the summed overflow, which have no page.
 */
export function aiCompanyDetailLinkProps( companyKey: string ) {
	if ( companyKey === AI_COMPANY_UNKNOWN_KEY || companyKey === AI_COMPANY_OTHER_KEY ) {
		return undefined;
	}

	return {
		to: '/report/$kind/$id',
		params: { kind: 'ai-company', id: companyKey },
		search: aiCompanyDetailSearch,
	};
}

/**
 * Link an AI company to its page, carrying the report window; a key with no page renders as text.
 *
 * @return The company page link, or the label alone.
 */
export function AiCompanyDetailLink( {
	companyKey,
	children,
}: AiCompanyDetailLinkProps ): JSX.Element {
	const linkProps = aiCompanyDetailLinkProps( companyKey );

	return linkProps ? <InternalLink { ...linkProps }>{ children }</InternalLink> : <>{ children }</>;
}
