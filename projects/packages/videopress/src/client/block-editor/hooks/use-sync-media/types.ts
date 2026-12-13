import { WPComV2VideopressPostMetaEndpointBodyProps } from '../../../types';
import {
	TrackProps,
	VideoBlockAttributes,
	VideoBlockSetAttributesProps,
	VideoGUID,
	VideoId,
} from '../../blocks/video/types';
import { VideoDataProps } from '../use-video-data/types';

export type UseSyncMedia = {
	forceInitialState: ( data: WPComV2VideopressPostMetaEndpointBodyProps ) => void;
	setAttributesToSync: VideoBlockSetAttributesProps;
	// Null until the video data loads.
	chaptersDescription: string | null;
	videoData: VideoDataProps;
	isRequestingVideoData: boolean;
	error: Error | null;
	isOverwriteChapterAllowed: boolean;
	isGeneratingPoster: boolean;
	posterError: string | null;
	retryPosterGeneration: () => Promise< void >;
	videoBelongToSite: boolean | null;
};

export type LoadedMediaState = {
	guid: VideoGUID;
	id: VideoId;
	data: VideoDataProps;
	// Values entered through setAttributesToSync since this data loaded.
	edits: VideoBlockAttributes;
};

export type ArrangeTracksAttributesProps = [ Array< TrackProps >, boolean ];
