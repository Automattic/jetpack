import type { ReactNode } from 'react';

/** Gives the card a soft, one-sided glow that circles it while the AI works. */
export function Glow( {
	active,
	selected,
	className,
	children,
}: {
	active?: boolean;
	/** Whether the chat is about this card. */
	selected?: boolean;
	className?: string;
	children: ReactNode;
} ) {
	return (
		<div
			className={ `jetpack-flow-glow${ active ? ' is-active' : '' }${
				selected ? ' is-selected' : ''
			} ${ className ?? '' }` }
		>
			{ children }
		</div>
	);
}
