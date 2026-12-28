import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { discardDraft, saveDraft } from './api';
import { repeatedTimes } from './schedules';
import type { Flow } from './types';

const DELAY = 1000;

const contentOf = ( { name, triggers, trigger_config: config, steps }: Flow ) =>
	JSON.stringify( [ name, triggers, config ?? {}, steps ] );

/**
 * Keeps a draft of a flow after each change.
 *
 * @param flow    - Flow being edited.
 * @param onSaved - Gets the flow as the server has it, with the ID it got.
 * @return How the last save went, and ways to wait for it or undo it.
 */
export function useAutosave( flow: Flow, onSaved: ( saved: Flow ) => void ) {
	const [ status, setStatus ] = useState< '' | 'saving' | 'saved' | 'error' >( '' );
	const report = useRef( onSaved );
	useEffect( () => {
		report.current = onSaved;
	} );

	const saver = useMemo( () => {
		let id: number | null = null;
		let sent = '';
		let waiting: Flow | null = null;
		let timer: ReturnType< typeof setTimeout > | undefined;
		// One at a time, so that a new flow is not created twice.
		let queue: Promise< void > = Promise.resolve();

		const forget = () => {
			clearTimeout( timer );
			waiting = null;
		};
		const flush = () => {
			const next = waiting;
			forget();
			if ( next ) {
				sent = contentOf( next );
				setStatus( 'saving' );
				queue = queue.then( async () => {
					try {
						const saved = await saveDraft( { ...next, id } );
						id = saved.id;
						report.current( saved );
						setStatus( 'saved' );
					} catch {
						sent = '';
						setStatus( 'error' );
					}
				} );
			}
			return queue;
		};
		return {
			change( changed: Flow ) {
				forget();
				const isEmpty = ! changed.triggers.length && ! changed.steps.length;
				if ( ! isEmpty && ! repeatedTimes( changed ).length && contentOf( changed ) !== sent ) {
					waiting = changed;
					timer = setTimeout( flush, DELAY );
				}
			},
			flush,
			/** Wait for the draft, and get the ID of the flow. */
			async settle() {
				await flush();
				return id;
			},
			/** Take a flow as saved. */
			remember( saved: Flow ) {
				forget();
				id = saved.id;
				sent = contentOf( saved );
				setStatus( '' );
			},
			/** Go back to the flow as it was last saved. */
			async discard() {
				forget();
				await queue;
				if ( id ) {
					await discardDraft( id );
				}
			},
		};
	}, [] );

	useEffect( () => saver.change( flow ), [ saver, flow ] );
	// Leaving must not lose the last change.
	useEffect( () => () => void saver.flush(), [ saver ] );

	return { status, ...saver };
}
