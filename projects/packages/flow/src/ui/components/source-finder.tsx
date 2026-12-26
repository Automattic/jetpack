import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, Stack, Text, Textarea } from '@wordpress/ui';
import { findSource } from '../api';
import { noAutofill } from '../no-autofill';

type Props = {
	value: string;
	onChange: ( value: string ) => void;
	/** Gets the settings of the step that collect what was described. */
	onFind: ( config: Record< string, string > ) => void;
};

/** Describe what to collect, and let AI find where a plugin keeps it. */
export function SourceFinder( { value, onChange, onFind }: Props ) {
	const [ busy, setBusy ] = useState( false );
	const [ message, setMessage ] = useState( '' );

	const find = async () => {
		setBusy( true );
		setMessage( '' );
		try {
			const { config, count } = await findSource( value );
			onFind( config );
			setMessage(
				sprintf(
					/* translators: %d: number of records. */
					_n( 'Found %d record.', 'Found %d records.', count, 'jetpack-flow-pkg' ),
					count
				)
			);
		} catch ( error ) {
			setMessage( ( error as Error ).message );
		}
		setBusy( false );
	};

	return (
		<Stack direction="column" gap="sm">
			<Textarea
				{ ...noAutofill }
				rows={ 2 }
				value={ value }
				disabled={ busy }
				onValueChange={ onChange }
			/>
			<Stack direction="row">
				<Button
					variant="outline"
					loading={ busy }
					disabled={ busy || ! value.trim() }
					onClick={ find }
				>
					{ __( 'Find with AI', 'jetpack-flow-pkg' ) }
				</Button>
			</Stack>
			<Text variant="body-sm" role="status">
				{ message }
			</Text>
		</Stack>
	);
}

type Query = {
	table: string;
	columns: string[];
	details?: { table: string };
};

/** Which table and columns a step reads. */
export function QuerySummary( { query }: { query: string } ) {
	let parsed: Query | null = null;
	try {
		parsed = JSON.parse( query );
	} catch {
		// Shown as nothing; the server says what is wrong.
	}
	return parsed ? (
		<Text variant="body-sm">
			{ [ parsed.table, parsed.details?.table ].filter( Boolean ).join( ' + ' ) }
			{ parsed.columns.length > 0 && `: ${ parsed.columns.join( ', ' ) }` }
		</Text>
	) : null;
}
