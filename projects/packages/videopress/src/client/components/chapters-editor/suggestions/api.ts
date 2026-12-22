/**
 * Client for the package route that forwards AI chapter suggestion requests to WordPress.com.
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * A suggested chapter, as WordPress.com returns it.
 */
export type SuggestedChapter = {
	/** Start, in whole seconds. */
	start: number;
	/** Chapter title. */
	title: string;
};

/**
 * Where the video's suggestion stands.
 */
export type ChapterSuggestionsStatus =
	'none' | 'pending' | 'available' | 'not_available' | 'dismissed';

/**
 * The route's answer.
 */
export type ChapterSuggestionsResponse = {
	/** Whether the site may get suggestions at all. */
	enabled: boolean;
	/** Where the video's suggestion stands. */
	status: ChapterSuggestionsStatus;
	/** The suggested chapters, when `status` is `available`. */
	chapters?: SuggestedChapter[];
	/** Why there is no suggestion, when `status` is `not_available`. */
	reason?: string;
};

const request = ( guid: string, method: 'GET' | 'POST' | 'DELETE' ) =>
	apiFetch< ChapterSuggestionsResponse >( {
		path: `/wpcom/v2/videopress/${ encodeURIComponent( guid ) }/chapter-suggestions`,
		method,
	} );

/**
 * Read the video's suggestion.
 *
 * @param guid - The video's VideoPress guid.
 * @return Where the suggestion stands.
 */
export const fetchChapterSuggestions = ( guid: string ) => request( guid, 'GET' );

/**
 * Ask for a suggestion: restores a dismissed one, or starts making one.
 *
 * @param guid - The video's VideoPress guid.
 * @return Where the suggestion stands.
 */
export const requestChapterSuggestions = ( guid: string ) => request( guid, 'POST' );

/**
 * Dismiss the suggestion, so it isn't offered again until asked for.
 *
 * @param guid - The video's VideoPress guid.
 * @return Where the suggestion stands.
 */
export const dismissChapterSuggestions = ( guid: string ) => request( guid, 'DELETE' );
