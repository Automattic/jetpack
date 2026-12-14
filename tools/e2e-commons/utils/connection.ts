import logger from '../logger';
import { executeWpCommand } from './cli';
import { getDotComCredentials, getSiteCredentials, isLocalSite } from './environment';
import { partnerProvisionConnection } from './partner-provision';
import { TestUtils } from '.';

/**
 * Connect Jetpack.
 */
export async function connect() {
	const creds = getDotComCredentials();
	const siteCreds = getSiteCredentials();
	await executeWpCommand( `user update ${ siteCreds.username } --user_email=${ creds.email }` );
	if ( ! creds.userId ) {
		throw new Error( 'userId is undefined' );
	}
	await partnerProvisionConnection( creds.userId, 'free', siteCreds.username );
}

/**
 * Disconnect Jetpack.
 * @return {Promise<void>} Resolves when the disconnect is complete.
 */
export async function disconnect( this: TestUtils ) {
	if ( isLocalSite() ) {
		await disconnectLocalSite();
		return;
	}
	await disconnectUser.call( this );
	await disconnectSite.call( this );
}

/**
 * Disconnect the local site and all its users through WP-CLI, and fail if it stays connected.
 *
 * The REST checks go through the tunnel and report a failed request as "not connected", which skipped the disconnect.
 * @return {Promise<void>} Resolves when the site is disconnected.
 */
async function disconnectLocalSite() {
	const state = await executeWpCommand( [
		'eval',
		'$m = new Automattic\\Jetpack\\Connection\\Manager(); if ( $m->is_connected() ) { $m->disconnect_site(); } echo $m->is_connected() ? "connected" : "disconnected";',
	] );
	if ( ! state.includes( 'disconnected' ) ) {
		throw new Error(
			`The site is still connected after disconnecting: ${ state.slice( 0, 200 ) }`
		);
	}
	logger.debug( 'Site disconnected through WP-CLI.' );
}

/**
 * Disconnect user from WordPress.com.
 * @return {Promise<void>} Resolves when the disconnect is complete.
 */
export async function disconnectUser( this: TestUtils ) {
	if ( ! ( await isUserConnected.call( this ) ) ) {
		logger.debug( 'User is not connected, no need to disconnect.' );
		return;
	}

	// Unlink current user from the related WordPress.com account.
	// `linked` as `false` will disconnect the site.
	const r = await this.requestUtils.rest( {
		method: 'POST',
		path: '/jetpack/v4/connection/user',
		data: {
			'disconnect-all-users': true,
			force: true,
			linked: false,
		},
	} );

	logger.debug( `User disconnection response: ${ JSON.stringify( r ) }` );
}

/**
 * Disconnect Jetpack installation from WordPress.com.
 * @return {Promise<void>} Resolves when the disconnect is complete.
 */
export async function disconnectSite( this: TestUtils ) {
	if ( ! ( await isSiteConnected.call( this ) ) ) {
		logger.debug( 'Site is not connected, no need to disconnect.' );
		return;
	}

	const r = await this.requestUtils.rest( {
		method: 'POST',
		path: '/jetpack/v4/connection',
		data: {
			isActive: false,
		},
	} );

	logger.debug( `Site disconnection response: ${ JSON.stringify( r ) }` );
}

/**
 * Check if the site is connected.
 * @return {Promise<boolean>} True if connected, false otherwise.
 */
export async function isSiteConnected( this: TestUtils ): Promise< boolean > {
	try {
		const r = await this.requestUtils.rest( { path: 'jetpack/v4/connection' } );
		logger.debug( `Site connection check response: ${ JSON.stringify( r ) }` );
		return r.isActive;
	} catch ( error ) {
		logger.error( `Error checking site connection: ${ error }` );
		return false;
	}
}

/**
 * Check if the user is connected.
 * @return {Promise<boolean>} True if connected, false otherwise.
 */
export async function isUserConnected( this: TestUtils ): Promise< boolean > {
	try {
		const r = await this.requestUtils.rest( { path: 'jetpack/v4/connection/data' } );
		logger.debug( `User connection check response: ${ JSON.stringify( r ) }` );
		return r.currentUser.isConnected;
	} catch ( error ) {
		logger.error( `Error checking user connection: ${ error }` );
		return false;
	}
}
