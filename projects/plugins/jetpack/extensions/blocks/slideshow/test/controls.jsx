import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { PanelControls } from '../controls';

const images = [
	{
		alt: 'Tree 1',
		caption: '',
		id: '1',
		url: 'http://localhost:4759/wp-content/uploads/2021/03/tree1.jpeg',
	},
	{
		alt: 'Tree 2',
		caption: '',
		id: '2',
		url: 'http://localhost:4759/wp-content/uploads/2021/03/tree2.jpeg',
	},
];

const setAttributes = jest.fn();
const onChangeImageSize = jest.fn();

const panelProps = {
	attributes: { autoplay: false, delay: 1, effect: 'slide', images, sizeSlug: 'large' },
	imageSizeOptions: [ { label: 'Thumbnail', value: 'thumbnail' } ],
	onChangeImageSize,
	setAttributes,
};

beforeEach( () => {
	setAttributes.mockClear();
} );

describe( 'Panel controls', () => {
	test( 'loads all panel controls', () => {
		render( <PanelControls { ...panelProps } /> );

		expect( screen.getByLabelText( 'Autoplay' ) ).toBeInTheDocument();
		expect( screen.getByLabelText( 'Transition' ) ).toBeInTheDocument();
		expect( screen.getByLabelText( 'Size' ) ).toBeInTheDocument();
	} );

	test( 'toggles autoplay attribute', async () => {
		const user = userEvent.setup();
		render( <PanelControls { ...panelProps } /> );
		await user.click( screen.getByLabelText( 'Autoplay' ) );

		expect( setAttributes ).toHaveBeenCalledWith( { autoplay: true } );
	} );

	test( 'allows setting autoplay delay beyond 5 seconds', async () => {
		const user = userEvent.setup();
		render(
			<PanelControls
				{ ...panelProps }
				attributes={ { ...panelProps.attributes, autoplay: true, delay: 3 } }
			/>
		);

		const delayInput = screen.getByRole( 'spinbutton', {
			name: 'Delay between transitions (in seconds)',
		} );
		expect( delayInput ).toHaveAttribute( 'max', '60' );

		await user.clear( delayInput );
		await user.type( delayInput, '15' );

		expect( setAttributes ).toHaveBeenLastCalledWith( { delay: 15 } );
	} );

	test( 'sets transition attribute', async () => {
		const user = userEvent.setup();
		render( <PanelControls { ...panelProps } /> );
		await user.selectOptions( screen.getByLabelText( 'Transition' ), [ 'fade' ] );

		expect( setAttributes ).toHaveBeenCalledWith( { effect: 'fade' } );
	} );

	test( 'calls onChangeImageSize callback when new image size selected', async () => {
		const user = userEvent.setup();
		render( <PanelControls { ...panelProps } /> );
		await user.selectOptions( screen.getByLabelText( 'Size' ), [ 'thumbnail' ] );

		expect( onChangeImageSize ).toHaveBeenCalledWith( 'thumbnail' );
	} );
} );

describe( 'Toolbar controls', () => {
	// It isn't possible to test that Toolbar controls renders correctly
	// until monorepo is updated to have WP 5.6 compatible dependencies as 'ToolbarItem
	// is not curently in the jest dependency tree.
} );
