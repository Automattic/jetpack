import { renderHook, waitFor } from '@testing-library/react';
import { getApiFetchMock, mockApiFetch } from '../../test-utils/mock-api-fetch';
import { createTestWrapper } from '../../test-utils/query-client-wrapper';
import { selectVideoStats, useVideoStats } from '../use-video-stats';

const RESPONSE = {
	days: {
		'2026-05-15': {
			data: [
				{ post_id: 42, views: 10, impressions: 100, watch_time: 0.5 },
				{ post_id: 7, views: 99, impressions: 999, watch_time: 9 },
			],
		},
		'2026-05-16': { data: [ { post_id: '42', views: 5, impressions: 20, watch_time: 0.25 } ] },
		'2026-05-17': {},
	},
};

describe( 'selectVideoStats', () => {
	it( 'sums only the rows of the given video', () => {
		expect( selectVideoStats( RESPONSE, '42' ) ).toEqual( {
			views: 15,
			impressions: 120,
			watchTimeSeconds: 2700,
		} );
	} );

	it( 'returns zeros for a video without activity', () => {
		const zeros = { views: 0, impressions: 0, watchTimeSeconds: 0 };
		expect( selectVideoStats( RESPONSE, '4' ) ).toEqual( zeros );
		expect( selectVideoStats( undefined, '42' ) ).toEqual( zeros );
	} );
} );

describe( 'useVideoStats', () => {
	it( 'reads the last 30 days and selects the video', async () => {
		mockApiFetch( async () => RESPONSE );
		const { result } = renderHook( () => useVideoStats( '42' ), { wrapper: createTestWrapper() } );

		await waitFor( () => expect( result.current.data?.views ).toBe( 15 ) );
		const [ [ args ] ] = getApiFetchMock().mock.calls;
		expect( ( args as { path: string } ).path ).toContain( 'num=30' );
	} );
} );
