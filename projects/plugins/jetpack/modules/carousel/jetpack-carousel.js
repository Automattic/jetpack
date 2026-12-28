/* global wpcom, jetpackCarouselStrings, DocumentTouch */
/* eslint-disable no-shadow */

( function () {
	'use strict';
	var swiper;
	/////////////////////////////////////
	// Utility functions
	/////////////////////////////////////
	var util = ( function () {
		var noop = function () {};

		function texturize( text ) {
			// Ensure we get a string.
			text = text + '';
			text = text.replace( /'/g, '&#8217;' ).replace( /&#039;/g, '&#8217;' );
			text = text
				.replace( /"/g, '&#8221;' )
				.replace( /&#034;/g, '&#8221;' )
				.replace( /&quot;/g, '&#8221;' )
				.replace( /[\u201D]/g, '&#8221;' );
			// Untexturize allowed HTML tags params double-quotes.
			text = text.replace( /([\w]+)=&#[\d]+;(.+?)&#[\d]+;/g, '$1="$2"' );
			return text.trim();
		}

		function applyReplacements( text, replacements ) {
			if ( ! text ) {
				return;
			}
			if ( ! replacements ) {
				return text;
			}
			return text.replace( /{(\d+)}/g, function ( match, number ) {
				return typeof replacements[ number ] !== 'undefined' ? replacements[ number ] : match;
			} );
		}

		function getBackgroundImage( imgEl ) {
			var canvas = document.createElement( 'canvas' ),
				context = canvas.getContext && canvas.getContext( '2d' );

			if ( ! imgEl ) {
				return;
			}

			context.filter = 'blur(20px) ';
			context.drawImage( imgEl, 0, 0 );
			var url = canvas.toDataURL( 'image/png' );
			canvas = null; // eslint-disable-line no-useless-assignment -- Verify this isn't needed to free memory or something.

			return url;
		}

		return {
			noop: noop,
			texturize: texturize,
			applyReplacements: applyReplacements,
			getBackgroundImage: getBackgroundImage,
		};
	} )();

	/////////////////////////////////////
	// DOM-related utility functions
	/////////////////////////////////////
	var domUtil = ( function () {
		// Helper matches function (not a polyfill), compatible with IE 11.
		function matches( el, sel ) {
			if ( Element.prototype.matches ) {
				return el.matches( sel );
			}

			if ( Element.prototype.msMatchesSelector ) {
				return el.msMatchesSelector( sel );
			}
		}

		// Helper closest parent node function (not a polyfill) based on
		// https://developer.mozilla.org/en-US/docs/Web/API/Element/closest#Polyfill
		function closest( el, sel ) {
			if ( el.closest ) {
				return el.closest( sel );
			}

			var current = el;

			do {
				if ( matches( current, sel ) ) {
					return current;
				}
				current = current.parentElement || current.parentNode;
			} while ( current !== null && current.nodeType === 1 );

			return null;
		}

		function hide( el ) {
			if ( el ) {
				el.style.display = 'none';
			}
		}

		function show( el ) {
			if ( el ) {
				// Everything we show and hide in Carousel is currently a block,
				// so we can make this really straightforward.
				el.style.display = 'block';
			}
		}

		/**
		 * CSS-transition fade (compositor). Duration + reduced-motion live in the
		 * `.jp-carousel-fade` rule. A timer drives the finish, not `transitionend` -- that
		 * event is skipped in background tabs / `transition: none` / zero duration, so the
		 * timer is the reliable single source. `callback` fires once, after the fade.
		 */
		function fade( el, start, end, callback ) {
			if ( ! el ) {
				return callback();
			}

			// A fade already running on this element must not deliver its callback any more.
			if ( el.jpCarouselCancelFade ) {
				el.jpCarouselCancelFade();
			}

			// Set + commit the start state before attaching the transition, or the fade is swallowed.
			el.classList.remove( 'jp-carousel-fade' );
			el.style.removeProperty( 'display' );
			el.style.opacity = start;
			el.style.pointerEvents = 'none';

			// Commit the starting opacity, otherwise the browser has nothing to animate from.
			void el.offsetWidth;

			el.classList.add( 'jp-carousel-fade' );
			el.style.opacity = end;

			// Read the duration back from the stylesheet so the timer always outlives the transition.
			var duration = parseFloat( getComputedStyle( el ).transitionDuration ) * 1000 || 0;

			var timer = setTimeout( function () {
				el.jpCarouselCancelFade = null;
				el.style.removeProperty( 'pointer-events' );
				callback();
			}, duration + 50 );

			el.jpCarouselCancelFade = function () {
				clearTimeout( timer );
				el.jpCarouselCancelFade = null;
			};
		}

		function fadeIn( el, callback ) {
			callback = callback || util.noop;
			fade( el, 0, 1, callback );
		}

		function fadeOut( el, callback ) {
			callback = callback || util.noop;
			fade( el, 1, 0, function () {
				if ( el ) {
					el.style.display = 'none';
				}
				callback();
			} );
		}

		function emitEvent( el, type, detail ) {
			var e;
			try {
				e = new CustomEvent( type, {
					bubbles: true,
					cancelable: true,
					detail: detail || null,
				} );
			} catch {
				e = document.createEvent( 'CustomEvent' );
				e.initCustomEvent( type, true, true, detail || null );
			}
			el.dispatchEvent( e );
		}

		// From: https://easings.net/#easeInOutQuad
		function easeInOutQuad( num ) {
			return num < 0.5 ? 2 * num * num : 1 - Math.pow( -2 * num + 2, 2 ) / 2;
		}

		function getFooterClearance( container ) {
			var footer = container.querySelector( '.jp-carousel-info-footer' );
			var infoArea = container.querySelector( '.jp-carousel-info-extra' );
			var contentArea = container.querySelector( '.jp-carousel-info-content-wrapper' );

			if ( footer && infoArea && contentArea ) {
				var styles = window.getComputedStyle( infoArea );
				var padding = parseInt( styles.paddingTop, 10 ) + parseInt( styles.paddingBottom, 10 );
				padding = isNaN( padding ) ? 0 : padding;
				return contentArea.offsetHeight + footer.offsetHeight + padding;
			}
			return 0;
		}

		function isTouch() {
			return (
				'ontouchstart' in window || ( window.DocumentTouch && document instanceof DocumentTouch )
			);
		}

		function prefersReducedMotion() {
			return (
				!! window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
			);
		}

		function scrollToElement( el, container, callback ) {
			if ( ! el || ! container ) {
				if ( callback ) {
					return callback();
				}
				return;
			}

			// For iOS Safari compatibility, use JS to set the minimum height.
			var infoArea = container.querySelector( '.jp-carousel-info-extra' );
			if ( infoArea ) {
				// 64px is the same height as `.jp-carousel-info-footer` in the CSS.
				infoArea.style.minHeight = window.innerHeight - 64 + 'px';
			}

			var isScrolling = true;
			var startTime = Date.now();
			var duration = 300;
			var originalPosition = container.scrollTop;
			var targetPosition = Math.max(
				0,
				el.offsetTop - Math.max( 0, window.innerHeight - getFooterClearance( container ) )
			);
			var distance = targetPosition - container.scrollTop;
			distance = Math.min( distance, container.scrollHeight - window.innerHeight );

			function stopScroll() {
				isScrolling = false;
			}

			function runScroll() {
				var now = Date.now();
				var progress = easeInOutQuad( ( now - startTime ) / duration );

				progress = progress > 1 ? 1 : progress;
				var newVal = progress * distance;
				container.scrollTop = originalPosition + newVal;

				if ( now <= startTime + duration && isScrolling ) {
					return requestAnimationFrame( runScroll );
				}
				if ( callback ) {
					callback();
				}
				if ( infoArea ) {
					infoArea.style.minHeight = '';
				}
				isScrolling = false;
				container.removeEventListener( 'wheel', stopScroll );
			}

			// Allow scroll to be cancelled by user interaction.
			container.addEventListener( 'wheel', stopScroll );
			runScroll();
		}

		function getJSONAttribute( el, attr ) {
			if ( ! el || ! el.hasAttribute( attr ) ) {
				return undefined;
			}

			try {
				return JSON.parse( el.getAttribute( attr ) );
			} catch {
				return undefined;
			}
		}

		function convertToPlainText( html ) {
			var dummy = document.createElement( 'div' );
			dummy.textContent = html;
			return dummy.innerHTML;
		}

		function stripHTML( text ) {
			var tmp = document.createElement( 'div' );
			tmp.innerHTML = text.replace( /<[^>]*>?/gm, '' );
			return tmp.textContent;
		}

		// Formatting a caption or description may keep. Other tags are unwrapped to their text.
		var allowedTags = [
			'A',
			'ABBR',
			'B',
			'BDI',
			'BDO',
			'BLOCKQUOTE',
			'BR',
			'CITE',
			'CODE',
			'DEL',
			'EM',
			'I',
			'INS',
			'KBD',
			'LI',
			'MARK',
			'OL',
			'P',
			'Q',
			'S',
			'SMALL',
			'SPAN',
			'STRONG',
			'SUB',
			'SUP',
			'U',
			'UL',
		];
		var droppedTags = [ 'SCRIPT', 'STYLE', 'TEMPLATE' ];
		var allowedAttributes = [ 'class', 'title', 'rel', 'target', 'lang', 'dir' ];

		function isSafeUrl( url ) {
			var link = document.createElement( 'a' );
			link.href = url;
			return [ 'http:', 'https:', 'mailto:' ].indexOf( link.protocol ) !== -1;
		}

		function copyAllowedNodes( source ) {
			var fragment = document.createDocumentFragment();

			Array.prototype.forEach.call( source.childNodes, function ( node ) {
				if ( node.nodeType === Node.TEXT_NODE ) {
					fragment.appendChild( document.createTextNode( node.nodeValue ) );
					return;
				}
				if ( node.nodeType !== Node.ELEMENT_NODE || droppedTags.indexOf( node.tagName ) !== -1 ) {
					return;
				}
				if ( allowedTags.indexOf( node.tagName ) === -1 ) {
					fragment.appendChild( copyAllowedNodes( node ) );
					return;
				}

				var el = document.createElement( node.tagName );
				allowedAttributes.forEach( function ( name ) {
					if ( node.hasAttribute( name ) ) {
						el.setAttribute( name, node.getAttribute( name ) );
					}
				} );
				// The editor's text colour format sets these inline; read back through the CSS parser.
				if ( node.tagName === 'MARK' || node.tagName === 'SPAN' ) {
					el.style.color = node.style.color;
					el.style.backgroundColor = node.style.backgroundColor;
				}
				if (
					node.tagName === 'A' &&
					node.hasAttribute( 'href' ) &&
					isSafeUrl( node.getAttribute( 'href' ) )
				) {
					el.setAttribute( 'href', node.getAttribute( 'href' ) );
				}
				el.appendChild( copyAllowedNodes( node ) );
				fragment.appendChild( el );
			} );

			return fragment;
		}

		// Caption and description HTML comes from post authors, so only allowed formatting gets through.
		function setSanitizedHTML( el, html ) {
			// An inert document: nothing in it loads or runs while it is parsed.
			var inert = document.implementation.createHTMLDocument( '' );
			inert.body.innerHTML = html;
			el.textContent = '';
			el.appendChild( copyAllowedNodes( inert.body ) );
		}

		return {
			closest: closest,
			matches: matches,
			hide: hide,
			show: show,
			fadeIn: fadeIn,
			fadeOut: fadeOut,
			scrollToElement: scrollToElement,
			getJSONAttribute: getJSONAttribute,
			convertToPlainText: convertToPlainText,
			stripHTML: stripHTML,
			setSanitizedHTML: setSanitizedHTML,
			emitEvent: emitEvent,
			isTouch: isTouch,
			prefersReducedMotion: prefersReducedMotion,
		};
	} )();

	/////////////////////////////////////
	// Carousel implementation
	/////////////////////////////////////
	function init() {
		var commentInterval;
		// Rendered comments per attachment, kept for the lifetime of one overlay session.
		var commentsCache = {};
		// Attachment IDs with a comments request in flight, to prevent overlapping fetches.
		var commentsFetching = {};
		// Comments the server returns per page; mirrors the `number` arg in get_attachment_comments().
		var COMMENTS_PER_PAGE = 10;
		var screenPadding;
		var originalOverflow;
		var originalHOverflow;
		var scrollPos;

		var lastKnownLocationHash = '';
		var isUserTyping = false;

		var gallerySelector =
			'div.gallery, div.tiled-gallery, ul.wp-block-gallery, ul.blocks-gallery-grid, ' +
			'figure.wp-block-gallery.has-nested-images, div.wp-block-jetpack-tiled-gallery, a.single-image-gallery';

		// Selector for items within a gallery or tiled gallery.
		var galleryItemSelector =
			'.gallery-item, .tiled-gallery-item, .blocks-gallery-item, ' + ' .tiled-gallery__item';

		// Selector for all items including single images.
		var itemSelector = galleryItemSelector + ', .wp-block-image';

		var carousel = {};

		var stat =
			typeof wpcom !== 'undefined' && wpcom.carousel && wpcom.carousel.stat
				? wpcom.carousel.stat
				: util.noop;

		var pageview =
			typeof wpcom !== 'undefined' && wpcom.carousel && wpcom.carousel.pageview
				? wpcom.carousel.pageview
				: util.noop;

		function handleKeyboardEvent( e ) {
			if ( ! isUserTyping ) {
				switch ( e.which ) {
					case 38: // up
						e.preventDefault();
						carousel.overlay.scrollTop -= 100;
						break;
					case 40: // down
						e.preventDefault();
						carousel.overlay.scrollTop += 100;
						break;
					case 39: // right
						e.preventDefault();
						swiper.slideNext();
						break;
					case 37: // left
					case 8: // backspace
						e.preventDefault();
						swiper.slidePrev();
						break;
					case 27: // escape
						e.preventDefault();
						closeCarousel();
						break;
					default:
						break;
				}
			}
		}

		function disableKeyboardNavigation() {
			isUserTyping = true;
		}

		function enableKeyboardNavigation() {
			isUserTyping = false;
		}

		function calculatePadding() {
			var baseScreenPadding = 110;
			screenPadding = baseScreenPadding;

			if ( window.innerWidth <= 760 ) {
				screenPadding = Math.round( ( window.innerWidth / 760 ) * baseScreenPadding );

				if ( screenPadding < 40 && domUtil.isTouch() ) {
					screenPadding = 0;
				}
			}
		}

		function makeGalleryImageAccessible( img ) {
			img.role = 'button';
			img.tabIndex = 0;
			img.ariaLabel = jetpackCarouselStrings.image_label;
		}

		function initializeCarousel() {
			if ( ! carousel.overlay ) {
				carousel.overlay = document.querySelector( '.jp-carousel-overlay' );
				carousel.container = carousel.overlay.querySelector( '.jp-carousel-wrap' );
				carousel.gallery = carousel.container.querySelector( '.jp-carousel' );
				carousel.info = carousel.overlay.querySelector( '.jp-carousel-info' );
				carousel.caption = carousel.info.querySelector( '.jp-carousel-caption' );
				carousel.commentField = carousel.overlay.querySelector(
					'#jp-carousel-comment-form-comment-field'
				);
				carousel.emailField = carousel.overlay.querySelector(
					'#jp-carousel-comment-form-email-field'
				);
				carousel.authorField = carousel.overlay.querySelector(
					'#jp-carousel-comment-form-author-field'
				);
				carousel.urlField = carousel.overlay.querySelector( '#jp-carousel-comment-form-url-field' );

				calculatePadding();

				[
					carousel.commentField,
					carousel.emailField,
					carousel.authorField,
					carousel.urlField,
				].forEach( function ( field ) {
					if ( field ) {
						field.addEventListener( 'focus', disableKeyboardNavigation );
						field.addEventListener( 'blur', enableKeyboardNavigation );
					}
				} );

				carousel.overlay.addEventListener( 'click', function ( e ) {
					var target = e.target;
					var isTargetCloseHint = !! domUtil.closest( target, '.jp-carousel-close-hint' );
					var isSmallScreen = !! window.matchMedia( '(max-device-width: 760px)' ).matches;
					if ( target === carousel.overlay ) {
						if ( ! isSmallScreen ) {
							closeCarousel();
						}
					} else if ( isTargetCloseHint ) {
						closeCarousel();
					} else if ( target.classList.contains( 'jp-carousel-image-download' ) ) {
						stat( 'download_original_click' );
					} else if ( target.classList.contains( 'jp-carousel-comment-login' ) ) {
						handleCommentLoginClick( e );
					} else if ( domUtil.closest( target, '#jp-carousel-comment-form-container' ) ) {
						handleCommentFormClick( e );
					} else if (
						domUtil.closest( target, '.jp-carousel-photo-icons-container' ) ||
						target.classList.contains( 'jp-carousel-photo-title' )
					) {
						handleFooterElementClick( e );
					}
				} );

				window.addEventListener( 'keydown', handleKeyboardEvent );

				carousel.overlay.addEventListener( 'jp_carousel.afterOpen', function () {
					enableKeyboardNavigation();

					// Don't show navigation if there's only one image.
					if ( carousel.slides.length <= 1 ) {
						return;
					}
					// Show dot pagination if slide count is <= 5, otherwise show n/total.
					if ( carousel.slides.length <= 5 ) {
						domUtil.show( carousel.info.querySelector( '.jp-swiper-pagination' ) );
					} else {
						domUtil.show( carousel.info.querySelector( '.jp-carousel-pagination' ) );
					}
				} );

				carousel.overlay.addEventListener( 'jp_carousel.beforeClose', function () {
					disableKeyboardNavigation();

					// Fixes some themes where closing carousel brings view back to top.
					document.documentElement.style.removeProperty( 'height' );

					// If we disable the swiper (because there's only one image)
					// we have to re-enable it here again as Swiper doesn't, for some reason,
					// show the navigation buttons again after reinitialization.
					if ( swiper ) {
						swiper.enable();
					}

					// Hide pagination.
					domUtil.hide( carousel.info.querySelector( '.jp-swiper-pagination' ) );
					domUtil.hide( carousel.info.querySelector( '.jp-carousel-pagination' ) );
				} );

				carousel.overlay.addEventListener( 'jp_carousel.afterClose', function () {
					// don't force the browser back when the carousel closes.
					if ( window.history.pushState ) {
						history.pushState(
							'',
							document.title,
							window.location.pathname + window.location.search
						);
					} else {
						window.location.href = '';
					}
					lastKnownLocationHash = '';
					carousel.isOpen = false;
				} );

				// Prevent native browser zooming
				carousel.overlay.addEventListener( 'touchstart', function ( e ) {
					if ( e.touches.length > 1 ) {
						e.preventDefault();
					}
				} );
			}
		}

		function handleCommentLoginClick() {
			var slide = carousel.currentSlide;
			var attachmentId = slide ? slide.attrs.attachmentId : '0';

			window.location.href = jetpackCarouselStrings.login_url + '%23jp-carousel-' + attachmentId;
		}

		function updatePostResults( msg, isSuccess ) {
			var results = carousel.overlay.querySelector( '#jp-carousel-comment-post-results' );
			var elClass = 'jp-carousel-comment-post-' + ( isSuccess ? 'success' : 'error' );
			results.innerHTML = '<span class="' + elClass + '">' + msg + '</span>';
			domUtil.hide( carousel.overlay.querySelector( '#jp-carousel-comment-form-spinner' ) );
			carousel.overlay
				.querySelector( '#jp-carousel-comment-form' )
				.classList.remove( 'jp-carousel-is-disabled' );
			domUtil.show( results );
		}

		function handleCommentFormClick( e ) {
			var target = e.target;
			var data = domUtil.getJSONAttribute( carousel.container, 'data-carousel-extra' ) || {};
			var attachmentId = carousel.currentSlide.attrs.attachmentId;

			var wrapper = document.querySelector( '#jp-carousel-comment-form-submit-and-info-wrapper' );
			var spinner = document.querySelector( '#jp-carousel-comment-form-spinner' );
			// eslint-disable-next-line @wordpress/no-unused-vars-before-return
			var submit = document.querySelector( '#jp-carousel-comment-form-button-submit' );
			var form = document.querySelector( '#jp-carousel-comment-form' );

			if (
				carousel.commentField &&
				carousel.commentField.getAttribute( 'id' ) === target.getAttribute( 'id' )
			) {
				// For first page load
				disableKeyboardNavigation();
				domUtil.show( wrapper );
			} else if ( domUtil.matches( target, 'input[type="submit"]' ) ) {
				e.preventDefault();
				e.stopPropagation();

				domUtil.show( spinner );
				form.classList.add( 'jp-carousel-is-disabled' );

				var ajaxData = {
					action: 'post_attachment_comment',
					nonce: jetpackCarouselStrings.nonce,
					blog_id: data.blog_id,
					id: attachmentId,
					comment: carousel.commentField.value,
				};

				if ( ! ajaxData.comment.length ) {
					updatePostResults( jetpackCarouselStrings.no_comment_text, false );
					return;
				}

				if ( Number( jetpackCarouselStrings.is_logged_in ) !== 1 ) {
					ajaxData.email = carousel.emailField.value;
					ajaxData.author = carousel.authorField.value;
					ajaxData.url = carousel.urlField.value;

					if ( Number( jetpackCarouselStrings.require_name_email ) === 1 ) {
						if ( ! ajaxData.email.length || ! ajaxData.email.match( '@' ) ) {
							updatePostResults( jetpackCarouselStrings.no_comment_email, false );
							return;
						} else if ( ! ajaxData.author.length ) {
							updatePostResults( jetpackCarouselStrings.no_comment_author, false );
							return;
						}
					}
				}

				var xhr = new XMLHttpRequest();
				xhr.open( 'POST', jetpackCarouselStrings.ajaxurl, true );
				xhr.setRequestHeader( 'X-Requested-With', 'XMLHttpRequest' );
				xhr.setRequestHeader( 'Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8' );

				xhr.onreadystatechange = function () {
					if (
						this.readyState === XMLHttpRequest.DONE &&
						this.status >= 200 &&
						this.status < 300
					) {
						var response;
						try {
							response = JSON.parse( this.response );
						} catch {
							updatePostResults( jetpackCarouselStrings.comment_post_error, false );
							return;
						}
						if ( response.comment_status === 'approved' ) {
							updatePostResults( jetpackCarouselStrings.comment_approved, true );
							/*
							Reflect the new comment in the badge total straight away. The refetch
							below only returns the first page, so on attachments with a full page
							of comments it cannot see the increment on its own. Bump the slide the
							comment was posted to -- captured as `attachmentId` -- not whichever
							slide happens to be current when this async response lands.
							*/
							var postedSlide = getSlideByAttachmentId( attachmentId );
							if ( postedSlide ) {
								postedSlide.attrs.commentsCount =
									( parseInt( postedSlide.attrs.commentsCount, 10 ) || 0 ) + 1;
							}
						} else if ( response.comment_status === 'unapproved' ) {
							updatePostResults( jetpackCarouselStrings.comment_unapproved, true );
						} else {
							// 'deleted', 'spam', false
							updatePostResults( jetpackCarouselStrings.comment_post_error, false );
						}
						clearCommentTextAreaValue();
						// The new comment invalidates whatever we cached for this attachment.
						delete commentsCache[ attachmentId ];
						// Force past the in-flight guard so a still-pending first page can't
						// suppress this refresh.
						fetchComments( attachmentId, undefined, true );
						submit.value = jetpackCarouselStrings.post_comment;
						domUtil.hide( spinner );
						form.classList.remove( 'jp-carousel-is-disabled' );
					} else {
						// TODO: Add error handling and display here
						updatePostResults( jetpackCarouselStrings.comment_post_error, false );
					}
				};

				var params = [];
				for ( var item in ajaxData ) {
					if ( item ) {
						// Encode each form element into a URI-compatible string.
						var encoded = encodeURIComponent( item ) + '=' + encodeURIComponent( ajaxData[ item ] );
						// In x-www-form-urlencoded, spaces should be `+`, not `%20`.
						params.push( encoded.replace( /%20/g, '+' ) );
					}
				}
				var encodedData = params.join( '&' );

				xhr.send( encodedData );
			}
		}

		/**
		 * Handles clicks to icons and other action elements in the icon container.
		 * @param {MouseEvent|TouchEvent|KeyBoardEvent} Event object.
		 */
		function handleFooterElementClick( e ) {
			e.preventDefault();

			var target = e.target;
			var extraInfoContainer = carousel.info.querySelector( '.jp-carousel-info-extra' );
			var photoMetaContainer = carousel.info.querySelector( '.jp-carousel-image-meta' );
			var commentsContainer = carousel.info.querySelector( '.jp-carousel-comments-wrapper' );
			var infoIcon = carousel.info.querySelector( '.jp-carousel-icon-info' );
			var commentsIcon = carousel.info.querySelector( '.jp-carousel-icon-comments' );

			function handleInfoToggle() {
				if ( commentsIcon ) {
					commentsIcon.classList.remove( 'jp-carousel-selected' );
				}
				infoIcon.classList.toggle( 'jp-carousel-selected' );

				if ( commentsContainer ) {
					commentsContainer.classList.remove( 'jp-carousel-show' );
				}
				if ( photoMetaContainer ) {
					photoMetaContainer.classList.toggle( 'jp-carousel-show' );
					if ( photoMetaContainer.classList.contains( 'jp-carousel-show' ) ) {
						extraInfoContainer.classList.add( 'jp-carousel-show' );
					} else {
						extraInfoContainer.classList.remove( 'jp-carousel-show' );
					}
				}
			}

			function handleCommentToggle() {
				if ( infoIcon ) {
					infoIcon.classList.remove( 'jp-carousel-selected' );
				}
				commentsIcon.classList.toggle( 'jp-carousel-selected' );

				if ( photoMetaContainer ) {
					photoMetaContainer.classList.remove( 'jp-carousel-show' );
				}
				if ( commentsContainer ) {
					commentsContainer.classList.toggle( 'jp-carousel-show' );
					if ( commentsContainer.classList.contains( 'jp-carousel-show' ) ) {
						extraInfoContainer.classList.add( 'jp-carousel-show' );
						// The panel is only now on screen, so this is when the comments are worth fetching.
						var current = carousel.currentSlide;
						if ( current ) {
							var currentCache = commentsCache[ current.attrs.attachmentId ];
							if ( ! currentCache ) {
								fetchComments( current.attrs.attachmentId );
							} else if ( currentCache.hasMore ) {
								// Cached page is already shown; re-arm paging for the rest.
								scheduleNextCommentsPage( current.attrs.attachmentId, currentCache.nextOffset );
							}
						}
					} else {
						extraInfoContainer.classList.remove( 'jp-carousel-show' );
					}
				}
			}

			if (
				domUtil.closest( target, '.jp-carousel-icon-info' ) ||
				target.classList.contains( 'jp-carousel-photo-title' )
			) {
				if ( photoMetaContainer && photoMetaContainer.classList.contains( 'jp-carousel-show' ) ) {
					domUtil.scrollToElement( carousel.overlay, carousel.overlay, handleInfoToggle );
				} else {
					handleInfoToggle();
					domUtil.scrollToElement( carousel.info, carousel.overlay );
				}
			}

			if ( domUtil.closest( target, '.jp-carousel-icon-comments' ) ) {
				if ( commentsContainer && commentsContainer.classList.contains( 'jp-carousel-show' ) ) {
					domUtil.scrollToElement( carousel.overlay, carousel.overlay, handleCommentToggle );
				} else {
					handleCommentToggle();
					domUtil.scrollToElement( carousel.info, carousel.overlay );
				}
			}
		}

		function processSingleImageGallery() {
			var images = document.querySelectorAll( 'a img[data-attachment-id]' );
			Array.prototype.forEach.call( images, function ( image ) {
				var link = image.parentElement;
				var container = link.parentElement;

				// Skip if image was already added to gallery by shortcode.
				if ( container.classList.contains( 'gallery-icon' ) ) {
					return;
				}

				// Skip if image is part of a gallery.
				if ( domUtil.closest( container, galleryItemSelector ) ) {
					return;
				}

				// Skip if the parent is not actually a link.
				if ( ! link.hasAttribute( 'href' ) ) {
					return;
				}

				var valid = false;

				// If link points to 'Media File' (ignoring GET parameters) and flag is set, allow it.
				if (
					link.getAttribute( 'href' ).split( '?' )[ 0 ] ===
						image.getAttribute( 'data-orig-file' ).split( '?' )[ 0 ] &&
					Number( jetpackCarouselStrings.single_image_gallery_media_file ) === 1
				) {
					valid = true;
				}

				// If link points to 'Attachment Page', allow it.
				if ( link.getAttribute( 'href' ) === image.getAttribute( 'data-permalink' ) ) {
					valid = true;
				}

				// Links to 'Custom URL' or 'Media File' when flag is not set are not valid.
				if ( ! valid ) {
					return;
				}

				makeGalleryImageAccessible( image );

				// Make this node a gallery recognizable by event listener above.
				link.classList.add( 'single-image-gallery' );
				// blog_id is needed to allow posting comments to correct blog.
				link.setAttribute(
					'data-carousel-extra',
					JSON.stringify( {
						blog_id: Number( jetpackCarouselStrings.blog_id ),
					} )
				);
			} );
		}

		function testForData( el ) {
			return !! ( el && el.getAttribute( 'data-carousel-extra' ) );
		}

		function openOrSelectSlide( gal, index ) {
			if ( ! carousel.isOpen ) {
				// The `open` method selects the correct slide during the initialization.
				loadSwiper( gal, { startIndex: index } );
			} else {
				selectSlideAtIndex( index );
				// We have to force swiper to slide to the index onHasChange.
				swiper.slideToLoop( index );
			}
		}

		function getSlideByAttachmentId( attachmentId ) {
			for ( var i = 0; i < carousel.slides.length; i++ ) {
				if ( carousel.slides[ i ].attrs.attachmentId === attachmentId ) {
					return carousel.slides[ i ];
				}
			}
			return null;
		}

		function selectSlideAtIndex( index ) {
			if ( ! index || index < 0 || index > carousel.slides.length ) {
				index = 0;
			}
			carousel.currentSlide = carousel.slides[ index ];

			var current = carousel.currentSlide;
			var attachmentId = current.attrs.attachmentId;

			// Load current image immediately
			loadFullImage( carousel.slides[ index ] );

			// Preload adjacent images in background
			preloadAdjacentImages( index );

			if (
				Number( jetpackCarouselStrings.display_background_image ) === 1 &&
				! carousel.slides[ index ].backgroundImage
			) {
				loadBackgroundImage( carousel.slides[ index ] );
			}

			domUtil.hide( carousel.caption );
			updateTitleCaptionAndDesc( {
				caption: current.attrs.caption,
				title: current.attrs.title,
				desc: current.attrs.desc,
			} );

			var imageMeta = carousel.slides[ index ].attrs.imageMeta;
			updateExif( imageMeta );
			updateFullSizeLink( current );

			if ( Number( jetpackCarouselStrings.display_comments ) === 1 ) {
				testCommentsOpened( carousel.slides[ index ].attrs.commentsOpened );
				showCommentsForSlide( current );
				domUtil.hide( carousel.info.querySelector( '#jp-carousel-comment-post-results' ) );
			}

			// Update pagination in footer.
			var pagination = carousel.info.querySelector( '.jp-carousel-pagination' );
			if ( pagination && carousel.slides.length > 5 ) {
				var currentPage = index + 1;
				pagination.innerHTML = '<span>' + currentPage + ' / ' + carousel.slides.length + '</span>';
			}

			// Record pageview in WP Stats, for each new image loaded full-screen.
			if ( jetpackCarouselStrings.stats && carousel.isOpen ) {
				new Image().src =
					document.location.protocol +
					'//pixel.wp.com/g.gif?' +
					jetpackCarouselStrings.stats +
					'&post=' +
					encodeURIComponent( attachmentId ) +
					'&rand=' +
					Math.random();
			}

			if ( carousel.isOpen ) {
				pageview( attachmentId );
			}

			lastKnownLocationHash = '#jp-carousel-' + attachmentId;
			window.location.hash = lastKnownLocationHash;
		}

		function restoreScroll() {
			window.scrollTo( window.scrollX || window.pageXOffset || 0, scrollPos || 0 );
		}

		function closeCarousel() {
			// Make sure to let the page scroll again.
			document.body.style.overflow = originalOverflow;
			document.documentElement.style.overflow = originalHOverflow;
			clearCommentTextAreaValue();

			disableKeyboardNavigation();

			domUtil.emitEvent( carousel.overlay, 'jp_carousel.beforeClose' );
			restoreScroll();
			carousel.isOpen = false;
			swiper.destroy();
			// Clear slide data for DOM garbage collection.
			carousel.slides = [];
			commentsCache = {};
			commentsFetching = {};
			carousel.currentSlide = undefined;
			carousel.gallery.innerHTML = '';

			domUtil.fadeOut( carousel.overlay, function () {
				domUtil.emitEvent( carousel.overlay, 'jp_carousel.afterClose' );
			} );
		}

		function calculateMaxSlideDimensions() {
			return {
				width: window.innerWidth,
				height: window.innerHeight - 64, //subtract height of bottom info bar,
			};
		}

		function sanitizePhotonUrl( url ) {
			var urlObj;
			try {
				urlObj = new URL( url );
				// eslint-disable-next-line no-unused-vars
			} catch ( e ) {
				return url;
			}

			var whitelistedPhotonArgs = [
				'quality',
				'ssl',
				'filter',
				'brightness',
				'contrast',
				'colorize',
				'smooth',
			];

			// Get all search params
			var searchParams = Array.from( urlObj.searchParams.entries() );

			// Clear all existing params
			urlObj.search = '';

			// Only add back whitelisted params
			searchParams.forEach( ( [ key, value ] ) => {
				if ( whitelistedPhotonArgs.includes( key ) ) {
					urlObj.searchParams.append( key, value );
				}
			} );

			return urlObj;
		}

		function selectBestImageUrl( args ) {
			if ( typeof args !== 'object' ) {
				args = {};
			}

			if ( typeof args.origFile === 'undefined' ) {
				return '';
			}

			if ( typeof args.origWidth === 'undefined' || typeof args.maxWidth === 'undefined' ) {
				return args.origFile;
			}

			// When there's no large file to fall back on (e.g. images that weren't enriched with
			// Jetpack's data-large-file attribute), use the original file. A missing attribute is
			// read as an empty string, so we can't only guard against `undefined` here: otherwise a
			// narrow (portrait, mobile) viewport would return that empty string as the image source,
			// leaving the carousel with a blank slide.
			if ( ! args.largeFile ) {
				return args.origFile;
			}

			// Check if the image is being served by Photon (using a regular expression on the hostname).

			var imageLinkParser = document.createElement( 'a' );
			imageLinkParser.href = args.largeFile;

			var isPhotonUrl = /^i[0-2]\.wp\.com$/i.test( imageLinkParser.hostname );

			var largeSizeParts = getImageSizeParts( args.largeFile, args.origWidth, isPhotonUrl );

			var largeWidth = parseInt( largeSizeParts[ 0 ], 10 );
			var largeHeight = parseInt( largeSizeParts[ 1 ], 10 );

			args.origMaxWidth = args.maxWidth;
			args.origMaxHeight = args.maxHeight;

			// Give devices with a higher devicePixelRatio higher-res images (Retina display = 2, Android phones = 1.5, etc)
			if ( typeof window.devicePixelRatio !== 'undefined' && window.devicePixelRatio > 1 ) {
				args.maxWidth = args.maxWidth * window.devicePixelRatio;
				args.maxHeight = args.maxHeight * window.devicePixelRatio;
			}

			/*
			`maxWidth`/`maxHeight` now describe the device resolution. Anything beyond that is
			headroom for zooming, so only the zoom request asks for it. The multiplier is folded
			in here -- ahead of the size checks below -- so the zoom rendition keeps its extra
			resolution even when the unzoomed one is already covered by `data-large-file`.
			Without it, every slide would fetch ~4x the pixels the screen can show.
			*/
			var headroom = args.zoomHeadroom || 1;
			if ( headroom > 1 ) {
				args.maxWidth = args.maxWidth * headroom;
				args.maxHeight = args.maxHeight * headroom;
			}

			if ( largeWidth >= args.maxWidth || largeHeight >= args.maxHeight ) {
				return args.largeFile;
			}

			if ( isPhotonUrl ) {
				// args.origFile doesn't point to a Photon url, so in this case we use args.largeFile
				// to return the photon url of the original image.
				if ( args.largeFile.lastIndexOf( '?' ) === -1 ) {
					return args.largeFile;
				}

				// Sanitize the URL to remove non-cosmetic changes like resize, fit, etc.
				var sanitizedUrl = sanitizePhotonUrl( args.largeFile );

				// If we have a really large image load a smaller version
				// that is closer to the viewable size
				if ( args.origWidth > args.maxWidth || args.origHeight > args.maxHeight ) {
					args.origMaxWidth = args.maxWidth;
					args.origMaxHeight = args.maxHeight;
					// Add the fit arg to the list of Photon args.
					sanitizedUrl.searchParams.set( 'fit', args.origMaxWidth + ',' + args.origMaxHeight );
				}

				// Return a Photon URL image that's better fitted for the viewport.
				return sanitizedUrl.toString();
			}

			return args.origFile;
		}

		function getImageSizeParts( file, origWidth, isPhotonUrl ) {
			var size = isPhotonUrl
				? file.replace( /.*=([\d]+%2C[\d]+).*$/, '$1' )
				: file.replace( /.*-([\d]+x[\d]+)\..+$/, '$1' );

			var sizeParts;
			if ( size !== file ) {
				sizeParts = isPhotonUrl ? size.split( '%2C' ) : size.split( 'x' );
			} else {
				sizeParts = [ origWidth, 0 ];
			}

			// If one of the dimensions is set to 9999, then the actual value of that dimension can't be retrieved from the url.
			// In that case, we set the value to 0.
			if ( sizeParts[ 0 ] === '9999' ) {
				sizeParts[ 0 ] = '0';
			}

			if ( sizeParts[ 1 ] === '9999' ) {
				sizeParts[ 1 ] = '0';
			}

			return sizeParts;
		}

		/**
		 * Returns a number in a fraction format that represents the shutter speed.
		 * @param Number speed
		 * @return String
		 */
		function formatShutterSpeed( speed ) {
			var denominator;

			// round to one decimal if value > 1s by multiplying it by 10, rounding, then dividing by 10 again
			if ( speed >= 1 ) {
				return Math.round( speed * 10 ) / 10 + 's';
			}

			// If the speed is less than one, we find the denominator by inverting
			// the number. Since cameras usually use rational numbers as shutter
			// speeds, we should get a nice round number. Or close to one in cases
			// like 1/30. So we round it.
			denominator = Math.round( 1 / speed );

			return '1/' + denominator + 's';
		}

		function parseTitleOrDesc( value ) {
			if ( ! value.match( ' ' ) && value.match( '_' ) ) {
				return '';
			}

			return value;
		}

		function updateTitleCaptionAndDesc( data ) {
			var caption;
			var title;
			var desc;
			var captionMainElement;
			var captionInfoExtraElement;
			var titleElement;
			var descriptionElement;

			captionMainElement = carousel.overlay.querySelector( '.jp-carousel-photo-caption' );
			captionInfoExtraElement = carousel.overlay.querySelector( '.jp-carousel-caption' );

			titleElement = carousel.overlay.querySelector( '.jp-carousel-photo-title' );
			descriptionElement = carousel.overlay.querySelector( '.jp-carousel-photo-description' );

			domUtil.hide( captionMainElement );
			domUtil.hide( captionInfoExtraElement );
			domUtil.hide( titleElement );
			domUtil.hide( descriptionElement );

			caption = parseTitleOrDesc( data.caption ) || '';
			title = parseTitleOrDesc( data.title ) || '';
			desc = parseTitleOrDesc( data.desc ) || '';

			if ( caption || title || desc ) {
				if ( caption ) {
					domUtil.setSanitizedHTML( captionMainElement, caption );
					domUtil.setSanitizedHTML( captionInfoExtraElement, caption );

					domUtil.show( captionMainElement );
					domUtil.show( captionInfoExtraElement );
				}

				if ( domUtil.stripHTML( caption ) === domUtil.stripHTML( title ) ) {
					title = '';
				}

				if ( domUtil.stripHTML( caption ) === domUtil.stripHTML( desc ) ) {
					desc = '';
				}

				if ( domUtil.stripHTML( title ) === domUtil.stripHTML( desc ) ) {
					desc = '';
				}

				if ( desc ) {
					domUtil.setSanitizedHTML( descriptionElement, desc );
					domUtil.show( descriptionElement );

					if ( ! title && ! caption ) {
						captionMainElement.textContent = domUtil.stripHTML( desc );
						domUtil.show( captionMainElement );
					}
				}

				if ( title ) {
					var plainTitle = domUtil.stripHTML( title );
					titleElement.textContent = plainTitle;

					if ( ! caption ) {
						captionMainElement.textContent = plainTitle;
						captionInfoExtraElement.textContent = plainTitle;

						domUtil.show( captionMainElement );
					}

					domUtil.show( titleElement );
				}
			}
		}

		// updateExif updates the contents of the exif UL (.jp-carousel-image-exif)
		function updateExif( meta ) {
			if ( ! meta || Number( jetpackCarouselStrings.display_exif ) !== 1 ) {
				return false;
			}

			// Locate the parent container for the metadata.
			var metaContainer = carousel.info.querySelector( '.jp-carousel-image-meta' );
			if ( ! metaContainer ) {
				return false;
			}

			var items = document.createDocumentFragment();

			for ( var key in meta ) {
				var val = meta[ key ];
				var metaKeys = jetpackCarouselStrings.meta_data || [];

				if ( parseFloat( val ) === 0 || ! val.length || metaKeys.indexOf( key ) === -1 ) {
					continue;
				}

				switch ( key ) {
					case 'focal_length':
						val = val + 'mm';
						break;
					case 'shutter_speed':
						val = formatShutterSpeed( val );
						break;
					case 'aperture':
						val = 'f/' + val;
						break;
				}

				var li = document.createElement( 'li' );
				var label = document.createElement( 'h5' );
				label.textContent = jetpackCarouselStrings[ key ];
				li.appendChild( label );
				// WordPress saves EXIF values through wp_kses_post(), so `&` arrives as `&amp;`.
				li.appendChild( document.createTextNode( domUtil.stripHTML( val ) ) );
				items.appendChild( li );
			}

			// Handle the UL element dynamically to ensure valid markup.
			var ul = metaContainer.querySelector( 'ul.jp-carousel-image-exif' );

			if ( items.hasChildNodes() ) {
				// If there is data to display and the UL doesn't exist, create it.
				if ( ! ul ) {
					ul = document.createElement( 'ul' );
					ul.className = 'jp-carousel-image-exif';

					// Insert right after the title/caption container if it exists, otherwise prepend
					var titleAndCaption = metaContainer.querySelector( '.jp-carousel-title-and-caption' );
					if ( titleAndCaption && titleAndCaption.nextSibling ) {
						metaContainer.insertBefore( ul, titleAndCaption.nextSibling );
					} else {
						metaContainer.insertBefore( ul, metaContainer.firstChild );
					}
				}
				ul.textContent = '';
				ul.appendChild( items );
				ul.style.removeProperty( 'display' );
			} else if ( ul ) {
				// If the data is empty but the UL exists in the DOM, remove it.
				ul.parentNode.removeChild( ul );
			}
		}

		// Update the contents of the jp-carousel-image-download link
		function updateFullSizeLink( currentSlide ) {
			if ( ! currentSlide ) {
				return false;
			}
			var original;
			var origSize = [ currentSlide.attrs.origWidth, currentSlide.attrs.origHeight ];
			var imageLinkParser = document.createElement( 'a' );

			imageLinkParser.href = currentSlide.attrs.src.replace( /\?.+$/, '' );

			// Is this a Photon URL?
			if ( imageLinkParser.hostname.match( /^i[\d]{1}\.wp\.com$/i ) !== null ) {
				original = imageLinkParser.href;
			} else {
				original = currentSlide.attrs.origFile.replace( /\?.+$/, '' );
			}

			var downloadText = carousel.info.querySelector( '.jp-carousel-download-text' );
			var permalink = carousel.info.querySelector( '.jp-carousel-image-download' );

			downloadText.innerHTML = util.applyReplacements(
				jetpackCarouselStrings.download_original,
				origSize
			);
			permalink.setAttribute( 'href', original );
			permalink.style.removeProperty( 'display' );
		}

		function testCommentsOpened( opened ) {
			var commentForm = carousel.info.querySelector( '#jp-carousel-comment-form-container' );
			var isOpened = parseInt( opened, 10 ) === 1;

			if ( isOpened ) {
				domUtil.fadeIn( commentForm );
			} else {
				domUtil.fadeOut( commentForm );
			}
		}

		function isCommentsPanelOpen() {
			var wrapper = carousel.info.querySelector( '.jp-carousel-comments-wrapper' );
			return !! wrapper && wrapper.classList.contains( 'jp-carousel-show' );
		}

		function updateCommentsIndicator( count ) {
			var indicator = carousel.info.querySelector(
				'.jp-carousel-icon-comments .jp-carousel-has-comments-indicator'
			);

			if ( ! indicator ) {
				return;
			}

			if ( count > 0 ) {
				indicator.innerText = count;
				indicator.classList.add( 'jp-carousel-show' );
			} else {
				indicator.classList.remove( 'jp-carousel-show' );
			}
		}

		/**
		 * Show what we already know about a slide's comments, and fetch the rest only if the
		 * comments panel is actually on screen. The comment list used to be re-fetched from
		 * admin-ajax on every single slide change, even though it is hidden by default.
		 * @param {object} slide - The slide being shown.
		 */
		function showCommentsForSlide( slide ) {
			var attachmentId = slide.attrs.attachmentId;
			var comments = carousel.info.querySelector( '.jp-carousel-comments' );
			var cached = commentsCache[ attachmentId ];

			clearInterval( commentInterval );
			domUtil.hide( carousel.info.querySelector( '#jp-carousel-comments-loading' ) );

			if ( cached ) {
				comments.innerHTML = cached.html;
				updateCommentsIndicator( cached.count );
				domUtil.show( comments );
				/*
				Resume paging if the cached run ended on a full page, so returning to a slide
				does not strand the comments past the first page. Only while the panel is on
				screen, mirroring the fresh-fetch path below.
				*/
				if ( cached.hasMore && isCommentsPanelOpen() ) {
					scheduleNextCommentsPage( attachmentId, cached.nextOffset );
				}
				return;
			}

			comments.innerHTML = '';
			domUtil.hide( comments );
			// The server tells us the count up front, so the badge costs no request.
			updateCommentsIndicator( parseInt( slide.attrs.commentsCount, 10 ) || 0 );

			if ( isCommentsPanelOpen() ) {
				fetchComments( attachmentId );
			}
		}

		/**
		 * Fetch the next page of comments once the reader scrolls near the bottom.
		 * @param {string} attachmentId - The attachment whose comments are shown.
		 * @param {number} nextOffset   - Offset of the page to load next.
		 */
		function scheduleNextCommentsPage( attachmentId, nextOffset ) {
			clearInterval( commentInterval );
			commentInterval = setInterval( function () {
				if ( carousel.container.scrollTop + 150 > window.innerHeight ) {
					clearInterval( commentInterval );
					fetchComments( attachmentId, nextOffset );
				}
			}, 300 );
		}

		function fetchComments( attachmentId, offset, force ) {
			var shouldClear = offset === undefined;

			clearInterval( commentInterval );

			if ( ! attachmentId ) {
				return;
			}

			/*
			The comments UI is shared and only ever shows the current slide, so a request for
			any other slide (e.g. a post-submit refetch after the reader has navigated on) must
			not touch it.
			*/
			if ( ! carousel.currentSlide || carousel.currentSlide.attrs.attachmentId !== attachmentId ) {
				return;
			}

			/*
			One request per attachment at a time, so a reopen mid-flight can't double-load.
			`force` (a post-submit refresh) supersedes instead: the newest request is recorded
			below and any older one's response bails on the identity check.
			*/
			if ( commentsFetching[ attachmentId ] && ! force ) {
				return;
			}

			if ( ! offset || offset < 1 ) {
				offset = 0;
			}

			var comments = carousel.info.querySelector( '.jp-carousel-comments' );
			var commentsLoading = carousel.info.querySelector( '#jp-carousel-comments-loading' );
			domUtil.show( commentsLoading );

			if ( shouldClear ) {
				domUtil.hide( comments );
				comments.innerHTML = '';
			}

			var xhr = new XMLHttpRequest();
			// Record this as the live request for the attachment; a later `force` fetch replaces it.
			commentsFetching[ attachmentId ] = xhr;

			// True while `xhr` is still the attachment's live request (not superseded).
			var isLiveRequest = function () {
				return commentsFetching[ attachmentId ] === xhr;
			};

			var url =
				jetpackCarouselStrings.ajaxurl +
				'?action=get_attachment_comments' +
				'&nonce=' +
				jetpackCarouselStrings.nonce +
				'&id=' +
				attachmentId +
				'&offset=' +
				offset;
			xhr.open( 'GET', url );
			xhr.setRequestHeader( 'X-Requested-With', 'XMLHttpRequest' );

			// Reveal the comments and clear the loading state; callers gate this themselves.
			var revealComments = function () {
				domUtil.fadeIn( comments );
				domUtil.fadeOut( commentsLoading );
			};

			// Network-level failure (fires without onload); guard it like a late response.
			var onError = function () {
				// A newer (forced) request has superseded this one; leave the UI to it.
				if ( ! isLiveRequest() ) {
					return;
				}
				delete commentsFetching[ attachmentId ];

				// Only touch the shared UI if this attachment is still on screen.
				if (
					! carousel.currentSlide ||
					carousel.currentSlide.attrs.attachmentId !== attachmentId
				) {
					return;
				}
				revealComments();
			};

			xhr.onload = function () {
				// A newer (forced) request has superseded this one; drop its result.
				if ( ! isLiveRequest() ) {
					return;
				}
				// The request is done, whatever the outcome below.
				delete commentsFetching[ attachmentId ];

				// Ignore the results if they arrive late and we're now on a different slide.
				if (
					! carousel.currentSlide ||
					carousel.currentSlide.attrs.attachmentId !== attachmentId
				) {
					return;
				}

				var isSuccess = xhr.status >= 200 && xhr.status < 300;
				var data;
				try {
					data = JSON.parse( xhr.responseText );
				} catch {
					// Do nothing.
				}

				if ( ! isSuccess || ! data || ! Array.isArray( data ) ) {
					// Already past the identity/current-slide guards above.
					revealComments();
					return;
				}

				if ( shouldClear ) {
					comments.innerHTML = '';
				}

				for ( var i = 0; i < data.length; i++ ) {
					var entry = data[ i ];
					// Skip anything already on screen: a page can be requested twice if the
					// reader re-opens a slide while its previous request is still in flight.
					if ( comments.querySelector( '#jp-carousel-comment-' + entry.id ) ) {
						continue;
					}
					var comment = document.createElement( 'div' );
					comment.classList.add( 'jp-carousel-comment' );
					comment.setAttribute( 'id', 'jp-carousel-comment-' + entry.id );
					comment.innerHTML =
						'<div class="comment-gravatar">' +
						entry.gravatar_markup +
						'</div>' +
						'<div class="comment-content">' +
						'<div class="comment-author">' +
						entry.author_markup +
						'</div>' +
						'<div class="comment-date">' +
						entry.date_gmt +
						'</div>' +
						entry.content +
						'</div>';
					comments.appendChild( comment );
				}

				/*
				A full page back means there may be more; watch for a scroll to the bottom to
				load the next one. A short page means we have reached the end.
				*/
				var hasMore = data.length >= COMMENTS_PER_PAGE;
				var nextOffset = offset + COMMENTS_PER_PAGE;
				if ( hasMore ) {
					scheduleNextCommentsPage( attachmentId, nextOffset );
				}

				/*
				The endpoint returns at most one page, so prefer the server's total where we
				have it and only count what we rendered as a fallback.
				*/
				var rendered = comments.querySelectorAll( '.jp-carousel-comment' ).length;
				var count = Math.max(
					parseInt( carousel.currentSlide.attrs.commentsCount, 10 ) || 0,
					rendered
				);

				if ( data.length > 0 ) {
					domUtil.show( comments );
					updateCommentsIndicator( count );
				}

				/*
				Keep what we rendered for as long as the overlay is open, so going back to a
				slide costs nothing -- including where to resume paging from.
				*/
				commentsCache[ attachmentId ] = {
					html: comments.innerHTML,
					count: count,
					hasMore: hasMore,
					nextOffset: nextOffset,
				};

				domUtil.hide( commentsLoading );
			};

			xhr.onerror = onError;

			xhr.send();
		}

		function loadFullImage( slide ) {
			var attrs = slide.attrs;
			var image = slide.el.querySelector( 'img' );

			if ( image.hasAttribute( 'data-loaded' ) ) {
				return;
			}

			image.setAttribute( 'itemprop', 'image' );
			image.setAttribute( 'data-loaded', 1 );

			var hasPreview = attrs.previewImage && attrs.previewImage !== attrs.src;

			if ( ! hasPreview ) {
				// No usable in-page thumbnail (e.g. a lazy-loading plugin swapped the
				// gallery src for a placeholder). Load the full-size image straight
				// into the visible element so the slide is never left without a src.
				image.src = attrs.src;
				return;
			}

			// Show the thumbnail the browser has already decoded for this image in the
			// post itself. Without it the slide stays empty until the full-size image
			// arrives, which reads as a black screen whenever the reader moves through
			// the gallery faster than the images can download.
			image.src = attrs.previewImage;
			// The thumbnail is much smaller than the slide, so soften the upscale
			// until the full-size image replaces it.
			image.style.filter = 'blur(8px)';

			// Load the full-size image off-DOM, then swap it in over the preview. On
			// error the (blurred) preview stays put rather than reverting to blank.
			var fullImage = new window.Image();

			fullImage.addEventListener(
				'load',
				function () {
					/*
					If the visitor zoomed while this was still downloading, a larger rendition
					is already in place -- don't downgrade it back to the fit-to-screen src.
					*/
					if ( ! image.hasAttribute( 'data-zoom-loaded' ) ) {
						// Cached by this point, so swapping it in is effectively instant.
						image.src = attrs.src;
					}
					image.style.filter = '';
				},
				{ once: true }
			);

			fullImage.addEventListener(
				'error',
				function () {
					image.style.filter = '';
				},
				{ once: true }
			);

			fullImage.src = attrs.src;
		}

		/**
		 * Swap in a higher-resolution rendition now that the visitor is zoomed in.
		 *
		 * The zoomed-out slide only ever loads what the screen can actually show. The browser
		 * keeps painting the image it already has until this one decodes, so the picture
		 * sharpens rather than blanking.
		 * @param {object} slide - The slide being zoomed.
		 */
		function loadZoomImage( slide ) {
			if ( ! slide || ! slide.attrs.zoomSrc || slide.attrs.zoomSrc === slide.attrs.src ) {
				return;
			}

			var image = slide.el.querySelector( 'img' );
			if ( ! image || image.hasAttribute( 'data-zoom-loaded' ) ) {
				return;
			}

			image.setAttribute( 'data-zoom-loaded', 1 );
			image.src = slide.attrs.zoomSrc;
		}

		function preloadAdjacentImages( currentIndex ) {
			var indicesToPreload = [];
			var totalSlides = carousel.slides.length;

			// Only preload adjacent images if we have more than one slide; the carousel wraps around either way.
			if ( totalSlides > 1 ) {
				// Previous image (with loop handling)
				var prevIndex = currentIndex > 0 ? currentIndex - 1 : totalSlides - 1;
				indicesToPreload.push( prevIndex );

				// Next image (with loop handling)
				var nextIndex = currentIndex < totalSlides - 1 ? currentIndex + 1 : 0;
				indicesToPreload.push( nextIndex );
			}

			indicesToPreload.forEach( function ( index ) {
				var slide = carousel.slides[ index ];
				if ( slide ) {
					// Load in background without showing
					loadFullImage( slide );

					// Also load background image if enabled
					if (
						Number( jetpackCarouselStrings.display_background_image ) === 1 &&
						! slide.backgroundImage
					) {
						loadBackgroundImage( slide );
					}
				}
			} );
		}

		function loadBackgroundImage( slide ) {
			var image = slide.attrs.originalElement;

			if ( ! image ) {
				return;
			}

			if ( image.complete && image.naturalHeight !== 0 ) {
				applyBackgroundImage( slide, image );
				return;
			}

			// The thumbnail in the post may still be loading, or may be lazy-loaded.
			// Use an event listener rather than `onload`, which would overwrite any
			// handler the page has already attached to its own image. Pair the load
			// handler with an error handler so a thumbnail that never loads doesn't
			// leave a listener (and its reference to the slide) attached for good.
			var onLoad = function () {
				image.removeEventListener( 'error', onError );
				applyBackgroundImage( slide, image );
			};
			var onError = function () {
				image.removeEventListener( 'load', onLoad );
			};
			image.addEventListener( 'load', onLoad, { once: true } );
			image.addEventListener( 'error', onError, { once: true } );
		}

		function applyBackgroundImage( slide, image ) {
			var url = util.getBackgroundImage( image );

			if ( ! url ) {
				return;
			}

			// Always paint onto the slide the image belongs to. Preloading runs this
			// for the neighbouring slides too, so painting onto whichever slide happens
			// to be active would put the wrong image behind it and leave the slide it
			// was meant for with no placeholder at all.
			slide.backgroundImage = url;
			slide.el.style.backgroundImage = 'url(' + url + ')';
			slide.el.style.backgroundSize = 'cover';
			slide.el.style.backgroundPosition = 'center';
		}

		function clearCommentTextAreaValue() {
			if ( carousel.commentField ) {
				carousel.commentField.value = '';
			}
		}

		// Sizes are compared as numbers and written into the download link's HTML.
		function toDimension( value ) {
			var number = parseInt( value, 10 );
			return number > 0 ? number : undefined;
		}

		function getOriginalDimensions( el ) {
			var size = el.getAttribute( 'data-orig-size' );
			var parts = size
				? size.split( ',' )
				: [
						el.getAttribute( 'data-original-width' ) || el.getAttribute( 'width' ),
						el.getAttribute( 'data-original-height' ) || el.getAttribute( 'height' ),
					];

			return { width: toDimension( parts[ 0 ] ), height: toDimension( parts[ 1 ] ) };
		}

		function initCarouselSlides( items, startIndex ) {
			carousel.slides = [];

			var max = calculateMaxSlideDimensions();

			// If the startIndex is not 0 then preload the clicked image first.
			if ( startIndex !== 0 && items[ startIndex ].getAttribute( 'data-gallery-src' ) !== null ) {
				var img = new Image();
				img.src = items[ startIndex ].getAttribute( 'data-gallery-src' );
			}

			// create the 'slide'
			Array.prototype.forEach.call( items, function ( item, i ) {
				var permalinkEl = domUtil.closest( item, 'a' );
				var origFile = item.getAttribute( 'data-orig-file' ) || item.getAttribute( 'src-orig' );
				var attrID =
					item.getAttribute( 'data-attachment-id' ) || item.getAttribute( 'data-id' ) || '0';
				var caption = document.querySelector(
					'img[data-attachment-id="' + attrID + '"] + figcaption'
				);

				if ( caption ) {
					caption = caption.innerHTML;
				} else {
					caption = item.getAttribute( 'data-image-caption' );
				}

				var attrs = {
					originalElement: item,
					attachmentId: attrID,
					commentsOpened: item.getAttribute( 'data-comments-opened' ) || '0',
					commentsCount: item.getAttribute( 'data-comments-count' ) || '0',
					imageMeta: domUtil.getJSONAttribute( item, 'data-image-meta' ) || {},
					title: item.getAttribute( 'data-image-title' ) || '',
					desc: item.getAttribute( 'data-image-description' ) || '',
					largeFile: item.getAttribute( 'data-large-file' ) || '',
					origFile: origFile || '',
					thumbSize: { width: item.naturalWidth, height: item.naturalHeight },
					caption: caption || '',
					permalink: permalinkEl && permalinkEl.getAttribute( 'href' ),
					src: origFile || item.getAttribute( 'src' ) || '',
				};

				var tiledGalleryItem = domUtil.closest( item, '.tiled-gallery-item' );
				var tiledCaptionEl =
					tiledGalleryItem && tiledGalleryItem.querySelector( '.tiled-gallery-caption' );
				var tiledCaption = tiledCaptionEl && tiledCaptionEl.innerHTML;
				if ( tiledCaption ) {
					attrs.caption = tiledCaption;
				}

				var origDimensions = getOriginalDimensions( item );

				attrs.origWidth = origDimensions.width || attrs.thumbSize.width;
				attrs.origHeight = origDimensions.height || attrs.thumbSize.height;

				if ( typeof wpcom !== 'undefined' && wpcom.carousel && wpcom.carousel.generateImgSrc ) {
					attrs.src = wpcom.carousel.generateImgSrc( item, max );
				} else {
					var urlArgs = function ( zoomHeadroom ) {
						// A fresh object each time: selectBestImageUrl() mutates what it is given.
						return {
							origFile: attrs.src,
							origWidth: attrs.origWidth,
							origHeight: attrs.origHeight,
							maxWidth: max.width,
							maxHeight: max.height,
							largeFile: attrs.largeFile,
							zoomHeadroom: zoomHeadroom,
						};
					};

					/*
					The zoom rendition is kept aside until the visitor actually zooms. On sources
					that cannot serve a larger one it comes back identical to `src`, and nothing
					ever happens.
					*/
					attrs.zoomSrc = selectBestImageUrl( urlArgs( 2 ) );
					attrs.src = selectBestImageUrl( urlArgs( 1 ) );
				}

				// Set the final src.
				item.setAttribute( 'data-gallery-src', attrs.src );

				if ( attrs.attachmentId !== '0' ) {
					attrs.title = util.texturize( attrs.title );
					attrs.desc = util.texturize( attrs.desc );
					attrs.caption = util.texturize( attrs.caption );

					// Initially, the image is a 1x1 transparent gif.
					// The preview is shown as a background image on the slide itself.
					var image = new Image();

					var slideEl = document.createElement( 'div' );
					slideEl.classList.add( 'swiper-slide' );
					slideEl.setAttribute( 'itemprop', 'associatedMedia' );
					slideEl.setAttribute( 'itemscope', '' );
					slideEl.setAttribute( 'itemtype', 'https://schema.org/ImageObject' );
					var zoomEl = document.createElement( 'div' );
					zoomEl.classList.add( 'swiper-zoom-container' );

					carousel.gallery.appendChild( slideEl );

					slideEl.appendChild( zoomEl );
					zoomEl.appendChild( image );
					slideEl.setAttribute( 'data-attachment-id', attrs.attachmentId );
					slideEl.setAttribute( 'data-permalink', attrs.permalink );
					slideEl.setAttribute( 'data-orig-file', attrs.origFile );

					// Reuse the thumbnail the browser has already decoded for this image
					// in the post. It costs nothing to display and gives the slide
					// something to show while the full-size image is downloading.
					attrs.previewImage = item.currentSrc || item.getAttribute( 'src' ) || '';

					var slide = { el: slideEl, attrs: attrs, index: i };
					carousel.slides.push( slide );
				}
			} );
		}

		var isSwiperRequested = false;

		function prefetchSwiper( e ) {
			if (
				isSwiperRequested ||
				window.JetpackSwiper ||
				! domUtil.closest( e.target, gallerySelector ) ||
				! domUtil.closest( e.target, itemSelector )
			) {
				return;
			}
			isSwiperRequested = true;
			var link = document.createElement( 'link' );
			link.rel = 'prefetch';
			link.as = 'script';
			link.href = window.jetpackSwiperLibraryPath.url;
			document.head.appendChild( link );
		}

		function loadSwiper( gallery, options ) {
			if ( ! window.JetpackSwiper ) {
				var loader = document.querySelector( '#jp-carousel-loading-overlay' );
				domUtil.show( loader );
				var jsScript = document.createElement( 'script' );
				jsScript.id = 'jetpack-carousel-swiper-js';
				jsScript.src = window.jetpackSwiperLibraryPath.url;
				jsScript.async = true;
				jsScript.onload = function () {
					domUtil.hide( loader );
					openCarousel( gallery, options );
				};
				jsScript.onerror = function () {
					domUtil.hide( loader );
				};
				document.head.appendChild( jsScript );
				return;
			}
			openCarousel( gallery, options );
		}

		function openCarousel( gallery, options ) {
			var settings = {
				imgSelector:
					'.gallery-item [data-attachment-id], .tiled-gallery-item [data-attachment-id], img[data-attachment-id], img[data-id]',
				startIndex: 0,
			};

			var data = domUtil.getJSONAttribute( gallery, 'data-carousel-extra' );
			var tapTimeout;

			if ( ! data ) {
				return; // don't run if the default gallery functions weren't used
			}

			const images = gallery.querySelectorAll( settings.imgSelector );
			if ( ! images.length ) {
				return; // don't run if we found no images in the gallery (somehow it has images that aren't in the media library?)
			}

			initializeCarousel();

			if ( carousel.isOpen ) {
				return; // don't open if already opened
			}
			carousel.isOpen = true;

			// make sure to stop the page from scrolling behind the carousel overlay, so we don't trigger
			// infiniscroll for it when enabled (Reader, theme infiniscroll, etc).
			originalOverflow = getComputedStyle( document.body ).overflow;
			document.body.style.overflow = 'hidden';
			// prevent html from overflowing on some of the new themes.
			originalHOverflow = getComputedStyle( document.documentElement ).overflow;
			document.documentElement.style.overflow = 'hidden';
			scrollPos = window.scrollY || window.pageYOffset || 0;

			carousel.container.setAttribute( 'data-carousel-extra', JSON.stringify( data ) );
			stat( [ 'open', 'view_image' ] );

			// If options exist, lets merge them
			// with our default settings
			for ( var option in options || {} ) {
				settings[ option ] = options[ option ];
			}

			if ( settings.startIndex === -1 ) {
				settings.startIndex = 0; // -1 returned if can't find index, so start from beginning
			}

			domUtil.emitEvent( carousel.overlay, 'jp_carousel.beforeOpen' );
			carousel.gallery.innerHTML = '';
			commentsCache = {};
			commentsFetching = {};

			// Need to set the overlay manually to block or swiper does't initialise properly.
			carousel.overlay.style.opacity = 1;
			carousel.overlay.style.display = 'block';

			initCarouselSlides( images, settings.startIndex );

			// Swiper's loop mode shows slides out of order on quick swipes with fewer than 4 slides.
			var canLoop = carousel.slides.length >= 4;

			swiper = new window.JetpackSwiper( '.jp-carousel-swiper-container', {
				centeredSlides: true,
				/*
				Swiper's 300ms default is most of what makes slide-to-slide feel slow. Keep a
				visible movement -- the slide is a real affordance on touch -- but a shorter one.
				*/
				speed: domUtil.prefersReducedMotion() ? 0 : 250,
				zoom: true,
				loop: canLoop,
				rewind: ! canLoop,
				// Turn off interactions and hide navigation arrows if there is only one slide.
				enabled: carousel.slides.length > 1,
				pagination: {
					el: '.jp-swiper-pagination',
					clickable: true,
				},
				navigation: {
					nextEl: '.jp-swiper-button-next',
					prevEl: '.jp-swiper-button-prev',
				},
				initialSlide: settings.startIndex,
				on: {
					init: function () {
						selectSlideAtIndex( settings.startIndex );
					},
				},
				preventClicks: false,
				preventClicksPropagation: false,
				preventInteractionOnTransition: ! domUtil.isTouch(),
				threshold: 5,
			} );

			swiper.on( 'slideChange', function ( swiper ) {
				if ( ! carousel.isOpen ) {
					return;
				}
				selectSlideAtIndex( swiper.realIndex );
				carousel.overlay.classList.remove( 'jp-carousel-hide-controls' );
			} );

			swiper.on( 'zoomChange', function ( swiper, scale ) {
				if ( scale > 1 ) {
					loadZoomImage( carousel.currentSlide );
					carousel.overlay.classList.add( 'jp-carousel-hide-controls' );
				}

				if ( scale === 1 ) {
					carousel.overlay.classList.remove( 'jp-carousel-hide-controls' );
				}
			} );

			swiper.on( 'doubleTap', function ( swiper ) {
				clearTimeout( tapTimeout );
				if ( swiper.zoom.scale === 1 ) {
					var zoomTimeout = setTimeout( function () {
						carousel.overlay.classList.remove( 'jp-carousel-hide-controls' );
						clearTimeout( zoomTimeout );
					}, 150 );
				}
			} );

			swiper.on( 'tap', function () {
				if ( swiper.zoom.scale > 1 ) {
					tapTimeout = setTimeout( function () {
						carousel.overlay.classList.toggle( 'jp-carousel-hide-controls' );
					}, 150 );
				}
			} );

			domUtil.fadeIn( carousel.overlay, function () {
				domUtil.emitEvent( carousel.overlay, 'jp_carousel.afterOpen' );
			} );
		}

		// Register the event listeners for starting the gallery
		document.body.addEventListener( 'click', handleInteraction );
		document.body.addEventListener( 'keydown', handleInteraction );

		// Fetch the Swiper library once someone reaches for a gallery image, so that it is on its
		// way before the click. Most visitors never open the lightbox, and they never download it.
		[ 'pointerover', 'touchstart', 'focusin' ].forEach( function ( type ) {
			document.body.addEventListener( type, prefetchSwiper, { passive: true } );
		} );
		document.querySelectorAll( galleryItemSelector + 'img' ).forEach( function ( galleryImage ) {
			if ( shouldOpenModal( galleryImage ) ) {
				makeGalleryImageAccessible( galleryImage );
			}
		} );

		function handleInteraction( e ) {
			if ( e.type === 'click' ) {
				handleClick( e );
				return;
			}

			if ( e.type === 'keydown' ) {
				const parentElement = document.activeElement.parentElement;
				const isParentCarouselContainer =
					parentElement && parentElement.classList.contains( 'tiled-gallery__item' );

				if ( ( e.key === ' ' || e.key === 'Enter' ) && isParentCarouselContainer ) {
					handleClick( e );
				}
			}
		}

		function normalizeUrl( url ) {
			return ( url || '' ).split( '?' )[ 0 ].replace( /\/$/, '' );
		}

		function shouldOpenModal( el ) {
			if ( el.tagName === 'A' ) {
				el = el.querySelector( 'img' ) || el;
			}

			var parent = el.parentElement;
			var grandparent = parent ? parent.parentElement : null;

			// If Gallery is made up of individual Image blocks check for custom link before
			// loading carousel. The custom link may be the parent or could be a descendant
			// of the parent if the image has rounded corners.
			var parentHref = null;
			if ( grandparent && grandparent.classList.contains( 'wp-block-image' ) ) {
				parentHref = parent.getAttribute( 'href' );
			} else if (
				parent &&
				parent.classList.contains( 'wp-block-image' ) &&
				parent.querySelector( ':scope > a' )
			) {
				parentHref = parent.querySelector( ':scope > a' ).getAttribute( 'href' );
			}

			// If the link does not point to the attachment or media file then assume Image has
			// a custom link so don't load the carousel.
			if ( parentHref ) {
				var cleanHref = normalizeUrl( parentHref );
				var cleanOrig = normalizeUrl( el.getAttribute( 'data-orig-file' ) );
				var cleanPerm = normalizeUrl( el.getAttribute( 'data-permalink' ) );

				if ( cleanHref !== cleanOrig && cleanHref !== cleanPerm ) {
					return false;
				}
			}

			// Do not open the modal if we are looking at a gallery caption from before WP5, which may contain a link.
			if ( parent && parent.classList.contains( 'gallery-caption' ) ) {
				return false;
			}

			// Do not open the modal if we are looking at a caption of a gallery block, which may contain a link.
			if ( domUtil.matches( parent, 'figcaption' ) ) {
				return false;
			}

			return true;
		}

		function handleClick( e ) {
			var isCompatible =
				window.CSS && window.CSS.supports && window.CSS.supports( 'display', 'grid' );

			// IE11 support is being dropped in August 2021. The new swiper.js libray is not IE11 compat
			// so just default to opening individual image attachment/media pages for IE.
			if ( ! isCompatible ) {
				return;
			}

			var target = e.target;
			var gallery = domUtil.closest( target, gallerySelector );

			if ( gallery ) {
				if ( ! testForData( gallery ) ) {
					return;
				}

				if ( ! shouldOpenModal( target ) ) {
					return;
				}

				// Set height to auto.
				// Fix some themes where closing carousel brings view back to top.
				document.documentElement.style.height = 'auto';

				e.preventDefault();

				// Stopping propagation in case there are parent elements
				// with .gallery or .tiled-gallery class
				e.stopPropagation();

				var item = domUtil.closest( target, itemSelector );
				var index = Array.prototype.indexOf.call( gallery.querySelectorAll( itemSelector ), item );
				loadSwiper( gallery, { startIndex: index } );
			}
		}

		// Handle lightbox (single image gallery) for images linking to 'Attachment Page'.
		if ( Number( jetpackCarouselStrings.single_image_gallery ) === 1 ) {
			processSingleImageGallery();
			document.body.addEventListener( 'is.post-load', function () {
				processSingleImageGallery();
			} );
		}

		// Makes carousel work on page load and when back button leads to same URL with carousel hash
		// (i.e. no actual document.ready trigger).
		window.addEventListener( 'hashchange', function () {
			var hashRegExp = /jp-carousel-(\d+)/;

			if ( ! window.location.hash || ! hashRegExp.test( window.location.hash ) ) {
				if ( carousel.isOpen ) {
					closeCarousel();
				}

				return;
			}

			if ( window.location.hash === lastKnownLocationHash && carousel.isOpen ) {
				return;
			}

			if ( window.location.hash && carousel.gallery && ! carousel.isOpen && history.back ) {
				history.back();
				return;
			}

			lastKnownLocationHash = window.location.hash;
			var matchList = window.location.hash.match( hashRegExp );
			var attachmentId = parseInt( matchList[ 1 ], 10 );
			var galleries = document.querySelectorAll( gallerySelector );

			// Find the first thumbnail that matches the attachment ID in the location
			// hash, then open the gallery that contains it.
			for ( var i = 0; i < galleries.length; i++ ) {
				var gallery = galleries[ i ];
				var selected;

				var images = gallery.querySelectorAll( 'img' );
				for ( var j = 0; j < images.length; j++ ) {
					if (
						parseInt( images[ j ].getAttribute( 'data-attachment-id' ), 10 ) === attachmentId ||
						parseInt( images[ j ].getAttribute( 'data-id' ), 10 ) === attachmentId
					) {
						selected = j;
						break;
					}
				}

				if ( selected !== undefined ) {
					openOrSelectSlide( gallery, selected );
					break;
				}
			}
		} );

		if ( window.location.hash ) {
			domUtil.emitEvent( window, 'hashchange' );
		}
	}

	if ( document.readyState !== 'loading' ) {
		init();
	} else {
		document.addEventListener( 'DOMContentLoaded', init );
	}
} )();
