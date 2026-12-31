import { useQuery } from '@tanstack/react-query';
import { useCallback } from '@wordpress/element';
import { todayIso, videoPlaysQueryOptions } from './use-stats';
import type { VideoPlaysResponse } from './use-stats';

export const VIDEO_STATS_DAYS = 30;

export type VideoStats = {
	views: number;
	impressions: number;
	watchTimeSeconds: number;
};

/**
 * Sum one video's rows across every day in the response. A video without
 * activity has no rows at all, so no match means zeros, not missing data.
 *
 * @param response - One `stats/video-plays` response.
 * @param videoId  - Attachment ID of the video.
 * @return The video's totals for the window.
 */
export function selectVideoStats(
	response: VideoPlaysResponse | undefined,
	videoId: string
): VideoStats {
	const totals: VideoStats = { views: 0, impressions: 0, watchTimeSeconds: 0 };
	for ( const day of Object.values( response?.days ?? {} ) ) {
		for ( const entry of day.data ?? [] ) {
			if ( String( entry.post_id ) !== videoId ) {
				continue;
			}
			totals.views += entry.views ?? 0;
			totals.impressions += entry.impressions ?? 0;
			// WPCOM reports watch time in hours.
			totals.watchTimeSeconds += ( entry.watch_time ?? 0 ) * 3600;
		}
	}
	return totals;
}

/**
 * One video's totals for the last 30 days.
 *
 * Reads the same query as the Stats tab's default range, so the two screens
 * agree and share a cache entry. WPCOM also has a `stats/video/{id}` endpoint,
 * but it rejects sites without the Jetpack Stats module, which standalone
 * VideoPress sites don't have.
 *
 * @param videoId - Attachment ID of the video.
 * @return The totals and the query state.
 */
export function useVideoStats( videoId: string ) {
	const select = useCallback(
		( response: VideoPlaysResponse ) => selectVideoStats( response, videoId ),
		[ videoId ]
	);

	return useQuery( {
		...videoPlaysQueryOptions( { num: VIDEO_STATS_DAYS, date: todayIso() } ),
		select,
	} );
}
