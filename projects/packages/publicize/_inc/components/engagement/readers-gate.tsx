import { useRef } from '@wordpress/element';
import { useReadersReady, useSeededStore } from './use-readers-ready';
import type { ReactNode } from 'react';

/**
 * Holds the whole page back while the Readers tab opens, so the admin shell's progress bar stays until its settings can show.
 *
 * The shell takes its bar down once the page heading renders; later tab switches are never held.
 *
 * @param props          - Component props.
 * @param props.opening  - Whether the page opens on the Readers tab.
 * @param props.children - The page.
 * @return The page, or nothing yet.
 */
export default function ReadersGate( {
	opening,
	children,
}: {
	opening: boolean;
	children: ReactNode;
} ) {
	useSeededStore();
	const ready = useReadersReady( opening );
	const shown = useRef( false );
	if ( ready ) {
		shown.current = true;
	}
	return shown.current ? children : null;
}
