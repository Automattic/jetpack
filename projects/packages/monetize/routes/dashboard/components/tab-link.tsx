import { Link } from '@wordpress/ui';
import { useCallback } from 'react';
import { getTabHref, isPlainClick } from '../data/tabs';
import type { TabValue } from '../data/tabs';
import type { MouseEvent, ReactNode } from 'react';

/**
 * A link to another of the page's tabs, opened in place on a plain click.
 *
 * @param props          - Component props.
 * @param props.tab      - The tab.
 * @param props.openTab  - Opens another of the page's tabs.
 * @param props.onClick  - Called on any click, e.g. for Tracks.
 * @param props.children - The link's text.
 * @return The link.
 */
export default function TabLink( {
	tab,
	openTab,
	onClick,
	children,
}: {
	tab: TabValue;
	openTab: ( next: TabValue ) => void;
	onClick?: () => void;
	children: ReactNode;
} ) {
	const open = useCallback(
		( event: MouseEvent ) => {
			onClick?.();
			if ( isPlainClick( event ) ) {
				event.preventDefault();
				openTab( tab );
			}
		},
		[ tab, openTab, onClick ]
	);

	return (
		<Link href={ getTabHref( tab ) } onClick={ open }>
			{ children }
		</Link>
	);
}
