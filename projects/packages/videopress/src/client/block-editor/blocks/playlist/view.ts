/**
 * WordPress dependencies
 */
import domReady from '@wordpress/dom-ready';
import { decodeEntities } from '@wordpress/html-entities';
/**
 * Internal dependencies
 */
import { isAllowedOrigin } from '../../../lib/videopress-allowed-origins';
import { fetchLiveMetadata } from './fetch-live-metadata';
import './view.scss';

type PlayerEventMessage = {
	event?: string;
	id?: string;
};

const EMBED_PATH = /^\/embed\/[a-zA-Z0-9]{8}$/;

/**
 * Parse a playlist entry's embed URL, accepting only a VideoPress player address.
 *
 * @param embedUrl - The entry's `data-embed-url` value.
 * @return The parsed URL, or null when it is not a VideoPress embed URL.
 */
function parseEmbedUrl( embedUrl: string | undefined ): URL | null {
	let url: URL;
	try {
		url = new URL( embedUrl ?? '' );
	} catch {
		return null;
	}

	// Check the protocol too: a blob: URL reports the origin it was created in.
	return url.protocol === 'https:' &&
		url.origin === 'https://videopress.com' &&
		EMBED_PATH.test( url.pathname )
		? url
		: null;
}

/**
 * Replace the server-rendered fallbacks with live video data: each entry's
 * title and poster (and the now-playing title) always reflect the videos'
 * current metadata rather than anything stored with the block.
 *
 * @param root - The block wrapper element.
 * @return Promise resolving once every entry has been processed.
 */
export function hydratePlaylistMetadata( root: HTMLElement ): Promise< void[] > {
	const entries = Array.from(
		root.querySelectorAll< HTMLElement >( '.videopress-playlist__select' )
	);

	return Promise.all(
		entries.map( async entry => {
			const guid = entry.dataset.guid;
			if ( ! guid ) {
				return;
			}

			const result = await fetchLiveMetadata( guid );
			if ( 'locked' === result ) {
				// Show the server-rendered lock placeholder in the thumbnail, and
				// reuse its translated label as the entry title in place of the
				// positional fallback.
				entry.classList.add( 'is-locked' );
				const lockLabel = entry.querySelector(
					'.videopress-playlist__entry-lock-label'
				)?.textContent;
				if ( lockLabel ) {
					entry.dataset.title = lockLabel;
					const titleElement = entry.querySelector( '.videopress-playlist__entry-title' );
					if ( titleElement ) {
						titleElement.textContent = lockLabel;
					}
				}
				return;
			}
			if ( ! result ) {
				return;
			}
			entry.classList.remove( 'is-locked' );
			const metadata = result;

			if ( typeof metadata.title === 'string' && metadata.title ) {
				// The API returns titles HTML-encoded; decode them like the editor does.
				const title = decodeEntities( metadata.title );
				entry.dataset.title = title;
				const titleElement = entry.querySelector( '.videopress-playlist__entry-title' );
				if ( titleElement ) {
					titleElement.textContent = title;
				}
			}

			if ( typeof metadata.poster === 'string' && metadata.poster ) {
				const thumb = entry.querySelector( '.videopress-playlist__entry-thumb' );
				if ( thumb ) {
					let image = thumb.querySelector( 'img' );
					if ( ! image ) {
						image = document.createElement( 'img' );
						image.alt = '';
						image.loading = 'lazy';
						thumb.prepend( image );
					}
					if ( image.src !== metadata.poster ) {
						image.src = metadata.poster;
					}
				}
			}
		} )
	);
}

/**
 * Wire up one Video Playlist block on the front end.
 *
 * Clicking an entry loads its video into the player; when "Autoplay next"
 * is on, a `videopress_ended` message from the player advances to the
 * following entry. Titles and posters are hydrated from live video data;
 * the numeric meta lines and counters are server-rendered. A block without
 * a player renders its entries as plain links and only gets the hydration;
 * one whose player is hidden until needed reveals it on the first click.
 *
 * @param root - The block wrapper element.
 */
export function initPlaylistBlock( root: HTMLElement ) {
	const entries = Array.from(
		root.querySelectorAll< HTMLElement >( '.videopress-playlist__select' )
	);

	if ( ! entries.length ) {
		return;
	}

	/*
	 * While more entries hide beyond the scroll position — below it in the
	 * capped side rail, past its trailing edge in the horizontal strip — the
	 * list carries a class that shows the matching fade.
	 */
	const list = root.querySelector< HTMLElement >( '.videopress-playlist__list' );
	const entriesContainer = root.querySelector< HTMLElement >( '.videopress-playlist__entries' );
	const updateScrollHint = () => {
		if ( ! list || ! entriesContainer ) {
			return;
		}
		const moreBelow =
			entriesContainer.scrollHeight - entriesContainer.scrollTop - entriesContainer.clientHeight >
			1;
		// scrollLeft is negative in right-to-left scrollers.
		const moreInline =
			entriesContainer.scrollWidth -
				Math.abs( entriesContainer.scrollLeft ) -
				entriesContainer.clientWidth >
			1;
		list.classList.toggle( 'has-more-videos', moreBelow || moreInline );
	};
	entriesContainer?.addEventListener( 'scroll', updateScrollHint, { passive: true } );
	updateScrollHint();

	// Fire-and-forget: the list is usable with the server-rendered fallbacks
	// while (or if) the live metadata lookups are still pending. Hydrated
	// posters can change entry heights, so refresh the scroll hint after.
	hydratePlaylistMetadata( root ).then( updateScrollHint );

	const player = root.querySelector< HTMLIFrameElement >( '.videopress-playlist__iframe' );
	if ( ! player ) {
		return;
	}

	const listProgress = root.querySelector( '.videopress-playlist__list-progress' );
	const stage = root.querySelector< HTMLElement >( '.videopress-playlist__stage' );

	let currentIndex = Math.max(
		0,
		entries.findIndex( entry => entry.classList.contains( 'is-current' ) )
	);

	const activate = ( index: number ) => {
		const entry = entries[ index ];
		const embedUrl = parseEmbedUrl( entry?.dataset.embedUrl );
		if ( ! entry || ! embedUrl ) {
			return;
		}

		currentIndex = index;
		if ( stage?.hidden ) {
			stage.hidden = false;
			root.classList.remove( 'hide-player' );
		}
		player.src = embedUrl.href;

		entries.forEach( ( other, i ) => {
			other.classList.toggle( 'is-current', i === index );
			if ( i === index ) {
				other.setAttribute( 'aria-current', 'true' );
			} else {
				other.removeAttribute( 'aria-current' );
			}
		} );

		if ( listProgress && entry.dataset.progress ) {
			listProgress.textContent = entry.dataset.progress;
		}
	};

	entries.forEach( ( entry, index ) => {
		entry.addEventListener( 'click', () => activate( index ) );
	} );

	if ( root.dataset.autoplayNext !== '1' ) {
		return;
	}

	window.addEventListener( 'message', ( event: MessageEvent< PlayerEventMessage > ) => {
		if ( ! isAllowedOrigin( event.origin ) || event.source !== player.contentWindow ) {
			return;
		}

		const { event: eventName, id } = event.data || {};

		// React only to the end of the video this playlist is showing.
		if (
			eventName !== 'videopress_ended' ||
			! id ||
			id !== entries[ currentIndex ]?.dataset.guid
		) {
			return;
		}

		if ( currentIndex + 1 < entries.length ) {
			activate( currentIndex + 1 );
		} else if ( root.dataset.loop === '1' ) {
			activate( 0 );
		}
	} );
}

/**
 * Initialize every playlist block on the page: the Video Playlist block and
 * the Latest Videos Playlist block share this script and markup.
 */
export function initAllPlaylistBlocks() {
	document
		.querySelectorAll< HTMLElement >(
			'.wp-block-videopress-playlist, .wp-block-videopress-latest-videos-playlist'
		)
		.forEach( initPlaylistBlock );
}

domReady( initAllPlaylistBlocks );
