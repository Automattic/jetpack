import path from 'node:path';

const config = {
	ruleListSplit( rules ) {
		return [
			{
				rules: rules.filter( ( [ , r ] ) => r.meta.docs.group === undefined ),
			},
			{
				title: 'Prohibit properties',
				description:
					'This group of rules allows you to prohibit certain top-level properties, which are recognized by Composer but normally should not be set in `composer.json`.',
				rules: rules.filter( ( [ , r ] ) => r.meta.docs.group === 'prohibitProperties' ),
			},
		];
	},
	postprocess: async ( content, filename ) => {
		// eslint-doc-generator doesn't do well with the `patternProperties`. For relevant rules, we export a `defaultOptions` name that should be interpolated into the doc instead.
		try {
			const { defaultOptions = undefined } = await import(
				`./src/rules/${ path.basename( filename, '.md' ) }.js`
			);
			if ( defaultOptions !== undefined ) {
				content = content.replace(
					/<!-- begin extracted defaults -->.*<!-- end extracted defaults -->/s,
					// prettier-ignore
					`<!-- begin extracted defaults -->\n\`\`\`js\n${ JSON.stringify( defaultOptions, undefined, '\t' ) }\n\`\`\`\n<!-- end extracted defaults -->`
				);
			}
		} catch {
			// Never mind.
		}

		return content;
	},
};

export default config;
