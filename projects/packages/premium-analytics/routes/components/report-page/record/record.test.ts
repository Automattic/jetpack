import {
	getSingleReportLayout,
	resolveSingleReportControls,
	type ReportPageRecord,
} from './record';

const VIDEO_PAGE: ReportPageRecord = {
	id: 'analytics/video',
	path: 'video',
	label: 'Video',
	dashboard_section: 'traffic',
	feature: 'videos',
	icon: 'jpa/video',
	controls: null,
	preferences_scope: 'jetpack-premium-analytics/video-detail',
	default_layout: [ { uuid: 'embeds', type: 'jpa/video-detail-embeds' } ],
	sections: [],
};

const POST_PAGE: ReportPageRecord = {
	...VIDEO_PAGE,
	id: 'analytics/post',
	path: 'post',
	label: 'Post',
	dashboard_section: null,
	default_layout: [],
	sections: [
		{
			slug: 'traffic',
			label: 'Traffic',
			default_layout: [ { uuid: 'a', type: 'jpa/a' } ],
			controls: null,
		},
		{
			slug: 'emails',
			label: 'Emails',
			default_layout: [ { uuid: 'b', type: 'jpa/b' } ],
			controls: [],
		},
	],
};

describe( 'getSingleReportLayout', () => {
	it( 'answers the page layout for a page with one layout', () => {
		expect( getSingleReportLayout( VIDEO_PAGE, undefined ) ).toBe( VIDEO_PAGE.default_layout );
	} );

	it( 'answers the layout of the active section', () => {
		expect( getSingleReportLayout( POST_PAGE, POST_PAGE.sections[ 1 ] ) ).toBe(
			POST_PAGE.sections[ 1 ].default_layout
		);
	} );
} );

describe( 'resolveSingleReportControls', () => {
	const page = {
		...POST_PAGE,
		controls: [
			{
				id: 'range',
				type: 'jpa/report-params',
				elements: [ { value: 'last-7-days', label: 'Last 7 days' } ],
			},
		],
	};

	it( 'lets a section override the page, and inherit it with null', () => {
		expect( resolveSingleReportControls( page, page.sections[ 1 ] ) ).toEqual( [] );
		expect( resolveSingleReportControls( page, page.sections[ 0 ] ) ).toBe( page.controls );
		expect( resolveSingleReportControls( VIDEO_PAGE, undefined ) ).toBeNull();
	} );
} );
