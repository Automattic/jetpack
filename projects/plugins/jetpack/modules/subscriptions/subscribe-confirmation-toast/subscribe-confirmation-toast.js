( function () {
	const AUTO_HIDE_MS = 5000;
	const DISMISS_FALLBACK_MS = 250;

	function hasConfirmedQueryParam() {
		try {
			const values = new URLSearchParams( window.location.search ).getAll( 'blogsub' );
			const lastValue = values.length ? values[ values.length - 1 ] : '';
			return lastValue.toLowerCase() === 'confirmed';
		} catch {
			return false;
		}
	}

	function cleanQueryParam() {
		try {
			const kept = window.location.search
				.slice( 1 )
				.split( '&' )
				.filter( function ( part ) {
					if ( ! part ) {
						return false;
					}
					const key = part.split( '=' )[ 0 ];
					try {
						return decodeURIComponent( key ) !== 'blogsub';
					} catch {
						return key !== 'blogsub';
					}
				} );
			const nextSearch = kept.length ? '?' + kept.join( '&' ) : '';
			const nextUrl = window.location.pathname + nextSearch + window.location.hash;
			window.history.replaceState( window.history.state, '', nextUrl );
		} catch {
			// Ignore environments where History API is restricted.
		}
	}

	function prefersReducedMotion() {
		return Boolean(
			window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
		);
	}

	function init() {
		const toast = document.querySelector( '.jetpack-subscribe-confirmation-toast' );
		if ( ! toast ) {
			return;
		}

		// Guard against page caches that ignore query strings and serve cached toast markup.
		if ( ! hasConfirmedQueryParam() ) {
			if ( toast.parentNode ) {
				toast.parentNode.removeChild( toast );
			}
			return;
		}

		cleanQueryParam();

		const button = toast.querySelector( '.jetpack-subscribe-confirmation-toast__button' );
		const liveRegion = toast.querySelector( '.jetpack-subscribe-confirmation-toast__live-region' );

		let fading = false;
		let isHovered = false;
		let isFocused = false;
		let remainingMs = AUTO_HIDE_MS;
		let timerStartedAt = 0;
		let autoHideTimer = null;
		let fallbackTimer = null;
		let announceTimer = null;

		function clearAutoHideTimer() {
			if ( autoHideTimer ) {
				clearTimeout( autoHideTimer );
				autoHideTimer = null;
			}
		}

		function removeToast() {
			clearAutoHideTimer();
			if ( fallbackTimer ) {
				clearTimeout( fallbackTimer );
				fallbackTimer = null;
			}
			if ( announceTimer ) {
				clearTimeout( announceTimer );
				announceTimer = null;
			}
			window.removeEventListener( 'keydown', onKeyDown );
			if ( toast.parentNode ) {
				toast.parentNode.removeChild( toast );
			}
		}

		function onTransitionEnd( event ) {
			if ( event.target === toast && event.propertyName === 'opacity' ) {
				removeToast();
			}
		}

		function dismiss( immediate ) {
			if ( immediate || prefersReducedMotion() ) {
				removeToast();
				return;
			}

			if ( fading ) {
				return;
			}
			fading = true;
			clearAutoHideTimer();
			toast.classList.add( 'is-dismissing' );
			toast.addEventListener( 'transitionend', onTransitionEnd );
			fallbackTimer = setTimeout( removeToast, DISMISS_FALLBACK_MS );
		}

		function startTimer() {
			if ( fading || isHovered || isFocused || autoHideTimer ) {
				return;
			}
			timerStartedAt = Date.now();
			autoHideTimer = setTimeout( function () {
				autoHideTimer = null;
				dismiss( false );
			}, remainingMs );
		}

		function pauseTimer() {
			if ( ! autoHideTimer ) {
				return;
			}
			clearAutoHideTimer();
			remainingMs = Math.max( 0, remainingMs - ( Date.now() - timerStartedAt ) );
		}

		function onKeyDown( event ) {
			if ( event.key === 'Escape' ) {
				dismiss( true );
			}
		}

		// Populate the live region after mount so screen readers announce the status message on load.
		if ( liveRegion && button ) {
			const message = button.textContent.trim();
			announceTimer = setTimeout( function () {
				announceTimer = null;
				liveRegion.textContent = message;
			}, 0 );
		}

		const interactiveTarget = button || toast;
		interactiveTarget.addEventListener( 'click', function () {
			dismiss( true );
		} );
		interactiveTarget.addEventListener( 'mouseenter', function () {
			isHovered = true;
			pauseTimer();
		} );
		interactiveTarget.addEventListener( 'mouseleave', function () {
			isHovered = false;
			startTimer();
		} );
		interactiveTarget.addEventListener( 'focusin', function () {
			isFocused = true;
			pauseTimer();
		} );
		interactiveTarget.addEventListener( 'focusout', function () {
			isFocused = false;
			startTimer();
		} );

		window.addEventListener( 'keydown', onKeyDown );
		startTimer();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init, { once: true } );
	} else {
		init();
	}
} )();
