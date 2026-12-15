import { getProductCheckoutUrl } from '@automattic/jetpack-components';
import { CONNECTION_FROM } from '@automattic/jetpack-connection';
import { getMyJetpackUrl } from '@automattic/jetpack-script-data';
import { dateI18n, getDate } from '@wordpress/date';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { Link, Text } from '@wordpress/ui';
import clsx from 'clsx';
import { useCallback } from 'react';
import { MyJetpackRoutes, PRODUCT_STATUSES } from '../../constants';
import useProduct from '../../data/products/use-product';
import useSitePurchases from '../../data/use-site-purchases';
import { getMyJetpackWindowInitialState } from '../../data/utils/get-my-jetpack-window-state';
import useAnalytics, { type TracksProperties } from '../../hooks/use-analytics';
import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import { getConnectUrl } from '../../utils/connect-url';
import getManageYourPlanUrl from '../../utils/get-manage-your-plan-url';
import getPurchasePlanUrl from '../../utils/get-purchase-plan-url';
import { isLifetimePurchase } from '../../utils/is-lifetime-purchase';
import { getMyJetpackRouteUrl } from '../../utils/route-href';
import { GoldenTokenTooltip } from '../golden-token/tooltip';
import styles from './style.module.scss';
import type { FC } from 'react';

interface PlanSectionProps {
	purchase: Purchase;
}

interface PlanSectionHeaderAndFooterProps {
	numberOfPurchases: number;
}

interface PlanSectionFooterProps extends PlanSectionHeaderAndFooterProps {
	hasComplete: boolean;
	/** The Complete plan a Pro site upgrades to, from `getCompleteUpgradeSlug()`. */
	completeUpgradeSlug?: string;
	/** The name "Activate a license" connects under; undefined from an older shared connection script, which then sends `my-jetpack`. */
	from: string | undefined;
	/** Added to each link's Tracks event, e.g. where the links are shown. */
	tracksProperties?: TracksProperties;
}

const PlanSection: FC< PlanSectionProps > = ( { purchase } ) => {
	const { product_name } = purchase;
	return (
		<section className={ styles[ 'plan-container' ] }>
			<h4>{ product_name }</h4>
			<PlanExpiry purchase={ purchase } />
		</section>
	);
};

export type PurchaseExpiryState = 'expired' | 'expiring-soon' | 'active';

export interface PurchaseExpiry {
	state: PurchaseExpiryState;
	/** The formatted expiry date, or null when the purchase has none. */
	date: string | null;
	/** The hosting partner that provisioned a purchase with no expiry date. */
	partnerName: string | null;
	/** The renew checkout for a purchase expiring soon, otherwise its WordPress.com purchase page. */
	actionUrl: string;
}

/**
 * When a purchase expires and where to renew or resume it, for each view to word its own way.
 *
 * @param purchase - A WPCOM purchase.
 * @return The purchase's expiry details.
 */
export function getPurchaseExpiry( purchase: Purchase ): PurchaseExpiry {
	const { ID, domain, expiry_date, expiry_status, partner_name, product_slug } = purchase;

	let state: PurchaseExpiryState = 'active';
	if ( PRODUCT_STATUSES.EXPIRED === expiry_status ) {
		state = 'expired';
	} else if ( PRODUCT_STATUSES.EXPIRING_SOON === expiry_status ) {
		state = 'expiring-soon';
	}

	return {
		state,
		date: expiry_date ? dateI18n( 'F jS, Y', expiry_date ) : null,
		partnerName: ! expiry_date && partner_name ? partner_name : null,
		actionUrl:
			state === 'expiring-soon'
				? `https://wordpress.com/checkout/${ product_slug }/renew/${ ID }/${ domain }`
				: `https://wordpress.com/me/purchases/${ domain }/${ ID }`,
	};
}

/**
 * The click handler for a plan's Renew or Resume link, recording which plan it was.
 *
 * @param purchase         - The purchase the link is for.
 * @param tracksProperties - Added to the event, e.g. where the link is shown.
 * @return The click handler.
 */
export function useRenewClickHandler( purchase: Purchase, tracksProperties?: TracksProperties ) {
	const { recordEvent } = useAnalytics();
	const { expiry_status, product_slug } = purchase;

	return useCallback( () => {
		recordEvent( 'jetpack_myjetpack_plans_renew_click', {
			...tracksProperties,
			action: PRODUCT_STATUSES.EXPIRED === expiry_status ? 'resume' : 'renew',
			product_slug,
		} );
	}, [ expiry_status, product_slug, recordEvent, tracksProperties ] );
}

const PlanExpiry: FC< PlanSectionProps > = ( { purchase } ) => {
	const { product_name, subscribed_date } = purchase;
	const { state, date, partnerName, actionUrl } = getPurchaseExpiry( purchase );
	const onActionClick = useRenewClickHandler( purchase );

	const isExpired = state === 'expired';
	const isExpiringSoon = state === 'expiring-soon';
	const isExpiringPurchase = isExpired || isExpiringSoon;

	const expiryMessageClassName = clsx( {
		[ styles[ 'is-expired' ] ]: isExpired,
		[ styles[ 'is-expiring-soon' ] ]: isExpiringSoon,
	} );

	const expiryMessage = useCallback( () => {
		const hundredYearDate = getDate( subscribed_date );
		hundredYearDate.setFullYear( hundredYearDate.getFullYear() + 100 );

		// If there's no expiry date, we'll default to 100 years in the future (same behavior in Store Admin).
		const expiryDate = date ?? dateI18n( 'F jS, Y', hundredYearDate );

		if ( isExpiringPurchase ) {
			// Expiring soon
			if ( isExpiringSoon ) {
				return sprintf(
					// translators: %1$s is the formatted date to display, i.e.- November 24th, 2024
					__( 'Expiring soon on %1$s', 'jetpack-my-jetpack' ),
					expiryDate
				);
			}

			// Expired
			return sprintf(
				// translators: %1$s is the formatted date to display, i.e.- November 24th, 2024
				__( 'Expired on %1$s', 'jetpack-my-jetpack' ),
				expiryDate
			);
		}

		if ( partnerName ) {
			return sprintf(
				// translators: %1$s is the name of the hosting partner. i.e.- Bluehost, InMotion, Pressable, Jurassic Ninja, etc..
				__( 'Managed by: %1$s', 'jetpack-my-jetpack' ),
				partnerName
			);
		}
		return sprintf(
			// translators: %1$s is the formatted date to display, i.e.- November 24th, 2024
			__( 'Expires on %1$s', 'jetpack-my-jetpack' ),
			expiryDate
		);
	}, [ date, isExpiringPurchase, isExpiringSoon, partnerName, subscribed_date ] );

	const expiryAction = useCallback( () => {
		if ( ! isExpiringPurchase ) {
			return null;
		}

		if ( isExpiringSoon ) {
			return (
				<Link href={ actionUrl } onClick={ onActionClick } openInNewTab>
					{ __( 'Renew subscription', 'jetpack-my-jetpack' ) }
				</Link>
			);
		}

		return (
			<Link href={ actionUrl } onClick={ onActionClick } openInNewTab>
				{ __( 'Resume subscription', 'jetpack-my-jetpack' ) }
			</Link>
		);
	}, [ actionUrl, isExpiringPurchase, isExpiringSoon, onActionClick ] );

	if ( isLifetimePurchase( purchase ) ) {
		return (
			<Text variant="body-md" className={ styles[ 'expire-date' ] }>
				<span className={ styles[ 'expire-date--with-icon' ] }>
					{ __( 'Never expires', 'jetpack-my-jetpack' ) }
				</span>
				<GoldenTokenTooltip productName={ product_name } giftedDate={ subscribed_date } />
			</Text>
		);
	}

	return (
		<>
			<Text variant="body-md" className={ clsx( styles[ 'expire-date' ], expiryMessageClassName ) }>
				{ expiryMessage() }
			</Text>
			{ isExpiringPurchase && <Text>{ expiryAction() }</Text> }
		</>
	);
};

const PlanSectionHeader: FC< PlanSectionHeaderAndFooterProps > = ( { numberOfPurchases = 0 } ) => {
	// eslint-disable-next-line @wordpress/i18n-plural-placeholder -- number is not part of the string
	const plansHeading = _n(
		'Plan',
		'Plans',
		// Fallback to 1 if numberOfPurchases is 0 to ensure that it's "Plan".
		numberOfPurchases || 1,
		'jetpack-my-jetpack'
	);

	return (
		<>
			<h3>{ plansHeading }</h3>
			<div className={ styles.logo }>
				<PlanLogo />
			</div>
		</>
	);
};

export const PlanLogo: FC = () => (
	<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
		<path
			d="M0 4C0 1.79086 1.79086 0 4 0H20C22.2091 0 24 1.79086 24 4V20C24 22.2091 22.2091 24 20 24H4C1.79086 24 0 22.2091 0 20V4Z"
			fill="#003010"
		/>
		<path
			d="M12 4C7.58779 4 4 7.58779 4 12C4 16.4122 7.58779 20 12 20C16.4122 20 20 16.4122 20 12C20 7.58779 16.4122 4 12 4ZM11.5878 13.3282H7.60305L11.5878 5.57252V13.3282ZM12.3969 18.4122V10.6565H16.3817L12.3969 18.4122Z"
			fill="#0CED57"
		/>
	</svg>
);

/**
 * Whether the Features tab would have anything under its Included in plan filter.
 *
 * @return Whether the catalog contains an included feature.
 */
function hasIncludedFeatures(): boolean {
	const features = getMyJetpackWindowInitialState( 'mainFeatures' )?.features;

	return Array.isArray( features ) ? features.some( feature => feature.included ) : false;
}

// Complete in the same billing term as the site's Pro.
const COMPLETE_FOR_PRO: Record< string, string > = {
	jetpack_pro_yearly: 'jetpack_complete',
	jetpack_pro_bi_yearly: 'jetpack_complete_bi_yearly',
	jetpack_pro_monthly: 'jetpack_complete_monthly',
};

/**
 * The Complete plan a site with Pro upgrades to.
 *
 * @param purchases - The site's purchases.
 * @return The Complete product slug, or undefined when the site has no unexpired Pro.
 */
export function getCompleteUpgradeSlug( purchases?: Purchase[] | null ): string | undefined {
	// An expired Pro leaves nothing to credit, so its owner gets the pricing page instead.
	return purchases
		?.filter( ( { expiry_status } ) => PRODUCT_STATUSES.EXPIRED !== expiry_status )
		.map( ( { product_slug } ) => COMPLETE_FOR_PRO[ product_slug ] )
		.find( Boolean );
}

export const PlanSectionFooter: FC< PlanSectionFooterProps > = ( {
	numberOfPurchases,
	hasComplete,
	completeUpgradeSlug,
	from,
	tracksProperties,
} ) => {
	const { recordEvent } = useAnalytics();
	const { isUserConnected } = useMyJetpackConnection();
	const connectFrom = from ?? 'my-jetpack';

	// eslint-disable-next-line @wordpress/i18n-plural-placeholder -- number is not part of the string
	const planManageDescription = _n(
		'Manage your plan',
		'Manage your plans',
		numberOfPurchases,
		'jetpack-my-jetpack'
	);

	const {
		loadAddLicenseScreen = '',
		blogID,
		siteSuffix = '',
		myJetpackCheckoutUri = '',
		planUrls,
	} = getMyJetpackWindowInitialState();

	// The host's URL, false when it has no plan to sell this site, or '' for Jetpack's own plans.
	const hostPurchase = planUrls?.purchase ?? '';
	// A host that sells its own plans has no Complete to upgrade to.
	const completeSlug = hostPurchase === '' ? completeUpgradeSlug : undefined;

	// Not a ternary, for the same minification reason as "Activate a license" below.
	let planPurchaseDescription: string = __( 'Purchase a plan', 'jetpack-my-jetpack' );
	let planPurchaseUrl = hostPurchase || getPurchasePlanUrl();
	if ( hostPurchase ) {
		planPurchaseDescription = __( 'Upgrade your plan', 'jetpack-my-jetpack' );
	}
	if ( completeSlug ) {
		planPurchaseDescription = sprintf(
			/* translators: %s is a product name, such as "Jetpack Akismet Anti-spam". */
			__( 'Upgrade to %s', 'jetpack-my-jetpack' ),
			'Complete'
		);
		planPurchaseUrl = getProductCheckoutUrl(
			completeSlug,
			blogID || siteSuffix,
			myJetpackCheckoutUri,
			isUserConnected
		);
	}

	const planManageClickHandler = useCallback( () => {
		recordEvent( 'jetpack_myjetpack_plans_manage_click', tracksProperties );
	}, [ recordEvent, tracksProperties ] );

	const viewIncludedFeaturesClickHandler = useCallback( () => {
		recordEvent( 'jetpack_myjetpack_plans_view_included_features_click', tracksProperties );
	}, [ recordEvent, tracksProperties ] );

	const planPurchaseClickHandler = useCallback( () => {
		recordEvent( 'jetpack_myjetpack_plans_purchase_click', {
			...tracksProperties,
			...( completeSlug && { product_slug: completeSlug } ),
		} );
	}, [ completeSlug, recordEvent, tracksProperties ] );

	const activateLicenseClickHandler = useCallback( () => {
		// `from` only when the click connects the user first, so it never reports a connection that didn't start.
		recordEvent(
			'jetpack_myjetpack_activate_license_click',
			isUserConnected ? tracksProperties : { ...tracksProperties, from: connectFrom }
		);
	}, [ connectFrom, isUserConnected, recordEvent, tracksProperties ] );

	/*
	 * Avoid ternary as code minification will break translation function. :(
	 * The unconditional initialiser is what keeps the two _x() calls separate. Collapsing
	 * them fails the I18nCheckPlugin with "msgid argument is not a string literal", and
	 * since that plugin only runs on production builds, it surfaces in CI rather than dev.
	 */
	let activateLicenceDescription: string = _x(
		'Activate a license',
		'Activate a license button text',
		'jetpack-my-jetpack'
	);
	if ( ! isUserConnected ) {
		activateLicenceDescription = _x(
			'Activate a license (requires a user connection)',
			'Activate a license button text',
			'jetpack-my-jetpack'
		);
	}

	// Not getMyJetpackRouteUrl() for the return: on My Jetpack itself it's a bare hash, which Calypso ignores.
	const activateLicenseUrl = isUserConnected
		? getMyJetpackRouteUrl( MyJetpackRoutes.AddLicense )
		: getConnectUrl( connectFrom, getMyJetpackUrl( `#${ MyJetpackRoutes.AddLicense }` ) );

	// A purchase is not the same thing as a covered feature: a domain or a free plan counts
	// as one, and the list the link promises would then be empty.
	const showIncludedFeatures = hasIncludedFeatures();

	return (
		<ul className={ styles[ 'actions-list' ] }>
			{ numberOfPurchases > 0 && planUrls?.manage !== false && (
				<li className={ styles[ 'actions-list-item' ] }>
					<Link
						openInNewTab
						onClick={ planManageClickHandler }
						href={ planUrls?.manage || getManageYourPlanUrl() }
					>
						{ planManageDescription }
					</Link>
				</li>
			) }
			{ showIncludedFeatures && (
				<li className={ styles[ 'actions-list-item' ] }>
					<Link
						onClick={ viewIncludedFeaturesClickHandler }
						href={ getMyJetpackRouteUrl( `${ MyJetpackRoutes.Features }?filter=included` ) }
					>
						{ __( 'View included features', 'jetpack-my-jetpack' ) }
					</Link>
				</li>
			) }
			{ ! hasComplete && hostPurchase !== false && (
				<li className={ styles[ 'actions-list-item' ] }>
					<Link onClick={ planPurchaseClickHandler } href={ planPurchaseUrl } openInNewTab>
						{ planPurchaseDescription }
					</Link>
				</li>
			) }
			{ ! hasComplete && loadAddLicenseScreen && (
				<li className={ styles[ 'actions-list-item' ] }>
					<Link onClick={ activateLicenseClickHandler } href={ activateLicenseUrl }>
						{ activateLicenceDescription }
					</Link>
				</li>
			) }
		</ul>
	);
};

const PlansSection: FC = () => {
	const userIsAdmin = !! getMyJetpackWindowInitialState( 'userIsAdmin' );
	const { detail: complete } = useProduct( 'complete' );
	const response = useSitePurchases();

	const { isLoading, isError } = response;
	const purchases = response.data;

	const isDataLoaded = purchases && ! isLoading && ! isError;
	const numberOfPurchases = isDataLoaded ? purchases.length : 0;

	return (
		<section className={ styles.container }>
			<PlanSectionHeader numberOfPurchases={ numberOfPurchases } />

			<div className={ styles[ 'plans-wrapper' ] }>
				{ isDataLoaded &&
					( numberOfPurchases ? (
						purchases.map( purchase => (
							<PlanSection key={ `purchase-${ purchase.product_name }` } purchase={ purchase } />
						) )
					) : (
						<section className={ styles[ 'plan-container' ] }>
							{ /* TODO: Convert this to link when the Features tab filtering is ready */ }
							<h4>
								{ __( 'Jetpack Essentials', 'jetpack-my-jetpack' ) }
								<svg
									xmlns="http://www.w3.org/2000/svg"
									width="24"
									height="24"
									viewBox="0 0 24 24"
									role="presentation"
								>
									<path
										d="M10.6004 6L9.40039 7L14.0004 12L9.40039 17L10.6004 18L16.0004 12L10.6004 6Z"
										fill="black"
									/>
								</svg>
							</h4>
							<Text variant="body-md" className={ clsx( styles[ 'expire-date' ] ) }>
								{ __( 'Free', 'jetpack-my-jetpack' ) }
							</Text>
						</section>
					) ) }
			</div>
			{ userIsAdmin && (
				<PlanSectionFooter
					numberOfPurchases={ numberOfPurchases }
					hasComplete={ complete.hasPaidPlanForProduct }
					completeUpgradeSlug={ getCompleteUpgradeSlug( purchases ) }
					from={ CONNECTION_FROM?.myJetpackPlans }
				/>
			) }
		</section>
	);
};

export default PlansSection;
