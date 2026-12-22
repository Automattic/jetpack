import { useCallback, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { XCreditIllustration } from '../components/feature-illustrations';
import { SectionCard } from '../components/section-card';
import { ToggleHeader } from '../components/section-toggle';
import { TextSetting } from '../components/text-setting';
import { useSettings } from '../data/queries';
import { useSaveSetting } from '../data/use-save-setting';
import type { JSX } from 'react';

/**
 * Credit on X: on while a username is saved. Switching it off clears the username.
 *
 * @return Section, or null when the setting is not offered.
 */
export function OtherSettingsSection(): JSX.Element | null {
	const settings = useSettings();
	const save = useSaveSetting();
	// Switched on, with no username saved yet.
	const [ wantsOn, setWantsOn ] = useState( false );
	const saved = settings?.twitter_site_tag ?? '';

	const onCheckedChange = useCallback(
		( next: boolean ) => {
			setWantsOn( next );
			if ( ! next && saved ) {
				save( 'twitter_site_tag', '' );
			}
		},
		[ save, saved ]
	);

	if ( ! settings || ! ( 'twitter_site_tag' in settings ) ) {
		return null;
	}

	const on = Boolean( saved ) || wantsOn;

	return (
		<SectionCard>
			<ToggleHeader
				title={ __( 'Credit on X', 'jetpack-sharing-likes' ) }
				label={ __( 'Name your X account when readers share to X', 'jetpack-sharing-likes' ) }
				description={ __( 'The link preview on X credits your account.', 'jetpack-sharing-likes' ) }
				toggle={ { checked: on, onCheckedChange } }
				illustration={ <XCreditIllustration /> }
			/>
			{ on && (
				<TextSetting
					settingKey="twitter_site_tag"
					label={ __( 'Your X username', 'jetpack-sharing-likes' ) }
					help={ __(
						'The account that owns this site, for example @example.',
						'jetpack-sharing-likes'
					) }
				/>
			) }
		</SectionCard>
	);
}
