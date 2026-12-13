import { __ } from '@wordpress/i18n';
import { Card, Notice, Stack, SwitchControl, Text } from '@wordpress/ui';
import { useCallback } from 'react';
import { getAdsSettingsData } from '../../data/ads-settings-data';
import { showSuccessSnackbar } from '../../data/notices';
import { trackAdsEvent } from '../../data/tracking';
import { useAdsSettings } from '../../data/use-ads-settings';
import { useWpcomAdsSync } from '../../data/use-wpcom-ads-settings';
import useWpcomConnection from '../../data/use-wpcom-connection';
import { HostOverrideNotice } from '../ads-settings/prompt';
import { AdsLoadError, AdsTerms, AdsTermsError, useAdsSwitch } from '../ads-settings/terms';
import TabLink from '../tab-link';
import { START_TEXT } from './status';
import type { TabValue } from '../../data/tabs';

/**
 * Turns ads on, agreeing to the terms, or off, for a plan that includes them; Settings has the rest.
 *
 * @param props         - Component props.
 * @param props.active  - Whether ads are on.
 * @param props.openTab - Opens another of the page's tabs.
 * @return The card.
 */
export default function SwitchCard( {
	active,
	openTab,
}: {
	active: boolean;
	openTab: ( tab: TabValue ) => void;
} ) {
	const { canUseWpcom } = useWpcomConnection();
	const requestSync = useWpcomAdsSync( canUseWpcom );
	const { values, loadError, saveError, saving, setModuleActive } = useAdsSettings( requestSync );
	const { setActive, isSigningTerms, termsError } = useAdsSwitch( setModuleActive );
	const override = getAdsSettingsData()?.moduleOverride;

	const onToggle = useCallback(
		async ( next: boolean ) => {
			if ( next ) {
				trackAdsEvent( 'enable_click' );
			}
			if ( await setActive( next ) ) {
				showSuccessSnackbar(
					next
						? __( 'Ads enabled.', 'jetpack-monetize' )
						: __( 'Ads disabled.', 'jetpack-monetize' )
				);
			}
		},
		[ setActive ]
	);

	return (
		<Card.Root>
			<Card.Header>
				<Stack direction="row" gap="md" align="center" justify="space-between">
					<Card.Title render={ <h2 /> }>
						{ active
							? __( 'Ads', 'jetpack-monetize' )
							: __( 'Start earning from ads', 'jetpack-monetize' ) }
					</Card.Title>
					<TabLink tab="settings" openTab={ openTab }>
						{ __( 'Ads settings', 'jetpack-monetize' ) }
					</TabLink>
				</Stack>
			</Card.Header>
			<Card.Content>
				<Stack direction="column" gap="md">
					{ ! active && <Text>{ START_TEXT() }</Text> }
					{ override ? (
						<HostOverrideNotice override={ override } />
					) : (
						<>
							{ ! active && <AdsTerms /> }
							{ loadError && <AdsLoadError /> }
							{ termsError && <AdsTermsError /> }
							{ saveError && (
								<Notice.Root intent="error">
									<Notice.Description>
										{ active
											? __( 'Ads could not be disabled. Please try again.', 'jetpack-monetize' )
											: __( 'Ads could not be enabled. Please try again.', 'jetpack-monetize' ) }
									</Notice.Description>
								</Notice.Root>
							) }
							<SwitchControl
								label={ __( 'Enable ads', 'jetpack-monetize' ) }
								checked={ isSigningTerms || ( values?.wordads ?? active ) }
								disabled={ ! values || saving.has( 'wordads' ) || isSigningTerms }
								onCheckedChange={ onToggle }
							/>
						</>
					) }
				</Stack>
			</Card.Content>
		</Card.Root>
	);
}
