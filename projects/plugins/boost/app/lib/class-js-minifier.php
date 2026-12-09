<?php
/**
 * JS minifier used by Concatenate JS.
 *
 * @package automattic/jetpack-boost
 */

namespace Automattic\Jetpack_Boost\Lib;

use MatthiasMullie\Minify\JS;

/**
 * The bundled JS minifier, keeping `else;` where `else` is a name.
 *
 * The parent deletes every `else;`, turning `let t=this.else;if(t){` into invalid JS.
 *
 * @since $$next-version$$
 */
class Js_Minifier extends JS {

	/**
	 * Stands in for a kept `else` while the parent strips whitespace.
	 */
	private const KEPT_ELSE = 'jetpack_boost_kept_word';

	/**
	 * Hide `else;` from the parent when it is a property name, a private name or the end of a longer name.
	 *
	 * @param string $content JS with its strings, comments and regular expressions taken out.
	 *
	 * @return string
	 *
	 * @throws \RuntimeException When the JS cannot be protected, so Minify::js() serves it unminified.
	 */
	protected function stripWhitespace( $content ) {
		if ( false !== strpos( $content, self::KEPT_ELSE ) ) {
			throw new \RuntimeException( 'The JS already contains the placeholder for a kept else.' );
		}

		// A real empty else follows `)`, `}`, `;` or a line break, never a dot, `#` or a name character.
		$protected_content = preg_replace( '/(\.\s*|(?<=[\w$#])|(?<=[\p{L}\p{Nl}\p{Mn}\p{Mc}\p{Nd}\p{Pc}$_]))else(?=\s*;)/u', '$1' . self::KEPT_ELSE, $content );
		if ( null === $protected_content && PREG_BAD_UTF8_ERROR === preg_last_error() ) {
			$protected_content = preg_replace( '/(\.\s*|(?<=[\w$#]))else(?=\s*;)/', '$1' . self::KEPT_ELSE, $content );
		}
		$content = $protected_content;
		if ( null === $content ) {
			throw new \RuntimeException( 'Could not protect else in the JS.' );
		}

		return str_replace( self::KEPT_ELSE, 'else', parent::stripWhitespace( $content ) );
	}
}
