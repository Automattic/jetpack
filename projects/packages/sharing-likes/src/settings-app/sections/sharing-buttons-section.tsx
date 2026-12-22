import { useMemo } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { AdvancedOptions } from '../components/advanced-options';
import { AutoSaveFields } from '../components/auto-save-fields';
import { radioCardEdit } from '../components/card-controls';
import { ToggleEdit } from '../components/controls';
import { ButtonStyleIllustration } from '../components/feature-illustrations';
import { FeatureVariant } from '../components/feature-variant';
import { PlacementSummary } from '../components/placement-summary';
import { SectionCard, SettingGroup } from '../components/section-card';
import { ToggleHeader, useSectionToggle } from '../components/section-toggle';
import { TextSetting } from '../components/text-setting';
import { useServices, useSettings, useStatus } from '../data/queries';
import { ServicesManager } from '../services/services-manager';
import { configures, type Settings } from '../types';
import type { Field } from '@wordpress/dataviews';
import type { JSX } from 'react';

/**
 * The button style select.
 *
 * @return Field.
 */
function buttonStyleField(): Field< Settings > {
	return {
		id: 'button_style',
		label: __( 'Button style', 'jetpack-sharing-likes' ),
		type: 'text',
		elements: [
			{ value: 'icon-text', label: __( 'Icon + text', 'jetpack-sharing-likes' ) },
			{ value: 'icon', label: __( 'Icon only', 'jetpack-sharing-likes' ) },
			{ value: 'text', label: __( 'Text only', 'jetpack-sharing-likes' ) },
			{ value: 'official', label: __( 'Official buttons', 'jetpack-sharing-likes' ) },
		],
		Edit: radioCardEdit( style => <ButtonStyleIllustration style={ style } /> ),
	};
}

/**
 * The "Disable CSS and JS" toggle. Only offered while this section configures.
 *
 * @return Field.
 */
function disableResourcesField(): Field< Settings > {
	return {
		id: 'disable_resources',
		label: __( 'Don’t load the button styles and scripts', 'jetpack-sharing-likes' ),
		description: __(
			'Only for themes that already include them. Without them, the buttons stop working.',
			'jetpack-sharing-likes'
		),
		type: 'boolean',
		Edit: ToggleEdit,
	};
}

/**
 * The options, while the section configures.
 *
 * @return Options.
 */
function SharingOptions(): JSX.Element {
	const services = useServices( true );
	const settings = useSettings();
	const hasServices =
		!! services.data && services.data.visible.length + services.data.hidden.length > 0;
	const styleFields = useMemo( () => [ buttonStyleField() ], [] );
	const resourceFields = useMemo( () => [ disableResourcesField() ], [] );

	return (
		<>
			{ hasServices && <PlacementSummary feature="sharing" /> }
			<SettingGroup>
				<ServicesManager />
			</SettingGroup>
			<AutoSaveFields fields={ styleFields } />
			<TextSetting
				settingKey="sharing_label"
				label={ __( 'Text above the buttons', 'jetpack-sharing-likes' ) }
			/>
			{ !! settings && 'disable_resources' in settings && (
				<AdvancedOptions>
					<AutoSaveFields fields={ resourceFields } />
				</AdvancedOptions>
			) }
		</>
	);
}

/**
 * Sharing buttons.
 *
 * @return Section, or null before status is known.
 */
export function SharingButtonsSection(): JSX.Element | null {
	const status = useStatus();
	const toggle = useSectionToggle( 'sharing' );
	if ( ! status ) {
		return null;
	}

	const state = status.sharing.state;
	const title = _x( 'Sharing buttons', 'Settings header', 'jetpack-sharing-likes' );
	const description = __(
		'Readers share your posts in one click, bringing their friends to your site.',
		'jetpack-sharing-likes'
	);

	if ( toggle ) {
		return (
			<SectionCard>
				<ToggleHeader
					title={ title }
					label={ __( 'Show sharing buttons on your posts', 'jetpack-sharing-likes' ) }
					description={ description }
					toggle={ toggle }
					illustration={ <ButtonStyleIllustration style="icon-text" /> }
				/>
				{ /* Until status catches up with the switch, it still reads off. */ }
				{ toggle.checked && state !== 'off' && (
					<FeatureVariant feature="sharing" state={ state }>
						{ configures( state ) && <SharingOptions /> }
					</FeatureVariant>
				) }
			</SectionCard>
		);
	}

	return (
		<SectionCard title={ title } description={ description }>
			<FeatureVariant feature="sharing" state={ state }>
				{ configures( state ) && <SharingOptions /> }
			</FeatureVariant>
		</SectionCard>
	);
}
