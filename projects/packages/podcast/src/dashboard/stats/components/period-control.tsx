import { useViewportMatch } from '@wordpress/compose';
import { useCallback, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { calendar as calendarIcon } from '@wordpress/icons';
import { Button, Popover, RangeCalendar, Stack, VisuallyHidden } from '@wordpress/ui';
import { selectionFromDates, utcDateFromYmd } from '../range';
import type { PodcastStatsSelection } from '../types';
import type { MouseEvent } from 'react';

type DateRange = NonNullable< Parameters< typeof RangeCalendar >[ 0 ][ 'value' ] >;

const MAX_RANGE_DAYS = 365;

// Dates are UTC midnight, so format them in UTC rather than through the
// site timezone that `dateI18n` applies.
const formatLabel = ( start: Date, end: Date ) => {
	const format = new Intl.DateTimeFormat( document.documentElement.lang || undefined, {
		dateStyle: 'medium',
		timeZone: 'UTC',
	} );
	return sprintf(
		/* translators: %1$s: start date, %2$s: end date */
		__( '%1$s to %2$s', 'jetpack-podcast' ),
		format.format( start ),
		format.format( end )
	);
};

/**
 * Translated heading for a selection. Preset periods use a fixed label;
 * custom ranges render as "Apr 12 to May 12, 2026".
 *
 * The 'all' preset differs by surface: the show view has a true lifetime total
 * ("All time"), while the episode view tops out at the API's 365-day cap
 * ("Last 12 months").
 *
 * @param selection - Selection.
 * @param scope     - 'show' has an all-time total; 'episode' maxes at 365 days.
 * @return          Heading.
 */
export function getPeriodHeading(
	selection: PodcastStatsSelection,
	scope: 'show' | 'episode' = 'show'
): string {
	const { period, range } = selection;
	if ( period === '7d' ) {
		return __( 'Last 7 days', 'jetpack-podcast' );
	}
	if ( period === '30d' ) {
		return __( 'Last 30 days', 'jetpack-podcast' );
	}
	if ( period === '90d' ) {
		return __( 'Last 90 days', 'jetpack-podcast' );
	}
	if ( period === 'all' ) {
		return scope === 'episode'
			? __( 'Last 12 months', 'jetpack-podcast' )
			: __( 'All time', 'jetpack-podcast' );
	}
	return formatLabel( utcDateFromYmd( range.from ), utcDateFromYmd( range.to ) );
}

const startOfUtcToday = () => {
	const now = new Date();
	return new Date( Date.UTC( now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate() ) );
};

const utcDaysAgo = ( days: number ) => {
	const date = startOfUtcToday();
	date.setUTCDate( date.getUTCDate() - days );
	return date;
};

// "Last 12 months" is 365 days so it round-trips to the 'all' period.
const getPresets = () => [
	{
		label: __( 'Today', 'jetpack-podcast' ),
		range: () => ( { start: startOfUtcToday(), end: startOfUtcToday() } ),
	},
	{
		label: __( 'Yesterday', 'jetpack-podcast' ),
		range: () => ( { start: utcDaysAgo( 1 ), end: utcDaysAgo( 1 ) } ),
	},
	{
		label: __( 'Last 7 days', 'jetpack-podcast' ),
		range: () => ( { start: utcDaysAgo( 6 ), end: startOfUtcToday() } ),
	},
	{
		label: __( 'Last 30 days', 'jetpack-podcast' ),
		range: () => ( { start: utcDaysAgo( 29 ), end: startOfUtcToday() } ),
	},
	{
		label: __( 'Last 90 days', 'jetpack-podcast' ),
		range: () => ( { start: utcDaysAgo( 89 ), end: startOfUtcToday() } ),
	},
	{
		label: __( 'Month to date', 'jetpack-podcast' ),
		range: () => {
			const today = startOfUtcToday();
			return {
				start: new Date( Date.UTC( today.getUTCFullYear(), today.getUTCMonth(), 1 ) ),
				end: today,
			};
		},
	},
	{
		label: __( 'Last 12 months', 'jetpack-podcast' ),
		range: () => ( { start: utcDaysAgo( MAX_RANGE_DAYS - 1 ), end: startOfUtcToday() } ),
	},
	{
		label: __( 'Year to date', 'jetpack-podcast' ),
		range: () => {
			const today = startOfUtcToday();
			return { start: new Date( Date.UTC( today.getUTCFullYear(), 0, 1 ) ), end: today };
		},
	},
];

type PeriodControlProps = {
	value: PodcastStatsSelection;
	onChange: ( next: PodcastStatsSelection ) => void;
};

const PeriodControl = ( { value, onChange }: PeriodControlProps ) => {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ draft, setDraft ] = useState< DateRange | null >( null );
	const isSmall = useViewportMatch( 'medium', '<' );

	const label = formatLabel( utcDateFromYmd( value.range.from ), utcDateFromYmd( value.range.to ) );
	const today = startOfUtcToday();
	const earliest = utcDaysAgo( MAX_RANGE_DAYS - 1 );

	const apply = useCallback(
		( next: PodcastStatsSelection ) => {
			onChange( next );
			setIsOpen( false );
		},
		[ onChange ]
	);

	const handleOpenChange = useCallback(
		( open: boolean ) => {
			setDraft(
				open
					? { from: utcDateFromYmd( value.range.from ), to: utcDateFromYmd( value.range.to ) }
					: null
			);
			setIsOpen( open );
		},
		[ value.range.from, value.range.to ]
	);

	// First click after a complete range starts over; the second click applies.
	const handleCalendarChange = useCallback(
		( next: DateRange | null, triggerDate: Date ) => {
			if ( ! draft?.from || draft.to ) {
				setDraft( { from: triggerDate } );
				return;
			}
			if ( next?.from && next?.to ) {
				apply( selectionFromDates( next.from, next.to ) );
			}
		},
		[ draft, apply ]
	);

	const presets = useMemo( getPresets, [] );
	const handlePresetClick = useCallback(
		( event: MouseEvent< HTMLButtonElement > ) => {
			const preset = presets[ Number( event.currentTarget.dataset.index ) ];
			if ( preset ) {
				const { start: presetStart, end: presetEnd } = preset.range();
				apply( selectionFromDates( presetStart, presetEnd ) );
			}
		},
		[ presets, apply ]
	);
	return (
		<Popover.Root open={ isOpen } onOpenChange={ handleOpenChange }>
			<Popover.Trigger render={ <Button variant="outline" tone="neutral" /> }>
				{ label }
				<Button.Icon icon={ calendarIcon } />
			</Popover.Trigger>
			<Popover.Popup positioner={ <Popover.Positioner align="end" sideOffset={ 8 } /> }>
				<VisuallyHidden render={ <Popover.Title /> }>
					{ __( 'Select a date range', 'jetpack-podcast' ) }
				</VisuallyHidden>
				<Stack direction={ isSmall ? 'column' : 'row' } gap="lg" align="start">
					<Stack
						direction="column"
						align="stretch"
						role="group"
						aria-label={ __( 'Date range presets', 'jetpack-podcast' ) }
					>
						{ presets.map( ( preset, index ) => {
							const { start: presetStart, end: presetEnd } = preset.range();
							const { range } = selectionFromDates( presetStart, presetEnd );
							const isActive = range.from === value.range.from && range.to === value.range.to;
							return (
								<Button
									key={ preset.label }
									variant="minimal"
									tone="neutral"
									aria-pressed={ isActive }
									data-index={ index }
									onClick={ handlePresetClick }
								>
									{ preset.label }
								</Button>
							);
						} ) }
					</Stack>
					<div className="podcast-stats-period-calendar">
						<RangeCalendar
							value={ draft }
							defaultMonth={ draft?.from }
							onValueChange={ handleCalendarChange }
							locale={ document.documentElement.lang }
							timeZone="UTC"
							numberOfMonths={ isSmall ? 1 : 2 }
							startMonth={ earliest }
							endMonth={ today }
							disabled={ [ { before: earliest }, { after: today } ] }
						/>
					</div>
				</Stack>
			</Popover.Popup>
		</Popover.Root>
	);
};

export default PeriodControl;
