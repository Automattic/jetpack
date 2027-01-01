import './editor.scss';
import { JetpackEditorPanelLogo } from '@automattic/jetpack-shared-extension-utils/components';
import {
	BlockControls,
	InspectorControls,
	useBlockProps,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { MenuGroup, MenuItem, PanelBody, ToolbarDropdownMenu } from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { arrowDown, Icon, people, check, external } from '@wordpress/icons';
import { VisuallyHidden } from '@wordpress/ui';
import ConnectBanner from '../../shared/components/connect-banner';
import { accessOptions } from '../../shared/memberships/constants';
import { useAccessLevel } from '../../shared/memberships/edit';
import { NewsletterAccessRadioButtons, useSetAccess } from '../../shared/memberships/settings';
import { usePaywallAccess } from '../../shared/memberships/use-paywall-access';
import {
	getAskAdminForPaidText,
	getPaidAccessState,
	getPaidPlanLink,
} from '../../shared/memberships/utils';
import useIsUserConnected from '../../shared/use-is-user-connected';

function PaywallEdit( { clientId } ) {
	const blockProps = useBlockProps();
	const postType = useSelect( select => select( editorStore ).getCurrentPostType(), [] );
	const accessLevel = useAccessLevel( postType );
	const isUserConnected = useIsUserConnected();
	const setAccess = useSetAccess();
	const { enabled, blocked, message } = usePaywallAccess();
	const { getBlock } = useSelect( blockEditorStore );

	useEffect( () => {
		// Reset access level to "everybody" when the paywall block is removed.
		return () => {
			if ( ! enabled && ! getBlock( clientId ) ) {
				setAccess( accessOptions.everybody.key );
			}
		};
	}, [ clientId, getBlock, enabled, setAccess ] );

	const { stripeConnectUrl, hasTierPlans, isLoading } = useSelect( select => {
		const { getNewsletterTierProducts, getConnectUrl, isApiStateLoading } = select(
			'jetpack/membership-products'
		);
		return {
			isLoading: isApiStateLoading(),
			stripeConnectUrl: getConnectUrl(),
			hasTierPlans: getNewsletterTierProducts()?.length !== 0,
		};
	} );

	const paidSetupId = useInstanceId( PaywallEdit, 'jetpack-paywall-paid-setup' );
	const paidPlanLink = getPaidPlanLink( hasTierPlans );
	const { showPaidAsDisabled, showSetupPrompt } = getPaidAccessState( {
		stripeConnectUrl,
		hasTierPlans,
		accessLevel,
		isLoading,
	} );

	useEffect( () => {
		// Change the access level from "everybody" to "subscribers" if the user adds a paywall block to a post.
		if ( ! enabled && accessLevel === accessOptions.everybody.key ) {
			setAccess( accessOptions.subscribers.key );
		}
	}, [ accessLevel, setAccess, enabled ] );

	if ( ! isUserConnected ) {
		return (
			<div { ...blockProps }>
				<ConnectBanner
					block="Paywall"
					explanation={ __(
						'Connect your WordPress.com account to enable a paywall for your site.',
						'jetpack'
					) }
				/>
			</div>
		);
	}

	const getText = key => {
		switch ( key ) {
			case accessOptions.subscribers.key:
				return __( 'Subscriber-only content below', 'jetpack' );
			case accessOptions.paid_subscribers.key:
				return __( 'Paid content below this line', 'jetpack' );
			default:
				return __( 'Paywall', 'jetpack' );
		}
	};

	const getLabel = key => {
		switch ( key ) {
			case accessOptions.paid_subscribers.key:
				return accessOptions.paid_subscribers.label;
			default:
				return accessOptions.subscribers.label;
		}
	};

	const text = message || getText( accessLevel );

	let _accessLevel = accessLevel ?? accessOptions.subscribers.key;
	if ( _accessLevel === accessOptions.everybody.key ) {
		_accessLevel = accessOptions.subscribers.key;
	}

	return (
		<div { ...blockProps }>
			<div className="wp-block-jetpack-paywall-block">
				<span>
					{ text }
					<Icon icon={ arrowDown } size={ 16 } />
				</span>
			</div>
			<BlockControls __experimentalShareWithChildBlocks group="block">
				<ToolbarDropdownMenu
					className="product-management-control-toolbar__dropdown-button"
					icon={ people }
					text={ message ? __( 'Audience', 'jetpack' ) : getLabel( accessLevel ) }
				>
					{ ( { onClose: closeDropdown } ) => (
						<>
							<MenuGroup>
								<MenuItem
									onClick={ () => {
										setAccess( accessOptions.subscribers.key );
										closeDropdown();
									} }
									disabled={ blocked }
									isSelected={ accessLevel === accessOptions.subscribers.key }
									icon={ accessLevel === accessOptions.subscribers.key && check }
									iconPosition="right"
								>
									{ getLabel( accessOptions.subscribers.key ) }
								</MenuItem>
								<MenuItem
									onClick={ () => {
										setAccess( accessOptions.paid_subscribers.key );
										closeDropdown();
									} }
									disabled={ blocked || showPaidAsDisabled }
									aria-describedby={ showSetupPrompt ? paidSetupId : undefined }
									isSelected={ accessLevel === accessOptions.paid_subscribers.key }
									icon={ accessLevel === accessOptions.paid_subscribers.key && check }
									iconPosition="right"
								>
									{ getLabel( accessOptions.paid_subscribers.key ) }
								</MenuItem>
							</MenuGroup>
							{ showSetupPrompt && (
								<MenuGroup>
									{ paidPlanLink ? (
										<MenuItem
											id={ paidSetupId }
											href={ paidPlanLink }
											target="_blank"
											rel="noopener noreferrer"
											icon={ external }
											iconPosition="right"
											onClick={ closeDropdown }
										>
											{ __( 'Turn on paid subscribers', 'jetpack' ) }
											<VisuallyHidden render={ <span /> }>
												{
													/* translators: accessibility text */
													__( '(opens in a new tab)', 'jetpack' )
												}
											</VisuallyHidden>
										</MenuItem>
									) : (
										<p id={ paidSetupId } className="jetpack-paywall__paid-setup-note">
											{ getAskAdminForPaidText() }
										</p>
									) }
								</MenuGroup>
							) }
						</>
					) }
				</ToolbarDropdownMenu>
			</BlockControls>
			<InspectorControls>
				<PanelBody
					className="jetpack-subscribe-newsletters-panel"
					title={ __( 'Content access', 'jetpack' ) }
					icon={ <JetpackEditorPanelLogo /> }
					initialOpen={ true }
				>
					<NewsletterAccessRadioButtons
						accessLevel={ _accessLevel }
						stripeConnectUrl={ stripeConnectUrl }
						hasTierPlans={ hasTierPlans }
						postHasPaywallBlock={ true }
						// The block card above this panel already explains the paywall, so the
						// notice would only repeat the heading it sits under.
						explainPaywallConstraint={ false }
					/>
				</PanelBody>
			</InspectorControls>
		</div>
	);
}

export default PaywallEdit;
