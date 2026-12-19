import { useBlockProps } from '@wordpress/block-editor';

function renderPhone( inputText ) {
	const arrayOfNumbers = inputText.match( /\d+\.\d+|\d+\b|\d+(?=\w)/g );
	if ( ! arrayOfNumbers ) {
		return inputText;
	}
	const indexOfFirstNumber = inputText.indexOf( arrayOfNumbers[ 0 ] );

	let phoneNumber = indexOfFirstNumber ? inputText.substring( indexOfFirstNumber - 1 ) : inputText;
	let prefix = indexOfFirstNumber ? inputText.substring( 0, indexOfFirstNumber ) : '';

	let justNumber = phoneNumber.replace( /\D/g, '' );
	if ( /[0-9/+/(]/.test( phoneNumber[ 0 ] ) ) {
		prefix = prefix.slice( 0, -1 );
		if ( phoneNumber[ 0 ] === '+' ) {
			justNumber = '+' + justNumber;
		}
	} else {
		phoneNumber = phoneNumber.substring( 1 );
	}
	const prefixSpan = prefix.trim() ? (
		<span key="phonePrefix" className="phone-prefix">
			{ prefix }
		</span>
	) : null;
	return [
		prefixSpan,
		<a key="phoneNumber" href={ `tel:${ justNumber }` }>
			{ phoneNumber }
		</a>,
	];
}

export default {
	apiVersion: 3,
	attributes: {
		phone: {
			type: 'string',
			default: '',
		},
	},
	save: ( { attributes: { phone } } ) => {
		if ( ! phone ) {
			return null;
		}

		const blockProps = useBlockProps.save();

		return <div { ...blockProps }>{ renderPhone( phone ) }</div>;
	},
};
