import { LinkPreviewModalWithTrigger } from '@automattic/jetpack-publicize/link-preview';
import { TextareaControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import MissingDot from './missing-dot';

export const CountedTextArea = ( { suggestedLimit, value, label, ...inputProps } ) => (
	<div className="jetpack-seo-field jetpack-seo-message-box">
		<div className="jetpack-seo-field__header">
			<span className="jetpack-seo-field__label" aria-hidden="true">
				{ label }
			</span>
			{ ! value && <MissingDot isAnnounced /> }
		</div>
		<TextareaControl
			__nextHasNoMarginBottom={ true }
			label={ label }
			hideLabelFromVision
			value={ value }
			{ ...inputProps }
		/>
		<div className="jetpack-seo-field__footer">
			<span>
				{ sprintf(
					/* translators: %1$d: number of characters typed. %2$d: suggested character limit. */
					__( '%1$d of %2$d characters', 'jetpack' ),
					value.length,
					suggestedLimit
				) }
			</span>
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
