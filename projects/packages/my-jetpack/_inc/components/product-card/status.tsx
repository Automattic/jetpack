import { __ } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import clsx from 'clsx';
import { PRODUCT_STATUSES } from '../../constants';
import styles from './style.module.scss';
import type { FC } from 'react';

interface StatusProps {
	status: ProductStatus;
	isFetching: boolean;
	isInstallingStandalone: boolean;
	isOwned: boolean;
	suppressNeedsAttention?: boolean;
	// Why the plan keeps the product off, shown in place of its status.
	lockedReason?: string;
	id?: string;
}

type StatusStateFunction = (
	status: ProductStatus,
	isOwned: boolean,
	suppressNeedsAttention: boolean
) => string;

export const getStatusLabel: StatusStateFunction = ( status, isOwned, suppressNeedsAttention ) => {
	switch ( status ) {
		case PRODUCT_STATUSES.ACTIVE:
		case PRODUCT_STATUSES.CAN_UPGRADE:
			return __( 'Active', 'jetpack-my-jetpack' );
		case PRODUCT_STATUSES.EXPIRING_SOON:
			return __( 'Expires soon', 'jetpack-my-jetpack' );
		case PRODUCT_STATUSES.EXPIRED:
			return __( 'Expired plan', 'jetpack-my-jetpack' );
		case PRODUCT_STATUSES.INACTIVE:
		case PRODUCT_STATUSES.MODULE_DISABLED:
		case PRODUCT_STATUSES.NEEDS_ACTIVATION:
		case PRODUCT_STATUSES.NEEDS_FIRST_SITE_CONNECTION:
		case PRODUCT_STATUSES.ABSENT:
			return __( 'Inactive', 'jetpack-my-jetpack' );
		case PRODUCT_STATUSES.ABSENT_WITH_PLAN:
			return __( 'Needs Plugin', 'jetpack-my-jetpack' );
		case PRODUCT_STATUSES.USER_CONNECTION_ERROR:
			return __( 'Needs user account', 'jetpack-my-jetpack' );
		case PRODUCT_STATUSES.SITE_CONNECTION_ERROR:
			return __( 'Needs connection', 'jetpack-my-jetpack' );
		case PRODUCT_STATUSES.NEEDS_PLAN: {
			const needsPlanText = __( 'Needs plan', 'jetpack-my-jetpack' );
			const inactiveText = __( 'Inactive', 'jetpack-my-jetpack' );
			return isOwned ? needsPlanText : inactiveText;
		}
		case PRODUCT_STATUSES.NEEDS_ATTENTION__WARNING:
		case PRODUCT_STATUSES.NEEDS_ATTENTION__ERROR: {
			const activeText = __( 'Active', 'jetpack-my-jetpack' );
			const needsAttentionText = __( 'Needs attention', 'jetpack-my-jetpack' );
			if ( suppressNeedsAttention ) {
				return activeText;
			}
			return needsAttentionText;
		}
		default:
			return __( 'Inactive', 'jetpack-my-jetpack' );
	}
};

export type StatusTone = 'active' | 'warning' | 'inactive' | 'error';

/**
 * The tone a product's status is shown in, such as the colour of its dot.
 *
 * @param {ProductStatus} status                 - The product status.
 * @param {boolean}       isOwned                - Whether the site owns the product.
 * @param {boolean}       suppressNeedsAttention - Whether to show "needs attention" as active.
 * @return {StatusTone} The tone.
 */
export const getStatusTone = (
	status: ProductStatus,
	isOwned: boolean,
	suppressNeedsAttention: boolean
): StatusTone => {
	switch ( status ) {
		case PRODUCT_STATUSES.ACTIVE:
		case PRODUCT_STATUSES.CAN_UPGRADE:
			return 'active';
		case PRODUCT_STATUSES.ABSENT_WITH_PLAN:
		case PRODUCT_STATUSES.SITE_CONNECTION_ERROR:
		case PRODUCT_STATUSES.USER_CONNECTION_ERROR:
		case PRODUCT_STATUSES.EXPIRING_SOON:
			return 'warning';
		case PRODUCT_STATUSES.INACTIVE:
		case PRODUCT_STATUSES.NEEDS_FIRST_SITE_CONNECTION:
		case PRODUCT_STATUSES.NEEDS_ACTIVATION:
			return 'inactive';
		case PRODUCT_STATUSES.NEEDS_PLAN:
			return isOwned ? 'warning' : 'inactive';
		case PRODUCT_STATUSES.EXPIRED:
		case PRODUCT_STATUSES.NEEDS_ATTENTION__WARNING:
			/**
			 * For the Protect card, even when it has a NEEDS_ATTENTION__{WARNING | ERROR}
			 * status (it means Threats have been detected), we still want to show the card
			 * status as 'Active'.
			 */
			if ( suppressNeedsAttention ) {
				return 'active';
			}
			return 'warning';
		case PRODUCT_STATUSES.NEEDS_ATTENTION__ERROR:
			if ( suppressNeedsAttention ) {
				return 'active';
			}
			return 'error';
		default:
			return 'inactive';
	}
};

const Status: FC< StatusProps > = ( {
	status,
	isFetching,
	isInstallingStandalone,
	isOwned,
	suppressNeedsAttention = false,
	lockedReason,
	id,
} ) => {
	const flagLabel = lockedReason ?? getStatusLabel( status, isOwned, suppressNeedsAttention );
	const tone: StatusTone = lockedReason
		? 'warning'
		: getStatusTone( status, isOwned, suppressNeedsAttention );
	const statusClassName = clsx( styles.status, styles[ tone ], {
		[ styles[ 'is-fetching' ] ]: isFetching || isInstallingStandalone,
	} );

	return (
		<Text id={ id } variant="body-sm" className={ statusClassName }>
			{ flagLabel }
		</Text>
	);
};

export default Status;
