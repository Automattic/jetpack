import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import plugin from '../src/index.js';

describe( 'Plugin', () => {
	it( 'is shaped like a valid plugin', () => {
		assert.strictEqual( typeof plugin, 'object', 'Plugin is an object' );
		for ( const config of Object.keys( plugin.configs ) ) {
			assert.strictEqual(
				plugin.configs[ config ].plugins[ 'composer-json' ],
				plugin,
				`Config '${ config }' loads the plugin`
			);
		}
	} );
} );
