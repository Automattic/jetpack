import { expandCatalog, loadCatalog } from '../../../helpers/pnpm-catalog.js';

describe( 'expandCatalog', () => {
	test( 'replaces catalog refs in every dependency type and leaves the rest alone', () => {
		const pkg = {
			dependencies: { a: 'catalog:', b: '1.0.0', c: 'workspace:*' },
			devDependencies: { a: 'catalog:' },
			peerDependencies: { d: 'catalog:' },
			optionalDependencies: { d: 'catalog:' },
		};
		expect( expandCatalog( pkg, { a: '^2.0.0', d: '3.0.0' } ) ).toEqual( {
			dependencies: { a: '^2.0.0', b: '1.0.0', c: 'workspace:*' },
			devDependencies: { a: '^2.0.0' },
			peerDependencies: { d: '3.0.0' },
			optionalDependencies: { d: '3.0.0' },
		} );
	} );

	test( 'throws rather than publish an unresolvable ref', () => {
		expect( () => expandCatalog( { dependencies: { a: 'catalog:' } }, {} ) ).toThrow(
			/no such package/
		);
	} );
} );

test( 'loadCatalog reads the real workspace file', async () => {
	const file = new URL( '../../../../../pnpm-workspace.yaml', import.meta.url ).pathname;
	expect( Object.keys( await loadCatalog( file ) ).length ).toBeGreaterThan( 0 );
} );
