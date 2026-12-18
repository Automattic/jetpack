import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import formatNumber from '../../components/format-number';
import { recordEvent, recordViewOnce } from '../../data/tracks';
import type { UptimeDay } from './types';

const MESSAGE_PATH = '/jetpack/v4/protect-dashboard/hosting-message';
const DISMISS_PATH = `${ MESSAGE_PATH }/dismiss`;
const PLUGIN_SLUG = 'wpcom-migration';
const PLUGIN_FILE = 'wpcom-migration/wpcom_migration';
const MIGRATION_URL = 'admin.php?page=wpcom-migration-status';
const PLUGIN_SEARCH_URL = 'plugin-install.php?tab=search&type=term&s=wpcom-migration';
const RECENT_DAYS = 30;
const DOWNTIME_THRESHOLD_MINUTES = 60;
// The uptime WordPress.com hosting advertises.
const WPCOM_UPTIME = 0.9999;
const PERCENT = { style: 'percent', maximumFractionDigits: 2 } as const;

/**
 * Minutes the site was down over the recent days.
 *
 * @param days - Daily uptime, oldest first.
 * @return The minutes.
 */
export function getRecentDowntime( days: UptimeDay[] ): number {
	return days
		.slice( -RECENT_DAYS )
		.reduce( ( sum, day ) => sum + ( day.status === 'down' ? day.downtimeInMinutes : 0 ), 0 );
}

/**
 * Whether the site was down long enough recently to offer the message.
 *
 * @param days - Daily uptime, oldest first.
 * @return Whether it was down for at least the threshold over the recent days.
 */
export function hasRecentDowntime( days: UptimeDay[] ): boolean {
	return getRecentDowntime( days ) >= DOWNTIME_THRESHOLD_MINUTES;
}

/**
 * A downtime as whole minutes, or as whole hours from an hour up, rounded down to keep "at least" true.
 *
 * @param minutes - The downtime in minutes.
 * @return The duration.
 */
export function formatDowntime( minutes: number ): string {
	if ( minutes < 60 ) {
		/* translators: %d is a number of minutes. */
		return sprintf( _n( '%d minute', '%d minutes', minutes, 'jetpack-protect-pkg' ), minutes );
	}
	const hours = Math.floor( minutes / 60 );
	/* translators: %d is a number of hours. */
	return sprintf( _n( '%d hour', '%d hours', hours, 'jetpack-protect-pkg' ), hours );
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
 * @param props                 - Props.
 * @param props.downtimeMinutes - Minutes the site was down over the last 30 days.
 * @return The notice, or nothing.
 */
export default function HostingMessage( { downtimeMinutes }: { downtimeMinutes: number } ) {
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
			<Notice.Title>
				{ __( 'Looks like your site has gone down lately', 'jetpack-protect-pkg' ) }
			</Notice.Title>
			<Notice.Description>
				{ sprintf(
					/* translators: %1$s is a duration, like "2 hours". %2$s is an uptime percentage, like 99.99%. */
					__(
						'We noticed your site has been down for at least %1$s over the last 30 days. We want the best for your site and recommend hosting with WordPress.com, which has over %2$s uptime. You can migrate right from your admin.',
						'jetpack-protect-pkg'
					),
					formatDowntime( downtimeMinutes ),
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
