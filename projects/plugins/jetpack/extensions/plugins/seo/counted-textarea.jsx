import { LinkPreviewModalWithTrigger } from '@automattic/jetpack-publicize/link-preview';
import { __, sprintf } from '@wordpress/i18n';
import { Text, TextareaControl } from '@wordpress/ui';
import MissingDot from './missing-dot';

export const CountedTextArea = ( { suggestedLimit, value, label, onChange } ) => (
	<div className="jetpack-seo-field jetpack-seo-message-box">
		<div className="jetpack-seo-field__header">
			<Text variant="heading-sm" aria-hidden="true">
				{ label }
			</Text>
			{ ! value && <MissingDot isAnnounced /> }
		</div>
		<TextareaControl
			label={ label }
			hideLabelFromVision
			value={ value }
			onValueChange={ onChange }
		/>
		<div className="jetpack-seo-field__footer">
			<Text variant="body-sm" className="jetpack-seo-panel__secondary">
				{ sprintf(
					/* translators: %1$d: number of characters typed. %2$d: suggested character limit. */
					__( '%1$d of %2$d characters', 'jetpack' ),
					value.length,
					suggestedLimit
				) }
			</Text>
			<LinkPreviewModalWithTrigger
				triggerButtonProps={ {
					variant: 'link',
					size: 'default',
					className: 'jetpack-seo-field__preview',
					children: __( 'Preview', 'jetpack' ),
				} }
			/>
		</div>
	</div>
);
