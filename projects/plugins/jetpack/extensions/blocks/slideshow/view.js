import domReady from '@wordpress/dom-ready';
import ResizeObserver from 'resize-observer-polyfill';
import createSwiper from './create-swiper';
import { paginationCustomRender } from './pagination';
import {
	swiperApplyAria,
	swiperInit,
	swiperPaginationRender,
	swiperResize,
} from './swiper-callbacks';
import applyPaddingForStackBlock from './utils';

if ( typeof window !== 'undefined' ) {
	const initializeSlideshows = root => {
		const slideshowBlocks = root.querySelectorAll( '.wp-block-jetpack-slideshow' );

		slideshowBlocks.forEach( slideshowBlock => {
			if ( slideshowBlock.getAttribute( 'data-jetpack-block-initialized' ) === 'true' ) {
				return;
			}

			const { autoplay, delay, effect } = slideshowBlock.dataset;
			const prefersReducedMotion = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
			const shouldAutoplay = autoplay && ! prefersReducedMotion;
			const slideshowContainer = slideshowBlock.querySelector(
				'.wp-block-jetpack-slideshow_container'
			);
			let pendingRequestAnimationFrame = null;
			createSwiper(
				slideshowContainer,
				{
					autoplay: shouldAutoplay
						? {
								delay: delay * 1000,
								disableOnInteraction: false,
							}
						: false,
					effect,
					init: true,
					initialSlide: 0,
					loop: false,
					// Keep a swipe over a linked slide from following the link.
					preventClicks: true,
					keyboard: {
						enabled: true,
						onlyInViewport: true,
					},
					pagination: {
						el: '.swiper-pagination',
						clickable: true,
						type: 'custom',
						renderCustom: paginationCustomRender,
					},
				},
				{
					init: swiperInit,
					imagesReady: swiperResize,
					paginationRender: swiperPaginationRender,
					transitionEnd: swiperApplyAria,
				}
			)
				.then( swiper => {
					new ResizeObserver( () => {
						if ( pendingRequestAnimationFrame ) {
							cancelAnimationFrame( pendingRequestAnimationFrame );
							pendingRequestAnimationFrame = null;
						}
						pendingRequestAnimationFrame = requestAnimationFrame( () => {
							swiperResize( swiper );
							swiper.update();
						} );
					} ).observe( swiper.el );
				} )
				.catch( () => {
					slideshowBlock
						.querySelector( '.wp-block-jetpack-slideshow_container' )
						.classList.add( 'wp-swiper-initialized' );
				} );

			slideshowBlock.setAttribute( 'data-jetpack-block-initialized', 'true' );
		} );
	};

	domReady( function () {
		applyPaddingForStackBlock();

		initializeSlideshows( document );

		// Blog Posts appends whole articles for both Load More and infinite scroll.
		document
			.querySelectorAll(
				'.wp-block-newspack-blocks-homepage-articles.has-more-button > [data-posts]'
			)
			.forEach( posts => {
				new MutationObserver( mutations => {
					for ( const { addedNodes } of mutations ) {
						addedNodes.forEach( node => {
							if ( node.nodeType === Node.ELEMENT_NODE ) {
								initializeSlideshows( node );
							}
						} );
					}
				} ).observe( posts, { childList: true } );
			} );
	} );
}
