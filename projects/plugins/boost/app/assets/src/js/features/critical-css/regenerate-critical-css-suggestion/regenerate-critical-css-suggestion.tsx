import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import { RegenerationReason } from '$features/critical-css';

const suggestionMap: { [ key: string ]: string } = {
	page_saved: __(
		"We noticed you've recently published a new page on your site that may affect its HTML/CSS structure.",
		'jetpack-boost'
	),
	post_saved: __(
		"We noticed you've recently published a new post on your site that may affect its HTML/CSS structure.",
		'jetpack-boost'
	),
	switched_theme: __(
		"We noticed you've recently updated your theme that may affect your site's HTML/CSS structure.",
		'jetpack-boost'
	),
	plugin_change: __(
		"We noticed you've recently updated a plugin that may affect your site's HTML/CSS structure.",
		'jetpack-boost'
	),
	styles_saved: __(
		"We noticed you've recently updated your site's styles, which may affect its HTML/CSS structure.",
		'jetpack-boost'
	),
	cornerstone_page_saved: __( 'A Cornerstone Page was updated.', 'jetpack-boost' ),
	cornerstone_pages_list_updated: __(
		'The list of Cornerstone Pages was updated.',
		'jetpack-boost'
	),
};

const getSuggestionMessage = ( type: RegenerationReason | null ) => {
	if ( typeof type === 'string' && type in suggestionMap ) {
		return suggestionMap[ type ];
	}

	return __(
		'We noticed some updates to your site that may have changed your HTML/CSS structure.',
		'jetpack-boost'
	);
};

type Props = {
	regenerateReason: RegenerationReason | null;
	onRegenerate?: () => void;
};

export const RegenerateCriticalCssSuggestion = ( { regenerateReason, onRegenerate }: Props ) => {
	if ( ! regenerateReason ) {
		return null;
	}

	return (
		<Notice.Root intent="info">
			<Notice.Title>{ __( 'Regenerate Critical CSS', 'jetpack-boost' ) }</Notice.Title>
			<Notice.Description>
				<p>{ getSuggestionMessage( regenerateReason ) }</p>
				<p>
					{ __(
						'Please regenerate your Critical CSS to maintain optimal site performance.',
						'jetpack-boost'
					) }
				</p>
			</Notice.Description>
			{ onRegenerate && (
				<Notice.Actions>
					<Notice.ActionButton onClick={ onRegenerate }>
						{ __( 'Regenerate', 'jetpack-boost' ) }
					</Notice.ActionButton>
				</Notice.Actions>
			) }
		</Notice.Root>
	);
};
