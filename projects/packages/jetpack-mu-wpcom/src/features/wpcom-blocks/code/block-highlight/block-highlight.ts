import { LanguageData } from '../block-edit-function/codemirror-languages.ts';
import { tokenize } from '../common/tokenize.ts';

/**
 * Highlight a Code block that was saved without the editor's tokens.
 *
 * @param block - The block wrapper element.
 */
async function highlightBlock( block: HTMLElement ) {
	// eslint-disable-next-line dot-notation -- See block-front.ts.
	const languageName = block.dataset[ 'highlightLanguage' ];
	const code = block.querySelector( 'pre > code' );
	// Match by exact name like the editor does, so both highlight the same blocks.
	const description = LanguageData.languages.find( ( { name } ) => name === languageName );
	if ( ! code || ! description ) {
		return;
	}

	const text = Array.from( code.children, line => line.textContent ?? '' ).join( '\n' );
	// The editor applies this patch before loading any language; it must come first because languages embedding HTML read its parser when they load.
	await import( '../block-edit-function/codemirror/block-html-parser.ts' );
	const { language } = await description.load();

	const lines = tokenize( text, language.parser ).map( segments => {
		const line = document.createElement( 'div' );
		line.className = 'cm-line';
		for ( const [ segment, className ] of segments ) {
			if ( className ) {
				const span = document.createElement( 'span' );
				span.className = className;
				span.textContent = segment;
				line.append( span );
			} else {
				line.append( segment );
			}
		}
		return line;
	} );

	code.replaceChildren( ...lines );
	block.removeAttribute( 'data-highlight-language' );
}

for ( const block of document.querySelectorAll< HTMLElement >(
	'.wp-block-code[data-highlight-language]'
) ) {
	highlightBlock( block ).catch( () => {
		// The server-rendered plain code remains.
	} );
}
