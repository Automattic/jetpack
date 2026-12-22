import apiFetch from '@wordpress/api-fetch';
import { useSelect } from '@wordpress/data';
import { createContext, useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, ButtonLink, Dialog, Notice, Spinner, Text, TextareaControl } from '@wordpress/ui';
import { store as socialStore } from '../../../social-store';
import { getSocialScriptData } from '../../../utils/script-data';
import styles from './style.module.scss';
import type { Connection } from '../../../social-store/types';
import type { SupportedService } from '../../services/types';
import type { JSX } from 'react';

type OnFirstConnect = (
	created: Promise< Connection | undefined >,
	service?: SupportedService
) => void;

/**
 * Set where connecting a site's first account should end on the first-share step instead of closing.
 */
export const FirstShareContext = createContext< OnFirstConnect | null >( null );

type LatestPost = {
	id: number;
	link: string;
	title: { rendered: string };
	jetpack_featured_media_url?: string;
};

type ShareItem = {
	connection_id: number | string;
	status: 'success' | 'failure';
	message: string;
	timestamp: number;
};

type Phase = 'loading' | 'compose' | 'sharing' | 'live' | 'pending' | 'failed' | 'no-post';

const POLL_EVERY_MS = 2000;
const POLL_FOR_MS = 30000;

/**
 * The post's title as plain text.
 *
 * @param post - Post.
 * @return Title.
 */
function titleOf( post: LatestPost ): string {
	const doc = new DOMParser().parseFromString( post.title.rendered, 'text/html' );
	return doc.body.textContent ?? '';
}

/**
 * Decorative confetti behind the heading.
 *
 * @return Confetti.
 */
function Confetti(): JSX.Element {
	return (
		<span className={ styles.confetti } aria-hidden="true">
			{ Array.from( { length: 10 }, ( _, index ) => (
				<i key={ index } />
			) ) }
		</span>
	);
}

/**
 * The new account's picture, ringed, with the platform's icon.
 *
 * @param props            - Props.
 * @param props.connection - The new connection.
 * @param props.service    - Its platform.
 * @param props.size       - Small, for the post preview.
 * @return Avatar.
 */
function AccountAvatar( {
	connection,
	service,
	size = 'large',
}: {
	connection: Connection;
	service?: SupportedService;
	size?: 'large' | 'small';
} ): JSX.Element {
	const ServiceIcon = service?.icon;
	const name = connection.display_name || connection.external_handle || '';
	return (
		<span className={ styles[ `avatar-${ size }` ] } aria-hidden="true">
			{ connection.profile_picture ? (
				<img src={ connection.profile_picture } alt="" />
			) : (
				<span className={ styles.initial }>{ name.charAt( 0 ).toUpperCase() }</span>
			) }
			{ size === 'large' && ServiceIcon ? (
				<span className={ styles.badge }>
					<ServiceIcon iconSize={ 22 } />
				</span>
			) : null }
		</span>
	);
}

/**
 * After a site's first account connects: celebrate, then offer to share the latest post there and link to it once live.
 *
 * @param props            - Props.
 * @param props.connection - The new connection.
 * @param props.service    - Its platform.
 * @param props.onDone     - Closes the window.
 * @return The step.
 */
function FirstShareStep( {
	connection,
	service,
	onDone,
}: {
	connection: Connection;
	service?: SupportedService;
	onDone: VoidFunction;
} ): JSX.Element {
	const [ phase, setPhase ] = useState< Phase >( 'loading' );
	const [ post, setPost ] = useState< LatestPost | null >( null );
	const [ message, setMessage ] = useState( '' );
	const [ link, setLink ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const alive = useRef( true );
	const connections = useSelect( select => select( socialStore ).getConnections() ?? [], [] );
	const platform = service?.label ?? connection.service_label ?? '';
	const accountName = connection.display_name || connection.external_handle || '';

	useEffect( () => {
		alive.current = true;
		apiFetch< LatestPost[] >( {
			path: '/wp/v2/posts?per_page=1&status=publish&_fields=id,link,title,jetpack_featured_media_url',
		} )
			.then( posts => {
				if ( ! alive.current ) {
					return;
				}
				const latest = posts[ 0 ];
				if ( ! latest ) {
					setPhase( 'no-post' );
					return;
				}
				setPost( latest );
				setMessage(
					/* translators: %s: post title. */
					sprintf( __( 'New on the blog: %s', 'jetpack-publicize-pkg' ), titleOf( latest ) )
				);
				setPhase( 'compose' );
			} )
			.catch( () => alive.current && setPhase( 'no-post' ) );
		return () => {
			alive.current = false;
		};
	}, [] );

	const share = useCallback( async () => {
		if ( ! post ) {
			return;
		}
		setPhase( 'sharing' );
		const startedAt = Math.floor( Date.now() / 1000 ) - 5;
		const apiPaths = getSocialScriptData()?.api_paths;
		const sharePath = (
			apiPaths?.resharePost ?? '/wpcom/v2/publicize/share-post/{postId}'
		).replace( '{postId}', String( post.id ) );
		// Share to the new account only, not every account the site has.
		const skipped = connections
			.map( item => item.connection_id )
			.filter( id => String( id ) !== String( connection.connection_id ) );

		try {
			await apiFetch( {
				path: sharePath,
				method: 'POST',
				data: { message, skipped_connections: skipped },
			} );
		} catch ( shareError ) {
			if ( alive.current ) {
				setError( ( shareError as { message?: string } )?.message ?? '' );
				setPhase( 'failed' );
			}
			return;
		}

		// The share can take a moment to reach the platform, so wait for its link.
		const deadline = Date.now() + POLL_FOR_MS;
		while ( alive.current && Date.now() < deadline ) {
			const status = await apiFetch< { shares: ShareItem[] } >( {
				path: `/wpcom/v2/publicize/share-status?post_id=${ post.id }`,
			} ).catch( () => ( { shares: [] as ShareItem[] } ) );
			const ours = status.shares.find(
				item =>
					String( item.connection_id ) === String( connection.connection_id ) &&
					item.timestamp >= startedAt
			);
			if ( ours?.status === 'success' ) {
				setLink( ours.message );
				setPhase( 'live' );
				return;
			}
			if ( ours?.status === 'failure' ) {
				setError( ours.message );
				setPhase( 'failed' );
				return;
			}
			await new Promise( resolve => setTimeout( resolve, POLL_EVERY_MS ) );
		}
		if ( alive.current ) {
			setPhase( 'pending' );
		}
	}, [ post, message, connection.connection_id, connections ] );

	if ( phase === 'live' || phase === 'pending' ) {
		const live = phase === 'live';
		return (
			<section className={ styles.step }>
				<div className={ styles.hero }>
					<Confetti />
					<span className={ styles.done } aria-hidden="true">
						{ live ? '✓' : '…' }
					</span>
					{ live ? (
						<span className={ styles.live }>
							{ sprintf(
								/* translators: %s: platform, such as Facebook. */
								__( 'Live on %s', 'jetpack-publicize-pkg' ),
								platform
							) }
						</span>
					) : null }
					<Dialog.Title className={ styles.heading }>
						{ live
							? __( 'Your first share is out!', 'jetpack-publicize-pkg' )
							: __( 'Your first share is on its way!', 'jetpack-publicize-pkg' ) }
					</Dialog.Title>
					<Text variant="body-md" className={ styles.muted }>
						{ live
							? sprintf(
									/* translators: 1: post title. 2: platform. */
									__( 'Your followers can see “%1$s” on %2$s right now.', 'jetpack-publicize-pkg' ),
									post ? titleOf( post ) : '',
									platform
								)
							: sprintf(
									/* translators: %s: platform, such as Facebook. */
									__(
										'%s is taking a moment. Your post will appear there shortly.',
										'jetpack-publicize-pkg'
									),
									platform
								) }
					</Text>
				</div>
				<div className={ styles.actions }>
					<Button variant="minimal" onClick={ onDone }>
						{ __( 'Done', 'jetpack-publicize-pkg' ) }
					</Button>
					{ ( live ? link : connection.profile_link ) ? (
						<ButtonLink href={ live ? link : connection.profile_link } openInNewTab>
							{ live
								? sprintf(
										/* translators: %s: platform, such as Facebook. */
										__( 'See it on %s', 'jetpack-publicize-pkg' ),
										platform
									)
								: sprintf(
										/* translators: %s: account name. */
										__( 'Open %s', 'jetpack-publicize-pkg' ),
										accountName
									) }
						</ButtonLink>
					) : null }
				</div>
			</section>
		);
	}

	const heading = (
		<div className={ styles.hero }>
			<Confetti />
			<AccountAvatar connection={ connection } service={ service } />
			<Dialog.Title className={ styles.heading }>
				{ sprintf(
					/* translators: %s: platform, such as Facebook. */
					__( 'You’re on %s! 🎉', 'jetpack-publicize-pkg' ),
					platform
				) }
			</Dialog.Title>
			<Text variant="body-md" className={ styles.muted }>
				{ phase === 'no-post'
					? __(
							'Publish your first post and it will be shared there automatically.',
							'jetpack-publicize-pkg'
						)
					: sprintf(
							/* translators: 1: account name. 2: platform, such as Facebook. */
							__(
								'%1$s is connected. Here’s your latest post as it will look on %2$s. Edit the words, then share it.',
								'jetpack-publicize-pkg'
							),
							accountName,
							platform
						) }
			</Text>
		</div>
	);

	if ( phase === 'loading' || phase === 'no-post' ) {
		return (
			<section className={ styles.step }>
				{ heading }
				<div className={ styles.actions }>
					<Button onClick={ onDone } disabled={ phase === 'loading' }>
						{ __( 'Done', 'jetpack-publicize-pkg' ) }
					</Button>
				</div>
			</section>
		);
	}

	const domain = post ? new URL( post.link ).hostname : '';

	return (
		<section className={ styles.step }>
			{ heading }
			{ phase === 'failed' ? (
				<Notice.Root intent="error">
					<Notice.Description>
						{ error || __( 'The post could not be shared. Try again.', 'jetpack-publicize-pkg' ) }
					</Notice.Description>
				</Notice.Root>
			) : null }
			<div className={ styles.compose }>
				<TextareaControl
					label={ __( 'Message', 'jetpack-publicize-pkg' ) }
					value={ message }
					onValueChange={ setMessage }
					rows={ 4 }
					disabled={ phase === 'sharing' }
				/>
				<div
					className={ styles.preview }
					aria-label={ __( 'Post preview', 'jetpack-publicize-pkg' ) }
				>
					<div className={ styles[ 'preview-head' ] }>
						<AccountAvatar connection={ connection } size="small" />
						<span>
							<span className={ styles.name }>{ accountName }</span>
							<br />
							<span className={ styles.muted }>{ __( 'Just now', 'jetpack-publicize-pkg' ) }</span>
						</span>
					</div>
					<p className={ styles[ 'preview-message' ] }>{ message }</p>
					<div className={ styles[ 'link-card' ] }>
						{ post?.jetpack_featured_media_url ? (
							<img src={ post.jetpack_featured_media_url } alt="" />
						) : null }
						<span className={ styles[ 'link-text' ] }>
							<span className={ styles.muted }>{ domain }</span>
							<span className={ styles.name }>{ post ? titleOf( post ) : '' }</span>
						</span>
					</div>
				</div>
			</div>
			<div className={ styles.actions }>
				<Button variant="minimal" onClick={ onDone } disabled={ phase === 'sharing' }>
					{ __( 'Skip for now', 'jetpack-publicize-pkg' ) }
				</Button>
				<Button onClick={ share } loading={ phase === 'sharing' } disabled={ ! message.trim() }>
					{ sprintf(
						/* translators: %s: platform, such as Facebook. */
						__( 'Share it on %s', 'jetpack-publicize-pkg' ),
						platform
					) }
				</Button>
			</div>
		</section>
	);
}

/**
 * The first-share step in its own window, opened while the account is still being created.
 *
 * @param props            - Props.
 * @param props.connection - The new connection, or null while it is created.
 * @param props.service    - Its platform.
 * @param props.onDone     - Closes the window.
 * @return The window.
 */
export function FirstShare( {
	connection,
	service,
	onDone,
}: {
	connection: Connection | null;
	service?: SupportedService;
	onDone: VoidFunction;
} ): JSX.Element {
	const onOpenChange = useCallback( ( open: boolean ) => ! open && onDone(), [ onDone ] );

	return (
		<Dialog.Root open onOpenChange={ onOpenChange }>
			<Dialog.Popup size="medium">
				<Dialog.Header className={ styles.header }>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					{ connection ? (
						<FirstShareStep connection={ connection } service={ service } onDone={ onDone } />
					) : (
						<div className={ styles.hero }>
							<Spinner />
							<Dialog.Title className={ styles.heading }>
								{ __( 'Connecting your account…', 'jetpack-publicize-pkg' ) }
							</Dialog.Title>
						</div>
					) }
				</Dialog.Content>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
