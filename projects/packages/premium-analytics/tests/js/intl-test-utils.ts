const UTC_OFFSET = /^[+-]\d{2}:?\d{2}$/;

/**
 * Make `Intl.DateTimeFormat` reject UTC-offset zones, as runtimes before Chrome 120 do.
 *
 * @return Puts the real constructor back.
 */
export function rejectOffsetTimeZones(): () => void {
	const RealDateTimeFormat = Intl.DateTimeFormat;

	/**
	 * Throws on an offset zone, otherwise builds the real formatter.
	 *
	 * @param locales - Passed through.
	 * @param options - Passed through.
	 * @return The real formatter.
	 */
	function DateTimeFormat( locales?: string | string[], options?: Intl.DateTimeFormatOptions ) {
		if ( options?.timeZone && UTC_OFFSET.test( options.timeZone ) ) {
			throw new RangeError( `Invalid time zone specified: ${ options.timeZone }` );
		}

		return new RealDateTimeFormat( locales, options );
	}

	Object.setPrototypeOf( DateTimeFormat, RealDateTimeFormat );
	DateTimeFormat.prototype = RealDateTimeFormat.prototype;
	Intl.DateTimeFormat = DateTimeFormat as unknown as typeof Intl.DateTimeFormat;

	return () => {
		Intl.DateTimeFormat = RealDateTimeFormat;
	};
}
