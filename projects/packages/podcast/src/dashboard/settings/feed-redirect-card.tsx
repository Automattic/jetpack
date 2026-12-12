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
const isSameFeed = ( target: URL, current: URL, categoryId: number ): boolean => {
	const strip = ( u: URL ) => u.hostname.replace( /^www\./, '' ).replace( /\.+$/, '' );
	if ( strip( target ) !== strip( current ) || target.port !== current.port ) {
		return false;
	}
	const curPath = current.pathname.replace( /\/+$/, '' );
	const tgtPath = target.pathname.replace( /\/+$/, '' );
	const hasFeed = Boolean( target.searchParams.get( 'feed' ) );
	const samePath =
		Boolean( curPath ) &&
		( [ '', '/rss2', '/rss', '/atom', '/rdf' ].some( s => tgtPath === `${ curPath }${ s }` ) ||
			( hasFeed && curPath.endsWith( '/feed' ) && tgtPath === curPath.slice( 0, -5 ) ) );
	return (
		samePath ||
		( categoryId > 0 && hasFeed && Number( target.searchParams.get( 'cat' ) ) === categoryId )
	);
};
const validateUrl = ( raw: string, feedUrl: string, categoryId: number ) => {
	const trimmed = raw.trim();
	const target = trimmed.length <= REDIRECT_URL_MAX_LENGTH ? parseUrl( trimmed ) : null;
	const host = target?.hostname.replace( /\.+$/, '' ) ?? '';
	const okProto = target?.protocol === 'http:' || target?.protocol === 'https:';
	const okHost = /^[^.]+\..*[^.]$/.test( host ) && ! host.includes( '..' );
	if ( ! target || ! okProto || target.username || target.password || ! okHost ) {
		return {
			error: __(
				'Enter a valid HTTP or HTTPS URL (for example, https://feeds.example.com/podcast).',
				'jetpack-podcast'
			),
		};
	}
	const current = parseUrl( feedUrl );
	if ( current && isSameFeed( target, current, categoryId ) ) {
		return {
			error: __(
				'The redirect URL cannot be the same as your current podcast feed URL.',
				'jetpack-podcast'
			),
		};
	}
	return { url: target.href };
};
const FeedRedirectCard = ( {
	redirectUrl,
	feedUrl,
	categoryId,
	disabled = false,
	onSave,
}: {
	redirectUrl: string;
	feedUrl: string;
	categoryId: number;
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
	const trimmed = inputUrl.trim();
	const normalizedInput = parseUrl( trimmed )?.href ?? trimmed;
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
			const { url, error: err } = validateUrl( inputUrl, feedUrl, categoryId );
			setError( err ?? null );
			setPendingUrl( ! err && url ? url : null );
		},
		[ inputUrl, feedUrl, categoryId ]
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
	const platformWarning = __(
		'Spotify, TuneIn, and iHeartRadio do not honor HTTP 301 redirects. Update your feed URL manually on those platforms.',
		'jetpack-podcast'
	);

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
								'Move your podcast to another host with an HTTP 301 redirect and the new feed URL tag for directories like Apple Podcasts.',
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
									description={ platformWarning }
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
									'Your podcast feed will permanently redirect (HTTP 301) to %s. Once podcast directories pick up the new address, this change is hard to undo.',
									'jetpack-podcast'
								),
								pendingUrl
							) }
						</p>
						<p>{ platformWarning }</p>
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
