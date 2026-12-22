import { useContext, useEffect, useRef } from 'react';
import { PageViewContext } from '../../../context/page-view-context';
import useAnalytics from '../../../hooks/use-analytics';
import useOverviewStatus from './use-overview-status';

/**
 * Record the product card load event once the data has loaded and the page view is recorded.
 *
 * @param {JetpackModuleWithCard} slug         - The product slug.
 * @param {boolean}               isLoading    - Whether the product's data is still loading.
 * @param {object}                [properties] - Extra event properties, as a card's `customLoadTracks`.
 */
const useOverviewLoadEvent = (
	slug: JetpackModuleWithCard,
	isLoading: boolean,
	properties?: Record< Lowercase< string >, unknown >
) => {
	const status = useOverviewStatus( slug );
	const { recordEvent } = useAnalytics();
	const hasRecordedLoad = useRef( false );
	const isPageViewRecorded = useContext( PageViewContext );

	useEffect( () => {
		if ( ! isPageViewRecorded || isLoading || ! status || hasRecordedLoad.current ) {
			return;
		}
		hasRecordedLoad.current = true;
		recordEvent( 'jetpack_myjetpack_product_card_load', { product: slug, status, ...properties } );
	}, [ isPageViewRecorded, isLoading, status, slug, recordEvent, properties ] );
};

export default useOverviewLoadEvent;
