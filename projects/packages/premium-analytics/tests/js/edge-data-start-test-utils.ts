/**
 * Answer the site-wide `edge-bot-requests` the AI widgets read to find where the edge logs start, and hand
 * every other request to `widgetFetch`, whose calls then hold the widget's own requests only.
 *
 * @param apiFetchMock   - The mocked `@wordpress/api-fetch`.
 * @param widgetFetch    - The mock that answers the widget's own requests.
 * @param firstLoggedDay - The first day the edge logged, as `YYYY-MM-DD`; by default every window is covered.
 */
export function routeEdgeDataStart(
	apiFetchMock: jest.Mock,
	widgetFetch: jest.Mock,
	firstLoggedDay = ''
) {
	apiFetchMock.mockImplementation( ( options: { path: string } ) => {
		const params = new URL( options.path, 'https://x.test' ).searchParams;
		if ( params.get( 'template' ) !== 'edge-bot-requests' ) {
			return widgetFetch( options );
		}
		const start = params.get( 'start' ) ?? '';
		const day = start > firstLoggedDay ? start : firstLoggedDay;
		const logged = day < ( params.get( 'end' ) ?? '' );
		return Promise.resolve(
			logged
				? [
						{
							ts: `${ day } 00:00:00`,
							human_requests: '1',
							ai_requests: '0',
							other_requests: '0',
							blocked_requests: '0',
						},
					]
				: []
		);
	} );
}

/**
 * The day after a date's day, for logs that start one day into a period.
 *
 * @param date - A date or date-time whose first ten characters are `YYYY-MM-DD`.
 * @return The next day, as `YYYY-MM-DD`.
 */
export function dayAfter( date = '' ) {
	return new Date( Date.parse( `${ date.slice( 0, 10 ) }T00:00:00Z` ) + 24 * 60 * 60 * 1000 )
		.toISOString()
		.slice( 0, 10 );
}
