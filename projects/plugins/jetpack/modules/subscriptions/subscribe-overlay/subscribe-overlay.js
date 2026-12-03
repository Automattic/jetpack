/* global JetpackSubscribeFormRules, JetpackSubscribeOverlay */
const { domReady } = wp;

domReady( function () {
	const overlay = document.querySelector( '.jetpack-subscribe-overlay' );
	const { form, rules, tracks } = JetpackSubscribeOverlay;
	const { createDismissal, onTrigger, recordEvent } = JetpackSubscribeFormRules;
	const dismissal = createDismissal(
		'jetpack_post_subscribe_overlay_dismissed',
		rules.dismiss_wait
	);
	const skipUrlParam = 'jetpack_skip_subscription_popup';

	// Subscriber ended up here e.g. from emails:
	// we won't show the overlay to them in future since they most likely are already a subscriber.
	function skipOverlay() {
		const url = new URL( window.location.href );
		if ( url.searchParams.has( skipUrlParam ) ) {
			url.searchParams.delete( skipUrlParam );
			window.history.replaceState( {}, '', url );
			dismissal.record();
			return true;
		}

		return false;
	}

	if ( ! overlay || dismissal.isActive() || skipOverlay() ) {
		return;
	}

	const close = overlay.querySelector( '.jetpack-subscribe-overlay__close' );
	close.onclick = function ( event ) {
		event.preventDefault();
		dismissOverlay( 'close_button' );
	};

	const toContent = overlay.querySelector( '.jetpack-subscribe-overlay__to-content' );
	// User can edit overlay, and could remove to content link.
	if ( toContent ) {
		toContent.onclick = function ( event ) {
			event.preventDefault();
			dismissOverlay( 'skip_link' );
		};
	}

	// When the form is submitted, and next modal loads, it'll fire "subscription-modal-loaded" signalling that this form can be hidden.
	const subscribeForm = overlay.querySelector( 'form' );
	if ( subscribeForm ) {
		subscribeForm.addEventListener( 'subscription-modal-loaded', closeOverlay );
	}

	function closeOverlayOnEscapeKeydown( event ) {
		if ( event.key === 'Escape' ) {
			dismissOverlay( 'escape' );
		}
	}

	function openOverlay( trigger ) {
		overlay.classList.add( 'open' );
		document.body.classList.add( 'jetpack-subscribe-overlay-open' );
		dismissal.record();
		window.addEventListener( 'keydown', closeOverlayOnEscapeKeydown );
		recordEvent( tracks, 'jetpack_subscribe_form_shown', { form, trigger } );
	}

	function closeOverlay() {
		overlay.classList.remove( 'open' );
		document.body.classList.remove( 'jetpack-subscribe-overlay-open' );
		window.removeEventListener( 'keydown', closeOverlayOnEscapeKeydown );
	}

	function dismissOverlay( method ) {
		closeOverlay();
		recordEvent( tracks, 'jetpack_subscribe_form_dismissed', { form, method } );
	}

	onTrigger( rules, openOverlay );
} );
