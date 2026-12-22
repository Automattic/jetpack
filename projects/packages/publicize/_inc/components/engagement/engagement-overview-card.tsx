import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Card, Icon, Link, Stack, Text } from '@wordpress/ui';
import { useEngagement, useUpdateEngagement } from './api';
import EngagementLoading from './engagement-loading';
import { FEATURES } from './features';
import { useSaveNotices } from './use-save-notices';
import type { ModuleSlug, ModuleState } from './api';
import type { Feature } from './features';
import type { JSX, ReactNode } from 'react';
import './style.scss';

type Props = {
	onManage: () => void;
};

/**
 * One number with its label.
 *
 * @param props       - Component props.
 * @param props.value - The number.
 * @param props.label - What it counts.
 * @return The tile.
 */
function Stat( { value, label }: { value: ReactNode; label: string } ): JSX.Element {
	return (
		<Stack direction="column" gap="xs" className="jetpack-social-engagement-overview__stat">
			<Text variant="heading-xl">{ value }</Text>
			<Text variant="body-sm">{ label }</Text>
		</Stack>
	);
}

/**
 * A suggestion for a feature that's off: what it brings, and a button to turn it on.
 *
 * @param props          - Component props.
 * @param props.feature  - The feature.
 * @param props.state    - Its module state.
 * @param props.onTurnOn - Turns a feature on.
 * @return The row.
 */
function Suggestion( {
	feature,
	state,
	onTurnOn,
}: {
	feature: Feature;
	state: ModuleState;
	onTurnOn: ( slug: ModuleSlug ) => void;
} ): JSX.Element {
	const onClick = useCallback( () => onTurnOn( feature.slug ), [ onTurnOn, feature.slug ] );

	return (
		<Stack direction="row" gap="md" align="center" render={ <li /> }>
			<Icon
				icon={ feature.icon }
				size={ 24 }
				className="jetpack-social-engagement-overview__icon"
			/>
			<Stack direction="column" gap="xs" className="jetpack-social-engagement-overview__name">
				<Text variant="body-md" className="jetpack-social-engagement-overview__title">
					{ feature.title() }
				</Text>
				<Text variant="body-sm" className="jetpack-social-engagement-overview__pitch">
					{ feature.pitch() }
				</Text>
			</Stack>
			<Button variant="outline" size="compact" disabled={ ! state.available } onClick={ onClick }>
				{ __( 'Turn on', 'jetpack-publicize-pkg' ) }
			</Button>
		</Stack>
	);
}

/**
 * Overview variant: how readers are responding, then what to turn on to hear from more of them.
 *
 * @param props          - Component props.
 * @param props.onManage - Opens the Readers tab.
 * @return The card.
 */
export default function EngagementOverviewCard( { onManage }: Props ): JSX.Element {
	const { data, isError } = useEngagement();
	const { mutate: update } = useUpdateEngagement( useSaveNotices() );
	const onTurnOn = useCallback(
		( slug: ModuleSlug ) => update( { modules: { [ slug ]: true } } ),
		[ update ]
	);

	const suggestions = data
		? FEATURES.filter( feature => ! data.modules[ feature.slug ].active )
		: [];

	return (
		<Card.Root>
			<Card.Header>
				<Stack direction="row" justify="space-between" align="center">
					<Card.Title>{ __( 'How readers respond', 'jetpack-publicize-pkg' ) }</Card.Title>
					<Button variant="minimal" size="compact" onClick={ onManage }>
						{ __( 'Reader settings', 'jetpack-publicize-pkg' ) }
					</Button>
				</Stack>
			</Card.Header>
			<Card.Content>
				{ ! data ? (
					<EngagementLoading isError={ isError } />
				) : (
					<Stack direction="column" gap="2xl">
						<div className="jetpack-social-engagement-overview__stats">
							<Stat
								value={ data.stats.comments_30_days }
								label={ __( 'Comments in the last 30 days', 'jetpack-publicize-pkg' ) }
							/>
							<Stat
								value={
									data.stats.comments_pending > 0 ? (
										<Link href={ data.urls.comments + '?comment_status=moderated' }>
											{ data.stats.comments_pending }
										</Link>
									) : (
										0
									)
								}
								label={ __( 'Comments waiting for your approval', 'jetpack-publicize-pkg' ) }
							/>
						</div>
						{ suggestions.length > 0 ? (
							<Stack direction="column" gap="md">
								<Text variant="heading-sm" render={ <h3 /> }>
									{ __( 'Hear from more of your readers', 'jetpack-publicize-pkg' ) }
								</Text>
								<Stack
									direction="column"
									gap="lg"
									render={ <ul /> }
									className="jetpack-social-engagement-overview__list"
								>
									{ suggestions.map( feature => (
										<Suggestion
											key={ feature.slug }
											feature={ feature }
											state={ data.modules[ feature.slug ] }
											onTurnOn={ onTurnOn }
										/>
									) ) }
								</Stack>
							</Stack>
						) : (
							<Text variant="body-sm">
								{ __(
									'Readers can share, like, and comment on your posts with every tool Jetpack offers.',
									'jetpack-publicize-pkg'
								) }
							</Text>
						) }
					</Stack>
				) }
			</Card.Content>
		</Card.Root>
	);
}
