import { moduleOwners, ownerOnStack } from '../../../src/admin-shell/notices';

const base = 'https://example.org/wp-content/plugins/jetpack/jetpack_vendor/automattic';
const imports = {
	'forms/route': `${ base }/jetpack-forms/build/routes/responses/route.js?ver=2`,
	'shared/content': `${ base }/shared/build/routes/x/content.js?ver=2`,
	'analytics/content': `${ base }/jetpack-premium-analytics/build/routes/dashboard/content.js`,
	'ai/content': `${ base }/jetpack/_inc/build/routes/ai/content.js`,
	'settings/content': `${ base }/jetpack/_inc/build/routes/settings/content.js`,
	'broken/content': 'https://[broken',
};
const members = {
	forms: {
		routes: [ { path: '/', route_module: 'forms/route', content_module: 'shared/content' } ],
	},
	newsletter: { routes: [ { path: '/', content_module: 'shared/content' } ] },
	analytics: { routes: [ { path: '/', content_module: 'analytics/content' }, { path: '/x' } ] },
	ai: { routes: [ { path: '/', content_module: 'ai/content' } ] },
	settings: { routes: [ { path: '/', content_module: 'settings/content' } ] },
	broken: { routes: [ { path: '/', content_module: 'broken/content' } ] },
	unmapped: { routes: [ { path: '/', content_module: 'not/in/the/map' } ] },
};

describe( 'moduleOwners', () => {
	const ownerOf = moduleOwners( members, imports );

	it.each( [
		[
			'its own route module, whatever the query',
			`${ base }/jetpack-forms/build/routes/responses/route.js?ver=9`,
			'forms',
		],
		[ 'a module two pages run', `${ base }/shared/build/routes/x/content.js`, null ],
		[
			'a widget from its build directory',
			`${ base }/jetpack-premium-analytics/build/widgets/spam/render.js`,
			'analytics',
		],
		[
			'its own route module in a shared directory',
			`${ base }/jetpack/_inc/build/routes/ai/content.js`,
			'ai',
		],
		[
			'anything else in a directory two pages share',
			`${ base }/jetpack/_inc/build/widgets/x.js`,
			null,
		],
		[ 'a script outside every page', 'https://example.org/wp-includes/js/dist/data.min.js', null ],
	] )( 'gives a page %s', ( _, url, owner ) => {
		expect( ownerOf( url ) ).toBe( owner );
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
} );
