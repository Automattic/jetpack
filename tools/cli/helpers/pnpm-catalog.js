import fs from 'fs/promises';
import { load as loadYaml } from 'js-yaml';

const depTypes = [ 'dependencies', 'devDependencies', 'peerDependencies', 'optionalDependencies' ];

/**
 * Load the default catalog from pnpm-workspace.yaml.
 *
 * @param {string} file - Path to pnpm-workspace.yaml.
 * @return {Promise<object>} Map of package name to version specifier.
 */
export async function loadCatalog( file ) {
	return loadYaml( await fs.readFile( file, 'utf8' ) ).catalog ?? {};
}

/**
 * Replace `catalog:` specifiers with the versions they stand for.
 *
 * Mirror repos and npm consumers don't have the monorepo's pnpm-workspace.yaml.
 *
 * @param {object} packageJson - Parsed package.json. Modified in place.
 * @param {object} catalog     - Map of package name to version specifier.
 * @return {object} packageJson.
 */
export function expandCatalog( packageJson, catalog ) {
	for ( const key of depTypes ) {
		for ( const [ pkg, ver ] of Object.entries( packageJson[ key ] ?? {} ) ) {
			if ( ver !== 'catalog:' ) {
				continue;
			}
			if ( ! Object.hasOwn( catalog, pkg ) ) {
				throw new Error( `${ key }.${ pkg } is "catalog:", but the catalog has no such package` );
			}
			packageJson[ key ][ pkg ] = String( catalog[ pkg ] );
		}
	}
	return packageJson;
}
