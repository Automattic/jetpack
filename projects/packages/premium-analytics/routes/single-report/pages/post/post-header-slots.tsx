/**
 * External dependencies
 */
import { Icon, Skeleton, VisuallyHidden } from '@jetpack-premium-analytics/externals';
import { getPostTypeCopy } from '@jetpack-premium-analytics/widgets-toolkit';
import { __, sprintf } from '@wordpress/i18n';
import { envelope as envelopeIcon } from '@wordpress/icons';
/**
 * Internal dependencies
 */
import {
	DETAIL_HEADER_GLYPH_SIZE,
	chartWindowSentence,
	formatPublishedDate,
	performanceSentence,
} from '../../detail-header';
import placeholders from '../../detail-header.module.scss';
import { isEmailSection } from './config';
import styles from './post-header-slots.module.scss';
import type { PostSummary } from './use-post-summary';
import type { HeaderContext, SingleReportHeaderSlots } from '../../../components';

/**
 * The post/page identity for the page header: featured-image thumbnail (or a
 * type-icon placeholder), title, and one line stating the publish date and the
 * applied performance window. An email section frames it as the newsletter send
 * instead: envelope tile, "Email sent on…".
 *
 * @param summary                  - The post summary, in any state.
 * @param context                  - The title the page states, the active section and the window it reports over.
 * @param context.title            - The title the page states: the post's, or the untitled one for its type.
 * @param context.section          - The active section, if the page has sections.
 * @param context.performanceRange - The committed report date range.
 * @return The header slots for this post.
 */
export function postHeaderSlots(
	summary: PostSummary,
	{ title, section, performanceRange }: HeaderContext
): SingleReportHeaderSlots {
	const { type, publishedDate, imageUrl } = summary;
	const variant = section && isEmailSection( section.section.slug ) ? 'email' : 'post';
	// Until the send check answers, the email header stays a skeleton, so it never
	// names a send that the not-sent state then replaces.
	const isLoading = summary.isLoading || ( variant === 'email' && section?.scope === 'pending' );
	const copy = getPostTypeCopy( type );

	const formattedDate = formatPublishedDate( publishedDate );

	// Reuses the publish date: the newsletter sends when the post publishes,
	// and `stats/emails/summary` exposes no separate send timestamp.
	let publishedSentence;
	if ( formattedDate ) {
		publishedSentence =
			variant === 'email'
				? sprintf(
						/* translators: %s: the date the newsletter was sent, e.g. "Aug 19, 2025". */
						__( 'Email sent on %s.', 'jetpack-premium-analytics-pkg' ),
						formattedDate
					)
				: sprintf(
						/* translators: %1$s: "Post", "Page" or "Product". %2$s: the publish date, e.g. "Aug 19, 2025". */
						__( '%1$s published on %2$s.', 'jetpack-premium-analytics-pkg' ),
						copy.label,
						formattedDate
					);
	}

	const windowSentence =
		variant === 'email'
			? chartWindowSentence( performanceRange )
			: performanceSentence( performanceRange );
	const subtitle = [ publishedSentence, windowSentence ].filter( Boolean ).join( ' ' );

	// Email variant always shows the envelope tile, even with a featured
	// image, so email tabs read as the newsletter send, not the post.
	let visual;
	if ( variant === 'email' ) {
		visual = (
			<div className={ styles.emailTile } data-testid="post-summary-email-tile">
				<Icon icon={ envelopeIcon } size={ DETAIL_HEADER_GLYPH_SIZE } />
			</div>
		);
	} else if ( imageUrl ) {
		visual = <img src={ imageUrl } alt="" data-testid="post-summary-image" />;
	} else {
		visual = <Icon icon={ copy.icon } size={ DETAIL_HEADER_GLYPH_SIZE } />;
	}

	// The title lands on its own request, so the header would otherwise read as
	// blank until well after the grid has drawn (WOOA7S-2059).
	if ( isLoading ) {
		return {
			visual,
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

	// Matches the video header: a failed or missing post has no title or window to state.
	if ( summary.isError || summary.isNotFound ) {
		return {
			visual,
			title: summary.isNotFound
				? __( 'Post not found', 'jetpack-premium-analytics-pkg' )
				: copy.unavailable,
		};
	}

	return { visual, title, subTitle: subtitle || undefined };
}
