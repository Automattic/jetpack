/**
 * External dependencies
 */
import {
	useAiSuggestions,
	usePostContent,
	AiAssistantModal,
	ERROR_QUOTA_EXCEEDED,
	LANGUAGE_MAP,
	PROMPT_TONES_MAP,
	QuotaExceededMessage,
} from '@automattic/jetpack-ai-client';
import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { Button, RangeControl } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import { useCallback, useId, useState } from 'react';
/**
 * Internal dependencies
 */
import { I18nMenuDropdown } from '../../../../blocks/ai-assistant/components/i18n-dropdown-control';
import { ToneDropdownMenu } from '../../../../blocks/ai-assistant/components/tone-dropdown-control';
import './style.scss';
/**
 * Types
 */
import type { LanguageProp } from '../../../../blocks/ai-assistant/components/i18n-dropdown-control';
import type { ToneProp } from '../../../../blocks/ai-assistant/components/tone-dropdown-control';
import type { ReactNode } from 'react';

// The same feature the Excerpt panel in the post settings uses.
const FEATURE = 'jetpack-ai-content-lens';

const DEFAULT_CHARACTERS = 300;
const MIN_CHARACTERS = 100;
const MAX_CHARACTERS = 600;

// The request takes a length in words, so the character target is converted at the average word length.
const CHARACTERS_PER_WORD = 6;

export default function Excerpt( {
	placement,
	disabled = false,
	renderTrigger,
}: {
	placement: string;
	disabled?: boolean;
	renderTrigger: ( start: () => void, isDisabled: boolean ) => ReactNode;
} ) {
	const [ isModalVisible, setIsModalVisible ] = useState( false );
	const [ characters, setCharacters ] = useState( DEFAULT_CHARACTERS );
	// Unset means the post's own language and a neutral tone.
	const [ language, setLanguage ] = useState< string >();
	const [ tone, setTone ] = useState< ToneProp >();
	// Set once the user edits the generated text; cleared by the next request.
	const [ editedExcerpt, setEditedExcerpt ] = useState< string | null >( null );
	// Nothing is requested until the user has had the chance to set the length.
	const [ hasRequested, setHasRequested ] = useState( false );
	const textareaId = useId();
	const { tracks } = useAnalytics();
	const postId = useSelect( select => select( editorStore ).getCurrentPostId(), [] );
	const { getPostContent, isEditedPostEmpty } = usePostContent();
	const { editPost } = useDispatch( editorStore );
	const { increaseAiAssistantRequestsCount, dequeueAiAssistantFeatureAsyncRequest } =
		useDispatch( 'wordpress-com/plans' );

	const handleDone = useCallback( () => {
		increaseAiAssistantRequestsCount();
	}, [ increaseAiAssistantRequestsCount ] );

	const { request, stopSuggestion, reset, suggestion, requestingState, error } = useAiSuggestions( {
		onDone: handleDone,
	} );

	const isBusy = requestingState === 'requesting' || requestingState === 'suggesting';
	const excerpt = editedExcerpt ?? suggestion ?? '';

	const generate = ( isRetry = false ) => {
		setHasRequested( true );
		setEditedExcerpt( null );
		reset();
		dequeueAiAssistantFeatureAsyncRequest();
		tracks.recordEvent( 'jetpack_ai_assistant_block_request', {
			feature: FEATURE,
			placement,
			characters,
			is_retry: isRetry,
		} );

		request(
			[
				{
					role: 'jetpack-ai' as const,
					context: {
						type: 'ai-content-lens',
						contentType: 'post-excerpt',
						postId: Number( postId ),
						words: Math.round( characters / CHARACTERS_PER_WORD ),
						language,
						tone,
						content: `Post content:\n${ getPostContent() }\n`,
					},
				},
			],
			{ feature: FEATURE }
		);
	};

	const open = () => setIsModalVisible( true );

	const close = () => {
		stopSuggestion();
		reset();
		setEditedExcerpt( null );
		setHasRequested( false );
		setIsModalVisible( false );
	};

	const accept = () => {
		editPost( { excerpt } );
		tracks.recordEvent( 'jetpack_ai_assistant_block_accept', { feature: FEATURE, placement } );
		close();
	};

	return (
		<>
			{ renderTrigger( open, isEditedPostEmpty() || disabled ) }
			{ isModalVisible && (
				<AiAssistantModal
					handleClose={ close }
					title={ __( 'Generate an excerpt', 'jetpack' ) }
					maxWidth={ 512 }
				>
					<div className="jetpack-ai-excerpt">
						<RangeControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Length in characters', 'jetpack' ) }
							help={ __( 'The excerpt may be a little shorter or longer than this.', 'jetpack' ) }
							value={ characters }
							onChange={ value => setCharacters( value ?? DEFAULT_CHARACTERS ) }
							min={ MIN_CHARACTERS }
							max={ MAX_CHARACTERS }
							step={ 20 }
							disabled={ isBusy }
						/>
						<div className="jetpack-ai-excerpt__options">
							<I18nMenuDropdown
								disabled={ isBusy }
								value={ language as LanguageProp }
								label={
									LANGUAGE_MAP[ language?.split( ' ' )[ 0 ] ]?.label ?? __( 'Language', 'jetpack' )
								}
								onChange={ value => setLanguage( value ) }
							/>
							<ToneDropdownMenu
								disabled={ isBusy }
								value={ tone }
								label={ PROMPT_TONES_MAP[ tone ]?.label ?? __( 'Tone', 'jetpack' ) }
								onChange={ setTone }
							/>
						</div>
						{ error?.code === ERROR_QUOTA_EXCEEDED && <QuotaExceededMessage useLightNudge /> }
						{ error && error.code !== ERROR_QUOTA_EXCEEDED && (
							<Notice.Root intent="error">
								<Notice.Description>
									{ error.message ||
										__( 'The excerpt could not be generated. Please try again.', 'jetpack' ) }
								</Notice.Description>
							</Notice.Root>
						) }
						{ hasRequested && (
							<div className="jetpack-ai-excerpt__result">
								<label className="jetpack-ai-excerpt__label" htmlFor={ textareaId }>
									{ __( 'Excerpt', 'jetpack' ) }
								</label>
								<textarea
									id={ textareaId }
									className="components-textarea-control__input jetpack-ai-excerpt__text"
									rows={ 6 }
									value={ excerpt }
									placeholder={ isBusy ? __( 'Reading your post…', 'jetpack' ) : undefined }
									onChange={ event => setEditedExcerpt( event.target.value ) }
									readOnly={ isBusy }
								/>
								<span className="jetpack-ai-excerpt__count">
									{ sprintf(
										/* translators: %d: number of characters in the excerpt. */
										_n( '%d character', '%d characters', excerpt.length, 'jetpack' ),
										excerpt.length
									) }
								</span>
							</div>
						) }
						<div className="jetpack-ai-excerpt__actions">
							<Button variant="tertiary" onClick={ close }>
								{ __( 'Cancel', 'jetpack' ) }
							</Button>
							{ hasRequested ? (
								<>
									<Button
										variant="secondary"
										onClick={ () => generate( true ) }
										disabled={ isBusy }
										isBusy={ isBusy }
									>
										{ __( 'Generate again', 'jetpack' ) }
									</Button>
									<Button
										variant="primary"
										onClick={ accept }
										disabled={ isBusy || ! excerpt.trim() }
									>
										{ __( 'Use this excerpt', 'jetpack' ) }
									</Button>
								</>
							) : (
								<Button variant="primary" onClick={ () => generate() }>
									{ __( 'Generate excerpt', 'jetpack' ) }
								</Button>
							) }
						</div>
					</div>
				</AiAssistantModal>
			) }
		</>
	);
}
