import jetpackAnalytics from '@automattic/jetpack-analytics';
import { getSiteType } from '@automattic/jetpack-script-data';
import { useCallback, useEffect, useRef } from 'react';
import { getMyJetpackWindowInitialState } from '../../data/utils/get-my-jetpack-window-state';
import useMyJetpackConnection from '../use-my-jetpack-connection';

export type TracksEvent = `jetpack_${ string }`; // Enforces the event name to start with "jetpack_"
export type TracksProperties = Record< Lowercase< string >, unknown >; // Defines the shape of the properties object

// `getSiteType()` names the self-hosted case `jetpack`; Tracks reports it as `self-hosted`.
const SITE_TYPES = { simple: 'simple', woa: 'atomic', jetpack: 'self-hosted' } as const;

export type TracksRecordEvent = ( event: TracksEvent, properties?: TracksProperties ) => void;

const useAnalytics = () => {
	const {
		isUserConnected,
		isSiteConnected,
		connectedPlugins,
		userConnectionData = {},
	} = useMyJetpackConnection();
	const { login, ID } = userConnectionData.currentUser?.wpcomUser || {};
	const { myJetpackVersion = '', planSlug = '', tracks } = getMyJetpackWindowInitialState();
	const siteType = SITE_TYPES[ getSiteType() ];

	/**
	 * Initialize tracks with user data.
	 * Should run when we have a connected user.
	 */
	useEffect( () => {
		if ( isUserConnected && ID && login ) {
			jetpackAnalytics.initialize( ID, login );
		}
	}, [ ID, isUserConnected, login ] );

	// Concatenated plugins slugs in alphabetical order, from a list of `{ slug }` or a map keyed by slug.
	const connectedPluginsSlugs = (
		Array.isArray( connectedPlugins )
			? connectedPlugins.map( plugin => ( plugin as { slug?: unknown } )?.slug )
			: Object.keys( connectedPlugins || {} )
	)
		.filter( ( slug ): slug is string => typeof slug === 'string' && slug !== '' )
		.sort()
		.join( ',' )
		.replaceAll( 'jetpack-', '' );

	// Read when an event fires: `recordEvent` stays stable, but the connection can change while mounted.
	const connection = useRef( { isSiteConnected, isUserConnected, connectedPluginsSlugs } );
	connection.current = { isSiteConnected, isUserConnected, connectedPluginsSlugs };

	/**
	 * Like tracks.recordEvent but provides specifics to My Jetpack
	 *
	 * @param {string} event      - event name
	 * @param {object} properties - event propeties
	 */
	const recordEvent = useCallback< TracksRecordEvent >( ( event, properties ) => {
		jetpackAnalytics.tracks.recordEvent( event, {
			version: myJetpackVersion,
			is_site_connected: connection.current.isSiteConnected,
			is_user_connected: connection.current.isUserConnected,
			referring_plugins: connection.current.connectedPluginsSlugs,
			plan: planSlug,
			site_type: siteType,
			is_a11n: tracks?.isA11n ?? false,
			is_test: tracks?.isTest ?? false,
			...properties,
		} );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	return { recordEvent };
};

export default useAnalytics;
