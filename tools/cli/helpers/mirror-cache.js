import crypto from 'crypto';
import fs from 'fs/promises';
import npath from 'path';
import { execa } from 'execa';
import pLimit from 'p-limit';
import { getBuildOrder } from './dependencyAnalysis.js';
import { infrastructureFileSets } from './infrastructure-files.js';
import { projectDir } from './install.js';

/**
 * Content-addressed cache for `jetpack build --for-mirrors`.
 *
 * Each project has two keys. The full key covers every tracked file and restores the finished
 * project. The bundle key skips PHP and restores only the build script's output.
 */

// Paths outside `projects/` that end up in, or act on, a mirror build.
const SHARED_PATHS = [
	...infrastructureFileSets.build,
	'.pnpmfile.cjs',
	'.pnpm-patches',
	'.gitattributes',
	'.gitignore',
	'SECURITY.md',
	'.github/licenses',
	'.github/files/mirror-.github',
	'.github/files/gh-autorelease',
	'.github/files/gh-e2e',
	'.github/files/gh-npmjs-autopublisher',
	'.github/files/gh-wp-svn-autopublish',
	'tools/cli/helpers',
	'tools/includes',
	'tools/js-tools',
	'tools/project-version.sh',
	'tools/replace-next-version-tag.sh',
	'projects/packages/changelogger',
];

// Files that never reach a bundler.
const NOT_BUNDLE_INPUT = /\.(?:php|md|txt)$|\/(?:changelog|tests\/php)\/|\/composer\.lock$/i;

// Untracked directories that are not build output.
const NOT_OUTPUT = /(?:^|\/)(?:vendor|jetpack_vendor|node_modules|\.cache|wordpress)\//;

const sha = data => crypto.createHash( 'sha256' ).update( data ).digest( 'hex' );

/**
 * Run git and split its output into non-empty lines.
 *
 * @param {string[]} args - Arguments.
 * @param {string}   cwd  - Directory.
 * @return {Promise<string[]>} Lines.
 */
async function gitLines( args, cwd = process.cwd() ) {
	const { stdout } = await execa( 'git', [ '-c', 'core.quotepath=off', ...args ], { cwd } );
	return stdout.split( '\n' ).filter( Boolean );
}

/**
 * Compute both cache keys for every project.
 *
 * Must run before the build, which rewrites tracked files.
 *
 * @param {Map<string,Set>} dependencies - Full dependency map.
 * @param {string}          buildBase    - The `--for-mirrors` directory, which Composer writes into its output.
 * @return {Promise<{full: Map<string,string>, bundle: Map<string,string>}>} Keys by slug.
 */
export async function computeMirrorKeys( dependencies, buildBase ) {
	const [ tree, shared, versions ] = await Promise.all( [
		gitLines( [ 'ls-files', '-s', 'projects/' ] ),
		gitLines( [ 'ls-files', '-s', '--', ...new Set( SHARED_PATHS ) ] ),
		Promise.all(
			[ 'php', 'composer', 'node', 'pnpm' ].map(
				async cmd => ( await execa( cmd, [ '--version' ] ) ).stdout.split( '\n' )[ 0 ]
			)
		),
	] );
	const env = sha( JSON.stringify( [ shared, versions, npath.resolve( buildBase ) ] ) );

	const files = new Map();
	for ( const line of tree ) {
		const slug = line.match( /\tprojects\/([^/]+\/[^/]+)\// )?.[ 1 ];
		if ( slug ) {
			files.has( slug ) || files.set( slug, [] );
			files.get( slug ).push( line );
		}
	}

	// Alpha versions of packages embed the last commit's timestamp, so it is an input too.
	const limit = pLimit( 8 );
	const stamps = new Map(
		await Promise.all(
			[ ...dependencies.keys() ]
				.filter( slug => slug.startsWith( 'packages/' ) )
				.map( slug =>
					limit( async () => [
						slug,
						( await gitLines( [ 'log', '-1', '--format=%ct', '.' ], projectDir( slug ) ) )[ 0 ],
					] )
				)
		)
	);

	const clone = new Map( [ ...dependencies ].map( ( [ k, v ] ) => [ k, new Set( v ) ] ) );
	const full = new Map();
	const bundle = new Map();
	for ( const slug of getBuildOrder( clone ).flat() ) {
		const own = files.get( slug ) || [];
		const deps = [ ...dependencies.get( slug ) ].sort();
		full.set(
			slug,
			sha(
				JSON.stringify( [ env, slug, stamps.get( slug ), own, deps.map( d => full.get( d ) ) ] )
			)
		);
		bundle.set(
			slug,
			sha(
				JSON.stringify( [
					env,
					slug,
					own.filter( l => ! NOT_BUNDLE_INPUT.test( l ) ),
					deps.map( d => bundle.get( d ) ),
				] )
			)
		);
	}
	return { full, bundle };
}

/**
 * Whether a project's build script output can depend on PHP files.
 *
 * Such a project never uses the bundle key.
 *
 * @param {string} slug         - Slug.
 * @param {object} composerJson - Its composer.json.
 * @return {boolean} True if it can.
 */
function buildReadsPhp( slug, composerJson ) {
	return (
		slug.startsWith( 'plugins/' ) || /\bphp\b/.test( JSON.stringify( composerJson.scripts ?? {} ) )
	);
}

const archive = ( dir, key ) => npath.join( dir, key.slice( 0, 2 ), `${ key }.tar.zst` );

/**
 * Write an archive atomically, so an interrupted build can't leave half an entry.
 *
 * @param {string}   dir  - Cache directory.
 * @param {string}   key  - Key.
 * @param {string[]} args - Arguments for `tar` that select the content.
 * @param {string}   list - NUL-separated file list for `tar --files-from=-`.
 */
async function writeArchive( dir, key, args, list ) {
	const file = archive( dir, key );
	const tmp = `${ file }.${ process.pid }.tmp`;
	await fs.mkdir( npath.dirname( file ), { recursive: true } );
	await execa( 'tar', [ '-I', 'zstd -3', '-cf', tmp, ...args ], {
		input: list,
		stdio: [ 'pipe', 'ignore', 'inherit' ],
	} );
	await fs.rename( tmp, file );
}

/**
 * List the untracked build output of a project.
 *
 * @param {string} slug - Slug.
 * @return {Promise<string[]>} Paths relative to the project.
 */
async function buildOutputs( slug ) {
	const cwd = projectDir( slug );
	return (
		await gitLines( [ 'ls-files', '--others', '--ignored', '--exclude-standard' ], cwd )
	).filter( f => ! NOT_OUTPUT.test( f ) && f !== 'composer.lock' );
}

/**
 * List the tracked files a mirror build changed in a project, such as version numbers.
 *
 * @param {string} slug - Slug.
 * @return {Promise<string[]>} Paths relative to the project.
 */
async function changedTrackedFiles( slug ) {
	const cwd = projectDir( slug );
	const deleted = new Set( await gitLines( [ 'ls-files', '--deleted' ], cwd ) );
	return ( await gitLines( [ 'ls-files', '--modified' ], cwd ) ).filter( f => ! deleted.has( f ) );
}

/**
 * Create the cache for one build.
 *
 * @param {string} dir  - Cache directory.
 * @param {object} keys - Result of `computeMirrorKeys()`.
 * @return {object} Cache.
 */
export function createMirrorCache( dir, keys ) {
	dir = npath.resolve( dir );
	const used = new Set();
	const stats = { full: 0, bundle: 0, built: 0 };

	const extract = async key => {
		const file = archive( dir, key );
		if ( ! ( await fs.stat( file ).catch( () => null ) ) ) {
			return false;
		}
		used.add( file );
		await execa( 'tar', [ '-I', 'zstd -d', '-xPf', file, '-C', process.cwd() ] );
		return true;
	};

	return {
		stats,

		/**
		 * Restore a finished project.
		 *
		 * @param {string} slug - Slug.
		 * @return {Promise<object|null>} Its `ctx.versions` entry, or null on a miss.
		 */
		async restore( slug ) {
			const key = keys.full.get( slug );
			const meta = await fs
				.readFile( `${ archive( dir, key ) }.json`, 'utf8' )
				.then( JSON.parse, () => null );
			if ( ! meta || ! ( await extract( key ) ) ) {
				return null;
			}
			used.add( `${ archive( dir, key ) }.json` );
			stats.full++;
			return meta;
		},

		/**
		 * Restore only the output of the build script.
		 *
		 * @param {string} slug         - Slug.
		 * @param {object} composerJson - Its composer.json.
		 * @return {Promise<boolean>} Whether it was restored.
		 */
		async restoreBundle( slug, composerJson ) {
			if ( buildReadsPhp( slug, composerJson ) || ! ( await extract( keys.bundle.get( slug ) ) ) ) {
				return false;
			}
			stats.bundle++;
			return true;
		},

		/**
		 * Save the output of the build script.
		 *
		 * @param {string} slug         - Slug.
		 * @param {object} composerJson - Its composer.json.
		 */
		async saveBundle( slug, composerJson ) {
			stats.built++;
			if ( ! buildReadsPhp( slug, composerJson ) ) {
				const key = keys.bundle.get( slug );
				const list = ( await buildOutputs( slug ) ).map( f => `projects/${ slug }/${ f }` );
				await writeArchive( dir, key, [ '--null', '--files-from=-' ], list.join( '\0' ) );
				used.add( archive( dir, key ) );
			}
		},

		/**
		 * Save a finished project.
		 *
		 * @param {string} slug - Slug.
		 * @param {object} meta - Its `ctx.versions` entry.
		 */
		async save( slug, meta ) {
			const key = keys.full.get( slug );
			// Nothing reads a plugin's in-tree output, only its mirror directory.
			const list = slug.startsWith( 'plugins/' )
				? []
				: [ ...( await buildOutputs( slug ) ), ...( await changedTrackedFiles( slug ) ) ].map(
						f => `projects/${ slug }/${ f }`
					);
			if ( meta.path ) {
				list.push( meta.path );
			}
			await writeArchive( dir, key, [ '-P', '--null', '--files-from=-' ], list.join( '\0' ) );
			// Last, because `restore()` treats this file as the sign of a complete entry.
			await fs.writeFile( `${ archive( dir, key ) }.json`, JSON.stringify( meta ) );
			used.add( archive( dir, key ) );
			used.add( `${ archive( dir, key ) }.json` );
		},

		/** Delete entries this build didn't use, so the uploaded cache doesn't grow forever. */
		async prune() {
			for ( const f of await fs.readdir( dir, { recursive: true, withFileTypes: true } ) ) {
				const file = npath.join( f.parentPath, f.name );
				if ( f.isFile() && /\.tar\.zst(?:\.json)?$/.test( f.name ) && ! used.has( file ) ) {
					await fs.rm( file );
				}
			}
		},
	};
}
