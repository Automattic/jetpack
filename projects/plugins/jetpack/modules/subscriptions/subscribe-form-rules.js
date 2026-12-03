/**
 * Browser helpers shared by the subscribe forms that show by themselves.
 * The rules come from Subscribe_Form_Rules::enqueue_script_data().
 */
( function () {
	const DAY_IN_MS = 24 * 60 * 60 * 1000;
	const WAIT_IN_MS = { day: DAY_IN_MS, week: 7 * DAY_IN_MS, month: 30 * DAY_IN_MS };

	/**
	 * Read from localStorage.
	 *
	 * @param {string} key - Storage key.
	 * @return {string|null|undefined} The value, null when unset, undefined when storage is blocked.
	 */
	function readStorage( key ) {
		try {
			return window.localStorage.getItem( key );
		} catch {
			return undefined;
		}
	}

	/**
	 * Write to localStorage, where the browser allows it.
	 *
	 * @param {string} key   - Storage key.
	 * @param {string} value - Value.
	 */
	function writeStorage( key, value ) {
		try {
			window.localStorage.setItem( key, value );
		} catch {
			// Blocked storage leaves the session cookie as the only record.
		}
	}

	/**
	 * Whether the browser holds a cookie.
	 *
	 * @param {string} name - Cookie name.
	 * @return {boolean} Whether it is set.
	 */
	function hasCookie( name ) {
		return document.cookie.split( ';' ).some( cookie => cookie.trim().startsWith( name + '=' ) );
	}

	/**
	 * The record of when a form last opened, which keeps it away for the wait the creator chose.
	 *
	 * @param {string} name - Cookie and storage key.
	 * @param {string} wait - `session`, `day`, `week`, `month` or `forever`.
	 * @return {{isActive: Function, record: Function}} The record.
	 */
	function createDismissal( name, wait ) {
		return {
			isActive() {
				const opened = 'session' === wait ? undefined : readStorage( name );
				if ( opened === undefined ) {
					return hasCookie( name );
				}
				if ( ! opened ) {
					return false;
				}
				return 'forever' === wait || Date.now() - Number( opened ) < ( WAIT_IN_MS[ wait ] || 0 );
			},
			record() {
				document.cookie = `${ name }=true; path=/;`;
				writeStorage( name, String( Date.now() ) );
			},
		};
	}

	/**
	 * Call `open` once, when the delay ends or the reader scrolls far enough, whichever comes first.
	 *
	 * @param {object}      rules        - Form rules.
	 * @param {number|null} rules.delay  - Seconds before opening; null switches the timer off.
	 * @param {number|null} rules.scroll - Share of `target` scrolled past, in percent; null switches it off.
	 * @param {Function}    open         - Receives `delay` or `scroll`.
	 * @param {Element}     target       - Element the scroll depth is measured on.
	 * @return {Function} Cancels the triggers.
	 */
	function onTrigger( { delay, scroll }, open, target = document.documentElement ) {
		let fired = false;
		let timer;

		function hasScrolledFarEnough() {
			const rect = target.getBoundingClientRect();
			return window.innerHeight - rect.top >= ( rect.height * scroll ) / 100;
		}

		function onScroll() {
			window.requestAnimationFrame( () => hasScrolledFarEnough() && fire( 'scroll' ) );
		}

		function cancel() {
			clearTimeout( timer );
			window.removeEventListener( 'scroll', onScroll );
		}

		function fire( trigger ) {
			if ( ! fired ) {
				fired = true;
				cancel();
				open( trigger );
			}
		}

		if ( 0 === delay ) {
			fire( 'delay' );
		} else if ( null !== scroll && hasScrolledFarEnough() ) {
			fire( 'scroll' );
		} else {
			if ( null !== delay ) {
				timer = setTimeout( () => fire( 'delay' ), delay * 1000 );
			}
			if ( null !== scroll ) {
				window.addEventListener( 'scroll', onScroll, { passive: true } );
			}
		}

		return cancel;
	}

	let tracksLoading = false;

	/**
	 * Record a Tracks event for a reader, where the site allows it. Logged-out readers get an anonymous ID from w.js.
	 *
	 * @param {object|null} tracks     - Properties every event carries, or null when events are off.
	 * @param {string}      name       - Event name.
	 * @param {object}      properties - Event properties.
	 */
	function recordEvent( tracks, name, properties = {} ) {
		if ( ! tracks ) {
			return;
		}

		window._tkq = window._tkq || [];
		window._tkq.push( [ 'recordEvent', name, { ...tracks, ...properties } ] );

		// Fetched with the first event, as Verbum comments do, so pages where no form opens never load it.
		if ( ! tracksLoading ) {
			tracksLoading = true;
			if ( ! document.querySelector( 'script[src*="stats.wp.com/w.js"]' ) ) {
				const script = document.createElement( 'script' );
				script.src = 'https://stats.wp.com/w.js';
				script.async = true;
				document.head.appendChild( script );
			}
		}
	}

	window.JetpackSubscribeFormRules = { createDismissal, onTrigger, recordEvent };
} )();
