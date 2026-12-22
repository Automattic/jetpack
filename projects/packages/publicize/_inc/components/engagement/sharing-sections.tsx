import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
// POC: a relative import into the sibling package; a real version would export these from it.
import { useSettings, useStatus } from '../../../../sharing-likes/src/settings-app/data/queries';
import { getSharingLikesScriptData } from '../../../../sharing-likes/src/settings-app/script-data';
import { CommentLikesSection } from '../../../../sharing-likes/src/settings-app/sections/comment-likes-section';
import { LikeButtonsSection } from '../../../../sharing-likes/src/settings-app/sections/like-buttons-section';
import { OtherSettingsSection } from '../../../../sharing-likes/src/settings-app/sections/other-settings-section';
import { PlacementSection } from '../../../../sharing-likes/src/settings-app/sections/placement-section';
import { SharingButtonsSection } from '../../../../sharing-likes/src/settings-app/sections/sharing-buttons-section';
import type { JSX } from 'react';
import '../../../../sharing-likes/src/settings-app/style.scss';

/**
 * The sections from the old Settings › Sharing screen that belong to one goal.
 *
 * @param props       - Component props.
 * @param props.group - Which goal.
 * @return The sections.
 */
export default function SharingSections( {
	group,
}: {
	group: 'sharing' | 'reactions' | 'comment-likes';
} ): JSX.Element | null {
	const hasData = Boolean( getSharingLikesScriptData() );
	const status = useStatus();
	const settings = useSettings();

	if ( ! hasData ) {
		return (
			<Notice.Root intent="error">
				<Notice.Description>
					{ __(
						'These settings could not be loaded. Reload the page to try again.',
						'jetpack-publicize-pkg'
					) }
				</Notice.Description>
			</Notice.Root>
		);
	}

	if ( ! status || ! settings ) {
		return null;
	}

	if ( group === 'reactions' ) {
		return <LikeButtonsSection />;
	}

	if ( group === 'comment-likes' ) {
		return <CommentLikesSection />;
	}

	return (
		<>
			<SharingButtonsSection />
			{ status.placement && <PlacementSection /> }
			<OtherSettingsSection />
		</>
	);
}
