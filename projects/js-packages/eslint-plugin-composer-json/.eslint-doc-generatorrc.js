import path from 'node:path';

const config = {
	postprocess: async ( content, filename ) => {
		// eslint-doc-generator doesn't do well with the `patternProperties`. For relevant rules, we export a `defaultOptions` name that should be interpolated into the doc instead.
		try {
			const { defaultOptions = undefined } = await import(
				`./src/rules/${ path.basename( filename, '.md' ) }.js`
			);
			if ( defaultOptions !== undefined ) {
				let defaultOptionsJson = JSON.stringify( defaultOptions, undefined, '\t' );

				// Special comment for this doc.
				if ( filename.endsWith( '/docs/rules/no-empty-collections.md' ) ) {
					defaultOptionsJson = defaultOptionsJson.replace(
						/: false,$/gm,
						': false,  // Not checked by default to avoid conflict with the `require-properties` defaults.'
					);
				}

				content = content.replace(
					/<!-- begin extracted defaults -->.*<!-- end extracted defaults -->/s,
					// prettier-ignore
					`<!-- begin extracted defaults -->\n\`\`\`js\n${ defaultOptionsJson }\n\`\`\`\n<!-- end extracted defaults -->`
				);
			}
		} catch {
			// Never mind.
		}

		return content;
	},
};

export default config;
