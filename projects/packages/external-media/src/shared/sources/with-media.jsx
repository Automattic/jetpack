import { isSimpleSite } from '@automattic/jetpack-script-data';
import { formatNumber } from '@automattic/number-formatters';
import apiFetch from '@wordpress/api-fetch';
import { withNotices, Modal } from '@wordpress/components';
import { createHigherOrderComponent } from '@wordpress/compose';
import { withSelect } from '@wordpress/data';
import { Component } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { UP, DOWN, LEFT, RIGHT } from '@wordpress/keycodes';
import clsx from 'clsx';
import { uniqBy } from 'lodash';
import { PATH_RECENT } from '../constants';
import { authenticateMediaSource } from '../media-service';
import { MediaSource } from '../media-service/types';
import './with-media.scss';

const COPY_BATCH_SIZE = 10;

/**
 * withMedia
 *
 * @param {MediaSource} mediaSource  - External media sources.
 * @param {object}      mediaOptions - The options of the media.
 * @return {Function} - The function to create higher order component.
 */
export default function withMedia( mediaSource = MediaSource.Unknown, mediaOptions = {} ) {
	return createHigherOrderComponent( OriginalComponent => {
		// Legacy class as it was ported from an older codebase.
		class WithMediaComponent extends Component {
			constructor( props ) {
				super( props );

				this.defaultAccount = {
					image: '',
					name: '',
				};

				this.state = {
					account: this.defaultAccount,
					media: [],
					nextHandle: false,
					isLoading: false,
					isCopying: null,
					isAuthenticated: true,
					path: { ID: PATH_RECENT },
				};
			}

			copiedMedia = new Map();

			copyInProgress = false;

			contentRef = el => {
				if ( el ) {
					// Store modal content.
					this.contentElement = el;
					// Find the modal wrapper.
					this.modalElement = el.closest( '.jetpack-external-media-browser' );

					// Attach the listener if found.
					if ( this.modalElement ) {
						this.modalElement.addEventListener( 'keydown', this.stopArrowKeysPropagation );
					}
				} else if ( this.modalElement ) {
					// Remove listeners when unmounting.
					this.modalElement.removeEventListener( 'keydown', this.stopArrowKeysPropagation );
					this.modalElement = null;
					this.contentElement = null;
				}
			};

			stopArrowKeysPropagation = event => {
				/**
				 * When the External Media modal is open, pressing any arrow key causes
				 * it to close immediately. This is happening because the keydown event
				 * propagates outside the modal, triggering a re-render and a blur event
				 * eventually. We could avoid that by isolating the modal from the Image
				 * block render scope, but it is not possible in current implementation.
				 *
				 * This handler makes sure that the keydown event doesn't propagate further,
				 * which fixes the issue described above while still keeping arrow keys
				 * functional inside the modal.
				 *
				 * This can be removed once
				 * https://github.com/WordPress/gutenberg/issues/22940 is fixed.
				 */
				if (
					[ UP, DOWN, LEFT, RIGHT ].includes( event.keyCode ) &&
					! event.target.classList.contains( 'jetpack-external-media-browser__media__item' ) // Only let arrow key navigation on media grid items through. All others need to be stopped.
				) {
					event.stopPropagation();
				}
			};

			setAuthenticated = isAuthenticated => {
				this.setState( { isAuthenticated } );
				authenticateMediaSource( mediaSource, isAuthenticated );
			};

			mergeMedia( initial, media ) {
				return uniqBy( initial.concat( media ), 'ID' );
			}

			getRequestUrl( base ) {
				const { nextHandle } = this.state;

				if ( nextHandle ) {
					return base + '&page_handle=' + encodeURIComponent( nextHandle );
				}

				return base;
			}

			getMedia = ( url, resetMedia = false, isLoading = true ) => {
				if ( this.abortController ) {
					this.abortController.abort();
				}

				if ( resetMedia ) {
					this.props.noticeOperations.removeAllNotices();
				}

				this.setState(
					{
						account: resetMedia ? this.defaultAccount : this.state.account,
						isLoading: isLoading,
						media: resetMedia ? [] : this.state.media,
						nextHandle: resetMedia ? false : this.state.nextHandle,
					},
					() => this.getMediaRequest( url )
				);
			};

			handleApiError = error => {
				if ( error.name === 'AbortError' ) {
					// We don't want to log aborted requests.
					return;
				}

				if ( error.code === 'authorization_required' ) {
					this.setAuthenticated( false );
					this.setState( { isLoading: false, isCopying: false } );
					return;
				}

				// Normalize upload errors.
				if ( error.errors?.length ) {
					error = {
						code: error.errors[ 0 ].error,
						message: error.errors[ 0 ].message,
					};
				}

				const { noticeOperations } = this.props;
				noticeOperations.removeAllNotices();
				noticeOperations.createErrorNotice(
					error.code === 'internal_server_error' ? 'Internal server error' : error.message
				);

				this.setState( { isLoading: false, isCopying: false } );
			};

			selectMediaForMode = result => {
				const { addToGallery, multiple, existingMedia } = this.props;

				if ( multiple ) {
					// For galleries, merge existing images with new selections
					if ( addToGallery && existingMedia && existingMedia.length > 0 ) {
						return existingMedia.concat( result );
					}
					return result;
				}
				return result[ 0 ];
			};

			getMediaRequest = url => {
				const { nextHandle, media } = this.state;

				if ( nextHandle === false && media.length > 0 ) {
					/**
					 * Tried to make a request with no nextHandle. This can happen because
					 * InfiniteScroll sometimes triggers a request when the number of
					 * items is less than the scroll area. It should really be fixed
					 * there, but until that time...
					 */
					this.setState( {
						isLoading: false,
					} );

					return;
				}

				const path = this.getRequestUrl( url );
				const method = 'GET';

				this.abortController =
					typeof window.AbortController === 'undefined' ? undefined : new window.AbortController();

				apiFetch( {
					path,
					method,
					parse: window.wpcomFetch === undefined,
					signal: this.abortController?.signal,
				} )
					.then( result => {
						// If we don't have media available, we should show an error instead of crashing the editor.
						if ( ! Array.isArray( result?.media ) ) {
							// Stop infinite scroll from requesting the failed page again.
							this.setState( { nextHandle: false } );
							throw { code: 'internal_server_error' };
						}
						this.setState( {
							account: result.meta.account,
							media: this.mergeMedia( media, result.media ),
							nextHandle: result.meta.next_page,
							isLoading: false,
						} );
						this.setAuthenticated( true );
						this.abortController = null;
					} )
					.catch( this.handleApiError );
			};

			copyMedia = async ( items, apiUrl, source, shouldProxy = false ) => {
				if ( this.copyInProgress ) {
					return;
				}
				this.copyInProgress = true;
				this.setState( { isCopying: items } );
				this.props.noticeOperations.removeAllNotices();

				// If we have a modal element set, focus it.
				// Otherwise focus is reset to the body instead of staying within the Modal.
				if ( this.modalElement ) {
					this.modalElement.focus();
				}

				const simpleSite = isSimpleSite();
				// Simple sites return successes and errors separately, without a reliable per-item mapping.
				const batchSize = simpleSite ? 1 : COPY_BATCH_SIZE;
				const pending = items.filter( item => ! this.copiedMedia.has( item.ID ) );
				try {
					for ( let i = 0; i < pending.length; i += batchSize ) {
						const batch = pending.slice( i, i + batchSize );
						let result = await apiFetch( {
							path: apiUrl,
							method: 'POST',
							data: {
								external_ids: batch.map( item => item.guid ), // WPCOM.
								media: batch.map( item => ( {
									guid: item.guid,
									caption: item.caption,
									title: item.title,
								} ) ),
								service: source, // WPCOM.
								post_id: this.props.postId,
								should_proxy: shouldProxy,
							},
						} );

						let simpleError;
						if ( simpleSite ) {
							simpleError = Object.values( result.errors ?? {} )[ 0 ];
							result = ( result.media ?? [] ).map( image => ( {
								alt: image.alt,
								caption: image.caption,
								id: image.ID,
								type: 'image',
								url: image.URL,
							} ) );
						}

						if (
							! Array.isArray( result ) ||
							result.length > batch.length ||
							( ! simpleError && result.length !== batch.length )
						) {
							throw { code: 'internal_server_error' };
						}

						// Keep confirmed uploads even when another item in the same batch fails.
						result.forEach( ( media, index ) => {
							if ( media?.id && ! media.errors ) {
								this.copiedMedia.set( batch[ index ].ID, media );
							}
						} );

						if ( simpleError ) {
							throw { code: simpleError.error, message: simpleError.message };
						}

						const itemWithErrors = result.find( item => item?.errors );
						if ( itemWithErrors ) {
							const { errors } = itemWithErrors;
							const firstErrorKey = Object.keys( errors )[ 0 ];
							const message = errors[ firstErrorKey ];
							throw {
								code: firstErrorKey,
								message: Array.isArray( message ) ? message[ 0 ] : message,
							};
						}
						if ( result.some( media => ! media?.id ) ) {
							throw { code: 'internal_server_error' };
						}
					}
				} catch ( error ) {
					this.handleApiError( error );

					const copiedCount = items.filter( item => this.copiedMedia.has( item.ID ) ).length;
					if ( copiedCount > 0 ) {
						this.props.noticeOperations.createErrorNotice(
							sprintf(
								/* translators: 1: number of items imported, 2: number of items selected. */
								__(
									'%1$s of %2$s items were added to your media library before the import stopped.',
									'jetpack-external-media'
								),
								formatNumber( copiedCount ),
								formatNumber( items.length )
							)
						);
					}
					if ( [ 'fetch_error', 'invalid_json', 'internal_server_error' ].includes( error.code ) ) {
						this.props.noticeOperations.createErrorNotice(
							__(
								'The last request may have added more items. Check your media library before retrying.',
								'jetpack-external-media'
							)
						);
					}
					return;
				} finally {
					this.copyInProgress = false;
					this.setState( { isCopying: false } );
				}

				const copied = items.map( item => this.copiedMedia.get( item.ID ) );
				this.copiedMedia.clear();
				this.props.onClose();
				this.props.onSelect( this.selectMediaForMode( copied ) );
			};

			mapImageToResult = image => ( {
				alt: image.name,
				caption: image.caption,
				id: image.ID,
				type: 'image',
				url: image.url,
				sizes: {
					thumbnail: { url: image.thumbnails.thumbnail },
					large: { url: image.thumbnails.large },
				},
			} );

			insertMedia = items => {
				this.setState( { isCopying: items } );
				this.props.noticeOperations.removeAllNotices();

				// If we have a modal element set, focus it.
				// Otherwise focus is reset to the body instead of staying within the Modal.
				if ( this.modalElement ) {
					this.modalElement.focus();
				}
				let result;

				// insert media
				if ( items.length !== 0 ) {
					result = items.map( this.mapImageToResult );
				} else {
					result = [ this.mapImageToResult( items ) ];
				}

				this.props.onClose();
				this.props.onSelect( this.selectMediaForMode( result ) );
				// end insert media
			};

			onChangePath = ( path, cb ) => {
				this.setState( { path }, cb );
			};

			getTitle = () => {
				const { getTitle } = this.props;
				const { isCopying } = this.state;
				const defaultTitle =
					mediaSource !== 'jetpack_app_media' ? __( 'Select media', 'jetpack-external-media' ) : '';

				const title = isCopying ? __( 'Inserting media', 'jetpack-external-media' ) : defaultTitle;
				if ( getTitle ) {
					return getTitle( { title, isCopying } );
				}

				return title;
			};

			getTexts = () => {
				const { externalSource, isImport } = this.props;
				const { isCopying } = this.state;

				if ( isImport ) {
					return {
						title: sprintf(
							/* translators: %s is the name of the external media */
							__( 'Import from %s', 'jetpack-external-media' ),
							externalSource.label
						),
						description: sprintf(
							/* translators: %s is the name of the external media */
							__( 'Import media from %s into the Media Library.', 'jetpack-external-media' ),
							externalSource.label
						),
					};
				}

				const defaultTitle =
					mediaSource !== 'jetpack_app_media'
						? sprintf(
								/* translators: %s is the name of the external media */
								__( 'Select media from %s', 'jetpack-external-media' ),
								externalSource.label
							)
						: '';
				return {
					title: isCopying ? __( 'Inserting media', 'jetpack-external-media' ) : defaultTitle,
					description: isCopying
						? __(
								'When the media is finished copying and inserting, you will be returned to the editor.',
								'jetpack-external-media'
							)
						: __(
								'Select the media you would like to insert into the editor.',
								'jetpack-external-media',
								/* dummy arg to avoid bad minification */ 0
							),
				};
			};

			render() {
				const { account, isAuthenticated, isCopying, isLoading, media, nextHandle, path } =
					this.state;
				const { allowedTypes, multiple = false, selectButtonText, noticeUI, onClose } = this.props;

				const { title, description } = this.getTexts();

				const describedby = 'jetpack-external-media-browser__description';
				const classes = clsx( {
					'jetpack-external-media-browser__modal': true,
					'jetpack-external-media-browser__modal--is-copying': isCopying,
					'is-jetpack-app-media': mediaSource === 'jetpack_app_media',
				} );

				return (
					<Modal
						onRequestClose={ onClose }
						title={ title }
						aria={ { describedby } }
						className={ classes }
						size={ mediaOptions.modalSize }
					>
						<div ref={ this.contentRef }>
							{ noticeUI }

							<p
								id={ describedby }
								className="jetpack-external-media-browser__modal--visually-hidden"
							>
								{ description }
							</p>

							<OriginalComponent
								className="jetpack-external-media-browser__modal-content"
								account={ account }
								getMedia={ this.getMedia }
								copyMedia={ this.copyMedia }
								insertMedia={ this.insertMedia }
								isCopying={ isCopying }
								isLoading={ isLoading }
								media={ media }
								pageHandle={ nextHandle }
								allowedTypes={ allowedTypes }
								isAuthenticated={ isAuthenticated }
								setAuthenticated={ this.setAuthenticated }
								multiple={ multiple }
								selectButtonText={ selectButtonText }
								path={ path }
								onChangePath={ this.onChangePath }
								noticeOperations={ this.props.noticeOperations }
							/>
						</div>
					</Modal>
				);
			}
		}

		return withSelect( ( select, ownProps ) => {
			const currentPost = select( 'core/editor' ).getCurrentPost();
			// Templates and template parts' numerical ID is stored in `wp_id`.
			const currentPostId =
				typeof currentPost?.id === 'number' ? currentPost.id : currentPost?.wp_id;

			// we only get the ids in the value prop, so we need to fetch the media objects
			let existingMedia = [];
			if ( ownProps.addToGallery && ownProps.value && ownProps.value.length > 0 ) {
				const coreSelect = select( 'core' );
				existingMedia = ownProps.value
					.map( id => coreSelect?.getMedia?.( id ) )
					.filter( Boolean )
					.map( media => ( {
						id: media.id,
						url: media.source_url,
						alt: media.alt_text || '',
						caption: media.caption?.raw || '',
						type: 'image',
					} ) );
			}

			return {
				postId: currentPostId ?? 0,
				existingMedia,
			};
		} )( withNotices( WithMediaComponent ) );
	} );
}
