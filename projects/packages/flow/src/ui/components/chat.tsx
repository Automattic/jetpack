import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, Text } from '@wordpress/ui';
import { badgeClass, badgeProduct } from '../prompt';
import { FocusBubble } from './focus-bubble';
import { ProductIcon } from './product-icon';
import { TokenText } from './token-text';
import type { FocusLabel } from '../focus';
import type { Pick, Prompt } from '../prompt';
import type { ReactNode } from 'react';

export type ChatMessage = {
	id: number;
	role: 'user' | 'assistant';
	text: Prompt;
	/** The place of the flow it is about, when not the whole flow. */
	about?: FocusLabel;
	/** Where to solve what it tells, shown after the text. */
	link?: { label: string; url: string };
};

type Props = {
	messages: ChatMessage[];
	/** What to say before the first message, if anything. */
	hint?: string;
	/** Names what follows the messages, to scroll to it when it changes. */
	next?: string;
	children?: ReactNode;
	footer: ReactNode;
};

function Badge( { pick }: { pick: Pick } ) {
	const product = badgeProduct( pick );
	return (
		<span className={ badgeClass( pick.kind ) }>
			{ product && <ProductIcon product={ product } size={ 16 } /> }
			{ pick.label }
		</span>
	);
}

/** The sidebar conversation: the user's prompts as bubbles, replies as plain text, input pinned below. */
export function Chat( { messages, hint, next, children, footer }: Props ) {
	const end = useRef< HTMLDivElement >( null );

	useEffect( () => {
		end.current?.scrollIntoView?.( { block: 'end', behavior: 'smooth' } );
	}, [ messages.length, next ] );

	return (
		<aside className="jetpack-flow-chat" aria-label={ __( 'Flow assistant', 'jetpack-flow-pkg' ) }>
			<div className="jetpack-flow-chat__messages" role="log" aria-live="polite">
				{ messages.length === 0 && hint && (
					<Text className="jetpack-flow-chat__message is-assistant">{ hint }</Text>
				) }
				{ messages.map( message => (
					<Text
						key={ message.id }
						className={ `jetpack-flow-chat__message is-${ message.role } jetpack-flow-enter` }
					>
						{ message.about && <FocusBubble about={ message.about } /> }
						{ message.text.map( ( part, index ) =>
							typeof part === 'string' ? (
								<TokenText key={ index } text={ part } />
							) : (
								<Badge key={ index } pick={ part } />
							)
						) }
						{ message.link && (
							<>
								{ ' ' }
								<Link href={ message.link.url } openInNewTab>
									{ message.link.label }
								</Link>
							</>
						) }
					</Text>
				) ) }
				{ children }
				<div ref={ end } />
			</div>
			{ footer }
		</aside>
	);
}
