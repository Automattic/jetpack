import clsx from 'clsx';
import { render, type TargetedEvent } from 'preact';
import { useEffect, useRef, useState } from 'preact/hooks';
import { paintedBackground } from '../shared/background';
import { readPassport } from '../shared/checkpoint';
import {
	markTrip,
	outcomeFor,
	pickWay,
	TRIP_FLAG,
	type SubscribeOutcome,
	type SubscribeWay,
	type TripResult,
} from '../shared/subscribe-prompt';
import { recordEvent } from '../shared/tracks';
import type { FormSettings, SubscribePrompt } from '../shared/types';

type State = 'ask' | 'working' | SubscribeOutcome | 'failed';

const TITLE_ID = 'jetpack-comments-subscribe-title';
const EMAIL_ID = 'jetpack-comments-subscribe-email';
const STATUS_ID = 'jetpack-comments-subscribe-status';
const API_TIMEOUT = 8000;

const loadProxy = () =>
	import( /* webpackChunkName: "wpcom-proxy-request" */ 'wpcom-proxy-request' );

/**
 * Whether the reader has to type an address. A form trip always does, or it dead-ends at the subscribe form.
 *
 * @param way        - The way the box sends a yes.
 * @param knockEmail - Whether a knock needs an address from the reader.
 * @return Whether to show the field.
 */
const needsEmail = ( way: SubscribeWay, knockEmail: boolean ) =>
	way === 'form' || ( way === 'knock' && knockEmail );

/**
 * Record how a yes ended.
 *
 * @param method  - The way it was sent.
 * @param outcome - What it means, or null for a failure.
 * @param result  - The word behind a failure.
 */
const recordOutcome = (
	method: SubscribeWay,
	outcome: SubscribeOutcome | null,
	result: string
) => {
	if ( outcome ) {
		recordEvent( 'jetpack_comments_subscribe_prompt_subscribed', { outcome, method } );
	} else {
		recordEvent( 'jetpack_comments_subscribe_prompt_failed', { result, method } );
	}
};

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
 * Subscribe the reader signed in to WordPress.com, as the Reader does.
 *
 * @param siteId - The WordPress.com site ID.
 * @return 'subscribed', or why it did not.
 */
const subscribeByApi = async (
	siteId: number
): Promise< 'subscribed' | 'rejected' | 'timeout' | 'not_subscribed' > => {
	let timer: ReturnType< typeof setTimeout > | undefined;
	// The library waits on a hidden iframe that never answers where it is blocked or signed out.
	const timeout = new Promise< 'timeout' >( resolve => {
		timer = setTimeout( () => resolve( 'timeout' ), API_TIMEOUT );
	} );
	const request = loadProxy()
		.then( ( { default: wpcomRequest } ) =>
			wpcomRequest< { success: boolean; subscribed: boolean } >( {
				path: `/read/site/${ siteId }/post_email_subscriptions/new/`,
				apiVersion: '1.2',
				method: 'POST',
				body: { track_source: 'jetpack-comments-modal' },
			} )
		)
		// The endpoint answers 200 with `subscribed: false` when it refuses.
		.then( response => ( response?.subscribed === true ? 'subscribed' : 'not_subscribed' ) )
		.catch( () => 'rejected' as const );

	try {
		return await Promise.race( [ request, timeout ] );
	} finally {
		clearTimeout( timer );
	}
};

/**
 * Post the yes to the subscribe form, which sends the browser back to this
 * comment with the answer in the address.
 *
 * @param config - What the server offers.
 * @param email  - The address typed.
 */
const formTrip = ( config: SubscribePrompt, email: string ) => {
	const form = document.createElement( 'form' );
	const back = new URL( location.href );
	back.hash = '';
	back.searchParams.set( TRIP_FLAG, '1' );

	const fields = {
		...config.form?.fields,
		email,
		redirect_fragment: location.hash.slice( 1 ),
		source: back.href,
	};

	form.method = 'post';
	// A field named `action` shadows `form.action`.
	form.setAttribute( 'action', config.form?.action ?? '' );
	for ( const [ name, value ] of Object.entries( fields ) ) {
		const input = document.createElement( 'input' );
		input.type = 'hidden';
		input.name = name;
		input.value = String( value );
		form.appendChild( input );
	}
	document.body.appendChild( form );
	markTrip( location.hash );
	form.submit();
};

/**
 * The box's contents, in core's comment form markup so the theme's rules style it.
 *
 * @param props              - Component props.
 * @param props.dialog       - The dialog it renders in.
 * @param props.config       - What the server offers.
 * @param props.submit       - The theme's classes for the Comment button.
 * @param props.initialWay   - The way the box sends a yes.
 * @param props.knockEmail   - Whether a knock needs an address from the reader.
 * @param props.initialState - The state it opens in.
 * @return The form.
 */
const Prompt = ( {
	dialog,
	config,
	submit,
	initialWay,
	knockEmail,
	initialState,
}: {
	dialog: HTMLDialogElement;
	config: SubscribePrompt;
	submit: FormSettings[ 'submit' ];
	initialWay: SubscribeWay;
	knockEmail: boolean;
	initialState: State;
} ) => {
	const { strings, commenter } = JetpackComments;
	const [ state, setState ] = useState< State >( initialState );
	const [ fellBack, setFellBack ] = useState( false );
	const way = fellBack ? 'form' : initialWay;
	const emailField = needsEmail( way, knockEmail );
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

		if ( way === 'form' ) {
			formTrip( config, email );
			return;
		}

		if ( way === 'api' ) {
			const answer = await subscribeByApi( config.api?.siteId ?? 0 );
			const outcome = answer === 'subscribed' ? answer : null;

			recordOutcome( 'api', outcome, answer );
			if ( outcome ) {
				setState( outcome );
			} else if ( pickWay( config, false ) === 'form' ) {
				setFellBack( true );
				setState( 'ask' );
			} else {
				setState( 'failed' );
			}
			return;
		}

		const word = await knock( config, email ).catch( () => null );
		const outcome = outcomeFor( config.results, word );

		recordOutcome( 'knock', outcome, word ?? 'no_result' );
		setState( outcome ?? 'failed' );
	};

	let result = fellBack ? strings.subscribePromptEmailNeeded : '';
	if ( ! isAsking ) {
		result = {
			check_inbox: strings.subscribePromptCheckInbox,
			subscribed: strings.subscribePromptSubscribed,
			failed: strings.subscribePromptFailed,
		}[ state ];
	}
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
			<p id={ STATUS_ID } role="status" className="jetpack-comments-subscribe__status">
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
 * @param way    - The way the box sends a yes.
 * @param trip   - What a form trip brought back, to open straight on its answer.
 */
export const open = (
	form: HTMLFormElement,
	submit: FormSettings[ 'submit' ],
	config: SubscribePrompt,
	way: SubscribeWay,
	trip?: TripResult
) => {
	const dialog = document.createElement( 'dialog' );
	const background = paintedBackground( form );
	const { color } = getComputedStyle( form );
	const knockEmail = ! JetpackComments.user && ! readPassport();

	if ( way === 'api' ) {
		// Ahead of the click, so the download does not eat into the request's timeout.
		loadProxy().catch( () => undefined );
	}

	dialog.className = 'jetpack-comments-subscribe';
	dialog.setAttribute( 'aria-labelledby', TITLE_ID );
	// A form trip opens the box on its answer, which a live region does not announce on mount.
	dialog.setAttribute( 'aria-describedby', STATUS_ID );
	dialog.style.setProperty( '--jetpack-comments-color', color );
	if ( background ) {
		dialog.style.setProperty( '--jetpack-comments-background', background );
	}

	form.insertAdjacentElement( 'afterend', dialog );
	render(
		<Prompt
			dialog={ dialog }
			config={ config }
			submit={ submit }
			initialWay={ way }
			knockEmail={ knockEmail }
			initialState={ trip ? ( trip.outcome ?? 'failed' ) : 'ask' }
		/>,
		dialog
	);
	dialog.showModal();

	if ( trip ) {
		recordOutcome( 'form', trip.outcome, trip.word );
	} else {
		recordEvent( 'jetpack_comments_subscribe_prompt_shown', {
			email_field: needsEmail( way, knockEmail ),
		} );
	}
};
