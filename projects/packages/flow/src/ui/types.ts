export type Option = { value: string; label: string };

export type FieldDef = {
	name: string;
	label: string;
	type:
		| 'text'
		| 'number'
		| 'time'
		| 'textarea'
		| 'email'
		| 'url'
		| 'select'
		| 'user'
		| 'role'
		/** Any number of roles, separated by commas. */
		| 'roles'
		| 'questions'
		| 'query'
		| 'plugin';
	required?: boolean;
	default?: string;
	/** Limits of a number. */
	min?: number;
	max?: number;
	options?: Option[];
	/** Shown as a switch; its options are `no` and `yes`. */
	toggle?: boolean;
	help?: string;
	showIf?: Record< string, string | string[] >;
	/** The owner's own choice, where no value can be put in. */
	fixed?: boolean;
	/** The field decides who or what the step is about. */
	target?: boolean;
	/** The field takes what the step reads. */
	reads?: boolean;
	/** AI finds the other settings from what is written here. */
	finds?: boolean;
	/** What to offer while typing. */
	suggest?: 'recipients' | 'post_types' | 'meta_fields' | 'categories' | 'tags';
	/** Post type that the suggestions are for, when no other field chooses it. */
	post_type?: string;
	/** Whether it narrows down when a trigger starts. */
	condition?: boolean;
	/** What an empty field means. */
	placeholder?: string;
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
	| 'google_drive'
	| 'openai'
	| 'activecampaign'
	| 'campaign_monitor'
	| 'instagram'
	| 'mailchimp'
	| 'mesh'
	| 'messenger'
	| 'slack'
	| 'social'
	| 'telegram'
	| 'twilio'
	| 'whatsapp'
	/** A service added by description. */
	| `other_${ string }`;

export type CatalogItem = {
	id: string;
	label: string;
	description: string;
	product: Product;
	available: boolean;
	/** Not offered, but a flow may still have it. */
	hidden?: boolean;
	requires: string;
	/** ID of the service that runs the action or sends the event, if any. */
	service?: string;
	/** The action needs a paid Jetpack Social plan this site lacks. */
	plan_required?: boolean;
	fields: FieldDef[];
	tokens: string[];
	/** Tokens an action adds for the steps after it. */
	outputs?: string[];
	inbound?: boolean;
	/** Whether the values of the trigger mean what the catalog says. */
	described?: boolean;
	/** Other words to find it by. */
	keywords: string;
};

/** An action with some settings already chosen. */
export type Shortcut = CatalogItem & {
	/** ID of the action it adds. */
	action: string;
	config: Record< string, string >;
};

export type PluginInfo = {
	name: string;
	file: string;
	status: 'active' | 'inactive' | 'missing';
};

/** What a value means. */
export type ValueInfo = {
	type: 'text' | 'number' | 'email' | 'url' | 'choice' | 'time' | 'date';
	description: string;
	/** The only values it can have; empty when it can have any. */
	options: Option[];
	/** Whether visitors, customers or other services write it. */
	outside: boolean;
	/** How conditions can compare it; any way when missing. */
	operators?: Condition[ 'is' ][];
};

export type Catalog = {
	/** Descriptions by name of the value. */
	values: Record< string, ValueInfo >;
	/** Time and date values, which conditions can use in any flow. */
	clock: Record< string, ValueInfo >;
	triggers: CatalogItem[];
	actions: CatalogItem[];
	shortcuts: Shortcut[];
	plugins: Record< string, PluginInfo >;
	users: Option[];
	roles: Option[];
	examples: Example[];
	example_categories: Option[];
	inbound_url: string;
	/** Where to connect an AI provider; empty when the person cannot. */
	connectors_url: string;
};

export type Settings = {
	/** Days that the log is kept; 0 for ever. */
	log_days: number;
	delete_on_uninstall: boolean;
};

export type Question = {
	type: 'noul' | 'choice' | 'score';
	instructions: string;
	/** Descriptions by option, or the levels of a score from low to high. */
	criteria?: Record< string, string > | string[];
};

export type Condition = {
	/** Name of a value, as in a token without the braces. */
	value: string;
	is:
		| 'is'
		| 'is_not'
		| 'one_of'
		| 'contains'
		| 'between'
		| 'at_least'
		| 'below'
		| 'is_empty'
		| 'is_not_empty';
	to: string;
};

export type Step = {
	id: string;
	type: string;
	/** Prefix of the values it gives to later steps. */
	name?: string;
	only_if?: Condition[];
	config: Record< string, string >;
};

export type Flow = {
	/** Null until the flow has been saved. */
	id: number | null;
	name: string;
	enabled: boolean;
	modified?: string;
	triggers: string[];
	/** Settings of triggers that have fields, by trigger ID. A repeated schedule has a number after its ID. */
	trigger_config?: Record< string, Record< string, string > >;
	/** Secret URL of the inbound event trigger, once the flow is saved. */
	inbound_url?: string;
	steps: Step[];
	/** Changes to a flow that is on, which do not count until they are saved. */
	draft?: Pick< Flow, 'name' | 'triggers' | 'trigger_config' | 'steps' > | null;
	/** What stops the flow, such as a step whose plugin is gone. */
	problem?: string;
	/** Why a flow that should be on was saved switched off. */
	missing?: { step: number; field: string; message: string }[];
};

/** A flow to start from. Fields that it leaves out have their defaults. */
export type Example = Required< Pick< Flow, 'name' | 'triggers' | 'trigger_config' > > & {
	id: string;
	/** Value of one of the example categories. */
	category: string;
	steps: Pick< Step, 'type' | 'only_if' | 'config' >[];
};

/** Something a flow lacks, as the server reports it. */
export type SetupItem = {
	/** The step it is for; empty for the triggers. */
	step_id: string;
	message: string;
} & (
	| { kind: 'connect'; service: string }
	| {
			kind: 'question';
			field: string;
			question: string;
			/** Who the account can write to, when the question is about that. */
			instructions?: Integration[ 'instructions' ];
	  }
	| { kind: 'plugin'; plugin: PluginInfo }
	/** An active Jetpack that is not connected, or whose module is off. */
	| { kind: 'jetpack'; setup: 'connection' | 'module'; module: string }
	| { kind: 'note'; url: string; link: string }
);

/** What one step of a run did. */
export type LogEntry = {
	time: string;
	step: string;
	type: string;
	status: 'succeeded' | 'skipped' | 'stopped' | 'waiting' | 'retrying' | 'failed';
	message: string;
};

/** One time that a flow ran. */
export type Run = {
	id: number;
	flow_id: number;
	/** Name of the flow at that time. */
	name: string;
	status: 'queued' | 'waiting' | 'running' | 'succeeded' | 'failed' | 'cancelled';
	/** What it was for, such as `order:421`. */
	about: string;
	trigger: string;
	created: string;
	log: LogEntry[];
};

/** What one step would do. */
export type PreviewStep = {
	step: string;
	type: string;
	label: string;
	status: 'runs' | 'waits' | 'skipped' | 'stops' | 'fails' | 'depends';
	message: string;
	fields: { name: string; label: string; value: string }[];
	/** Names of the values it uses or sends. */
	sends: string[];
};

export type Preview = {
	trigger: string;
	examples: {
		/** Such as `order:421`; empty when there is no real example. */
		about: string;
		label: string;
		steps: PreviewStep[];
	}[];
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
		/** Text of the link, when it is not a guide. */
		help_link?: string;
		required?: boolean;
		secret?: boolean;
	}[];
	/** Who a connected account can write to, and what that takes. */
	instructions?: { label: string; text: string; url?: string }[];
	/** Added by description, so the rest is set. */
	custom?: boolean;
	description?: string;
	/** Hosts its requests go to. */
	sends_to?: string[];
	/** Where the service sends its events; empty when it sends none. */
	webhook_url?: string;
	/** What must be done elsewhere before an account can be connected. */
	setup?: {
		message: string;
		label: string;
		url: string;
		/** Plugin that takes care of it. */
		plugin?: { file: string; status: 'inactive' | 'missing' };
	} | null;
};

/** Accounts of a service that WordPress.com connects. */
export type IntegrationStatus = {
	connected: boolean;
	accounts: Option[];
	plan_required: boolean;
	/** Address of the window that connects an account. */
	connect_url?: string;
};

/** A saved account of a service. Secret fields are never sent to the browser. */
export type Connection = {
	id: number;
	integration: string;
	label: string;
	/** Public page of the account, when it has one. */
	url?: string;
	settings: Record< string, string >;
	/** Why its events cannot start flows; empty when nothing is wrong. */
	problem?: string;
	/** Names of the flows that use it. */
	used_by: string[];
};
