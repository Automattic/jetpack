import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { mockApiFetch } from '../../../test-utils/mock-api-fetch';
import { createTestWrapper } from '../../../test-utils/query-client-wrapper';
import VideoStatsCard from '../video-stats-card';

const RESPONSE = {
	days: {
		'2026-05-15': { data: [ { post_id: 42, views: 1234, impressions: 5678, watch_time: 1.5 } ] },
	},
};

const renderCard = () =>
	render( <VideoStatsCard videoId="42" />, { wrapper: createTestWrapper() } );

describe( 'VideoStatsCard', () => {
	it( 'shows the three metrics of the video', async () => {
		mockApiFetch( async () => RESPONSE );
		renderCard();

		await expect( screen.findByText( '1,234' ) ).resolves.toBeInTheDocument();
		expect( screen.getByText( '5,678' ) ).toBeInTheDocument();
		expect( screen.getByText( '1.5 h' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Last 30 days' ) ).toBeInTheDocument();
	} );

	it( 'shows zeros for a video without activity', async () => {
		mockApiFetch( async () => ( { days: {} } ) );
		renderCard();

		await expect( screen.findAllByText( '0' ) ).resolves.toHaveLength( 2 );
		expect( screen.getByText( '0 s' ) ).toBeInTheDocument();
	} );

	it( 'offers a retry instead of zeros when the request fails', async () => {
		mockApiFetch( async () => {
			throw { code: 'videopress_stats_request_failed', message: 'Server error.' };
		} );
		renderCard();

		const retry = await screen.findByRole( 'button', { name: 'Retry' } );
		expect( screen.queryByText( 'Views' ) ).not.toBeInTheDocument();

		mockApiFetch( async () => RESPONSE );
		await userEvent.click( retry );
		await expect( screen.findByText( '1,234' ) ).resolves.toBeInTheDocument();
	} );
} );
