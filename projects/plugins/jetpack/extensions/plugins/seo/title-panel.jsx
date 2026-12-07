import { Component } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { CountedTextArea } from './counted-textarea';
import { withSeoHelper } from './with-seo-helper';

class SeoTitlePanel extends Component {
	onTitleChange = value => {
		this.props.updateMetaValue( value );
	};

	render() {
		const { metaValue, action } = this.props;

		return (
			<CountedTextArea
				value={ metaValue }
				onChange={ this.onTitleChange }
				label={ __( 'SEO Title', 'jetpack' ) }
				placeholder={ __( 'Enter a clear, keyword-focused title', 'jetpack' ) }
				action={ action }
				suggestedLimit={ 70 }
				rows={ 2 }
			/>
		);
	}
}

export default withSeoHelper( 'jetpack_seo_html_title' )( SeoTitlePanel );
