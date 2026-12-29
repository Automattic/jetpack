import { TermsOfService } from '@automattic/jetpack-components';
import { getRegistrationErrorSummary } from '@automattic/jetpack-connection/connection-error-message';
import { CONNECTION_FROM } from '@automattic/jetpack-connection/connection-from';
import useConnection from '@automattic/jetpack-connection/use-connection';
import { __ } from '@wordpress/i18n';
import { Button, Stack } from '@wordpress/ui';
import { ErrorNotice } from './single-account';
import type { ReactNode } from 'react';

/** Connects the site to WordPress.com without leaving the page, as no user account is needed. */
export function JetpackConnection( {
	onConnected,
	children,
}: {
	onConnected: () => void;
	/** Shown beside the button. */
	children: ReactNode;
} ) {
	const { handleRegisterSite, siteIsRegistering, registrationError, isOfflineMode } = useConnection(
		{ from: CONNECTION_FROM.jetpackFlowSetup, skipUserConnection: true }
	);
	const label = __( 'Connect Jetpack', 'jetpack-flow-pkg' );

	const connect = () =>
		handleRegisterSite().then( onConnected, () => {
			// The hook keeps the error, which shows below.
		} );

	return (
		<>
			{ registrationError && (
				<ErrorNotice>
					{ getRegistrationErrorSummary( registrationError, isOfflineMode ) ||
						__( 'Could not connect Jetpack. Try again.', 'jetpack-flow-pkg' ) }
				</ErrorNotice>
			) }
			<Stack align="center" gap="sm" wrap="wrap">
				<Button
					size="compact"
					loading={ siteIsRegistering }
					disabled={ siteIsRegistering }
					onClick={ connect }
				>
					{ label }
				</Button>
				{ children }
			</Stack>
			<TermsOfService variant="body-sm" agreeButtonLabel={ label } />
		</>
	);
}
