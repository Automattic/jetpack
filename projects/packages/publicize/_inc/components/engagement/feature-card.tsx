import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Badge, Card, Stack, SwitchControl } from '@wordpress/ui';
import { HeadedWithIllustration } from '../../../../sharing-likes/src/settings-app/components/with-illustration';
import type { ModuleSlug, ModuleState } from './api';
import type { Feature } from './features';
import type { JSX, ReactNode } from 'react';

type Props = {
	feature: Feature;
	state?: ModuleState;
	onToggle: ( slug: ModuleSlug, on: boolean ) => void;
	illustration?: ReactNode;
	children?: ReactNode;
};

/**
 * One engagement feature: its on/off switch, and its options while it is on.
 *
 * @param props              - Component props.
 * @param props.feature      - The feature.
 * @param props.state        - Its module state.
 * @param props.onToggle     - Switches a feature on or off.
 * @param props.illustration - A picture of what readers see, beside the switch.
 * @param props.children     - Options, shown only while the feature is on.
 * @return The card.
 */
export default function FeatureCard( {
	feature,
	state,
	onToggle,
	illustration,
	children,
}: Props ): JSX.Element {
	const unavailable = state ? ! state.available : false;
	const onCheckedChange = useCallback(
		( on: boolean ) => onToggle( feature.slug, on ),
		[ onToggle, feature.slug ]
	);

	const toggle = (
		<SwitchControl
			label={ feature.switchLabel() }
			description={ feature.description() }
			checked={ Boolean( state?.active ) }
			disabled={ unavailable }
			onCheckedChange={ onCheckedChange }
		/>
	);

	const badge = unavailable && (
		<Badge intent="informational">
			{ __( 'Needs a WordPress.com connection', 'jetpack-publicize-pkg' ) }
		</Badge>
	);

	return (
		<Card.Root>
			<Card.Content>
				<Stack direction="column" gap="xl">
					<HeadedWithIllustration
						title={ feature.title() }
						heading={ badge }
						illustration={ illustration }
					>
						{ toggle }
					</HeadedWithIllustration>
					{ state?.active && children ? (
						<div className="jetpack-social-engagement__options">{ children }</div>
					) : null }
				</Stack>
			</Card.Content>
		</Card.Root>
	);
}
