/**
 * External dependencies
 */
import { getApiErrorCode, turnOffAiTab } from '@jetpack-premium-analytics/data';
import { Button, Dialog, Notice, Stack } from '@jetpack-premium-analytics/externals';
import { speak } from '@wordpress/a11y';
import { __ } from '@wordpress/i18n';
import { useCallback, useRef, useState } from 'react';
/**
 * Internal dependencies
 */
import { useTrackEvent } from '../../hooks/use-track-event';
import { reloadPage } from './reload-page';

type TurnOffAiTabDialogProps = {
	onClose: () => void;
};

// A notice outside a `Notice.List` isn't announced, so the failure is spoken too.
const failureMessage = () =>
	__( "We couldn't turn it off. Please try again.", 'jetpack-premium-analytics-pkg' );

/**
 * Confirms turning the site's AI tab off, then writes the setting and reloads the page without the tab.
 *
 * @param {TurnOffAiTabDialogProps} props         - Component props.
 * @param {Function}                props.onClose - Called once the reader dismisses the dialog.
 * @return The dialog.
 */
export function TurnOffAiTabDialog( { onClose }: TurnOffAiTabDialogProps ) {
	const trackEvent = useTrackEvent();
	const [ isTurningOff, setIsTurningOff ] = useState( false );
	const [ hasFailed, setHasFailed ] = useState( false );
	const cancelRef = useRef< HTMLButtonElement >( null );

	// Escape and the backdrop wait for the write, or a success would reload wherever the reader went next.
	const handleOpenChange = useCallback(
		( nextOpen: boolean ) => {
			if ( ! nextOpen && ! isTurningOff ) {
				onClose();
			}
		},
		[ isTurningOff, onClose ]
	);

	const turnOff = useCallback( async () => {
		setIsTurningOff( true );
		setHasFailed( false );

		try {
			await turnOffAiTab();
		} catch ( error ) {
			// eslint-disable-next-line no-console -- the notice names no cause, so the code goes where a report can find it
			console.error( 'Turning the AI tab off failed:', getApiErrorCode( error ) ?? error );
			setHasFailed( true );
			speak( failureMessage(), 'assertive' );
			setIsTurningOff( false );
			return;
		}

		trackEvent( 'jetpack_premium_analytics_settings_changed', {
			setting: 'ai_tab',
			enabled: false,
			source: 'menu',
		} );
		reloadPage();
	}, [ trackEvent ] );

	return (
		<Dialog.Root open onOpenChange={ handleOpenChange }>
			<Dialog.Popup size="medium" initialFocus={ cancelRef }>
				<Dialog.Content>
					<Stack direction="column" gap="md">
						<Dialog.Title>
							{ __( 'Turn off the AI tab?', 'jetpack-premium-analytics-pkg' ) }
						</Dialog.Title>
						<Dialog.Description>
							{ __(
								'The AI tab and the AI widgets on post pages will be hidden for everyone who views Stats on this site. You can turn it back on in Settings.',
								'jetpack-premium-analytics-pkg'
							) }
						</Dialog.Description>
						{ hasFailed && (
							<Notice.Root intent="error">
								<Notice.Description>{ failureMessage() }</Notice.Description>
							</Notice.Root>
						) }
					</Stack>
				</Dialog.Content>
				<Dialog.Footer>
					<Dialog.Action ref={ cancelRef } variant="minimal" disabled={ isTurningOff }>
						{ __( 'Cancel', 'jetpack-premium-analytics-pkg' ) }
					</Dialog.Action>
					<Button variant="solid" onClick={ turnOff } disabled={ isTurningOff }>
						{ isTurningOff
							? __( 'Turning it off…', 'jetpack-premium-analytics-pkg' )
							: __( 'Turn it off', 'jetpack-premium-analytics-pkg' ) }
					</Button>
				</Dialog.Footer>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
