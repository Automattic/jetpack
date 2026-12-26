import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import {
	name as blogRollItemBlockName,
	settings as blogRollItemBlockSettings,
} from './blogroll-item';
import save from './save';

import './editor.scss';

const edit = lazyEdit( () => import( './edit' ) );

registerJetpackBlockFromMetadata(
	metadata,
	{
		edit,
		save,
	},
	[
		{
			name: blogRollItemBlockName,
			settings: blogRollItemBlockSettings,
		},
	]
);
