import { __experimentalGetSpacingClassesAndStyles as getSpacingClassesAndStyles } from '@wordpress/block-editor'; // eslint-disable-line @wordpress/no-unsafe-wp-apis
import { RawHTML } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import MarkdownIt from 'markdown-it';
import footnote_plugin from 'markdown-it-footnote';

/**
 * Module variables
 */
const markdownConverter = new MarkdownIt( {
	typographer: true,
} ).use( footnote_plugin );

/**
 * Derive a stable id from the source so each block's footnote ids differ in the same post.
 *
 * @param {string} source - Markdown source.
 * @return {string} Short base-36 hash.
 */
export const getFootnoteDocId = source => {
	let hash = 5381;
	for ( let i = 0; i < source.length; i++ ) {
		hash = ( ( hash << 5 ) + hash + source.charCodeAt( i ) ) | 0;
	}
	return ( hash >>> 0 ).toString( 36 );
};

const handleLinkClick = event => {
	if ( event.target.nodeName === 'A' ) {
		// eslint-disable-next-line no-alert -- Needs a blocking dialog.
		const hasConfirmed = window.confirm(
			__( 'Are you sure you wish to leave this page?', 'jetpack' )
		);

		if ( ! hasConfirmed ) {
			event.preventDefault();
		}
	}
};

const getStyles = ( attributes = {} ) => {
	const spacingProps = getSpacingClassesAndStyles?.( attributes );
	return spacingProps?.style ? spacingProps.style : {};
};

// `legacyFootnoteIds` reproduces the unprefixed `fn1` ids that blocks saved before the fix use.
export default ( { className, source = '', attributes, legacyFootnoteIds = false } ) => (
	<RawHTML className={ className } onClick={ handleLinkClick } style={ getStyles( attributes ) }>
		{ source.length
			? markdownConverter.render(
					source,
					legacyFootnoteIds ? {} : { docId: getFootnoteDocId( source ) }
			  )
			: '' }
	</RawHTML>
);
