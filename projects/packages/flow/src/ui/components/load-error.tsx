import { __ } from '@wordpress/i18n';
import { bug } from '@wordpress/icons';
import { Button, EmptyState } from '@wordpress/ui';

/** Stands in for a page that could not load what it needs. */
export const LoadError = () => (
	<EmptyState.Root role="alert">
		<EmptyState.Icon icon={ bug } />
		<EmptyState.Title>
			{ __( 'When this happens, try again', 'jetpack-flow-pkg' ) }
		</EmptyState.Title>
		<EmptyState.Description>
			{ __(
				'Flow lost its flow and couldn’t load this page. Take a sip of coffee and give it another go. If it’s still stuck after that, your site’s error log may know who did it.',
				'jetpack-flow-pkg'
			) }
		</EmptyState.Description>
		<EmptyState.Actions>
			<Button onClick={ () => window.location.reload() }>
				{ __( 'Try again', 'jetpack-flow-pkg' ) }
			</Button>
		</EmptyState.Actions>
	</EmptyState.Root>
);
