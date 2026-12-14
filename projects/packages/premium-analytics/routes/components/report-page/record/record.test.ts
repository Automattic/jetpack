import { getReportPageLayout, resolveReportPageControls, type ReportPageRecord } from './record';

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
	data_policy: null,
	policy_message: null,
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

describe( 'getReportPageLayout', () => {
	it( 'answers the page layout for a page with one layout', () => {
		expect( getReportPageLayout( VIDEO_PAGE, undefined ) ).toBe( VIDEO_PAGE.default_layout );
	} );

	it( 'answers the layout of the active section', () => {
		expect( getReportPageLayout( POST_PAGE, POST_PAGE.sections[ 1 ] ) ).toBe(
			POST_PAGE.sections[ 1 ].default_layout
		);
	} );
} );

describe( 'resolveReportPageControls', () => {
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
		expect( resolveReportPageControls( page, page.sections[ 1 ] ) ).toEqual( [] );
		expect( resolveReportPageControls( page, page.sections[ 0 ] ) ).toBe( page.controls );
		expect( resolveReportPageControls( VIDEO_PAGE, undefined ) ).toBeNull();
	} );
} );
