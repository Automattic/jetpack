import { moduleOwners } from '../../../src/admin-shell/notices';

const members = {
	forms: {
		routes: [ { path: '/', route_module: 'forms/route', content_module: 'shared/content' } ],
	},
	newsletter: { routes: [ { path: '/', content_module: 'shared/content' } ] },
	stats: { routes: [ { path: '/', content_module: 'stats/content' }, { path: '/x' } ] },
};
const urlOf = id =>
	id === 'stats/content' ? undefined : `https://example.org/modules/${ id }.js?ver=2`;

describe( 'moduleOwners', () => {
	it( 'maps each module URL, without its query, to the one page that runs it', () => {
		expect( Object.fromEntries( moduleOwners( members, urlOf ) ) ).toEqual( {
			'https://example.org/modules/forms/route.js': 'forms',
		} );
	} );
} );
