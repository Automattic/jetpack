import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { Icon } from '@wordpress/ui';
import clsx from 'clsx';
import { useRef } from 'react';
import { getAgentLogoUrl, getConnectAgents } from './connect-agents';
import { plus } from './icons';
import { copyText } from './use-send-to-agent';
import type { ConnectAgent } from './connect-agents';
import type { JSX, MouseEvent } from 'react';
import './style.scss';

const PEAK_GROWTH = 0.28;
const SPREAD_PX = 30;
// One id, so copying from a second logo replaces the first one's snackbar.
const NOTICE_ID = 'jetpack-ai-agent-connect';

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
	const { createSuccessNotice, createErrorNotice } = useDispatch( noticesStore );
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

	const copy = ( agent: ConnectAgent ) => {
		onAgentClick?.( agent.key );
		copyText( agent.copy.text ).then( copied =>
			copied
				? createSuccessNotice( agent.copy.notice, { type: 'snackbar', id: NOTICE_ID } )
				: createErrorNotice( __( 'Couldn’t copy. Try “See all options”.', 'jetpack' ), {
						type: 'snackbar',
						id: NOTICE_ID,
					} )
		);
	};

	return (
		<ul
			ref={ rowRef }
			className="jetpack-ai-agent-logos"
			onMouseMove={ magnify }
			onMouseLeave={ settle }
		>
			{ agents.map( ( agent, index ) => {
				const content = (
					<>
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
					</>
				);
				const label = `${ agent.name }. ${ agent.hint }`;

				return (
					<li key={ agent.key } className="jetpack-ai-agent-logos__item">
						{ agent.copy ? (
							<button
								type="button"
								className="jetpack-ai-agent-logos__link"
								aria-label={ label }
								onClick={ () => copy( agent ) }
							>
								{ content }
							</button>
						) : (
							<a
								className="jetpack-ai-agent-logos__link"
								href={ agent.href }
								target="_blank"
								rel="noreferrer"
								aria-label={ label }
								onClick={ () => onAgentClick?.( agent.key ) }
							>
								{ content }
							</a>
						) }
					</li>
				);
			} ) }
		</ul>
	);
}
