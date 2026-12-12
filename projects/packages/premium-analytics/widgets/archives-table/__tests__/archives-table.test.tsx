/**
 * External dependencies
 */
import { useStatsArchives } from '@jetpack-premium-analytics/data';
import { render, screen } from '@testing-library/react';
/**
 * Internal dependencies
 */
import ArchivesTableWidget from '../render';

jest.mock( '@jetpack-premium-analytics/data', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/data' ),
	useStatsArchives: jest.fn(),
} ) );

// No router is mounted here: the route hooks answer from the test utilities.
jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

const ARCHIVES = [
	{
		label: 'tax',
		value: 8,
		children: [
			{
				label: 'category',
				value: 8,
				children: [
					{
						label: 'News',
						value: 8,
						link: 'https://example.com/category/news/',
						children: null,
					},
				],
			},
		],
	},
];

describe( 'ArchivesTableWidget', () => {
	it( 'lists the archives grouped by type, with the groups closed', () => {
		jest.mocked( useStatsArchives ).mockReturnValue( {
			comparisonRows: { rows: ARCHIVES, hasComparison: false },
			hasComparison: false,
			isLoading: false,
			isFetching: false,
			isError: false,
			error: null,
			refetch: jest.fn(),
		} as unknown as ReturnType< typeof useStatsArchives > );

		render(
			<ArchivesTableWidget
				attributes={ { reportParams: { from: '2026-03-01', to: '2026-03-10' } } }
			/>
		);

		expect( screen.getByText( 'Taxonomies' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'News' ) ).not.toBeInTheDocument();
	} );
} );
