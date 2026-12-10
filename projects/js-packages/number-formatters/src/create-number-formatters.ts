import { FALLBACK_LOCALE } from './constants.ts';
import {
	numberFormatCurrency,
	getCurrencyObject as getCurrencyObjectFromCurrencyFormatter,
} from './number-format-currency/index.ts';
import { numberFormat, numberFormatCompact } from './number-format.ts';
import type {
	CurrencyObject,
	CurrencyOverride,
	FormatCurrency,
	FormatNumber,
	GetCurrencyObject,
} from './types.ts';

declare global {
	interface Window {
		wp?: {
			date?: {
				getSettings?: () => {
					l10n?: {
						locale?: string;
					};
				};
			};
		};
	}
}

export interface NumberFormatters {
	/**
	 * Sets the locale for number formatting
	 * @param locale - The locale to use for formatting
	 */
	setLocale( locale: string ): void;

	/**
	 * Sets the user's geo location for currency formatting if available
	 * @param geoLocation - The geo location to use for formatting
	 */
	setGeoLocation( geoLocation: string ): void;

	/**
	 * Sets a dynamic map of per-currency overrides used by currency formatting.
	 *
	 * Typical use: load `{ "IDR": { "decimal": 0 } }` from the WPCOM currencies
	 * endpoint at app boot and pass the parsed object here. Each entry can carry
	 * a `symbol` and/or `decimal` (the smallest-unit exponent), and additional
	 * fields may be added to `CurrencyOverride` in the future.
	 *
	 * If this setter is never called, the package falls back to the hard-coded
	 * defaults shipped with the package, preserving previous behavior.
	 *
	 * When called with a partial map, missing currencies or fields fall back to
	 * the hard-coded defaults — passing `{ IDR: { decimal: 0 } }` does not clear
	 * the default IDR symbol, for example.
	 * @param overrides - Map of currency code to override settings
	 */
	setCurrencyOverrides( overrides: Record< string, CurrencyOverride > ): void;

	/**
	 * Formats numbers using locale settings and/or passed options.
	 * @param  number                     - The number to format.
	 * @param  params                     - The parameters for the formatter.
	 * @param  params.decimals            - The number of decimal places to display.
	 * @param  params.forceLatin          - Whether to force the Latin script.
	 * @param  params.numberFormatOptions - Additional options to pass to the formatter.
	 * @return {string} Formatted number as string, or original number as string if formatting fails.
	 */
	formatNumber: FormatNumber;

	/**
	 * Formats numbers using locale settings and/or passed options, with a compact notation.
	 * Convenience method for formatting numbers in a compact notation e.g. 1K, 1M, etc.
	 * Basically sets `notation: 'compact'` and `maximumFractionDigits: 1` in the options.
	 * Everything is overridable by passing the `numberFormatOptions` option.
	 * If you want more digits, pass `maximumFractionDigits: 2`.
	 * @param  number                     - The number to format.
	 * @param  params                     - The parameters for the formatter.
	 * @param  params.decimals            - The number of decimal places to display.
	 * @param  params.forceLatin          - Whether to force the Latin script.
	 * @param  params.numberFormatOptions - Additional options to pass to the formatter.
	 * @return {string} Formatted number as string, or original number as string if formatting fails.
	 */
	formatNumberCompact: FormatNumber;

	/**
	 * Formats money with a given currency code.
	 *
	 * The currency will define the properties to use for this formatting, but
	 * those properties can be overridden using the options. Be careful when doing
	 * this.
	 *
	 * For currencies that include decimals, this will always return the amount
	 * with decimals included, even if those decimals are zeros. To exclude the
	 * zeros, use the `stripZeros` option. For example, the function will normally
	 * format `10.00` in `USD` as `$10.00` but when this option is true, it will
	 * return `$10` instead.
	 *
	 * Since rounding errors are common in floating point math, sometimes a price
	 * is provided as an integer in the smallest unit of a currency (eg: cents in
	 * USD or yen in JPY). Set the `isSmallestUnit` to change the function to
	 * operate on integer numbers instead. If this option is not set or false, the
	 * function will format the amount `1025` in `USD` as `$1,025.00`, but when the
	 * option is true, it will return `$10.25` instead.
	 *
	 * If the number is NaN, it will be treated as 0.
	 *
	 * If the currency code is not known, this will assume a default currency
	 * similar to USD.
	 *
	 * If `isSmallestUnit` is set and the number is not an integer, it will be
	 * rounded to an integer.
	 * @param  number                   - The number to format.
	 * @param  currency                 - The currency to format.
	 * @param  options                  - The options for the formatter.
	 * @param  options.stripZeros       - Whether to strip zeros.
	 * @param  options.isSmallestUnit   - Whether the number is the smallest unit of a currency.
	 * @param  options.signForPositive  - Whether to show the sign for positive numbers.
	 * @param  options.forceLatin       - Whether to force the latin locale.
	 * @param  options.isolateDirection - Whether to wrap a signed result in bidi isolation characters.
	 * @return {string} A formatted string.
	 */
	formatCurrency: FormatCurrency;

	/**
	 * Returns a formatted price object which can be used to manually render a
	 * formatted currency (eg: if you wanted to render the currency symbol in a
	 * different font size).
	 *
	 * The currency will define the properties to use for this formatting, but
	 * those properties can be overridden using the options. Be careful when doing
	 * this.
	 *
	 * For currencies that include decimals, this will always return the amount
	 * with decimals included, even if those decimals are zeros. To exclude the
	 * zeros, use the `stripZeros` option. For example, the function will normally
	 * format `10.00` in `USD` as `$10.00` but when this option is true, it will
	 * return `$10` instead.
	 *
	 * Since rounding errors are common in floating point math, sometimes a price
	 * is provided as an integer in the smallest unit of a currency (eg: cents in
	 * USD or yen in JPY). Set the `isSmallestUnit` to change the function to
	 * operate on integer numbers instead. If this option is not set or false, the
	 * function will format the amount `1025` in `USD` as `$1,025.00`, but when the
	 * option is true, it will return `$10.25` instead.
	 *
	 * Note that the `integer` return value of this function is not a number, but a
	 * locale-formatted string which may include symbols like spaces, commas, or
	 * periods as group separators. Similarly, the `fraction` property is a string
	 * that contains the decimal separator.
	 *
	 * If the number is NaN, it will be treated as 0.
	 *
	 * If the currency code is not known, this will assume a default currency
	 * similar to USD.
	 *
	 * If `isSmallestUnit` is set and the number is not an integer, it will be
	 * rounded to an integer.
	 * @param  number                  - The number to format.
	 * @param  currency                - The currency to format.
	 * @param  options                 - The options for the formatter.
	 * @param  options.stripZeros      - Whether to strip zeros.
	 * @param  options.isSmallestUnit  - Whether the number is the smallest unit of a currency.
	 * @param  options.signForPositive - Whether to show the sign for positive numbers.
	 * @param  options.forceLatin      - Whether to force the latin locale.
	 * @return {CurrencyObject} A formatted price object.
	 */
	getCurrencyObject: GetCurrencyObject;
}

// Every number formats through this, so a name resolves once.
const supportedLocales = new Map< string, string >();

/**
 * The nearest locale `Intl.NumberFormat` supports for a WordPress or browser locale name.
 *
 * WordPress names locales with underscores and its own variants (`zh_TW`, `pt_PT_ao90`). Dropping
 * everything after the language would lose the script: `zh_TW` would format as `zh`, Simplified.
 * So subtags are dropped from the right instead, until the rest is a supported tag.
 *
 * @param locale - The locale name.
 * @return The supported tag, or undefined when no part of the name is supported.
 */
function toSupportedLocale( locale: string ): string | undefined {
	const known = supportedLocales.get( locale );

	if ( known ) {
		return known;
	}

	const parts = locale.replace( /_/g, '-' ).split( '-' );
	let tag: string | undefined;

	while ( parts.length && tag === undefined ) {
		const candidate = parts.join( '-' );

		try {
			// The tag itself, not Intl's canonical form: canonicalizing turns `en-US-posix` into
			// `en-US-u-va-posix`, which the `-u-nu-latn` suffix for `forceLatin` cannot follow.
			if ( Intl.NumberFormat.supportedLocalesOf( candidate ).length ) {
				tag = candidate;
			}
		} catch {
			// Not a well-formed tag yet; keep dropping subtags.
		}

		parts.pop();
	}

	// Only a hit is kept: a miss is cheap to repeat, and a lookup that failed because Intl
	// was unavailable for a moment must not stick.
	if ( tag ) {
		supportedLocales.set( locale, tag );
	}

	return tag;
}

/**
 * Creates a NumberFormatters instance that provides number and currency formatting functionality with locale awareness
 * @return {NumberFormatters} A NumberFormatters instance
 */
function createNumberFormatters(): NumberFormatters {
	let localeState: string | undefined;
	let geoLocationState: string | undefined;
	let currencyOverridesState: Record< string, CurrencyOverride > | undefined;

	const setLocale = ( locale: string ): void => {
		localeState = locale;
	};

	const setCurrencyOverrides = ( overrides: Record< string, CurrencyOverride > ): void => {
		currencyOverridesState = overrides;
	};

	/**
	 * Returns the locales to try, in order: the module's, the WP user's and the browser's.
	 *
	 * @return {(string|undefined)[]} The candidate locales, unset ones as `undefined`.
	 */
	const getLocaleCandidates = (): ( string | undefined )[] => {
		// Accessing the user's locale from `@wordpress/date` package.
		// This is a bit hacky but it's better than importing `@wordpress/date` and using its `getSettings` function,
		// because it drags moment.js with it even though we don't need it here.
		const localeFromUserSettings =
			typeof window !== 'undefined' ? window.wp?.date?.getSettings?.()?.l10n?.locale : undefined;

		const localeFromNavigator =
			typeof window !== 'undefined' ? window?.navigator?.language : undefined;

		return [ localeState, localeFromUserSettings, localeFromNavigator ];
	};

	/**
	 * Returns the locale defined on the module instance (through `setLocale`)
	 * or the "fallback locale" if no locale has been set.
	 *
	 * The "fallback locale" is defined as:
	 * - the current WP user locale, if available through `@wordpress/date` settings (assuming this runs in a WordPress context)
	 * - or the browser locale, if available through `window.navigator.language`
	 * - or the fallback locale constant (`FALLBACK_LOCALE`)
	 *
	 * @return {string} The locale to use for formatting.
	 */
	const getBrowserSafeLocale = (): string => {
		for ( const candidate of getLocaleCandidates() ) {
			const locale = candidate && toSupportedLocale( candidate );

			if ( locale ) {
				return locale;
			}
		}

		return FALLBACK_LOCALE;
	};

	/**
	 * Returns the first locale asked for, even one the browser has no number data for.
	 *
	 * @return {string} The locale the surrounding text is in.
	 */
	const getTextLocale = (): string => getLocaleCandidates().find( Boolean ) ?? FALLBACK_LOCALE;

	const setGeoLocation = ( geoLocation: string ): void => {
		geoLocationState = geoLocation;
	};

	const formatNumber: FormatNumber = (
		number,
		{ decimals = 0, forceLatin = true, numberFormatOptions = {} } = {}
	): string => {
		try {
			const formatter = numberFormat( {
				browserSafeLocale: getBrowserSafeLocale(),
				decimals,
				forceLatin,
				numberFormatOptions,
			} );

			return formatter.format( number );
		} catch {
			return String( number );
		}
	};

	const formatNumberCompact: FormatNumber = (
		number,
		{ decimals = 0, forceLatin = true, numberFormatOptions = {} } = {}
	): string => {
		try {
			const formatter = numberFormatCompact( {
				browserSafeLocale: getBrowserSafeLocale(),
				decimals,
				forceLatin,
				numberFormatOptions,
			} );

			return formatter.format( number );
		} catch {
			return String( number );
		}
	};

	const formatCurrency: FormatCurrency = (
		number,
		currency,
		{
			stripZeros = false,
			decimals,
			isSmallestUnit = false,
			signForPositive = false,
			forceLatin = true,
			isolateDirection = true,
		} = {}
	): string => {
		return numberFormatCurrency( {
			number,
			currency,
			browserSafeLocale: getBrowserSafeLocale(),
			stripZeros,
			decimals,
			isSmallestUnit,
			signForPositive,
			geoLocation: geoLocationState,
			forceLatin,
			currencyOverrides: currencyOverridesState,
			isolateDirection,
			textLocale: getTextLocale(),
		} );
	};

	const getCurrencyObject: GetCurrencyObject = (
		number,
		currency,
		{
			stripZeros = false,
			decimals,
			isSmallestUnit = false,
			signForPositive = false,
			forceLatin = true,
		} = {}
	): CurrencyObject => {
		return getCurrencyObjectFromCurrencyFormatter( {
			number,
			currency,
			browserSafeLocale: getBrowserSafeLocale(),
			stripZeros,
			decimals,
			isSmallestUnit,
			signForPositive,
			geoLocation: geoLocationState,
			forceLatin,
			currencyOverrides: currencyOverridesState,
		} );
	};

	return {
		setLocale,
		setGeoLocation,
		setCurrencyOverrides,
		formatNumber,
		formatNumberCompact,
		formatCurrency,
		getCurrencyObject,
	};
}

export default createNumberFormatters;
