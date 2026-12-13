import { AdminPage, Col, Container } from '@automattic/jetpack-components';
import { useEffect } from 'react';
import { Navigate, useLocation } from 'react-router';
import { useAllProducts } from '../../data/products/use-all-products';
import { getMyJetpackWindowInitialState } from '../../data/utils/get-my-jetpack-window-state';
import { hostSellsNothing } from '../../utils/host-sells-nothing';
import LoadingBlock from '../loading-block';
import { replaceLocation } from './replace-location';
import type { FC, ReactNode } from 'react';

// Pricing routes named for something other than the product a host is asked about.
const ROUTE_PRODUCTS: Record< string, string > = { akismet: 'anti-spam', scan: 'protect' };

type GateProps = { children: ReactNode };

const Holding: FC = () => (
	<AdminPage showBackground={ false }>
		<Container horizontalSpacing={ 3 } horizontalGap={ 3 }>
			<Col>
				<div aria-busy="true">
					<LoadingBlock width="100%" height="75px" spaceBelow />
					<LoadingBlock width="100%" height="250px" />
				</div>
			</Col>
		</Container>
	</AdminPage>
);

// Leaves for the host's plans, holding the page meanwhile.
const LeaveForHost: FC< { url: string } > = ( { url } ) => {
	useEffect( () => {
		// A replace, so Back from the host's plans does not land on this route and leave again.
		replaceLocation( url );
	}, [ url ] );

	return <Holding />;
};

// Holds a pricing route until its product's purchase data has loaded, then leaves for the host's plans or shows it.
const HostPurchaseHold: FC< GateProps & { slug: string } > = ( { slug, children } ) => {
	const { data, isLoading, isError, failureCount } = useAllProducts();
	const { hostPurchaseUrl, hasPaidPlanForProduct, isUpgradable } = data[ slug ] ?? {};

	if ( hostPurchaseUrl ) {
		return <LeaveForHost url={ hostPurchaseUrl } />;
	}

	// `isLoading` lasts through the retries; one failed attempt is enough to stop waiting.
	if ( isLoading && ! isError && ! failureCount ) {
		return <Holding />;
	}

	// Jetpack's pricing has nothing for a site whose host sells nothing here, or whose plan already covers the product.
	if ( hostSellsNothing( hostPurchaseUrl ) || ( hasPaidPlanForProduct && ! isUpgradable ) ) {
		return <Navigate replace to="/" />;
	}

	return <>{ children }</>;
};

// Sends an `/add-*` pricing route to the host's own plans when the host sells the product, or its plans in place of a bundle.
const HostPurchaseGate: FC< GateProps > = ( { children } ) => {
	const { pathname } = useLocation();
	const route = pathname.match( /^\/add-([^/]+)/ )?.[ 1 ] ?? '';
	const slug = ROUTE_PRODUCTS[ route ] ?? route;
	// Page state, not a query: where no host can sell, the route shows at once and nothing is fetched for it.
	const { items } = getMyJetpackWindowInitialState( 'products' );
	const hostPlans = getMyJetpackWindowInitialState().planUrls?.purchase ?? '';

	if ( items?.[ slug ]?.is_bundle && hostPlans !== '' ) {
		// False is a host with no plan left to sell this site.
		return hostPlans ? <LeaveForHost url={ hostPlans } /> : <Navigate replace to="/" />;
	}

	return items?.[ slug ]?.host_may_sell ? (
		<HostPurchaseHold slug={ slug }>{ children }</HostPurchaseHold>
	) : (
		<>{ children }</>
	);
};

export default HostPurchaseGate;
