const mockRecordEvent = jest.fn();

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: {
		tracks: { recordEvent: ( ...args: unknown[] ) => mockRecordEvent( ...args ) },
	},
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteType: () => 'jetpack',
} ) );

import { fireEvent, render, screen } from '@testing-library/react';
import RecentPosts, { type RecentPost } from '..';

const posts: RecentPost[] = [
	{
		id: 1,
		title: 'Sent newsletter',
		status: 'publish',
		date: '2026-07-23T12:00:00+00:00',
		url: 'https://example.com/sent-newsletter/',
		image: 'https://example.com/image.jpg',
		recipients: 122,
		openRatePercent: 58,
		clickRatePercent: 21,
	},
	{
		id: 2,
		title: 'Post without sends yet',
		status: 'publish',
		date: '2026-07-24T12:00:00+00:00',
		url: 'https://example.com/post-without-sends-yet/',
		image: null,
		recipients: null,
		openRatePercent: null,
		clickRatePercent: null,
	},
];

const defaultProps = {
	posts,
	viewAllUrl: 'https://example.com/wp-admin/edit.php',
	createPostUrl: 'https://example.com/wp-admin/post-new.php',
	isLoading: false,
	isError: false,
	onRetry: jest.fn(),
};

describe( 'RecentPosts', () => {
	beforeEach( () => {
		defaultProps.onRetry.mockReset();
		mockRecordEvent.mockReset();
	} );

	it( 'renders published posts with metrics only when available', () => {
		render( <RecentPosts { ...defaultProps } /> );

		expect( screen.getAllByRole( 'columnheader' ).map( cell => cell.textContent ) ).toEqual( [
			'Post',
			'Status',
			'Recipients',
			'Opens',
			'Clicks',
		] );
		expect( screen.getByRole( 'link', { name: 'Sent newsletter' } ) ).toHaveAttribute(
			'href',
			'https://example.com/sent-newsletter/'
		);
		expect( screen.getByRole( 'link', { name: 'Post without sends yet' } ) ).toHaveAttribute(
			'href',
			'https://example.com/post-without-sends-yet/'
		);
		expect( screen.getAllByText( 'Published' ) ).toHaveLength( 2 );
		expect( screen.getByText( '122' ) ).toBeInTheDocument();
		expect( screen.getByText( '58%' ) ).toBeInTheDocument();
		expect( screen.getByText( '21%' ) ).toBeInTheDocument();
		expect( screen.getAllByText( '—' ) ).toHaveLength( 3 );
		expect( screen.getByTestId( 'post-image' ) ).toHaveAttribute(
			'src',
			'https://example.com/image.jpg'
		);
		expect( screen.getByTestId( 'post-image-placeholder' ) ).toBeInTheDocument();
		expect(
			screen.getByText(
				new Intl.DateTimeFormat( undefined, { dateStyle: 'medium' } ).format(
					new Date( posts[ 0 ].date )
				)
			)
		).toBeInTheDocument();
		expect(
			screen.getByText(
				new Intl.DateTimeFormat( undefined, { dateStyle: 'medium' } ).format(
					new Date( posts[ 1 ].date )
				)
			)
		).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'View all' } ) ).toHaveAttribute(
			'href',
			defaultProps.viewAllUrl
		);
	} );

	it( 'renders Tracking off for opens and clicks while keeping recipients and tracked rows intact', () => {
		render(
			<RecentPosts
				{ ...defaultProps }
				posts={ [
					posts[ 0 ],
					{
						...posts[ 0 ],
						id: 3,
						title: 'Untracked newsletter',
						recipients: 80,
						openRatePercent: null,
						clickRatePercent: null,
						trackingDisabled: true,
					},
				] }
			/>
		);

		expect( screen.getByText( '58%' ) ).toBeInTheDocument();
		expect( screen.getByText( '21%' ) ).toBeInTheDocument();
		expect( screen.getByText( '80' ) ).toBeInTheDocument();
		expect( screen.getAllByText( 'Tracking off' ) ).toHaveLength( 2 );
		expect( screen.queryByText( '—' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( '0%' ) ).not.toBeInTheDocument();
	} );

	it( 'decodes HTML entities in the post title and its link label', () => {
		render(
			<RecentPosts
				{ ...defaultProps }
				posts={ [
					{
						...posts[ 0 ],
						title: 'Tom &#038; Jerry&#8217;s &#8211; test',
					},
				] }
			/>
		);

		expect( screen.getByText( 'Tom & Jerry’s – test' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Tom & Jerry’s – test' } ) ).toBeInTheDocument();
	} );

	it( 'renders loading, empty, and error states with their actions', () => {
		const { rerender } = render( <RecentPosts { ...defaultProps } posts={ [] } isLoading /> );
		expect( screen.getByText( 'Loading recent posts…' ) ).toBeInTheDocument();

		rerender( <RecentPosts { ...defaultProps } posts={ [] } /> );
		expect( screen.getByText( 'No posts yet.' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Create a post' } ) ).toHaveAttribute(
			'href',
			defaultProps.createPostUrl
		);
		expect( mockRecordEvent ).toHaveBeenCalledTimes( 1 );
		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_newsletter_stats_state_view', {
			site_type: 'jetpack',
			area: 'recent_posts',
			state: 'empty',
		} );

		rerender( <RecentPosts { ...defaultProps } posts={ [] } /> );
		expect( mockRecordEvent ).toHaveBeenCalledTimes( 1 );

		rerender( <RecentPosts { ...defaultProps } posts={ [] } isError /> );
		expect( screen.getByText( 'Recent posts could not be loaded.' ) ).toBeInTheDocument();
		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_newsletter_stats_state_view', {
			site_type: 'jetpack',
			area: 'recent_posts',
			state: 'error',
		} );
		// This direct callback test does not need user-event's pointer simulation.
		// eslint-disable-next-line testing-library/prefer-user-event
		fireEvent.click( screen.getByRole( 'button', { name: 'Retry' } ) );
		expect( defaultProps.onRetry ).toHaveBeenCalledTimes( 1 );
		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_newsletter_stats_retry_click', {
			site_type: 'jetpack',
			area: 'recent_posts',
		} );
	} );

	it( 'records a recent-post click with its id and status', () => {
		const { rerender } = render( <RecentPosts { ...defaultProps } /> );

		expect( mockRecordEvent ).not.toHaveBeenCalled();
		rerender( <RecentPosts { ...defaultProps } /> );
		expect( mockRecordEvent ).not.toHaveBeenCalled();

		// This direct callback test does not need user-event's pointer simulation.
		// eslint-disable-next-line testing-library/prefer-user-event
		fireEvent.click( screen.getByRole( 'link', { name: 'Post without sends yet' } ) );

		expect( mockRecordEvent ).toHaveBeenCalledTimes( 1 );
		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_newsletter_stats_post_click', {
			site_type: 'jetpack',
			post_id: 2,
			post_status: 'publish',
			position: 2,
		} );
	} );

	it( 'records leaving Stats for the posts list or a new post', () => {
		const { rerender } = render( <RecentPosts { ...defaultProps } /> );

		// This direct callback test does not need user-event's pointer simulation.
		// eslint-disable-next-line testing-library/prefer-user-event
		fireEvent.click( screen.getByRole( 'link', { name: 'View all' } ) );
		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_newsletter_stats_view_all_click', {
			site_type: 'jetpack',
		} );

		rerender( <RecentPosts { ...defaultProps } posts={ [] } /> );
		// eslint-disable-next-line testing-library/prefer-user-event
		fireEvent.click( screen.getByRole( 'link', { name: 'Create a post' } ) );
		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_newsletter_stats_create_post_click', {
			site_type: 'jetpack',
		} );
	} );
} );
