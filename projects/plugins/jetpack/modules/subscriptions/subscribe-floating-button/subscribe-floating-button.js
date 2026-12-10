/* global JetpackSubscribeFormRules, JetpackSubscribeFloatingButton */
( function () {
	// A page cached before an update can load this script without its data or the helper.
	if ( ! window.JetpackSubscribeFormRules || ! window.JetpackSubscribeFloatingButton ) {
		return;
	}

	const formRules = new JetpackSubscribeFormRules( JetpackSubscribeFloatingButton );

	// The button sits in the footer, which is parsed before this script runs.
	const button = document.querySelector( '.jetpack-subscribe-floating-button' );
	if ( button ) {
		// Capture, so the event is queued before the Subscribe block opens its form or leaves the page.
		button.addEventListener(
			'click',
			event => event.target.closest( 'button, a' ) && formRules.recordClicked(),
			true
		);

		// The Subscribe block fires this once it has opened the subscribe step for the entered email.
		button
			.querySelector( 'form' )
			?.addEventListener( 'subscription-modal-loaded', () => formRules.recordSubscribed() );
	}
} )();
