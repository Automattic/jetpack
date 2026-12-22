import { useEffect, useRef } from 'react';
import { CRITICAL_CSS_STATUS_ID } from '../critical-css-meta/modern-critical-css-status';
import { useLocalCriticalCssGeneratorStatus } from '../critical-css-context/critical-css-context-provider';
import {
	useCriticalCssState,
	useRegenerateCriticalCssAction,
} from '../lib/stores/critical-css-state';
import { useRegenerationReason } from '../lib/stores/suggest-regenerate';
import { RegenerateCriticalCssSuggestion } from '../regenerate-critical-css-suggestion/regenerate-critical-css-suggestion';
import { useSingleModuleState } from '$features/module/lib/stores';
import { adjustMenuBadge } from '$lib/utils/adjust-menu-badge';
import { recordBoostEvent } from '$lib/utils/analytics';

/**
 * Explains, at the top of the page, the admin menu badge shown when Critical CSS needs regenerating.
 */
export default function RegenerateTopNotice() {
	const [ criticalCss ] = useSingleModuleState( 'critical_css' );
	const [ { data: reason } ] = useRegenerationReason();
	const [ cssState ] = useCriticalCssState();
	const { isGenerating } = useLocalCriticalCssGeneratorStatus();
	const regenerateAction = useRegenerateCriticalCssAction();
	const isPending = cssState.status === 'pending';

	// The same check the server makes before it counts this in the menu badge.
	const needsRegeneration = Boolean( criticalCss?.active && criticalCss.available && reason );

	const wasCounted = useRef( needsRegeneration );
	useEffect( () => {
		if ( wasCounted.current !== needsRegeneration ) {
			wasCounted.current = needsRegeneration;
			adjustMenuBadge( needsRegeneration ? 1 : -1 );
		}
	}, [ needsRegeneration ] );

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
		recordBoostEvent( 'critical_css_regenerate_clicked', {} );
		regenerateAction.mutate();
	};

	return (
		<RegenerateCriticalCssSuggestion regenerateReason={ reason } onRegenerate={ regenerate } />
	);
}
