import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import apiFetch from '@wordpress/api-fetch';

export type ModuleSlug =
	'sharedaddy' | 'likes' | 'comment-likes' | 'comments' | 'gravatar-hovercards';

export type ModuleState = {
	active: boolean;
	available: boolean;
	requires_connection: boolean;
};

export type CommentColorScheme = 'light' | 'dark' | 'transparent';

export type Engagement = {
	modules: Record< ModuleSlug, ModuleState >;
	comments: { greeting: string; color_scheme: CommentColorScheme };
	stats: {
		comments_30_days: number;
		comments_approved: number;
		comments_pending: number;
		published_posts: number;
	};
	blocks: { sharing_buttons: boolean; like: boolean };
	is_block_theme: boolean;
	urls: { sharing_settings: string; discussion: string; comments: string; site_editor: string };
};

export type EngagementUpdate = {
	modules?: Partial< Record< ModuleSlug, boolean > >;
	comments?: Partial< Engagement[ 'comments' ] >;
};

const ENGAGEMENT_PATH = '/wpcom/v2/sharing-likes/engagement';

const ENGAGEMENT_KEY = [ 'social-engagement' ];

/**
 * Which engagement features are on, Comments options, and the Overview counts.
 *
 * @param enabled - Whether to fetch.
 * @return The query.
 */
export function useEngagement( enabled = true ) {
	return useQuery( {
		enabled,
		queryKey: ENGAGEMENT_KEY,
		// Preloaded with the page, and kept current by our own saves; no refetch as each tab mounts.
		staleTime: 60 * 1000,
		queryFn: () => apiFetch< Engagement >( { path: ENGAGEMENT_PATH } ),
	} );
}

/**
 * Apply a change to the cached engagement state.
 *
 * @param state  - Cached state.
 * @param change - Module switches and Comments options.
 * @return Updated state.
 */
function applyChange( state: Engagement, change: EngagementUpdate ): Engagement {
	const modules = { ...state.modules };
	for ( const [ slug, active ] of Object.entries( change.modules ?? {} ) ) {
		modules[ slug as ModuleSlug ] = { ...modules[ slug as ModuleSlug ], active };
	}
	return { ...state, modules, comments: { ...state.comments, ...change.comments } };
}

/**
 * The part of `state` that `change` touches, so a failed save can put back just that.
 *
 * @param state  - State before the change.
 * @param change - Module switches and Comments options.
 * @return The values the change replaced.
 */
function undoOf( state: Engagement, change: EngagementUpdate ): EngagementUpdate {
	const modules: EngagementUpdate[ 'modules' ] = {};
	for ( const slug of Object.keys( change.modules ?? {} ) as ModuleSlug[] ) {
		modules[ slug ] = state.modules[ slug ]?.active ?? false;
	}
	const comments: EngagementUpdate[ 'comments' ] = {};
	for ( const key of Object.keys( change.comments ?? {} ) as Array<
		keyof Engagement[ 'comments' ]
	> ) {
		Object.assign( comments, { [ key ]: state.comments[ key ] } );
	}
	return { modules, comments };
}

const UPDATE_KEY = [ 'social-engagement-update' ];

/**
 * Switch features on or off, or save Comments options. Changes show at once and several can be in flight;
 * a failed one puts back only what it changed.
 *
 * @param notices          - Callbacks for each change's outcome.
 * @param notices.onSaved  - Called with a change once saved.
 * @param notices.onFailed - Called with a change that could not be saved.
 * @return The mutation.
 */
export function useUpdateEngagement( {
	onSaved,
	onFailed,
}: {
	onSaved?: ( change: EngagementUpdate ) => void;
	onFailed?: ( change: EngagementUpdate ) => void;
} = {} ) {
	const queryClient = useQueryClient();

	return useMutation( {
		mutationKey: UPDATE_KEY,
		// One request at a time: concurrent module saves overwrite each other's active-modules list.
		scope: { id: 'social-engagement-update' },
		mutationFn: ( data: EngagementUpdate ) =>
			apiFetch< Engagement >( { path: ENGAGEMENT_PATH, method: 'POST', data } ),
		onMutate: async ( data: EngagementUpdate ) => {
			await queryClient.cancelQueries( { queryKey: ENGAGEMENT_KEY } );
			const previous = queryClient.getQueryData< Engagement >( ENGAGEMENT_KEY );
			if ( ! previous ) {
				return { undo: null };
			}
			queryClient.setQueryData< Engagement >( ENGAGEMENT_KEY, applyChange( previous, data ) );
			return { undo: undoOf( previous, data ) };
		},
		onError: ( _error, data, context ) => {
			const current = queryClient.getQueryData< Engagement >( ENGAGEMENT_KEY );
			if ( current && context?.undo ) {
				queryClient.setQueryData< Engagement >(
					ENGAGEMENT_KEY,
					applyChange( current, context.undo )
				);
			}
			onFailed?.( data );
		},
		onSuccess: ( next, data ) => {
			onSaved?.( data );
			// Another save still in flight would see its switch jump back; the last one to finish writes the cache.
			if ( queryClient.isMutating( { mutationKey: UPDATE_KEY } ) === 1 ) {
				queryClient.setQueryData( ENGAGEMENT_KEY, next );
			}
		},
	} );
}
