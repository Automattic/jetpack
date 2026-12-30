import { __ } from '@wordpress/i18n';
import { lock as lockIcon } from '@wordpress/icons';
import { Badge, Button, Icon, Link, Spinner, Stack, Text } from '@wordpress/ui';
import clsx from 'clsx';
import { useId } from 'react';
import { PRODUCT_STATUSES } from '../../../constants';
import { PRODUCT_SLUGS } from '../../../data/constants';
import useProductsByOwnership from '../../../data/products/use-products-by-ownership';
import useLoadingAnnouncement from '../../../hooks/use-loading-announcement';
import { getStatusLabel, getStatusTone } from '../../product-card/status';
import styles from './style.module.scss';
import useOverviewStatus from './use-overview-status';
import type { StatusTone } from '../../product-card/status';
import type { ComponentProps, FC, ReactNode } from 'react';

type BadgeIntent = ComponentProps< typeof Badge >[ 'intent' ];

export type OverviewItemBadge = {
	label: string;
	intent: BadgeIntent;
};

export type OverviewItemLink = {
	label: string;
	href?: string;
	onClick?: () => void;
	ariaLabel?: string;
	// Only an action without a link can be disabled, as the product card's button is while it's busy.
	disabled?: boolean;
	// Whether it's busy with something the user asked for, not with loading.
	isActing?: boolean;
	openInNewTab?: boolean;
	// Shown to users who can't manage the product too.
	forEveryone?: boolean;
};

export type OverviewItemPlanLock = {
	reason: string;
	// What the product would offer once the plan allows it, shown disabled.
	actionLabel: string;
	// The host's Upgrade, left out when it sells nothing here.
	upgrade?: OverviewItemLink;
};

export type OverviewItemProps = {
	slug: JetpackModuleWithCard;
	admin: boolean;
	label: string;
	value?: string;
	valueTone?: 'good' | 'warning' | 'bad';
	badge?: OverviewItemBadge;
	action?: OverviewItemLink;
	upgrade?: OverviewItemLink;
	isLoading?: boolean;
	loadingLabel?: string;
	error?: { reason: string; onRetry: () => void };
	forcedOffReason?: string | null;
	planLock?: OverviewItemPlanLock | null;
	statusLabel?: string;
};

const TONE_INTENTS: Record< StatusTone, BadgeIntent > = {
	active: 'stable',
	warning: 'medium',
	error: 'high',
	inactive: 'none',
};

/**
 * Whether the product is working, so its item needs no status badge beside its value.
 *
 * @param {JetpackModuleWithCard} slug   - The product slug.
 * @param {string | undefined}    status - The product status, undefined while it loads.
 * @return {boolean} Whether the product is working.
 */
export const isHealthyStatus = ( slug: JetpackModuleWithCard, status?: string ): boolean => {
	switch ( status ) {
		case undefined:
		case PRODUCT_STATUSES.ACTIVE:
		case PRODUCT_STATUSES.CAN_UPGRADE:
			return true;
		// Protect reports found threats as "needs attention", but its value already shows them.
		case PRODUCT_STATUSES.NEEDS_ATTENTION__WARNING:
		case PRODUCT_STATUSES.NEEDS_ATTENTION__ERROR:
			return slug === PRODUCT_SLUGS.PROTECT;
		default:
			return false;
	}
};

/**
 * The product's own status as a badge, and whether the product is working.
 *
 * @param {JetpackModuleWithCard} slug - The product slug.
 * @return {{badge: OverviewItemBadge, isHealthy: boolean}} The badge and whether the product is working.
 */
const useStatusBadge = ( slug: JetpackModuleWithCard ) => {
	const {
		data: { ownedProducts },
	} = useProductsByOwnership();
	const status = useOverviewStatus( slug );
	const isOwned = !! ownedProducts?.includes( slug );

	return {
		badge: {
			label: getStatusLabel( status, isOwned, false ),
			intent: TONE_INTENTS[ getStatusTone( status, isOwned, false ) ],
		},
		isHealthy: isHealthyStatus( slug, status ),
	};
};

/**
 * An Overview item: one value or status badge, and one link.
 *
 * @param {OverviewItemProps} props - Component props.
 * @return {import('react').JSX.Element} The item.
 */
const OverviewItem: FC< OverviewItemProps > = ( {
	slug,
	admin,
	label,
	value,
	valueTone,
	badge,
	action,
	upgrade,
	isLoading = false,
	loadingLabel,
	error,
	forcedOffReason,
	planLock,
	statusLabel,
} ) => {
	const { badge: ownStatusBadge, isHealthy } = useStatusBadge( slug );
	const reasonId = useId();
	const loadingAnnouncement = useLoadingAnnouncement( !! action?.disabled, !! action?.isActing );
	// A host that forced the product off has the last word, whatever the plan.
	const lock = forcedOffReason ? null : planLock;
	let statusBadge = ownStatusBadge;
	if ( forcedOffReason ) {
		statusBadge = { label: forcedOffReason, intent: 'medium' };
	} else if ( lock ) {
		statusBadge = { label: lock.reason, intent: 'medium' };
	} else if ( statusLabel ) {
		statusBadge = { ...ownStatusBadge, label: statusLabel };
	}
	const showsStatus = ! isHealthy || !! forcedOffReason || !! lock;
	const statusBadgeId = lock ? reasonId : undefined;
	const shownUpgrade = lock ? lock.upgrade : upgrade;

	const productLinks: ReactNode[] = [];
	if ( admin && lock ) {
		productLinks.push(
			<Button
				key="action"
				variant="minimal"
				size="small"
				disabled
				// No badge says why while the item loads.
				aria-describedby={ isLoading ? undefined : reasonId }
				className={ styles[ 'locked-action' ] }
			>
				{ lock.actionLabel }
			</Button>
		);
	} else if ( ( admin || action?.forEveryone ) && action && ! forcedOffReason ) {
		const actionLink = (
			<Link
				key="action"
				{ ...( action.href
					? { href: action.href, onClick: action.onClick, openInNewTab: action.openInNewTab }
					: {
							render: (
								<Button
									variant="unstyled"
									onClick={ action.onClick }
									disabled={ action.disabled }
									loading={ action.disabled }
									loadingAnnouncement={ loadingAnnouncement }
								/>
							),
						} ) }
				aria-label={ action.ariaLabel }
			>
				{ action.label }
			</Link>
		);
		productLinks.push(
			action.disabled ? (
				<Stack key="action" direction="row" align="center" gap="sm">
					{ actionLink }
					<Spinner />
				</Stack>
			) : (
				actionLink
			)
		);
	}
	if ( admin && shownUpgrade ) {
		productLinks.push(
			<Link key="upgrade" href={ shownUpgrade.href } onClick={ shownUpgrade.onClick }>
				<span className={ styles.locked }>
					<Icon icon={ lockIcon } size={ 16 } />
					{ shownUpgrade.label }
				</span>
			</Link>
		);
	}

	let content: ReactNode;
	let links = productLinks;
	if ( isLoading ) {
		content = (
			<Badge intent="none">{ loadingLabel ?? __( 'Loading…', 'jetpack-my-jetpack' ) }</Badge>
		);
	} else if ( error ) {
		content = <Badge intent="high">{ error.reason }</Badge>;
		links = [
			<Link key="retry" render={ <Button variant="unstyled" onClick={ error.onRetry } /> }>
				{ __( 'Try again', 'jetpack-my-jetpack' ) }
			</Link>,
		];
	} else if ( value !== undefined ) {
		content = (
			<Stack direction="row" align="center" gap="md">
				<Text variant="heading-2xl">{ value }</Text>
				{ valueTone && (
					<span className={ clsx( styles.dot, styles[ `is-${ valueTone }` ] ) } aria-hidden />
				) }
				{ showsStatus && (
					<Badge id={ statusBadgeId } intent={ statusBadge.intent }>
						{ statusBadge.label }
					</Badge>
				) }
			</Stack>
		);
	} else {
		const shownBadge = showsStatus ? statusBadge : ( badge ?? statusBadge );
		content = (
			<Badge id={ statusBadgeId } intent={ shownBadge.intent }>
				{ shownBadge.label }
			</Badge>
		);
	}

	return (
		<Stack direction="column" gap="lg">
			<Stack direction="column" gap="xs">
				<Text variant="body-md">{ label }</Text>
				<div className={ styles.value } aria-busy={ isLoading }>
					{ content }
				</div>
			</Stack>
			{ links.length > 0 && (
				<Stack
					direction="row"
					align="center"
					gap="sm"
					wrap="wrap"
					className={ styles.links }
					render={ <Text variant="heading-md" render={ <div /> } /> }
				>
					{ links }
				</Stack>
			) }
		</Stack>
	);
};

export default OverviewItem;
