import { useEffect, useRef } from 'react';
import { CRITICAL_CSS_STATUS_ID } from '../critical-css-meta/modern-critical-css-status';
import { useLocalCriticalCssGeneratorStatus } from '../critical-css-context/critical-css-context-provider';
import {
	useCriticalCssState,
	useRegenerateCriticalCssAction,
} from '../lib/stores/critical-css-state';
import { useRegenerationReason } from '../lib/stores/suggest-regenerate';
import { useMenuBadge } from '../lib/use-menu-badge';
import { RegenerateCriticalCssSuggestion } from '../regenerate-critical-css-suggestion/regenerate-critical-css-suggestion';
import { useSingleModuleState } from '$features/module/lib/stores';
import { recordBoostEvent } from '$lib/utils/analytics';

/**
 * Explains, at the top of the page, the admin menu badge shown when Critical CSS needs regenerating.
 *
 * @param props              - Component props.
 * @param props.onRegenerate - Called on Regenerate, to reveal the card that shows the progress.
 */
export default function RegenerateTopNotice( { onRegenerate }: { onRegenerate?: () => void } ) {
	const [ criticalCss ] = useSingleModuleState( 'critical_css' );
	const [ { data: reason } ] = useRegenerationReason();
	const [ cssState ] = useCriticalCssState();
	const { isGenerating } = useLocalCriticalCssGeneratorStatus();
	const regenerateAction = useRegenerateCriticalCssAction();
	const isPending = cssState.status === 'pending';

	// The same check the server makes before it counts this in the menu badge.
	const needsRegeneration = Boolean( criticalCss?.active && criticalCss.available && reason );

	useMenuBadge( needsRegeneration );

	// Generation runs in this tab, so show its progress and its "don't leave this page" message.
	const startedHere = useRef( false );
	useEffect( () => {
		if ( isPending && startedHere.current ) {
			startedHere.current = false;
			const status = document.getElementById( CRITICAL_CSS_STATUS_ID );
			status?.scrollIntoView( { block: 'center' } );
			status?.focus( { preventScroll: true } );
		}
	}, [ isPending ] );

	if ( ! needsRegeneration || isPending || isGenerating ) {
		return null;
	}

	const regenerate = () => {
		startedHere.current = true;
		onRegenerate?.();
		recordBoostEvent( 'critical_css_regenerate_clicked', {} );
		regenerateAction.mutate();
	};

	return (
		<RegenerateCriticalCssSuggestion regenerateReason={ reason } onRegenerate={ regenerate } />
	);
}
