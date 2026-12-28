import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import save from './components/save';
import v1 from './deprecated/v1/attributes';

import './editor.scss';

const edit = lazyEdit( () => import( './components/edit' ) );

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save,
	deprecated: [ v1 ],
} );
