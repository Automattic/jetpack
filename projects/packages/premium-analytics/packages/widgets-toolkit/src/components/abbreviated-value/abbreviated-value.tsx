/**
 * External dependencies
 */
import { Tooltip, VisuallyHidden } from '@jetpack-premium-analytics/externals';
import { formatMetricValue } from '@jetpack-premium-analytics/formatters';
import clsx from 'clsx';
import { forwardRef, useMemo } from 'react';
/**
 * Internal dependencies
 */
import styles from './abbreviated-value.module.scss';
import { useIsClipped } from './use-is-clipped';
import type { DataFormat } from '../../types';
import type { ForwardedRef } from 'react';

export type AbbreviatedTextProps = {
	/** The shortened text to show, e.g. `'18.4K'`. */
	display: string;
	/** The full text restored in a tooltip and for assistive tech, e.g. `'18,432'`. */
	exact: string;
	/** Restored in place of `exact`, e.g. `'18,432 opens'`; assistive tech only when nothing was shortened. */
	restored?: string;
	/** Shown in the tooltip in place of the full text, even when nothing was shortened, e.g. `'527 blocked requests'`. */
	tooltip?: string;
	className?: string;
};

/**
 * Shows the shortened text and restores the full one in a tooltip and for
 * assistive tech; no tooltip when nothing was shortened, unless `tooltip` asks for one.
 *
 * @param {AbbreviatedTextProps}          props - The text to show and restore.
 * @param {ForwardedRef<HTMLSpanElement>} ref   - Forwarded to the element holding the text, for a caller that measures it.
 * @return The abbreviated text element.
 */
function UnforwardedAbbreviatedText(
	props: AbbreviatedTextProps,
	ref: ForwardedRef< HTMLSpanElement >
) {
	const { display, exact, restored, tooltip, className } = props;
	const full = restored ?? exact;

	if ( display === full && ! tooltip ) {
		return (
			<span ref={ ref } className={ className }>
				{ display }
			</span>
		);
	}

	// Sighted users get the unit from the column header, which assistive tech doesn't tie to the value.
	if ( display === exact && ! tooltip ) {
		return (
			<span ref={ ref } className={ className }>
				<span aria-hidden="true">{ display }</span>
				<VisuallyHidden render={ <span /> }>{ full }</VisuallyHidden>
			</span>
		);
	}

	// Out of the tab order: assistive tech reads the exact figure below, and a
	// focusable span would nest inside leaderboard row buttons and metric tabs.
	return (
		<Tooltip.Root>
			<Tooltip.Trigger
				render={
					<span ref={ ref } className={ clsx( styles.anchor, className ) } tabIndex={ -1 } />
				}
			>
				{ display === full ? (
					display
				) : (
					<>
						<span aria-hidden="true">{ display }</span>
						<VisuallyHidden render={ <span /> }>{ full }</VisuallyHidden>
					</>
				) }
			</Tooltip.Trigger>
			{ /* Hidden from assistive tech, which already has the figure above; the popup props match MetricNoteTooltip. */ }
			<Tooltip.Popup
				aria-hidden="true"
				tabIndex={ undefined }
				data-testid="abbreviated-value-tooltip"
				positioner={ <Tooltip.Positioner side="bottom" /> }
			>
				{ tooltip ?? full }
			</Tooltip.Popup>
		</Tooltip.Root>
	);
}

export const AbbreviatedText = forwardRef( UnforwardedAbbreviatedText );

export type AbbreviatedValueProps = {
	value: number;

	/**
	 * @default { type: 'number' }
	 */
	dataFormat?: DataFormat;

	/**
	 * ISO 4217 currency code (e.g. `'USD'`, `'EUR'`); overrides
	 * `dataFormat.options.currencyCode` when set.
	 */
	currencyCode?: string;

	/** Builds the text restored in place of the exact figure, e.g. `'18,432 opens'`. */
	formatRestored?: ( exact: string ) => string;

	/** Builds a tooltip shown even when nothing was shortened, e.g. `'527 blocked requests'` for a figure without a visible name. */
	formatTooltip?: ( exact: string ) => string;

	className?: string;
};

/**
 * Formats a metric value, restoring the full figure (`18,432`) behind a
 * compact one (`18.4K`). With `dataFormat.preferExact` the full figure shows
 * instead, and the compact one only once the full figure gets clipped.
 */
export function AbbreviatedValue( {
	value,
	dataFormat = { type: 'number' },
	currencyCode,
	formatRestored,
	formatTooltip,
	className,
}: AbbreviatedValueProps ) {
	const { display, exact } = useMemo( () => {
		const options =
			currencyCode === undefined ? dataFormat.options : { ...dataFormat.options, currencyCode };
		return {
			display: formatMetricValue( value, dataFormat.type, options ),
			exact: formatMetricValue( value, dataFormat.type, { ...options, useMultipliers: false } ),
		};
	}, [ value, dataFormat, currencyCode ] );
	const preferExact = dataFormat.preferExact === true && display !== exact;
	const [ ref, isClipped ] = useIsClipped( exact, preferExact );

	return (
		<AbbreviatedText
			ref={ ref }
			display={ preferExact && ! isClipped ? exact : display }
			exact={ exact }
			restored={ formatRestored?.( exact ) }
			tooltip={ formatTooltip?.( exact ) }
			className={ className }
		/>
	);
}
