import { SelectControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { Card, CollapsibleCard, Stack, Text } from '@wordpress/ui';
import FreeTierNotice from '../free-tier-notice';
import type { LibraryItemPrivacy } from '../../types/library';
import type { ReactElement } from 'react';

type Props = {
	privacy: LibraryItemPrivacy;
	displayEmbed: boolean;
	allowDownloads: boolean;
	shareMenuDisabledForSite?: boolean;
	downloadDisabledForSite?: boolean;
	showPlanChangeNotice?: boolean;
	onChange: ( partial: {
		privacy?: LibraryItemPrivacy;
		displayEmbed?: boolean;
		allowDownloads?: boolean;
	} ) => void;
};

// Hoisted so the copy stays one `__()` call with a string literal for POT extraction.
const PLAN_CHANGE_MESSAGE = __(
	'This video is private. Videos uploaded on a higher VideoPress plan become private when the site moves to a plan without VideoPress. Upgrade to restore access.',
	'jetpack-videopress-pkg'
);

const PRIVACY_OPTIONS: { label: string; value: LibraryItemPrivacy }[] = [
	{ label: __( 'Site default', 'jetpack-videopress-pkg' ), value: 'site-default' },
	{ label: __( 'Public', 'jetpack-videopress-pkg' ), value: 'public' },
	{ label: __( 'Private', 'jetpack-videopress-pkg' ), value: 'private' },
];

/**
 * Form card for privacy and sharing controls: a privacy SelectControl
 * and two ToggleControls for sharing and downloads.
 *
 * Collapsible, and collapsed by default. These are set-once settings that sit
 * beside the read-outs, so leaving all three expanded made the right-hand
 * column 400px taller than the canvas it sits next to. The current privacy
 * value rides in the header via `CollapsibleCard.HeaderDescription`, so
 * collapsing costs no information at a glance — you still see "Public" or
 * "Private" without opening anything.
 *
 * @param props                          - Component props.
 * @param props.privacy                  - Current privacy value.
 * @param props.displayEmbed             - Whether the share menu is displayed.
 * @param props.allowDownloads           - Whether downloads are allowed.
 * @param props.shareMenuDisabledForSite - Whether the site setting hides the share menu on every video.
 * @param props.downloadDisabledForSite  - Whether the site setting turns off downloads on every video.
 * @param props.showPlanChangeNotice     - Whether to explain that a private video may have come from a plan change.
 * @param props.onChange                 - Partial-update handler from the form hook.
 * @return The card element.
 */
export default function PrivacySharingCard( {
	privacy,
	displayEmbed,
	allowDownloads,
	shareMenuDisabledForSite = false,
	downloadDisabledForSite = false,
	showPlanChangeNotice = false,
	onChange,
}: Props ): ReactElement {
	const currentPrivacyLabel =
		PRIVACY_OPTIONS.find( option => option.value === privacy )?.label ?? '';

	return (
		<>
			{ showPlanChangeNotice && (
				<FreeTierNotice message={ PLAN_CHANGE_MESSAGE } location="video_privacy" />
			) }
			<CollapsibleCard.Root>
				<CollapsibleCard.Header>
					<Stack direction="row" gap="sm" align="center" justify="space-between">
						<Card.Title>{ __( 'Privacy & sharing', 'jetpack-videopress-pkg' ) }</Card.Title>
						<CollapsibleCard.HeaderDescription>
							<Text className="vp-video-details__summary">{ currentPrivacyLabel }</Text>
						</CollapsibleCard.HeaderDescription>
					</Stack>
				</CollapsibleCard.Header>
				<CollapsibleCard.Content>
					<Stack direction="column" gap="md">
						<SelectControl
							__nextHasNoMarginBottom
							label={ __( 'Privacy', 'jetpack-videopress-pkg' ) }
							value={ privacy }
							options={ PRIVACY_OPTIONS }
							onChange={ next => onChange( { privacy: next as LibraryItemPrivacy } ) }
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Share', 'jetpack-videopress-pkg' ) }
							help={
								shareMenuDisabledForSite
									? __(
											'Sharing is turned off for all videos in VideoPress Settings.',
											'jetpack-videopress-pkg'
										)
									: __(
											'Display share menu and allow viewers to copy a link or embed this video',
											'jetpack-videopress-pkg',
											// @ts-expect-error Dummy arg to avoid bad minification; ignored at runtime.
											/* dummy arg to avoid bad minification */ 0
										)
							}
							checked={ displayEmbed && ! shareMenuDisabledForSite }
							disabled={ shareMenuDisabledForSite }
							onChange={ next => onChange( { displayEmbed: next } ) }
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Allow downloads', 'jetpack-videopress-pkg' ) }
							help={
								downloadDisabledForSite
									? __(
											'Downloads are turned off for all videos in VideoPress Settings.',
											'jetpack-videopress-pkg'
										)
									: __(
											'Let viewers download this video to their device.',
											'jetpack-videopress-pkg',
											// @ts-expect-error Dummy arg to avoid bad minification; ignored at runtime.
											/* dummy arg to avoid bad minification */ 0
										)
							}
							checked={ allowDownloads && ! downloadDisabledForSite }
							disabled={ downloadDisabledForSite }
							onChange={ next => onChange( { allowDownloads: next } ) }
						/>
					</Stack>
				</CollapsibleCard.Content>
			</CollapsibleCard.Root>
		</>
	);
}
