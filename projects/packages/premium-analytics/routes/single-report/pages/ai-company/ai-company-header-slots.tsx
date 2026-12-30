/**
 * External dependencies
 */
import { formatNumber } from '@automattic/number-formatters';
import { Icon, Skeleton, VisuallyHidden } from '@jetpack-premium-analytics/externals';
import { __, _n, sprintf } from '@wordpress/i18n';
import { cloud } from '@wordpress/icons';
/**
 * Internal dependencies
 */
import { DETAIL_HEADER_GLYPH_SIZE, performanceSentence } from '../../detail-header';
import placeholders from '../../detail-header.module.scss';
import type { AiCompanySummary } from './use-ai-company-summary';
import type { HeaderContext, ReportPageHeaderSlots } from '../../../components';

/**
 * The company identity for the page header: its name, and one line stating how many of its bots
 * requested the site and the applied window.
 *
 * @param summary                  - The company summary, in any state.
 * @param context                  - What the page knows: the title it states and the committed report date range.
 * @param context.title            - The title the page states: the company's name.
 * @param context.performanceRange - The committed report date range.
 * @return The header slots for this company.
 */
export function aiCompanyHeaderSlots(
	summary: AiCompanySummary,
	{ title, performanceRange }: HeaderContext
): ReportPageHeaderSlots {
	const glyph = <Icon icon={ cloud } size={ DETAIL_HEADER_GLYPH_SIZE } />;

	if ( summary.isIdentityLoading ) {
		return {
			visual: glyph,
			busy: true,
			title: (
				<>
					<VisuallyHidden>{ __( 'Loading…', 'jetpack-premium-analytics-pkg' ) }</VisuallyHidden>
					<Skeleton className={ placeholders.titlePlaceholder } />
				</>
			),
			subTitle: <Skeleton className={ placeholders.subTitlePlaceholder } />,
		};
	}

	const botsSentence =
		summary.botCount !== undefined
			? sprintf(
					/* translators: %s: how many of an AI company's bots requested the site. */
					_n( '%s bot.', '%s bots.', summary.botCount, 'jetpack-premium-analytics-pkg' ),
					formatNumber( summary.botCount )
				)
			: undefined;

	const subtitle = [ botsSentence, performanceSentence( performanceRange ) ]
		.filter( Boolean )
		.join( ' ' );

	return {
		visual: glyph,
		title,
		subTitle: subtitle || undefined,
	};
}
