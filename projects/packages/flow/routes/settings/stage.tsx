import { useDispatch } from '@wordpress/data';
import { DataForm, useFormValidity } from '@wordpress/dataviews';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { useNavigate } from '@wordpress/route';
import { Button, Notice, Spinner, Stack } from '@wordpress/ui';
import { fetchSettings, saveSettings } from '../../src/ui/api';
import { FailureFlows, LeaveContext } from '../../src/ui/components/failure-flows';
import { FlowPage } from '../../src/ui/components/flow-page';
import { errorText } from '../../src/ui/components/single-account';
import { useLeaveGuard } from '../../src/ui/use-leave-guard';
import type { Settings } from '../../src/ui/types';
import type { Field, Form } from '@wordpress/dataviews';
import type { FormEvent } from 'react';
import '../../src/ui/style.scss';

const FORM_ID = 'jetpack-flow-settings';
const DEFAULT_LOG_DAYS = 30;
const MAX_LOG_DAYS = 3650;

/** The settings as the form shows them. */
type Draft = {
	log_keep: 'days' | 'forever';
	log_days?: number;
	delete_on_uninstall: boolean;
};

const toDraft = ( settings: Settings ): Draft => ( {
	log_keep: settings.log_days ? 'days' : 'forever',
	log_days: settings.log_days || DEFAULT_LOG_DAYS,
	delete_on_uninstall: settings.delete_on_uninstall,
} );

const toSettings = ( draft: Draft ): Settings => ( {
	log_days: draft.log_keep === 'forever' ? 0 : Number( draft.log_days ),
	delete_on_uninstall: draft.delete_on_uninstall,
} );

const hasValidDays = ( { log_keep: keep, log_days: days }: Draft ) =>
	keep === 'forever' || ( !! days && days >= 1 && days <= MAX_LOG_DAYS );

const hasChanged = ( draft: Draft, saved: Settings ) =>
	JSON.stringify( toSettings( draft ) ) !== JSON.stringify( toSettings( toDraft( saved ) ) );

const FIELDS: Field< Draft >[] = [
	{
		id: 'log_keep',
		type: 'text',
		label: __( 'Keep the log', 'jetpack-flow-pkg' ),
		description: __(
			'The log says what each flow did. When a flow fails, it also keeps the values that the flow used, such as the name and email of a visitor.',
			'jetpack-flow-pkg'
		),
		Edit: 'radio',
		elements: [
			{ value: 'days', label: __( 'For a number of days', 'jetpack-flow-pkg' ) },
			{ value: 'forever', label: __( 'Forever', 'jetpack-flow-pkg' ) },
		],
	},
	{
		id: 'log_days',
		type: 'integer',
		label: __( 'Days', 'jetpack-flow-pkg' ),
		description: __(
			'Counted from when the flow finished. Older entries are deleted.',
			'jetpack-flow-pkg'
		),
		// With `required`, `min` or `max`, the control turns an emptied field into 1 by itself, and saving that deletes the log.
		isValid: {
			custom: draft =>
				hasValidDays( draft )
					? null
					: __( 'Enter at least one day and at most ten years.', 'jetpack-flow-pkg' ),
		},
		isVisible: ( { log_keep: keep } ) => keep === 'days',
	},
	{
		id: 'failure_flows',
		label: __( 'Flows that run when another flow fails', 'jetpack-flow-pkg' ),
		getValue: () => '',
		Edit: FailureFlows,
	},
	{
		id: 'delete_on_uninstall',
		type: 'boolean',
		label: __( 'Delete all data when the plugin is deleted', 'jetpack-flow-pkg' ),
		description: __(
			'Removes flows, the log, these settings, and connected accounts with their keys. Otherwise they stay, so that you can go on where you left if you install the plugin again.',
			'jetpack-flow-pkg'
		),
	},
];

const FORM: Form = {
	layout: { type: 'card', isCollapsible: false },
	fields: [
		{
			id: 'log',
			label: __( 'Log', 'jetpack-flow-pkg' ),
			children: [ 'log_keep', 'log_days' ],
		},
		{
			id: 'failures',
			label: __( 'Actions on flow failures', 'jetpack-flow-pkg' ),
			description: __(
				'Get a message, or do anything else a flow can do, when one of your flows fails.',
				'jetpack-flow-pkg'
			),
			children: [ 'failure_flows' ],
		},
		{
			id: 'uninstall',
			label: __( 'Uninstall', 'jetpack-flow-pkg' ),
			children: [ 'delete_on_uninstall' ],
		},
	],
};

function SettingsStage() {
	const navigate = useNavigate();
	const { createSuccessNotice } = useDispatch( noticesStore );
	const [ saved, setSaved ] = useState< Settings | null >( null );
	const [ draft, setDraft ] = useState< Draft | null >( null );
	const [ saving, setSaving ] = useState( false );
	const [ loadError, setLoadError ] = useState( '' );
	const [ saveError, setSaveError ] = useState( '' );
	const form = useRef< HTMLFormElement >( null );
	const saveButton = useRef< HTMLButtonElement >( null );

	useEffect( () => {
		fetchSettings()
			.then( settings => {
				setSaved( settings );
				setDraft( toDraft( settings ) );
			} )
			.catch( e => setLoadError( errorText( e ) ) );
	}, [] );

	const isDirty = !! draft && !! saved && hasChanged( draft, saved );
	const { guard, dialog } = useLeaveGuard( isDirty );
	const { validity } = useFormValidity( draft ?? ( {} as Draft ), FIELDS, FORM );

	const save = async ( event: FormEvent ) => {
		event.preventDefault();
		// `useFormValidity` lags behind a quick click, so it cannot decide this.
		if ( ! draft || ! isDirty || ! hasValidDays( draft ) || saving ) {
			return;
		}
		setSaving( true );
		try {
			// What is changed meanwhile stays in the draft, as an unsaved change.
			setSaved( await saveSettings( toSettings( draft ) ) );
			setSaveError( '' );
			createSuccessNotice( __( 'Settings saved.', 'jetpack-flow-pkg' ), { type: 'snackbar' } );
		} catch ( e ) {
			setSaveError( errorText( e ) );
		}
		setSaving( false );
	};

	const retry = () => {
		// The notice goes away with the button in it.
		saveButton.current?.focus();
		form.current?.requestSubmit();
	};

	return (
		<FlowPage
			tab="settings"
			onNavigate={ href => guard( () => navigate( { href } ) ) }
			actions={
				<Button
					ref={ saveButton }
					type="submit"
					form={ FORM_ID }
					size="compact"
					disabled={ ! isDirty }
					loading={ saving }
				>
					{ __( 'Save changes', 'jetpack-flow-pkg' ) }
				</Button>
			}
		>
			<Stack direction="column" gap="lg" className="jetpack-flow jetpack-flow-settings">
				{ loadError && (
					<Notice.Root intent="error">
						<Notice.Description>{ loadError }</Notice.Description>
					</Notice.Root>
				) }
				{ saveError && (
					<Notice.Root intent="error">
						<Notice.Description>{ saveError }</Notice.Description>
						<Notice.Actions>
							<Notice.ActionButton onClick={ retry }>
								{ __( 'Try again', 'jetpack-flow-pkg' ) }
							</Notice.ActionButton>
						</Notice.Actions>
					</Notice.Root>
				) }
				{ ! draft && ! loadError && <Spinner /> }
				{ draft && (
					<LeaveContext.Provider value={ guard }>
						<form id={ FORM_ID } ref={ form } onSubmit={ save }>
							<DataForm< Draft >
								data={ draft }
								fields={ FIELDS }
								form={ FORM }
								validity={ validity }
								onChange={ edits => setDraft( latest => latest && { ...latest, ...edits } ) }
							/>
						</form>
					</LeaveContext.Provider>
				) }
			</Stack>
			{ dialog }
		</FlowPage>
	);
}

export const stage = SettingsStage;
