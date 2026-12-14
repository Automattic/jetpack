<?php
/**
 * Code Block highlighter interface.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack;

/**
 * A syntax highlighting engine that renders Code block content on the server.
 *
 * Implementations translate their engine's token types into the block's `tok-*` classes,
 * so styles and color attributes work the same whichever engine is used.
 */
interface Code_Block_Highlighter {
	/**
	 * Highlight code.
	 *
	 * @param string $code     The code, with "\n" line endings.
	 * @param string $language The language name stored in the block's `language` attribute, e.g. "TypeScript".
	 * @return array<int, array<int, array{0: string, 1?: string}>>|null Lines of `[ text ]` or `[ text, tok-class ]`
	 *                                                                    segments, or null if the language is not supported.
	 */
	public function highlight( string $code, string $language ): ?array;

	/**
	 * Get an identifier for the engine and its mapping, used to key cached output.
	 *
	 * @return string
	 */
	public function get_id(): string;
}
