import type { LocaleData } from '@wordpress/i18n';

export type Details = {
	author: string;
	email: string;
	url: string;
};

export type ConnectUrl = {
	url: string;
	expires: number;
	challenge: string;
};

export type Passport = {
	name: string;
	avatar: string;
};

export type CheckpointResult =
	| ( Passport & { code: string; subscribedBlog: boolean } )
	| { error: string }
	| { cancelled: true };

/**
 * Who is commenting. A popup sign-in's `code` is set until the comment posts and
 * the passport takes over; a guest's details are in `details`.
 */
export type Commenter =
	| { kind: 'user'; name: string }
	| ( Passport & { kind: 'wordpress'; code: string | null } )
	| { kind: 'guest' }
	| { kind: 'unknown' };

export type IdentitySettings = {
	blogId: number;
	canSignIn: boolean;
	connect: ConnectUrl | null;
	connectUrl: string;
	emailUrl: string;
	origin: string;
	codeField: string;
	passportField: string;
	displayCookie: string;
	cookieHash: string;
	cookiePath: string;
	cookieDomain: string;
	defaultAvatar: string;
	logoutUrl: string;
	logoutAction: string;
};

/** The editor's accessible names, translated in PHP, and the embed preview route: empty where embeds are off. */
export type EditorLabels = {
	blockTools: string;
	addBlock: string;
	embedUrl: string;
	images: boolean;
	imageError: string;
};

/** A subscribe checkbox the host draws itself, posted under the host's own field name. */
export type Subscription = {
	name: string;
	label: string;
	checked: boolean;
};

export type FormSettings = {
	postId: number;
	loginUrl: string;
	logoutUrl: string;
	submit: {
		id: string;
		name: string;
		class: string;
		wrapClass: string;
		label: string;
	};
	subscriptions: Subscription[];
};

export type Strings = {
	reply: string;
	commentLabel: string;
	replyLabel: string;
	placeholder: string;
	replyPlaceholder: string;
	name: string;
	email: string;
	emailHint: string;
	emailHasAccount: string;
	website: string;
	intro: string;
	continueAsGuest: string;
	postWithoutSaving: string;
	save: string;
	saveDetails: string;
	close: string;
	manageSubscriptions: string;
	mustLogIn: string;
	logIn: string;
	logInWithWordPress: string;
	logOut: string;
	change: string;
	editProfile: string;
	addYourName: string;
	cancel: string;
	signInFailed: string;
	tooLong: string;
	signInRateLimited: string;
	subscribePromptTitle: string;
	subscribePromptText: string;
	subscribePromptEmail: string;
	subscribePromptEmailNeeded: string;
	subscribePromptSubscribe: string;
	subscribePromptDecline: string;
	subscribePromptWorking: string;
	subscribePromptCheckInbox: string;
	subscribePromptSubscribed: string;
	subscribePromptFailed: string;
	subscribePromptClose: string;
};

/** How the box after a posted comment may send a yes, and what the answers mean. */
export type SubscribePrompt = {
	knock?: { fields: Record< string, string > };
	form?: { action: string; fields: Record< string, string > };
	api?: { siteId: number };
	resultParam: string;
	results: Record< string, 'check_inbox' | 'subscribed' >;
};

/** What build/editor-loader.js hands a host that is not the comment form. */
export type EditorLoader = {
	/**
	 * Fetch the editor. `locale` is core's translations of its strings, set before the chunk
	 * loads; `assetsUrl` is the build directory, for a host whose script URL cannot be read.
	 */
	load: ( options?: {
		locale?: LocaleData;
		assetsUrl?: string;
	} ) => Promise< typeof import( '../editor' ) >;
};

export type Settings = {
	/** The package version that rendered the page, checked against the bundle's before it takes over. */
	version: string;
	/** The build directory, which webpack loads the lazy chunks from. */
	assetsUrl: string;
	/** build/editor-loader.js, versioned, for a host outside the form. */
	loaderUrl: string;
	styleUrl: string;
	isLoggedIn: boolean;
	requireNameEmail: boolean;
	mustLogIn: boolean;
	maxLength: number;
	/** Whether the block editor replaces the textarea. */
	blocks: boolean;
	/** Core's translations of the editor strings a commenter meets; empty in English. */
	editorLocale: LocaleData;
	editor: EditorLabels;
	/** Empty when the site shows no avatars. */
	avatarUrl: string;
	site: { name: string; iconUrl: string };
	/** Empty where the host offers no subscriptions. */
	manageSubscriptionsUrl: string;
	/** Null where usage events are off. */
	tracks: { platform: string } | null;
	strings: Strings;
	commenter: Details;
	/** Empty `editProfileUrl` for a user who may not edit their own profile. */
	user: { name: string; editProfileUrl: string } | null;
	identity: IdentitySettings;
	/** Absent where nothing offers a subscription after a comment posts. */
	subscribePrompt?: SubscribePrompt;
};

declare global {
	const JetpackComments: Settings;
	let __webpack_public_path__: string;
	const JETPACK_COMMENTS_VERSION: string;

	interface Window {
		/** Core's translations for the editor, handed over before the chunk loads. */
		jetpackCommentsEditorLocale?: LocaleData;
		/** The editor's strings on the edit-comment screen, translated in PHP. */
		jetpackCommentsEditorLabels?: EditorLabels;
		/** The comment on the edit-comment screen, as the editor writes it. */
		jetpackCommentsEditorContent?: string;
		/** For a host that loads build/editor-loader.js. */
		JetpackCommentsEditor?: EditorLoader;
		/** The Tracks queue, which w.js drains. */
		_tkq?: unknown[];
	}
}
