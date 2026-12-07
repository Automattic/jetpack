import { Icon } from '@wordpress/ui';
import clsx from 'clsx';
import { useRef } from 'react';
import { getAgentLogoUrl, getConnectAgents, getConnectPageUrl } from './connect-agents';
import { plus } from './icons';
import type { JSX, MouseEvent } from 'react';
import './style.scss';

const PEAK_GROWTH = 0.28;
const SPREAD_PX = 30;

type AgentLogoRowProps = {
	onAgentClick?: ( agentKey: string ) => void;
};

/**
 * Which edge the tooltip hangs from, so it stays inside a narrow sidebar.
 *
 * @param {number} index - The logo's position.
 * @param {number} count - How many logos there are.
 * @return {string} A tooltip modifier class.
 */
function getTipAlignment( index: number, count: number ): string {
	if ( index < 2 ) {
		return 'jetpack-ai-agent-logos__tip--start';
	}
	return index >= count - 2 ? 'jetpack-ai-agent-logos__tip--end' : '';
}

/**
 * The agents a site can connect, as overlapping logos that grow under the cursor.
 *
 * @param {AgentLogoRowProps} props - Component props.
 * @return {JSX.Element} The logo row.
 */
export default function AgentLogoRow( { onAgentClick }: AgentLogoRowProps ): JSX.Element {
	const rowRef = useRef< HTMLUListElement >( null );
	const agents = getConnectAgents();

	const magnify = ( event: MouseEvent ) => {
		const row = rowRef.current;
		if ( ! row || window.matchMedia?.( '(prefers-reduced-motion: reduce)' ).matches ) {
			return;
		}

		row.classList.add( 'is-following' );
		row.querySelectorAll< HTMLElement >( '.jetpack-ai-agent-logos__link' ).forEach( link => {
			const { left, width } = link.getBoundingClientRect();
			const distance = event.clientX - ( left + width / 2 );
			const closeness = Math.exp( -( distance * distance ) / ( 2 * SPREAD_PX * SPREAD_PX ) );

			link.style.setProperty( '--jetpack-ai-logo-scale', String( 1 + PEAK_GROWTH * closeness ) );
			link.style.setProperty( '--jetpack-ai-logo-shadow', String( 0.18 * closeness ) );
			link.style.zIndex = String( 10 + Math.round( closeness * 100 ) );
		} );
	};

	const settle = () => {
		const row = rowRef.current;
		row?.classList.remove( 'is-following' );
		row?.querySelectorAll< HTMLElement >( '.jetpack-ai-agent-logos__link' ).forEach( link => {
			link.style.removeProperty( '--jetpack-ai-logo-scale' );
			link.style.removeProperty( '--jetpack-ai-logo-shadow' );
			link.style.zIndex = '';
		} );
	};

	return (
		<ul
			ref={ rowRef }
			className="jetpack-ai-agent-logos"
			onMouseMove={ magnify }
			onMouseLeave={ settle }
		>
			{ agents.map( ( agent, index ) => (
				<li key={ agent.key } className="jetpack-ai-agent-logos__item">
					<a
						className="jetpack-ai-agent-logos__link"
						href={ getConnectPageUrl( agent.key ) }
						target="_blank"
						rel="noreferrer"
						aria-label={ `${ agent.name }. ${ agent.hint }` }
						onClick={ () => onAgentClick?.( agent.key ) }
					>
						<span className="jetpack-ai-agent-logos__logo">
							{ agent.logo ? (
								<img src={ getAgentLogoUrl( agent.logo ) } alt="" />
							) : (
								<Icon icon={ plus } size={ 16 } />
							) }
						</span>
						<span
							className={ clsx(
								'jetpack-ai-agent-logos__tip',
								getTipAlignment( index, agents.length )
							) }
							aria-hidden="true"
						>
							<strong>{ agent.name }</strong>
							<span>{ agent.hint }</span>
						</span>
					</a>
				</li>
			) ) }
		</ul>
	);
}
