import { AiEditorPage } from '../../src/features/wpcom-agent-teaser/js/ai-editor-page.tsx';
import './style.scss';

// The wp-build route entry; state comes from PHP, so there is no provider to mount.
const Stage = () => {
	return <AiEditorPage />;
};

export { Stage as stage };
