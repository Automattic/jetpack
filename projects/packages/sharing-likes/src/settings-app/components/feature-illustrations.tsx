import type { JSX, ReactNode } from 'react';

// Decorative wireframes of what readers see, in the classes `placement-illustrations.tsx` uses.
// Each draws 294×192 to fill a `RadioCard` or `CheckboxCard`.

type Point = { x: number; y: number };

const CHOICE = { width: 294, height: 192 };

/**
 * The outer SVG, hidden from assistive tech.
 *
 * @param props          - Props.
 * @param props.width    - viewBox width.
 * @param props.height   - viewBox height.
 * @param props.children - Shapes.
 * @return SVG.
 */
function Wireframe( {
	width,
	height,
	children,
}: {
	width: number;
	height: number;
	children: ReactNode;
} ): JSX.Element {
	return (
		<svg
			className="jetpack-sharing-likes__wireframe"
			width={ width }
			height={ height }
			viewBox={ `0 0 ${ width } ${ height }` }
			fill="none"
			aria-hidden="true"
			focusable="false"
		>
			{ children }
		</svg>
	);
}

/**
 * A run of text: one bar per line.
 *
 * @param props        - Props.
 * @param props.x      - Left edge.
 * @param props.y      - Top of the first line.
 * @param props.widths - Width of each line.
 * @param props.gap    - Distance between line tops.
 * @param props.strong - Draw as a heading.
 * @return Lines.
 */
function Lines( {
	x,
	y,
	widths,
	gap = 4.62,
	strong = false,
}: Point & { widths: number[]; gap?: number; strong?: boolean } ): JSX.Element {
	const height = strong ? 6.72 : 2.52;
	return (
		<g>
			{ widths.map( ( width, index ) => (
				<rect
					key={ index }
					className={
						strong
							? 'jetpack-sharing-likes__wireframe-strong'
							: 'jetpack-sharing-likes__wireframe-line'
					}
					x={ x }
					y={ y + index * gap }
					width={ width }
					height={ height }
					rx={ height / 2 }
				/>
			) ) }
		</g>
	);
}

/**
 * Points of a five-pointed star, the Like button's icon.
 *
 * @param cx - Centre x.
 * @param cy - Centre y.
 * @param r  - Outer radius.
 * @return SVG polygon points.
 */
function starPoints( cx: number, cy: number, r: number ): string {
	return Array.from( { length: 10 }, ( _, i ) => {
		const radius = i % 2 ? r * 0.45 : r;
		const angle = ( Math.PI / 5 ) * i - Math.PI / 2;
		return `${ cx + radius * Math.cos( angle ) },${ cy + radius * Math.sin( angle ) }`;
	} ).join( ' ' );
}

/**
 * A row of square icon-only share buttons.
 *
 * @param props       - Props.
 * @param props.x     - Left edge.
 * @param props.y     - Top.
 * @param props.size  - Button size.
 * @param props.count - How many.
 * @return Row.
 */
function IconButtons( {
	x,
	y,
	size = 14,
	count = 4,
}: Point & { size?: number; count?: number } ): JSX.Element {
	return (
		<g>
			{ Array.from( { length: count }, ( _, index ) => (
				<g key={ index }>
					<rect
						className="jetpack-sharing-likes__wireframe-block"
						x={ x + index * ( size + 4 ) }
						y={ y }
						width={ size }
						height={ size }
						rx={ size / 4 }
					/>
					<circle
						className="jetpack-sharing-likes__wireframe-surface"
						cx={ x + index * ( size + 4 ) + size / 2 }
						cy={ y + size / 2 }
						r={ size / 5 }
					/>
				</g>
			) ) }
		</g>
	);
}

/**
 * A row of outlined share buttons with an icon, a label, or both.
 *
 * @param props        - Props.
 * @param props.x      - Left edge.
 * @param props.y      - Top.
 * @param props.width  - Button width.
 * @param props.height - Button height.
 * @param props.count  - How many.
 * @param props.icon   - Draw the icon.
 * @param props.text   - Draw the label.
 * @return Row.
 */
function LabelledButtons( {
	x,
	y,
	width,
	height = 14,
	count = 3,
	icon,
	text,
}: Point & {
	width: number;
	height?: number;
	count?: number;
	icon: boolean;
	text: boolean;
} ): JSX.Element {
	const middle = y + height / 2;
	return (
		<g>
			{ Array.from( { length: count }, ( _, index ) => {
				const left = x + index * ( width + 4 );
				const labelX = icon ? left + height * 0.95 : left + width * 0.2;
				const labelWidth = icon ? width - height * 1.3 : width * 0.6;
				return (
					<g key={ index }>
						<rect
							className="jetpack-sharing-likes__wireframe-button"
							x={ left }
							y={ y }
							width={ width }
							height={ height }
							rx="3"
						/>
						{ icon && (
							<circle
								className="jetpack-sharing-likes__wireframe-block"
								cx={ left + height / 2 }
								cy={ middle }
								r={ height / 5 }
							/>
						) }
						{ text && (
							<rect
								className="jetpack-sharing-likes__wireframe-block"
								x={ labelX }
								y={ middle - 1.26 }
								width={ labelWidth }
								height="2.52"
								rx="1.26"
							/>
						) }
					</g>
				);
			} ) }
		</g>
	);
}

/**
 * Button styles, each drawn under a short post.
 *
 * @param props       - Props.
 * @param props.style - Button style setting.
 * @return Decorative SVG.
 */
export function ButtonStyleIllustration( { style }: { style: string } ): JSX.Element {
	const buttonsY = 116;
	let buttons: JSX.Element;
	switch ( style ) {
		case 'icon':
			buttons = <IconButtons x={ 74 } y={ buttonsY } />;
			break;
		case 'text':
			buttons = <LabelledButtons x={ 74 } y={ buttonsY } width={ 36 } icon={ false } text />;
			break;
		case 'official':
			buttons = (
				<g>
					{ [ 42, 34, 46 ].map( ( width, index, all ) => {
						const left = 74 + all.slice( 0, index ).reduce( ( sum, w ) => sum + w + 4, 0 );
						return (
							<g key={ index }>
								<rect
									className="jetpack-sharing-likes__wireframe-block"
									x={ left }
									y={ buttonsY }
									width={ width }
									height="12"
									rx="6"
								/>
								<rect
									className="jetpack-sharing-likes__wireframe-surface"
									x={ left + 7 }
									y={ buttonsY + 4.74 }
									width={ width - 14 }
									height="2.52"
									rx="1.26"
								/>
							</g>
						);
					} ) }
				</g>
			);
			break;
		default:
			buttons = <LabelledButtons x={ 74 } y={ buttonsY } width={ 46 } icon text />;
	}

	return (
		<Wireframe { ...CHOICE }>
			<Lines x={ 74 } y={ 50 } widths={ [ 110 ] } strong />
			<Lines x={ 74 } y={ 66 } widths={ [ 146, 140, 144, 142, 138, 145, 96 ] } />
			{ buttons }
		</Wireframe>
	);
}

/**
 * The kind of page a "Show buttons on" choice covers, with its buttons.
 *
 * @param props        - Props.
 * @param props.choice - Post type slug, or "index".
 * @return Decorative SVG.
 */
export function ShowOnIllustration( { choice }: { choice: string } ): JSX.Element {
	if ( choice === 'index' ) {
		return (
			<Wireframe { ...CHOICE }>
				{ [ 26, 78, 130 ].map( top => (
					<g key={ top }>
						<Lines x={ 74 } y={ top } widths={ [ 80 ] } strong />
						<Lines x={ 74 } y={ top + 13 } widths={ [ 146, 132 ] } />
						<IconButtons x={ 74 } y={ top + 25 } size={ 9 } count={ 4 } />
					</g>
				) ) }
			</Wireframe>
		);
	}

	if ( choice === 'attachment' ) {
		return (
			<Wireframe { ...CHOICE }>
				<rect
					className="jetpack-sharing-likes__wireframe-line"
					x="74"
					y="30"
					width="146"
					height="96"
					rx="4"
				/>
				<path
					className="jetpack-sharing-likes__wireframe-surface"
					d="M84 116 L120 76 L146 102 L164 86 L210 116 Z"
				/>
				<circle className="jetpack-sharing-likes__wireframe-surface" cx="186" cy="56" r="8" />
				<Lines x={ 74 } y={ 134 } widths={ [ 90 ] } />
				<IconButtons x={ 74 } y={ 146 } />
			</Wireframe>
		);
	}

	if ( choice === 'page' ) {
		return (
			<Wireframe { ...CHOICE }>
				<rect
					className="jetpack-sharing-likes__wireframe-line"
					x="74"
					y="28"
					width="146"
					height="40"
					rx="4"
				/>
				<Lines x={ 74 } y={ 78 } widths={ [ 96 ] } strong />
				<Lines x={ 74 } y={ 94 } widths={ [ 146, 140, 144, 120 ] } />
				<IconButtons x={ 74 } y={ 122 } />
			</Wireframe>
		);
	}

	// Posts, and any other post type.
	return (
		<Wireframe { ...CHOICE }>
			<Lines x={ 74 } y={ 38 } widths={ [ 110 ] } strong />
			<Lines x={ 74 } y={ 50 } widths={ [ 40 ] } />
			<Lines x={ 74 } y={ 62 } widths={ [ 146, 140, 144, 142, 138, 145, 140, 96 ] } />
			<IconButtons x={ 74 } y={ 106 } />
		</Wireframe>
	);
}

/**
 * Three posts with the Like button on all of them, or only where the author turned it on.
 *
 * @param props           - Props.
 * @param props.everyPost - Whether every post shows the button.
 * @return Decorative SVG.
 */
export function LikesModeIllustration( { everyPost }: { everyPost: boolean } ): JSX.Element {
	return (
		<Wireframe { ...CHOICE }>
			{ [ 30, 112, 194 ].map( ( left, index ) => {
				const liked = everyPost || index === 1;
				return (
					<g key={ left }>
						<rect
							className="jetpack-sharing-likes__wireframe-frame"
							x={ left }
							y="44"
							width="70"
							height="104"
							rx="4"
						/>
						<Lines x={ left + 8 } y={ 54 } widths={ [ 40 ] } strong />
						<Lines x={ left + 8 } y={ 68 } widths={ [ 54, 50, 54, 46, 52, 30 ] } />
						{ liked ? (
							<g>
								<rect
									className="jetpack-sharing-likes__wireframe-button"
									x={ left + 8 }
									y="124"
									width="28"
									height="14"
									rx="3"
								/>
								<polygon
									className="jetpack-sharing-likes__wireframe-block"
									points={ starPoints( left + 16, 131, 4 ) }
								/>
								<rect
									className="jetpack-sharing-likes__wireframe-block"
									x={ left + 22 }
									y="129.74"
									width="9"
									height="2.52"
									rx="1.26"
								/>
							</g>
						) : (
							<rect
								className="jetpack-sharing-likes__wireframe-empty"
								x={ left + 8 }
								y="124"
								width="28"
								height="14"
								rx="3"
							/>
						) }
					</g>
				);
			} ) }
		</Wireframe>
	);
}

/**
 * A comment: avatar, name and text.
 *
 * @param props        - Props.
 * @param props.x      - Left edge.
 * @param props.y      - Top.
 * @param props.widths - Text line widths.
 * @return Comment.
 */
function Comment( { x, y, widths }: Point & { widths: number[] } ): JSX.Element {
	return (
		<g>
			<circle
				className="jetpack-sharing-likes__wireframe-avatar"
				cx={ x + 10 }
				cy={ y + 10 }
				r="10"
			/>
			<Lines x={ x + 26 } y={ y + 2 } widths={ [ 44 ] } strong />
			<Lines x={ x + 26 } y={ y + 14 } widths={ widths } />
		</g>
	);
}

/**
 * The comment form, with buttons to sign in with an account readers already have.
 *
 * @return Decorative SVG.
 */
export function CommentsIllustration(): JSX.Element {
	return (
		<Wireframe { ...CHOICE }>
			<Lines x={ 60 } y={ 40 } widths={ [ 70 ] } strong />
			<rect
				className="jetpack-sharing-likes__wireframe-frame"
				x="60"
				y="56"
				width="174"
				height="52"
				rx="4"
			/>
			<Lines x={ 70 } y={ 68 } widths={ [ 96 ] } />
			<Lines x={ 60 } y={ 129 } widths={ [ 50 ] } />
			{ [ 0, 1, 2, 3 ].map( index => (
				<g key={ index }>
					<circle
						className="jetpack-sharing-likes__wireframe-block"
						cx={ 128 + index * 24 }
						cy="130"
						r="9"
					/>
					<circle
						className="jetpack-sharing-likes__wireframe-surface"
						cx={ 128 + index * 24 }
						cy="130"
						r="3.5"
					/>
				</g>
			) ) }
		</Wireframe>
	);
}

/**
 * Hovering a commenter's photo opens their Gravatar profile card.
 *
 * @return Decorative SVG.
 */
export function HovercardIllustration(): JSX.Element {
	return (
		<Wireframe { ...CHOICE }>
			<path
				className="jetpack-sharing-likes__wireframe-frame"
				d="M54 30 H236 Q240 30 240 34 V96 Q240 100 236 100 H72 L64 108 L56 100 H54 Q50 100 50 96 V34 Q50 30 54 30 Z"
			/>
			<circle className="jetpack-sharing-likes__wireframe-avatar" cx="80" cy="58" r="16" />
			<Lines x={ 104 } y={ 46 } widths={ [ 70 ] } strong />
			<Lines x={ 104 } y={ 60 } widths={ [ 120, 96 ] } />
			<rect
				className="jetpack-sharing-likes__wireframe-block"
				x="104"
				y="76"
				width="40"
				height="12"
				rx="6"
			/>
			<Comment x={ 54 } y={ 118 } widths={ [ 170, 140 ] } />
		</Wireframe>
	);
}

/**
 * A comment other readers liked, above a fainter reply.
 *
 * @return Decorative SVG.
 */
export function CommentLikesIllustration(): JSX.Element {
	return (
		<Wireframe { ...CHOICE }>
			<Comment x={ 50 } y={ 42 } widths={ [ 170, 164, 120 ] } />
			<polygon
				className="jetpack-sharing-likes__wireframe-block"
				points={ starPoints( 81, 87, 5 ) }
			/>
			<rect
				className="jetpack-sharing-likes__wireframe-block"
				x="90"
				y="85.74"
				width="22"
				height="2.52"
				rx="1.26"
			/>
			{ [ 0, 1, 2 ].map( index => (
				<circle
					key={ index }
					className="jetpack-sharing-likes__wireframe-avatar"
					cx={ 124 + index * 9 }
					cy="87"
					r="6"
				/>
			) ) }
			<g opacity="0.55">
				<Comment x={ 76 } y={ 110 } widths={ [ 150, 110 ] } />
			</g>
		</Wireframe>
	);
}

/**
 * A post shared on X, its link preview crediting the site's account.
 *
 * @return Decorative SVG.
 */
export function XCreditIllustration(): JSX.Element {
	return (
		<Wireframe { ...CHOICE }>
			<circle className="jetpack-sharing-likes__wireframe-avatar" cx="62" cy="40" r="10" />
			<Lines x={ 80 } y={ 32 } widths={ [ 60 ] } strong />
			<Lines x={ 80 } y={ 46 } widths={ [ 150 ] } />
			<rect
				className="jetpack-sharing-likes__wireframe-frame"
				x="80"
				y="60"
				width="166"
				height="100"
				rx="6"
			/>
			<rect
				className="jetpack-sharing-likes__wireframe-surface"
				x="81"
				y="61"
				width="164"
				height="50"
				rx="5"
			/>
			<Lines x={ 92 } y={ 122 } widths={ [ 110 ] } />
			<rect
				className="jetpack-sharing-likes__wireframe-block"
				x="92"
				y="138"
				width="58"
				height="12"
				rx="6"
			/>
		</Wireframe>
	);
}
