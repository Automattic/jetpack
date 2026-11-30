import { requestSpeedScores, standardizeError } from '@automattic/jetpack-boost-score-api';
import type { SpeedScoreProgress as ReportedProgress } from '@automattic/jetpack-boost-score-api';
import { useQuery } from '@tanstack/react-query';
import { __ } from '@wordpress/i18n';
import { useCallback, useEffect, useRef, useState } from 'react';
import { z } from 'zod';
import { recordBoostEvent } from '../../../app/assets/src/js/lib/utils/analytics';
import { castToString } from '../../../app/assets/src/js/lib/utils/cast-to-string';
import { requestDataSync, type ScoreRefreshState } from './use-modules-state';

export type SpeedScoresSet = NonNullable< Awaited< ReturnType< typeof requestSpeedScores > > >;
export type SpeedScoreProgress = ReportedProgress & { receivedAt: number };
export type SpeedScoreState = {
	status: 'loading' | 'loaded' | 'error' | 'offline';
	error?: Error;
	hasScores: boolean;
	isRunning: boolean;
	progress?: SpeedScoreProgress;
	scores: SpeedScoresSet;
	// Address of the page these scores were measured on, stored with them so a change to the first
	// Cornerstone Page during a request never pairs the new address with the old scores.
	measuredUrl?: string;
};

const cornerstonePagesSchema = z.object( { predefined_pages: z.array( z.string() ) } );

export function useSpeedScores(
	refreshState?: ScoreRefreshState,
	enabled = true,
	onUserRunComplete?: () => void
) {
	const { online } = Jetpack_Boost.site;
	const initial = cornerstonePagesSchema.safeParse(
		window.jetpack_boost_ds?.cornerstone_pages_properties?.value
	);
	const { data: properties } = useQuery( {
		queryKey: [ 'cornerstone_pages_properties' ],
		queryFn: async () =>
			cornerstonePagesSchema.parse( await requestDataSync( 'cornerstone_pages_properties' ) ),
		initialData: initial.success ? initial.data : undefined,
		enabled: online && enabled,
	} );
	const url = properties?.predefined_pages[ 0 ] || Jetpack_Boost.site.url;
	const [ state, setState ] = useState< SpeedScoreState >( {
		status: online ? 'loading' : 'offline',
		hasScores: false,
		isRunning: false,
		scores: { current: { mobile: 0, desktop: 0 }, noBoost: null, isStale: false },
	} );
	const requestId = useRef( 0 );
	const acceptedUserRun = useRef< string >( undefined );
	const requestController = useRef< AbortController >( undefined );
	const lastConfig = useRef< string >( undefined );
	const cancelPending = useCallback( () => {
		++requestId.current;
		requestController.current?.abort();
	}, [] );
	const refresh = useCallback(
		async ( regenerate = false, { userStarted = false } = {} ) => {
			if ( ! online || ! enabled ) {
				return;
			}
			if ( regenerate || acceptedUserRun.current !== url ) {
				acceptedUserRun.current = undefined;
			}
			cancelPending();
			const id = requestId.current;
			const controller = new AbortController();
			requestController.current = controller;
			setState( previous => ( {
				...previous,
				status: 'loading',
				isRunning:
					regenerate ||
					acceptedUserRun.current === url ||
					( previous.status === 'loading' && previous.isRunning ),
				error: undefined,
				progress: undefined,
			} ) );
			try {
				const scores = await requestSpeedScores(
					regenerate,
					wpApiSettings.root,
					url,
					wpApiSettings.nonce,
					{
						signal: controller.signal,
						// A run started elsewhere (another tab, before a subpage visit) is still a run.
						onPending: () => {
							if ( id === requestId.current ) {
								if ( regenerate && userStarted ) {
									acceptedUserRun.current = url;
								}
								setState( previous => ( { ...previous, isRunning: true } ) );
							}
						},
						onProgress: reported => {
							if ( id === requestId.current ) {
								setState( previous => ( {
									...previous,
									progress: { ...reported, receivedAt: Date.now() },
								} ) );
							}
						},
					}
				);
				if ( id === requestId.current && scores ) {
					const completedUserRun = ( regenerate && userStarted ) || acceptedUserRun.current === url;
					acceptedUserRun.current = undefined;
					setState( {
						status: 'loaded',
						hasScores: true,
						isRunning: false,
						scores,
						measuredUrl: url,
					} );
					if ( completedUserRun ) {
						onUserRunComplete?.();
					}
				}
			} catch ( cause ) {
				if ( id !== requestId.current ) {
					return;
				}
				acceptedUserRun.current = undefined;
				const error = standardizeError(
					cause ?? {},
					__( 'Error requesting speed scores', 'jetpack-boost' )
				);
				recordBoostEvent( 'speed_score_request_error', {
					error_message: castToString( error.message ),
				} );
				setState( previous => ( {
					...previous,
					status: 'error',
					isRunning: false,
					progress: undefined,
					error,
				} ) );
			}
		},
		[ online, url, enabled, cancelPending, onUserRunComplete ]
	);

	useEffect( () => {
		if ( online && enabled ) {
			refresh();
		} else if ( online && ! enabled ) {
			setState( previous => ( previous.isRunning ? { ...previous, isRunning: false } : previous ) );
		} else if ( ! online ) {
			setState( previous => ( {
				...previous,
				status: 'offline',
				isRunning: false,
				error: undefined,
			} ) );
		}
		return cancelPending;
	}, [ online, enabled, refresh, cancelPending ] );

	// Keep collecting the comparison run quietly; the scores are already on screen.
	const { status, scores } = state;
	useEffect( () => {
		if ( status !== 'loaded' || ! scores.noBoostPending || ! online || ! enabled ) {
			return;
		}
		const id = requestId.current;
		const timer = window.setTimeout( async () => {
			try {
				const next = await requestSpeedScores(
					false,
					wpApiSettings.root,
					url,
					wpApiSettings.nonce
				);
				if ( id === requestId.current && next ) {
					setState( previous => ( { ...previous, scores: next } ) );
				}
			} catch {
				// The badge keeps the previous comparison; the next test measures it again.
			}
		}, 5000 );
		return () => window.clearTimeout( timer );
	}, [ status, scores, online, enabled, url ] );

	const config = refreshState?.config;
	const isPending = refreshState?.isPending;
	useEffect( () => {
		if ( config === undefined ) {
			return;
		}
		if ( lastConfig.current === undefined ) {
			lastConfig.current = config;
		}
		if ( ! enabled || ! online || isPending || config === lastConfig.current ) {
			return;
		}
		const timer = window.setTimeout( () => {
			lastConfig.current = config;
			refresh( true );
		}, 2000 );
		return () => window.clearTimeout( timer );
	}, [ config, isPending, online, enabled, refresh ] );

	return [ state, refresh ] as const;
}
