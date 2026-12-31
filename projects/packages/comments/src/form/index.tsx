// First, so the lazy chunks resolve against the build directory.
import '../shared/public-path';
import { render } from 'preact';
import { DialogHost, mountDialog } from '../modal/host';
import { resolveSubmitted } from '../shared/draft';
import { logError } from '../shared/log-error';
import { CommentSignals, createSignals } from '../shared/state';
import {
	pickWay,
	readCookie,
	shouldOpen,
	SUBSCRIBE_PROMPT_COOKIE,
	takeTripMarker,
	TRIP_FLAG,
	tripResult,
	withoutTrip,
	type SubscribeWay,
	type TripResult,
} from '../shared/subscribe-prompt';
import { recordEvent } from '../shared/tracks';
import { CommentForm } from './comment-form';
import type { FormSettings, SubscribePrompt } from '../shared/types';

import './style.scss';
// Here, not with the dialog: its shadow root links this page's stylesheet.
import '../modal/style.scss';
import '../subscribe/style.scss';

// A page cache can pair settings from an older release with this bundle. The
// mount holds a plain form for that case, for a browser without form-associated
// custom elements, and for a script that never runs.
if (
	JetpackComments.version !== JETPACK_COMMENTS_VERSION ||
	! ( 'attachInternals' in HTMLElement.prototype )
) {
	const reason = JetpackComments.version !== JETPACK_COMMENTS_VERSION ? 'version' : 'browser';

	document.querySelectorAll( '.jetpack-comments' ).forEach( element => {
		element.classList.add( 'is-plain' );

		// Like `form_focus`, on the reach for the form, so a page view alone never loads Tracks.
		const onFocusIn = () => {
			// Focus from script is never user activation.
			if ( navigator.userActivation?.hasBeenActive === false ) {
				return;
			}
			element.removeEventListener( 'focusin', onFocusIn );
			recordEvent( 'jetpack_comments_plain_form', { reason } );
		};
		element.addEventListener( 'focusin', onFocusIn );
	} );
} else {
	if ( ! customElements.get( 'jetpack-comments-dialog' ) ) {
		customElements.define( 'jetpack-comments-dialog', DialogHost );
	}

	const { subscribePrompt: config, isLoggedIn } = JetpackComments;
	const way = config ? pickWay( config, isLoggedIn ) : null;
	// The navigation entry keeps the address the page loaded with, after another script strips `blogsub` from it.
	const address = performance.getEntriesByType( 'navigation' )[ 0 ]?.name ?? location.href;
	const flagged = new URL( address ).searchParams.has( TRIP_FLAG );
	const marker = flagged ? takeTripMarker() : null;
	let trip = config ? tripResult( address, location.hash, config, marker ) : null;

	if ( flagged && config ) {
		history.replaceState( history.state, '', withoutTrip( location.href, config ) );
	}

	const openPrompt = (
		form: HTMLFormElement,
		submit: FormSettings[ 'submit' ],
		prompt: SubscribePrompt,
		promptWay: SubscribeWay,
		result?: TripResult
	) =>
		import( /* webpackChunkName: "subscribe-prompt" */ '../subscribe' )
			.then( ( { open } ) => open( form, submit, prompt, promptWay, result ) )
			.catch( error => logError( error, { stage: 'subscribe-prompt' } ) );

	document.querySelectorAll< HTMLElement >( '.jetpack-comments' ).forEach( element => {
		const form = element.closest( 'form' );

		if ( ! form ) {
			return;
		}

		let formSettings: FormSettings;

		try {
			// `||`: wp_json_encode() gives false on bad input, which arrives as an empty attribute.
			formSettings = JSON.parse( element.dataset.jetpackComments || '{}' ) as FormSettings;
		} catch {
			return;
		}

		// Before the signals read the draft, so a comment that landed is not offered back.
		const submitted = resolveSubmitted( formSettings.postId );

		if ( config && trip ) {
			openPrompt( form, formSettings.submit, config, 'form', trip );
			trip = null;
		} else if (
			config &&
			way &&
			shouldOpen( {
				submitted,
				hash: location.hash,
				cookie: readCookie( SUBSCRIBE_PROMPT_COOKIE, document.cookie ),
			} )
		) {
			openPrompt( form, formSettings.submit, config, way );
		}

		const signals = createSignals( formSettings );

		element.replaceChildren();
		element.classList.add( 'is-mounted' );
		render(
			<CommentSignals.Provider value={ signals }>
				<CommentForm form={ form } />
			</CommentSignals.Provider>,
			element
		);
		mountDialog( form, signals );
	} );
}
