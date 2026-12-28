import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import save from './save';
import variations from './variations';
import {
	name as whatsAppButtonBlockName,
	settings as whatsAppButtonBlockSettings,
} from './whatsapp-button';

const edit = lazyEdit( () => import( './edit' ) );

registerJetpackBlockFromMetadata(
	metadata,
	{
		edit,
		save,
		variations,
	},
	[
		{
			name: whatsAppButtonBlockName,
			settings: whatsAppButtonBlockSettings,
		},
	]
);
