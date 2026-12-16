import { __, _x } from '@wordpress/i18n';
import PropTypes from 'prop-types';
import { Component } from 'react';

export default class ValidationErrorList extends Component {
	static displayName = 'ValidationErrorList';

	static propTypes = {
		messages: PropTypes.array.isRequired,
	};

	render() {
		return (
			<div>
				<p>
					{ 1 === this.props.messages.length
						? __( 'Please correct the issue below and try again.', 'jetpack' )
						: _x( 'Please correct the issues listed below and try again.', '', 'jetpack' ) }
				</p>
				<ul>
					{ this.props.messages.map( function ( message, index ) {
						return <li key={ index }>{ message }</li>;
					} ) }
				</ul>
			</div>
		);
	}
}
