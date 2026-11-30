import { speak } from '@wordpress/a11y';
import { __ } from '@wordpress/i18n';
import { Button, Dialog, Notice, Stack, TextareaControl } from '@wordpress/ui';
import { useEffect, useRef, useState } from 'react';
import { recordBoostEvent } from '../../app/assets/src/js/lib/utils/analytics';
import { copyText } from '../../app/assets/src/js/lib/utils/copy-text';
import { buildAgentPrompt } from './lib/agent-prompt';
import type { SpeedScoresSet } from './lib/use-speed-scores';
import type { MouseEvent } from 'react';

const COPIED_DURATION_MS = 1600;
const SURFACE = 'speed_score_card';

type Props = {
	url: string;
	scores: SpeedScoresSet;
};

/**
 * "Ask your agent" button that previews the prompt about these scores and copies it.
 *
 * @param props        - Component props.
 * @param props.url    - Address of the measured page.
 * @param props.scores - The scores on the card.
 * @return The button and its dialog.
 */
export default function AskAgentDialog( { url, scores }: Props ) {
	// Built when the dialog opens, so a without-Boost score that finishes measuring meanwhile cannot
	// change the text shown or copied.
	const [ prompt, setPrompt ] = useState( '' );
	const [ isCopied, setIsCopied ] = useState( false );
	// A new object for each failure, so a repeat failure selects the text again.
	const [ failure, setFailure ] = useState< object | null >( null );
	const fieldRef = useRef< HTMLTextAreaElement >( null );
	const timeout = useRef< ReturnType< typeof setTimeout > >( undefined );
	// Changes on open, close and unmount, so a copy that settles after any of them leaves the screen unchanged.
	const openCount = useRef( 0 );

	useEffect(
		() => () => {
			openCount.current++;
			clearTimeout( timeout.current );
		},
		[]
	);

	// Select the text so people only need to press the copy shortcut.
	useEffect( () => {
		if ( failure ) {
			fieldRef.current?.focus();
			fieldRef.current?.select();
		}
	}, [ failure ] );

	const onOpenChange = ( open: boolean ) => {
		openCount.current++;
		if ( open ) {
			setPrompt(
				buildAgentPrompt( {
					url,
					current: scores.current,
					noBoost: scores.noBoost,
					noBoostPending: scores.noBoostPending,
				} )
			);
		} else {
			clearTimeout( timeout.current );
			setIsCopied( false );
			setFailure( null );
		}
	};

	const onCopy = async ( event: MouseEvent< HTMLButtonElement > ) => {
		const trigger = event.currentTarget;
		const opened = openCount.current;
		const copied = await copyText( prompt, trigger.ownerDocument );
		if ( copied ) {
			recordBoostEvent( 'ask_agent_prompt_copied', { surface: SURFACE } );
		}
		if ( opened !== openCount.current ) {
			return;
		}
		if ( ! copied ) {
			setFailure( {} );
			speak( __( 'Your browser blocked copying', 'jetpack-boost' ), 'assertive' );
			return;
		}
		// The execCommand fallback moves focus to its own field.
		trigger.focus();
		setFailure( null );
		speak( __( 'Copied', 'jetpack-boost' ) );
		setIsCopied( true );
		clearTimeout( timeout.current );
		timeout.current = setTimeout( () => setIsCopied( false ), COPIED_DURATION_MS );
	};

	return (
		<Dialog.Root onOpenChange={ onOpenChange }>
			<Dialog.Trigger
				render={ <Button variant="minimal" tone="neutral" size="compact" /> }
				onClick={ () => recordBoostEvent( 'ask_agent_preview_opened', { surface: SURFACE } ) }
			>
				{ __( 'Ask your agent', 'jetpack-boost' ) }
			</Dialog.Trigger>
			<Dialog.Popup>
				<Dialog.Header>
					<Dialog.Title>
						{ __( 'Ask your agent about your site speed', 'jetpack-boost' ) }
					</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<Stack direction="column" gap="lg">
						<Dialog.Description>
							{ __(
								'Copy this prompt into the AI tool you use. It includes the address of the measured page and its speed scores.',
								'jetpack-boost'
							) }
						</Dialog.Description>
						{ failure && (
							<Notice.Root intent="warning">
								<Notice.Title>
									{ __( 'Your browser blocked copying', 'jetpack-boost' ) }
								</Notice.Title>
							</Notice.Root>
						) }
						<TextareaControl
							ref={ fieldRef }
							label={ __( 'Prompt', 'jetpack-boost' ) }
							description={
								failure ? __( 'Press Ctrl+C or ⌘C to copy this text.', 'jetpack-boost' ) : undefined
							}
							value={ prompt }
							readOnly
							rows={ 10 }
						/>
					</Stack>
				</Dialog.Content>
				<Dialog.Footer>
					<Dialog.Action variant="outline" tone="neutral">
						{ __( 'Close', 'jetpack-boost' ) }
					</Dialog.Action>
					<Button onClick={ onCopy }>
						{ isCopied ? __( 'Copied', 'jetpack-boost' ) : __( 'Copy prompt', 'jetpack-boost' ) }
					</Button>
				</Dialog.Footer>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
