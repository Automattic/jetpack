import { useLocale } from '@automattic/i18n-utils';
import { Button, FormTokenField } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { memo } from 'react';
import { wpcomTrackEvent } from '../../../../common/tracks';
import FormInputCheckbox from './form-checkbox';
import FormLabel from './form-label';
import useAddTagsToPost from './use-add-tags-to-post';
import type { JSX } from 'react';

type PostMeta = {
	reader_suggested_tags: string;
};

type CoreEditorPlaceholder = {
	getCurrentPost: ( ...args: unknown[] ) => {
		id: number;
		meta: PostMeta;
	};
};

type SuggestedTagsEventProps = {
	number_of_original_suggested_tags: number;
	number_of_selected_tags: number;
	number_of_suggested_tags_selected: number;
	number_of_added_tags: number;
};

type SuggestedTagsProps = {
	setShouldShowSuggestedTags: ( shouldShow: boolean ) => void;
	onDontShowAgainChange: ( checked: boolean ) => void;
};

/**
 * Display the suggested tags.
 *
 * @param  props - The props of the component.
 * @return {JSX.Element} The SuggestedTags component.
 */
function SuggestedTags( props: SuggestedTagsProps ): JSX.Element {
	const localeSlug = useLocale();
	const { id: postId, meta: postMeta } = useSelect(
		select => ( select( 'core/editor' ) as CoreEditorPlaceholder ).getCurrentPost(),
		[]
	);
	const { createNotice } = useDispatch( noticesStore );
	const origSuggestedTags = postMeta?.reader_suggested_tags
		? JSON.parse( postMeta.reader_suggested_tags )
		: [];
	const [ selectedTags, setSelectedTags ] = useState( origSuggestedTags );
	const onAddTagsButtonClick = ( numAddedTags: number ) => {
		// Compare origSuggestedTags and selectedTags and determine the number of tags that are different
		const numSuggestedTags = origSuggestedTags.length;
		const numSelectedTags = selectedTags.length;
		const numSameTags = origSuggestedTags.filter( ( tag: string ) =>
			selectedTags.includes( tag )
		).length;
		const eventProps: SuggestedTagsEventProps = {
			number_of_original_suggested_tags: numSuggestedTags,
			number_of_selected_tags: numSelectedTags,
			number_of_suggested_tags_selected: numSameTags,
			number_of_added_tags: numAddedTags,
		};
		wpcomTrackEvent( 'calypso_editor_recommended_tags_add_tags', eventProps );
		if ( numAddedTags > 0 ) {
			// Prefer 1 === n over _n when the count is not in the string.
			// https://github.com/Automattic/jetpack/issues/27672#issuecomment-1334099804
			createNotice(
				'success',
				1 === numAddedTags
					? __( 'Tag Added.', 'jetpack-mu-wpcom' )
					: _x( 'Tags Added.', '', 'jetpack-mu-wpcom' ),
				{
					type: 'snackbar',
				}
			);
		} else {
			createNotice( 'warning', __( 'No Tags Added.', 'jetpack-mu-wpcom' ), {
				type: 'snackbar',
			} );
		}
		props.setShouldShowSuggestedTags( false );
	};
	const { saveTags } = useAddTagsToPost( postId, selectedTags, onAddTagsButtonClick );
	const [ isSavingTags, setIsSavingTags ] = useState( false );

	useEffect( () => {
		if ( origSuggestedTags?.length === 0 ) {
			// Check if localeSlug begins with 'en'
			if ( localeSlug && localeSlug.startsWith( 'en' ) ) {
				wpcomTrackEvent( 'calypso_editor_recommended_tags_no_suggested_tags' );
			}
			props.setShouldShowSuggestedTags( false );
		} else {
			wpcomTrackEvent( 'calypso_editor_recommended_tags_show_suggested_tags', {
				number_of_original_suggested_tags: origSuggestedTags.length,
			} );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const onChangeSelectedTags = ( newTags: ( string | TokenItem )[] ) => {
		setSelectedTags( newTags );
		wpcomTrackEvent( 'calypso_editor_recommended_tags_update_suggested_tags' );
	};

	const tokenField = (
		<FormTokenField
			value={ selectedTags }
			onChange={ onChangeSelectedTags }
			label={ __( 'Tags', 'jetpack-mu-wpcom' ) }
			__next40pxDefaultSize={ true }
			__nextHasNoMarginBottom={ true }
		/>
	);

	return (
		<div className="wpcom-block-editor-post-published-recommended-tags-modal__suggest-tags">
			<h1>{ __( 'Recommended tags', 'jetpack-mu-wpcom' ) }</h1>
			<p>
				{ __(
					'Based on the topics and themes in your post, here are some suggested tags to consider:',
					'jetpack-mu-wpcom'
				) }
			</p>
			{ tokenField }
			<p>{ __( 'Adding tags can help drive more traffic to your post.', 'jetpack-mu-wpcom' ) }</p>
			<div className="wpcom-block-editor-post-published-recommended-tags-modal__actions">
				<div className="wpcom-block-editor-post-published-recommended-tags-modal__actions-checkbox">
					<FormLabel htmlFor="toggle" className="is-checkbox">
						<FormInputCheckbox id="toggle" onChange={ props.onDontShowAgainChange } />
						<span>{ __( "Don't show again", 'jetpack-mu-wpcom' ) }</span>
					</FormLabel>
				</div>
				<Button
					className="wpcom-block-editor-post-published-recommended-tags-modal__save-tags"
					onClick={ async () => {
						setIsSavingTags( true );
						await saveTags();
						setIsSavingTags( false );
					} }
					variant="primary"
					isBusy={ isSavingTags }
				>
					{ __( 'Add these tags', 'jetpack-mu-wpcom' ) }
				</Button>
			</div>
		</div>
	);
}

export default memo( SuggestedTags );
