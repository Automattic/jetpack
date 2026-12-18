/**
 * External dependencies
 */
import { createContext, useCallback, useEffect, useMemo, useState } from 'react';
/**
 * Internal dependencies
 */
import { decodeStoryLocation, encodeStoryLocation } from './story-location-param';
import type { Decorator } from '@storybook/react';
import type { ReactNode } from 'react';

interface StoryLocation {
	initialHref: string;
	onNavigate: ( href: string ) => void;
}

/**
 * Where the story router starts and whom it tells about each move. Null on a story that does not
 * keep its location.
 */
export const storyLocation = createContext< StoryLocation | null >( null );

// Both read by manager.mjs, which keeps the location in the Storybook URL.
const STORY_LOCATION_EVENT = 'jetpack/story-location';
const STORY_LOCATION_PARAM = 'storyLocation';

// Where each story was left. The canvas URL names the story it loaded with and its location.
const hrefByStory = new Map< string, string >();
const canvasUrl = new URLSearchParams( globalThis.location?.search );
const loadedStoryId = canvasUrl.get( 'id' );
const loadedHref = decodeStoryLocation( canvasUrl.get( STORY_LOCATION_PARAM ) );

if ( loadedStoryId && loadedHref ) {
	hrefByStory.set( loadedStoryId, loadedHref );
}

/**
 * Tells the manager where a story is. Outside Storybook there is no channel.
 *
 * @param storyId - The story.
 * @param href    - The location of its router.
 */
function emitStoryLocation( storyId: string, href: string ): void {
	(
		globalThis as {
			__STORYBOOK_ADDONS_CHANNEL__?: {
				emit: ( event: string, story: { storyId: string; location: string | null } ) => void;
			};
		}
	 ).__STORYBOOK_ADDONS_CHANNEL__?.emit( STORY_LOCATION_EVENT, {
		storyId,
		location: href === '/' ? null : encodeStoryLocation( href ),
	} );
}

interface StoryLocationProviderProps {
	storyId: string;
	children: ReactNode;
}

function StoryLocationProvider( { storyId, children }: StoryLocationProviderProps ) {
	// Read once: from then on the router leads.
	const [ initialHref ] = useState( () => hrefByStory.get( storyId ) ?? '/' );
	const onNavigate = useCallback(
		( href: string ) => {
			hrefByStory.set( storyId, href );
			emitStoryLocation( storyId, href );
		},
		[ storyId ]
	);
	const value = useMemo( () => ( { initialHref, onNavigate } ), [ initialHref, onNavigate ] );

	// The manager drops the location when the story changes, so a story back on screen names it again.
	useEffect( () => emitStoryLocation( storyId, initialHref ), [ storyId, initialHref ] );

	return <storyLocation.Provider value={ value }>{ children }</storyLocation.Provider>;
}

/**
 * Keeps the location of the story router in the Storybook URL: a reload, or the link itself,
 * opens the story where it was left.
 */
export const withStoryLocation: Decorator = ( Story, { id, viewMode } ) =>
	// A docs page shows several stories under one URL.
	viewMode === 'story' ? (
		<StoryLocationProvider storyId={ id }>
			<Story />
		</StoryLocationProvider>
	) : (
		<Story />
	);
