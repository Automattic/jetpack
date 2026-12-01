import getRedirectUrl from '@automattic/jetpack-components/tools/jp-redirect';
import { __ } from '@wordpress/i18n';
import { ButtonLink, Card, Notice, Stack, Text } from '@wordpress/ui';
import { getPageData } from '../../data/state';
import { trackAdsEvent } from '../../data/tracking';
import { useAdsAccount } from '../../data/wordads';
import type { UnsafeReason } from '../../data/wordads';
import type { ReactNode } from 'react';

const UNSAFE_MESSAGES: Record< UnsafeReason, () => string > = {
	mature: () =>
		__(
			'Your site has been identified as serving mature content. Advertisers only want family-friendly sites in the program.',
			'jetpack-monetize'
		),
	spam: () =>
		__(
			'Your site has been identified as serving automatically created or copied content, so it can’t show ads.',
			'jetpack-monetize'
		),
	private: () =>
		__(
			'Your site is private. It needs to be public so that visitors can see the ads.',
			'jetpack-monetize'
		),
	other: () => __( 'Your site can’t take part in the ads program.', 'jetpack-monetize' ),
};

const trackUpgradeClick = () => trackAdsEvent( 'upgrade_click' );

/**
 * What a plan with ads lets the site do, for the cards that start ads.
 *
 * @return The text.
 */
export const START_TEXT = () =>
	__(
		'Top ad suppliers bid against each other to show their ads on your site, maximizing your revenue. Your plan lets you start right away, with no review.',
		'jetpack-monetize'
	);

/**
 * Why WordPress.com won't serve ads on the site, if it says so.
 *
 * @return The notice, or nothing.
 */
export function UnsafeNotice() {
	const { data: account } = useAdsAccount();

	if ( ! account?.unsafe ) {
		return null;
	}

	return (
		<Notice.Root intent="warning">
			<Notice.Description>{ UNSAFE_MESSAGES[ account.unsafe ]() }</Notice.Description>
			{ account.unsafe === 'mature' && (
				<Notice.Actions>
					<Notice.ActionLink href={ getRedirectUrl( 'wordads-family-safe-sites' ) } openInNewTab>
						{ __( 'Learn more', 'jetpack-monetize' ) }
					</Notice.ActionLink>
				</Notice.Actions>
			) }
		</Notice.Root>
	);
}

/**
 * A card that offers the next step toward showing ads.
 *
 * @param props          - Component props.
 * @param props.title    - The card's heading.
 * @param props.children - The message and its action.
 * @return The card.
 */
export function PromptCard( { title, children }: { title: string; children: ReactNode } ) {
	return (
		<Card.Root>
			<Card.Header>
				<Card.Title render={ <h2 /> }>{ title }</Card.Title>
			</Card.Header>
			<Card.Content>
				<Stack direction="column" gap="md" align="start">
					{ children }
				</Stack>
			</Card.Content>
		</Card.Root>
	);
}

/**
 * What a plan with ads brings, and the way to it.
 *
 * @param props                - Component props.
 * @param props.onUpgradeClick - Records the upgrade click.
 * @return The card.
 */
export function UpsellCard( {
	onUpgradeClick = trackUpgradeClick,
}: {
	onUpgradeClick?: () => void;
} ) {
	const { upgradeUrl } = getPageData();

	return (
		<PromptCard title={ __( 'Upgrade and start earning', 'jetpack-monetize' ) }>
			<Text>
				{ __(
					'Make money each time someone visits your site by displaying ads on all your posts and pages.',
					'jetpack-monetize'
				) }
			</Text>
			{ upgradeUrl && (
				<ButtonLink variant="solid" href={ upgradeUrl } onClick={ onUpgradeClick }>
					{ __( 'Upgrade', 'jetpack-monetize' ) }
				</ButtonLink>
			) }
		</PromptCard>
	);
}
