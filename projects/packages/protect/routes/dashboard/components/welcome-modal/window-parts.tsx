import JetpackLogo from '@automattic/jetpack-components/jetpack-logo';
import type { ReactElement } from 'react';

/**
 * The title bar the drawn windows share, so every page shows the same dashboard.
 *
 * @return The title bar.
 */
export const TitleBar = (): ReactElement => (
	<span className="jp-protect-welcome__title-bar">
		<JetpackLogo showText={ false } height={ 16 } />
		{ /* "Protect" is a product name and is not translated. */ }
		Protect
	</span>
);

/**
 * A line of placeholder text: one gray bar per word.
 *
 * @param props        - Component props.
 * @param props.widths - Width of each word, in pixels.
 * @return The line.
 */
export const Words = ( { widths }: { widths: number[] } ): ReactElement => (
	<span className="jp-protect-welcome__words">
		{ widths.map( ( width, i ) => (
			<span key={ i } style={ { inlineSize: width } } />
		) ) }
	</span>
);
