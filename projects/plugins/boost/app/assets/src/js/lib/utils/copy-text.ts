/**
 * Copy text to the clipboard. Duplicates `copyText()` in
 * projects/plugins/jetpack/_inc/client/ai/mcp/connect-card.jsx, which Boost cannot import; change both together.
 *
 * @param text          - Text to copy.
 * @param ownerDocument - Document of the element that was clicked.
 * @return Whether the copy worked.
 */
export async function copyText( text: string, ownerDocument: Document ): Promise< boolean > {
	try {
		const clipboard = ownerDocument.defaultView?.navigator?.clipboard;
		if ( clipboard?.writeText ) {
			await clipboard.writeText( text );
			return true;
		}
		const field = ownerDocument.createElement( 'textarea' );
		field.value = text;
		field.setAttribute( 'readonly', '' );
		field.style.position = 'fixed';
		field.style.insetInlineStart = '-9999px';
		ownerDocument.body.appendChild( field );
		field.select();
		const copied = ownerDocument.execCommand( 'copy' );
		field.remove();
		return copied;
	} catch {
		return false;
	}
}
