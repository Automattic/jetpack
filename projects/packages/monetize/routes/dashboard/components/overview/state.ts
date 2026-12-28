import { getSectionState } from '../../data/state';

/**
 * What `Sections\Overview::get_state()` prints.
 */
export interface OverviewState {
	hasWordAds: boolean;
	isWordAdsActive: boolean;
	hasSimplePayments: boolean;
	/** The payments fee, as a fraction, the upgrade brings. */
	upgradeCommission: number;
	/** Where the fee's upgrade link goes, when not the page's upgrade link. */
	feeUpgradeUrl: string;
	isWpcomStaging: boolean;
}

const NONE: OverviewState = {
	hasWordAds: false,
	isWordAdsActive: false,
	hasSimplePayments: false,
	upgradeCommission: 0,
	feeUpgradeUrl: '',
	isWpcomStaging: false,
};

/**
 * The Overview's state, or one that offers no paid features if PHP printed none.
 *
 * @return The state.
 */
export function getOverviewState(): OverviewState {
	return { ...NONE, ...getSectionState< Partial< OverviewState > >( 'overview' ) };
}
