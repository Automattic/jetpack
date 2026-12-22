import { render, screen } from '@testing-library/react';
import ReadersGate from '../readers-gate';
import { useReadersReady } from '../use-readers-ready';

jest.mock( '../use-readers-ready', () => ( {
	useSeededStore: jest.fn(),
	useReadersReady: jest.fn(),
} ) );

const mockReady = useReadersReady as jest.Mock;

it( 'holds the page until the Readers tab is ready, then never hides it again', () => {
	mockReady.mockReturnValue( false );
	const { rerender } = render(
		<ReadersGate opening>
			<h1>Social</h1>
		</ReadersGate>
	);
	expect( screen.queryByRole( 'heading', { name: 'Social' } ) ).not.toBeInTheDocument();

	mockReady.mockReturnValue( true );
	rerender(
		<ReadersGate opening>
			<h1>Social</h1>
		</ReadersGate>
	);
	expect( screen.getByRole( 'heading', { name: 'Social' } ) ).toBeInTheDocument();

	mockReady.mockReturnValue( false );
	rerender(
		<ReadersGate opening>
			<h1>Social</h1>
		</ReadersGate>
	);
	expect( screen.getByRole( 'heading', { name: 'Social' } ) ).toBeInTheDocument();
} );
