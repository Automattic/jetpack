import { useBlockProps } from '@wordpress/block-editor';

export function renderPhone( inputText ) {
	const arrayOfNumbers = inputText.match( /\d+\.\d+|\d+\b|\d+(?=\w)/g );
	if ( ! arrayOfNumbers ) {
		// No numbers found
		return inputText;
	}
	const indexOfFirstNumber = inputText.indexOf( arrayOfNumbers[ 0 ] );

	// Assume that eveything after the first number should be part of the phone number.
	// care about the first prefix character.
	let phoneNumber = indexOfFirstNumber ? inputText.substring( indexOfFirstNumber - 1 ) : inputText;
	let prefix = indexOfFirstNumber ? inputText.substring( 0, indexOfFirstNumber ) : '';

	// Dial the extension after a pause (`,`), which Android and iOS support, rather than RFC 3966 `;ext=`.
	const [ , mainNumber, extension ] = phoneNumber.match(
		/^(.*[\d)])\s*(?:ext\.?|extension|x)\s*(\d+)\s*$/i
	) || [ null, phoneNumber ];
	let justNumber = mainNumber.replace( /\D/g, '' );
	// Phone numbers starting with + should be part of the number.
	if ( /[0-9/+/(]/.test( phoneNumber[ 0 ] ) ) {
		// Remove the special character from the prefix so they don't appear twice.
		prefix = prefix.slice( 0, -1 );
		// Phone numbers starting with + shoud be part of the number.
		if ( phoneNumber[ 0 ] === '+' ) {
			justNumber = '+' + justNumber;
		}
	} else {
		// Remove the first character.
		phoneNumber = phoneNumber.substring( 1 );
	}
	const prefixSpan = prefix.trim() ? (
		<span key="phonePrefix" className="phone-prefix">
			{ prefix }
		</span>
	) : null;
	return [
		prefixSpan,
		<a key="phoneNumber" href={ `tel:${ justNumber }${ extension ? `,${ extension }` : '' }` }>
			{ phoneNumber }
		</a>,
	];
}

const save = ( { attributes: { phone } } ) => {
	if ( ! phone ) {
		return null;
	}

	const blockProps = useBlockProps.save();

	return <div { ...blockProps }>{ renderPhone( phone ) }</div>;
};

export default save;
