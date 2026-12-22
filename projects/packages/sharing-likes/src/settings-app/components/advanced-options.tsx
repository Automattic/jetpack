import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { chevronDown, chevronUp } from '@wordpress/icons';
import { Button, Collapsible, Stack } from '@wordpress/ui';
import { SECTION_GAP } from './section-card';
import type { JSX, ReactNode } from 'react';

/**
 * Settings few people need, closed until asked for.
 *
 * @param props          - Component props.
 * @param props.children - The settings.
 * @return Disclosure.
 */
export function AdvancedOptions( { children }: { children: ReactNode } ): JSX.Element {
	const [ open, setOpen ] = useState( false );

	return (
		<Collapsible.Root open={ open } onOpenChange={ setOpen }>
			<Stack direction="column" gap={ SECTION_GAP }>
				<div>
					<Collapsible.Trigger render={ <Button variant="minimal" size="compact" /> }>
						{ __( 'Advanced', 'jetpack-sharing-likes' ) }
						<Button.Icon icon={ open ? chevronUp : chevronDown } />
					</Collapsible.Trigger>
				</div>
				<Collapsible.Panel>{ children }</Collapsible.Panel>
			</Stack>
		</Collapsible.Root>
	);
}
