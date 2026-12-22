import { Card, Stack } from '@wordpress/ui';
import type { JSX, ReactNode } from 'react';

/**
 * A card's heading and its main setting, with the picture beside both so it starts level with the heading.
 *
 * @param props              - Props.
 * @param props.title        - Card heading.
 * @param props.heading      - Shown beside the heading, such as a badge.
 * @param props.illustration - Decorative picture.
 * @param props.children     - The setting.
 * @return Layout.
 */
export function HeadedWithIllustration( {
	title,
	heading,
	illustration,
	children,
}: {
	title: string;
	heading?: ReactNode;
	illustration: ReactNode;
	children: ReactNode;
} ): JSX.Element {
	return (
		<WithIllustration illustration={ illustration }>
			<Stack direction="column" gap="lg">
				<Stack direction="row" gap="sm" align="center">
					<Card.Title render={ <h2 /> }>{ title }</Card.Title>
					{ heading }
				</Stack>
				{ children }
			</Stack>
		</WithIllustration>
	);
}

/**
 * A setting with a small picture of what readers see beside it; the picture wraps below on narrow screens.
 *
 * @param props              - Props.
 * @param props.illustration - Decorative picture.
 * @param props.children     - The setting.
 * @return Layout.
 */
export function WithIllustration( {
	illustration,
	children,
}: {
	illustration: ReactNode;
	children: ReactNode;
} ): JSX.Element {
	return (
		<div className="jetpack-sharing-likes__with-illustration">
			<div className="jetpack-sharing-likes__with-illustration-body">{ children }</div>
			{ illustration && (
				<div className="jetpack-sharing-likes__side-illustration">{ illustration }</div>
			) }
		</div>
	);
}
