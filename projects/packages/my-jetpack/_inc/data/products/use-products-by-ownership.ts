import { useEffect } from 'react';
import { useValueStore } from '../../context/value-store/valueStoreContext';
import {
	QUERY_PRODUCT_BY_OWNERSHIP_KEY,
	REST_API_SITE_PRODUCTS_OWNERSHIP_ENDPOINT,
} from '../constants';
import useSimpleQuery from '../use-simple-query';

// Create query to fetch new product data from the server
const useFetchProductsByOwnership = () => {
	const queryResult = useSimpleQuery<
		Record< 'ownedProducts' | 'unownedProducts', JetpackModule[] >
	>( {
		name: `${ QUERY_PRODUCT_BY_OWNERSHIP_KEY }`,
		query: {
			path: REST_API_SITE_PRODUCTS_OWNERSHIP_ENDPOINT,
		},
		// Without it, every card mounting after the first response refetches the same data.
		options: { staleTime: 5 * 60 * 1000 },
	} );

	return queryResult;
};

const useProductsByOwnership = () => {
	const [ productsOwnership, setProductsOwnership ] = useValueStore( 'productsOwnership', {
		ownedProducts: [],
		unownedProducts: [],
	} );

	const { data, refetch, isLoading, isError } = useFetchProductsByOwnership();

	useEffect( () => {
		if ( ! isLoading && data ) {
			const { ownedProducts = [], unownedProducts = [] } = data;
			setProductsOwnership( { ownedProducts, unownedProducts } );
		}
	}, [ data, isLoading, setProductsOwnership ] );

	return {
		refetch,
		data: productsOwnership,
		isLoading,
		// Only when nothing ever loaded: a failed refetch keeps the last list it got.
		isError: isError && ! data,
	};
};

export default useProductsByOwnership;
