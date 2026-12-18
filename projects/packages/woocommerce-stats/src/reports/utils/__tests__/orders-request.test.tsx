/**
 * External dependencies
 */
import { render } from '@testing-library/react';
/**
 * Internal dependencies
 */
import AverageItemsPerOrder from '../../../../widgets/average-items-per-order/render';
import AverageOrderValue from '../../../../widgets/average-order-value/render';
import GrossSalesOverTime from '../../../../widgets/gross-sales-over-time/render';
import ItemsSold from '../../../../widgets/items-sold/render';
import NetSalesOverTime from '../../../../widgets/net-sales-over-time/render';
import OrdersOverTime from '../../../../widgets/orders-over-time/render';
import TotalReturns from '../../../../widgets/total-returns/render';
import TotalSalesOverTime from '../../../../widgets/total-sales-over-time/render';
import { ORDERS_CHART_REQUEST } from '../orders-request';
import type { ComponentType, ReactNode } from 'react';

const mockChart = jest.fn();
const mockUseReportOrders = jest.fn();

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	Columns: () => null,
	describeError: () => ( {} ),
	useWidgetRootContext: () => ( { reportParams: {} } ),
	WidgetRoot: ( { children }: { children: ReactNode } ) => <>{ children }</>,
} ) );

jest.mock( '../../../components/report-metric-chart', () => ( {
	ReportMetricChart: ( props: unknown ) => {
		mockChart( props );
		return null;
	},
} ) );

jest.mock( '../..', () => ( {
	...jest.requireActual( '../orders-request' ),
	useReportOrders: ( ...args: unknown[] ) => mockUseReportOrders( ...args ),
} ) );

beforeEach( () => {
	mockChart.mockClear();
	mockUseReportOrders.mockReset().mockReturnValue( {
		primary: { data: undefined },
		comparison: { data: undefined },
		isError: false,
	} );
} );

type Widget = ComponentType< { attributes: Record< string, never > } >;

it.each< [ string, Widget ] >( [
	[ 'Average items per order', AverageItemsPerOrder ],
	[ 'Average order value', AverageOrderValue ],
	[ 'Gross sales over time', GrossSalesOverTime ],
	[ 'Items sold', ItemsSold ],
	[ 'Net sales over time', NetSalesOverTime ],
	[ 'Orders over time', OrdersOverTime ],
	[ 'Total returns', TotalReturns ],
	[ 'Total sales over time', TotalSalesOverTime ],
] )( '%s shares the orders request and reads a field it names', ( _, Component ) => {
	render( <Component attributes={ {} } /> );

	expect( mockUseReportOrders.mock.lastCall[ 1 ] ).toBe( ORDERS_CHART_REQUEST );
	const fields = mockChart.mock.calls.map( ( [ props ] ) => props.field );
	expect( ORDERS_CHART_REQUEST.reportFields ).toEqual( expect.arrayContaining( fields ) );
} );
