/**
 * Stats API mock middleware for Storybook: intercepts `@wordpress/api-fetch`
 * requests to the PA Stats proxy and returns fixture data so Stats-backed
 * widgets render without a live WordPress + WPCOM connection.
 */
/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { format, subDays } from 'date-fns';
import { seededRandom } from './data/seeded-random';
import type { APIFetchMiddleware, APIFetchOptions } from '@wordpress/api-fetch';

const STATS_BASE = '/jetpack-premium-analytics/v1/proxy/v1.1/stats';
const DAY_IN_MS = 24 * 60 * 60 * 1000;

const MOCK_CLICKS = {
	date: '2026-06-29',
	period: 'day',
	days: {},
	summary: {
		clicks: [
			{
				name: 'wordpress.org',
				views: 3840,
				icon: 'https://www.google.com/s2/favicons?domain=wordpress.org&sz=32',
				children: [
					{
						name: 'wordpress.org/plugins/jetpack-search',
						views: 2410,
						url: 'https://wordpress.org/plugins/jetpack-search',
					},
					{
						name: 'wordpress.org/plugins/jetpack-boost/',
						views: 1430,
						url: 'https://wordpress.org/plugins/jetpack-boost/',
					},
				],
			},
			{
				name: 'developer.wordpress.org',
				views: 2610,
				icon: 'https://www.google.com/s2/favicons?domain=developer.wordpress.org&sz=32',
				children: [
					{
						name: 'developer.wordpress.org/reference/functions/wp_remote_get',
						views: 1180,
						url: 'https://developer.wordpress.org/reference/functions/wp_remote_get/',
					},
					{
						name: 'developer.wordpress.org/rest-api/reference',
						views: 840,
						url: 'https://developer.wordpress.org/rest-api/reference/',
					},
					{
						name: 'developer.wordpress.org/block-editor/reference-guides',
						views: 590,
						url: 'https://developer.wordpress.org/block-editor/reference-guides/',
					},
				],
			},
			{
				name: 'jetpack.com',
				views: 1920,
				icon: 'https://www.google.com/s2/favicons?domain=jetpack.com&sz=32',
				children: [
					{
						name: 'jetpack.com/support',
						views: 910,
						url: 'https://jetpack.com/support/',
					},
					{
						name: 'jetpack.com/blog',
						views: 640,
						url: 'https://jetpack.com/blog/',
					},
					{
						name: 'jetpack.com/pricing',
						views: 370,
						url: 'https://jetpack.com/pricing/',
					},
				],
			},
			{
				name: 'woocommerce.com',
				views: 1305,
				icon: 'https://www.google.com/s2/favicons?domain=woocommerce.com&sz=32',
				children: [
					{
						name: 'woocommerce.com/documentation/plugins',
						views: 610,
						url: 'https://woocommerce.com/documentation/plugins/',
					},
					{
						name: 'woocommerce.com/products',
						views: 460,
						url: 'https://woocommerce.com/products/',
					},
					{
						name: 'woocommerce.com/posts',
						views: 235,
						url: 'https://woocommerce.com/posts/',
					},
				],
			},
			{
				name: 'example.com',
				views: 870,
				children: [
					{
						name: 'example.com/downloads/whitepaper.pdf',
						views: 530,
						url: 'https://example.com/downloads/whitepaper.pdf',
					},
					{
						name: 'example.com/demo',
						views: 340,
						url: 'https://example.com/demo/',
					},
				],
			},
		],
	},
};

const MOCK_CLICKS_COMPARISON = {
	date: '2026-05-30',
	period: 'day',
	days: {},
	summary: {
		clicks: [
			{
				name: 'wordpress.org',
				views: 3100,
				icon: 'https://www.google.com/s2/favicons?domain=wordpress.org&sz=32',
				children: [
					{
						name: 'wordpress.org/plugins/jetpack-search',
						views: 1980,
						url: 'https://wordpress.org/plugins/jetpack-search',
					},
					{
						name: 'wordpress.org/plugins/jetpack-boost/',
						views: 1120,
						url: 'https://wordpress.org/plugins/jetpack-boost/',
					},
				],
			},
			{
				name: 'developer.wordpress.org',
				views: 2940,
				icon: 'https://www.google.com/s2/favicons?domain=developer.wordpress.org&sz=32',
				children: [
					{
						name: 'developer.wordpress.org/reference/functions/wp_remote_get',
						views: 1410,
						url: 'https://developer.wordpress.org/reference/functions/wp_remote_get/',
					},
					{
						name: 'developer.wordpress.org/rest-api/reference',
						views: 870,
						url: 'https://developer.wordpress.org/rest-api/reference/',
					},
					{
						name: 'developer.wordpress.org/block-editor/reference-guides',
						views: 660,
						url: 'https://developer.wordpress.org/block-editor/reference-guides/',
					},
				],
			},
			{
				name: 'jetpack.com',
				views: 1270,
				icon: 'https://www.google.com/s2/favicons?domain=jetpack.com&sz=32',
				children: [
					{
						name: 'jetpack.com/support',
						views: 620,
						url: 'https://jetpack.com/support/',
					},
					{
						name: 'jetpack.com/blog',
						views: 410,
						url: 'https://jetpack.com/blog/',
					},
					{
						name: 'jetpack.com/pricing',
						views: 240,
						url: 'https://jetpack.com/pricing/',
					},
				],
			},
			{
				name: 'woocommerce.com',
				views: 980,
				icon: 'https://www.google.com/s2/favicons?domain=woocommerce.com&sz=32',
				children: [
					{
						name: 'woocommerce.com/documentation/plugins',
						views: 460,
						url: 'https://woocommerce.com/documentation/plugins/',
					},
					{
						name: 'woocommerce.com/products',
						views: 330,
						url: 'https://woocommerce.com/products/',
					},
					{
						name: 'woocommerce.com/posts',
						views: 190,
						url: 'https://woocommerce.com/posts/',
					},
				],
			},
		],
	},
};

// Two posts fall inside the default range, so the stories draw the published-in-period mark.
const daysAgo = ( days: number ) => format( subDays( new Date(), days ), 'yyyy-MM-dd' );

const MOCK_TOP_POSTS_POSTVIEWS = [
	{
		id: 1,
		href: 'https://example.com/hello-world/',
		date: daysAgo( 2 ),
		title: 'Hello World Post',
		type: 'post',
		status: 'publish',
		public: true,
		views: 4210,
		video_play: false,
	},
	{
		id: 2,
		href: 'https://example.com/about/',
		date: null,
		title: 'About Page',
		type: 'page',
		status: 'publish',
		public: true,
		views: 3180,
		video_play: false,
	},
	{
		id: 3,
		href: 'https://example.com/pricing/',
		date: '2026-06-12',
		title: 'Pricing',
		type: 'page',
		status: 'publish',
		public: true,
		views: 1840,
		video_play: false,
	},
	{
		id: 4,
		href: 'https://example.com/build-times/',
		date: daysAgo( 4 ),
		title: 'How we cut our build times in half',
		type: 'post',
		status: 'publish',
		public: true,
		views: 1260,
		video_play: false,
	},
	{
		id: 5,
		href: 'https://example.com/changelog/',
		date: '2026-06-22',
		title: 'Changelog',
		type: 'page',
		status: 'publish',
		public: true,
		views: 940,
		video_play: false,
	},
];

const MOCK_TOP_POSTS_COMPARISON_POSTVIEWS = [
	{
		id: 1,
		href: 'https://example.com/hello-world/',
		date: '2026-05-01',
		title: 'Hello World Post',
		type: 'post',
		status: 'publish',
		public: true,
		views: 3980,
		video_play: false,
	},
	{
		id: 2,
		href: 'https://example.com/about/',
		date: null,
		title: 'About Page',
		type: 'page',
		status: 'publish',
		public: true,
		views: 3510,
		video_play: false,
	},
	{
		id: 3,
		href: 'https://example.com/pricing/',
		date: '2026-05-12',
		title: 'Pricing',
		type: 'page',
		status: 'publish',
		public: true,
		views: 1640,
		video_play: false,
	},
	{
		id: 4,
		href: 'https://example.com/build-times/',
		date: '2026-05-18',
		title: 'How we cut our build times in half',
		type: 'post',
		status: 'publish',
		public: true,
		views: 880,
		video_play: false,
	},
];

const MOCK_TOP_POSTS = {
	date: '2026-06-29',
	period: 'day',
	days: {},
	summary: {
		postviews: [
			...MOCK_TOP_POSTS_POSTVIEWS,
			// With skip_archives=1 the API keeps the homepage-as-latest-posts
			// entry in postviews, server-titled and without a URL.
			{
				id: 0,
				href: null,
				date: null,
				title: 'Homepage (Latest posts)',
				type: 'homepage',
				status: 'publish',
				public: true,
				views: 2140,
				video_play: false,
			},
		],
		total_views: 13570,
		dropped_ids: [],
	},
};

const MOCK_TOP_POSTS_COMPARISON = {
	date: '2026-05-30',
	period: 'day',
	days: {},
	summary: {
		postviews: MOCK_TOP_POSTS_COMPARISON_POSTVIEWS,
		total_views: 10010,
		dropped_ids: [],
	},
};

// `stats/archives` groups views by archive type (one row per type); with
// skip_archives=1 the API omits `home` here — it's in the top-posts response.
const MOCK_ARCHIVES = {
	date: '2026-06-29',
	period: 'day',
	summary: {
		tax: {
			category: [
				{ value: 'News', href: 'https://example.com/category/news/', views: '430' },
				{ value: 'Guides', href: 'https://example.com/category/guides/', views: '180' },
			],
			post_tag: [ { value: 'release', href: 'https://example.com/tag/release/', views: '120' } ],
		},
		post_type: [ { value: 'post', href: 'https://example.com/type/post/', views: '460' } ],
		search: [
			{ value: 'pricing', href: 'https://example.com/?s=pricing', views: '210' },
			{ value: 'changelog', href: 'https://example.com/?s=changelog', views: '90' },
		],
	},
};

const MOCK_ARCHIVES_COMPARISON = {
	date: '2026-05-30',
	period: 'day',
	summary: {
		tax: {
			category: [ { value: 'News', href: 'https://example.com/category/news/', views: '510' } ],
		},
		search: [ { value: 'pricing', href: 'https://example.com/?s=pricing', views: '260' } ],
	},
};

// Exercises every referrer shape: multi-source drill-down (group → source →
// domain), a single-result group (flattened), and childless outbound-link domains.
const MOCK_REFERRERS = {
	date: '2026-06-29',
	period: 'day',
	days: {},
	summary: {
		groups: [
			{
				group: 'Search Engines',
				name: 'Search Engines',
				icon: 'https://www.google.com/s2/favicons?domain=google.com&sz=32',
				total: 4801,
				results: [
					{
						name: 'Google Search',
						icon: 'https://www.google.com/s2/favicons?domain=google.com&sz=32',
						views: 3936,
						children: [
							{
								name: 'google.com',
								url: 'https://www.google.com/',
								views: 3760,
							},
							{
								name: 'google.co.uk',
								url: 'https://www.google.co.uk/',
								views: 176,
							},
						],
					},
					{
						name: 'Bing',
						icon: 'https://www.google.com/s2/favicons?domain=bing.com&sz=32',
						views: 542,
						children: [
							{
								name: 'bing.com',
								url: 'https://www.bing.com/',
								views: 542,
							},
						],
					},
					{
						name: 'DuckDuckGo',
						icon: 'https://www.google.com/s2/favicons?domain=duckduckgo.com&sz=32',
						views: 323,
						children: [
							{
								name: 'duckduckgo.com',
								url: 'https://duckduckgo.com/',
								views: 323,
							},
						],
					},
				],
			},
			{
				group: 'WordPress.com Reader',
				name: 'WordPress.com Reader',
				icon: 'https://www.google.com/s2/favicons?domain=wordpress.com&sz=32',
				total: 1240,
				results: [
					{
						name: 'WordPress.com Reader',
						url: 'https://wordpress.com/read',
						views: 1240,
					},
				],
			},
			{
				group: 'twitter.com',
				name: 'twitter.com',
				url: 'https://twitter.com/',
				icon: 'https://www.google.com/s2/favicons?domain=twitter.com&sz=32',
				total: 920,
				results: { views: 920 },
			},
			{
				group: 'linkedin.com',
				name: 'linkedin.com',
				url: 'https://www.linkedin.com/',
				icon: 'https://www.google.com/s2/favicons?domain=linkedin.com&sz=32',
				total: 610,
				results: { views: 610 },
			},
			{
				group: 'news.ycombinator.com',
				name: 'news.ycombinator.com',
				url: 'https://news.ycombinator.com/',
				total: 480,
				results: { views: 480 },
			},
		],
		other_views: 120,
		total_views: 8171,
	},
};

// The comparison total exceeds every current-period value so the combined-scale
// contract is visible: the widest bar stays under 100%, matching the negative delta.
const MOCK_REFERRERS_COMPARISON = {
	date: '2026-05-30',
	period: 'day',
	days: {},
	summary: {
		groups: [
			{
				group: 'Search Engines',
				name: 'Search Engines',
				icon: 'https://www.google.com/s2/favicons?domain=google.com&sz=32',
				total: 6400,
				results: [
					{
						name: 'Google Search',
						icon: 'https://www.google.com/s2/favicons?domain=google.com&sz=32',
						views: 5650,
						children: [
							{
								name: 'google.com',
								url: 'https://www.google.com/',
								views: 5500,
							},
							{
								name: 'google.co.uk',
								url: 'https://www.google.co.uk/',
								views: 150,
							},
						],
					},
					{
						name: 'Bing',
						icon: 'https://www.google.com/s2/favicons?domain=bing.com&sz=32',
						views: 480,
						children: [
							{
								name: 'bing.com',
								url: 'https://www.bing.com/',
								views: 480,
							},
						],
					},
					{
						name: 'DuckDuckGo',
						icon: 'https://www.google.com/s2/favicons?domain=duckduckgo.com&sz=32',
						views: 270,
						children: [
							{
								name: 'duckduckgo.com',
								url: 'https://duckduckgo.com/',
								views: 270,
							},
						],
					},
				],
			},
			{
				group: 'WordPress.com Reader',
				name: 'WordPress.com Reader',
				icon: 'https://www.google.com/s2/favicons?domain=wordpress.com&sz=32',
				total: 1390,
				results: [
					{
						name: 'WordPress.com Reader',
						url: 'https://wordpress.com/read',
						views: 1390,
					},
				],
			},
			{
				group: 'twitter.com',
				name: 'twitter.com',
				url: 'https://twitter.com/',
				icon: 'https://www.google.com/s2/favicons?domain=twitter.com&sz=32',
				total: 1050,
				results: { views: 1050 },
			},
			{
				group: 'linkedin.com',
				name: 'linkedin.com',
				url: 'https://www.linkedin.com/',
				icon: 'https://www.google.com/s2/favicons?domain=linkedin.com&sz=32',
				total: 540,
				results: { views: 540 },
			},
		],
		other_views: 90,
		total_views: 7230,
	},
};

const MOCK_FILE_DOWNLOADS_FILES = [
	{
		relative_url: '/annual-report-2025.pdf',
		filename: 'annual-report-2025.pdf',
		download_url: 'https://example.com/annual-report-2025.pdf',
		downloads: '3840',
	},
	{
		relative_url: '/product-brochure.pdf',
		filename: 'product-brochure.pdf',
		download_url: 'https://example.com/product-brochure.pdf',
		downloads: '2610',
	},
	{
		relative_url: '/getting-started-guide.pdf',
		filename: 'getting-started-guide.pdf',
		download_url: 'https://example.com/getting-started-guide.pdf',
		downloads: '1920',
	},
	{
		relative_url: '/press-release-q1.docx',
		filename: 'press-release-q1.docx',
		download_url: 'https://example.com/press-release-q1.docx',
		downloads: '1305',
	},
	{
		relative_url: '/logo-assets.zip',
		filename: 'logo-assets.zip',
		download_url: 'https://example.com/logo-assets.zip',
		downloads: '870',
	},
];

const MOCK_FILE_DOWNLOADS_COMPARISON_FILES = [
	{
		relative_url: '/annual-report-2025.pdf',
		filename: 'annual-report-2025.pdf',
		download_url: 'https://example.com/annual-report-2025.pdf',
		downloads: '3200',
	},
	{
		relative_url: '/product-brochure.pdf',
		filename: 'product-brochure.pdf',
		download_url: 'https://example.com/product-brochure.pdf',
		downloads: '2900',
	},
	{
		relative_url: '/getting-started-guide.pdf',
		filename: 'getting-started-guide.pdf',
		download_url: 'https://example.com/getting-started-guide.pdf',
		downloads: '1600',
	},
	{
		relative_url: '/press-release-q1.docx',
		filename: 'press-release-q1.docx',
		download_url: 'https://example.com/press-release-q1.docx',
		downloads: '1500',
	},
	{
		relative_url: '/logo-assets.zip',
		filename: 'logo-assets.zip',
		download_url: 'https://example.com/logo-assets.zip',
		downloads: '700',
	},
];

const MOCK_FILE_DOWNLOADS = {
	date: '2026-06-29',
	period: 'day',
	days: {
		'2026-06-29': {
			files: MOCK_FILE_DOWNLOADS_FILES,
			other_downloads: 0,
			total_downloads: 10545,
		},
	},
	summary: {
		files: MOCK_FILE_DOWNLOADS_FILES,
		other_downloads: 0,
		total_downloads: 10545,
	},
};

const MOCK_FILE_DOWNLOADS_COMPARISON = {
	date: '2026-05-30',
	period: 'day',
	days: {
		'2026-05-30': {
			files: MOCK_FILE_DOWNLOADS_COMPARISON_FILES,
			other_downloads: 0,
			total_downloads: 9900,
		},
	},
	summary: {
		files: MOCK_FILE_DOWNLOADS_COMPARISON_FILES,
		other_downloads: 0,
		total_downloads: 9900,
	},
};

type UtmMock = {
	top_utm_values: Record< string, number >;
	top_posts: Record< string, unknown[] >;
};

function createUtmMock( topUtmValues: Record< string, number > ): UtmMock {
	return {
		top_utm_values: topUtmValues,
		top_posts: Object.fromEntries(
			Object.entries( topUtmValues ).map( ( [ key, value ], index ) => {
				const baseSlug = `utm-${ index + 1 }`;

				return [
					key,
					[
						{
							id: index * 2 + 1,
							title: `Landing page ${ index + 1 }`,
							views: Math.round( value * 0.6 ),
							href: `https://example.com/${ baseSlug }`,
						},
						{
							id: index * 2 + 2,
							title: `Signup page ${ index + 1 }`,
							views: Math.round( value * 0.3 ),
							href: `https://example.com/${ baseSlug }/signup`,
						},
					],
				];
			} )
		),
	};
}

// top_utm_values keys for multi-param endpoints are JSON-stringified arrays,
// matching the format the server returns and that sanitizeStatsUtmResponse parses.
const MOCK_UTM_SOURCE_MEDIUM = createUtmMock( {
	'["google","organic"]': 5200,
	'["twitter","social"]': 1800,
	'["newsletter","email"]': 950,
	'["facebook","paid"]': 720,
	'["bing","cpc"]': 380,
} );

const MOCK_UTM_SOURCE_MEDIUM_COMPARISON = createUtmMock( {
	'["google","organic"]': 4800,
	'["twitter","social"]': 2100,
	'["newsletter","email"]': 760,
	'["facebook","paid"]': 840,
	'["bing","cpc"]': 300,
} );

const MOCK_UTM_CAMPAIGN_SOURCE_MEDIUM = createUtmMock( {
	'["spring_sale","google","organic"]': 5200,
	'["newsletter_q2","newsletter","email"]': 1800,
	'["brand_awareness","twitter","social"]': 950,
	'["retargeting","facebook","paid"]': 720,
	'["product_launch","bing","cpc"]': 380,
} );

const MOCK_UTM_CAMPAIGN_SOURCE_MEDIUM_COMPARISON = createUtmMock( {
	'["spring_sale","google","organic"]': 4700,
	'["newsletter_q2","newsletter","email"]': 2100,
	'["brand_awareness","twitter","social"]': 780,
	'["retargeting","facebook","paid"]': 810,
	'["product_launch","bing","cpc"]': 330,
} );

const MOCK_UTM_SOURCE = createUtmMock( {
	google: 5200,
	twitter: 1800,
	newsletter: 950,
	facebook: 720,
	bing: 380,
} );

const MOCK_UTM_SOURCE_COMPARISON = createUtmMock( {
	google: 4800,
	twitter: 2100,
	newsletter: 760,
	facebook: 840,
	bing: 300,
} );

const MOCK_UTM_MEDIUM = createUtmMock( {
	organic: 5200,
	social: 1800,
	email: 950,
	paid: 720,
	cpc: 380,
} );

const MOCK_UTM_MEDIUM_COMPARISON = createUtmMock( {
	organic: 4800,
	social: 2100,
	email: 760,
	paid: 840,
	cpc: 300,
} );

const MOCK_UTM_CAMPAIGN = createUtmMock( {
	spring_sale: 5200,
	black_friday_early_access_wordpress_hosting_bundle_2026: 1800,
	brand_awareness: 950,
	retargeting: 720,
	product_launch: 380,
} );

const MOCK_UTM_CAMPAIGN_COMPARISON = createUtmMock( {
	spring_sale: 4700,
	black_friday_early_access_wordpress_hosting_bundle_2026: 2100,
	brand_awareness: 780,
	retargeting: 810,
	product_launch: 330,
} );

const UTM_MOCKS: Record< string, { primary: UtmMock; comparison: UtmMock } > = {
	'utm_source,utm_medium': {
		primary: MOCK_UTM_SOURCE_MEDIUM,
		comparison: MOCK_UTM_SOURCE_MEDIUM_COMPARISON,
	},
	'utm_campaign,utm_source,utm_medium': {
		primary: MOCK_UTM_CAMPAIGN_SOURCE_MEDIUM,
		comparison: MOCK_UTM_CAMPAIGN_SOURCE_MEDIUM_COMPARISON,
	},
	utm_source: { primary: MOCK_UTM_SOURCE, comparison: MOCK_UTM_SOURCE_COMPARISON },
	utm_medium: { primary: MOCK_UTM_MEDIUM, comparison: MOCK_UTM_MEDIUM_COMPARISON },
	utm_campaign: { primary: MOCK_UTM_CAMPAIGN, comparison: MOCK_UTM_CAMPAIGN_COMPARISON },
};

type GeoMode = 'country' | 'region' | 'city';

type StatsLocationItem = {
	location: string;
	views: number;
	country_code: string;
	region?: string;
	coordinates?: {
		latitude: number;
		longitude: number;
	};
};

const COUNTRY_INFO = {
	US: { country_full: 'United States', map_region: '021' },
	GB: { country_full: 'United Kingdom', map_region: '154' },
	DE: { country_full: 'Germany', map_region: '155' },
	JP: { country_full: 'Japan', map_region: '030' },
	FR: { country_full: 'France', map_region: '155' },
	BR: { country_full: 'Brazil', map_region: '005' },
	IN: { country_full: 'India', map_region: '034' },
	AU: { country_full: 'Australia', map_region: '053' },
	CA: { country_full: 'Canada', map_region: '021' },
	MX: { country_full: 'Mexico', map_region: '013' },
	HK: { country_full: 'Hong Kong', map_region: '030' },
};

const COUNTRY_ROWS: StatsLocationItem[] = [
	{ location: 'United States', views: 8500, country_code: 'US' },
	{ location: 'United Kingdom', views: 4200, country_code: 'GB' },
	{ location: 'Germany', views: 3800, country_code: 'DE' },
	{ location: 'Japan', views: 3100, country_code: 'JP' },
	{ location: 'France', views: 2900, country_code: 'FR' },
	{ location: 'Brazil', views: 2400, country_code: 'BR' },
	{ location: 'India', views: 2200, country_code: 'IN' },
	{ location: 'Australia', views: 1800, country_code: 'AU' },
	{ location: 'Canada', views: 1650, country_code: 'CA' },
	{ location: 'Mexico', views: 1400, country_code: 'MX' },
];

const COUNTRY_COMPARISON_ROWS: StatsLocationItem[] = [
	{ location: 'United States', views: 7900, country_code: 'US' },
	{ location: 'United Kingdom', views: 4550, country_code: 'GB' },
	{ location: 'Germany', views: 3200, country_code: 'DE' },
	{ location: 'Japan', views: 2850, country_code: 'JP' },
	{ location: 'France', views: 3100, country_code: 'FR' },
	{ location: 'Brazil', views: 2100, country_code: 'BR' },
	{ location: 'India', views: 2500, country_code: 'IN' },
	{ location: 'Australia', views: 1700, country_code: 'AU' },
	{ location: 'Canada', views: 1800, country_code: 'CA' },
	{ location: 'Mexico', views: 1220, country_code: 'MX' },
];

const CITY_ROWS: StatsLocationItem[] = [
	{
		location: 'North Bergen',
		views: 2716,
		country_code: 'US',
		coordinates: { latitude: 40.8043, longitude: -74.0121 },
	},
	{
		location: 'Hong Kong',
		views: 1246,
		country_code: 'HK',
		coordinates: { latitude: 22.3193, longitude: 114.1694 },
	},
	{
		location: 'London',
		views: 476,
		country_code: 'GB',
		coordinates: { latitude: 51.5072, longitude: -0.1276 },
	},
	{
		location: 'Tokyo',
		views: 390,
		country_code: 'JP',
		coordinates: { latitude: 35.6762, longitude: 139.6503 },
	},
	{
		location: 'Berlin',
		views: 330,
		country_code: 'DE',
		coordinates: { latitude: 52.52, longitude: 13.405 },
	},
];

const CITY_COMPARISON_ROWS: StatsLocationItem[] = [
	{
		location: 'North Bergen',
		views: 2400,
		country_code: 'US',
		coordinates: { latitude: 40.8043, longitude: -74.0121 },
	},
	{
		location: 'Hong Kong',
		views: 1380,
		country_code: 'HK',
		coordinates: { latitude: 22.3193, longitude: 114.1694 },
	},
	{
		location: 'London',
		views: 520,
		country_code: 'GB',
		coordinates: { latitude: 51.5072, longitude: -0.1276 },
	},
	{
		location: 'Tokyo',
		views: 340,
		country_code: 'JP',
		coordinates: { latitude: 35.6762, longitude: 139.6503 },
	},
	{
		location: 'Berlin',
		views: 370,
		country_code: 'DE',
		coordinates: { latitude: 52.52, longitude: 13.405 },
	},
];

// Keyed by `country:region`, matching the drill-down's `filter_by_country` + `filter_by_region`.
const CITY_ROWS_BY_REGION: Record< string, StatsLocationItem[] > = {
	'US:California': [
		{
			location: 'Los Angeles',
			views: 640,
			coordinates: { latitude: 34.0522, longitude: -118.2437 },
		},
		{
			location: 'San Francisco',
			views: 520,
			coordinates: { latitude: 37.7749, longitude: -122.4194 },
		},
		{
			location: 'San Diego',
			views: 310,
			coordinates: { latitude: 32.7157, longitude: -117.1611 },
		},
		{
			location: 'Sacramento',
			views: 190,
			coordinates: { latitude: 38.5816, longitude: -121.4944 },
		},
	].map( row => ( { ...row, country_code: 'US', region: 'California' } ) ),
	'US:New York': [
		{
			location: 'New York',
			views: 980,
			coordinates: { latitude: 40.7128, longitude: -74.006 },
		},
		{
			location: 'Buffalo',
			views: 170,
			coordinates: { latitude: 42.8864, longitude: -78.8784 },
		},
		{
			location: 'Rochester',
			views: 130,
			coordinates: { latitude: 43.1566, longitude: -77.6088 },
		},
	].map( row => ( { ...row, country_code: 'US', region: 'New York' } ) ),
	'GB:England': [
		{
			location: 'London',
			views: 476,
			coordinates: { latitude: 51.5072, longitude: -0.1276 },
		},
		{
			location: 'Manchester',
			views: 410,
			coordinates: { latitude: 53.4808, longitude: -2.2426 },
		},
		{
			location: 'Bristol',
			views: 220,
			coordinates: { latitude: 51.4545, longitude: -2.5879 },
		},
	].map( row => ( { ...row, country_code: 'GB', region: 'England' } ) ),
};

const REGION_ROWS_BY_COUNTRY: Record< string, StatsLocationItem[] > = {
	US: [
		{ location: 'California', views: 1800, country_code: 'US' },
		{ location: 'New York', views: 1280, country_code: 'US' },
		{ location: 'Texas', views: 1090, country_code: 'US' },
		{ location: 'Florida', views: 920, country_code: 'US' },
		{ location: 'Illinois', views: 640, country_code: 'US' },
	],
	GB: [
		{ location: 'England', views: 2100, country_code: 'GB' },
		{ location: 'Scotland', views: 760, country_code: 'GB' },
		{ location: 'Wales', views: 420, country_code: 'GB' },
		{ location: 'Northern Ireland', views: 280, country_code: 'GB' },
	],
	DE: [
		{ location: 'North Rhine-Westphalia', views: 980, country_code: 'DE' },
		{ location: 'Bavaria', views: 820, country_code: 'DE' },
		{ location: 'Berlin', views: 610, country_code: 'DE' },
		{ location: 'Hesse', views: 460, country_code: 'DE' },
	],
};

const REGION_COMPARISON_ROWS_BY_COUNTRY: Record< string, StatsLocationItem[] > = {
	US: [
		{ location: 'California', views: 1620, country_code: 'US' },
		{ location: 'New York', views: 1400, country_code: 'US' },
		{ location: 'Texas', views: 970, country_code: 'US' },
		{ location: 'Florida', views: 880, country_code: 'US' },
		{ location: 'Illinois', views: 720, country_code: 'US' },
	],
	GB: [
		{ location: 'England', views: 2200, country_code: 'GB' },
		{ location: 'Scotland', views: 690, country_code: 'GB' },
		{ location: 'Wales', views: 450, country_code: 'GB' },
		{ location: 'Northern Ireland', views: 240, country_code: 'GB' },
	],
	DE: [
		{ location: 'North Rhine-Westphalia', views: 900, country_code: 'DE' },
		{ location: 'Bavaria', views: 870, country_code: 'DE' },
		{ location: 'Berlin', views: 540, country_code: 'DE' },
		{ location: 'Hesse', views: 500, country_code: 'DE' },
	],
};

const MOCK_DEVICES_SCREENSIZE = {
	date: '2026-06-29',
	period: 'day',
	top_values: {
		desktop: 57.8,
		mobile: 37,
		tablet: 5.2,
	},
};

const MOCK_DEVICES_SCREENSIZE_COMPARISON = {
	date: '2026-05-30',
	period: 'day',
	top_values: {
		desktop: 52.3,
		mobile: 41.6,
		tablet: 6.1,
	},
};

const MOCK_DEVICES_BROWSER = {
	date: '2026-06-29',
	period: 'day',
	top_values: {
		chrome: 29451,
		safari: 3407,
		other: 2721,
		edge: 1823,
		firefox: 1444,
		opera: 169,
		samsung: 125,
		ie: 49,
		yandex: 36,
		miui: 14,
	},
};

const MOCK_DEVICES_BROWSER_COMPARISON = {
	date: '2026-05-30',
	period: 'day',
	top_values: {
		chrome: 27000,
		safari: 3800,
		other: 2500,
		edge: 1600,
		firefox: 1500,
		opera: 180,
		samsung: 118,
		ie: 60,
		yandex: 30,
		miui: 20,
	},
};

const MOCK_DEVICES_PLATFORM = {
	date: '2026-06-29',
	period: 'day',
	top_values: {
		windows: 22589,
		mac: 5981,
		android: 3140,
		linux: 2720,
		other: 2376,
		iphone: 2095,
		chrome: 149,
		ipad: 128,
		android_tablet: 74,
	},
};

const MOCK_DEVICES_PLATFORM_COMPARISON = {
	date: '2026-05-30',
	period: 'day',
	top_values: {
		windows: 21000,
		mac: 6300,
		android: 2800,
		linux: 2500,
		other: 2300,
		iphone: 2400,
		chrome: 130,
		ipad: 140,
		android_tablet: 66,
	},
};

// Heuristic: a `date` more than 1 day old is the comparison request — works for
// the default last-7-days preset but would misclassify a `today` preset (fine here).
function isComparisonRequest( path: string ): boolean {
	const queryString = path.split( '?' )[ 1 ];
	const requestDate = queryString ? new URLSearchParams( queryString ).get( 'date' ) : null;

	if ( ! requestDate ) {
		return false;
	}

	const today = new Date().toISOString().slice( 0, 10 );
	const daysFromToday = Math.floor(
		( Date.parse( today ) - Date.parse( requestDate ) ) / DAY_IN_MS
	);

	return daysFromToday > 1;
}

/**
 * The first day of the `unit` bucket a day falls in, as `stats/devices` keys its `days`.
 *
 * @param day  - A UTC date.
 * @param unit - The bucket size.
 * @return The bucket's first day, Y-m-d.
 */
function devicesBucketStart( day: Date, unit: string ): string {
	const start = new Date( day );
	if ( unit === 'week' ) {
		start.setUTCDate( start.getUTCDate() - ( ( start.getUTCDay() + 6 ) % 7 ) );
	} else if ( unit === 'month' || unit === 'quarter' || unit === 'year' ) {
		const month = {
			month: start.getUTCMonth(),
			quarter: start.getUTCMonth() - ( start.getUTCMonth() % 3 ),
			year: 0,
		}[ unit ];
		start.setUTCMonth( month, 1 );
	}
	return start.toISOString().slice( 0, 10 );
}

/**
 * A `stats/devices/screensize?unit=` response: views per screen size in each bucket of the window.
 *
 * @param query        - The request's query.
 * @param isComparison - Whether this is the previous period's request.
 * @return The response.
 */
function buildDevicesPeriodsResponse( query: URLSearchParams, isComparison: boolean ) {
	const unit = query.get( 'unit' ) || 'day';
	// The dashboard sends offset-bearing timestamps; the endpoint reads their calendar day.
	const dayOf = ( value: string ) => new Date( `${ value.slice( 0, 10 ) }T00:00:00Z` );
	const end = dayOf( getRequestDate( query ) );
	const start = dayOf( query.get( 'start_date' ) || getRequestDate( query ) );
	const views: Record< string, Record< string, number > > = {};

	for (
		let day = new Date( start ), index = 0;
		day <= end;
		day.setUTCDate( day.getUTCDate() + 1 ), index++
	) {
		const bucket = ( views[ devicesBucketStart( day, unit ) ] ??= {
			desktop: 0,
			mobile: 0,
			tablet: 0,
		} );
		const scale = isComparison ? 0.85 : 1;
		bucket.desktop += Math.round( ( 1800 + ( ( index * 137 ) % 600 ) ) * scale );
		bucket.mobile += Math.round( ( 1400 + ( ( index * 89 ) % 500 ) ) * scale );
		bucket.tablet += Math.round( ( 200 + ( ( index * 53 ) % 150 ) ) * scale );
	}
	const days = Object.fromEntries(
		Object.entries( views ).map( ( [ period, counts ] ) => [
			period,
			{
				views: counts,
				other_views: 0,
				total_views: counts.desktop + counts.mobile + counts.tablet,
			},
		] )
	);

	return { date: getRequestDate( query ).slice( 0, 10 ), unit, days, utc_offset: 0 };
}

function getRequestDate( query: URLSearchParams ) {
	return query.get( 'date' ) || new Date().toISOString().slice( 0, 10 );
}

function getLocationRows(
	geoMode: GeoMode,
	query: URLSearchParams,
	isComparison: boolean
): StatsLocationItem[] {
	if ( geoMode === 'city' ) {
		const regionFilter = query.get( 'filter_by_region' );

		if ( regionFilter ) {
			const rows = CITY_ROWS_BY_REGION[ `${ query.get( 'filter_by_country' ) }:${ regionFilter }` ];

			// Unknown regions come back empty, as the endpoint does.
			if ( ! rows ) {
				return [];
			}

			return isComparison
				? rows.map( row => ( { ...row, views: Math.round( row.views * 0.85 ) } ) )
				: rows;
		}

		return isComparison ? CITY_COMPARISON_ROWS : CITY_ROWS;
	}

	if ( geoMode === 'region' ) {
		const countryCode = query.get( 'filter_by_country' );
		const regionRows = isComparison ? REGION_COMPARISON_ROWS_BY_COUNTRY : REGION_ROWS_BY_COUNTRY;

		// Unfiltered, the endpoint returns the top regions worldwide.
		if ( ! countryCode ) {
			return Object.values( regionRows )
				.flat()
				.sort( ( a, b ) => b.views - a.views );
		}

		return regionRows[ countryCode ] ?? regionRows.US;
	}

	return isComparison ? COUNTRY_COMPARISON_ROWS : COUNTRY_ROWS;
}

function buildStatsLocationViewsResponse(
	geoMode: GeoMode,
	query: URLSearchParams,
	isComparison: boolean
) {
	const rows = getLocationRows( geoMode, query, isComparison );
	const date = getRequestDate( query );
	const totalViews = rows.reduce( ( sum, item ) => sum + item.views, 0 );

	return {
		date,
		period: query.get( 'period' ) || 'day',
		'country-info': COUNTRY_INFO,
		summary: {
			views: rows,
			other_views: 0,
			total_views: totalViews,
		},
		days: {
			[ date ]: {
				views: rows,
				other_views: 0,
				total_views: totalViews,
			},
		},
	};
}

/**
 * A count for the requested window: scaled by its length, and moved by its first day so a
 * comparison period never mirrors the current one.
 *
 * @param count - The count for 30 days, as the templates return it.
 * @param query - The request's query string.
 * @param index - The row's position, so rows do not all move together.
 * @return The count, as a string.
 */
function scaleForWindow( count: string, query: URLSearchParams, index: number ): string {
	const dayMs = 24 * 60 * 60 * 1000;
	const start = Date.parse( query.get( 'start' ) ?? '' );
	const end = Date.parse( query.get( 'end' ) ?? '' );
	if ( ! Number.isFinite( start ) || ! Number.isFinite( end ) ) {
		return count;
	}
	const drift = 1 + 0.25 * Math.sin( start / dayMs / 5 + index );

	return String( Math.round( ( Number( count ) * drift * ( end - start ) ) / dayMs / 30 ) );
}

/** One row per URL, as the `top-ai-urls` template answers: paths, and not only pages. */
const MOCK_TOP_AI_URLS = (
	[
		[ '/', 9120, '' ],
		[ '/robots.txt', 7480, '' ],
		[ '/2026/11/how-we-rebuilt-our-search/', 5310, 'How we rebuilt our search' ],
		[ '/pricing/', 4275, 'Pricing' ],
		[ '/2026/10/a-field-guide-to-ai-crawlers/', 3960, 'A field guide to AI crawlers' ],
		[ '/docs/getting-started/', 2840, '' ],
		[ '/sitemap.xml', 2105, '' ],
		[ '/about/', 1490, 'About us' ],
		[ '/2026/09/caf%C3%A9-culture-in-lisbon/', 980, 'Café culture in Lisbon' ],
		[ '/contact/', 455, 'Contact' ],
	] as const
 ).map( ( [ url, ai_requests, title ] ) => ( { url, ai_requests: String( ai_requests ), title } ) );

/** One row per company, as the `ai-companies` template answers, counts as strings. */
const MOCK_AI_COMPANIES = (
	[
		[
			'OpenAI',
			[
				[ 'GPTBot', 'ai_training', 18420, 640 ],
				[ 'ChatGPT-User', 'ai_assistants_agents', 6310, 0 ],
				[ 'OAI-SearchBot', 'ai_search', 2204, 0 ],
			],
		],
		[
			'Anthropic',
			[
				[ 'ClaudeBot', 'ai_training', 12950, 310 ],
				[ 'Claude-User', 'ai_assistants_agents', 1876, 0 ],
			],
		],
		[ 'Meta', [ [ 'meta-externalagent', 'ai_training', 9480, 2150 ] ] ],
		[
			'Perplexity',
			[
				[ 'PerplexityBot', 'ai_search', 5120, 0 ],
				[ 'Perplexity-User', 'ai_assistants_agents', 940, 0 ],
			],
		],
		[ 'Amazon', [ [ 'Amazonbot', 'ai_training', 4730, 0 ] ] ],
		[ 'ByteDance', [ [ 'Bytespider', 'ai_training', 3890, 4120 ] ] ],
		[ 'Google', [ [ 'Google-Extended', 'ai_training', 3105, 0 ] ] ],
		[ 'Apple', [ [ 'Applebot-Extended', 'ai_training', 2260, 0 ] ] ],
		[ 'Mistral', [ [ 'MistralAI-User', 'ai_assistants_agents', 1430, 0 ] ] ],
		[ 'Unknown', [ [ 'Unknown', '', 1290, 85 ] ] ],
		[ 'Cohere', [ [ 'cohere-ai', 'ai_training', 870, 0 ] ] ],
		[ 'DuckDuckGo', [ [ 'DuckAssistBot', 'ai_assistants_agents', 612, 0 ] ] ],
		[ 'You.com', [ [ 'YouBot', 'ai_search', 405, 0 ] ] ],
	] as const
 ).map( ( [ company, bots ] ) => ( {
	company_key: company.toLowerCase().replace( /[^a-z0-9]+/g, '-' ),
	company,
	crawl_requests: String( bots.reduce( ( sum, bot ) => sum + bot[ 2 ], 0 ) ),
	blocked: String( bots.reduce( ( sum, bot ) => sum + bot[ 3 ], 0 ) ),
	bots: bots.map( ( [ bot_name, bot_type, crawl_requests, blocked ] ) => ( {
		bot_name,
		bot_type,
		crawl_requests: String( crawl_requests ),
		blocked: String( blocked ),
	} ) ),
} ) );

/** Bots per group for 30 days, in the `bot-activity` template's display order. */
const MOCK_BOT_ACTIVITY: [ string, [ string, number ][] ][] = [
	[
		'ai_training',
		[
			[ 'GPTBot', 41220 ],
			[ 'ClaudeBot', 23480 ],
			[ 'meta-externalagent', 9105 ],
		],
	],
	[
		'ai_search',
		[
			[ 'Applebot', 61840 ],
			[ 'OAI-SearchBot', 12210 ],
		],
	],
	[
		'ai_assistants_agents',
		[
			[ 'ChatGPT-User', 8640 ],
			[ 'Perplexity-User', 1550 ],
		],
	],
	[
		'search_engines',
		[
			[ 'Googlebot', 459020 ],
			[ 'bingbot', 88310 ],
		],
	],
	[
		'other_known',
		[
			[ 'facebookexternalhit', 98420 ],
			[ 'Generic Feed Fetcher', 55570 ],
			[ 'WordPress', 31240 ],
			[ 'AhrefsBot', 24740 ],
			[ 'axios', 11020 ],
		],
	],
	[ 'unidentified', [ [ 'Generic Bot', 209800 ] ] ],
];

/**
 * One row per bucket of the requested window, as ClickHouse answers: counts as
 * strings, and no row for a bucket without requests (every seventh here). The
 * counts follow the bucket's date, so a comparison window reads its own.
 *
 * @param query - The request's query string.
 * @return The `edge-bot-requests` rows.
 */
function buildEdgeBotRequestsResponse( query: URLSearchParams ) {
	const step = ( query.get( 'granularity' ) === 'hour' ? 1 : 24 ) * 60 * 60 * 1000;
	const start = Date.parse( `${ query.get( 'start' ) }T00:00:00Z` );
	const end = Date.parse( `${ query.get( 'end' ) }T00:00:00Z` );
	const rows = [];

	for ( let time = start; time < end; time += step ) {
		const bucket = Math.floor( time / step );
		if ( bucket % 7 === 6 ) {
			continue;
		}
		const wave = 1 + 0.4 * Math.sin( bucket / 2 );
		rows.push( {
			ts: new Date( time ).toISOString().slice( 0, 19 ).replace( 'T', ' ' ),
			human_requests: String( Math.round( 5200 * wave ) ),
			ai_requests: String( Math.round( 1400 * ( 2 - wave ) ) ),
			other_requests: String( Math.round( 900 * wave ) ),
			blocked_requests: String( Math.round( 320 * ( 2 - wave ) ) ),
		} );
	}

	return rows;
}

/** A number from 0 to 1 that the same text always gives, so a page keeps its figures. */
function textUnit( text: string ): number {
	let hash = 0;
	for ( const char of text ) {
		hash = ( hash * 31 + char.charCodeAt( 0 ) ) % 233280;
	}
	return hash / 233280;
}

/** A post's human requests from the day it was published, as a share of its busiest day. */
const POST_LAUNCH_SHARES = [ 0.35, 1, 0.45, 0.15, 0.08 ];

/** People's requests by hour of the day, relative to the busiest: a news post's day on thedispatch.com. */
const HUMAN_HOUR_SHAPE = [
	0.2, 0.15, 0.09, 0.08, 0.08, 0.15, 0.3, 0.9, 1, 1, 0.95, 0.8, 0.8, 0.7, 0.5, 0.5, 0.6, 0.5, 0.5,
	0.4, 0.33, 0.37, 0.35, 0.23,
];
const HUMAN_HOUR_TOTAL = HUMAN_HOUR_SHAPE.reduce( ( sum, share ) => sum + share, 0 );

/**
 * One row per page and day, or page and hour, with requests, for any page asked for. The shape
 * follows news sites' edge logs: a dated post peaks the day after it is published and settles to a
 * tail, while AI bots keep a steady pace; any other page is steady. People follow the clock within a
 * day, bots much less. Buckets before a post's date, and buckets with no requests, have no row.
 *
 * @param urls  - The requested paths.
 * @param query - The request's query string.
 * @return The `edge-bot-requests-by-url` rows for `granularity=day` or `hour`.
 */
function buildEdgeBotRequestsByUrlSeries( urls: string[], query: URLSearchParams ) {
	const dayMs = 24 * 60 * 60 * 1000;
	const hourly = query.get( 'granularity' ) === 'hour';
	const start = Date.parse( `${ query.get( 'start' ) }T00:00:00Z` );
	const end = Date.parse( `${ query.get( 'end' ) }T00:00:00Z` );
	const rows = [];

	for ( const url of urls ) {
		const unit = textUnit( url );
		const published = url.match( /^\/(\d{4})\/(\d{2})\/(\d{2})\// );
		const publishedDay = published
			? Date.parse( `${ published[ 1 ] }-${ published[ 2 ] }-${ published[ 3 ] }T00:00:00Z` ) /
				dayMs
			: null;
		const peak = 800 + 1600 * unit;
		const tail = 0.02 + 0.1 * textUnit( `${ url }#tail` );
		const aiPace = 20 + 60 * textUnit( `${ url }#ai` );

		for ( let time = start; time < end; time += dayMs ) {
			const day = time / dayMs;
			const age = publishedDay === null ? null : day - publishedDay;
			if ( age !== null && age < 0 ) {
				continue;
			}
			const random = seededRandom( Math.floor( unit * 233280 ) + day );
			const noise = 0.85 + 0.3 * random();
			const weekly = 1 + 0.15 * Math.sin( ( 2 * Math.PI * day ) / 7 );
			const share = age === null ? 0.6 : ( POST_LAUNCH_SHARES[ age ] ?? tail );
			const human = peak * share * weekly * noise;
			const ai = aiPace * ( age === 0 ? 0.5 : 1 ) * ( 0.9 + 0.2 * random() );
			const other = human * 0.45 + aiPace * 1.5 * noise;
			const blocked = random() < 0.1 ? 10 + 20 * random() : 4 * random();
			const buckets = hourly
				? HUMAN_HOUR_SHAPE.map( ( hourShare, hour ) => {
						const people = hourShare / HUMAN_HOUR_TOTAL;
						const jitter = 0.7 + 0.6 * random();
						return {
							time: time + hour * 60 * 60 * 1000,
							counts: [
								human * people,
								( ai / 24 ) * jitter,
								other * ( 0.6 / 24 + 0.4 * people ),
								( blocked / 24 ) * 2 * random(),
							],
						};
					} )
				: [ { time, counts: [ human, ai, other, blocked ] } ];

			for ( const bucket of buckets ) {
				const [ humanCount, aiCount, otherCount, blockedCount ] = bucket.counts.map( Math.round );
				if ( humanCount + aiCount + otherCount + blockedCount === 0 ) {
					continue;
				}
				rows.push( {
					url,
					ts: new Date( bucket.time ).toISOString().slice( 0, 19 ).replace( 'T', ' ' ),
					human_requests: String( humanCount ),
					ai_requests: String( aiCount ),
					other_requests: String( otherCount ),
					blocked_requests: String( blockedCount ),
				} );
			}
		}
	}

	return rows;
}

export function getStatsMock( path: string ): unknown | null {
	const withoutBase = path.slice( STATS_BASE.length );
	const queryIndex = withoutBase.indexOf( '?' );
	const subPath = queryIndex === -1 ? withoutBase : withoutBase.slice( 0, queryIndex );
	const query = new URLSearchParams( queryIndex === -1 ? '' : withoutBase.slice( queryIndex + 1 ) );
	const isComparison = isComparisonRequest( path );

	if ( subPath === '/clicks' ) {
		return isComparison ? MOCK_CLICKS_COMPARISON : MOCK_CLICKS;
	}

	if ( subPath.startsWith( '/top-posts' ) ) {
		return isComparison ? MOCK_TOP_POSTS_COMPARISON : MOCK_TOP_POSTS;
	}

	if ( subPath.startsWith( '/archives' ) ) {
		return isComparison ? MOCK_ARCHIVES_COMPARISON : MOCK_ARCHIVES;
	}

	if ( subPath.startsWith( '/referrers' ) ) {
		return isComparison ? MOCK_REFERRERS_COMPARISON : MOCK_REFERRERS;
	}

	if ( subPath.startsWith( '/file-downloads' ) ) {
		return isComparison ? MOCK_FILE_DOWNLOADS_COMPARISON : MOCK_FILE_DOWNLOADS;
	}

	const locationViewsMatch = subPath.match( /^\/location-views\/(country|region|city)$/ );
	if ( locationViewsMatch ) {
		return buildStatsLocationViewsResponse(
			locationViewsMatch[ 1 ] as GeoMode,
			query,
			isComparison
		);
	}

	// /stats/utm/{utmParam} — strip leading slash and match against known params.
	if ( subPath.startsWith( '/utm/' ) ) {
		const utmParam = subPath.slice( '/utm/'.length );
		const mock = UTM_MOCKS[ utmParam ];

		if ( mock ) {
			return isComparison ? mock.comparison : mock.primary;
		}

		return { top_utm_values: {}, top_posts: {} };
	}

	if ( subPath === '/ua-queries' && query.get( 'template' ) === 'top-ai-urls' ) {
		return MOCK_TOP_AI_URLS.map( ( row, index ) => ( {
			...row,
			ai_requests: scaleForWindow( row.ai_requests, query, index ),
		} ) );
	}

	if ( subPath === '/ua-queries' && query.get( 'template' ) === 'edge-bot-requests-by-url' ) {
		const urls = [ ...query.entries() ].flatMap( ( [ key, value ] ) =>
			/^urls\[\d+\]$/.test( key ) ? [ value ] : []
		);
		if ( query.get( 'granularity' ) === 'day' || query.get( 'granularity' ) === 'hour' ) {
			return buildEdgeBotRequestsByUrlSeries( urls, query );
		}

		return MOCK_TOP_AI_URLS.flatMap( ( row, index ) =>
			urls.includes( String( row.url ) )
				? [ { url: row.url, ai_requests: scaleForWindow( row.ai_requests, query, index ) } ]
				: []
		);
	}

	if ( subPath === '/ua-queries' && query.get( 'template' ) === 'ai-companies' ) {
		return MOCK_AI_COMPANIES.map( ( company, index ) => {
			const bots = company.bots.map( ( bot, botIndex ) => ( {
				...bot,
				crawl_requests: scaleForWindow( bot.crawl_requests, query, index + botIndex ),
				blocked: scaleForWindow( bot.blocked, query, index + botIndex + 1 ),
			} ) );

			return {
				...company,
				crawl_requests: String(
					bots.reduce( ( sum, bot ) => sum + Number( bot.crawl_requests ), 0 )
				),
				blocked: String( bots.reduce( ( sum, bot ) => sum + Number( bot.blocked ), 0 ) ),
				bots,
			};
		} );
	}

	if ( subPath === '/ua-queries' && query.get( 'template' ) === 'bot-activity' ) {
		const days =
			( Date.parse( query.get( 'end' ) ?? '' ) - Date.parse( query.get( 'start' ) ?? '' ) ) /
			( 24 * 60 * 60 * 1000 );
		// A different start gives different figures, so a comparison period never mirrors the current one.
		const startDay = Date.parse( query.get( 'start' ) ?? '' ) / ( 24 * 60 * 60 * 1000 );

		return MOCK_BOT_ACTIVITY.flatMap( ( [ bot_group, bots ], index ) => {
			const drift = 1 + 0.25 * Math.sin( startDay / 5 + index );
			const scale = ( requests: number ) => Math.round( ( requests * days * drift ) / 30 );
			const group_total = bots.reduce( ( sum, [ , requests ] ) => sum + scale( requests ), 0 );

			return bots.map( ( [ bot_name, requests ] ) => ( {
				bot_group,
				group_order: index + 1,
				bot_name,
				total: scale( requests ),
				group_total,
			} ) );
		} );
	}

	if ( subPath === '/ua-queries' && query.get( 'template' ) === 'edge-bot-requests' ) {
		return buildEdgeBotRequestsResponse( query );
	}

	if ( subPath.startsWith( '/devices/screensize' ) && query.get( 'unit' ) ) {
		return buildDevicesPeriodsResponse( query, isComparison );
	}
	if ( subPath.startsWith( '/devices/screensize' ) ) {
		return isComparison ? MOCK_DEVICES_SCREENSIZE_COMPARISON : MOCK_DEVICES_SCREENSIZE;
	}
	if ( subPath.startsWith( '/devices/browser' ) ) {
		return isComparison ? MOCK_DEVICES_BROWSER_COMPARISON : MOCK_DEVICES_BROWSER;
	}
	if ( subPath.startsWith( '/devices/client_type' ) || subPath.startsWith( '/devices/platform' ) ) {
		return isComparison ? MOCK_DEVICES_PLATFORM_COMPARISON : MOCK_DEVICES_PLATFORM;
	}

	return null;
}

function prepareStatsMockResponse( mock: unknown, parse?: boolean ) {
	if ( parse === false ) {
		return new Response( JSON.stringify( mock ), {
			status: 200,
			headers: { 'Content-Type': 'application/json' },
		} );
	}

	return mock;
}

const statsMocksMiddleware: APIFetchMiddleware = async ( options: APIFetchOptions, next ) => {
	const requestPath = options.path ?? options.url ?? '';

	if ( ! requestPath.startsWith( STATS_BASE ) ) {
		return next( options );
	}

	const mock = getStatsMock( requestPath );

	if ( mock !== null ) {
		return prepareStatsMockResponse( mock, options.parse );
	}

	// Unknown endpoints may belong to the shared report mocks; fall through rather
	// than swallowing them, since module load order decides which mock runs first.
	return next( options );
};

let registered = false;

/**
 * Registers the Stats API mock middleware. Idempotent.
 */
export function registerStatsMocks(): void {
	if ( registered ) {
		return;
	}
	registered = true;
	apiFetch.use( statsMocksMiddleware );
}
