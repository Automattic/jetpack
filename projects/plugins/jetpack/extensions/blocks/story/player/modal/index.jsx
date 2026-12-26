import { withInstanceId } from '@wordpress/compose';
import { Component } from '@wordpress/element';
import ShadowRoot from '../lib/shadow-root';
import * as ariaHelper from './aria-helper';
import ModalFrame from './frame';

// Used to count the number of open modals.
let parentElement,
	openModalCount = 0;

const noop = () => {};

class Modal extends Component {
	constructor( props ) {
		super( props );
		this.prepareDOM();
	}

	/**
	 * Registers the modal as open when it is mounted already opened.
	 */
	componentDidMount() {
		if ( this.props.isOpened ) {
			this.open();
		}
	}

	/**
	 * Keeps the open modals in sync with the `isOpened` prop, as a closed modal
	 * stays mounted.
	 *
	 * @param {object} prevProps - Previous props.
	 */
	componentDidUpdate( prevProps ) {
		if ( prevProps.isOpened === this.props.isOpened ) {
			return;
		}
		if ( this.props.isOpened ) {
			this.open();
		} else {
			this.close();
		}
	}

	/**
	 * Removes the modal's node from the DOM, closing the modal if it is still open.
	 */
	componentWillUnmount() {
		if ( this.props.isOpened ) {
			this.close();
		}

		this.cleanDOM();
	}

	/**
	 * Calls openFirstModal when this is the first modal to be opened.
	 */
	open() {
		openModalCount++;

		if ( openModalCount === 1 ) {
			this.openFirstModal();
		}
	}

	/**
	 * Calls closeLastModal when this is the last modal to be closed.
	 */
	close() {
		openModalCount--;

		if ( openModalCount === 0 ) {
			this.closeLastModal();
		}
	}

	/**
	 * Prepares the DOM for the modals to be rendered.
	 *
	 * Every modal is mounted in a separate div appended to a parent div
	 * that is appended to the document body.
	 *
	 * The parent div will be created if it does not yet exist, and the
	 * separate div for this specific modal will be appended to that.
	 */
	prepareDOM() {
		if ( ! parentElement ) {
			parentElement = document.createElement( 'div' );
			document.body.appendChild( parentElement );
		}
		this.node = document.createElement( 'div' );
		parentElement.appendChild( this.node );
		// Hack for webkit iOS to make sure touchstart and touchend events are
		// propagated into the shadow DOM of the modals
		this.node.ontouchstart = noop;
		this.node.ontouchend = noop;
	}

	/**
	 * Removes the specific mounting point for this modal from the DOM.
	 */
	cleanDOM() {
		if ( this.node && parentElement && parentElement.contains( this.node ) ) {
			parentElement.removeChild( this.node );
		}
		this.node = null;
	}

	/**
	 * Prepares the DOM for this modal and any additional modal to be mounted.
	 *
	 * It appends an additional div to the body for the modals to be rendered in,
	 * it hides any other elements from screen-readers and adds an additional class
	 * to the body to prevent scrolling while the modal is open.
	 */
	openFirstModal() {
		ariaHelper.hideApp( parentElement );
	}

	/**
	 * Cleans up the DOM after the last modal is closed and makes the app available
	 * for screen-readers again.
	 */
	closeLastModal() {
		ariaHelper.showApp();
	}

	/**
	 * Renders the modal.
	 *
	 * @return {object} The modal element.
	 */
	render() {
		const {
			children,
			isOpened,
			shadowDOM,
			// Many of the documented props for Modal are passed straight through
			// to the ModalFrame component and handled there.
			...otherProps
		} = this.props;

		// Disable reason: this stops mouse events from triggering tooltips and
		// other elements underneath the modal overlay.
		return (
			<ShadowRoot { ...shadowDOM } mountOnElement={ this.node }>
				{ isOpened && <ModalFrame { ...otherProps }>{ children }</ModalFrame> }
			</ShadowRoot>
		);
	}
}

Modal.defaultProps = {
	shouldCloseOnEsc: true,
	isOpened: false,
	focusOnMount: true,
};

export default withInstanceId( Modal );
