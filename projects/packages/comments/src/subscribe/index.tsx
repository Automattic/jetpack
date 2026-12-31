import clsx from 'clsx';
import { render, type TargetedEvent } from 'preact';
import { useEffect, useRef, useState } from 'preact/hooks';
import { paintedBackground } from '../shared/background';
import { readPassport } from '../shared/checkpoint';
import { outcomeFor, type SubscribeOutcome } from '../shared/subscribe-prompt';
import { recordEvent } from '../shared/tracks';
import type { FormSettings, SubscribePrompt } from '../shared/types';

type State = 'ask' | 'working' | SubscribeOutcome | 'failed';

const TITLE_ID = 'jetpack-comments-subscribe-title';
const EMAIL_ID = 'jetpack-comments-subscribe-email';

/**
 * Send a yes as the Subscriptions widget would, in the background.
 *
 * @param config - What the server offers.
 * @param email  - The address typed, or empty where the server knows it.
 * @return The word the server answered with, or null when it turned the request away.
 */
const knock = async ( config: SubscribePrompt, email: string ): Promise< string | null > => {
	const body = new URLSearchParams( { ...config.knock?.fields, ...( email ? { email } : {} ) } );
	const response = await fetch( location.pathname + location.search, {
		method: 'POST',
		body,
		credentials: 'same-origin',
	} );

	return response.redirected
		? new URL( response.url ).searchParams.get( config.resultParam )
		: null;
};

/**
 * The box's contents, in core's comment form markup so the theme's rules style it.
 *
 * @param props            - Component props.
 * @param props.dialog     - The dialog it renders in.
 * @param props.config     - What the server offers.
 * @param props.submit     - The theme's classes for the Comment button.
 * @param props.emailField - Whether the reader has to give an address.
 * @return The form.
 */
const Prompt = ( {
	dialog,
	config,
	submit,
	emailField,
}: {
	dialog: HTMLDialogElement;
	config: SubscribePrompt;
	submit: FormSettings[ 'submit' ];
	emailField: boolean;
} ) => {
	const { strings, commenter } = JetpackComments;
	const [ state, setState ] = useState< State >( 'ask' );
	const stateRef = useRef( state );
	const submitRef = useRef< HTMLInputElement >( null );
	const isAsking = state === 'ask' || state === 'working';

	stateRef.current = state;

	useEffect( () => {
		const onClose = () => {
			if ( stateRef.current === 'ask' ) {
				recordEvent( 'jetpack_comments_subscribe_prompt_dismissed' );
			}
			render( null, dialog );
			dialog.remove();
		};
		// The form fills the dialog, so a click on the dialog itself is on its backdrop.
		const onClick = ( event: MouseEvent ) => {
			if ( event.target === dialog ) {
				dialog.close();
			}
		};

		dialog.addEventListener( 'close', onClose );
		dialog.addEventListener( 'click', onClick );
	}, [ dialog ] );

	// The email field that may have had focus is gone.
	useEffect( () => {
		if ( ! isAsking ) {
			submitRef.current?.focus();
		}
	}, [ isAsking ] );

	const onSubmit = async ( event: TargetedEvent< HTMLFormElement, SubmitEvent > ) => {
		// Past the ask, `method="dialog"` lets Close shut the box.
		if ( ! isAsking ) {
			return;
		}

		event.preventDefault();

		if ( state === 'working' ) {
			return;
		}

		setState( 'working' );

		const email = emailField
			? String( new FormData( event.currentTarget ).get( 'email' ) ?? '' )
			: '';
		const word = await knock( config, email ).catch( () => null );
		const outcome = outcomeFor( config.results, word );

		if ( outcome ) {
			setState( outcome );
			recordEvent( 'jetpack_comments_subscribe_prompt_subscribed', { outcome, method: 'knock' } );
		} else {
			setState( 'failed' );
			recordEvent( 'jetpack_comments_subscribe_prompt_failed', {
				result: word ?? 'no_result',
				method: 'knock',
			} );
		}
	};

	const result = isAsking
		? ''
		: {
				check_inbox: strings.subscribePromptCheckInbox,
				subscribed: strings.subscribePromptSubscribed,
				failed: strings.subscribePromptFailed,
			}[ state ];
	let label = strings.subscribePromptClose;
	if ( state === 'ask' ) {
		label = strings.subscribePromptSubscribe;
	} else if ( state === 'working' ) {
		label = strings.subscribePromptWorking;
	}

	return (
		<form
			className="comment-form jetpack-comments-subscribe__form"
			method="dialog"
			onSubmit={ onSubmit }
		>
			<h3 id={ TITLE_ID } className="comment-reply-title">
				{ strings.subscribePromptTitle }
			</h3>
			{ isAsking && <p>{ strings.subscribePromptText }</p> }
			<p role="status" className="jetpack-comments-subscribe__status">
				{ result }
			</p>
			{ isAsking && emailField && (
				<p className="comment-form-email">
					<label htmlFor={ EMAIL_ID }>{ strings.subscribePromptEmail }</label>
					<input
						id={ EMAIL_ID }
						name="email"
						type="email"
						required
						autoComplete="email"
						defaultValue={ commenter.email }
					/>
				</p>
			) }
			<p className="form-submit">
				<span className={ submit.wrapClass }>
					<input
						ref={ submitRef }
						type="submit"
						className={ clsx( submit.class, { 'is-busy': state === 'working' } ) }
						aria-disabled={ state === 'working' || undefined }
						value={ label }
					/>
				</span>
				{ isAsking && (
					<button
						type="button"
						className="jetpack-comments-subscribe__decline"
						onClick={ () => dialog.close() }
					>
						{ strings.subscribePromptDecline }
					</button>
				) }
			</p>
		</form>
	);
};

/**
 * Open the box after the comment form, inside the theme's comment area so it
 * takes the area's type, but outside the form, which would post its email field.
 *
 * @param form   - The comment form whose comment just posted.
 * @param submit - The theme's classes for the Comment button.
 * @param config - What the server offers.
 */
export const open = (
	form: HTMLFormElement,
	submit: FormSettings[ 'submit' ],
	config: SubscribePrompt
) => {
	const dialog = document.createElement( 'dialog' );
	const background = paintedBackground( form );
	const { color } = getComputedStyle( form );
	const emailField = ! JetpackComments.user && ! readPassport();

	dialog.className = 'jetpack-comments-subscribe';
	dialog.setAttribute( 'aria-labelledby', TITLE_ID );
	dialog.style.setProperty( '--jetpack-comments-color', color );
	if ( background ) {
		dialog.style.setProperty( '--jetpack-comments-background', background );
	}

	form.insertAdjacentElement( 'afterend', dialog );
	render(
		<Prompt dialog={ dialog } config={ config } submit={ submit } emailField={ emailField } />,
		dialog
	);
	dialog.showModal();
	recordEvent( 'jetpack_comments_subscribe_prompt_shown', { email_field: emailField } );
};
