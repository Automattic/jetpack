import apiFetch from '@wordpress/api-fetch';
import { useEffect, useMemo, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import { Button, Dialog, IconButton } from '@wordpress/ui';
import { AgentTeaserVideoSection } from '../../../wpcom-agent-teaser/js/agent-teaser-video-section.tsx';
import {
	CLICK_EVENT,
	DISMISS_EVENT,
	IMPRESSION_EVENT,
	difmOfferDismissProps,
	recordDifmOfferEvent,
} from '../difm-offer/tracks.ts';
import { agentTeaserBannerTracksProps, agentTeaserDismissalRequest } from './tracks.ts';

import '../difm-offer/style.scss';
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
		<div className="ai-launchpad-difm-offer ai-launchpad-agent-teaser">
			<div className="ai-launchpad-difm-offer__content">
				<img className="ai-launchpad-difm-offer__image" src={ offer.image_url } alt="" />
				<div className="ai-launchpad-difm-offer__body">
					<h2 className="ai-launchpad-difm-offer__title">
						{ __( 'Your dream site is just a prompt away', 'jetpack-mu-wpcom' ) }
					</h2>
					<p className="ai-launchpad-difm-offer__description">
						{ __(
							'Describe your site idea and watch it build, customize, and launch your site. Included in every paid plan.',
							'jetpack-mu-wpcom'
						) }
					</p>
				</div>
				<Dialog.Root>
					<Dialog.Trigger
						render={
							<Button
								className="ai-launchpad-difm-offer__cta"
								variant="outline"
								tone="neutral"
								size="compact"
							/>
						}
						onClick={ () => recordDifmOfferEvent( CLICK_EVENT, tracksProps ) }
					>
						{ __( 'Explore the AI Website Builder', 'jetpack-mu-wpcom' ) }
					</Dialog.Trigger>
					{ /* The wizard's portal class lifts the dialog and its tooltips above the admin bar and menu. */ }
					{ /* Focus on the heading: its name is read first, no control looks selected, and the keys scroll the content. */ }
					<Dialog.Popup
						className="ai-launchpad-agent-teaser__popup"
						initialFocus={ titleRef }
						size="large"
						portal={ <Dialog.Portal className="ai-launchpad-wizard__portal" /> }
					>
						<Dialog.CloseIconButton className="ai-launchpad-agent-teaser__close" />
						<Dialog.Content className="ai-launchpad-agent-teaser__dialog-content">
							{ /* The popup mounts only while the dialog is open, so the section's view event records each opening. */ }
							<AgentTeaserVideoSection
								section="site-setup-dialog"
								renderTitle={ <Dialog.Title ref={ titleRef } tabIndex={ -1 } /> }
								upgradeUrl={ offer.upgrade_url }
								videoUrl={ offer.video_url }
								posterUrl={ offer.image_url }
								tourUrl={ offer.tour_url }
							/>
						</Dialog.Content>
					</Dialog.Popup>
				</Dialog.Root>
			</div>
			<IconButton
				className="ai-launchpad-difm-offer__dismiss"
				variant="minimal"
				tone="neutral"
				size="small"
				icon={ closeSmall }
				label={ __( 'Dismiss', 'jetpack-mu-wpcom' ) }
				onClick={ handleDismiss }
			/>
		</div>
	);
}
