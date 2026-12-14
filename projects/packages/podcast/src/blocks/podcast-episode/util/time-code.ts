export const convertSecondsToTimeCode = ( seconds: number | string ): string => {
	const total = Math.max( 0, Math.floor( Number( seconds ) || 0 ) );
	const h = Math.floor( total / 3600 );
	const m = Math.floor( ( total % 3600 ) / 60 );
	const s = total % 60;
	const mm = String( m ).padStart( 2, '0' );
	const ss = String( s ).padStart( 2, '0' );
	return h > 0 ? `${ String( h ).padStart( 2, '0' ) }:${ mm }:${ ss }` : `${ mm }:${ ss }`;
};

export const formatSecondsLabel = ( seconds: number | string ): string => {
	const numeric = Number( seconds );
	const total = Math.floor( Math.max( 0, Number.isFinite( numeric ) ? numeric : 0 ) );
	const hours = Math.floor( total / 3600 );
	const minutes = Math.floor( ( total % 3600 ) / 60 );
	const secs = total % 60;
	const ss = String( secs ).padStart( 2, '0' );
	return hours > 0
		? `${ hours }:${ String( minutes ).padStart( 2, '0' ) }:${ ss }`
		: `${ minutes }:${ ss }`;
};
