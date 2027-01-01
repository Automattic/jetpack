declare global {
	interface Window {
		_tkq: unknown[][];
	}
}

/**
 * Records a teaser event through the Tracks queue.
 *
 * @param eventName - The event name.
 * @param props     - The event props.
 */
export function recordTeaserEvent( eventName: string, props: Record< string, unknown > ) {
	window._tkq = window._tkq || [];
	window._tkq.push( [ 'recordEvent', eventName, props ] );
}
