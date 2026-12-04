/**
 * Connect-account callout for a connected site whose current user has no
 * WordPress.com connection.
 */

import { CONNECTION_FROM } from '@automattic/jetpack-connection/connection-from';
import { speak } from '@wordpress/a11y';
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useEffect } from 'react';
import assetUrl from '../asset-url';
import { getAccountConnectionUrl } from '../connect-url';
import './style.scss';

/**
 * Connect-account callout card.
 *
 * @param {object}  props                   - Component props.
 * @param {string}  props.userConnectionUrl - My Jetpack's connection screen, or the host's own page.
 * @param {boolean} props.hasMyJetpack      - Whether My Jetpack is loaded on this host.
 * @param {boolean} props.isOfflineMode     - Whether the site is in offline mode.
 * @return {object} Component markup.
 */
export default function McpConnectCallout( { userConnectionUrl, hasMyJetpack, isOfflineMode } ) {
	// Announce like the notice this replaces: the design system does it via speak().
	useEffect( () => {
		speak( __( 'A user connection lets agents securely act on your behalf.', 'jetpack' ) );
	}, [] );

	const illustrationUrl = assetUrl( 'upsell-illustration.svg' );

	return (
		<div className="jetpack-ai-mcp__upsell-callout">
			<div className="jetpack-ai-mcp__upsell-callout-content">
				<h2 className="jetpack-ai-mcp__upsell-callout-title">
					{ __( 'Connect AI agents to your site', 'jetpack' ) }
				</h2>
				<p className="jetpack-ai-mcp__upsell-callout-description">
					{ __(
						'Get AI-powered assistance to help you build, edit, and redesign your site with ease.',
						'jetpack'
					) }
				</p>
				<p className="jetpack-ai-mcp__upsell-callout-description">
					{ __( 'A user connection lets agents securely act on your behalf.', 'jetpack' ) }
				</p>
				<Button
					variant="primary"
					href={ getAccountConnectionUrl( CONNECTION_FROM.jetpackAiHubMcp, {
						hasMyJetpack,
						isOfflineMode,
						userConnectionUrl,
					} ) }
				>
					{ __( 'Connect your user account', 'jetpack' ) }
				</Button>
			</div>
			{ illustrationUrl && (
				<img
					className="jetpack-ai-mcp__upsell-callout-image"
					src={ illustrationUrl }
					alt=""
					role="presentation"
				/>
			) }
		</div>
	);
}
