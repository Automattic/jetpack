import defaultSettings from '../shared/settings/index.js';
import save from './save.jsx';
import { normalizeStep } from './utils.js';

export default [
	{
		apiVersion: 3,
		attributes: {
			...defaultSettings.attributes,
			min: { type: 'number', default: 0 },
			max: { type: 'number', default: 100 },
			default: { type: 'number', default: 0 },
			step: { type: 'string' },
			minLabel: { type: 'string', default: '' },
			maxLabel: { type: 'string', default: '' },
		},
		supports: { ...defaultSettings.supports, interactivity: true },
		isEligible: ( { step } ) => typeof step === 'string',
		migrate: attributes => ( { ...attributes, step: normalizeStep( attributes.step ) } ),
		save,
	},
];
