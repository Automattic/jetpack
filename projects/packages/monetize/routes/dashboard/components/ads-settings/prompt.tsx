import { CONNECTION_FROM } from '@automattic/jetpack-connection/connection-from';
import { getUserConnectionUrl } from '@automattic/jetpack-connection/get-user-connection-url';
import { __, _x } from '@wordpress/i18n';
import { Button, ButtonLink, Notice, Text } from '@wordpress/ui';
import { useCallback } from 'react';
import { getSectionState } from '../../data/state';
import { trackBannerClick } from '../../data/tracking';
import { useAdsAccount, useJoinWordAds } from '../../data/wordads';
import { PromptCard, START_TEXT, UnsafeNotice, UpsellCard } from '../ads/status';
import type { AdsSettingsData } from '../../data/ads-settings-data';

const trackConnectClick = () => trackBannerClick( 'connect' );
const trackUpgradeClick = () => trackBannerClick( 'upgrade' );

/**
 * Says the host forces ads on or off, so the Ads switch can't change.
 *
 * @param props          - Component props.
 * @param props.override - Which way the host forces them.
 * @return The notice.
 */
export function HostOverrideNotice( { override }: { override: 'active' | 'inactive' } ) {
	return (
		<Notice.Root intent="info">
			<Notice.Description>
				{ override === 'active'
					? __( 'Enabled by your host or site administrator.', 'jetpack-monetize' )
					: __( 'Disabled by your host or site administrator.', 'jetpack-monetize' ) }
			</Notice.Description>
		</Notice.Root>
	);
}

/**
 * What Settings shows instead of the Ads options without a WordAds plan, matching the Ads tab.
 *
 * @param props      - Component props.
 * @param props.data - The Settings tab's server data.
 * @return The upgrade card, the connect card without a connected owner, or why neither would help.
 */
export function AdsPrompt( { data }: { data: AdsSettingsData } ) {
	// An upgrade can't turn on ads the host keeps off.
	if ( data.moduleOverride === 'inactive' ) {
		return <HostOverrideNotice override="inactive" />;
	}

	if ( data.hasConnectedOwner ) {
		return <UpsellCard onUpgradeClick={ trackUpgradeClick } />;
	}

	return (
		<PromptCard title={ __( 'Upgrade and start earning', 'jetpack-monetize' ) }>
			<Text>
				{ __(
					'Connect your WordPress.com account to upgrade and generate income with high-quality ads.',
					'jetpack-monetize'
				) }
			</Text>
			<ButtonLink
				variant="solid"
				href={ getUserConnectionUrl( {
					from: CONNECTION_FROM.jetpackMonetizeSettings,
					redirect_url: window.location.href,
				} ) }
				onClick={ trackConnectClick }
			>
				{ _x(
					'Connect',
					'A caption for a button to connect a user account to access paid features.',
					'jetpack-monetize'
				) }
			</ButtonLink>
		</PromptCard>
	);
}

/**
 * Simple's way to join WordAds, which the site must do before it can switch ads on.
 *
 * @param props                  - Component props.
 * @param props.withUnsafeNotice - Show why WordPress.com won't serve ads, unless the page already does.
 * @return The prompt.
 */
export function JoinPrompt( { withUnsafeNotice = true }: { withUnsafeNotice?: boolean } ) {
	const { data: account } = useAdsAccount();
	const join = useJoinWordAds();
	const { mutate } = join;
	const onJoin = useCallback( () => mutate(), [ mutate ] );
	const canJoin = Boolean(
		getSectionState< { canJoinWordAds?: boolean } >( 'ads' )?.canJoinWordAds
	);

	return (
		<PromptCard title={ __( 'Join WordAds', 'jetpack-monetize' ) }>
			{ withUnsafeNotice && <UnsafeNotice /> }
			<Text>{ START_TEXT() }</Text>
			{ join.isError && (
				<Notice.Root intent="error">
					<Notice.Description>
						{ join.error.message ||
							__( 'Your site could not join. Please try again.', 'jetpack-monetize' ) }
					</Notice.Description>
				</Notice.Root>
			) }
			{ canJoin ? (
				<Button
					variant="solid"
					onClick={ onJoin }
					loading={ join.isPending }
					disabled={ join.isPending || Boolean( account?.unsafe ) }
				>
					{ __( 'Join WordAds', 'jetpack-monetize' ) }
				</Button>
			) : (
				<Text>{ __( 'Only the site owner can join WordAds.', 'jetpack-monetize' ) }</Text>
			) }
		</PromptCard>
	);
}
