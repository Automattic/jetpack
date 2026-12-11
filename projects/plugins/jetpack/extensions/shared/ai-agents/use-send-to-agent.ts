import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { useCallback } from 'react';
import { EXTERNAL_AGENTS } from './external-agents';
import { getPreviewSiteType } from './preview';
import { buildAgentPrompt } from './prompts';
import { askWordPressAgent } from './wordpress-agent';
import type { AgentRoute, AgentTask, PromptContext } from './types';

// One id for every hand-off, so a new one replaces the last one's snackbar.
const NOTICE_ID = 'jetpack-ai-agent-handoff';

type EditorSelect = {
	getCurrentPostId: () => number;
	getEditedPostAttribute: ( attribute: string ) => unknown;
};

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
 * @return {object} `send( route, tasks )` and `record( route, tasks )`.
 */
export default function useSendToAgent( { placement }: { placement: string } ) {
	const { tracks } = useAnalytics();
	const { createSuccessNotice, createErrorNotice } = useDispatch( noticesStore );
	const context: PromptContext = useSelect( select => {
		const editor = select( editorStore ) as unknown as EditorSelect;
		const site = ( select( coreStore ) as unknown as CoreSelect ).getEntityRecord(
			'root',
			'__unstableBase'
		);

		return {
			siteName: getSiteName( site?.home ),
			postId: editor.getCurrentPostId(),
			postTitle: editor.getEditedPostAttribute( 'title' ) as string | undefined,
		};
	}, [] );
	const { siteName, postId, postTitle } = context;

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

	const send = useCallback(
		(
			route: Exclude< AgentRoute, 'jetpack-ai' | 'jetpack-ai-upgrade' | 'agent-settings' >,
			tasks: AgentTask[]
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
				if ( ! opened && getPreviewSiteType() === 'agent' ) {
					// TEMPORARY, remove before merge: stands in for the chat in design review.
					notify( 'Preview only: the WordPress Agent would open with this prompt.' );
				} else if ( ! opened ) {
					fail( __( 'Couldn’t open the WordPress Agent.', 'jetpack' ) );
				}
				return Promise.resolve( opened );
			}

			const prompt = buildAgentPrompt( tasks, promptContext );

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
		[ siteName, postId, postTitle, record, createSuccessNotice, createErrorNotice ]
	);

	return { send, record };
}
