/**
 * Browser side of the subscribe forms that show by themselves.
 * Each form's data comes from Subscribe_Form_Rules::enqueue_script_data().
 */
( function () {
	const DAY_IN_MS = 24 * 60 * 60 * 1000;
	const WAIT_IN_MS = { day: DAY_IN_MS, week: 7 * DAY_IN_MS, month: 30 * DAY_IN_MS };

	// `source` matches the Subscribe block's `appSource`, which sign-ups are recorded under.
	const FORMS = {
		overlay: {
			storageKey: 'jetpack_post_subscribe_overlay_dismissed',
			source: 'subscribe-overlay',
		},
		modal: {
			storageKey: 'jetpack_post_subscribe_modal_dismissed',
			source: 'subscribe-modal',
		},
		// No storage key: it cannot be closed.
		floating_button: {
			source: 'subscribe-floating-button',
		},
	};

	let tracksLoading = false;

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
			// Blocked storage leaves the session cookie as the only note.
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
	 * Whether the comment subscribe prompt opens on this load, for the comment the cookie names.
	 *
	 * @return {boolean} Whether it opens.
	 */
	function commentPromptOpens() {
		const prefix = 'jetpack_comments_subscribe_prompt=';
		const cookie = document.cookie.split( ';' ).find( c => c.trim().startsWith( prefix ) );
		const id = cookie ? cookie.trim().slice( prefix.length ) : '';
		return /^\d+$/.test( id ) && window.location.hash === `#comment-${ id }`;
	}

	/**
	 * Whether another prompt, such as a share invitation, holds the pop-ups for this page view.
	 * The page sets `data-subscribe-popup-hold` on <html>, and removes it if that prompt does not open.
	 *
	 * @return {boolean} Whether they are held.
	 */
	function isHeld() {
		return document.documentElement.hasAttribute( 'data-subscribe-popup-hold' );
	}

	class SubscribeFormRules {
		/**
		 * @param {object}      data        - Data the form's PHP class printed.
		 * @param {string}      data.form   - Form key, e.g. `overlay`.
		 * @param {object}      data.rules  - `delay`, `scroll` and `dismiss_wait`.
		 * @param {object|null} data.tracks - Properties every event carries, or null when events are off.
		 * @param {number}      data.waitMs - Length of the `day` wait in ms, where a site filter changes it.
		 */
		constructor( { form, rules, tracks, waitMs } ) {
			this.form = form;
			this.rules = rules;
			this.tracks = tracks;
			this.waitMs = waitMs;
			this.storageKey = FORMS[ form ].storageKey;
			this.source = FORMS[ form ].source;
		}

		/**
		 * Whether the form was shown recently enough, or the comment prompt opens, to stay hidden.
		 *
		 * @return {boolean} Whether it should stay hidden.
		 */
		isWaiting() {
			if ( commentPromptOpens() ) {
				return true;
			}
			const wait = this.rules.dismiss_wait;
			const shown = 'session' === wait ? undefined : readStorage( this.storageKey );
			if ( shown === undefined ) {
				return hasCookie( this.storageKey );
			}
			if ( ! shown ) {
				return false;
			}
			const waitMs = 'day' === wait && undefined !== this.waitMs ? this.waitMs : WAIT_IN_MS[ wait ];
			return 'forever' === wait || Date.now() - Number( shown ) < ( waitMs || 0 );
		}

		/**
		 * Note in the browser that the form was shown now: a session cookie, and the time for the longer waits.
		 */
		markShown() {
			document.cookie = `${ this.storageKey }=true; path=/;`;
			writeStorage( this.storageKey, String( Date.now() ) );
		}

		/**
		 * Call `open` once, when the delay ends or the reader scrolls far enough, whichever comes first.
		 * A null `delay` or `scroll` switches that trigger off.
		 * When `open` returns false or the page holds the pop-ups, the scroll trigger stays armed.
		 *
		 * @param {Function} open   - Receives `delay` or `scroll`.
		 * @param {Element}  target - Element the scroll depth is measured on.
		 * @return {Function} Cancels the triggers.
		 */
		onTrigger( open, target = document.documentElement ) {
			const { delay, scroll } = this.rules;
			let fired = false;
			let timer;

			// How far through the scrollable distance the reader is, like the scrollbar shows.
			const hasScrolledFarEnough = ( isScrollEvent = false ) => {
				const rect = target.getBoundingClientRect();
				const scrollable = rect.height - window.innerHeight;
				if ( scrollable <= 0 ) {
					return 'modal' !== this.form || 0 === scroll || isScrollEvent;
				}
				return -rect.top >= ( scrollable * scroll ) / 100;
			};
			const onScroll = () => {
				window.requestAnimationFrame( () => hasScrolledFarEnough( true ) && fire( 'scroll' ) );
			};
			const cancel = () => {
				clearTimeout( timer );
				window.removeEventListener( 'scroll', onScroll );
			};
			const fire = trigger => {
				if ( ! fired && ! isHeld() && false !== open( trigger ) ) {
					fired = true;
					cancel();
				}
			};

			if ( 0 === delay ) {
				fire( 'delay' );
			} else if ( null !== delay ) {
				timer = setTimeout( () => fire( 'delay' ), delay * 1000 );
			}
			if ( ! fired && null !== scroll ) {
				if ( hasScrolledFarEnough() ) {
					fire( 'scroll' );
				}
				if ( ! fired ) {
					window.addEventListener( 'scroll', onScroll, { passive: true } );
				}
			}

			return cancel;
		}

		/**
		 * @param {string} trigger - `delay` or `scroll`.
		 */
		recordShown( trigger ) {
			this.recordEvent( 'jetpack_subscribe_form_shown', { trigger } );
		}

		/**
		 * @param {string} method - How the reader closed it, e.g. `close_button`.
		 */
		recordDismissed( method ) {
			this.recordEvent( 'jetpack_subscribe_form_dismissed', { method } );
		}

		recordClicked() {
			this.recordEvent( 'jetpack_subscribe_form_clicked', {} );
		}

		recordSubscribed() {
			this.recordEvent( 'jetpack_subscribe_form_subscribed', {} );
		}

		/**
		 * Record a Tracks event, where the site allows it. Logged-out readers get an anonymous ID from w.js.
		 *
		 * @param {string} name       - Event name.
		 * @param {object} properties - Event properties.
		 */
		recordEvent( name, properties ) {
			if ( ! this.tracks ) {
				return;
			}

			window._tkq = window._tkq || [];
			window._tkq.push( [
				'recordEvent',
				name,
				{ ...this.tracks, form: this.form, source: this.source, ...properties },
			] );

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
	}

	window.JetpackSubscribeFormRules = SubscribeFormRules;
} )();
