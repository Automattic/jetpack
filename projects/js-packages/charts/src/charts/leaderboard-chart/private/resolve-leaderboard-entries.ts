import type { LeaderboardEntry } from '../../../types';

export type ResolvedLeaderboardEntry = LeaderboardEntry & { currentShare: number };

const toShare = ( value: number, max: number ) => ( max === 0 ? 0 : ( value / max ) * 100 );

const toDelta = ( currentValue: number, previousValue: number | undefined ) => {
	if ( previousValue == null ) {
		return undefined;
	}
	if ( previousValue === 0 ) {
		return currentValue === 0 ? 0 : undefined;
	}
	return ( ( currentValue - previousValue ) / Math.abs( previousValue ) ) * 100;
};

/**
 * Fills in the shares and deltas an entry omits, derived from its values.
 *
 * @param data                    - Leaderboard entries; passed shares and delta win over derived ones.
 * @param options                 - Resolver options.
 * @param options.includePrevious - Whether previous values count toward the shared max.
 * @param options.clampNegative   - Whether a negative share draws as an empty bar instead of below zero.
 * @param options.scaledCount     - Leading entries that set the shared max; later ones draw against it, up to a full bar.
 * @return Entries with `currentShare` always set.
 */
export function resolveLeaderboardEntries(
	data: LeaderboardEntry[],
	{
		includePrevious,
		clampNegative = false,
		scaledCount = data.length,
	}: { includePrevious: boolean; clampNegative?: boolean; scaledCount?: number }
): ResolvedLeaderboardEntry[] {
	const magnitude = clampNegative ? ( value: number ) => Math.max( value, 0 ) : Math.abs;
	const clamp = ( share: number ) => ( clampNegative ? Math.max( share, 0 ) : share );

	// A heading starts a section with a max of its own, which the entries past `scaledCount` draw against too.
	const sectionOf: number[] = [];
	const maxes: number[] = [ 0 ];
	data.forEach( ( { currentValue, previousValue, heading }, index ) => {
		if ( heading && index > 0 ) {
			maxes.push( 0 );
		}
		const section = maxes.length - 1;
		sectionOf.push( section );
		if ( heading || index >= scaledCount ) {
			return;
		}
		const previous = includePrevious && previousValue != null ? magnitude( previousValue ) : 0;
		maxes[ section ] = Math.max( maxes[ section ], magnitude( currentValue ), previous );
	} );

	return data.map( ( entry, index ) => {
		const share = ( value: number ) => {
			if ( entry.heading ) {
				return 0;
			}
			const derived = toShare( value, maxes[ sectionOf[ index ] ] );
			return index < scaledCount ? derived : Math.max( -100, Math.min( 100, derived ) );
		};
		const passedOrDerivedPrevious =
			entry.previousShare ??
			( entry.previousValue != null ? share( entry.previousValue ) : undefined );
		const previousShare =
			passedOrDerivedPrevious !== undefined ? clamp( passedOrDerivedPrevious ) : undefined;
		const delta = entry.delta ?? toDelta( entry.currentValue, entry.previousValue );
		const figures =
			entry.figures &&
			Object.fromEntries(
				Object.entries( entry.figures ).map( ( [ id, figure ] ) => {
					const figureDelta = figure.delta ?? toDelta( figure.value, figure.previousValue );
					return [ id, { ...figure, ...( figureDelta !== undefined && { delta: figureDelta } ) } ];
				} )
			);

		return {
			...entry,
			currentShare: clamp( entry.currentShare ?? share( entry.currentValue ) ),
			...( previousShare !== undefined && { previousShare } ),
			...( delta !== undefined && { delta } ),
			...( figures && { figures } ),
		};
	} );
}
