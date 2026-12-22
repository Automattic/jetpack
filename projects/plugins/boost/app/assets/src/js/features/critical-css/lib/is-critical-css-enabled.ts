import type { ModulesState } from '../../module/lib/stores';

export const isCriticalCssEnabled = ( modulesState: ModulesState | undefined ) => {
	return ( modulesState?.cloud_css?.active || modulesState?.critical_css?.active ) ?? false;
};
