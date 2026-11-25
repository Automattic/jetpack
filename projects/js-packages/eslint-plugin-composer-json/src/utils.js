/**
 * Construct a URL for a rule name.
 *
 * @param {string} name - Rule name.
 * @return {string} URL.
 */
export function docUrl( name ) {
	// prettier-ignore
	return `https://github.com/Automattic/eslint-plugin-composer-json/blob/trunk/docs/rules/${ encodeURIComponent( name ) }.md`;
}

/**
 * Gets the key for a `MemberNode`.
 *
 * Currently this only supports `StringNode` keys.
 * If `composer.json5` ever becomes a thing, we'll need to handle `IdentifierNode` too.
 *
 * @param {import('@eslint/json').MemberNode} node - The node to get the key from.
 * @return {string} The key value.
 */
export function getKey( node ) {
	return node.name.value;
}

/**
 * Gets the key for a `MemberNode` from the source code.
 *
 * Currently this only supports `StringNode` keys, stripping quotes.
 * If `composer.json5` ever becomes a thing, we'll need to handle `IdentifierNode` too.
 *
 * @param {import('@eslint/json').MemberNode} node       - The node to get the key from.
 * @param {import('@eslint/json').SourceCode} sourceCode - The source code to get the key from.
 * @return {string} The key value.
 */
export function getSourceKey( node, sourceCode ) {
	return sourceCode.getText( node.name, -1, -1 );
}
