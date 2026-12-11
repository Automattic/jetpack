( function () {
	const AUTO_HIDE_MS = 5000;
	const DISMISS_FALLBACK_MS = 250;

	function cleanQueryParam() {
		try {
			const url = new URL( window.location.href );
			const blogsub = url.searchParams.get( 'blogsub' );
			if ( blogsub && blogsub.toLowerCase() === 'confirmed' ) {
				url.searchParams.delete( 'blogsub' );
				window.history.replaceState( window.history.state, '', url.toString() );
			}
		} catch {
			// Ignore environments where URL or History API is restricted.
		}
	}

	function init() {
		const toast = document.querySelector( '.jetpack-subscribe-confirmation-toast' );
		if ( ! toast ) {
			return;
		}

		cleanQueryParam();

		let fading = false;
		let autoHideTimer = null;
		let fallbackTimer = null;

		function removeToast() {
			if ( autoHideTimer ) {
				clearTimeout( autoHideTimer );
				autoHideTimer = null;
			}
			if ( fallbackTimer ) {
				clearTimeout( fallbackTimer );
				fallbackTimer = null;
			}
			window.removeEventListener( 'keydown', onKeyDown );
			if ( toast.parentNode ) {
				toast.parentNode.removeChild( toast );
			}
		}

		function dismiss( immediate ) {
			if ( immediate ) {
				removeToast();
				return;
			}

			if ( fading ) {
				return;
			}
			fading = true;
			toast.classList.add( 'is-dismissing' );
			toast.addEventListener( 'transitionend', removeToast, { once: true } );
			fallbackTimer = setTimeout( removeToast, DISMISS_FALLBACK_MS );
		}

		function onKeyDown( event ) {
			if ( event.key === 'Escape' ) {
				dismiss( true );
			}
		}

		const button = toast.querySelector( '.jetpack-subscribe-confirmation-toast__button' );
		if ( button ) {
			button.addEventListener( 'click', function () {
				dismiss( true );
			} );
		} else {
			toast.addEventListener( 'click', function () {
				dismiss( true );
			} );
		}

		window.addEventListener( 'keydown', onKeyDown );
		autoHideTimer = setTimeout( function () {
			dismiss( false );
		}, AUTO_HIDE_MS );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init, { once: true } );
	} else {
		init();
	}
} )();
