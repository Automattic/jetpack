#!/usr/bin/env node
/**
 * Copies WebP/PNG into `build/images/`, preserving paths relative to `_inc/`.
 *
 * wp-build inlines SVG imports but has no raster loader; webpack emits hashed
 * names that `assetUrl()` cannot predict.
 */
import { cp, glob, mkdir } from 'node:fs/promises';
import path from 'node:path';

const ROOT = path.join( import.meta.dirname, '..' );
const SOURCE = path.join( ROOT, '_inc' );
const DEST = path.join( ROOT, 'build/images' );

for await ( const file of glob( '**/*.{webp,png}', { cwd: SOURCE } ) ) {
	// Storybook fixtures are reachable from `_inc/` but never from the app.
	if ( file.split( path.sep ).includes( 'stories' ) ) {
		continue;
	}

	const target = path.join( DEST, file );
	await mkdir( path.dirname( target ), { recursive: true } );
	await cp( path.join( SOURCE, file ), target );
}
