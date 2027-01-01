/**
 * Merge several orders of overlapping items into one.
 *
 * Follows every order where they agree, and the order items were first seen in where they do not.
 *
 * @param {Array[]} orders - Lists of items, none of which repeats an item.
 * @return {Array} Every item once.
 */
export function mergeOrders< T >( orders: T[][] ): T[] {
	const items = [ ...new Set( orders.flat() ) ];
	const emptySets = () => new Map( items.map( item => [ item, new Set< T >() ] ) );

	// What comes later than each item in at least one order.
	const seenAfter = emptySets();
	for ( const order of orders ) {
		order.forEach( ( item, index ) => {
			order.slice( index + 1 ).forEach( later => seenAfter.get( item )!.add( later ) );
		} );
	}
	const isDisputed = ( a: T, b: T ) => seenAfter.get( a )!.has( b ) && seenAfter.get( b )!.has( a );

	// What must come later than each item in the result, directly or through other items.
	const placedAfter = emptySets();
	const placeBefore = ( item: T, later: T ) => {
		const isSettled =
			placedAfter.get( item )!.has( later ) || placedAfter.get( later )!.has( item );
		if ( isSettled ) {
			return;
		}
		const allLater = [ later, ...placedAfter.get( later )! ];
		for ( const [ other, after ] of placedAfter ) {
			if ( other === item || after.has( item ) ) {
				allLater.forEach( entry => after.add( entry ) );
			}
		}
	};
	const placePairs = ( order: T[], shouldPlace: ( a: T, b: T ) => boolean ) => {
		for ( let i = order.length - 2; i >= 0; i-- ) {
			for ( let j = i + 1; j < order.length; j++ ) {
				if ( shouldPlace( order[ i ], order[ j ] ) ) {
					placeBefore( order[ i ], order[ j ] );
				}
			}
		}
	};

	// Agreed pairs go first, so that a disputed pair can never override one.
	orders.forEach( order => placePairs( order, ( a, b ) => ! isDisputed( a, b ) ) );
	placePairs( items, isDisputed );

	const merged: T[] = [];
	const remaining = new Set( items );
	while ( remaining.size ) {
		const candidates = [ ...remaining ];
		const next = candidates.find(
			item => ! candidates.some( other => placedAfter.get( other )!.has( item ) )
		)!;
		merged.push( next );
		remaining.delete( next );
	}

	return merged;
}
