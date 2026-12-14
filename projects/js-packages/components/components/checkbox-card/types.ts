import type { ReactNode } from 'react';

export type CheckboxCardProps = {
	/**
	 * Id of the checkbox; the title's id is built from it.
	 */
	id: string;
	/**
	 * Passed back to `onChange`, so one handler can serve every card.
	 */
	name: string;
	/**
	 * Caption under the card, and the checkbox's accessible name.
	 */
	title: string;
	/**
	 * Picture filling the card, drawn at a 294×192 aspect ratio.
	 */
	illustration?: ReactNode;
	/**
	 * Whether the card is checked.
	 */
	checked: boolean;
	/**
	 * Called with the card's `name` and the next checked value.
	 */
	onChange: ( name: string, next: boolean ) => void;
	/**
	 * Disables the checkbox.
	 */
	disabled?: boolean;
	/**
	 * Links shown in a row under the title, such as "Preview and edit".
	 */
	actions?: ReactNode;
};

export type CheckboxCardGridProps = {
	/**
	 * The `CheckboxCard`s to lay out.
	 */
	children: ReactNode;
	/**
	 * Extra class for the grid.
	 */
	className?: string;
};
