import { useEffect, useState } from 'react';
import { Snackbar } from '@wordpress/components';
import { getUpgradeURL, useConnection } from '$lib/stores/connection';
import { recordBoostEvent } from '$lib/utils/analytics';
import { BoostPricingTable } from '$features/boost-pricing-table/boost-pricing-table';
import BoostAdminPage from '$layout/boost-admin-page/boost-admin-page';
import PageFrame from '$layout/page-frame/page-frame';
import styles from './getting-started.module.scss';
import { useGettingStarted } from '$lib/stores/getting-started';
import { useBoostNavigation } from '$lib/navigation/navigation-context';
import { onBoostPage } from '$lib/modern/routes';
import { __ } from '@wordpress/i18n';
import { usePremiumFeatures } from '$lib/stores/premium-features';
import { useSingleModuleState } from '$features/module/lib/stores';
import { upgradeHref } from '../../../../../../_inc/overview/lib/upgrade-bridge';
import { canOfferUpgrade } from '../../../../../../_inc/overview/lib/use-modules-state';
import { getSubpage } from '../../../../../../_inc/runtime-contract';
import type { FC } from 'react';

const GettingStarted: FC = () => {
	const [ selectedPlan, setSelectedPlan ] = useState< 'free' | 'premium' | false >( false );
	const [ snackbarMessage, setSnackbarMessage ] = useState< string >( '' );
	const { returnToSettings } = useBoostNavigation();

	const {
		site: { domain },
	} = Jetpack_Boost;

	const premiumFeatures = usePremiumFeatures();
	const isPremium = premiumFeatures.length > 0;

	const { shouldGetStarted, markGettingStartedComplete } = useGettingStarted();
	const [ , setCriticalCssState ] = useSingleModuleState( 'critical_css' );

	const { connection, initializeConnection } = useConnection();
	const { userConnected, wpcomBlogId } = connection || {};
	useEffect( () => {
		if ( ! shouldGetStarted && selectedPlan ) {
			// Go to the purchase flow if the user doesn't have a premium plan.
			if ( ! isPremium && selectedPlan === 'premium' ) {
				const offerUpgrade = canOfferUpgrade();
				// Waits for Boost's page, so checkout never replaces another dashboard.
				return onBoostPage(
					() => {
						// Read the URL only once Boost's page is showing, so checkout's Back returns to it.
						window.location.href = offerUpgrade
							? upgradeHref
							: getUpgradeURL(
									domain,
									userConnected,
									wpcomBlogId ? wpcomBlogId.toString() : null,
									window.location.href
								);
					},
					() => getSubpage( window.location.hash ) === 'getting-started'
				);
			}
			if ( ! isPremium ) {
				setCriticalCssState( true );
			}
			return returnToSettings( { replace: true, from: 'getting-started' } );
		}
	}, [
		domain,
		isPremium,
		returnToSettings,
		selectedPlan,
		setCriticalCssState,
		shouldGetStarted,
		userConnected,
		wpcomBlogId,
	] );

	async function initialize( plan: 'free' | 'premium' ) {
		setSelectedPlan( plan );

		try {
			// Make sure there is a Jetpack connection
			await initializeConnection();

			// Record this selection. This must be done after the connection is initialized.
			// Possible Events:
			// * free_cta_from_getting_started_page_in_plugin
			// * premium_cta_from_getting_started_page_in_plugin
			await recordBoostEvent( `${ plan }_cta_from_getting_started_page_in_plugin`, {} );

			await markGettingStartedComplete();
		} catch ( e ) {
			// Display the error in a snackbar message
			setSnackbarMessage(
				( e as Error ).message ||
					__( 'Unknown error occurred. Please reload the page and try again.', 'jetpack-boost' )
			);
		}
	}

	return (
		<BoostAdminPage>
			<PageFrame className={ styles.page } white>
				<div className="jb-section jb-section--alt">
					<div className="jb-container">
						<div className={ styles[ 'pricing-table' ] }>
							<BoostPricingTable
								onPremiumCTA={ () => initialize( 'premium' ) }
								onFreeCTA={ () => initialize( 'free' ) }
								chosenFreePlan={ selectedPlan === 'free' }
								chosenPaidPlan={ selectedPlan === 'premium' }
							/>
							{ snackbarMessage !== '' && (
								<Snackbar
									children={ snackbarMessage }
									onDismiss={ () => setSnackbarMessage( '' ) }
								/>
							) }
						</div>
					</div>
				</div>
			</PageFrame>
		</BoostAdminPage>
	);
};

export default GettingStarted;
