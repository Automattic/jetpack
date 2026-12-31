import { store as blockEditorStore } from '@wordpress/block-editor';
import { useRegistry, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as productsStore } from '../../store/membership-products';
import {
	MANUAL_ACCESS,
	META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS as ACCESS,
	META_NAME_FOR_POST_TIER_ID_SETTINGS as TIER,
} from './constants';

function getPaywallAccess( select ) {
	const editor = select( editorStore );
	const post = editor.getCurrentPost?.();
	const saved = post?.jetpack_newsletter_access;
	if ( ! saved ) {
		return { enabled: false };
	}

	const edits = editor.getPostEdits();
	const meta = editor.getEditedPostAttribute( 'meta' );
	// The first autosave updates status but keeps the original categories and REST field.
	const useDefault = saved.default_category && ! post.categories?.length && ! edits.categories;
	const key =
		edits.categories || edits.tags || useDefault
			? JSON.stringify( {
					id: post.id,
					categories: useDefault
						? [ saved.default_category ]
						: ( edits.categories ?? post.categories ?? [] ),
					tags: edits.tags ?? post.tags ?? [],
				} )
			: null;
	const preview = select( productsStore ).getAccessPreview();
	const pending = !! key && ( preview?.key !== key || preview.pending );
	const rule = key ? ! pending && preview.rule : saved.rule;
	const manual = !! meta?.[ MANUAL_ACCESS ];
	const choice = meta?.[ ACCESS ] || 'everybody';
	const inherited = ! manual && !! rule;
	const conflict = inherited && rule.conflict;
	const error = ( key && ! pending && preview.error ) || ( rule?.conflict && ! rule.id );
	const hasBlock = select( blockEditorStore ).getBlocksByName( 'jetpack/paywall' ).length > 0;
	let level = saved.effective.access_level;
	let tier = saved.effective.tier_id;
	if ( key || edits.meta || edits.content !== undefined || edits.blocks ) {
		level = inherited ? rule.access : choice;
		tier = inherited ? rule.tier_id : meta?.[ TIER ];
	}
	if ( level === 'everybody' && hasBlock ) {
		level = 'subscribers';
	}
	let message;
	if ( pending ) {
		message = __( 'Checking paywall rules…', 'jetpack' );
	} else if ( error ) {
		message = __( 'Could not load paywall rules.', 'jetpack' );
	} else if ( conflict ) {
		message = __(
			'Only people who can edit this post can read it because the rules use different currencies.',
			'jetpack'
		);
	}
	return {
		enabled: true,
		key,
		rule,
		inherited,
		level,
		tier,
		choice,
		message: manual ? null : message,
		previewMessage: message,
		blocked: !! ( pending || error ),
		error,
		canManage: saved.can_manage,
	};
}

export function usePaywallAccess() {
	const registry = useRegistry();
	const access = useSelect( getPaywallAccess, [] );
	const { key } = access;
	useEffect( () => {
		if ( ! key ) {
			return;
		}
		const timer = setTimeout( () => registry.dispatch( productsStore ).previewAccess( key ), 200 );
		return () => clearTimeout( timer );
	}, [ registry, key ] );
	const retry = () => {
		if ( key ) {
			registry.dispatch( productsStore ).previewAccess( key, true );
		} else {
			const editor = registry.select( editorStore );
			registry
				.dispatch( 'core' )
				.invalidateResolution( 'getEntityRecord', [
					'postType',
					'post',
					editor.getCurrentPostId(),
				] );
		}
	};
	return { ...access, retry };
}
