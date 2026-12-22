import Module from '$features/module/module';
import PageCacheMeta from '$features/page-cache/meta/meta';
import Health from '$features/page-cache/health/health';
import { ReactNode, useEffect, useState } from 'react';
import { useMutationNotice } from '$features/ui';
import { useShowCacheEngineErrorNotice } from './lib/stores';
import { usePageCacheError, usePageCacheSetup } from '$lib/stores/page-cache';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import { useSingleModuleState } from '$features/module/lib/stores';
import styles from './page-cache.module.scss';
import { isAtomicPlatform, isWoaHosting } from '$lib/utils/hosting';
import { hasConflictingCache } from '$lib/utils/caching';

const DismissableNotice = ( { title, children }: { title: string; children: ReactNode } ) => {
	const [ dismissed, setDismissed ] = useState( false );

	if ( dismissed ) {
		return null;
	}

	return (
		<div className={ styles.notice }>
			<Notice.Root intent="info">
				<Notice.Title>{ title }</Notice.Title>
				<Notice.Description>{ children }</Notice.Description>
				<Notice.CloseIconButton
					onClick={ () => setDismissed( true ) }
					label={ __( 'Dismiss', 'jetpack-boost' ) }
				/>
			</Notice.Root>
		</div>
	);
};

const PageCache = () => {
	const [ moduleState ] = useSingleModuleState( 'page_cache' );
	const [ pageCacheSetup, pageCacheSetupNotices ] = usePageCacheSetup();
	const [ pageCacheError, pageCacheErrorMutation ] = usePageCacheError();
	const [ isPageCacheSettingUp, setIsPageCacheSettingUp ] = useState( false );
	const [ runningFreshSetup, setRunningFreshSetup ] = useState( false );
	const showCacheEngineErrorNotice = useShowCacheEngineErrorNotice(
		pageCacheSetup.isSuccess && !! moduleState?.active
	);
	const hasHostPageCache = isAtomicPlatform();
	const showCacheFromHostingNotice =
		! moduleState?.available && ( hasHostPageCache || hasConflictingCache() );
	const hostPageCacheDescription = isWoaHosting()
		? __(
				'Your website already has a page cache running on it powered by WordPress.com.',
				'jetpack-boost'
			)
		: __(
				'Your website already has a page cache running on it powered by your hosting provider.',
				'jetpack-boost'
			);

	const [ removePageCacheNotice ] = useMutationNotice(
		'page-cache-setup',
		{
			...pageCacheSetup,

			/*
			 * We run page cache setup on both onMountEnabled and onEnable.
			 * However, the mutation notice should only show when the user is responsible for the action.
			 * So, we only show the notice if `runningFreshSetup`, unless it's an error.
			 */
			isSuccess: runningFreshSetup && pageCacheSetup.isSuccess,
			isPending: runningFreshSetup && ( isPageCacheSettingUp || pageCacheSetup.isPending ),
			isIdle: runningFreshSetup && pageCacheSetup.isIdle,
		},
		{
			savingMessage: __( 'Setting up cache…', 'jetpack-boost' ),
			errorMessage: __( 'An error occurred while setting up cache.', 'jetpack-boost' ),
			successMessage: __( 'Cache setup complete.', 'jetpack-boost' ),
		}
	);

	useEffect( () => {
		if ( pageCacheSetup.isPending ) {
			setIsPageCacheSettingUp( false );
		}
	}, [ pageCacheSetup.isPending ] );

	return (
		<Module
			slug="page_cache"
			title={ __( 'Cache Site Pages', 'jetpack-boost' ) }
			onBeforeToggle={ status => {
				setIsPageCacheSettingUp( status );
				if ( status === false ) {
					removePageCacheNotice();
					pageCacheSetup.reset();
				}
				if ( pageCacheError.data && pageCacheError.data.dismissed !== true ) {
					pageCacheErrorMutation.mutate( {
						...pageCacheError.data,
						dismissed: true,
					} );
				}
			} }
			onMountEnable={ () => {
				pageCacheSetup.mutate();
			} }
			onEnable={ () => {
				setRunningFreshSetup( true );
				pageCacheSetup.mutate();
			} }
			description={
				<>
					<p>
						{ __(
							'Stores prepared versions of your pages so they can be served more efficiently.',
							'jetpack-boost'
						) }
					</p>
					{ showCacheFromHostingNotice &&
						( hasHostPageCache ? (
							<Notice.Root intent="success">
								<Notice.Title>{ __( 'Page Cache is running', 'jetpack-boost' ) }</Notice.Title>
								<Notice.Description>
									<p>{ hostPageCacheDescription }</p>
								</Notice.Description>
							</Notice.Root>
						) : (
							<Notice.Root intent="info">
								<Notice.Title>{ __( 'Page Cache is unavailable', 'jetpack-boost' ) }</Notice.Title>
								<Notice.Description>
									<p>
										{ __(
											'Your hosting provider already provides page caching.',
											'jetpack-boost'
										) }
									</p>
								</Notice.Description>
							</Notice.Root>
						) ) }
					{ /* When Page Cache is unavailable, for example because the host already caches pages, no one can change it, so skip the network-administrator line. */ }
					{ moduleState?.can_manage === false && moduleState.available && (
						<Notice.Root intent="info">
							<Notice.Description>
								<p>
									{ __( 'Only a network administrator can change Page Cache.', 'jetpack-boost' ) }
								</p>
							</Notice.Description>
						</Notice.Root>
					) }
					{ moduleState?.can_manage !== false && (
						<Health
							error={ pageCacheError.data }
							setError={ pageCacheErrorMutation.mutate }
							cacheSetup={ pageCacheSetup }
						/>
					) }
				</>
			}
		>
			{ showCacheEngineErrorNotice && (
				<Notice.Root intent="warning">
					<Notice.Title>{ __( 'Page Cache is not working', 'jetpack-boost' ) }</Notice.Title>
					<Notice.Description>
						<p>
							{ __(
								'It appears that the cache engine is not loading. Please try re-installing Jetpack Boost. If the issue persists, please contact support.',
								'jetpack-boost'
							) }
						</p>
					</Notice.Description>
				</Notice.Root>
			) }
			{ ! showCacheEngineErrorNotice && ! pageCacheError.data && ! pageCacheSetup.isError && (
				<>
					<PageCacheMeta />

					{ pageCacheSetup.isSuccess &&
						pageCacheSetupNotices.map( ( { title, message }, index ) => (
							<DismissableNotice title={ title } key={ index }>
								{ message }
							</DismissableNotice>
						) ) }
				</>
			) }
		</Module>
	);
};

export default PageCache;
