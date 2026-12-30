import { formatCurrency, formatNumber } from '@automattic/number-formatters';
import { DataViews } from '@wordpress/dataviews';
import { createInterpolateElement } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ButtonLink, Card, Link, Notice, Spinner, Stack, Text } from '@wordpress/ui';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { SUBSCRIBERS_PER_PAGE, usePaidSubscriptions } from '../../data/subscribers';
import { trackSubscribersEvent } from '../../data/tracking';
import { getDocUrl } from '../overview/docs';
import CancelDialog from './cancel-dialog';
import DetailsDialog from './details-dialog';
import { getExportUrl, intervalLabel, isOneTime, startDateLabel } from './subscriptions';
import type { PaidSubscription } from '../../data/subscribers';
import type { Action, Field, View } from '@wordpress/dataviews';
import './style.scss';

// WordPress.com only pages, at a fixed size: no sorting, filtering or hiding.
const FIXED = { enableSorting: false, enableHiding: false, filterBy: false } as const;

const DEFAULT_VIEW: View = {
	type: 'table',
	page: 1,
	perPage: SUBSCRIBERS_PER_PAGE,
	titleField: 'subscriber',
	fields: [ 'plan', 'type', 'total', 'since' ],
	layout: { enableMoving: false },
};

const DEFAULT_LAYOUTS = { table: {} };

const CONFIG = { perPageSizes: [ SUBSCRIBERS_PER_PAGE ] };

/**
 * The subscriber column: their name, with their email under it.
 *
 * @param props      - Field render props.
 * @param props.item - The subscription.
 * @return The cell.
 */
function SubscriberCell( { item }: { item: PaidSubscription } ) {
	return (
		<Stack direction="column" gap="xs" className="jp-monetize-cell-text">
			<span>{ item.name || item.email }</span>
			{ item.name && item.email && <Text variant="body-sm">{ item.email }</Text> }
		</Stack>
	);
}

/**
 * The plan column.
 *
 * @param props      - Field render props.
 * @param props.item - The subscription.
 * @return The cell.
 */
function PlanCell( { item }: { item: PaidSubscription } ) {
	return (
		<span className="jp-monetize-cell-text jp-monetize-cell-text--fit">{ item.planTitle }</span>
	);
}

/**
 * A row's key.
 *
 * @param item - The subscription.
 * @return The key.
 */
function getItemId( item: PaidSubscription ): string {
	return String( item.id );
}

/**
 * The table's columns.
 *
 * @return The fields.
 */
function useFields(): Field< PaidSubscription >[] {
	return useMemo(
		() => [
			{
				id: 'subscriber',
				label: __( 'Subscriber', 'jetpack-monetize' ),
				getValue: ( { item } ) => item.name || item.email,
				render: SubscriberCell,
				...FIXED,
			},
			{
				id: 'plan',
				label: __( 'Plan', 'jetpack-monetize' ),
				getValue: ( { item } ) => item.planTitle,
				render: PlanCell,
				...FIXED,
			},
			{
				id: 'type',
				label: __( 'Type', 'jetpack-monetize' ),
				getValue: ( { item } ) => intervalLabel( item ),
				...FIXED,
			},
			{
				id: 'total',
				label: __( 'Total paid', 'jetpack-monetize' ),
				getValue: ( { item } ) => formatCurrency( item.allTimeTotal, item.currency ),
				...FIXED,
			},
			{
				id: 'since',
				label: __( 'Since', 'jetpack-monetize' ),
				getValue: ( { item } ) => startDateLabel( item ),
				...FIXED,
			},
		],
		[]
	);
}

/**
 * The Paid subscribers tab: everyone with an active subscription or one-time payment.
 *
 * @return The tab.
 */
export default function Subscribers() {
	const [ view, setView ] = useState< View >( DEFAULT_VIEW );
	const page = view.page ?? 1;
	const { data, isError, error, isFetching, isPlaceholderData, refetch } =
		usePaidSubscriptions( page );
	const [ viewing, setViewing ] = useState< PaidSubscription | null >( null );
	const [ cancelling, setCancelling ] = useState< PaidSubscription | null >( null );
	const fields = useFields();
	const exportUrl = getExportUrl();

	const total = data?.total ?? 0;
	const totalPages = Math.max( 1, Math.ceil( total / SUBSCRIBERS_PER_PAGE ) );

	// Cancelling the last row of the last page leaves that page empty.
	useEffect( () => {
		if ( data && ! isPlaceholderData && page > totalPages ) {
			setView( current => ( { ...current, page: totalPages } ) );
		}
	}, [ data, isPlaceholderData, page, totalPages ] );

	const openDetails = useCallback( ( subscription: PaidSubscription ) => {
		trackSubscribersEvent( 'details_view' );
		setViewing( subscription );
	}, [] );
	const closeDetails = useCallback( () => setViewing( null ), [] );
	const closeCancel = useCallback( () => setCancelling( null ), [] );
	const retry = useCallback( () => refetch(), [ refetch ] );
	const onExportClick = useCallback( () => trackSubscribersEvent( 'export_click' ), [] );

	const actions = useMemo< Action< PaidSubscription >[] >(
		() => [
			{
				id: 'view',
				label: __( 'View', 'jetpack-monetize' ),
				callback: ( [ item ] ) => openDetails( item ),
			},
			{
				id: 'cancel',
				label: ( [ item ] ) =>
					item && isOneTime( item )
						? __( 'Remove payment', 'jetpack-monetize' )
						: __( 'Cancel payment', 'jetpack-monetize' ),
				callback: ( [ item ] ) => setCancelling( item ),
			},
		],
		[ openDetails ]
	);

	let content;
	if ( isError && ! data ) {
		content = (
			<Notice.Root intent="error">
				<Notice.Description>
					{ error.message ||
						__(
							'Your paid subscribers could not be loaded. Please try again.',
							'jetpack-monetize'
						) }
				</Notice.Description>
				<Notice.Actions>
					<Notice.ActionButton onClick={ retry } loading={ isFetching } disabled={ isFetching }>
						{ __( 'Try again', 'jetpack-monetize' ) }
					</Notice.ActionButton>
				</Notice.Actions>
			</Notice.Root>
		);
	} else if ( ! data ) {
		content = (
			<Stack direction="row" justify="center" className="jp-monetize-loading">
				<Spinner />
			</Stack>
		);
	} else if ( ! total && ! isPlaceholderData ) {
		content = (
			<Text>
				{ createInterpolateElement(
					__(
						'You don’t have any paid subscribers yet. Learn how to <payments>collect payments</payments> or <newsletter>start a paid newsletter</newsletter>.',
						'jetpack-monetize'
					),
					{
						payments: <Link href={ getDocUrl( 'payments' ) } openInNewTab />,
						newsletter: <Link href={ getDocUrl( 'paidNewsletter' ) } openInNewTab />,
					}
				) }
			</Text>
		);
	} else {
		// The previous page's rows stand in while a page loads, but not once it fails.
		const pageFailed = isError && isPlaceholderData;
		content = (
			<Stack direction="column" gap="md">
				{ isError && (
					<Notice.Root intent="error">
						<Notice.Description>
							{ error.message ||
								__( 'This page could not be loaded. Please try again.', 'jetpack-monetize' ) }
						</Notice.Description>
						<Notice.Actions>
							<Notice.ActionButton onClick={ retry } loading={ isFetching } disabled={ isFetching }>
								{ __( 'Try again', 'jetpack-monetize' ) }
							</Notice.ActionButton>
						</Notice.Actions>
					</Notice.Root>
				) }
				<div className="jp-monetize-subscribers__table">
					<DataViews< PaidSubscription >
						data={ pageFailed ? [] : data.subscriptions }
						fields={ fields }
						view={ view }
						onChangeView={ setView }
						actions={ actions }
						getItemId={ getItemId }
						onClickItem={ openDetails }
						isLoading={ isPlaceholderData && ! pageFailed }
						paginationInfo={ { totalItems: total, totalPages } }
						defaultLayouts={ DEFAULT_LAYOUTS }
						config={ CONFIG }
						search={ false }
					/>
				</div>
			</Stack>
		);
	}

	return (
		<Card.Root>
			<Card.Header>
				<Stack direction="row" gap="md" align="center" justify="space-between">
					<Card.Title render={ <h2 /> }>
						{ total
							? sprintf(
									/* translators: %s: the number of paid subscribers. */
									__( 'Paid subscribers (%s)', 'jetpack-monetize' ),
									formatNumber( total )
								)
							: __( 'Paid subscribers', 'jetpack-monetize' ) }
					</Card.Title>
					{ exportUrl && total > 0 && (
						<ButtonLink
							size="compact"
							variant="outline"
							tone="neutral"
							href={ exportUrl }
							openInNewTab
							onClick={ onExportClick }
						>
							{ __( 'Export as CSV', 'jetpack-monetize' ) }
						</ButtonLink>
					) }
				</Stack>
			</Card.Header>
			<Card.Content>{ content }</Card.Content>
			{ viewing && ! cancelling && (
				<DetailsDialog
					subscription={ viewing }
					onClose={ closeDetails }
					onCancel={ setCancelling }
				/>
			) }
			{ cancelling && (
				<CancelDialog
					subscription={ cancelling }
					onClose={ closeCancel }
					onCancelled={ closeDetails }
				/>
			) }
		</Card.Root>
	);
}
