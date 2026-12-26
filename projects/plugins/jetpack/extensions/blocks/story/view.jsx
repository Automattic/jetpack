import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';
import StoryPlayer from './player';
import { settingsFromSearch, settingsFromTemplate } from './settings';

function renderPlayer( rootElement, settings ) {
	if ( typeof rootElement === 'string' ) {
		rootElement = document.querySelectorAll( rootElement );
	}

	const slidesWrapper = rootElement.querySelector( '.wp-story-wrapper' );
	const metaWrapper = rootElement.querySelector( '.wp-story-meta' );

	let slides = [];
	if ( slidesWrapper && slidesWrapper.children.length > 0 ) {
		slides = parseSlides( slidesWrapper );
	}

	let metadata = {};
	if ( metaWrapper && metaWrapper.children.length > 0 ) {
		metadata = parseMeta( metaWrapper );
	}

	const id = parseId( rootElement );
	const container = document.querySelector( `[data-id='${ id }']` );

	if ( container ) {
		const root = createRoot( container );
		root.render(
			<StoryPlayer
				id={ id }
				slides={ slides }
				metadata={ metadata }
				disabled={ false }
				{ ...settings }
			/>
		);
	}
}

function parseSlides( slidesWrapper ) {
	const mediaElements = [ ...slidesWrapper.querySelectorAll( 'li > figure > :first-child' ) ];
	return mediaElements.map( element => ( {
		alt: element.getAttribute( 'alt' ) || element.getAttribute( 'title' ),
		mime: element.getAttribute( 'data-mime' ) || element.getAttribute( 'type' ),
		url: element.getAttribute( 'src' ),
		id: element.getAttribute( 'data-id' ),
		type: element.tagName.toLowerCase() === 'img' ? 'image' : 'video',
		srcset: element.getAttribute( 'srcset' ),
		sizes: element.getAttribute( 'sizes' ),
	} ) );
}

function parseMeta( metaWrapper ) {
	const siteIconElement = metaWrapper.querySelector( 'div:first-child > img' );
	const storyTitleElement = metaWrapper.querySelector( '.wp-story-title' );
	const siteIconUrl = siteIconElement && siteIconElement.src;
	const storyTitle = storyTitleElement && storyTitleElement.innerText;

	return {
		storyTitle,
		siteIconUrl,
	};
}

function parseId( rootElement ) {
	return rootElement.getAttribute( 'data-id' );
}

if ( typeof window !== 'undefined' ) {
	const settingsFromUrl = settingsFromSearch( window.location.search );

	domReady( function () {
		const storyBlocks = [ ...document.querySelectorAll( ':not(#debug-bar-wp-query) .wp-story' ) ];
		storyBlocks.forEach( storyBlock => {
			if ( storyBlock.getAttribute( 'data-block-initialized' ) === 'true' ) {
				return;
			}

			let settings = null;

			if ( storyBlocks.length === 1 ) {
				settings = {
					...settingsFromUrl,
				};
			}

			const templateJson = storyBlock.getAttribute( 'data-settings' );

			if ( templateJson ) {
				settings = {
					...settings,
					...settingsFromTemplate( templateJson ),
				};
			}

			renderPlayer( storyBlock, settings );
		} );
	} );
}
