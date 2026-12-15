import { Button, Placeholder } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

const LoadingError = ( { detail, isRetrying, onRetry } ) => {
	return (
		<Placeholder
			icon="lock"
			label={ __( 'Donations', 'jetpack' ) }
			instructions={ __(
				'We couldn’t load your donation settings. Make sure your site is online and connected to WordPress.com, then try again.',
				'jetpack'
			) }
		>
			<Button
				variant="secondary"
				onClick={ onRetry }
				isBusy={ isRetrying }
				disabled={ isRetrying }
				accessibleWhenDisabled
				__next40pxDefaultSize
			>
				{ __( 'Try again', 'jetpack' ) }
			</Button>
			{ detail && (
				<p className="donations__loading-error-detail">
					{
						/* translators: %s is the error message returned by the server. */
						sprintf( __( 'Details: %s', 'jetpack' ), detail )
					}
				</p>
			) }
		</Placeholder>
	);
};

export default LoadingError;
