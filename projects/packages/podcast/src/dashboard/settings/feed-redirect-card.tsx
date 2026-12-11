import { Button, Modal } from '@wordpress/components';
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Card, InputControl, Notice, Stack, Text } from '@wordpress/ui';
import type { FormEvent } from 'react';

// Mirrors `REDIRECT_URL_MAX_LENGTH` in src/class-settings.php.
const REDIRECT_URL_MAX_LENGTH = 2048;

const FEED_FORMAT_SUFFIXES = [ '/rss2', '/rss', '/atom', '/rdf' ];

interface ParsedTarget {
	host: string;
	port: string;
	path: string;
	params: Array< [ string, string ] >;
}

const parseForComparison = ( rawUrl: string ): ParsedTarget | null => {
	let parsed: URL;
	try {
		parsed = new URL( rawUrl );
	} catch {
		return null;
	}

	const host = parsed.hostname.toLowerCase().replace( /\.+$/, '' );
	const port = parsed.port === '80' || parsed.port === '443' ? '' : parsed.port;
	const path = parsed.pathname.replace( /\/+$/, '' );
	const params = Array.from( parsed.searchParams.entries() )
		.filter( ( [ key ] ) => key !== 'redirect' )
		.sort( ( [ aKey, aVal ], [ bKey, bVal ] ) =>
			aKey === bKey ? aVal.localeCompare( bVal ) : aKey.localeCompare( bKey )
		);

	return { host, port, path, params };
};

const isSelfRedirect = ( candidateUrl: string, currentFeedUrl: string ): boolean => {
	const candidate = parseForComparison( candidateUrl );
	const current = parseForComparison( currentFeedUrl );
	if ( ! candidate || ! current ) {
		return false;
	}

	if ( JSON.stringify( candidate ) === JSON.stringify( current ) ) {
		return true;
	}

	if ( candidate.host !== current.host || candidate.port !== current.port ) {
		return false;
	}

	if ( current.path !== '' ) {
		if ( candidate.path === current.path ) {
			return true;
		}
		if (
			FEED_FORMAT_SUFFIXES.some( suffix => candidate.path === `${ current.path }${ suffix }` )
		) {
			return true;
		}
	}

	return false;
};

const normalizeCandidateHref = ( raw: string ): string => {
	const trimmed = raw.trim();
	if ( ! trimmed ) {
		return '';
	}
	try {
		return new URL( trimmed ).href;
	} catch {
		return trimmed;
	}
};

const validateCandidateUrl = (
	raw: string,
	currentFeedUrl: string
): { url: string | null; error: string | null } => {
	const trimmed = raw.trim();
	if ( ! trimmed || trimmed.length > REDIRECT_URL_MAX_LENGTH ) {
		return {
			url: null,
			error: __(
				'Enter a valid HTTP or HTTPS URL (for example, https://feeds.example.com/podcast).',
				'jetpack-podcast'
			),
		};
	}

	let parsed: URL;
	try {
		parsed = new URL( trimmed );
	} catch {
		return {
			url: null,
			error: __(
				'Enter a valid HTTP or HTTPS URL (for example, https://feeds.example.com/podcast).',
				'jetpack-podcast'
			),
		};
	}

	const host = parsed.hostname.toLowerCase().replace( /\.+$/, '' );
	const hasValidProtocol = parsed.protocol === 'http:' || parsed.protocol === 'https:';
	const hasCredentials = Boolean( parsed.username || parsed.password );
	const hasValidHost = host.includes( '.' ) && ! host.startsWith( '.' ) && ! host.includes( '..' );

	if ( ! hasValidProtocol || hasCredentials || ! hasValidHost ) {
		return {
			url: null,
			error: __(
				'Enter a valid HTTP or HTTPS URL (for example, https://feeds.example.com/podcast).',
				'jetpack-podcast'
			),
		};
	}

	if ( currentFeedUrl && isSelfRedirect( parsed.href, currentFeedUrl ) ) {
		return {
			url: null,
			error: __(
				'The redirect URL cannot be the same as your current podcast feed URL.',
				'jetpack-podcast'
			),
		};
	}

	return { url: parsed.href, error: null };
};

export interface FeedRedirectCardProps {
	redirectUrl: string;
	feedUrl: string;
	disabled?: boolean;
	onSave: ( url: string ) => Promise< string | null >;
}

const FeedRedirectCard = ( {
	redirectUrl,
	feedUrl,
	disabled = false,
	onSave,
}: FeedRedirectCardProps ) => {
	const [ inputUrl, setInputUrl ] = useState( redirectUrl );
	const [ pendingUrl, setPendingUrl ] = useState< string | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ isSubmitting, setIsSubmitting ] = useState( false );
	const inputRef = useRef< HTMLInputElement >( null );
	const shouldFocusInputRef = useRef( false );
	const errorId = useId();

	useEffect( () => {
		setInputUrl( redirectUrl );
	}, [ redirectUrl ] );

	const isBusy = disabled || isSubmitting;

	useEffect( () => {
		if ( ! isBusy && shouldFocusInputRef.current ) {
			shouldFocusInputRef.current = false;
			inputRef.current?.focus();
		}
	}, [ isBusy ] );
	const normalizedInput = normalizeCandidateHref( inputUrl );
	const isUnchanged = normalizedInput === normalizeCandidateHref( redirectUrl );

	const handleInputChange = useCallback( ( value: string ) => {
		setInputUrl( value );
		setError( null );
	}, [] );

	const handleSubmit = useCallback(
		( event: FormEvent< HTMLFormElement > ) => {
			event.preventDefault();
			const result = validateCandidateUrl( inputUrl, feedUrl );
			if ( result.error || ! result.url ) {
				setError( result.error );
				return;
			}
			setError( null );
			setPendingUrl( result.url );
		},
		[ inputUrl, feedUrl ]
	);

	const closeConfirm = useCallback( () => setPendingUrl( null ), [] );

	const handleConfirmRedirect = useCallback( async () => {
		if ( ! pendingUrl ) {
			return;
		}
		const target = pendingUrl;
		setPendingUrl( null );
		setError( null );
		setIsSubmitting( true );
		try {
			const saveError = await onSave( target );
			if ( saveError ) {
				setError( saveError );
			}
		} finally {
			setIsSubmitting( false );
		}
	}, [ pendingUrl, onSave ] );

	const handleRemoveRedirect = useCallback( async () => {
		setError( null );
		setIsSubmitting( true );
		try {
			const saveError = await onSave( '' );
			if ( saveError ) {
				setError( saveError );
			} else {
				shouldFocusInputRef.current = true;
			}
		} finally {
			setIsSubmitting( false );
		}
	}, [ onSave ] );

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
								'Moving your podcast to another host? Redirect your RSS feed to send an HTTP 301 permanent redirect and include the new feed URL tag for directories like Apple Podcasts.',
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
										'Spotify, TuneIn, and iHeartRadio do not honor HTTP 301 redirects. Update your feed URL manually on those platforms.',
										'jetpack-podcast'
									) }
									value={ inputUrl }
									onValueChange={ handleInputChange }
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
											onClick={ handleRemoveRedirect }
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
						<p>
							{ __(
								'Spotify, TuneIn, and iHeartRadio do not honor HTTP 301 redirects, so you will still need to update your feed URL manually on those platforms.',
								'jetpack-podcast'
							) }
						</p>
						<Stack direction="row" gap="md" justify="flex-end">
							<Button variant="tertiary" onClick={ closeConfirm }>
								{ __( 'Cancel', 'jetpack-podcast' ) }
							</Button>
							<Button variant="primary" isDestructive onClick={ handleConfirmRedirect }>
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
