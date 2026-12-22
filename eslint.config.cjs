/**
 * ESLint config: the wp-scripts default for the plain scripts in assets/js/.
 *
 * The scripts have no build step: they use the WordPress globals (wp.element,
 * wp.data …) instead of @wordpress/* imports.
 */
const defaultConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...defaultConfig,
	{
		files: [ 'assets/js/**/*.js' ],
		languageOptions: {
			sourceType: 'script',
			globals: {
				wp: 'readonly',
				window: 'readonly',
				document: 'readonly',
				navigator: 'readonly',
				Element: 'readonly',
			},
		},
	},
];
