import { useDispatch, useSelect } from '@wordpress/data';
import AiAnswersTab from 'components/ai-answers-tab';
import AiFeaturesNote from 'components/ai-features-note';
import ReaderChatControl from 'components/reader-chat-control';
import { STORE_ID } from 'store';
import './style.scss';

/**
 * AI tab: AI Answers and Site Chat settings, with one billing note below them.
 *
 * @param {object}  props               - Component properties.
 * @param {boolean} props.isPageLoading - Whether plan and settings are still loading.
 * @return {import('react').ReactElement} AiFeaturesTab component.
 */
export default function AiFeaturesTab( { isPageLoading } ) {
	const isReaderChatAvailable = useSelect(
		select => select( STORE_ID ).isReaderChatAvailable(),
		[]
	);
	const supportsSearch = useSelect( select => select( STORE_ID ).supportsSearch(), [] );
	const isReaderChatEnabled = useSelect( select => select( STORE_ID ).isReaderChatEnabled(), [] );
	const isOverLimit = useSelect( select => select( STORE_ID ).isOverLimit(), [] );
	const isSaving = useSelect( select => select( STORE_ID ).isUpdatingJetpackSettings(), [] );
	const guidelinesUrl = useSelect( select => select( STORE_ID ).getReaderChatGuidelinesUrl(), [] );
	const updateOptions = useDispatch( STORE_ID ).updateJetpackSettings;

	const showSiteChat = isReaderChatAvailable && supportsSearch && ! isPageLoading;

	return (
		<div className="jp-search-ai-features-tab">
			<AiAnswersTab />
			{ showSiteChat && (
				<div className="jp-search-dashboard-wrap">
					<div className="jp-search-dashboard-row">
						<div className="jp-search-settings-card lg-col-span-12 md-col-span-8 sm-col-span-4">
							<ReaderChatControl
								isEnabled={ isReaderChatEnabled }
								isSaving={ isSaving || ( isOverLimit && ! isReaderChatEnabled ) }
								guidelinesUrl={ guidelinesUrl }
								updateOptions={ updateOptions }
							/>
						</div>
					</div>
				</div>
			) }
			{ ! isPageLoading && (
				<div className="jp-search-ai-features-tab__note jp-search-dashboard-wrap">
					<div className="jp-search-dashboard-row">
						<div className="lg-col-span-12 md-col-span-8 sm-col-span-4">
							<AiFeaturesNote feature={ showSiteChat ? 'both-billing' : 'ai-answers-billing' } />
						</div>
					</div>
				</div>
			) }
		</div>
	);
}
