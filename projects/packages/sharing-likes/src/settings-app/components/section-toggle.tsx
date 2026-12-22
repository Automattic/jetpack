import { createContext, useContext } from '@wordpress/element';
import { SwitchControl } from '@wordpress/ui';
import { HeadedWithIllustration } from './with-illustration';
import type { JSX, ReactNode } from 'react';

export interface SectionToggle {
	checked: boolean;
	disabled?: boolean;
	onCheckedChange: ( on: boolean ) => void;
}

/**
 * On/off switches a host screen gives the Sharing and Likes sections; without one, a section keeps its own "Turn on" button.
 */
export const SectionToggleContext = createContext<
	Partial< Record< 'sharing' | 'likes', SectionToggle > >
>( {} );

/**
 * The switch the host gave a section, if any.
 *
 * @param feature - Section.
 * @return Switch, or undefined.
 */
export function useSectionToggle( feature: 'sharing' | 'likes' ): SectionToggle | undefined {
	return useContext( SectionToggleContext )[ feature ];
}

/**
 * A section's on/off switch, saying what it does, with a picture of the feature beside it.
 *
 * @param props              - Props.
 * @param props.title        - Card heading.
 * @param props.label        - What the switch does.
 * @param props.description  - Help text: what readers get.
 * @param props.toggle       - Switch state.
 * @param props.illustration - Picture.
 * @return Header.
 */
export function ToggleHeader( {
	title,
	label,
	description,
	toggle,
	illustration,
}: {
	title: string;
	label: string;
	description: string;
	toggle: SectionToggle;
	illustration: ReactNode;
} ): JSX.Element {
	return (
		<HeadedWithIllustration title={ title } illustration={ illustration }>
			<SwitchControl
				label={ label }
				description={ description }
				checked={ toggle.checked }
				disabled={ toggle.disabled }
				onCheckedChange={ toggle.onCheckedChange }
			/>
		</HeadedWithIllustration>
	);
}
