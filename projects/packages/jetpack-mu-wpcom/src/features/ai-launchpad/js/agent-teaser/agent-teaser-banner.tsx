import apiFetch from '@wordpress/api-fetch';
import { useEffect, useMemo, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ButtonLink, Dialog, Notice, Stack, Text } from '@wordpress/ui';
import {
	AgentTeaserVideo,
	recordTeaserEvent,
} from '../../../wpcom-agent-teaser/js/agent-teaser-video.tsx';
import {
	CLICK_EVENT,
	DISMISS_EVENT,
	IMPRESSION_EVENT,
	difmOfferDismissProps,
	recordDifmOfferEvent,
} from '../difm-offer/tracks.ts';
import { agentTeaserBannerTracksProps, agentTeaserDismissalRequest } from './tracks.ts';
import type { RefObject } from 'react';

import './style.scss';

/** The offer the server returns in `agent_teaser` when the banner may show. */
export interface AgentTeaserOffer {
	variation: string;
	// The banner's picture and the dialog video's poster.
	image_url: string;
	upgrade_url: string;
	video_url: string;
	tour_url: string;
}

/** The dialog's name in the teaser's Tracks events. */
const TEASER_SECTION = 'site-setup-dialog';

/**
 * What the dialog shows: the teaser's video and copy, the full tour and the upgrade. The popup
 * mounts it only while the dialog is open, so its view event records each opening.
 *
 * @param props          - Component props.
 * @param props.offer    - The offer from the server.
 * @param props.titleRef - The title, which the popup focuses when it opens.
 * @return The dialog's header, content and footer.
 */
function AgentTeaserDialog( {
	offer,
	titleRef,
}: {
	offer: AgentTeaserOffer;
	titleRef: RefObject< HTMLHeadingElement | null >;
} ) {
	useEffect( () => {
		recordTeaserEvent( 'calypso_agents_manager_teaser_view', {
			section: TEASER_SECTION,
			variation: offer.variation,
		} );
	}, [ offer.variation ] );

	return (
		<>
			<Dialog.Header>
				<Dialog.Title ref={ titleRef } tabIndex={ -1 } className="ai-launchpad-agent-teaser__title">
					{ __( 'Meet the WordPress Agent', 'jetpack-mu-wpcom' ) }
				</Dialog.Title>
				<Dialog.CloseIconButton />
			</Dialog.Header>
			<Dialog.Content>
				<Stack direction="column" gap="lg">
					<AgentTeaserVideo videoUrl={ offer.video_url } posterUrl={ offer.image_url } />
					<Text render={ <p /> }>
						{ __(
							'An AI agent, built right into your site. Ask it to refine your copy, update your design, or handle day-to-day tasks.',
							'jetpack-mu-wpcom'
						) }
					</Text>
					<Text variant="body-sm" render={ <p /> } className="ai-launchpad-agent-teaser__note">
						{ __(
							'Included in every paid plan, with a money-back guarantee.',
							'jetpack-mu-wpcom'
						) }
					</Text>
				</Stack>
			</Dialog.Content>
			<Dialog.Footer className="ai-launchpad-agent-teaser__footer">
				<ButtonLink
					variant="minimal"
					href={ offer.tour_url }
					openInNewTab
					rel="noopener noreferrer"
				>
					{ __( 'Watch the full tour', 'jetpack-mu-wpcom' ) }
				</ButtonLink>
				<ButtonLink
					variant="solid"
					href={ offer.upgrade_url }
					// The link unloads the page, so the beacon sends the click with a keepalive fetch.
					onClick={ () =>
						recordTeaserEvent( 'calypso_agents_manager_teaser_upgrade_click', {
							section: TEASER_SECTION,
							variation: offer.variation,
							use_beacon: true,
						} )
					}
				>
					{ __( 'Upgrade to use the WordPress Agent', 'jetpack-mu-wpcom' ) }
				</ButtonLink>
			</Dialog.Footer>
		</>
	);
}

interface Props {
	offer: AgentTeaserOffer;
	// Called after a dismissal is recorded. The parent unmounts the banner.
	onDismiss: () => void;
}

/**
 * The WordPress Agent banner under the task list. Its button opens a dialog with the teaser. The
 * server decides eligibility and the experiment assignment, so this only renders the offer it is
 * given.
 *
 * @param props           - Component props.
 * @param props.offer     - The offer from the server.
 * @param props.onDismiss - Called after the dismissal is recorded.
 * @return The banner element.
 */
export function AgentTeaserBanner( { offer, onDismiss }: Props ) {
	// The variation is fixed for a page load, so the props, and the effect keyed on them, stay put.
	const tracksProps = useMemo(
		() => agentTeaserBannerTracksProps( offer.variation ),
		[ offer.variation ]
	);

	const titleRef = useRef< HTMLHeadingElement >( null );

	useEffect( () => {
		recordDifmOfferEvent( IMPRESSION_EVENT, tracksProps );
	}, [ tracksProps ] );

	const handleDismiss = () => {
		recordDifmOfferEvent( DISMISS_EVENT, difmOfferDismissProps( tracksProps ) );
		onDismiss();
		// A failed write only means the offer can show again.
		apiFetch( agentTeaserDismissalRequest( new Date() ) ).catch( () => {} );
	};

	return (
		// The picture takes the place of the notice's icon.
		<Notice.Root className="ai-launchpad-agent-teaser" icon={ null }>
			<img className="ai-launchpad-agent-teaser__image" src={ offer.image_url } alt="" />
			<Notice.Title>
				{ __( 'An AI agent, built right into your site', 'jetpack-mu-wpcom' ) }
			</Notice.Title>
			<Notice.Description>
				{ __(
					'Ask the WordPress Agent to refine your copy, update your design, or handle day-to-day tasks. Included in every paid plan.',
					'jetpack-mu-wpcom'
				) }
			</Notice.Description>
			<Notice.Actions>
				<Dialog.Root>
					<Dialog.Trigger
						render={ <Notice.ActionButton variant="outline" /> }
						onClick={ () => recordDifmOfferEvent( CLICK_EVENT, tracksProps ) }
					>
						{ __( 'Meet the WordPress Agent', 'jetpack-mu-wpcom' ) }
					</Dialog.Trigger>
					{ /* The wizard's portal class lifts the dialog and its tooltips above the admin bar and menu. */ }
					{ /* Focus on the title: its name is read first and no control looks selected. */ }
					<Dialog.Popup
						initialFocus={ titleRef }
						portal={ <Dialog.Portal className="ai-launchpad-wizard__portal" /> }
					>
						<AgentTeaserDialog offer={ offer } titleRef={ titleRef } />
					</Dialog.Popup>
				</Dialog.Root>
			</Notice.Actions>
			<Notice.CloseIconButton onClick={ handleDismiss } />
		</Notice.Root>
	);
}
