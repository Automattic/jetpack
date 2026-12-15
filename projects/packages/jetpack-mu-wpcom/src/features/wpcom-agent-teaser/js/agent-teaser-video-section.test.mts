import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = ( path: string ) => readFileSync( new URL( path, import.meta.url ), 'utf8' );

test( 'every host names the container the section queries', () => {
	const [ , name ] =
		read( './agent-teaser-video-section.scss' ).match( /@container ([\w-]+) / ) ?? [];
	for ( const host of [
		'../../ai-launchpad/js/agent-teaser/style.scss',
		'../../../../routes/wpcom-agent-teaser-ai-editor/style.scss',
	] ) {
		assert.ok( read( host ).includes( `container: ${ name } / inline-size;` ), host );
	}
} );
