import { useEffect, useRef, useState } from '@wordpress/element';
import { __, getLocaleData } from '@wordpress/i18n';
import { arrowUp } from '@wordpress/icons';
import { Button, IconButton } from '@wordpress/ui';
import { promptText } from '../prompt';
import { FocusBubble } from './focus-bubble';
import { PromptInput } from './prompt-input';
import type { FocusLabel } from '../focus';
import type { Prompt, Recipients, Suggestion } from '../prompt';

type Props = {
	label: string;
	value: Prompt;
	suggestions: Suggestion[];
	recipients: Recipients;
	currentActions: string[];
	busy: boolean;
	/** Text of the send button, which is an arrow without it. */
	submitLabel?: string;
	focusOnMount?: boolean;
	/** The place of the flow that the text is about, when not the whole flow. */
	about?: FocusLabel;
	onClearAbout?: () => void;
	onChange: ( value: Prompt ) => void;
	onSubmit: () => void;
	onStop: () => void;
};

type Recognition = {
	continuous: boolean;
	interimResults: boolean;
	lang: string;
	onresult: ( event: { results: ArrayLike< ArrayLike< { transcript: string } > > } ) => void;
	onend: () => void;
	onerror: () => void;
	start: () => void;
	stop: () => void;
};

const speechApi = (): ( new () => Recognition ) | undefined => {
	const w = window as unknown as Record< string, new () => Recognition >;
	return w.SpeechRecognition ?? w.webkitSpeechRecognition;
};

// The ui Icon reads the props of this element, so it must be a plain svg, not a component.
const micIcon = (
	<svg
		viewBox="0 0 24 24"
		fill="none"
		stroke="currentColor"
		strokeWidth="1.5"
		strokeLinecap="round"
		strokeLinejoin="round"
	>
		<rect x="9" y="3.75" width="6" height="10.5" rx="3" />
		<path d="M6 11.5a6 6 0 0 0 12 0M12 17.5v2.75M9 20.25h6" />
	</svg>
);

const stopIcon = (
	<svg
		viewBox="0 0 24 24"
		fill="currentColor"
		stroke="currentColor"
		strokeWidth="1.5"
		strokeLinejoin="round"
	>
		<rect x="7" y="7" width="10" height="10" rx="2" />
	</svg>
);

/** Where people say what should happen, by typing or by voice. */
export function PromptBox( {
	label,
	value,
	suggestions,
	recipients,
	currentActions,
	busy,
	submitLabel,
	focusOnMount,
	about,
	onClearAbout,
	onChange,
	onSubmit,
	onStop,
}: Props ) {
	const recognition = useRef< Recognition | null >( null );
	const [ listening, setListening ] = useState( false );
	const canDictate = !! speechApi();

	useEffect( () => () => recognition.current?.stop(), [] );

	const dictate = () => {
		if ( listening ) {
			recognition.current?.stop();
			return;
		}
		const Api = speechApi();
		if ( ! Api ) {
			return;
		}
		const spoken = new Api();
		spoken.continuous = true;
		spoken.interimResults = true;
		const header = getLocaleData()?.[ '' ] as { lang?: string } | undefined;
		spoken.lang = ( header?.lang ?? 'en_US' ).replace( '_', '-' );
		spoken.onresult = event => {
			const transcript = Array.from( event.results )
				.map( result => result[ 0 ].transcript )
				.join( '' )
				.trim();
			onChange( [ ...value, value.length ? ` ${ transcript }` : transcript ] );
		};
		spoken.onend = () => setListening( false );
		spoken.onerror = () => setListening( false );
		recognition.current = spoken;
		spoken.start();
		setListening( true );
	};

	const canSubmit = ! busy && promptText( value ) !== '';

	const submit = () => {
		if ( canSubmit ) {
			recognition.current?.stop();
			onSubmit();
		}
	};

	return (
		<div className="jetpack-flow-prompt">
			<div className="jetpack-flow-prompt__border">
				<div className="jetpack-flow-prompt__box">
					{ about && (
						<div className="jetpack-flow-prompt__about">
							<FocusBubble about={ about } onClear={ onClearAbout } />
						</div>
					) }
					<PromptInput
						label={ label }
						value={ value }
						suggestions={ suggestions }
						recipients={ recipients }
						currentActions={ currentActions }
						focusOnMount={ focusOnMount }
						onChange={ onChange }
						onSubmit={ submit }
						onBackspace={ onClearAbout }
					/>
					<div className="jetpack-flow-prompt__actions">
						{ canDictate && (
							<IconButton
								variant="minimal"
								tone="neutral"
								label={
									listening
										? __( 'Stop dictating', 'jetpack-flow-pkg' )
										: __( 'Dictate with your voice', 'jetpack-flow-pkg' )
								}
								icon={ listening ? stopIcon : micIcon }
								className={ listening ? 'is-listening' : undefined }
								disabled={ busy }
								onClick={ dictate }
							/>
						) }
						{ busy && (
							<IconButton
								label={ __( 'Stop', 'jetpack-flow-pkg' ) }
								icon={ stopIcon }
								onClick={ onStop }
							/>
						) }
						{ ! busy && submitLabel && (
							<Button disabled={ ! canSubmit } onClick={ submit }>
								{ submitLabel }
							</Button>
						) }
						{ ! busy && ! submitLabel && (
							<IconButton
								label={ __( 'Send', 'jetpack-flow-pkg' ) }
								icon={ arrowUp }
								disabled={ ! canSubmit }
								onClick={ submit }
							/>
						) }
					</div>
				</div>
			</div>
		</div>
	);
}
