<?php
/**
 * Inline polyfills for built-ins the block editor calls without polyfilling.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Print Array.prototype.toSorted() and Intl.Segmenter polyfills ahead of every other admin script.
 *
 * Gutenberg 24.3 calls toSorted() unpolyfilled, which crashes the editor on Chrome < 110, Safari < 16 and Firefox < 115.
 * Remove that one once core's wp-polyfill includes it (https://github.com/WordPress/gutenberg/pull/86159): the plugin uses core's copy.
 */
function jetpack_mu_wpcom_print_editor_polyfills() {
	wp_print_inline_script_tag(
		'if(!Array.prototype.toSorted){Object.defineProperty(Array.prototype,"toSorted",{value:function(c){if(c!==void 0&&typeof c!=="function"){throw new TypeError("The comparison function must be either a function or undefined");}return Array.prototype.slice.call(this).sort(c);},writable:true,configurable:true});}'
	);

	// Approximate: a grapheme is a character plus its combining marks, and scripts written without spaces split per character.
	// Gutenberg 24.6 uses it for author initials and matching paragraphs in revisions. Remove once Firefox < 125 is unsupported.
	wp_print_inline_script_tag(
		<<<'JS'
if ( ! Intl.Segmenter ) {
	Intl.Segmenter = function ( locale, options ) {
		var isWord = options && options.granularity === "word";
		var pattern = isWord
			? /[\p{Ideographic}\p{sc=Hira}\p{sc=Kana}\p{sc=Thai}\p{sc=Lao}\p{sc=Khmr}\p{sc=Mymr}]\p{M}*|(?:(?![\p{Ideographic}\p{sc=Hira}\p{sc=Kana}\p{sc=Thai}\p{sc=Lao}\p{sc=Khmr}\p{sc=Mymr}])[\p{L}\p{M}\p{N}_])+|[^\p{L}\p{M}\p{N}_]/gu
			: /\P{M}\p{M}*|\p{M}+/gu;
		this.segment = function ( input ) {
			var index = 0;
			var segments = ( String( input ).match( pattern ) || [] ).map( function ( segment ) {
				var data = { segment: segment, index: index, input: input };
				if ( isWord ) {
					data.isWordLike = /[\p{L}\p{N}]/u.test( segment );
				}
				index += segment.length;
				return data;
			} );
			segments.containing = function ( position ) {
				position = position || 0;
				return segments.find( function ( data ) {
					return position >= data.index && position < data.index + data.segment.length;
				} );
			};
			return segments;
		};
	};
}
JS
	);
}
add_action( 'admin_print_scripts', 'jetpack_mu_wpcom_print_editor_polyfills', 0 );
// The Customizer's block-based widget editor prints its scripts on its own hook.
add_action( 'customize_controls_print_scripts', 'jetpack_mu_wpcom_print_editor_polyfills', 0 );
