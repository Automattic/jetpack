import path from 'node:path';

const config = {
	ruleListSplit( rules ) {
		return [
			{
				rules: rules.filter( ( [ , r ] ) => r.meta.docs.group === undefined ),
			},
			{
				title: 'Require properties',
				description:
					'This group of rules allows you to require that the associated top-level property must be present in the `composer.json`.',
				rules: rules.filter( ( [ , r ] ) => r.meta.docs.group === 'requireProperties' ),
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
		if (
			filename.endsWith( '/docs/rules/sort-collections.md' ) ||
			filename.endsWith( '/docs/rules/no-empty-collections.md' )
		) {
			const { defaultCollections } = await import(
				`./src/rules/${ path.basename( filename, '.md' ) }.js`
			);
			return content.replace(
				/<!-- begin extracted defaults -->.*<!-- end extracted defaults -->/s,
				// prettier-ignore
				`<!-- begin extracted defaults -->\n\`\`\`js\n${ JSON.stringify( defaultCollections, undefined, '\t' ) }\n\`\`\`\n<!-- end extracted defaults -->`
			);
		}

		return content;
	},
};

export default config;
