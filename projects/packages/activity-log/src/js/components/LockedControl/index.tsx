import { Button } from '@wordpress/components';
import { Popover, VisuallyHidden } from '@wordpress/ui';
import type { ComponentProps } from 'react';

type LockedControlProps = ComponentProps< typeof Button > & {
	/** The control's name, e.g. "Search". */
	name: string;
	/** Why the control is locked, shown in the popover and read out on focus. */
	explanation: string;
};

/**
 * Without this, a click on a control whose popover opened on hover would hide the explanation.
 *
 * @param open    - Whether the popover is about to open.
 * @param details - What triggered the change.
 */
const keepOpenOnPress: ComponentProps< typeof Popover.Root >[ 'onOpenChange' ] = (
	open,
	details
) => {
	if ( ! open && details.reason === 'trigger-press' ) {
		details.cancel();
	}
};

/**
 * A stand-in for a control the site's plan doesn't include. It stays a working
 * button, because a disabled one can't explain itself on click or touch.
 *
 * @param props             - Component props; the rest go to the button.
 * @param props.name        - The control's name.
 * @param props.explanation - Why the control is locked.
 * @return The button and its popover.
 */
export function LockedControl( { name, explanation, ...buttonProps }: LockedControlProps ) {
	return (
		<Popover.Root onOpenChange={ keepOpenOnPress }>
			<Popover.Trigger
				openOnHover
				delay={ 200 }
				closeDelay={ 200 }
				// `aria-label`, not `label`: `label` would add the button's own tooltip.
				render={ <Button aria-label={ name } description={ explanation } { ...buttonProps } /> }
			/>
			<Popover.Popup positioner={ <Popover.Positioner align="start" /> }>
				{ /* Hidden but kept: the popup is aria-labelledby its Title. */ }
				<VisuallyHidden render={ <Popover.Title /> }>{ name }</VisuallyHidden>
				<Popover.Description>{ explanation }</Popover.Description>
			</Popover.Popup>
		</Popover.Root>
	);
}
