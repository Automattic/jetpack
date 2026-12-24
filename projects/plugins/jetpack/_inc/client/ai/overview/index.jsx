/**
 * Overview view: the opening column (connect actions and two skills), usage meter, activity log
 * and documentation links. The landing tab on every host.
 */

import { AiIcon, getRedirectUrl } from '@automattic/jetpack-components';
import { formatNumber } from '@automattic/number-formatters';
import { speak } from '@wordpress/a11y';
import { gmdateI18n } from '@wordpress/date';
import { useEffect } from '@wordpress/element';
import { sprintf, __ } from '@wordpress/i18n';
import { connection, list, payment, starEmpty, tool } from '@wordpress/icons';
import {
	Card,
	ButtonLink,
	Notice,
	Progress,
	Skeleton,
	Stack,
	Text,
	VisuallyHidden,
} from '@wordpress/ui';
import { getActivityLogDescription, onActivityLogClick } from '../activity-log';
import NavRow from '../components/nav-row';
import { EVENTS, recordAiHubEvent } from '../tracks';
import SkillsHero from './skills-hero';
import { anchorDateToUtc, normalizeUsage, useAiUsage } from './use-ai-usage';

import './style.scss';

const USAGE_DOC_SLUG = 'jetpack-ai-hub-overview-docs-billing';

// Redirect-service sources for the documentation rows; the `wpcom*` values
// replace a row's link and words on WordPress.com sites.
const DOC_LINKS = [
	{
		slug: 'jetpack-ai-hub-overview-docs-mcp-guide',
		title: __( 'MCP integration guide', 'jetpack' ),
		description: __( 'Connect an AI agent to your site.', 'jetpack' ),
		icon: connection,
		wpcomSlug: 'jetpack-ai-hub-overview-docs-mcp-guide-wpcom',
	},
	{
		slug: 'jetpack-ai-hub-overview-docs-features',
		title: __( 'AI features overview', 'jetpack' ),
		description: __( 'Everything Jetpack AI can do on your site.', 'jetpack' ),
		icon: starEmpty,
		wpcomSlug: 'jetpack-ai-hub-overview-docs-features-wpcom',
		wpcomDescription: __( 'The AI tools available on WordPress.com.', 'jetpack' ),
	},
	{
		slug: USAGE_DOC_SLUG,
		title: __( 'Usage & upgrades', 'jetpack' ),
		description: __( 'How requests, plans, and upgrades work.', 'jetpack' ),
		icon: payment,
		wpcomSlug: 'jetpack-ai-hub-overview-docs-billing-wpcom',
		wpcomTitle: __( 'AI credits', 'jetpack' ),
		wpcomDescription: __( 'How monthly AI credits and top-ups work.', 'jetpack' ),
	},
	{
		slug: 'jetpack-ai-hub-overview-docs-mcp-tools',
		// The target lists agent capabilities, not an API reference (i4 thread).
		title: __( 'Available MCP capabilities', 'jetpack' ),
		description: __( 'What a connected agent can read and change.', 'jetpack' ),
		icon: tool,
		wpcomSlug: 'jetpack-ai-hub-overview-docs-mcp-tools-wpcom',
	},
];

/**
 * The one sentence that states usage in words. Screen readers get this instead
 * of the loose value/limit pair, and it is also what gets announced when the
 * fetch lands.
 *
 * @param {object} usage - Normalized usage from normalizeUsage().
 * @return {string} The summary, or '' when there are no numbers to state.
 */
function usageSummary( usage ) {
	if ( usage.requestsAvailable === null || ! ( usage.requestsLimit > 0 ) ) {
		return '';
	}
	return sprintf(
		/* translators: %1$d: requests still available. %2$d: total requests in the plan. */
		__( '%1$d of %2$d requests available', 'jetpack' ),
		usage.requestsAvailable,
		usage.requestsLimit
	);
}

/**
 * Placeholder for the upsell layout: icon and pitch on the left, requests
 * readout and Upgrade button on the right. Reuses the loaded card's own grid
 * classes, and every bar reserves its whole line box, so the card is already
 * the height it will be once the text arrives.
 *
 * @return {object} Component markup.
 */
function UpsellSkeleton() {
	return (
		<div className="jetpack-ai-overview__upsell">
			<div className="jetpack-ai-overview__upsell-content">
				<div className="jetpack-ai-overview__upsell-icon">
					<Skeleton className="jetpack-ai-overview__skeleton-icon" />
				</div>
				<Skeleton className="jetpack-ai-overview__skeleton-line jetpack-ai-overview__skeleton-line--title" />
				<Skeleton className="jetpack-ai-overview__skeleton-line jetpack-ai-overview__skeleton-line--copy" />
				<Skeleton className="jetpack-ai-overview__skeleton-line jetpack-ai-overview__skeleton-line--copy jetpack-ai-overview__skeleton-line--copy-short" />
			</div>
			<div className="jetpack-ai-overview__usage-cell">
				<Skeleton className="jetpack-ai-overview__skeleton-line jetpack-ai-overview__skeleton-line--eyebrow" />
				<Skeleton className="jetpack-ai-overview__skeleton-line jetpack-ai-overview__skeleton-line--value" />
				<Skeleton className="jetpack-ai-overview__skeleton-meter" />
				<Skeleton className="jetpack-ai-overview__skeleton-cta" />
			</div>
		</div>
	);
}

/**
 * The "Available requests" readout shared by the standard card and the
 * upsell: eyebrow, one hidden translatable summary sentence, the
 * decorative value/limit pair, and the decorative meter.
 *
 * @param {object} props       - Component props.
 * @param {object} props.usage - Normalized usage from normalizeUsage().
 * @return {object} Component markup.
 */
function RequestsMeter( { usage } ) {
	const hasNumbers = usage.requestsAvailable !== null && usage.requestsLimit > 0;
	// One translatable sentence for screen readers; the visible value/limit
	// pair and the meter are its visual restatements.
	const srSummary = usageSummary( usage );
	// normalizeUsage floors availability at 0 and it can never exceed the
	// limit, so the ratio needs no clamping here.
	const meterValue = ( usage.requestsAvailable / usage.requestsLimit ) * 100;

	return (
		<>
			<Text render={ <p /> } variant="heading-sm" className="jetpack-ai-overview__eyebrow">
				{ __( 'Available requests', 'jetpack' ) }
			</Text>
			{ /* Its own paragraph, padded with spaces — clipped text glues
			     onto the neighboring heading in some screen readers. */ }
			{ srSummary && <VisuallyHidden render={ <p /> }>{ ` ${ srSummary } ` }</VisuallyHidden> }
			<Stack
				direction="row"
				justify="space-between"
				align="baseline"
				// With a hidden summary sentence in place, the loose value
				// and limit nodes would only be read as fragments.
				aria-hidden={ srSummary ? 'true' : undefined }
			>
				<Text render={ <p /> } variant="heading-xl" className="jetpack-ai-overview__requests-value">
					{ hasNumbers ? formatNumber( usage.requestsAvailable ) : '—' }
				</Text>
				{ hasNumbers && (
					<Text render={ <p /> } variant="body-md" className="jetpack-ai-overview__muted">
						{ formatNumber( usage.requestsLimit ) }
					</Text>
				) }
			</Stack>
			{ hasNumbers && (
				// The bar only restates the visible numbers, so it is
				// decorative — screen readers get "8 of 20" from the text
				// (VoiceOver reads a named bar's label and percent again).
				<Progress.Root
					aria-hidden="true"
					className="jetpack-ai-overview__meter"
					value={ meterValue }
				>
					<Progress.Track className="jetpack-ai-overview__meter-track">
						<Progress.Indicator color="var(--wpds-color-foreground-interactive-brand)" />
					</Progress.Track>
				</Progress.Root>
			) }
		</>
	);
}

/**
 * The line under a paid plan's readout: when its count starts over, or that the limit is reached.
 *
 * @param {object} usage - Normalized usage from normalizeUsage().
 * @return {string} The line, or '' when there is nothing to add.
 */
function fairUsageNote( usage ) {
	const resetsOn = anchorDateToUtc( usage.resetsOn );
	const day =
		resetsOn && ! Number.isNaN( Date.parse( resetsOn ) ) ? gmdateI18n( 'M j', resetsOn ) : null;
	if ( ! day ) {
		return usage.isOverLimit ? __( 'Limit reached', 'jetpack' ) : '';
	}
	if ( usage.isOverLimit ) {
		return sprintf(
			/* translators: %s is a short date, e.g. "Jan 1". */
			__( 'Limit reached · resets %s', 'jetpack' ),
			day
		);
	}
	return sprintf(
		/* translators: %s is a short date, e.g. "Jan 1". */
		__( 'Resets %s', 'jetpack' ),
		day
	);
}

/**
 * A paid plan's readout: the requests meter against its fair-usage limit, then when the count starts over.
 *
 * @param {object} props       - Component props.
 * @param {object} props.usage - Normalized usage from normalizeUsage().
 * @return {object} Component markup.
 */
function FairUsage( { usage } ) {
	const note = fairUsageNote( usage );

	return (
		<>
			<RequestsMeter usage={ usage } />
			{ note && (
				<Text render={ <p /> } variant="body-sm" className="jetpack-ai-overview__muted">
					{ note }
				</Text>
			) }
		</>
	);
}

/**
 * The requests card, for free plans and, off WordPress.com, paid ones with a fair-usage limit.
 * With an upgrade URL a free plan's card is an upsell with the Upgrade button; otherwise it is
 * the plain readout. Loading stays inside the card and errors replace it, so the rest of the
 * Overview renders at once.
 *
 * @param {object}  props               - Component props.
 * @param {string}  props.upgradeUrl    - Upgrade destination (shared with the MCP upsell).
 * @param {?string} [props.planName]    - Purchase name granting AI ("WordPress.com Business"),
 *                                      null when unknown; only steers the loading-shape guess below.
 * @param {object}  props.usageState    - { isLoading, data, error } from useAiUsage().
 * @param {boolean} [props.isWpcomSite] - Whether the site is hosted on WordPress.com.
 * @return {object} Component markup.
 */
function UsageCard( { upgradeUrl, planName, usageState, isWpcomSite } ) {
	const { isLoading, data, error } = usageState;
	const usage = normalizeUsage( data );
	// Not on WordPress.com, as in the My Jetpack header.
	const showFairUsage =
		usage.isUnlimited && ! isWpcomSite && usage.requestsCount !== null && usage.requestsLimit > 0;
	const hasCard = usage.isFree || showFairUsage;
	const hasNumbers = usage.requestsAvailable !== null && usage.requestsLimit > 0;
	// The upsell copy is a pitch for the button, so it only shows when an
	// upgrade can actually be offered; otherwise the plain two-cell card
	// tells the story instead.
	const showUpsell = usage.showUpgrade && !! upgradeUrl;
	// Out of requests, the pitch hardens from "before you run out" to "you ran out".
	const isDepleted = hasNumbers && usage.requestsAvailable === 0;
	// Whether to hold the upsell shape while the fetch is in flight. Only a site
	// known to have no plan gets a placeholder: one that then vanishes is a resize for nothing.
	const expectUpsell = !! upgradeUrl && planName !== null && ! planName;
	const { heading: upsellHeading, pitch: upsellPitch } = upsellCopy( isDepleted, isWpcomSite );
	const srSummary = hasCard ? usageSummary( usage ) : '';

	// A live region that mounts with its text already inside it is not reliably
	// announced, and removing one announces nothing at all — so the region lives
	// in @wordpress/a11y, which keeps its own, and both ends of the fetch get
	// spoken. Errors are left alone: Notice announces those itself.
	useEffect( () => {
		if ( isLoading ) {
			// Only when a placeholder is on screen: announcing a load that
			// resolves to nothing rendered is noise.
			if ( expectUpsell ) {
				speak( __( 'Loading your AI usage…', 'jetpack' ), 'polite' );
			}
			return;
		}
		if ( error || ! srSummary ) {
			return;
		}
		speak( srSummary, 'polite' );
	}, [ isLoading, error, srSummary, expectUpsell ] );

	// Nothing to show while the fetch is in flight on an expected-paid site,
	// and nothing after it on a site that gets no card.
	if ( isLoading && ! expectUpsell ) {
		return null;
	}
	if ( ! isLoading && ! error && ! hasCard ) {
		return null;
	}
	// A notice already draws its own box, so it stands alone rather than
	// nesting in the card's border.
	if ( ! isLoading && error ) {
		return (
			<Notice.Root intent="error">
				<Notice.Description>{ error }</Notice.Description>
			</Notice.Root>
		);
	}

	return (
		// The upsell breathes more than the standard card; the modifier widens
		// the ui Card's own padding token.
		<Card.Root
			className={
				// The upsell's wider padding belongs to whichever shape is on screen,
				// the placeholder included — otherwise the card resizes as the fetch
				// lands even when the layout does not change.
				( isLoading ? expectUpsell : showUpsell ) ? 'jetpack-ai-overview__card--upsell' : undefined
			}
		>
			<Card.Content>
				{ isLoading && <UpsellSkeleton /> }

				{ ! isLoading && showUpsell && (
					// Mirrors the standard card's two-cell grid (minus the divider):
					// icon and pitch on the left, the same requests readout with the
					// Upgrade button on the right.
					<div className="jetpack-ai-overview__upsell jetpack-ai-overview__fade-in">
						<div className="jetpack-ai-overview__upsell-content">
							{ /* The wrapper is the tile, as AiIcon accepts no className;
							     currentColor takes the tile's light green. */ }
							<div className="jetpack-ai-overview__upsell-icon">
								<AiIcon size={ 20 } color="currentColor" />
							</div>
							<Text render={ <h2 /> } variant="heading-lg">
								{ upsellHeading }
							</Text>
							<Text render={ <p /> } variant="body-md" className="jetpack-ai-overview__muted">
								{ upsellPitch }
							</Text>
						</div>
						{ /* The usage-cell primitive: eyebrow pinned top, readout
						     bottom-anchored, exactly as in the standard card. */ }
						<div className="jetpack-ai-overview__usage-cell">
							<RequestsMeter usage={ usage } />
							<ButtonLink href={ upgradeUrl } className="jetpack-ai-overview__upsell-cta">
								{ __( 'Upgrade', 'jetpack' ) }
							</ButtonLink>
						</div>
					</div>
				) }

				{ ! isLoading && ! showUpsell && (
					<div className="jetpack-ai-overview__usage jetpack-ai-overview__fade-in">
						<div className="jetpack-ai-overview__usage-cell">
							{ showFairUsage ? <FairUsage usage={ usage } /> : <RequestsMeter usage={ usage } /> }
						</div>
					</div>
				) }
			</Card.Content>
		</Card.Root>
	);
}

/**
 * The upsell's heading and pitch for the host and the requests left.
 *
 * @param {boolean} isDepleted  - Whether every free request is used.
 * @param {boolean} isWpcomSite - Whether the site is hosted on WordPress.com.
 * @return {object} { heading, pitch }
 */
function upsellCopy( isDepleted, isWpcomSite ) {
	if ( isWpcomSite ) {
		return isDepleted
			? {
					heading: __( 'You’ve used all your requests', 'jetpack' ),
					pitch: __( 'Upgrade your WordPress.com plan for unlimited requests.', 'jetpack' ),
				}
			: {
					heading: __( 'Upgrade your plan', 'jetpack' ),
					pitch: __(
						'A paid WordPress.com plan gives you unlimited requests. Upgrade before you run out.',
						'jetpack'
					),
				};
	}
	return isDepleted
		? {
				heading: __( 'You’ve used all your requests', 'jetpack' ),
				pitch: __(
					'Upgrade to keep drafting, rewriting, and illustrating without leaving the editor.',
					'jetpack'
				),
			}
		: {
				heading: __( 'Upgrade Jetpack AI', 'jetpack' ),
				pitch: __(
					'Draft, rewrite, and illustrate posts without leaving the editor. Upgrade before you run out.',
					'jetpack'
				),
			};
}

/**
 * Overview view.
 *
 * @param {object}   props                       - Component props.
 * @param {string}   [props.activityLogUrl]      - URL for the site's activity log; row hidden without it.
 * @param {boolean}  [props.activityLogFiltered] - Whether the activity-log link opens filtered to AI agent actions.
 * @param {string}   [props.upgradeUrl]          - Upgrade destination for the usage card.
 * @param {?string}  [props.planName]            - Purchase name granting AI, from the page data; null when unknown.
 * @param {boolean}  [props.showActivityLog]     - Whether the activity-log row applies; it needs MCP.
 * @param {boolean}  [props.canLoadUsage]        - Whether the usage endpoint can answer for this site
 *                                               and AI is on; if not, usage is neither shown nor asked for.
 * @param {boolean}  [props.isMcpEnabled]        - Whether agents can reach the site yet; the
 *                                               connect actions point at Settings while they cannot.
 * @param {Function} [props.onOpenSettings]      - Opens the Settings tab in-app.
 * @return {object} Component markup.
 */
export default function AiOverview( {
	activityLogUrl,
	activityLogFiltered = false,
	upgradeUrl,
	planName,
	showActivityLog,
	canLoadUsage = true,
	isMcpEnabled = true,
	onOpenSettings,
} ) {
	const recordLinkClick = ( linkType, slug ) => () =>
		recordAiHubEvent( EVENTS.LINK_CLICK, { link_type: linkType, link: slug } );
	const usageState = useAiUsage( canLoadUsage );
	const isWpcomSite = window?.jetpackAiSettings?.isSelfHosted === false;
	// Nothing to say about usage while the notice says why AI is unavailable.
	const usageCard = canLoadUsage && (
		<UsageCard
			upgradeUrl={ upgradeUrl }
			planName={ planName }
			usageState={ usageState }
			isWpcomSite={ isWpcomSite }
		/>
	);
	// The WordPress.com credits guide is for paid plans, so its row waits for usage data that is not free.
	const hasNonFreeUsage = !! usageState.data && ! normalizeUsage( usageState.data ).isFree;
	const hideUsageDoc = isWpcomSite && ! hasNonFreeUsage;
	const docLinks = DOC_LINKS.filter(
		( { slug } ) => ! ( hideUsageDoc && slug === USAGE_DOC_SLUG )
	);
	return (
		<Stack direction="column" gap="3xl">
			{ /* On a free plan the upgrade card comes before the skills, while
			     the requests it meters are still the thing to act on. */ }
			<SkillsHero
				isMcpEnabled={ isMcpEnabled }
				onOpenSettings={ onOpenSettings }
				beforeSkills={ usageCard }
			/>

			{ showActivityLog && activityLogUrl && (
				// The row pads itself, so it sits directly in the card —
				// Card.FullBleed's negative margins would cancel that padding.
				<Card.Root className="jetpack-ai-overview__row-card">
					<NavRow
						icon={ list }
						title={ __( 'Activity Log', 'jetpack' ) }
						description={ getActivityLogDescription( activityLogFiltered ) }
						href={ activityLogUrl }
						onClick={ onActivityLogClick( activityLogFiltered ) }
						tone="neutral"
					/>
				</Card.Root>
			) }

			<Stack direction="column" gap="md">
				{ /* The same small label as "Start with a skill" above. */ }
				<Text render={ <h2 /> } variant="heading-sm" className="jetpack-ai-overview__section-label">
					{ __( 'Documentation', 'jetpack' ) }
				</Text>
				{ /* One card, a row per guide, split by the weak stroke as the
				     Discover list is. The rows pad themselves, as above. */ }
				<Card.Root className="jetpack-ai-overview__row-card jetpack-ai-overview__docs">
					{ docLinks.map( ( { slug, icon, wpcomSlug, wpcomTitle, wpcomDescription, ...row } ) => (
						<NavRow
							key={ slug }
							icon={ icon }
							title={ ( isWpcomSite && wpcomTitle ) || row.title }
							description={ ( isWpcomSite && wpcomDescription ) || row.description }
							href={ getRedirectUrl( ( isWpcomSite && wpcomSlug ) || slug ) }
							onClick={ recordLinkClick( 'docs', slug ) }
							tone="neutral"
							external
						/>
					) ) }
				</Card.Root>
			</Stack>
		</Stack>
	);
}
