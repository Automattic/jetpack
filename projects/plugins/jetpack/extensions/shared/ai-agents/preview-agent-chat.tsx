import { Button } from '@wordpress/components';
import { useState, useSyncExternalStore } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { close } from '@wordpress/icons';
import { getPreviewSiteType } from './preview';

// TEMPORARY, remove before merge: a stand-in WordPress Agent chat for design review.

type ChatState = { isOpen: boolean; input: string };

let state: ChatState = { isOpen: false, input: '' };
const listeners = new Set< () => void >();

function update( next: Partial< ChatState > ): void {
	state = { ...state, ...next };
	listeners.forEach( listener => listener() );
}

function subscribe( listener: () => void ): () => void {
	listeners.add( listener );
	return () => listeners.delete( listener );
}

type WindowWithActions = Window & { __agentsManagerActions?: Record< string, unknown > };

// Answers the same calls the real chat does, so the panels need no preview branch.
function installPreviewAgent(): void {
	const win = window as WindowWithActions;
	if ( getPreviewSiteType() !== 'agent' || win.__agentsManagerActions?.isReady ) {
		return;
	}
	win.__agentsManagerActions = {
		isReady: true,
		chatNavigate: () => update( { input: '' } ),
		resumeChat: () => undefined,
		setChatOpen: ( isOpen: boolean ) => update( { isOpen } ),
		setChatInput: ( input: string ) => update( { input } ),
	};
	window.dispatchEvent( new Event( 'agents-manager-ready' ) );
}
installPreviewAgent();

/**
 * The stand-in chat: shows the prompt in the composer, as the real chat would.
 *
 * @return {object | null} The chat, or nothing while it is closed.
 */
export default function PreviewAgentChat() {
	const { isOpen, input } = useSyncExternalStore( subscribe, () => state );
	const [ messages, setMessages ] = useState< string[] >( [] );

	if ( ! isOpen ) {
		return null;
	}

	const send = () => {
		if ( input.trim() ) {
			setMessages( [ ...messages, input ] );
			update( { input: '' } );
		}
	};

	return (
		<div className="jetpack-ai-preview-agent-chat" role="dialog" aria-label="WordPress Agent">
			<div className="jetpack-ai-preview-agent-chat__header">
				<strong>WordPress Agent</strong>
				<span className="jetpack-ai-preview-agent-chat__badge">Preview only</span>
				<Button
					icon={ close }
					size="small"
					label={ __( 'Close', 'jetpack' ) }
					onClick={ () => update( { isOpen: false } ) }
				/>
			</div>
			<div className="jetpack-ai-preview-agent-chat__messages">
				{ messages.length === 0 && (
					<p className="jetpack-ai-preview-agent-chat__empty">How can I help with your site?</p>
				) }
				{ messages.map( ( message, index ) => (
					<div key={ index }>
						<p className="jetpack-ai-preview-agent-chat__message">{ message }</p>
						<p className="jetpack-ai-preview-agent-chat__reply">
							On a live site, the WordPress Agent would do this now and save it to the post.
						</p>
					</div>
				) ) }
			</div>
			<div className="jetpack-ai-preview-agent-chat__composer">
				<textarea
					aria-label="Message"
					placeholder="Ask the WordPress Agent…"
					rows={ 5 }
					value={ input }
					onChange={ event => update( { input: event.target.value } ) }
				/>
				<Button variant="primary" onClick={ send } disabled={ ! input.trim() }>
					Send
				</Button>
			</div>
		</div>
	);
}
