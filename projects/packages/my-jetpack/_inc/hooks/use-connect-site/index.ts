import { getRedirectUrl } from '@automattic/jetpack-components';
import { useCallback, useContext } from 'react';
import { NoticeContext } from '../../context/notices/noticeContext';
import { NOTICE_SITE_CONNECTION_ERROR } from '../../context/notices/noticeTemplates';
import useProductsByOwnership from '../../data/products/use-products-by-ownership';
import { getMyJetpackWindowInitialState } from '../../data/utils/get-my-jetpack-window-state';
import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import { leavePageFor } from '../../utils/reload-page';
import useAnalytics from '../use-analytics';
import useConnectionErrorTracking from '../use-connection-error-tracking';
import type { TracksEvent, TracksProperties } from '../use-analytics';
import type { MyJetpackConnectionOptions } from '../use-my-jetpack-connection';
import type { MouseEvent } from 'react';

interface useConnectSiteProps {
	tracksInfo: {
		event: TracksEvent;
		properties: TracksProperties;
	};
	from?: string;
	trackingPlacement?: MyJetpackConnectionOptions[ 'trackingPlacement' ];
}

/**
 * Register the site without a user, then leave for the site-only plans checkout.
 *
 * @param {useConnectSiteProps} props                   - The hook props.
 * @param {object}              props.tracksInfo        - The click event, recorded with `_click` and `_success` suffixes.
 * @param {string}              props.from              - The connection entry point.
 * @param {string}              props.trackingPlacement - Where on My Jetpack the button sits, for registration failure events.
 * @return {object} The `connectSite` click handler.
 */
const useConnectSite = ( { tracksInfo, from, trackingPlacement }: useConnectSiteProps ) => {
	const { event, properties: tracksEventData } = tracksInfo;

	const { setNotice, resetNotice } = useContext( NoticeContext );

	const { recordEvent } = useAnalytics();
	const trackingCallback = useConnectionErrorTracking();
	const { refetch: refetchOwnershipData } = useProductsByOwnership();

	const { siteSuffix, adminUrl, myJetpackCheckoutUri } = getMyJetpackWindowInitialState();
	const redirectToQuery = `&redirect_to=${ myJetpackCheckoutUri }`;

	const connectAfterCheckoutUrl = `?connect_after_checkout=true&admin_url=${ encodeURIComponent(
		adminUrl
	) }&from_site_slug=${ siteSuffix }&source=my-jetpack`;
	const query = `${ connectAfterCheckoutUrl }${ redirectToQuery }&unlinked=1`;
	const jetpackPlansPath = getRedirectUrl( 'jetpack-my-jetpack-site-only-plans', { query } );
	// No redirectUri: registering must not navigate, so checkout below is the only navigation.
	const { handleRegisterSite } = useMyJetpackConnection( {
		skipUserConnection: true,
		from,
		trackingCallback,
		trackingContext: 'my-jetpack',
		trackingPlacement,
	} );

	const connectSite = useCallback(
		async ( e: MouseEvent< HTMLButtonElement > ) => {
			e && e.preventDefault();

			setTimeout( () => {
				window.scrollTo( {
					top: 0,
					left: 0,
					behavior: 'smooth',
				} );
			}, 100 );

			recordEvent( `${ event }_click`, tracksEventData );

			try {
				await handleRegisterSite();

				recordEvent( `${ event }_success`, tracksEventData );

				leavePageFor( jetpackPlansPath );
			} catch {
				setNotice( NOTICE_SITE_CONNECTION_ERROR, resetNotice );
			} finally {
				refetchOwnershipData();
			}
		},
		[
			handleRegisterSite,
			jetpackPlansPath,
			recordEvent,
			refetchOwnershipData,
			resetNotice,
			setNotice,
			tracksEventData,
			event,
		]
	);

	return { connectSite };
};

export default useConnectSite;
