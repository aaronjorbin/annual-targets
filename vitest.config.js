import { defineConfig } from 'vitest/config';

export default defineConfig( {
	test: {
		environment: 'happy-dom',
		include: [ 'tests/js/**/*.test.js' ],
		coverage: {
			include: [ 'assets/**/*.js', 'blocks/**/*.js' ],
			reportsDirectory: 'coverage/js',
			thresholds: { 100: true },
		},
	},
} );
