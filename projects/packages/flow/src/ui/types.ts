export type Option = { value: string; label: string };

export type FieldDef = {
	name: string;
	label: string;
	type: 'text' | 'textarea' | 'email' | 'url' | 'select' | 'user' | 'role';
	required?: boolean;
	default?: string;
	options?: Option[];
	showIf?: Record< string, string >;
};

export type Product =
	| 'wordpress'
	| 'jetpack'
	| 'woocommerce'
	| 'mailpoet'
	| 'akismet'
	| 'crm'
	| 'sensei'
	| 'claude'
	| 'google-ai'
	| 'openai'
	| 'messenger'
	| 'telegram'
	| 'whatsapp'
	/** A service added by description. */
	| `other_${ string }`;

export type CatalogItem = {
	id: string;
	label: string;
	description: string;
	product: Product;
	available: boolean;
	requires: string;
	/** The action needs a paid Jetpack Social plan this site lacks. */
	plan_required?: boolean;
	fields: FieldDef[];
	tokens: string[];
	/** Tokens an action adds for the steps after it. */
	outputs?: string[];
	inbound?: boolean;
};

export type PluginInfo = {
	slug: string;
	name: string;
	file: string;
	status: 'active' | 'inactive' | 'missing';
};

export type Catalog = {
	triggers: CatalogItem[];
	actions: CatalogItem[];
	plugins: Record< string, PluginInfo >;
	users: Option[];
	roles: Option[];
	inbound_url: string;
};

export type Step = { id: string; type: string; config: Record< string, string > };

export type Flow = {
	/** Null until the flow has been saved. */
	id: number | null;
	name: string;
	enabled: boolean;
	modified?: string;
	triggers: string[];
	/** Secret URL of the inbound event trigger, once the flow is saved. */
	inbound_url?: string;
	steps: Step[];
	/** Why a flow that should be on was saved switched off. */
	missing?: { step: number; field: string; message: string }[];
};

export type DragPayload =
	| { kind: 'trigger'; id: string }
	| { kind: 'action'; id: string }
	| { kind: 'step'; stepId: string };

/** A service that flows can use. */
export type Integration = {
	id: string;
	label: string;
	/** Where its keys live: on this site, or with WordPress.com. */
	storage: 'site' | 'wordpress_com';
	fields: {
		name: string;
		label: string;
		help?: string;
		help_url?: string;
		required?: boolean;
		secret?: boolean;
	}[];
	/** Added by description, so the rest is set. */
	custom?: boolean;
	description?: string;
	/** Hosts its requests go to. */
	sends_to?: string[];
	/** Where the service sends its events; empty when it sends none. */
	webhook_url?: string;
};

/** A saved account of a service. Secret fields are never sent to the browser. */
export type Connection = {
	id: number;
	integration: string;
	label: string;
	settings: Record< string, string >;
	/** Names of the flows that use it. */
	used_by: string[];
};
