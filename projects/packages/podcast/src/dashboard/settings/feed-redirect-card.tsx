import { Button, Modal } from '@wordpress/components';
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Card, InputControl, Notice, Stack, Text } from '@wordpress/ui';
import type { FormEvent } from 'react';

// Mirrors `REDIRECT_URL_MAX_LENGTH` in src/class-settings.php.
const REDIRECT_URL_MAX_LENGTH = 2048;

const parseUrl = ( raw: string ): URL | null => {
	try {
		return raw ? new URL( raw ) : null;
	} catch {
		return null;
	}
};
const normalizeHost = ( value: string ): string =>
	value
		.trim()
		.toLowerCase()
		.replace( /^www\./, '' )
		.replace( /\.+$/, '' );
const isSameFeed = (
	target: URL,
	current: URL,
	categoryId: number,
	siteHosts: readonly string[] = []
): boolean => {
	const port = ( u: URL ) => ( u.port === '80' || u.port === '443' ? '' : u.port );
	const allowedHosts = new Set( [
		normalizeHost( current.hostname ),
		...siteHosts.map( normalizeHost ).filter( Boolean ),
	] );
	if (
		! allowedHosts.has( normalizeHost( target.hostname ) ) ||
		port( target ) !== port( current )
	) {
		return false;
	}
	const cPath = current.pathname.replace( /\/+$/, '' ).toLowerCase();
	const tPath = target.pathname.replace( /\/+$/, '' ).toLowerCase();
	const params = target.searchParams;
	const hasFeed = Boolean( params.get( 'feed' ) ) || /\/(?:feed|rdf|rss|rss2|atom)$/.test( tPath );
	const archive = cPath.endsWith( '/feed' ) ? cPath.slice( 0, -5 ) : '';
	const samePath =
		Boolean( cPath ) &&
		( tPath === cPath ||
			( Boolean( archive ) && hasFeed && tPath === archive ) ||
			tPath.startsWith( `${ archive || cPath }/` ) );
	const slug = archive.split( '/' ).pop() ?? '';
	const catName = params.get( 'category_name' )?.replace( /\/+$/, '' ).split( '/' ).pop() ?? '';
	return (
		samePath ||
		( hasFeed &&
			( ( categoryId > 0 && Number.parseInt( params.get( 'cat' ) ?? '', 10 ) === categoryId ) ||
				( Boolean( slug ) &&
					encodeURIComponent( catName.toLowerCase() ).toLowerCase() === slug ) ) )
	);
};
const validateUrl = (
	raw: string,
	feedUrl: string,
	categoryId: number,
	siteHosts: readonly string[] = []
): string | null => {
	const trimmed = raw.trim();
	const target = trimmed.length <= REDIRECT_URL_MAX_LENGTH ? parseUrl( trimmed ) : null;
	const host = target?.hostname.replace( /\.+$/, '' ) ?? '';
	const okProto = target?.protocol === 'http:' || target?.protocol === 'https:';
	const okHost = /^[^.]+\..*[^.]$/.test( host ) && ! host.includes( '..' );
	if ( ! target || ! okProto || target.username || target.password || ! okHost ) {
		return __(
			'Enter a valid URL starting with https:// or http:// (for example, https://feeds.example.com/your-podcast).',
			'jetpack-podcast'
		);
	}
	const current = parseUrl( feedUrl );
	if ( current && isSameFeed( target, current, categoryId, siteHosts ) ) {
		return __(
			'The redirect URL cannot be the same as your current podcast feed.',
			'jetpack-podcast'
		);
	}
	return null;
};
const FeedRedirectCard = ( {
	redirectUrl,
	feedUrl,
	categoryId,
	siteHosts = [],
	disabled = false,
	onSave,
}: {
	redirectUrl: string;
	feedUrl: string;
	categoryId: number;
	siteHosts?: readonly string[];
	disabled?: boolean;
	onSave: ( url: string ) => Promise< string | null >;
} ) => {
	const [ inputUrl, setInputUrl ] = useState( redirectUrl );
	const [ pendingUrl, setPendingUrl ] = useState< string | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ isSubmitting, setIsSubmitting ] = useState( false );
	const inputRef = useRef< HTMLInputElement >( null );
	const focusOnUnlock = useRef( false );
	const errorId = useId();
	const isBusy = disabled || isSubmitting;
	useEffect( () => setInputUrl( redirectUrl ), [ redirectUrl ] );
	useEffect( () => {
		if ( ! isBusy && focusOnUnlock.current ) {
			focusOnUnlock.current = false;
			inputRef.current?.focus();
		}
	}, [ isBusy ] );
	const normalizedInput = parseUrl( inputUrl.trim() )?.href ?? inputUrl.trim();
	const isUnchanged = normalizedInput === ( parseUrl( redirectUrl )?.href ?? redirectUrl );
	const persistUrl = useCallback(
		async ( nextUrl: string, focusAfter = false ) => {
			setError( null );
			setIsSubmitting( true );
			try {
				const saveError = await onSave( nextUrl );
				setError( saveError );
				focusOnUnlock.current = ! saveError && focusAfter;
			} finally {
				setIsSubmitting( false );
			}
		},
		[ onSave ]
	);
	const handleChange = useCallback( ( value: string ) => {
		setInputUrl( value );
		setError( null );
	}, [] );
	const handleSubmit = useCallback(
		( event: FormEvent< HTMLFormElement > ) => {
			event.preventDefault();
			const err = validateUrl( inputUrl, feedUrl, categoryId, siteHosts );
			setError( err );
			setPendingUrl( err ? null : normalizedInput );
		},
		[ inputUrl, feedUrl, categoryId, siteHosts, normalizedInput ]
	);
	const closeConfirm = useCallback( () => setPendingUrl( null ), [] );
	const handleConfirm = useCallback( () => {
		if ( pendingUrl ) {
			setPendingUrl( null );
			persistUrl( pendingUrl );
		}
	}, [ pendingUrl, persistUrl ] );
	const handleRemove = useCallback( () => persistUrl( '', true ), [ persistUrl ] );

	// Hoisted so terser cannot fold them into `__(cond ? 'a' : 'b')`.
	const redirectLabel = __( 'Redirect feed', 'jetpack-podcast' );
	const updateLabel = __( 'Update redirect', 'jetpack-podcast' );

	return (
		<>
			<Card.Root>
				<Card.Header>
					<Card.Title render={ <h2 /> }>
						{ __( 'Redirect your podcast feed', 'jetpack-podcast' ) }
					</Card.Title>
				</Card.Header>
				<Card.Content>
					<Stack direction="column" gap="lg">
						<Text>
							{ __(
								'Move your podcast to another host by permanently redirecting your feed (HTTP 301) so podcast apps like Apple Podcasts pick up your new feed URL.',
								'jetpack-podcast'
							) }
						</Text>
						{ redirectUrl && (
							<Notice.Root intent="warning">
								<Notice.Description>
									{ sprintf(
										/* translators: %s: destination RSS feed URL. */
										__( 'Your podcast feed is redirecting to %s.', 'jetpack-podcast' ),
										redirectUrl
									) }
								</Notice.Description>
							</Notice.Root>
						) }
						<form onSubmit={ handleSubmit }>
							<Stack direction="column" gap="md">
								<InputControl
									ref={ inputRef }
									type="text"
									inputMode="url"
									label={ __( 'New feed URL', 'jetpack-podcast' ) }
									placeholder="https://feeds.example.com/your-podcast"
									description={ __(
										'Paste the RSS feed URL from your new podcast host.',
										'jetpack-podcast'
									) }
									value={ inputUrl }
									onValueChange={ handleChange }
									disabled={ isBusy }
									aria-invalid={ error ? true : undefined }
									aria-errormessage={ error ? errorId : undefined }
								/>
								<Notice.List>
									{ error && (
										<Notice.Root id={ errorId } intent="error" politeness="assertive">
											<Notice.Description>{ error }</Notice.Description>
										</Notice.Root>
									) }
								</Notice.List>
								<Stack direction="row" gap="md" align="center">
									<Button
										variant="primary"
										type="submit"
										disabled={ isBusy || ! normalizedInput || isUnchanged }
										isBusy={ isSubmitting }
										accessibleWhenDisabled
									>
										{ redirectUrl ? updateLabel : redirectLabel }
									</Button>
									{ redirectUrl && (
										<Button
											variant="secondary"
											isDestructive
											onClick={ handleRemove }
											disabled={ isBusy }
											accessibleWhenDisabled
										>
											{ __( 'Remove redirect', 'jetpack-podcast' ) }
										</Button>
									) }
								</Stack>
							</Stack>
						</form>
					</Stack>
				</Card.Content>
			</Card.Root>
			{ pendingUrl && (
				<Modal
					title={ __( 'Redirect your podcast feed?', 'jetpack-podcast' ) }
					onRequestClose={ closeConfirm }
				>
					<Stack direction="column" gap="lg">
						<p>
							{ sprintf(
								/* translators: %s: destination RSS feed URL. */
								__(
									'Your podcast feed will permanently redirect (HTTP 301) to %s. Once podcast apps pick up the new address, this change is hard to undo.',
									'jetpack-podcast'
								),
								pendingUrl
							) }
						</p>
						<p>
							{ __(
								"Some podcast apps don't follow redirects. Check each app where your show is listed and update the feed URL there if needed.",
								'jetpack-podcast'
							) }
						</p>
						<Stack direction="row" gap="md" justify="flex-end">
							<Button variant="tertiary" onClick={ closeConfirm }>
								{ __( 'Cancel', 'jetpack-podcast' ) }
							</Button>
							<Button variant="primary" isDestructive onClick={ handleConfirm }>
								{ __( 'Confirm redirect', 'jetpack-podcast' ) }
							</Button>
						</Stack>
					</Stack>
				</Modal>
			) }
		</>
	);
};

export default FeedRedirectCard;
