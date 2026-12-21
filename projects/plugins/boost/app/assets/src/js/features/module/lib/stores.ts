import { useDataSync } from '@automattic/jetpack-react-data-sync-client';
import { useCallback } from 'react';
import { z } from 'zod';
import { MODULES_SAVE_META } from '../../../../../../../_inc/overview/lib/modules-state-bridge';

const modulesStateSchema = z.record(
	z.string().min( 1 ),
	z.object( {
		active: z.boolean(),
		available: z.boolean(),
		// False when the current user may not manage this module (switch it, change its settings or run its setup), such as Page Cache for a sub-site administrator. Missing means true.
		can_manage: z.boolean().optional(),
	} )
);

export const useModulesState = () => {
	return useDataSync( 'jetpack_boost_ds', 'modules_state', modulesStateSchema, {
		mutation: { meta: MODULES_SAVE_META },
	} );
};

export type ModulesState = z.infer< typeof modulesStateSchema >;
export const useSingleModuleState = (
	moduleSlug: string,
	onSuccess?: ( state: boolean ) => void
) => {
	const [ { data }, { mutate } ] = useModulesState();

	const setModuleState = useCallback(
		( state: boolean ) => {
			if ( data?.[ moduleSlug ]?.active === state ) {
				return;
			}

			const newState: ModulesState[ string ] = {
				...data?.[ moduleSlug ],
				available: data?.[ moduleSlug ]?.available ?? false,
				active: state,
			};

			mutate(
				{
					...data,
					[ moduleSlug ]: newState,
				},
				{
					onSuccess: moduleStates => {
						// Run the passed on callbacks after the mutation has been applied
						onSuccess?.( moduleStates[ moduleSlug ].active );
					},
				}
			);
		},
		[ data, moduleSlug, mutate, onSuccess ]
	);

	return [ data?.[ moduleSlug ], setModuleState ] as const;
};
