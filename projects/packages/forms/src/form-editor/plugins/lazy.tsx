/**
 * The form editor's script loads in every post editor, because a person can go from a post to a form
 * without loading a new page. Its panels are most of its size, so they load when a form opens.
 */
import { lazy, Suspense } from '@wordpress/element';

export const EMBED_CODE_PANEL_PLUGIN = 'jetpack-form-embed-code-panel';
export const FORM_POST_PUBLISH_PANEL_PLUGIN = 'jetpack-form-post-publish';
export const JETPACK_FORM_PRE_PUBLISH_PANEL = 'jetpack-form-pre-publish';
export const HEADER_ACTIONS_PLUGIN = 'jetpack-form-header-actions';

const lazyPanel = ( name: keyof typeof import( './panels.tsx' ) ) => {
	const Panel = lazy( () =>
		import( './panels.tsx' ).then( panels => ( { default: panels[ name ] } ) )
	);
	return () => (
		<Suspense fallback={ null }>
			<Panel />
		</Suspense>
	);
};

export const EmbedCodePanel = lazyPanel( 'EmbedCodePanel' );
export const FormPostPublishPanel = lazyPanel( 'FormPostPublishPanel' );
export const FormPrePublishPanel = lazyPanel( 'FormPrePublishPanel' );
export const HeaderActions = lazyPanel( 'HeaderActions' );
