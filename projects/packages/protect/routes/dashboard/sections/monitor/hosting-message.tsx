import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import formatNumber from '../../components/format-number';
import { recordEvent, recordViewOnce } from '../../data/tracks';
import type { UptimeDay } from './types';

const MESSAGE_PATH = '/jetpack/v4/protect-dashboard/hosting-message';
const DISMISS_PATH = `${ MESSAGE_PATH }/dismiss`;
const PLUGIN_SLUG = 'wpcom-migration';
const PLUGIN_FILE = 'wpcom-migration/wpcom_migration';
// Older versions of the plugin only have this page; newer ones still answer it.
const MIGRATION_URL = 'admin.php?page=wpcom-migration';
const PLUGIN_SEARCH_URL = 'plugin-install.php?tab=search&type=term&s=wpcom-migration';
const RECENT_DAYS = 30;
const DOWNTIME_THRESHOLD_MINUTES = 15;
// The uptime WordPress.com hosting advertises.
const WPCOM_UPTIME = 0.9999;
const PERCENT = { style: 'percent', maximumFractionDigits: 2 } as const;

/**
 * Whether the site was down long enough recently to offer the message.
 *
 * @param days - Daily uptime, oldest first.
 * @return Whether it was down for more than the threshold over the recent days.
 */
export function hasRecentDowntime( days: UptimeDay[] ): boolean {
	const minutes = days
		.slice( -RECENT_DAYS )
		.reduce( ( sum, day ) => sum + ( day.status === 'down' ? day.downtimeInMinutes : 0 ), 0 );
	return minutes > DOWNTIME_THRESHOLD_MINUTES;
}

/**
 * Install and activate the migration plugin, or activate it if it's already there.
 */
async function installMigrationPlugin() {
	try {
		await apiFetch( {
			path: '/wp/v2/plugins',
			method: 'POST',
			data: { slug: PLUGIN_SLUG, status: 'active' },
		} );
	} catch ( e ) {
		if ( ( e as { code?: string } )?.code !== 'folder_exists' ) {
			throw e;
		}
		await apiFetch( {
			path: `/wp/v2/plugins/${ PLUGIN_FILE }`,
			method: 'POST',
			data: { status: 'active' },
		} );
	}
}

/**
 * Suggests WordPress.com hosting to a site experiencing downtime issues, once WordPress.com says it may.
 *
 * @return The notice, or nothing.
 */
export default function HostingMessage() {
	const [ show, setShow ] = useState( false );
	const [ installing, setInstalling ] = useState( false );
	const [ failed, setFailed ] = useState( false );

	useEffect( () => {
		let current = true;
		apiFetch< { show: boolean } >( { path: MESSAGE_PATH } )
			.then( response => current && setShow( response.show === true ) )
			.catch( () => undefined );
		return () => {
			current = false;
		};
	}, [] );

	useEffect( () => {
		if ( show ) {
			recordViewOnce( 'jetpack_protect_hosting_message_view' );
		}
	}, [ show ] );

	const onMigrate = useCallback( async () => {
		recordEvent( 'jetpack_protect_hosting_message_click', { use_beacon: true } );
		setInstalling( true );
		setFailed( false );
		try {
			await installMigrationPlugin();
			window.location.href = MIGRATION_URL;
		} catch {
			setInstalling( false );
			setFailed( true );
		}
	}, [] );

	const onDismiss = useCallback( () => {
		recordEvent( 'jetpack_protect_hosting_message_dismiss' );
		setShow( false );
		apiFetch( { path: DISMISS_PATH, method: 'POST' } ).catch( () => undefined );
	}, [] );

	if ( ! show ) {
		return null;
	}

	return (
		<Notice.Root intent="info">
			<Notice.Title>{ __( 'Your site has been going down', 'jetpack-protect-pkg' ) }</Notice.Title>
			<Notice.Description>
				{ sprintf(
					/* translators: %s is an uptime percentage, like 99.99%. */
					__(
						'Your site was down for more than 15 minutes in the last 30 days. WordPress.com hosting has more than %s uptime.',
						'jetpack-protect-pkg'
					),
					formatNumber( WPCOM_UPTIME, PERCENT )
				) }
			</Notice.Description>
			{ failed && (
				<Notice.Description>
					{ __(
						'The migration plugin couldn’t be installed. You can install it from the plugin directory instead.',
						'jetpack-protect-pkg'
					) }
				</Notice.Description>
			) }
			<Notice.Actions>
				{ failed ? (
					<Notice.ActionLink href={ PLUGIN_SEARCH_URL }>
						{ __( 'Find the migration plugin', 'jetpack-protect-pkg' ) }
					</Notice.ActionLink>
				) : (
					<Notice.ActionButton loading={ installing } onClick={ onMigrate }>
						{ __( 'Migrate to WordPress.com', 'jetpack-protect-pkg' ) }
					</Notice.ActionButton>
				) }
			</Notice.Actions>
			<Notice.CloseIconButton onClick={ onDismiss } />
		</Notice.Root>
	);
}
