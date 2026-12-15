#!/usr/bin/env node
/* eslint-disable no-console */
const svgDir = 'build/svg-clean';
const srcExampleHTML = 'src/svg-sprite/example.html';
const destSpriteDir = 'build/svg-sprite';
const destSpriteFilename = `${ destSpriteDir }/social-logos.svg`;

const fs = require( 'fs' );
const path = require( 'path' );
const process = require( 'process' );

// Start in the right folder.
const rootDir = __dirname + '/..';
process.chdir( rootDir );

// Make destination dir as needed.
fs.mkdirSync( destSpriteDir, { recursive: true } );

// Generate SVG.
const sprites = [];
const files = fs.globSync( svgDir + '/*.svg' ).sort();
for ( const file of files ) {
	// Convert `<svg>` with a `viewBox` to a `<symbol>`.
	const id = path.basename( file, '.svg' );
	const svg = fs.readFileSync( file, 'utf8' ).trim();
	const symbolText = svg.replace(
		/^<svg\s(?:[^>]*\s)?(viewBox="[^">]*")(?:\s[^>]*)?>(.*)<\/svg>$/s,
		( _, viewBox, content ) => `<symbol id="${ id }" ${ viewBox }>${ content }</symbol>`
	);
	if ( symbolText === svg ) {
		throw Error( `Failed to convert ${ file }` );
	}
	sprites.push( symbolText );
}

const svgText = `<svg xmlns="http://www.w3.org/2000/svg">${ sprites.join( '' ) }</svg>`;

fs.writeFileSync( destSpriteFilename, svgText, 'utf8' );

// Copy example file.
fs.cpSync( srcExampleHTML, `${ destSpriteDir }/example.html` );

// Inject SVG into example file.
fs.writeFileSync(
	`${ destSpriteDir }/example.html`,
	fs.readFileSync( `${ destSpriteDir }/example.html`, 'utf8' ).replace( '{{SVG_HERE}}', svgText ),
	'utf8'
);

console.log( `Created SVG sprite file in '${ destSpriteDir }'` );
