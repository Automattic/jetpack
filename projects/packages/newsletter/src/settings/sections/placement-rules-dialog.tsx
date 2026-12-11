/**
 * "Edit rules" dialog for the three forms that show by themselves: the pop-up
 * in posts, the homepage overlay and the floating button. Covers timing,
 * categories and tags (include or exclude each), and the wait after a reader
 * closes it. On plans without rules the same dialog is read-only with an
 * upgrade note.
 */
import apiFetch from '@wordpress/api-fetch';
import { FormTokenField } from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Dialog, InputControl, Notice, SelectControl, Stack } from '@wordpress/ui';
import type { JSX } from 'react';

export type TermMode = 'include' | 'exclude';

export type RulesPlacement = 'modal' | 'overlay' | 'floating_button';

export type PlacementRules = {
	seconds: string;
	scroll: string;
	// Include or exclude, per taxonomy. Empty means every post.
	categoryMode: TermMode;
	categories: string[];
	tagMode: TermMode;
	tags: string[];
	afterClose: string;
};

/** Today's fixed behaviour, used as the defaults. */
export const DEFAULT_RULES: Record< RulesPlacement, PlacementRules > = {
	modal: {
		seconds: '60',
		scroll: '50',
		categoryMode: 'include',
		categories: [],
		tagMode: 'include',
		tags: [],
		afterClose: '1-day',
	},
	overlay: {
		seconds: '0',
		scroll: '',
		categoryMode: 'include',
		categories: [],
		tagMode: 'include',
		tags: [],
		afterClose: 'session',
	},
	floating_button: {
		seconds: '',
		scroll: '',
		categoryMode: 'include',
		categories: [],
		tagMode: 'include',
		tags: [],
		afterClose: '1-day',
	},
};

const COPY: Record<
	RulesPlacement,
	{ title: string; description: string; secondsLabel: string; scrollLabel: string }
> = {
	modal: {
		title: __( 'Subscription pop-up rules', 'jetpack-newsletter' ),
		description: __(
			"It appears while readers go through your posts. Subscribers don't see it when they're logged in.",
			'jetpack-newsletter'
		),
		secondsLabel: __( 'Time on the post (seconds)', 'jetpack-newsletter' ),
		scrollLabel: __( 'Scroll depth (%)', 'jetpack-newsletter' ),
	},
	overlay: {
		title: __( 'Subscription overlay rules', 'jetpack-newsletter' ),
		description: __(
			"It appears when readers land on your homepage. Subscribers don't see it when they're logged in.",
			'jetpack-newsletter'
		),
		secondsLabel: __( 'Time on the homepage (seconds)', 'jetpack-newsletter' ),
		scrollLabel: __( 'Scroll depth (%)', 'jetpack-newsletter' ),
	},
	floating_button: {
		title: __( 'Floating button rules', 'jetpack-newsletter' ),
		description: __(
			"The Subscribe button in the bottom corner. Subscribers don't see it when they're logged in.",
			'jetpack-newsletter'
		),
		secondsLabel: '',
		scrollLabel: '',
	},
};

/* Which settings fit which form. */
const HAS_TIMING: Record< RulesPlacement, boolean > = {
	modal: true,
	overlay: true,
	floating_button: false,
};
const HAS_WHERE: Record< RulesPlacement, boolean > = {
	modal: true,
	overlay: false,
	floating_button: true,
};
const HAS_AFTER_CLOSE: Record< RulesPlacement, boolean > = {
	modal: true,
	overlay: true,
	floating_button: false,
};

const AFTER_CLOSE_ITEMS = [
	{ value: 'session', label: __( 'Once per browser session', 'jetpack-newsletter' ) },
	{ value: '1-day', label: __( 'Wait 1 day', 'jetpack-newsletter' ) },
	{ value: '1-week', label: __( 'Wait 1 week', 'jetpack-newsletter' ) },
	{ value: '1-month', label: __( 'Wait 1 month', 'jetpack-newsletter' ) },
	{ value: 'never', label: __( 'Never show it again in that browser', 'jetpack-newsletter' ) },
];

/* Help line under a token field, matching the other field descriptions. */
const HELP_STYLE = {
	margin: '8px 0 0',
	fontSize: 12,
	lineHeight: '16px',
	color: 'var(--wpds-color-foreground-content-neutral-weak, #757575)',
};

const MODE_ITEMS = [
	{ value: 'include', label: __( 'Include', 'jetpack-newsletter' ) },
	{ value: 'exclude', label: __( 'Exclude', 'jetpack-newsletter' ) },
];

/* Help and placeholder copy per taxonomy and mode. */
const TERM_COPY = {
	categories: {
		label: __( 'Categories', 'jetpack-newsletter' ),
		modeLabel: __( 'Include or exclude these categories', 'jetpack-newsletter' ),
		include: {
			placeholder: __( 'Every category', 'jetpack-newsletter' ),
			help: __(
				'Posts in any of these categories or their sub-categories. Leave empty for every category.',
				'jetpack-newsletter'
			),
		},
		exclude: {
			placeholder: __( 'Choose categories to exclude', 'jetpack-newsletter' ),
			help: __(
				'Posts in any of these categories or their sub-categories are left out.',
				'jetpack-newsletter'
			),
		},
	},
	tags: {
		label: __( 'Tags', 'jetpack-newsletter' ),
		modeLabel: __( 'Include or exclude these tags', 'jetpack-newsletter' ),
		include: {
			placeholder: __( 'Every tag', 'jetpack-newsletter' ),
			help: __( 'Posts with any of these tags. Leave empty for every tag.', 'jetpack-newsletter' ),
		},
		exclude: {
			placeholder: __( 'Choose tags to exclude', 'jetpack-newsletter' ),
			help: __( 'Posts with any of these tags are left out.', 'jetpack-newsletter' ),
		},
	},
} as const;

/* Section label, same look as the control labels (uppercase, 11px, medium). */
const SECTION_LABEL_STYLE = {
	margin: '0 0 8px',
	fontSize: 11,
	lineHeight: '16px',
	fontWeight: 500,
	textTransform: 'uppercase' as const,
	color: 'var(--wpds-color-foreground-content-neutral, #1e1e1e)',
};

/* Upsell gem, same as the `upsell` icon in the WordPress.com dashboard (wp-calypso). */
const diamondIcon = (
	<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
		<path
			d="M18.9397 9.87999L15.4197 6.06999L15.3597 6.00999C15.2897 5.93999 15.1997 5.89999 15.0997 5.89999H8.87973C8.77973 5.89999 8.68973 5.93999 8.61973 6.00999L5.05973 9.87999C4.93973 10.01 4.93973 10.21 5.05973 10.34L11.5397 17.86C11.6497 17.99 11.8197 18.07 11.9997 18.07C12.1797 18.07 12.3397 17.99 12.4597 17.86L18.9397 10.34C19.0597 10.21 19.0497 10.01 18.9397 9.87999ZM15.4097 7.53999L17.3297 9.63999H15.1697L15.4097 7.53999ZM14.4297 6.83999L14.1097 9.63999H10.2897L9.64973 6.83999H14.4297ZM8.68973 7.42999L9.19973 9.63999H6.66973L8.68973 7.42999ZM6.61973 10.6H9.42973L10.8397 15.49L6.61973 10.6ZM12.0397 15.87L10.5297 10.6H13.8597L12.0397 15.87ZM14.9697 10.6H17.3797L13.3697 15.24L14.9697 10.6Z"
			fill="currentColor"
		/>
	</svg>
);

/**
 * Loads term names for the category or tag suggestions.
 *
 * @param {string} taxonomy - REST base, `categories` or `tags`.
 * @return {string[]} Term names.
 */
function useTermNames( taxonomy: 'categories' | 'tags' ): string[] {
	const [ names, setNames ] = useState< string[] >( [] );
	useEffect( () => {
		apiFetch< Array< { name: string } > >( {
			path: `/wp/v2/${ taxonomy }?per_page=100&_fields=name`,
		} )
			.then( terms => setNames( terms.map( term => term.name ) ) )
			.catch( () => setNames( [] ) );
	}, [ taxonomy ] );
	return names;
}

/**
 * Opens the WordPress.com plans page in a new tab.
 */
function openPlans(): void {
	window.open( 'https://wordpress.com/plans/', '_blank' );
}

type TermRulesFieldProps = {
	taxonomy: 'categories' | 'tags';
	mode: TermMode;
	terms: string[];
	suggestions: string[];
	readOnly: boolean;
	onChange: ( patch: Partial< PlacementRules > ) => void;
};

/**
 * Include or exclude select plus the terms, for categories or tags.
 *
 * @param {TermRulesFieldProps} props - Component props.
 * @return {JSX.Element} The field.
 */
function TermRulesField( {
	taxonomy,
	mode,
	terms,
	suggestions,
	readOnly,
	onChange,
}: TermRulesFieldProps ): JSX.Element {
	const termCopy = TERM_COPY[ taxonomy ];
	const modeKey = taxonomy === 'categories' ? 'categoryMode' : 'tagMode';
	const modeItem = MODE_ITEMS.find( item => item.value === mode ) ?? MODE_ITEMS[ 0 ];
	const handleModeChange = useCallback(
		( item: { value: string } | null ) =>
			item && onChange( { [ modeKey ]: item.value as TermMode } ),
		[ modeKey, onChange ]
	);
	const handleTermsChange = useCallback(
		( tokens: Array< string | { value: string } > ) =>
			onChange( {
				[ taxonomy ]: tokens.map( token => ( typeof token === 'string' ? token : token.value ) ),
			} ),
		[ taxonomy, onChange ]
	);
	return (
		<div>
			<p style={ SECTION_LABEL_STYLE } aria-hidden="true">
				{ termCopy.label }
			</p>
			<div style={ { display: 'flex', gap: 8, alignItems: 'flex-start' } }>
				<div style={ { width: 128, flexShrink: 0 } }>
					<SelectControl
						label={ termCopy.modeLabel }
						hideLabelFromVision
						items={ MODE_ITEMS }
						value={ modeItem }
						disabled={ readOnly }
						onValueChange={ handleModeChange }
					/>
				</div>
				<div style={ { flex: 1, minWidth: 0 } } className="jetpack-rules-terms">
					<FormTokenField
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ termCopy.label }
						placeholder={ termCopy[ mode ].placeholder }
						value={ terms }
						suggestions={ suggestions }
						onChange={ handleTermsChange }
						disabled={ readOnly }
						__experimentalExpandOnFocus
						__experimentalShowHowTo={ false }
					/>
				</div>
			</div>
			<p style={ HELP_STYLE }>{ termCopy[ mode ].help }</p>
		</div>
	);
}

type Props = {
	placement: RulesPlacement;
	rules: PlacementRules;
	onSave: ( rules: PlacementRules ) => void;
	onClose: () => void;
	/** Shows the dialog read-only with an upgrade note, for plans without rules. */
	readOnly?: boolean;
};

/**
 * The Edit rules dialog for one form.
 *
 * @param {Props} props - Component props.
 * @return {JSX.Element} The dialog.
 */
export default function PlacementRulesDialog( {
	placement,
	rules,
	onSave,
	onClose,
	readOnly = false,
}: Props ): JSX.Element {
	const [ draft, setDraft ] = useState< PlacementRules >( rules );
	const copy = COPY[ placement ];
	const categoryNames = useTermNames( 'categories' );
	const tagNames = useTermNames( 'tags' );

	const update = useCallback(
		( patch: Partial< PlacementRules > ) => setDraft( current => ( { ...current, ...patch } ) ),
		[]
	);
	const handleOpenChange = useCallback(
		( open: boolean ) => {
			if ( ! open ) {
				onClose();
			}
		},
		[ onClose ]
	);
	const handleSave = useCallback( () => onSave( draft ), [ draft, onSave ] );
	const handleSecondsChange = useCallback(
		( value: string ) => update( { seconds: value } ),
		[ update ]
	);
	const handleScrollChange = useCallback(
		( value: string ) => update( { scroll: value } ),
		[ update ]
	);
	const handleAfterCloseChange = useCallback(
		( item: { value: string } | null ) => item && update( { afterClose: String( item.value ) } ),
		[ update ]
	);

	// An empty box switches that trigger off, but at least one must be filled.
	const bothTriggersEmpty =
		HAS_TIMING[ placement ] && draft.seconds.trim() === '' && draft.scroll.trim() === '';
	const afterCloseItem =
		AFTER_CLOSE_ITEMS.find( item => item.value === draft.afterClose ) ?? AFTER_CLOSE_ITEMS[ 1 ];

	return (
		<Dialog.Root open onOpenChange={ handleOpenChange }>
			<Dialog.Popup size="medium">
				<style>
					{
						'.jetpack-rules-terms .components-form-token-field__label{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}.jetpack-rules-terms .components-form-token-field__input-container{box-sizing:border-box}'
					}
				</style>
				<Dialog.Header>
					<Dialog.Title>{ copy.title }</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<Stack direction="column" gap="xl">
						<Dialog.Description>{ copy.description }</Dialog.Description>

						{ readOnly && (
							<Notice.Root intent="info" icon={ diamondIcon }>
								<Notice.Title>
									{ __( 'Rules are part of the Business plan', 'jetpack-newsletter' ) }
								</Notice.Title>
								<Notice.Description>
									{ __(
										'Your pop-up keeps its standard timing until you upgrade.',
										'jetpack-newsletter'
									) }
								</Notice.Description>
								<Notice.Actions>
									<Notice.ActionButton onClick={ openPlans }>
										{ __( 'Upgrade to Business', 'jetpack-newsletter' ) }
									</Notice.ActionButton>
								</Notice.Actions>
							</Notice.Root>
						) }

						{ HAS_TIMING[ placement ] && (
							<div role="group" aria-label={ __( 'When it appears', 'jetpack-newsletter' ) }>
								<Stack direction="row" gap="md">
									<div style={ { flex: 1 } }>
										<InputControl
											type="number"
											min={ 0 }
											label={ copy.secondsLabel }
											value={ draft.seconds }
											disabled={ readOnly }
											onValueChange={ handleSecondsChange }
										/>
									</div>
									<div style={ { flex: 1 } }>
										<InputControl
											type="number"
											min={ 0 }
											max={ 100 }
											label={ copy.scrollLabel }
											value={ draft.scroll }
											disabled={ readOnly }
											onValueChange={ handleScrollChange }
										/>
									</div>
								</Stack>
								<p
									style={ {
										...HELP_STYLE,
										...( bothTriggersEmpty
											? { color: 'var(--wpds-color-foreground-content-error, #cc1818)' }
											: {} ),
									} }
								>
									{ bothTriggersEmpty
										? __(
												'Fill in at least one box, or the form never opens.',
												'jetpack-newsletter'
											)
										: __(
												'Whichever comes first. Leave a box empty to switch it off.',
												'jetpack-newsletter'
											) }
								</p>
							</div>
						) }

						{ HAS_WHERE[ placement ] &&
							( [ 'categories', 'tags' ] as const ).map( taxonomy => (
								<TermRulesField
									key={ taxonomy }
									taxonomy={ taxonomy }
									mode={ draft[ taxonomy === 'categories' ? 'categoryMode' : 'tagMode' ] }
									terms={ draft[ taxonomy ] }
									suggestions={ taxonomy === 'categories' ? categoryNames : tagNames }
									readOnly={ readOnly }
									onChange={ update }
								/>
							) ) }

						{ HAS_AFTER_CLOSE[ placement ] && (
							<SelectControl
								label={ __( 'After a reader closes it', 'jetpack-newsletter' ) }
								items={ AFTER_CLOSE_ITEMS }
								value={ afterCloseItem }
								disabled={ readOnly }
								onValueChange={ handleAfterCloseChange }
							/>
						) }
					</Stack>
				</Dialog.Content>
				<Dialog.Footer>
					{ readOnly ? (
						<Button variant="outline" onClick={ onClose }>
							{ __( 'Close', 'jetpack-newsletter' ) }
						</Button>
					) : (
						<>
							<Button variant="outline" onClick={ onClose }>
								{ __( 'Cancel', 'jetpack-newsletter' ) }
							</Button>
							<Button onClick={ handleSave } disabled={ bothTriggersEmpty }>
								{ __( 'Save rules', 'jetpack-newsletter' ) }
							</Button>
						</>
					) }
				</Dialog.Footer>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
