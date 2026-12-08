/* global Jetpack_Subscriptions, JetpackSubscribeFormRules, JetpackSubscribeModal */
const { domReady } = wp;
domReady( () => {
	const modal = document.querySelector( '.jetpack-subscribe-modal' );
	// A page cached before an update can load this script without its data or the helper.
	if ( ! modal || ! window.JetpackSubscribeFormRules || ! window.JetpackSubscribeModal ) {
		return;
	}

	const formRules = new JetpackSubscribeFormRules( JetpackSubscribeModal );
	const skipUrlParam = 'jetpack_skip_subscription_popup';

	// Subscriber ended up here e.g. from emails:
	// we won't show the modal to them in future since they most likely are already a subscriber.
	function skipModal() {
		const url = new URL( window.location.href );
		if ( url.searchParams.has( skipUrlParam ) ) {
			url.searchParams.delete( skipUrlParam );
			window.history.replaceState( {}, '', url );
			formRules.markShown();
			return true;
		}

		return false;
	}

	if ( formRules.isWaiting() || skipModal() ) {
		return;
	}

	const dialog = modal.querySelector( '.jetpack-subscribe-modal__modal-content' ) || modal;
	dialog.setAttribute( 'role', 'dialog' );
	dialog.setAttribute( 'aria-modal', 'true' );
	dialog.setAttribute( 'tabindex', '-1' );
	const heading = dialog.querySelector( 'h1, h2, h3, h4, h5, h6' );
	if ( heading ) {
		heading.id = heading.id || 'jetpack-subscribe-modal-heading';
		dialog.setAttribute( 'aria-labelledby', heading.id );
	} else {
		dialog.setAttribute( 'aria-label', Jetpack_Subscriptions.modalLabel );
	}

	function getFocusableElements() {
		return Array.from(
			dialog.querySelectorAll(
				'a[href], area[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), iframe, summary, [contenteditable="true"], [tabindex]:not([tabindex="-1"])'
			)
		).filter( element => element.getClientRects().length > 0 );
	}

	// The page behind stays in the tab order, and Safari's Tab skips links and buttons by default, so
	// catch focus wherever it lands outside. Focus that left from the start of the dialog (Shift+Tab)
	// wraps to its last control; anything else to its first.
	function keepFocusInDialog( event ) {
		if ( dialog.contains( event.target ) ) {
			return;
		}
		const focusable = getFocusableElements();
		const leftFromStart = event.relatedTarget === dialog || event.relatedTarget === focusable[ 0 ];
		const target = leftFromStart ? focusable[ focusable.length - 1 ] : focusable[ 0 ];
		( target || dialog ).focus();
	}

	// The pop-up prints in the footer, so Tab from its last control can leave the document, and no
	// focusin fires then. Wrap that one move here.
	function wrapTabFromLastControl( event ) {
		if ( event.key !== 'Tab' || event.shiftKey ) {
			return;
		}
		const focusable = getFocusableElements();
		if ( event.target === focusable[ focusable.length - 1 ] ) {
			event.preventDefault();
			focusable[ 0 ].focus();
		}
	}

	// This take care of the case where the user has multiple tabs open.
	function onLocalStorage( event ) {
		if ( event.key === formRules.storageKey ) {
			closeModal();
			cancelTriggers();
		}
	}
	window.addEventListener( 'storage', onLocalStorage );

	// When the form is submitted, and next modal loads, it'll fire "subscription-modal-loaded" signalling that this form can be hidden.
	const form = modal.querySelector( 'form' );
	if ( form ) {
		form.addEventListener( 'subscription-modal-loaded', () => {
			closeModal();
			formRules.recordSubscribed();
		} );
	}

	// User can edit modal, and could remove close link.
	function onCloseButtonClick( event ) {
		event.preventDefault();
		dismissModal( 'close_button' );
	}
	const close = document.getElementsByClassName( 'jetpack-subscribe-modal__close' )[ 0 ];
	if ( close ) {
		close.addEventListener( 'click', onCloseButtonClick );
	}

	function closeOnWindowClick( event ) {
		if ( event.target === modal ) {
			dismissModal( 'outside_click' );
		}
	}

	function closeModalOnEscapeKeydown( event ) {
		if ( event.key === 'Escape' ) {
			dismissModal( 'escape' );
		}
	}

	function openModal( trigger ) {
		// If the user is typing in a form, don't open the modal or has anything else focused.
		if ( document.activeElement && document.activeElement.tagName !== 'BODY' ) {
			return false;
		}

		modal.classList.add( 'open' );
		document.body.classList.add( 'jetpack-subscribe-modal-open' );
		document.addEventListener( 'focusin', keepFocusInDialog );
		dialog.addEventListener( 'keydown', wrapTabFromLastControl );
		dialog.focus();
		// The dialog is still hidden at the start of its fade-in, so focus can fail until that ends.
		if ( document.activeElement !== dialog ) {
			dialog.addEventListener(
				'transitionend',
				() => {
					if ( modal.classList.contains( 'open' ) && ! dialog.contains( document.activeElement ) ) {
						dialog.focus();
					}
				},
				{ once: true }
			);
		}
		window.addEventListener( 'keydown', closeModalOnEscapeKeydown );
		window.addEventListener( 'click', closeOnWindowClick );
		formRules.recordShown( trigger );
	}

	function closeModal() {
		modal.classList.remove( 'open' );
		document.body.classList.remove( 'jetpack-subscribe-modal-open' );
		document.removeEventListener( 'focusin', keepFocusInDialog );
		dialog.removeEventListener( 'keydown', wrapTabFromLastControl );
		// The pop-up only opens while nothing has focus, so hand focus back to the page itself.
		if ( dialog.contains( document.activeElement ) ) {
			document.activeElement.blur();
		}
		window.removeEventListener( 'keydown', closeModalOnEscapeKeydown );
		window.removeEventListener( 'storage', onLocalStorage );
		window.removeEventListener( 'click', closeOnWindowClick );
		// The wait starts when the reader closes the pop-up, not when it opens.
		formRules.markShown();
	}

	function dismissModal( method ) {
		closeModal();
		formRules.recordDismissed( method );
	}

	// The scroll depth is measured on the post, not the whole page.
	const cancelTriggers = formRules.onTrigger(
		openModal,
		document.querySelector( '.entry-content' ) || document.documentElement
	);
} );
