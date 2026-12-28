import { formatCurrency } from '@automattic/number-formatters';
import { createInterpolateElement } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { Card, Link, Notice, Skeleton, Stack, Text } from '@wordpress/ui';
import { useCallback } from 'react';
import { useMembershipsEarnings } from '../../data/memberships';
import { getPageData } from '../../data/state';
import { getTabHref } from '../../data/tabs';
import { trackFeeUpgradeClick } from '../../data/tracking';
import { getOverviewState } from './state';
import type { TabValue } from '../../data/tabs';

/**
 * The fee upgrade URL, returning to the tab it was opened from rather than Overview.
 *
 * @param url - The URL, whose `redirect_to` and `back_to` open Overview.
 * @param tab - The tab the link shows on.
 * @return The URL.
 */
function returnToTab( url: string, tab: TabValue ): string {
	try {
		const parsed = new URL( url );
		for ( const param of [ 'redirect_to', 'back_to' ] ) {
			const back = parsed.searchParams.get( param );
			if ( back && tab !== 'overview' ) {
				parsed.searchParams.set( param, new URL( getTabHref( tab ), back ).href );
			}
		}
		return parsed.href;
	} catch {
		return url;
	}
}

/**
 * The fee the plan takes from each payment, and where to lower it.
 *
 * @param props            - Component props.
 * @param props.commission - The fee as a fraction.
 * @param props.tab        - The tab it shows on, for Tracks.
 * @return The note.
 */
export function CommissionFees( {
	commission,
	tab,
}: {
	commission: number;
	tab: 'overview' | 'payments';
} ) {
	const onUpgradeClick = useCallback(
		() => trackFeeUpgradeClick( tab, commission ),
		[ tab, commission ]
	);
	const overviewState = getOverviewState();

	if ( overviewState.isWpcomStaging ) {
		return null;
	}

	const { upgradeUrl } = getPageData();
	const { upgradeCommission, feeUpgradeUrl } = overviewState;

	return (
		<Text variant="body-sm">
			{ createInterpolateElement(
				sprintf(
					/* translators: %d: the transaction fee, as a percentage. */
					__(
						'With your current plan, the transaction fee for payments is %d%% (+ <link>Stripe fees</link>; currency exchange fees can apply).',
						'jetpack-monetize'
					),
					Math.round( commission * 100 )
				),
				{ link: <Link href="https://stripe.com/pricing" openInNewTab /> }
			) }
			{ commission > upgradeCommission && upgradeUrl && (
				<>
					{ ' ' }
					<Link
						href={ feeUpgradeUrl ? returnToTab( feeUpgradeUrl, tab ) : upgradeUrl }
						onClick={ onUpgradeClick }
					>
						{ __( 'Upgrade to lower it.', 'jetpack-monetize' ) }
					</Link>
				</>
			) }
		</Text>
	);
}

/**
 * What the site has earned from payments.
 *
 * @return The card.
 */
export default function EarningsCard() {
	const { data: earnings, isError, error } = useMembershipsEarnings();

	const figures = [
		{
			label: _x( 'Total earnings', 'Sum of earnings', 'jetpack-monetize' ),
			value: earnings?.total,
		},
		{
			label: _x( 'Last 30 days', 'Sum of earnings over last 30 days', 'jetpack-monetize' ),
			value: earnings?.lastMonth,
		},
		{
			label: _x(
				'Projected earnings (next 30 days)',
				'Forecast for the subscriptions due in the next 30 days',
				'jetpack-monetize'
			),
			value: earnings?.forecast,
		},
	];

	return (
		<Card.Root>
			<Card.Header>
				<Card.Title render={ <h2 /> }>{ __( 'Earnings', 'jetpack-monetize' ) }</Card.Title>
			</Card.Header>
			<Card.Content>
				{ isError ? (
					<Notice.Root intent="error">
						<Notice.Description>
							{ error.message ||
								__( 'Your earnings could not be loaded. Please try again.', 'jetpack-monetize' ) }
						</Notice.Description>
					</Notice.Root>
				) : (
					<Stack direction="column" gap="lg">
						<div className="jp-monetize-overview__figures">
							{ figures.map( ( { label, value } ) => (
								<Stack key={ label } direction="column" gap="xs">
									<Text variant="body-sm">{ label }</Text>
									{ earnings ? (
										<Text variant="heading-xl">
											{ formatCurrency( value ?? 0, earnings.currency ) }
										</Text>
									) : (
										<Skeleton className="jp-monetize-overview__figure-placeholder" />
									) }
								</Stack>
							) ) }
						</div>
						{ earnings && earnings.commission !== null && (
							<CommissionFees commission={ earnings.commission } tab="overview" />
						) }
					</Stack>
				) }
			</Card.Content>
		</Card.Root>
	);
}
