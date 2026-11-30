import { isSimpleSite } from '@automattic/jetpack-script-data';
import { __ } from '@wordpress/i18n';
import { Button, Notice, Text } from '@wordpress/ui';
import { useCallback } from 'react';
import { getAdsSettingsData } from '../../data/ads-settings-data';
import { showSuccessSnackbar } from '../../data/notices';
import { trackAdsEvent } from '../../data/tracking';
import { useAdsSettings } from '../../data/use-ads-settings';
import { useWpcomAdsSync } from '../../data/use-wpcom-ads-settings';
import useWpcomConnection from '../../data/use-wpcom-connection';
import { useAdsAccount } from '../../data/wordads';
import { HostOverrideNotice, JoinPrompt } from '../ads-settings/prompt';
import { AdsTerms, AdsTermsError, useAdsSwitch } from '../ads-settings/terms';
import { PromptCard, START_TEXT } from './status';

/**
 * Turns ads on, agreeing to the terms, for a plan that includes them.
 *
 * @return The card.
 */
function EnableCard() {
	const { canUseWpcom } = useWpcomConnection();
	const requestSync = useWpcomAdsSync( canUseWpcom );
	const { values, loadError, saveError, saving, setModuleActive } = useAdsSettings( requestSync );
	const { setActive, isSigningTerms, termsError } = useAdsSwitch( setModuleActive );
	const isPending = saving.has( 'wordads' ) || isSigningTerms;

	const onEnable = useCallback( async () => {
		trackAdsEvent( 'enable_click' );
		if ( await setActive( true ) ) {
			showSuccessSnackbar( __( 'Ads enabled.', 'jetpack-monetize' ) );
		}
	}, [ setActive ] );

	return (
		<PromptCard title={ __( 'Start earning from ads', 'jetpack-monetize' ) }>
			<Text>{ START_TEXT() }</Text>
			{ getAdsSettingsData()?.moduleOverride === 'inactive' ? (
				<HostOverrideNotice override="inactive" />
			) : (
				<>
					<AdsTerms />
					{ loadError && (
						<Notice.Root intent="error">
							<Notice.Description>
								{ __( 'The Ads settings could not be loaded.', 'jetpack-monetize' ) }
							</Notice.Description>
						</Notice.Root>
					) }
					{ termsError && <AdsTermsError /> }
					{ saveError && (
						<Notice.Root intent="error">
							<Notice.Description>
								{ __( 'Ads could not be enabled. Please try again.', 'jetpack-monetize' ) }
							</Notice.Description>
						</Notice.Root>
					) }
					<Button
						variant="solid"
						onClick={ onEnable }
						loading={ isPending }
						disabled={ ! values || isPending }
					>
						{ __( 'Enable ads', 'jetpack-monetize' ) }
					</Button>
				</>
			) }
		</PromptCard>
	);
}

/**
 * The way to start showing ads with a plan that includes them: joining on Simple, then turning them on.
 *
 * @return The card.
 */
export default function StartCard() {
	const { data: account } = useAdsAccount();

	// A Simple site that joined and then switched ads off only needs turning on.
	if ( isSimpleSite() && ! account?.approved ) {
		return <JoinPrompt withUnsafeNotice={ false } />;
	}

	return <EnableCard />;
}
