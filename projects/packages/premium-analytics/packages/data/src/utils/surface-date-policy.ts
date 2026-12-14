/**
 * External dependencies
 */
import { getScriptData } from '@automattic/jetpack-script-data';
import { reportingTimeZone } from '@jetpack-premium-analytics/datetime';
/**
 * Internal dependencies
 */
import { datePolicyFromDataPolicy, type ReportDataPolicy } from './report-data-policy';
import {
	getStatsDatePolicy,
	isPlanDateLimitedSection,
	OPEN_DATE_POLICY,
	type StatsDatePolicy,
} from './stats-date-policy';
import type { DateLimitUpsellCopy } from '../providers/report-scope';

type DeclaredMessageCopy = {
	description: string;
	link_url: string;
	action: { label: string; url: string } | null;
};

/**
 * What a dashboard section or a report page declares about its data, as the server publishes it.
 */
export type DataPolicyDeclaration = {
	/**
	 * The report data policy, its period resolved; null when it sets no limit.
	 */
	data_policy: ReportDataPolicy | null;

	/**
	 * The message beside what the policy locks, under the key it speaks for; null for none.
	 */
	policy_message: { period?: DeclaredMessageCopy; intervals?: DeclaredMessageCopy } | null;
};

type ReportSurface = {
	section?: string;
	page?: DataPolicyDeclaration & { dashboard_section: string | null };
};

/**
 * What a dashboard section declares about its data.
 *
 * @param section - The section slug.
 * @return The declaration, or undefined when the section declares no policy.
 */
function getSectionDeclaration( section: string | undefined ): DataPolicyDeclaration | undefined {
	const declarations = getScriptData()?.premium_analytics?.section_data_policies;

	return section ? ( declarations?.[ section ] as DataPolicyDeclaration | undefined ) : undefined;
}

/**
 * Declared copy as a report scope takes it.
 *
 * @param copy - The copy the server publishes.
 * @return The copy, or undefined for none.
 */
function toScopeCopy( copy: DeclaredMessageCopy | undefined ): DateLimitUpsellCopy | undefined {
	return (
		copy && {
			description: copy.description,
			supportUrl: copy.link_url,
			upgradeUrl: copy.action?.url ?? '',
		}
	);
}

/**
 * The date policy a surface follows: the data policy it declares, else the plan's Stats limits
 * on a section that follows them. A report page that declares none follows its section.
 *
 * @param surface         - The surface.
 * @param surface.section - A dashboard section's slug.
 * @param surface.page    - A report page.
 * @return The date policy, and the copy beside what it locks when the policy is a declared one.
 */
export function getSurfaceDatePolicy( { section, page }: ReportSurface ): {
	datePolicy: StatsDatePolicy;
	upsell?: { period?: DateLimitUpsellCopy; intervals?: DateLimitUpsellCopy };
} {
	const slug = page ? ( page.dashboard_section ?? undefined ) : section;
	const declared = page?.data_policy ? page : getSectionDeclaration( slug );

	if ( declared?.data_policy ) {
		return {
			datePolicy: datePolicyFromDataPolicy( declared.data_policy, reportingTimeZone() ),
			upsell: {
				period: toScopeCopy( declared.policy_message?.period ),
				intervals: toScopeCopy( declared.policy_message?.intervals ),
			},
		};
	}

	return {
		datePolicy: isPlanDateLimitedSection( slug ) ? getStatsDatePolicy() : OPEN_DATE_POLICY,
	};
}

/**
 * The date policy a dashboard section follows.
 *
 * @param section - The section slug.
 * @return The policy the section declares, else the plan's for a limited section, else `OPEN_DATE_POLICY`.
 */
export function getSectionDatePolicy( section: string | undefined ): StatsDatePolicy {
	return getSurfaceDatePolicy( { section } ).datePolicy;
}
