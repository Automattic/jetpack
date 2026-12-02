/**
 * Internal dependencies
 */
import { aiCompanyHeaderSlots } from './ai-company-header-slots';
import { useAiCompanySummary } from './use-ai-company-summary';
import type { AiCompanySummary } from './use-ai-company-summary';
import type { ReportPageAdapter } from '../../../components';

/**
 * The AI company page: the company's name and bots, from the AI companies report over the edge history.
 */
export const aiCompanyAdapter: ReportPageAdapter< AiCompanySummary > = {
	useSummary: useAiCompanySummary,
	headerSlots: aiCompanyHeaderSlots,
};
