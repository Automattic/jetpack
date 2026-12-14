import getDismissalCookies from '../utils/get-dismissal-cookies';
import { QUERY_RED_BUBBLE_ALERTS_KEY, REST_API_RED_BUBBLE_ALERTS } from './constants';
import useSimpleQuery from './use-simple-query';

// One shared object: a fresh `{}` each render would re-run effects that depend on the alerts.
const NO_ALERTS = {} as RedBubbleAlerts;

const useRedBubbleQuery = () => {
	const dismissalCookies = getDismissalCookies();

	const {
		data = NO_ALERTS,
		isLoading,
		isError,
		refetch,
	} = useSimpleQuery< RedBubbleAlerts >( {
		name: QUERY_RED_BUBBLE_ALERTS_KEY,
		query: {
			path: REST_API_RED_BUBBLE_ALERTS,
			method: 'POST',
			data: { dismissal_cookies: dismissalCookies },
		},
	} );

	return {
		data,
		isLoading,
		isError,
		refetch,
	};
};

export default useRedBubbleQuery;
