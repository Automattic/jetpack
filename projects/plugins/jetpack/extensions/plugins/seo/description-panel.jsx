import { Component } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { CountedTextArea } from './counted-textarea';
import { withSeoHelper } from './with-seo-helper';

class SeoDescriptionPanel extends Component {
	onMessageChange = value => {
		this.props.updateMetaValue( value );
	};

	render() {
		const { metaValue, action } = this.props;

		return (
			<CountedTextArea
				value={ metaValue }
				onChange={ this.onMessageChange }
				label={ __( 'SEO Description', 'jetpack' ) }
				placeholder={ __( 'Add a summary that appears in search results', 'jetpack' ) }
				action={ action }
				suggestedLimit={ 156 }
				rows={ 3 }
			/>
		);
	}
}

export default withSeoHelper( 'advanced_seo_description' )( SeoDescriptionPanel );
