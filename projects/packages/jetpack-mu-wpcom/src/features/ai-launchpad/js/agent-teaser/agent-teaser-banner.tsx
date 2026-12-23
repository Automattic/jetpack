import apiFetch from '@wordpress/api-fetch';
import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ButtonLink, Dialog, Notice, Stack, Text } from '@wordpress/ui';
import { AgentTeaserUpgradeLink } from '../../../wpcom-agent-teaser/js/agent-teaser-upgrade-link.tsx';
import { AgentTeaserVideo } from '../../../wpcom-agent-teaser/js/agent-teaser-video.tsx';
import { recordTeaserEvent } from '../../../wpcom-agent-teaser/js/tracks.ts';
import {
	CLICK_EVENT,
	DISMISS_EVENT,
	IMPRESSION_EVENT,
	difmOfferDismissProps,
	dismissalRequest,
	recordDifmOfferEvent,
} from '../difm-offer/tracks.ts';
import { AGENT_TEASER_DISMISSED_PREFERENCE, agentTeaserBannerTracksProps } from './tracks.ts';
import type { RefObject } from 'react';

import './style.scss';

/** The offer the server returns in `agent_teaser` when the banner may show. */
export interface AgentTeaserOffer {
	variation: string;
	is_a11n: boolean;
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
			is_a11n: offer.is_a11n,
		} );
	}, [ offer.variation, offer.is_a11n ] );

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
				<AgentTeaserUpgradeLink
					href={ offer.upgrade_url }
					section={ TEASER_SECTION }
					variation={ offer.variation }
					isA11n={ offer.is_a11n }
				/>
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
	const tracksProps = agentTeaserBannerTracksProps( offer.variation );
	const titleRef = useRef< HTMLHeadingElement >( null );

	useEffect( () => {
		recordDifmOfferEvent( IMPRESSION_EVENT, agentTeaserBannerTracksProps( offer.variation ) );
	}, [ offer.variation ] );

	const handleDismiss = () => {
		recordDifmOfferEvent( DISMISS_EVENT, difmOfferDismissProps( tracksProps ) );
		onDismiss();
		// A failed write only means the offer can show again.
		apiFetch( dismissalRequest( new Date(), AGENT_TEASER_DISMISSED_PREFERENCE ) ).catch( () => {} );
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
					{ /* Focus on the title: its name is read first and no control looks selected. */ }
					<Dialog.Popup initialFocus={ titleRef }>
						<AgentTeaserDialog offer={ offer } titleRef={ titleRef } />
					</Dialog.Popup>
				</Dialog.Root>
			</Notice.Actions>
			<Notice.CloseIconButton onClick={ handleDismiss } />
		</Notice.Root>
	);
}
