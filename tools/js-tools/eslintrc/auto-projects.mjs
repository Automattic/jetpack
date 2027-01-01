// Auto-detection for projects from the monorepo root. Do not use elsewhere.

import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import util from 'node:util';
import makeDebug from 'debug';
import { defineConfig, javascriptFiles } from './base.mjs';
import makeReactConfig from './react.mjs';

const cwd = fileURLToPath( new URL( '../../..', import.meta.url ) );
const debug = makeDebug( 'eslintrc/auto-projects' );

const autoProjects = [];
const reactProjects = [];

/**
 * Test if a file exists.
 *
 * @param {string} file - File to test.
 * @return {boolean} Whether the file exists.
 */
async function fileExists( file ) {
	return await fs.access( file ).then(
		() => true,
		() => false
	);
}

for ( const dir of ( await Array.fromAsync( fs.glob( 'projects/*/*/composer.json', { cwd } ) ) )
	.map( path.dirname )
	.sort() ) {
	const eslintconfigs = await Array.fromAsync(
		fs.glob( 'eslint.config.?([cm])[jt]s', { cwd: path.join( cwd, dir ) } )
	);
	if ( eslintconfigs.length > 0 ) {
		debug( `Skipping ${ dir }, has ${ eslintconfigs[ 0 ] }` );
		continue;
	}

	let any = false;
	const cfg = {
		rules: {},
	};
	const composerJson = JSON.parse( await fs.readFile( path.join( cwd, dir, 'composer.json' ) ) );

	// Set `@wordpress/i18n-text-domain` option `allowedTextDomain`
	let textdomain;
	if ( dir.startsWith( 'projects/plugins/' ) ) {
		textdomain =
			composerJson.extra?.[ 'wp-plugin-slug' ] ?? composerJson.extra?.[ 'beta-plugin-slug' ];
	} else {
		textdomain = composerJson.extra?.textdomain;
	}
	if ( textdomain != null ) {
		any = true;
		cfg.rules[ '@wordpress/i18n-text-domain' ] = [
			'error',
			{
				allowedTextDomain: textdomain,
			},
		];
	}

	// Set `import/no-extraneous-dependencies` option `packageDir` for wp-build dirs with package.json files
	for ( const subdir of (
		await Array.fromAsync(
			fs.glob( '{packages,routes,widgets}/*/package.json', {
				cwd: path.join( cwd, dir ),
			} )
		)
	)
		.map( f => path.join( dir, path.dirname( f ) ) )
		.sort() ) {
		const scfg = {
			rules: {
				'import/no-extraneous-dependencies': [
					'error',
					{ packageDir: path.join( cwd, dir ), peerDependencies: true },
				],
			},
		};
		debug( `Config for ${ subdir }: ${ util.inspect( scfg, { depth: Infinity } ) }` );
		scfg.files = javascriptFiles.map( v => [ subdir + '/**', v ] );
		autoProjects.push( scfg );
	}

	// Set `import/resolver` setting `typescript.project`
	if ( await fileExists( path.join( cwd, dir, 'tsconfig.json' ) ) ) {
		any = true;
		cfg.settings = {
			'import/resolver': {
				typescript: {
					project: path.join( dir, 'tsconfig.json' ),
				},
			},
		};
	} else if ( await fileExists( path.join( cwd, dir, 'jsconfig.json' ) ) ) {
		any = true;
		cfg.settings = {
			'import/resolver': {
				typescript: {
					project: path.join( dir, 'jsconfig.json' ),
				},
			},
		};
	}

	// Detect React-using projects (combined rule later).
	if ( await fileExists( path.join( cwd, dir, 'package.json' ) ) ) {
		const packageJson = JSON.parse( await fs.readFile( path.join( cwd, dir, 'package.json' ) ) );
		if (
			packageJson.dependencies?.react ??
			packageJson.devDependencies?.react ??
			packageJson.optionalDependencies?.react ??
			packageJson.peerDependencies?.react
		) {
			reactProjects.push( ...javascriptFiles.map( v => [ dir + '/**', v ] ) );
		}
	}

	if ( any ) {
		debug( `Config for ${ dir }: ${ util.inspect( cfg, { depth: Infinity } ) }` );
		cfg.files = javascriptFiles.map( v => [ dir + '/**', v ] );
		autoProjects.push( cfg );
	} else {
		debug( `No special config for ${ dir }` );
	}
}

if ( reactProjects.length ) {
	debug(
		`React projects: ${ reactProjects
			.map( v => v[ 0 ].substring( 9, v[ 0 ].length - 3 ) )
			.join( ' ' ) }`
	);
	autoProjects.push( {
		files: reactProjects,
		extends: [ makeReactConfig( new URL( '../../../eslint.config.mjs', import.meta.url ) ) ],
	} );
}

export default defineConfig( autoProjects );
