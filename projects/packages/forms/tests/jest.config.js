import path from 'path';
import baseConfig from 'jetpack-js-tools/jest/config.base.js';

export default {
	...baseConfig,
	// Restart the worker between suites so memory growth doesn't exhaust the heap.
	workerIdleMemoryLimit: '1GB',
	rootDir: path.join( import.meta.dirname, '..' ),
	setupFilesAfterEnv: [ ...baseConfig.setupFilesAfterEnv, '<rootDir>/tests/jest.setup.js' ],
};
