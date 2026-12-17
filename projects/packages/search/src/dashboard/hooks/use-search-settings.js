import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback } from 'react';
import { canShowAiAnswers } from 'components/experience-selector/constants';
import { STORE_ID } from 'store';

/**
 * Provides AI Answers settings and the active search experience from the store,
 * along with a dispatcher for updating them.
 *
 * @return {{ isAiAnswersEnabled: boolean, activeExperience: string, canShowAiAnswers: boolean, isSearchBlocksEnabled: boolean, isAiMasterEnabled: boolean, isAiAnswersSaved: boolean, setAiAnswersEnabled: Function }} Settings state and updater.
 */
export default function useSearchSettings() {
	const isAiAnswersEnabled = useSelect( select => select( STORE_ID ).isAiAnswersEnabled(), [] );
	const activeExperience = useSelect( select => select( STORE_ID ).getActiveExperience(), [] );
	const isSearchBlocksEnabled = useSelect(
		select => select( STORE_ID ).isSearchBlocksEnabled(),
		[]
	);
	const isBlockOverlayEnabled = useSelect(
		select => select( STORE_ID ).isBlockOverlayEnabled(),
		[]
	);

	const isAiMasterEnabled = useSelect( select => select( STORE_ID ).isAiMasterEnabled(), [] );
	const isAiAnswersSaved = useSelect( select => select( STORE_ID ).isAiAnswersSaved(), [] );

	const { updateJetpackSettings } = useDispatch( STORE_ID );

	const setAiAnswersEnabled = useCallback(
		value => updateJetpackSettings( { ai_answers_enabled: value } ),
		[ updateJetpackSettings ]
	);

	return {
		isAiAnswersEnabled,
		activeExperience,
		canShowAiAnswers: canShowAiAnswers( activeExperience, {
			isSearchBlocksEnabled,
			isBlockOverlayEnabled,
		} ),
		isSearchBlocksEnabled,
		isAiMasterEnabled,
		isAiAnswersSaved,
		setAiAnswersEnabled,
	};
}
