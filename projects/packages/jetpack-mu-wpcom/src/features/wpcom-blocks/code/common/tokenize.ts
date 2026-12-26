import { classHighlighter, highlightCode } from '@lezer/highlight';
import type { Parser } from '@lezer/common';

export type TokenizedLine = Array< [ text: string, className: string ] | [ text: string ] >;

/**
 * Split code into lines of text segments with their highlighting classes.
 *
 * The editor stores this output and the front end renders it for blocks saved without it,
 * so both must use this function to stay identical.
 *
 * @param code   - The code to tokenize.
 * @param parser - The language parser.
 * @return Lines of `[ text, className ]` or `[ text ]` segments.
 */
export const tokenize = ( code: string, parser: Parser ): TokenizedLine[] => {
	let currentLine: TokenizedLine = [];
	const lines: TokenizedLine[] = [];

	highlightCode(
		code,
		parser.parse( code ),
		classHighlighter,
		( segment, classes ) => {
			currentLine.push( classes ? [ segment, classes ] : [ segment ] );
		},
		() => {
			lines.push( currentLine );
			currentLine = [];
		}
	);
	lines.push( currentLine );

	return lines;
};
