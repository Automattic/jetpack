#!/usr/bin/env node

import fs from 'node:fs';
import path from 'node:path';
import loadIgnorePatterns from 'jetpack-js-tools/load-ignore-patterns.js';

const rootdir = path.join( import.meta.dirname, '../..' );

const lines = [
	'# Stylelint seems to have no better way to handle gitignore, sigh.',
	'# First, only process css and scss files by ignoring everything then unignoring directories and files with those extensions.',
	'**/*',
	'!**/*/',
	'!**/*.css',
	'!**/*.scss',
	'',
	'# Then apply the stuff from ignorefiles on top of that.',
	...loadIgnorePatterns( rootdir, [ '.gitignore', '.stylelintignore' ] ),
	'',
	'# Then some non-css stuff that gets unignored by gitignore files.',
	'tools/docker/mu-plugins/*.php',
	'',
];

fs.writeFileSync( path.join( rootdir, '.stylelintignore.built' ), lines.join( '\n' ), 'utf-8' );
