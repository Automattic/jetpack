import { execFileSync } from 'child_process';
import fs from 'fs/promises';
import os from 'os';
import path from 'path';
import { computeMirrorKeys, createMirrorCache } from '../../../helpers/mirror-cache.js';

describe( 'mirrorCache', () => {
	const cwd = process.cwd();
	const deps = new Map( [
		[ 'packages/a', new Set() ],
		[ 'packages/b', new Set( [ 'packages/a' ] ) ],
	] );
	let dir;

	const git = ( ...args ) => execFileSync( 'git', args, { cwd: dir, stdio: 'pipe' } );
	const write = async ( file, content ) => {
		await fs.mkdir( path.dirname( path.join( dir, file ) ), { recursive: true } );
		await fs.writeFile( path.join( dir, file ), content );
	};
	const keys = async () => {
		git( 'add', '-A' );
		return computeMirrorKeys( deps, '/tmp/out' );
	};

	beforeEach( async () => {
		dir = await fs.mkdtemp( path.join( os.tmpdir(), 'mirror-cache-' ) );
		process.chdir( dir );
		git( 'init', '-q' );
		await write( '.gitignore', 'build/\nvendor/\n/cache/\n' );
		for ( const p of [ 'a', 'b' ] ) {
			await write( `projects/packages/${ p }/composer.json`, '{}' );
			await write( `projects/packages/${ p }/src/class.php`, '<?php' );
			await write( `projects/packages/${ p }/src/index.js`, '1' );
		}
	} );

	afterEach( async () => {
		process.chdir( cwd );
		await fs.rm( dir, { recursive: true } );
	} );

	test( 'a PHP change rebuilds the project and its dependents but keeps their bundles', async () => {
		const before = await keys();
		await write( 'projects/packages/a/src/class.php', '<?php // Changed.' );
		const after = await keys();
		for ( const slug of deps.keys() ) {
			expect( after.full.get( slug ) ).not.toBe( before.full.get( slug ) );
			expect( after.bundle.get( slug ) ).toBe( before.bundle.get( slug ) );
		}
	} );

	test( 'a PHP change invalidates the bundle when the build reads PHP', async () => {
		await write( 'projects/packages/a/webpack.config.js', "readFileSync( 'src/class.php' )" );
		const before = await keys();
		await write( 'projects/packages/a/src/class.php', '<?php // Changed.' );
		const after = await keys();
		expect( after.bundle.get( 'packages/a' ) ).not.toBe( before.bundle.get( 'packages/a' ) );
		expect( after.bundle.get( 'packages/b' ) ).toBe( before.bundle.get( 'packages/b' ) );
	} );

	test( 'a JS change invalidates the bundles of dependents', async () => {
		const before = await keys();
		await write( 'projects/packages/a/src/index.js', '2' );
		const after = await keys();
		expect( after.bundle.get( 'packages/b' ) ).not.toBe( before.bundle.get( 'packages/b' ) );
	} );

	test( 'a restored bundle includes nested vendor files but not Composer packages', async () => {
		const cache = createMirrorCache( path.join( dir, 'cache' ), await keys() );
		await write( 'projects/packages/a/build/vendor/lib.js', 'lib' );
		await write( 'projects/packages/a/vendor/autoload.php', '<?php' );
		await cache.saveBundle( 'packages/a' );
		git( 'clean', '-qfdX', 'projects' );

		await expect( cache.restoreBundle( 'packages/a' ) ).resolves.toBe( true );
		await expect( fs.readFile( 'projects/packages/a/build/vendor/lib.js', 'utf8' ) ).resolves.toBe(
			'lib'
		);
		await expect( fs.access( 'projects/packages/a/vendor' ) ).rejects.toThrow( 'ENOENT' );
	} );
} );
