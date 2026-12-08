/**
 * External dependencies
 */
import { PERIOD_CHANGE_ATTENTION_MS } from '@jetpack-premium-analytics/data';
import {
	computePrimaryRange,
	getMenuSurfacePresetGroups,
	getPresetLabel,
	PRESET_ALL_TIME,
	PRESET_CUSTOM,
	type DateRange,
	type PrimaryPresetId,
	type QuickSurfacePresetId,
} from '@jetpack-premium-analytics/datetime';
import { StatsErrorBoundary } from '@jetpack-premium-analytics/error-reporting';
import { Button, Icon, Stack } from '@jetpack-premium-analytics/externals';
import { formatDateRange, formatDateRangeNatural } from '@jetpack-premium-analytics/formatters';
import { MenuGroup, MenuItem, NavigableMenu } from '@wordpress/components';
import { useInstanceId, useMediaQuery } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';
import { calendar, check, chevronDown, lock } from '@wordpress/icons';
import clsx from 'clsx';
import { useCallback, useMemo, useRef, useState, type CSSProperties, type ReactNode } from 'react';
/**
 * Internal dependencies
 */
import { DateControlPopover } from '../date-control-popover';
import { DateRangePopoverContent } from '../date-range-popover';
import {
	DATE_CONTROL_TRIGGER_DEFAULTS,
	type DateControlTriggerProps,
} from '../utils/date-control-trigger';
import './date-period-dropdown.scss';

/**
 * Viewport width (in pixels) at which the menu can seat two month grids beside
 * its list: the list's own column plus the width two grids need.
 *
 * Read from the viewport rather than a container, since the menu floats in a
 * popover and is bounded by the window rather than by the row it opens from.
 */
const WIDE_MENU_THRESHOLD = 820;

// The stylesheet reads the duration from here, so the fade ends with the id.
const ATTENTION_STYLE = {
	'--date-period-dropdown-attention-duration': `${ PERIOD_CHANGE_ATTENTION_MS }ms`,
} as CSSProperties;

const getPresetIcon = ( isLocked: boolean, isSelected: boolean ) => {
	if ( isLocked ) {
		return lock;
	}
	return isSelected ? check : undefined;
};

type DatePeriodDropdownProps = {
	/**
	 * The applied preset, or undefined while a custom range drives the period.
	 *
	 * The committed one, never the draft: the calendar stages `custom` from the
	 * first day clicked, and a trigger reading that would rename itself to a
	 * range nothing has applied.
	 */
	appliedPresetId?: PrimaryPresetId;

	/**
	 * The applied range, used for the trigger label and date tooltip.
	 * Server-defined All time ranges omit the tooltip.
	 */
	appliedRange: DateRange;

	/**
	 * The periods to offer, filtered against the menu's own order. Defaults to
	 * every selectable preset.
	 */
	presetIds?: readonly QuickSurfacePresetId[];

	/**
	 * Where all time starts, e.g. the resource's publish date. Only read where
	 * the surface offers all time.
	 */
	allTimeStart?: Date;

	/**
	 * Whether WPCOM picks where all time starts, which leaves the applied range's start a
	 * placeholder that the tooltip must not show.
	 */
	allTimeStartsOnServer?: boolean;

	/**
	 * IANA timezone string (e.g., 'America/New_York').
	 */
	timeZone: string;

	/**
	 * Fired when a period is picked. Applies on click, with no Apply step.
	 */
	onSelect: ( range: DateRange, presetId: QuickSurfacePresetId ) => void;

	/**
	 * The range the calendar is editing. Held apart from `appliedRange` so the
	 * trigger keeps naming what the widgets are showing while a draft is open.
	 */
	range: DateRange;

	/**
	 * Fired as the calendar's draft changes. Stages, never applies.
	 */
	onChange: ( range?: DateRange, presetId?: PrimaryPresetId ) => void;

	/**
	 * Commits the draft.
	 */
	onApply: () => void;

	/**
	 * Discards the draft. Also fired by every close that is not an Apply.
	 */
	onCancel: () => void;

	/**
	 * Whether the staged range differs from the applied one.
	 */
	canApply: boolean;

	/**
	 * Whether to offer Custom range. On by default; a surface whose design lists
	 * common periods only turns it off.
	 */
	withCustomRange?: boolean;

	/** Greys the trigger out but keeps it focusable: a passing state, not a missing control. */
	disabled?: boolean;

	/** The trigger's look, over a neutral outline at the default size. */
	triggerProps?: DateControlTriggerProps;

	/**
	 * Notifies the parent as the menu opens and closes, so it can mirror the
	 * draft-while-open behaviour for related controls (the comparison label,
	 * which follows the primary range).
	 */
	onOpenChange?: ( isOpen: boolean ) => void;

	/**
	 * Draws attention to the trigger while set: a fill in the brand color that
	 * fades, for a period a widget set rather than the reader. Each new id
	 * restarts it.
	 */
	attentionId?: number;

	/** Presets shown with a lock, which cannot be picked. */
	lockedPresetIds?: readonly QuickSurfacePresetId[];

	/** The earliest day a custom range may include; earlier days cannot be picked or typed. */
	earliestDate?: Date;

	/** Why the locked presets are locked, shown under them and read as each one's description. */
	lockNotice?: ReactNode;
};

/**
 * The dashboard's period picker: one trigger naming the applied period, and a
 * menu of the common ones grouped by scale.
 */
export function DatePeriodDropdown( {
	appliedPresetId,
	appliedRange,
	presetIds,
	allTimeStart,
	allTimeStartsOnServer = false,
	timeZone,
	onSelect,
	range,
	onChange,
	onApply,
	onCancel,
	canApply,
	withCustomRange = true,
	disabled = false,
	triggerProps,
	onOpenChange,
	attentionId,
	lockedPresetIds,
	earliestDate,
	lockNotice,
}: DatePeriodDropdownProps ) {
	const lockNoticeId = useInstanceId( DatePeriodDropdown, 'date-period-dropdown__lock-notice' );
	// The menu floats free of the row it opens from, so the window is what says
	// whether a second month fits beside the list.
	const isWideScreen = useMediaQuery( `(min-width: ${ WIDE_MENU_THRESHOLD }px)` );
	const groups = useMemo(
		() => getMenuSurfacePresetGroups( timeZone, { presetIds, startDate: allTimeStart } ),
		[ allTimeStart, presetIds, timeZone ]
	);

	/*
	 * Apply and Cancel close the dropdown themselves; every other close (outside
	 * click, Esc, trigger toggle) has to discard the draft the way Cancel does.
	 */
	const closedByActionRef = useRef( false );
	const [ isOpen, setIsOpen ] = useState( false );
	const [ isEditingCustom, setIsEditingCustom ] = useState( false );

	const handleToggle = useCallback(
		( nextIsOpen: boolean ) => {
			if ( ! nextIsOpen && ! closedByActionRef.current ) {
				onCancel();
			}

			closedByActionRef.current = false;
			// Opened on an applied custom range, the menu lands on the calendar:
			// nothing in the list names that range.
			setIsEditingCustom( nextIsOpen && withCustomRange && appliedPresetId === PRESET_CUSTOM );
			onOpenChange?.( nextIsOpen );
		},
		[ appliedPresetId, onCancel, onOpenChange, withCustomRange ]
	);

	const handleOpenChange = useCallback(
		( nextIsOpen: boolean ) => {
			setIsOpen( nextIsOpen );
			handleToggle( nextIsOpen );
		},
		[ handleToggle ]
	);

	const onClose = useCallback( () => handleOpenChange( false ), [ handleOpenChange ] );

	/*
	 * Recompute the range at selection time: the memoized preset ranges go stale
	 * while the page stays open, which matters for rolling windows.
	 */
	const selectPreset = useCallback(
		( preset: { id: QuickSurfacePresetId; range: Required< DateRange > } ) => {
			onSelect(
				computePrimaryRange( preset.id, timeZone, { startDate: allTimeStart } ) ?? preset.range,
				preset.id
			);
		},
		[ allTimeStart, onSelect, timeZone ]
	);

	/*
	 * The preset names the period where one drives it; a hand-picked range is
	 * named by the period it covers, and falls back to its own dates. Read past
	 * the menu, so a saved period the menu no longer offers still names itself.
	 */
	const triggerLabel = useMemo( () => {
		const applied = groups.flat().find( preset => preset.id === appliedPresetId );

		return (
			applied?.label ?? getPresetLabel( appliedPresetId ) ?? formatDateRangeNatural( appliedRange )
		);
	}, [ appliedPresetId, appliedRange, groups ] );

	return (
		<DateControlPopover
			align="start"
			title={ __( 'Period', 'jetpack-premium-analytics-pkg' ) }
			open={ isOpen }
			onOpenChange={ handleOpenChange }
			// The label names the period, so the dates live here: the design
			// keeps them off the control's face.
			tooltip={
				appliedPresetId === PRESET_ALL_TIME && allTimeStartsOnServer
					? undefined
					: formatDateRange( appliedRange )
			}
			trigger={
				<Button
					{ ...DATE_CONTROL_TRIGGER_DEFAULTS }
					{ ...triggerProps }
					className={ clsx( 'date-period-dropdown__toggle', triggerProps?.className ) }
					disabled={ disabled }
				>
					{ attentionId !== undefined && (
						// Keyed so a newer id starts the fade over without remounting the button.
						<span
							key={ attentionId }
							className="date-period-dropdown__attention"
							style={ ATTENTION_STYLE }
							aria-hidden="true"
						/>
					) }
					<Icon className="date-period-dropdown__glyph" icon={ calendar } size={ 18 } />
					{ /* Own element so a label too wide for the trigger can ellipsize. */ }
					<span className="date-period-dropdown__label">{ triggerLabel }</span>
					<Icon className="date-period-dropdown__caret" icon={ chevronDown } size={ 18 } />
				</Button>
			}
		>
			{ /* Both halves stretch: the seam is drawn on the calendar, which would
			   cut it short beside a longer list. */ }
			<Stack direction="row" align="stretch" className="date-period-dropdown__panel">
				{ /* A menu may hold only menu items, so the lock notice sits below it. */ }
				<Stack direction="column">
					<NavigableMenu role="menu" aria-label={ __( 'Period', 'jetpack-premium-analytics-pkg' ) }>
						{ groups.map( group => (
							<MenuGroup key={ group[ 0 ].id }>
								{ group.map( preset => {
									const isSelected = preset.id === appliedPresetId;
									const isLocked = lockedPresetIds?.includes( preset.id ) ?? false;

									return (
										<MenuItem
											key={ preset.id }
											role="menuitemradio"
											isSelected={ isSelected }
											icon={ getPresetIcon( isLocked, isSelected ) }
											// MenuItem keeps a disabled item focusable, so its lock notice is read out.
											disabled={ isLocked }
											aria-describedby={ isLocked && lockNotice ? lockNoticeId : undefined }
											onClick={ () => {
												closedByActionRef.current = true;
												selectPreset( preset );
												onClose();
											} }
										>
											{ preset.label }
										</MenuItem>
									);
								} ) }
							</MenuGroup>
						) ) }

						{ /* Opens the calendar beside the list rather than closing the menu. */ }
						{ withCustomRange && (
							<MenuGroup>
								<MenuItem
									role="menuitemradio"
									isSelected={ appliedPresetId === PRESET_CUSTOM }
									icon={ appliedPresetId === PRESET_CUSTOM ? check : undefined }
									onClick={ () => setIsEditingCustom( true ) }
								>
									{ __( 'Custom range', 'jetpack-premium-analytics-pkg' ) }
								</MenuItem>
							</MenuGroup>
						) }
					</NavigableMenu>

					{ lockNotice && (
						<div id={ lockNoticeId } className="date-period-dropdown__lock-notice">
							{ lockNotice }
						</div>
					) }
				</Stack>

				{ isEditingCustom && (
					// Inside the condition, so reopening the menu tries the calendar again.
					<StatsErrorBoundary
						fallback={
							<p className="date-period-dropdown__calendar-error" role="alert">
								{ __(
									"The calendar couldn't be shown. Choose a period from the list instead.",
									'jetpack-premium-analytics-pkg'
								) }
							</p>
						}
					>
						<DateRangePopoverContent
							range={ range }
							onChange={ onChange }
							onApply={ () => {
								closedByActionRef.current = true;
								onApply();
								onClose();
							} }
							onCancel={ () => {
								closedByActionRef.current = true;
								onCancel();
								onClose();
							} }
							canApply={ canApply }
							isWideScreen={ !! isWideScreen }
							timeZone={ timeZone }
							earliestDate={ earliestDate }
						/>
					</StatsErrorBoundary>
				) }
			</Stack>
		</DateControlPopover>
	);
}
