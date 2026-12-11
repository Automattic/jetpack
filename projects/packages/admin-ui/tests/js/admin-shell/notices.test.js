import { moduleOwners, ownerOnStack } from '../../../src/admin-shell/notices';

const base = 'https://example.org/wp-content/plugins/jetpack/jetpack_vendor/automattic';
const imports = {
	'forms/route': `${ base }/jetpack-forms/build/routes/responses/route.min.js?ver=2`,
	'shared/content': `${ base }/shared/build/routes/x/content.min.js?ver=2`,
	'jetpack-videopress/routes/dashboard/content': `${ base }/jetpack-videopress/build/routes/dashboard/content.min.js?ver=2`,
	'jetpack-videopress/widgets/top-videos/render': `${ base }/jetpack-videopress/build/widgets/top-videos/render.min.js?ver=2`,
	'jetpack-premium-analytics/routes/dashboard/content': `${ base }/jetpack-premium-analytics/build/routes/dashboard/content.min.js?ver=2`,
	'jetpack-premium-analytics/widgets/clicks/render': `${ base }/jetpack-premium-analytics/build/widgets/clicks/render.min.js?ver=2`,
	'broken/content': 'https://[broken',
};
const page = ( content, ...modules ) => ( {
	routes: [ { path: '/', content_module: content }, { path: '/x' } ],
	modules,
} );
const members = {
	forms: {
		routes: [ { path: '/', route_module: 'forms/route', content_module: 'shared/content' } ],
	},
	newsletter: page( 'shared/content' ),
	videopress: page( 'jetpack-videopress/routes/dashboard/content' ),
	analytics: page(
		'jetpack-premium-analytics/routes/dashboard/content',
		'jetpack-premium-analytics/widgets/clicks/render',
		'jetpack-videopress/widgets/top-videos/render'
	),
	broken: page( 'broken/content' ),
	unmapped: page( 'not/in/the/map' ),
};

describe( 'moduleOwners', () => {
	const ownerOf = moduleOwners( members, imports );

	it.each( [
		[
			'a route module, whatever the query',
			'jetpack-forms/build/routes/responses/route.min.js?ver=9',
			'forms',
		],
		[ 'a module two pages run', 'shared/build/routes/x/content.min.js', null ],
		[
			'a widget of its own',
			'jetpack-premium-analytics/build/widgets/clicks/render.min.js',
			'analytics',
		],
		[
			"another package's widget, hosted",
			'jetpack-videopress/build/widgets/top-videos/render.min.js',
			'analytics',
		],
		[
			"that package's own page",
			'jetpack-videopress/build/routes/dashboard/content.min.js',
			'videopress',
		],
		[ 'a widget no page hosts', 'jetpack-ads/build/widgets/earnings/render.min.js', null ],
	] )( 'finds the page that runs %s', ( _, path, owner ) => {
		expect( ownerOf( `${ base }/${ path }` ) ).toBe( owner );
	} );
} );

describe( 'ownerOnStack', () => {
	const ownerOf = url => ( url.includes( '/forms/' ) ? 'forms' : null );

	it.each( [
		[
			'Chrome',
			'Error\n    at captureStack (https://example.org/shell.js:1:2)\n    at onSave (https://example.org/forms/content.js?ver=1:10:20)',
		],
		[
			'Firefox',
			'captureStack@https://example.org/shell.js:1:2\nonSave@https://example.org/forms/content.js?ver=1:10:20\n',
		],
		[
			'Safari',
			'captureStack@https://example.org/shell.js:1:2\nonSave@https://example.org/forms/content.js:10:20\nglobal code@https://example.org/forms/content.js:1:1',
		],
	] )( 'finds the page in a %s stack', ( _, stack ) => {
		expect( ownerOnStack( stack, ownerOf ) ).toBe( 'forms' );
	} );

	it( 'finds none when two pages are on the stack', () => {
		const stack =
			'a@https://example.org/forms/content.js:1:2\nb@https://example.org/stats/content.js:3:4';
		const either = url => ( url.includes( '/forms/' ) ? 'forms' : 'stats' );

		expect( ownerOnStack( stack, either ) ).toBeNull();
	} );
} );
