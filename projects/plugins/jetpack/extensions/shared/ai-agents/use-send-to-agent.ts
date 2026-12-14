import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { useCallback, useState } from 'react';
import { EXTERNAL_AGENTS } from './external-agents';
import { previewAgentChat } from './preview';
import { buildAgentPrompt } from './prompts';
import { askWordPressAgent } from './wordpress-agent';
import type { AgentRoute, AgentTask, PromptContext } from './types';

// One id for every hand-off, so a new one replaces the last one's snackbar.
const NOTICE_ID = 'jetpack-ai-agent-handoff';

type EditorSelect = {
	getCurrentPostId: () => number;
	getEditedPostAttribute: ( attribute: string ) => unknown;
	isEditedPostDirty: () => boolean;
	isCurrentPostPublished: () => boolean;
	isCurrentPostScheduled: () => boolean;
};

type OutsideRoute = Exclude<
	AgentRoute,
	'jetpack-ai' | 'jetpack-ai-upgrade' | 'agent-settings' | 'wordpress-agent'
>;

type PendingSend = { route: OutsideRoute; tasks: AgentTask[] };

type CoreSelect = {
	getEntityRecord: ( kind: string, name: string ) => { home?: string } | undefined;
};

/**
 * Copies text to the clipboard, resolving false when the browser refuses.
 *
 * @param {string} text - The text to copy.
 * @return {Promise<boolean>} Whether the text was copied.
 */
export function copyText( text: string ): Promise< boolean > {
	if ( ! window.navigator?.clipboard?.writeText ) {
		return Promise.resolve( false );
	}
	return window.navigator.clipboard.writeText( text ).then(
		() => true,
		() => false
	);
}

/**
 * The site's address for prompts: "example.com", or "example.com/blog" for a subdirectory.
 *
 * @param {string} [homeUrl] - The site's home URL.
 * @return {string} The site's address.
 */
export function getSiteName( homeUrl?: string ): string {
	try {
		const url = new URL( homeUrl );
		return ( url.host + url.pathname ).replace( /\/$/, '' );
	} catch {
		return window.location.host;
	}
}

/**
 * Hands tasks for the current post to an agent, and records which route was used.
 *
 * @param {object} options           - Options.
 * @param {string} options.placement - Where the menu sits, for Tracks.
 * @return {object} `send( route, tasks )`, `record( route, tasks )`, and `unsavedChanges`,
 * which is set while a hand-off waits for the user to choose what to do about them.
 */
export default function useSendToAgent( { placement }: { placement: string } ) {
	const { tracks } = useAnalytics();
	const { createSuccessNotice, createErrorNotice } = useDispatch( noticesStore );
	const { savePost } = useDispatch( editorStore );
	const [ pendingSend, setPendingSend ] = useState< PendingSend | null >( null );
	const context = useSelect( select => {
		const editor = select( editorStore ) as unknown as EditorSelect;
		const site = ( select( coreStore ) as unknown as CoreSelect ).getEntityRecord(
			'root',
			'__unstableBase'
		);

		return {
			siteName: getSiteName( site?.home ),
			postId: editor.getCurrentPostId(),
			postTitle: editor.getEditedPostAttribute( 'title' ) as string | undefined,
			hasUnsavedChanges: editor.isEditedPostDirty(),
			// Saving one of these puts the changes in front of readers.
			isLive: editor.isCurrentPostPublished() || editor.isCurrentPostScheduled(),
		};
	}, [] );
	const {
		siteName,
		postId,
		postTitle,
		hasUnsavedChanges,
		isLive,
	}: PromptContext & {
		hasUnsavedChanges: boolean;
		isLive: boolean;
	} = context;

	const record = useCallback(
		( route: AgentRoute, tasks: AgentTask[], outcome = 'sent' ) =>
			tracks.recordEvent( 'jetpack_ai_generate_menu_select', {
				task: tasks.join( ',' ),
				route,
				placement,
				outcome,
			} ),
		[ tracks, placement ]
	);

	const handOff = useCallback(
		(
			route: OutsideRoute | 'wordpress-agent',
			tasks: AgentTask[],
			shouldSave = false
		): Promise< boolean > => {
			const promptContext = { siteName, postId, postTitle };
			const notify = ( message: string ) =>
				createSuccessNotice( message, { type: 'snackbar', id: NOTICE_ID } );
			const fail = ( message: string ) =>
				createErrorNotice( message, { type: 'snackbar', id: NOTICE_ID } );

			if ( route === 'wordpress-agent' ) {
				const opened = askWordPressAgent(
					buildAgentPrompt( tasks, promptContext, { useConnector: false } )
				);
				record( route, tasks, opened ? 'sent' : 'unavailable' );
				// TEMPORARY, remove before merge: says what would happen, in design review.
				if ( ! opened && previewAgentChat( ', with this prompt in the message box' ) ) {
					return Promise.resolve( false );
				}
				if ( ! opened ) {
					fail( __( 'Couldn’t open the WordPress Agent.', 'jetpack' ) );
				}
				return Promise.resolve( opened );
			}

			const prompt = buildAgentPrompt( tasks, promptContext );

			// An outside agent reads the saved post, so it would miss what is only in the editor.
			if ( shouldSave ) {
				savePost();
			}

			if ( route === 'copy' ) {
				return copyText( prompt ).then( copied => {
					record( route, tasks, copied ? 'sent' : 'copy_failed' );
					if ( copied ) {
						notify( __( 'Prompt copied. Paste it into your agent.', 'jetpack' ) );
					} else {
						fail( __( 'Couldn’t copy the prompt.', 'jetpack' ) );
					}
					return copied;
				} );
			}

			const { name, url } = EXTERNAL_AGENTS[ route ];
			record( route, tasks );
			// Copy while this tab has focus, then open inside the click so the browser allows the tab.
			const copying = copyText( prompt );
			window.open( url( prompt ), '_blank', 'noopener,noreferrer' );
			return copying.then( copied => {
				notify(
					copied
						? sprintf(
								/* translators: %s: an AI agent's name, e.g. "Claude". */
								__( 'Prompt copied. Opening %s…', 'jetpack' ),
								name
							)
						: sprintf(
								/* translators: %s: an AI agent's name, e.g. "Claude". */
								__( 'Opening %s…', 'jetpack' ),
								name
							)
				);
				return true;
			} );
		},
		[ siteName, postId, postTitle, record, createSuccessNotice, createErrorNotice, savePost ]
	);

	const send = useCallback(
		( route: OutsideRoute | 'wordpress-agent', tasks: AgentTask[] ): Promise< boolean > => {
			// The WordPress Agent works in the editor, on what is on screen.
			if ( route === 'wordpress-agent' || ! hasUnsavedChanges ) {
				return handOff( route, tasks );
			}
			// A draft saves as "Save draft" would. A live post asks, since saving publishes.
			if ( ! isLive ) {
				return handOff( route, tasks, true );
			}
			setPendingSend( { route, tasks } );
			return Promise.resolve( false );
		},
		[ handOff, hasUnsavedChanges, isLive ]
	);

	const unsavedChanges = pendingSend && {
		continue: ( shouldSave: boolean ) => {
			setPendingSend( null );
			return handOff( pendingSend.route, pendingSend.tasks, shouldSave );
		},
		cancel: () => setPendingSend( null ),
	};

	return { send, record, unsavedChanges };
}
