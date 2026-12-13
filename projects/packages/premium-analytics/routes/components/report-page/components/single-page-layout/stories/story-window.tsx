/**
 * External dependencies
 */
import { useCallback, useMemo, useState } from '@wordpress/element';

export type StoryWindowArgs = {
	/*
	 * The preset the page opens on, as the URL carries it.
	 */
	preset: 'last-7-days' | 'last-30-days' | 'all-time';

	/*
	 * Where All time starts, as the summary states it; undefined while it resolves.
	 */
	allTimeStart?: string;
};

/**
 * The item the page's controls edit, as the stage keeps it: the report window the page
 * writes to the URL and the All time anchor.
 *
 * @param {StoryWindowArgs} args - The args.
 * @return The item and its change handler.
 */
export function useStoryWindow( { preset, allTimeStart }: StoryWindowArgs ) {
	const [ reportParams, setReportParams ] = useState< Record< string, unknown > >( { preset } );

	const data = useMemo( () => ( { reportParams, allTimeStart } ), [ reportParams, allTimeStart ] );

	const onChange = useCallback( ( edits: Record< string, unknown > ) => {
		if ( edits.reportParams ) {
			setReportParams( edits.reportParams as Record< string, unknown > );
		}
	}, [] );

	return { data, onChange };
}
