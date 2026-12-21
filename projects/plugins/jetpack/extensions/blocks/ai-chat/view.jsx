import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';
import { DEFAULT_ASK_BUTTON_LABEL, DEFAULT_PLACEHOLDER } from './constants';
import QuestionAnswer from './question-answer';
import './view.scss';

const AiChat = ( {
	askButtonLabel = DEFAULT_ASK_BUTTON_LABEL,
	blogId,
	blogType,
	placeholder = DEFAULT_PLACEHOLDER,
	showCopy,
	showFeedback,
	showSources,
} ) => {
	return (
		<div>
			<QuestionAnswer
				askButtonLabel={ askButtonLabel }
				blogId={ blogId }
				blogType={ blogType }
				placeholder={ placeholder }
				settingShowCopy={ showCopy }
				settingShowFeedback={ showFeedback }
				settingShowSources={ showSources }
			/>
		</div>
	);
};

domReady( function () {
	const instances = window.Jetpack_AIChatBlockInstances;
	// Without the inline script, the global can resolve to a page element of the same id.
	if ( ! instances || Object.getPrototypeOf( instances ) !== Object.prototype ) {
		return;
	}
	Object.entries( instances ).forEach( ( [ containerId, config ] ) => {
		const container = document.getElementById( containerId );
		if ( container ) {
			createRoot( container ).render( <AiChat { ...config } /> );
		}
	} );
} );
