import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import save from './save'; // TODO: Replace
import transforms from './transforms';
import variations from './variations';

import './editor.scss';

const edit = lazyEdit( () => import( './edit' ) );

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save,
	transforms: transforms( metadata.name ),
	variations,
} );
