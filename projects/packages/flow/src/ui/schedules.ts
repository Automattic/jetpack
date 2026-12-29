import { __, sprintf } from '@wordpress/i18n';
import type { CatalogItem, Flow } from './types';

const DAILY = 'schedule_daily';
const WEEKLY = 'schedule_weekly';
const CUSTOM = 'schedule_custom';
const EVERY_WEEK = 'every';
const REPEATED = new RegExp( `^(${ DAILY }|${ WEEKLY }|${ CUSTOM })-\\d{1,3}$` );

type Config = Record< string, string >;

/** The trigger in the catalog that a trigger of a flow is: "schedule_weekly" for "schedule_weekly-2". */
export const baseOf = ( id: string ) => id.replace( REPEATED, '$1' );

/** Whether a flow can have a trigger several times. */
export const isRepeatable = ( id: string ) => [ DAILY, WEEKLY, CUSTOM ].includes( baseOf( id ) );

/** What two triggers share when they would start the flow at the same times. The same as Schedules::key(). */
const keyOf = ( id: string, config: Config = {} ) =>
	isRepeatable( id )
		? [
				config.month || 'any',
				config.day || 'any',
				config.weekday || ( baseOf( id ) === WEEKLY ? 'monday' : 'any' ),
				config.time || '00:00',
				config.weeks || EVERY_WEEK,
			].join( ' ' )
		: id;

const keysOf = ( { triggers, trigger_config: config }: Flow ) =>
	triggers.map( id => keyOf( id, config?.[ id ] ) );

/** Triggers of a flow with the same times as one before them. */
export const repeatedTimes = ( flow: Flow ) => {
	const keys = keysOf( flow );
	return flow.triggers.filter( ( id, index ) => keys.indexOf( keys[ index ] ) < index );
};

/** ID and settings for one more schedule of a kind, at the first time that the flow does not have yet. */
export function nextSchedule( trigger: CatalogItem, flow: Flow ): { id: string; config: Config } {
	let id = trigger.id;
	for ( let i = 2; flow.triggers.includes( id ); i++ ) {
		id = `${ trigger.id }-${ i }`;
	}
	const defaults = Object.fromEntries(
		trigger.fields.map( field => [ field.name, field.default ?? '' ] )
	);
	const taken = keysOf( flow );
	const weekdays =
		trigger.id === WEEKLY
			? ( trigger.fields.find( field => field.name === 'weekday' )?.options ?? [] )
			: [ { value: defaults.weekday } ];
	for ( let hour = 0; hour < 24; hour++ ) {
		for ( const { value: weekday } of weekdays ) {
			const config = {
				...defaults,
				...( weekday ? { weekday } : {} ),
				time: `${ String( hour ).padStart( 2, '0' ) }:00`,
			};
			if ( ! taken.includes( keyOf( id, config ) ) ) {
				return { id, config };
			}
		}
	}
	return { id, config: defaults };
}

const formatTime = ( time: string ) => {
	const [ hours, minutes ] = time.split( ':' ).map( Number );
	return new Date( 2000, 0, 1, hours, minutes ).toLocaleTimeString(
		document.documentElement.lang || undefined,
		{ hour: 'numeric', minute: '2-digit' }
	);
};

/** Name of a schedule with the times that were chosen for it, such as "Every week on Tuesday". */
export function scheduleLabel( trigger: CatalogItem, config: Config = {} ) {
	const labels: Record< string, string > = {};
	for ( const { name, default: usual, options } of trigger.fields ) {
		const value = config[ name ];
		if ( value && value !== usual ) {
			labels[ name ] = options?.find( option => option.value === value )?.label ?? value;
		}
	}
	const time = labels.time && formatTime( labels.time );

	if ( trigger.id === DAILY && time ) {
		/* translators: %s: time, such as 9:00 AM. */
		return sprintf( __( 'Every day at %s', 'jetpack-flow-pkg' ), time );
	}
	const isBiweekly = trigger.id === WEEKLY && !! labels.weeks;
	if ( trigger.id === WEEKLY && ( time || labels.weekday || isBiweekly ) ) {
		const monday = trigger.fields
			.find( field => field.name === 'weekday' )
			?.options?.find( option => option.value === 'monday' )?.label;
		const weekday = labels.weekday ?? monday ?? '';
		if ( isBiweekly ) {
			return time
				? sprintf(
						/* translators: 1: day of the week. 2: time, such as 9:00 AM. */
						__( 'Every other week on %1$s at %2$s', 'jetpack-flow-pkg' ),
						weekday,
						time
					)
				: /* translators: %s: day of the week. */
					sprintf( __( 'Every other week on %s', 'jetpack-flow-pkg' ), weekday );
		}
		return time
			? sprintf(
					/* translators: 1: day of the week. 2: time, such as 9:00 AM. */
					__( 'Every week on %1$s at %2$s', 'jetpack-flow-pkg' ),
					weekday,
					time
				)
			: /* translators: %s: day of the week. */
				sprintf( __( 'Every week on %s', 'jetpack-flow-pkg' ), weekday );
	}
	if ( trigger.id === CUSTOM ) {
		const date =
			labels.day && labels.month && config.day !== 'last'
				? /* translators: 1: day of the month, such as 24. 2: name of the month. */
					[ sprintf( __( '%1$s %2$s', 'jetpack-flow-pkg' ), labels.day, labels.month ) ]
				: [
						config.day === 'last' || ! labels.day
							? labels.day
							: /* translators: %s: day of the month, such as 24. */
								sprintf( __( 'day %s of the month', 'jetpack-flow-pkg' ), labels.day ),
						labels.month,
					];
		const parts = [ labels.weekday, ...date, time ].filter( Boolean );
		if ( parts.length ) {
			/* translators: 1: "At a specific time". 2: the time, such as "Tuesday, 24 December, 9:00 AM". */
			return sprintf( __( '%1$s: %2$s', 'jetpack-flow-pkg' ), trigger.label, parts.join( ', ' ) );
		}
	}
	return trigger.label;
}
