import { __, _n, sprintf } from '@wordpress/i18n';
import { Card, Skeleton, Stack, Text } from '@wordpress/ui';
import { useVideoStats, VIDEO_STATS_DAYS } from '../../hooks/use-video-stats';
import { formatWatchTime } from '../../utils/format';
import FetchErrorNotice from '../fetch-error-notice';
import type { ReactElement } from 'react';

type Props = {
	videoId: string;
};

const NUMBER_FORMATTER = new Intl.NumberFormat();

/**
 * How this video did over the last 30 days: the same three metrics the Stats
 * tab shows for the whole site.
 *
 * @param props         - Component props.
 * @param props.videoId - Attachment ID of the video.
 * @return The card element.
 */
export default function VideoStatsCard( { videoId }: Props ): ReactElement {
	const { data, error, refetch } = useVideoStats( videoId );

	const items = [
		{
			label: __( 'Views', 'jetpack-videopress-pkg' ),
			value: data && NUMBER_FORMATTER.format( data.views ),
		},
		{
			label: __( 'Impressions', 'jetpack-videopress-pkg' ),
			value: data && NUMBER_FORMATTER.format( data.impressions ),
		},
		{
			label: __( 'Watch time', 'jetpack-videopress-pkg' ),
			value: data && formatWatchTime( data.watchTimeSeconds ),
		},
	];

	return (
		<Card.Root>
			<Card.Header>
				<Stack direction="row" gap="sm" align="center" justify="space-between">
					<Card.Title>{ __( 'Stats', 'jetpack-videopress-pkg' ) }</Card.Title>
					<Text className="vp-video-details__summary">
						{ sprintf(
							/* translators: %d: number of days the stats cover. */
							_n( 'Last %d day', 'Last %d days', VIDEO_STATS_DAYS, 'jetpack-videopress-pkg' ),
							VIDEO_STATS_DAYS
						) }
					</Text>
				</Stack>
			</Card.Header>
			<Card.Content>
				{ error && ! data ? (
					<FetchErrorNotice
						message={ __( 'Couldn’t load the stats for this video.', 'jetpack-videopress-pkg' ) }
						error={ error }
						onRetry={ () => void refetch() }
					/>
				) : (
					<dl className="vp-video-stats" aria-busy={ ! data }>
						{ items.map( ( { label, value } ) => (
							<div key={ label } className="vp-video-stats__item">
								<Text variant="body-sm" render={ <dt /> }>
									{ label }
								</Text>
								<Text variant="heading-xl" className="vp-video-stats__value" render={ <dd /> }>
									{ value ?? <Skeleton className="vp-video-stats__loading" /> }
								</Text>
							</div>
						) ) }
					</dl>
				) }
			</Card.Content>
		</Card.Root>
	);
}
