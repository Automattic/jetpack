/**
 * External dependencies
 */
import {
	Leaderboard,
	describeError,
	useWidgetRootContext,
	type DataFormat,
	type LeaderboardRowInput,
} from '@automattic/jetpack-premium-analytics-sdk';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { useProductDetails, useReportProducts, type FilterCondition } from '../reports';
import { getReportAvailability } from './report-availability';
import type { ReportRequestOptions } from '../reports/fetch-report';

/** How many products the report asks for, and how many rows the leaderboard shows. */
const TOP_PRODUCTS_LIMIT = 5;

const CURRENCY_FORMAT: DataFormat = { type: 'currency', options: { useMultipliers: true } };

type ProductLeaderboardProps = {
	/** The product types the leaderboard ranks. */
	filter: FilterCondition;
	errorText: string;
	/** Where to read the products from, and the fields the rows show; omit to read WordPress.com. */
	request?: ReportRequestOptions;
};

/**
 * The top products of the period by net revenue, with their images and links, read under the
 * widget root for its report params.
 *
 * @param {ProductLeaderboardProps} props - The component props.
 * @return {JSX.Element} The leaderboard, or the loading, error, empty or unavailable state of its report.
 */
export function ProductLeaderboard( { filter, errorText, request }: ProductLeaderboardProps ) {
	const { reportParams } = useWidgetRootContext();
	const params = useMemo(
		() => ( { ...reportParams, filters: [ filter ] } ),
		[ reportParams, filter ]
	);
	const report = useReportProducts( params, TOP_PRODUCTS_LIMIT, request );
	const {
		primary,
		comparison,
		hasComparison,
		isLoading,
		isFetching,
		hasData,
		isError,
		error,
		refetch,
	} = report;
	const { isRefused, unavailable } = getReportAvailability( report, request?.reportFields ?? [] );
	const isUnavailable = !! unavailable;
	// The thumbnails and links follow the rows: the report paints as it answers, the rest fills in behind.
	const productIds = useMemo(
		() => ( isUnavailable ? [] : ( primary.data?.data ?? [] ) ).map( item => item.product_id ),
		[ primary.data, isUnavailable ]
	);
	const details = useProductDetails( productIds, params );

	const rows = useMemo< LeaderboardRowInput[] >( () => {
		if ( isUnavailable ) {
			return [];
		}

		const previous = new Map(
			( comparison.data?.data ?? [] ).map( item => [ item.product_id, item.product_net_revenue ] )
		);
		const detailsById = details.primary.data ?? {};

		return ( primary.data?.data ?? [] ).map( ( product, index ) => {
			// Undefined while loading, after a failed request, or for a product the store deleted.
			const productDetails = detailsById[ product.product_id ];

			return {
				id: String( product.product_id || index ),
				label: product.product_name,
				value: product.product_net_revenue,
				// A product below the previous top-N cutoff has no comparison value, not a 0.
				previousValue: previous.get( product.product_id ),
				media: {
					kind: 'thumbnail',
					url: productDetails?.image.url || undefined,
					alt: productDetails?.image.alt || product.product_name,
				},
				action: productDetails && {
					kind: 'postLink',
					id: product.product_id,
					href: productDetails.permalink,
				},
			};
		} );
	}, [ isUnavailable, primary.data, comparison.data, details.primary.data ] );

	// The range may compare while no shown product carries over: no column then.
	const hasVisibleComparison = hasComparison && rows.some( row => row.previousValue !== undefined );

	return (
		<Leaderboard
			rows={ rows }
			status={ {
				isLoading,
				isFetching: isFetching || details.isFetching,
				// The queries keep the previous range's data on screen, so an error only shows without it.
				isError: isError && ! hasData && ! isRefused,
				hasComparison: hasVisibleComparison,
				refetch,
			} }
			error={ describeError( error, { retryDescription: errorText, onRetry: refetch } ) }
			empty={ unavailable }
			maxRows={ TOP_PRODUCTS_LIMIT }
			format={ CURRENCY_FORMAT }
		/>
	);
}
