import { FRAME_LINE } from './dashboard-frame';

// Safari reports an extension's script as `webkit-masked-url://hidden/`.
const EXTENSION_URL =
	/\b(?:chrome|moz|safari-web|safari|ms-browser)-extension:\/\/|\bwebkit-masked-url:\/\//;

/**
 * The lines of a stack that are frames, without the message line some browsers put first.
 *
 * @param stack - The error stack, if any.
 * @return The frame lines, innermost first.
 */
function frameLines( stack: string | undefined ): string[] {
	return typeof stack === 'string'
		? stack.split( '\n' ).filter( line => FRAME_LINE.test( line ) )
		: [];
}

/**
 * Whether any frame of a stack is a browser extension's script.
 *
 * @param stack - The error stack, if any.
 * @return Whether an extension took part in the call.
 */
export function hasExtensionFrame( stack: string | undefined ): boolean {
	return frameLines( stack ).some( line => EXTENSION_URL.test( line ) );
}

/**
 * Whether the innermost frame of a stack is a browser extension's script.
 *
 * @param stack - The error stack, if any.
 * @return Whether an extension raised the error.
 */
export function isRaisedInExtension( stack: string | undefined ): boolean {
	const [ innermost ] = frameLines( stack );
	return innermost !== undefined && EXTENSION_URL.test( innermost );
}
