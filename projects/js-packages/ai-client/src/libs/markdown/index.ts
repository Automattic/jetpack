/**
 * Internal dependencies
 */
import HTMLToMarkdown from './html-to-markdown.ts';
import MarkdownToHTML, { fixes } from './markdown-to-html.ts';
/**
 * Types
 */
import type { Fix as HTMLFix } from './markdown-to-html.ts';

// Created on first use, so that bundles which use only one of them can leave the other out.
let defaultMarkdownConverter: MarkdownToHTML | undefined;
let defaultHTMLConverter: HTMLToMarkdown | undefined;

export type RenderHTMLRules = Array< HTMLFix >;

const renderHTMLFromMarkdown = ( {
	content,
	rules,
	extension,
}: {
	content: string;
	rules?: RenderHTMLRules;
	extension?: boolean;
} ) => {
	defaultMarkdownConverter ??= new MarkdownToHTML();
	return defaultMarkdownConverter.render( { content, rules, extension } );
};

const renderMarkdownFromHTML = ( { content }: { content: string } ) => {
	defaultHTMLConverter ??= new HTMLToMarkdown();
	return defaultHTMLConverter.render( { content } );
};

export { MarkdownToHTML, HTMLToMarkdown, renderHTMLFromMarkdown, renderMarkdownFromHTML, fixes };
