#!/usr/bin/env node

import fs from 'node:fs';
import path from 'node:path';
import loadIgnorePatterns from 'jetpack-js-tools/load-ignore-patterns.js';

const rootdir = path.join( import.meta.dirname, '../..' );

const lines = [
	'# Stylelint seems to have no better way to handle gitignore, sigh.',
	...loadIgnorePatterns( rootdir, [ '.gitignore', '.stylelintignore' ] ),
	'',
];

fs.writeFileSync( path.join( rootdir, '.stylelintignore.built' ), lines.join( '\n' ), 'utf-8' );
