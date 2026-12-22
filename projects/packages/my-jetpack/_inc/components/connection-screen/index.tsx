import { Container, Col, AdminPage } from '@automattic/jetpack-components';
import { CONNECTION_FROM, isStandardEntryPoint } from '@automattic/jetpack-connection';
import { __ } from '@wordpress/i18n';
import useAnalytics from '../../hooks/use-analytics';
import { useMyJetpackConnectionTracking } from '../../hooks/use-connection-error-tracking';
import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import useMyJetpackReturnToPage from '../../hooks/use-my-jetpack-return-to-page';
import { useRouteSearch } from '../../router-bridge';
import CloseLink from '../close-link';
import ConnectionScreenBody from './body';
import ConnectionScreenFooter from './footer';
import styles from './styles.module.scss';
import type { FC } from 'react';

const ConnectionScreen: FC = () => {
	const search = useRouteSearch();
	// The router hands back an unquoted `true` as a boolean and a quoted one as a string.
	const shouldSkipPricing = String( search.skip_pricing ) === 'true';
	// Forward the name of the link that opened this screen, so the connection is counted by it.
	// An older shared jetpack-connection script may lack these exports: fall back to `my-jetpack`.
	const from =
		typeof search.from === 'string' && isStandardEntryPoint?.( search.from )
			? search.from
			: ( CONNECTION_FROM?.myJetpackConnectionScreen ?? 'my-jetpack' );
	const returnToPage = useMyJetpackReturnToPage();
	const { recordEvent } = useAnalytics();
	const tracking = useMyJetpackConnectionTracking( recordEvent );
	const { apiRoot, apiNonce, registrationNonce } = useMyJetpackConnection();
	return (
		<AdminPage className="jp-my-jetpack-connection" showHeader={ false } showBackground={ false }>
			{ /* The admin shell keeps its progress bar up until the page has an h1 with text. */ }
			<h1 className="screen-reader-text">{ __( 'Connect Jetpack', 'jetpack-my-jetpack' ) }</h1>
			<Container horizontalSpacing={ 8 } horizontalGap={ 0 }>
				<Col className={ styles[ 'relative-col' ] }>
					<CloseLink
						className={ styles[ 'close-link' ] }
						accessibleName={ __( 'Go back to previous screen', 'jetpack-my-jetpack' ) }
					/>
				</Col>
				<Col>
					<ConnectionScreenBody
						from={ from }
						redirectUri={ returnToPage }
						apiRoot={ apiRoot }
						apiNonce={ apiNonce }
						registrationNonce={ registrationNonce }
						skipPricingPage={ shouldSkipPricing }
						footer={ <ConnectionScreenFooter /> }
						{ ...tracking }
						trackingPlacement="connection_screen"
					/>
				</Col>
			</Container>
		</AdminPage>
	);
};

export default ConnectionScreen;
