<?php
/**
 * Functions for converting embed codes.
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

if ( ! function_exists( 'jetpack_replace_embed_code' ) ) {
	/**
	 * Replaces every copy of an embed code, and the whitespace around it, with text on its own line.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $content     Content with the embed code.
	 * @param string $embed_code  Embed code to replace. Can't be empty.
	 * @param string $replacement Replacement text, used as is.
	 *
	 * @return string The updated content.
	 */
	function jetpack_replace_embed_code( $content, $embed_code, $replacement ) {
		$whitespace = " \t\n\r\f\v";
		$parts      = explode( $embed_code, $content );
		$last       = count( $parts ) - 1;

		foreach ( $parts as $i => $part ) {
			if ( $i > 0 ) {
				$part = ltrim( $part, $whitespace );
			}
			if ( $i < $last ) {
				$part = rtrim( $part, $whitespace );
			}
			$parts[ $i ] = $part;
		}

		return implode( "\n\n$replacement\n\n", $parts );
	}
}
