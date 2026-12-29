import { __, sprintf } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';
import { CopyButton } from './copy-button';

const instructions = () =>
	[
		sprintf(
			/* translators: %s: address of the site's WP Admin. */
			__(
				'Add a service to Jetpack Flow on my WordPress site, %s, so that my flows can use it.',
				'jetpack-flow-pkg'
			),
			new URL( '.', window.location.href ).href
		),
		'',
		__(
			'1. If I have not said which service, and what flows should send to it or receive from it, ask me.',
			'jetpack-flow-pkg'
		),
		__(
			'2. Call the ability jetpack-flow/get-connections on my site. If you cannot, stop and tell me to connect you to the site first. If the service is already listed, continue from step 5.',
			'jetpack-flow-pkg'
		),
		__(
			'3. Read the official API documentation of the service. Never guess addresses or fields.',
			'jetpack-flow-pkg'
		),
		__(
			'4. Add the service with jetpack-flow/save-service, which describes the format, and only with the actions and events I need. Never put a key or a secret address in the definition: declare a secret field for it.',
			'jetpack-flow-pkg'
		),
		__(
			'5. If the service needs keys, give me a link from jetpack-flow/create-connection-link, so that I enter them on my site. Never ask for keys in this chat.',
			'jetpack-flow-pkg'
		),
		__(
			'6. If you got a webhook_url, tell me where in the service to paste it, and to keep it private.',
			'jetpack-flow-pkg'
		),
		__(
			'7. Check the connection with jetpack-flow/get-connections. Then tell me which actions and triggers I can use now, and which hosts the service sends data to.',
			'jetpack-flow-pkg'
		),
	].join( '\n' );

/** What to paste into an AI app, so that it adds a service to this site. */
export function AgentInstructions() {
	const text = instructions();
	return (
		<Stack direction="column" gap="sm">
			<Stack align="center" justify="space-between" gap="sm">
				<Text variant="heading-sm" render={ <h3 /> }>
					{ __( 'Instructions for AI apps', 'jetpack-flow-pkg' ) }
				</Text>
				<CopyButton text={ text } />
			</Stack>
			<Text>
				{ __(
					'You can also ask an AI app connected to your site to add the service. Paste these instructions into it.',
					'jetpack-flow-pkg'
				) }
			</Text>
			<Text className="jetpack-flow-agent-instructions" render={ <div /> }>
				{ text }
			</Text>
		</Stack>
	);
}
