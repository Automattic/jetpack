import { Component, isValidElement } from 'react';
import { reportError } from './report-error';
import type { ErrorInfo, ReactElement, ReactNode } from 'react';

interface State {
	caught: { error: unknown } | null;
	rethrow: boolean;
}

interface Props {
	children: ReactNode;
	/** Shown in place of the children after a crash. Without it, the host's boundary gets the error. */
	fallback?: ReactElement;
}

export class StatsErrorBoundary extends Component< Props, State > {
	state: State = { caught: null, rethrow: false };

	static getDerivedStateFromError( error: unknown ): Partial< State > {
		return { caught: { error } };
	}

	componentDidCatch( error: unknown, info: ErrorInfo ) {
		reportError( error, 'boundary', { componentStack: info.componentStack ?? undefined } );
		if ( ! isValidElement( this.props.fallback ) ) {
			// Rethrowing needs a commit to schedule from, so render null once and throw on the sync re-render.
			this.setState( { rethrow: true } );
		}
	}

	render() {
		const { caught, rethrow } = this.state;
		if ( caught && rethrow ) {
			throw caught.error;
		}
		if ( caught ) {
			return this.props.fallback ?? null;
		}
		return this.props.children;
	}
}
