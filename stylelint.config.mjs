/**
 * @type {import('stylelint').Config}
 */
const config = {
	extends: 'jetpack-js-tools/stylelint.config.base.mjs',
	overrides: [
		{
			// Physical directions break RTL. Add a project here once it is clean.
			files: [ 'projects/packages/premium-analytics/**' ],
			rules: {
				'property-disallowed-list': [
					[
						/^(scroll-)?(margin|padding|border)-(left|right)/,
						/^border-(top|bottom)-(left|right)-radius$/,
						'left',
						'right',
					],
					{
						message: property =>
							`Use the logical equivalent of "${ property }" so the layout mirrors in RTL.`,
					},
				],
				'declaration-property-value-disallowed-list': [
					{
						'text-align': [ 'left', 'right' ],
						float: [ 'left', 'right' ],
						clear: [ 'left', 'right' ],
					},
					{
						message: ( property, value ) =>
							`Use the logical value instead of "${ property }: ${ value }" so the layout mirrors in RTL.`,
					},
				],
			},
		},
	],
};

export default config;
