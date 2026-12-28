import debugFactory from 'debug';
import { FALLBACK_CURRENCY } from '../constants.ts';
import { getCachedFormatter } from '../get-cached-formatter.ts';
import { defaultCurrencyOverrides } from './currencies.ts';
import type { CurrencyOverride, CurrencyObject, NumberFormatCurrencyParams } from '../types.ts';

const debug = debugFactory( 'number-formatters:number-format-currency' );

const FIRST_STRONG_ISOLATE = '\u2068';
const POP_DIRECTIONAL_ISOLATE = '\u2069';

/**
 * Unicode Bidirectional (Bidi) control marks used by CLDR / Intl.NumberFormat
 * to preserve proper sign positioning in RTL locales:
 * - \u200E: Left-to-Right Mark (LRM)
 * - \u200F: Right-to-Left Mark (RLM)
 * - \u061C: Arabic Letter Mark (ALM)
 */
const BIDI_MARKS = [ '\u200E', '\u200F', '\u061C' ];

/**
 * Checks whether a string represents a Unicode Bidirectional control mark.
 *
 * @param  value - The string value to check.
 * @return {boolean} True if the value is a Bidi control mark.
 */
const isBidiMark = ( value: string ): boolean => BIDI_MARKS.includes( value );

const RTL_SCRIPTS = [ 'Adlm', 'Arab', 'Hebr', 'Nkoo', 'Rohg', 'Syrc', 'Thaa' ];

const rtlLocales = new Map< string, boolean >();

/**
 * Checks whether a locale is written right to left, from its likely script.
 *
 * @param  locale - The locale to check, eg: `ckb` or `en-US`.
 * @return {boolean} True if the locale's script is right to left.
 */
const isRtlLocale = ( locale: string ): boolean => {
	let isRtl = rtlLocales.get( locale );

	if ( isRtl === undefined ) {
		try {
			const tag = locale.replace( /_/g, '-' );
			isRtl = RTL_SCRIPTS.includes( new Intl.Locale( tag ).maximize().script ?? '' );
		} catch {
			isRtl = false;
		}
		rtlLocales.set( locale, isRtl );
	}

	return isRtl;
};

/**
 * Retrieves the currency override for a given currency.
 *
 * If the currency is USD and the user is not in the US, it will return `US$`.
 *
 * Per-field merge order is: dynamic overrides (from `currencyOverrides`) → hard-coded defaults.
 * This means a caller can supply a partial map (eg: only `decimal`) without losing the
 * default `symbol`.
 * @param  currency          - The currency to get the override for.
 * @param  geoLocation       - The geo location of the user.
 * @param  currencyOverrides - Dynamic per-currency overrides supplied by the host application.
 * @return {CurrencyOverride | undefined} The currency override.
 */
function getCurrencyOverride(
	currency: string,
	geoLocation?: string,
	currencyOverrides?: Record< string, CurrencyOverride >
): CurrencyOverride | undefined {
	if ( currency === 'USD' && geoLocation && geoLocation !== '' && geoLocation !== 'US' ) {
		return { symbol: 'US$', ...currencyOverrides?.USD };
	}
	const defaultOverride = defaultCurrencyOverrides[ currency ];
	const dynamicOverride = currencyOverrides?.[ currency ];
	if ( ! defaultOverride && ! dynamicOverride ) {
		return undefined;
	}
	return { ...defaultOverride, ...dynamicOverride };
}

/**
 * Returns a valid currency code based on a shortlist of currency codes.
 * Only currencies from the shortlist are allowed. Everything else will fall back to `FALLBACK_CURRENCY`.
 * @param  currency          - The currency to get the valid currency for.
 * @param  geoLocation       - The geo location of the user.
 * @param  currencyOverrides - Dynamic per-currency overrides supplied by the host application.
 * @return {string} The valid currency.
 */
function getValidCurrency(
	currency: string,
	geoLocation?: string,
	currencyOverrides?: Record< string, CurrencyOverride >
): string {
	if ( ! getCurrencyOverride( currency, geoLocation, currencyOverrides ) ) {
		debug(
			`getValidCurrency was called with a non-existent currency "${ currency }"; falling back to ${ FALLBACK_CURRENCY }`
		);
		return FALLBACK_CURRENCY;
	}
	return currency;
}

/**
 * Returns a currency formatter for a given currency.
 * @param  params                   - The parameters for the currency formatter.
 * @param  params.number            - The number to format.
 * @param  params.currency          - The currency to format.
 * @param  params.browserSafeLocale - The browser safe locale.
 * @param  params.forceLatin        - Whether to force the latin locale.
 * @param  params.stripZeros        - Whether to strip zeros.
 * @param  params.decimals          - Number of decimal places to show in place of the currency's own.
 * @param  params.signForPositive   - Whether to show the sign for positive numbers.
 * @return {Intl.NumberFormat} The currency formatter.
 */
function getCurrencyFormatter( {
	number,
	currency,
	browserSafeLocale,
	forceLatin = true,
	stripZeros,
	decimals,
	signForPositive,
}: NumberFormatCurrencyParams ): Intl.NumberFormat {
	/**
	 * `numberingSystem` is an option to `Intl.NumberFormat` and is available
	 * in all major browsers according to
	 * https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Global_Objects/Intl/NumberFormat/NumberFormat#options
	 * but is not part of the TypeScript types in `es2020`:
	 *
	 * https://github.com/microsoft/TypeScript/blob/cfd472f7aa5a2010a3115263bf457b30c5b489f3/src/lib/es2020.intl.d.ts#L272
	 *
	 * However, it is part of the TypeScript types in `es5`:
	 *
	 * https://github.com/microsoft/TypeScript/blob/cfd472f7aa5a2010a3115263bf457b30c5b489f3/src/lib/es5.d.ts#L4310
	 *
	 * Apparently calypso uses `es2020` so we cannot use that option here right
	 * now. Instead, we will use the unicode extension to the locale, documented
	 * here:
	 *
	 * https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Global_Objects/Intl/Locale/numberingSystem#adding_a_numbering_system_via_the_locale_string
	 */
	const locale = `${ browserSafeLocale }${ forceLatin ? '-u-nu-latn' : '' }`;
	const numberFormatOptions: Intl.NumberFormatOptions = {
		style: 'currency',
		currency,
		...( decimals !== undefined && {
			maximumFractionDigits: decimals,
			minimumFractionDigits: decimals,
		} ),
		...( stripZeros &&
			Number.isInteger( number ) && {
				/**
				 * There's an option called `trailingZeroDisplay` but it does not yet work
				 * in FF so we have to strip zeros manually.
				 */
				maximumFractionDigits: 0,
				minimumFractionDigits: 0,
			} ),
		...( signForPositive && { signDisplay: 'exceptZero' } ),
	};
	return getCachedFormatter( {
		locale,
		options: numberFormatOptions,
	} );
}

/**
 * Hard-coded smallest-unit exponent overrides for currencies where browser ICU's
 * `maximumFractionDigits` disagrees with the API's smallest-unit encoding.
 *
 * This list exists as a safety net for callers that have not yet wired up the
 * dynamic `currencyOverrides` path (eg: the WPCOM currencies endpoint). Once a
 * host application provides overrides via `setCurrencyOverrides`, those take
 * precedence on a per-currency basis.
 *
 * Keep this list minimal — the backend is the source of truth for the API's
 * smallest-unit encoding, so adding speculative entries here risks silent
 * drift. Only add a currency once we've verified that browsers report a
 * value the API does not use.
 *
 * - IDR: modern Chrome / Node 24+ ICU reports 0; the API encodes with exponent 2.
 * - HUF: same browser/API divergence as IDR.
 */
const SMALLEST_UNIT_EXPONENT_OVERRIDES: Record< string, number > = {
	IDR: 2,
	HUF: 2,
};

/**
 * Returns the smallest unit exponent for a currency.
 *
 * Lookup order:
 * 1. The dynamic `currencyOverrides[currency].decimal` if a host application has supplied one (typically via `setCurrencyOverrides`).
 * 2. The hard-coded `SMALLEST_UNIT_EXPONENT_OVERRIDES` map.
 * 3. The browser-derived display precision (`fallback`).
 * @param currency          - The currency code (ISO 4217)
 * @param fallback          - The browser-derived precision to use when no override applies
 * @param currencyOverrides - Dynamic per-currency overrides supplied by the host application
 * @return number           - The smallest unit exponent
 */
function getSmallestUnitExponent(
	currency: string,
	fallback: number,
	currencyOverrides?: Record< string, CurrencyOverride >
): number {
	const dynamicDecimal = currencyOverrides?.[ currency ]?.decimal;
	if ( typeof dynamicDecimal === 'number' ) {
		return dynamicDecimal;
	}
	return SMALLEST_UNIT_EXPONENT_OVERRIDES[ currency ] ?? fallback;
}

/**
 * Returns `decimals` if every Intl engine accepts it as fraction digits, so a bad value falls
 * back to the currency's own precision instead of throwing.
 * @param  decimals - The requested number of decimal places.
 * @return {number | undefined} The decimals, or `undefined` to use the currency's own.
 */
function getValidDecimals( decimals?: number ): number | undefined {
	if (
		decimals === undefined ||
		( Number.isInteger( decimals ) && decimals >= 0 && decimals <= 20 )
	) {
		return decimals;
	}
	debug(
		`formatCurrency was called with invalid decimals "${ decimals }"; using the currency's own`
	);
	return undefined;
}

/**
 * Returns the precision for a given locale and currency.
 * @param  browserSafeLocale - The browser safe locale.
 * @param  currency          - The currency to get the precision for.
 * @param  forceLatin        - Whether to force the latin locale.
 * @return {number | undefined} The precision.
 */
function getPrecisionForLocaleAndCurrency(
	browserSafeLocale: string,
	currency: string,
	forceLatin?: boolean
): number | undefined {
	const formatter = getCurrencyFormatter( { number: 0, currency, browserSafeLocale, forceLatin } );
	/**
	 * For regular numbers, the default is 3 if neither `minimumFractionDigits` or `maximumFractionDigits` are set,
	 * otherwise the greatest betweem `minimumFractionDigits` and 3.
	 *
	 * For currencies, the default is dependent on the currency.
	 *
	 * This may also result in undefined, for several reasons:
	 * see https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Global_Objects/Intl/NumberFormat/NumberFormat#significantdigitsfractiondigits_default_values
	 */
	return formatter.resolvedOptions().maximumFractionDigits;
}

/**
 * Scales a number to a specified precision and rounds it to that precision.
 * It ensures that all currency values are consistently rounded to the desired precision,
 * avoiding issues with floating-point arithmetic.
 * @param  number            - The number to scale.
 * @param  currencyPrecision - The precision to scale the number to.
 * @return {number} The scaled number.
 */
function scaleNumberForPrecision( number: number, currencyPrecision: number ): number {
	const scale = Math.pow( 10, currencyPrecision );
	const rounded = Math.round( number * scale ) / scale;
	// Keep the shorter value, as at high precision the round trip adds noise Intl would print.
	return String( number ).length < String( rounded ).length ? number : rounded;
}

/**
 * Prepares a number for formatting.
 * @param  number            - The number to prepare.
 * @param  currencyPrecision - The currency's precision (from the browser); the smallest-unit exponent falls back to it.
 * @param  currency          - The currency code, used to look up any smallest-unit exponent override.
 * @param  isSmallestUnit    - Whether the number is the smallest unit of a currency.
 * @param  currencyOverrides - Dynamic per-currency overrides supplied by the host application.
 * @param  displayPrecision  - The precision to round the result to.
 * @return {number} The prepared number.
 */
function prepareNumberForFormatting(
	number: number,
	currencyPrecision: number,
	currency: string,
	isSmallestUnit?: boolean,
	currencyOverrides?: Record< string, CurrencyOverride >,
	displayPrecision: number = currencyPrecision
): number {
	if ( isNaN( number ) ) {
		debug( 'formatCurrency was called with NaN' );
		return 0;
	}

	if ( isSmallestUnit ) {
		if ( ! Number.isInteger( number ) ) {
			debug(
				'formatCurrency was called with isSmallestUnit and a float which will be rounded',
				number
			);
		}
		const smallestUnitDivisor =
			10 ** getSmallestUnitExponent( currency, currencyPrecision, currencyOverrides );
		return scaleNumberForPrecision( Math.round( number ) / smallestUnitDivisor, displayPrecision );
	}

	return scaleNumberForPrecision( number, displayPrecision );
}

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
 *
 * @param  params                   - The parameters for the currency formatter.
 * @param  params.number            - The number to format.
 * @param  params.browserSafeLocale - The browser safe locale.
 * @param  params.currency          - The currency to format.
 * @param  params.stripZeros        - Whether to strip zeros.
 * @param  params.decimals          - Number of decimal places to show in place of the currency's own.
 * @param  params.isSmallestUnit    - Whether the number is the smallest unit of a currency.
 * @param  params.signForPositive   - Whether to show the sign for positive numbers.
 * @param  params.geoLocation       - The geo location of the user.
 * @param  params.forceLatin        - Whether to force the latin locale.
 * @param  params.currencyOverrides - Dynamic per-currency overrides supplied by the host application.
 * @param  params.isolateDirection  - Whether to wrap a signed result in bidi isolation characters.
 * @param  params.textLocale        - The locale of the text around the amount.
 * @return {string} A formatted string.
 */
const numberFormatCurrency = ( {
	number,
	browserSafeLocale,
	currency,
	stripZeros,
	decimals,
	isSmallestUnit,
	signForPositive,
	geoLocation,
	forceLatin,
	currencyOverrides,
	isolateDirection = true,
	textLocale = browserSafeLocale,
}: NumberFormatCurrencyParams ) => {
	const validCurrency = getValidCurrency( currency, geoLocation, currencyOverrides );
	const currencyOverride = getCurrencyOverride( validCurrency, geoLocation, currencyOverrides );
	const validDecimals = getValidDecimals( decimals );
	const currencyPrecision = getPrecisionForLocaleAndCurrency(
		browserSafeLocale,
		validCurrency,
		forceLatin
	);

	if ( isSmallestUnit && typeof currencyPrecision === 'undefined' ) {
		throw new Error(
			`Could not determine currency precision for ${ validCurrency } in ${ browserSafeLocale }`
		);
	}

	const numberAsFloat = prepareNumberForFormatting(
		number,
		currencyPrecision ?? 0,
		validCurrency,
		isSmallestUnit,
		currencyOverrides,
		validDecimals ?? currencyPrecision ?? 0
	);
	const formatter = getCurrencyFormatter( {
		number: numberAsFloat,
		currency: validCurrency,
		browserSafeLocale,
		forceLatin,
		stripZeros,
		decimals: validDecimals,
		signForPositive,
	} );
	const parts = formatter.formatToParts( numberAsFloat );

	const formatted = parts.reduce( ( result, part ) => {
		switch ( part.type ) {
			case 'currency':
				if ( currencyOverride?.symbol ) {
					return result + currencyOverride.symbol;
				}
				return result + part.value;
			default:
				return result + part.value;
		}
	}, '' );

	const hasSign = parts.some( part => part.type === 'minusSign' || part.type === 'plusSign' );
	if (
		isolateDirection &&
		hasSign &&
		! [ ...formatted ].some( isBidiMark ) &&
		isRtlLocale( textLocale )
	) {
		// RTL locales without marks, or formatted in an LTR fallback (eg: `ckb`), would move the sign.
		return FIRST_STRONG_ISOLATE + formatted + POP_DIRECTIONAL_ISOLATE;
	}

	return formatted;
};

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
 *
 * @param  params                   - The parameters for the currency formatter.
 * @param  params.number            - The number to format.
 * @param  params.browserSafeLocale - The browser safe locale.
 * @param  params.currency          - The currency to format.
 * @param  params.stripZeros        - Whether to strip zeros.
 * @param  params.decimals          - Number of decimal places to show in place of the currency's own.
 * @param  params.isSmallestUnit    - Whether the number is the smallest unit of a currency.
 * @param  params.signForPositive   - Whether to show the sign for positive numbers.
 * @param  params.geoLocation       - The geo location of the user.
 * @param  params.forceLatin        - Whether to force the latin locale.
 * @param  params.currencyOverrides - Dynamic per-currency overrides supplied by the host application.
 * @return {CurrencyObject} A formatted string e.g. { symbol:'$', integer: '$99', fraction: '.99', sign: '-' }
 */
const getCurrencyObject = ( {
	number,
	browserSafeLocale,
	currency,
	stripZeros,
	decimals,
	isSmallestUnit,
	signForPositive,
	geoLocation,
	forceLatin,
	currencyOverrides,
}: NumberFormatCurrencyParams ): CurrencyObject => {
	const validCurrency = getValidCurrency( currency, geoLocation, currencyOverrides );
	const currencyOverride = getCurrencyOverride( validCurrency, geoLocation, currencyOverrides );
	const validDecimals = getValidDecimals( decimals );
	const currencyPrecision = getPrecisionForLocaleAndCurrency(
		browserSafeLocale,
		validCurrency,
		forceLatin
	);
	const numberAsFloat = prepareNumberForFormatting(
		number,
		currencyPrecision ?? 0,
		validCurrency,
		isSmallestUnit,
		currencyOverrides,
		validDecimals ?? currencyPrecision ?? 0
	);
	const formatter = getCurrencyFormatter( {
		number: numberAsFloat,
		currency: validCurrency,
		browserSafeLocale,
		forceLatin,
		stripZeros,
		decimals: validDecimals,
		signForPositive,
	} );
	const parts = formatter.formatToParts( numberAsFloat );

	let sign = '' as CurrencyObject[ 'sign' ];
	let localizedSign = '';
	let pendingPrefix = '';
	let symbol = '$';
	let symbolPosition = 'before' as CurrencyObject[ 'symbolPosition' ];
	let hasAmountBeenSet = false;
	let hasDecimalBeenSet = false;
	let integer = '';
	let fraction = '';

	parts.forEach( part => {
		switch ( part.type ) {
			case 'currency':
				symbol = currencyOverride?.symbol ?? part.value;
				if ( hasAmountBeenSet ) {
					symbolPosition = 'after';
				}
				pendingPrefix = '';
				return;
			case 'group':
				integer += part.value;
				hasAmountBeenSet = true;
				pendingPrefix = '';
				return;
			case 'decimal':
				fraction += part.value;
				hasAmountBeenSet = true;
				hasDecimalBeenSet = true;
				pendingPrefix = '';
				return;
			case 'integer':
				integer += part.value;
				hasAmountBeenSet = true;
				pendingPrefix = '';
				return;
			case 'fraction':
				fraction += part.value;
				hasAmountBeenSet = true;
				hasDecimalBeenSet = true;
				pendingPrefix = '';
				return;
			case 'literal':
				if ( ! sign ) {
					pendingPrefix += part.value;
				} else if ( isBidiMark( part.value ) && ! localizedSign.includes( part.value ) ) {
					localizedSign += part.value;
				}
				return;
			case 'minusSign':
				sign = '-' as CurrencyObject[ 'sign' ];
				localizedSign = pendingPrefix + part.value;
				pendingPrefix = '';
				return;
			case 'plusSign':
				sign = '+' as CurrencyObject[ 'sign' ];
				localizedSign = pendingPrefix + part.value;
				pendingPrefix = '';
		}
	} );

	const hasNonZeroFraction = ! Number.isInteger( numberAsFloat ) && hasDecimalBeenSet;

	return {
		sign,
		localizedSign,
		symbol,
		symbolPosition,
		integer,
		fraction,
		hasNonZeroFraction,
		floatValue: numberAsFloat,
	};
};

export { numberFormatCurrency, getCurrencyObject };
