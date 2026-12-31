import { useMutation } from '@tanstack/react-query';
import { launchSite } from '../launch-site';

const useLaunchSiteMutation = ( blogId: number, onSuccess: () => void ) => {
	return useMutation( {
		mutationFn: () => launchSite( blogId ),
		onSuccess,
	} );
};

export default useLaunchSiteMutation;
