# Flow

If-this-then-that automations for Jetpack, MailPoet, CRM and WooCommerce.

- **Triggers** (`src/class-catalog.php`): form submissions, newsletter subscriptions, payments and donations, WooCommerce orders, new posts and comments, new users, security threats, failed backups, downtime, traffic spikes, social shares, blocked logins, and schedules: every hour, day, week or other week, or when a chosen month, date, weekday and time match.
- **Actions**: email any user, webhooks, POST to URL, MailPoet, Mailchimp, ActiveCampaign, Campaign Monitor, Mesh, Jetpack newsletter, Social, Podcast, Google Sheets, CRM contacts, draft posts, and waiting for up to 365 days before the next step. The MailPoet client under `src/integrations/` is copied from the Jetpack Forms package; Google Sheets calls Jetpack Forms' own class.
- **Dashboard**: a WP Build page (`routes/home`) where customers describe flows in plain language (core AI client, falling back to Jetpack AI) and then change them in the chat or on the canvas. While typing, triggers and actions are suggested by label and by `Catalog::keywords()`, and picked ones stay in the text as badges. After a messaging action, the people and channels its connections can reach are suggested too; AI only gets a stand-in for them, and `Planner` fills in the ID. Picking a step, trigger or plus on the canvas makes the next request about that place only (`src/ui/focus.ts`); `Planner::only_at()` keeps the rest of the flow as it was, whatever the AI replies. When a flow still lacks something, the chat leads through it one step at a time: `Setup_Guide` lists the plugins to turn on, the accounts to connect, the questions to answer and the rest, from what `Flow_Check` finds missing (`src/ui/use-setup.ts`). A field can word its own `question`. A flow may have only a trigger or only actions; it then stays a draft, and the chat first asks for the other half. Each change is kept as a draft (`src/ui/use-autosave.ts`): in the flow itself while it is off, and aside in `Flow_Post_Type::META_DRAFT` while it is on, so that it runs as last saved. Short commands such as "save it" work without AI (`src/ui/commands.ts`).
- **Examples** (`src/class-examples.php`): ready-made flows as cards in the Examples tab, each in one of `Examples::categories()`. Those for plugins that are not installed, unless they are Jetpack's own, only show after pressing the button at the end. One opens in the editor as a new flow, kept as a draft from the first change, and the chat leads through what it lacks. Leave out accounts and recipients, so that the chat asks for them.
- **Inbound events**: a site cannot notice that it is down, so for `site_down` an outside monitoring service POSTs to `/wp-json/jetpack-flow/v1/events/<trigger>?token=…` (URL shown on the dashboard).

Add your own with the `jetpack_flow_triggers` and `jetpack_flow_actions` filters, plus `jetpack_flow_run_action_<id>`.

## Runs

A trigger only saves a run (`Run_Store`) and schedules it; `Runner` executes it through Action Scheduler.

- Steps run as no user, with HTML filtering on because payloads carry visitors' text. Only the actions in `Engine::AS_OWNER` run as the person who last saved the flow, who is also the author of posts and media that steps create.
- There is no step that runs any ability, because it would need the owner's permissions. Add a step with its own fields instead.
- Managing flows needs `manage_options`. Each action also needs the capability for doing the same by hand, such as `edit_posts` for a draft (`Permissions`). The person who last saved the flow must have it, both to switch the flow on and on every run. An action added with a filter can name one as `capability`.
- A "Wait" step saves the run as `flow-waiting`, with the time it goes on as its modified date. The run then goes on with the steps it started with, or is cancelled if the flow is off by then. A step that collects before a wait counts as done, even if a later step fails.
- A run about an order, product, post, comment or user stores only which one (`Triggers\Subjects`), and reads its values each time it goes on. Values that cannot be looked up later, such as those of forms, webhooks and earlier steps, are stored. If what the run is about is deleted or in the trash by then, the run ends. The link stays on finished runs, so `Run_Store::search()` can find them with `about`, such as `order:421`.
- After a wait, a `continue_if` step before the wait that used one of the values that were read again must still hold, or the run ends there. `order_status` and `later_orders` tell whether the order was kept and whether the customer has ordered again.
- The first failure stops the run. Network errors, rate limits and server errors are retried after 1, 5 and 30 minutes. A request that timed out may have been received, so a retry can repeat it.
- A flow never starts itself, directly or through other flows. Results of social shares arrive in a later request, so `Jetpack_Events::remember_chain()` notes on the post which flows led to a share. Call it before anything new that shares a post.
- Deleting the plugin cancels scheduled tasks. It deletes flows, runs, connections and options only if `delete_on_uninstall` is on in the settings of that site (`Flow::uninstall()`). Name new options and transients `jetpack_flow_*` so that it finds them, and add new post types and tasks there. Deactivating keeps the data.
- WordPress's tools to export and erase personal data find runs, and payments that `Jetpack_Payments` remembers, by email address (`Privacy`). Anything else you store about visitors must be added there.
- What a run carried, such as a visitor's name and email, is deleted once the run succeeds. A run that failed or was cancelled keeps it.
- Runs are kept for 30 days after they end, or as long as `log_days` in the settings says. `Run_Store::search()` filters them for the Log tab (`/wp-json/jetpack-flow/v1/runs`) and for AI apps (`jetpack-flow/get-runs`).

Settings are kept with `Jetpack_Options` (`Settings`, `/wp-json/jetpack-flow/v1/settings`). It only takes names on the list in the Connection package.

Actions report a temporary failure by returning a `WP_Error` whose data has the service's HTTP status in `remote_status`. Add triggers before `init` runs.

## Background jobs

All background work goes through `Scheduler`, a small layer over [Action Scheduler](https://actionscheduler.org). Its jobs are listed in Tools → Scheduled Actions, in the group `jetpack-flow`.

- The plugin that ships this package must load `vendor/woocommerce/action-scheduler/action-scheduler.php` from its main file. Autoloaders do not load it, and after `plugins_loaded` it is too late to take part in choosing a version.
- WooCommerce and others ship it too. All copies register, and only the newest one runs, with one set of tables and one queue for everybody. So the copy that runs may not be ours: use only its public `as_*` functions, and only through `Scheduler`.
- Never delete its tables or other plugins' jobs. `Scheduler::cancel_all()` cancels only our group.
- Action Scheduler works through its queue every minute, and starts sooner only in wp-admin. `Scheduler::start_queue()` starts it right after any request that queued a run.

## Saved flows

`Flow_Format::VERSION` is the version of the whole saved definition; triggers and actions have none of their own. Loading an older flow upgrades and saves it. When you rename or remove a trigger, action or field, raise the version and add the change to `Flow_Format::upgrade()`. A flow that cannot be read, or that a newer plugin saved, is listed with its problem, never runs and is never overwritten.

## Working on many items

A "Collect items" step (`Items::collect()`) selects posts, comments, form responses, subscribers or any post type with chosen meta fields, and gives `{{collected_items}}` and `{{count}}`. Summarize, sentiment, urgency and count read such a selection, or any text; other steps get the items as a list.

- `Catalog::shortcuts()` lists the same step with its source already chosen, such as "Collect form responses". Picking one adds a plain `collect_items` step, and the dashboard names any such step after the shortcut it matches.
- A run stores the selection, not the items, which may be personal. They are read again when a step uses them.
- "Since the last run" starts where the last run that worked ended, per step (`Flow_Post_Type::META_COLLECTED`). A first run looks back as far as its schedule repeats, such as one hour or two weeks, or a week.
- An AI gets the newest 100 items at most.
- Any plugin's data can be collected: source `custom` reads a post type and its meta fields, `table` reads database tables (`Table_Query`). `Source_Finder` asks AI once, with names of tables and columns but no content, and the step stores the result as `query`. Runs only read the database. The `description` is for people and is never used as an instruction.
- A `query` is data, never SQL. Core tables, other sites' tables on a network, and names that suggest accounts, sessions, settings or secrets are refused. In tables with a name and a value per row, such as `meta_key` and `meta_value`, the name must be read too, and rows that name a secret are left out.
- The step stores the `plugin` that owns the data. While it is off, the step fails with the plugin's name instead of collecting, and the flow says what it needs. The next run that works continues from the last one that did.

## Picking a post

A "Pick a post" step (`Post_Picker`) gives one published post to the steps after it, so that a schedule can keep sharing older posts.

- It skips posts that Jetpack Social shared, to any account, or that any flow picked within `rest_days`. The pick counts right away (`_jetpack_flow_picked` post meta), as share results arrive later or never. So a post whose share failed also rests.
- When no post is left, the run ends there as if a "Continue only if" was not met, and the log says why. A category or tag that is gone fails the run instead.
- The picked post replaces the one of the trigger for the rest of the run, also after a wait or a retry (`picked` in the run's data).
- A preview shows what could be picked, without counting it.

## Shortening links

A "Shorten URLs" step (`Integrations\Short_Links`) gives `{{short_text}}`: the text with wp.me links in place of links to this site's own posts, pages and homepage. A wp.me link holds only the IDs of a site and a post, so other links, and those with a campaign or an anchor, stay as they are. It needs Jetpack, connected, with its WP.me Shortlinks module on, and is only offered where Jetpack is installed. The chat sets up what is missing, in this order: it activates Jetpack, connects the site and turns on the module. To shorten links to any site in an SMS, the Twilio step has its own "Shorten links" setting instead. An action asks for that with `setup` (`connection` or `module`) and `module` next to `available`.

## Schedules

`Triggers\Schedules` keeps one job per scheduled flow, at its next time in the site's timezone. A flow stores the settings of its triggers in `trigger_config`, by trigger ID. A flow that starts at several times has the same schedule again with a number, such as `schedule_weekly-2`; look triggers up with `Catalog::trigger()`, which knows them. A weekly one can run every other week, `other_a` or `other_b`, counted from a fixed week, as two odd week numbers can meet at New Year. The hourly maintenance plans jobs again when one was lost or the timezone changed.

## Jetpack events the site is not told about

`Triggers\Jetpack_Checks` asks every hour for new threats, failed backups, downtime and traffic spikes, only for triggers an enabled flow uses. It should be replaced by events from WordPress.com. `Triggers\Jetpack_Events` handles social shares and blocked logins, which reach the site as they happen.

`Triggers\User_Logins` starts a flow when someone logs in, for everyone or only for the chosen roles. It keeps the time, IP address and device in the run, as they are gone once the request ends. `{{device}}` only has names Flow knows, never the user agent itself, which anyone can write. Behind a proxy, `{{ip}}` is right only when Jetpack knows which header to trust.

## Flow failures

`Triggers\Flow_Failures` starts flows when a run of another flow failed for good, with `{{flow_name}}`, `{{flow_url}}`, `{{failed_step}}` and `{{error}}`. A run that this trigger started never starts it again when it fails, so flows for failures cannot set off each other. The Settings tab creates the first such flow, and the Flows tab marks them.

## Jetpack payments and donations

Checkout for Jetpack's payment blocks happens on WordPress.com, so the site gets no event. While a flow uses one of these triggers, `Triggers\Jetpack_Payments` reads the site's payments as the connection owner every hour and fires for what changed. Sites with over 2,000 payments get new ones and renewals from both ends of the list, but not ended subscriptions. PayPal buttons are not in that list.

## Published content

`Triggers\Post_Triggers` adds a category, tag and author condition to "New post published", "New page published" and "Custom post type published", only where the post type supports them. Hierarchical taxonomies of a post type count as its categories, other ones as its tags. A post must meet every condition that is set. A condition whose category, tag or user is gone matches nothing and keeps the flow from being turned on, so it never starts for everything. "Custom post type published" can have a `name`, which the dashboard shows instead of its label.

## Triggers from a description

`POST /wp-json/jetpack-flow/v1/triggers` with a `description`, such as "Ninja Forms form submitted", adds any hook on the site as a trigger. The planner does the same when no built-in trigger fits.

1. `Hook_Scanner` reads the PHP of active plugins, the theme and WordPress, and ranks the hooks it finds. It follows plugins' own wrappers, such as `gf_do_action()`, and adds `publish_{type}` for content types the description names, which starts a flow on publishing but not on later edits. No AI; results are cached per version. One search reads code for at most 15 seconds, and a background job finishes the rest.
2. Core's AI client picks one from about 30 candidates. A hook that is not in the code is refused. Pass `hook` to choose without AI; responses list `alternatives`.
3. `Payload` flattens whatever the hook passes, plus the submitted request, into tokens. Passwords, nonces, keys and card numbers are left out.
4. `Normalizer` fills the standard tokens that the steps use: `email`, `phone`, `name`, `first_name`, `last_name`, `title`, `content`, `url`, `amount` and `all_fields`. Rules come first, and split a full name into first and last name. AI gets the field names and kinds of value, not the values, once per shape of data; the mapping is saved. It reads the text itself only when a value is buried in it.

Normalizing also applies to built-in triggers and inbound webhooks. Triggers no flow uses are deleted after a day.

## Connections

Services that need an account, such as WhatsApp, Telegram, Slack, Twilio and Mailchimp, live in `src/connections/`. Each extends `Integration`, which declares the fields needed to connect and the actions it adds to flows. To add one, create the class and list it in `Integrations::all()`, or use the `jetpack_flow_integrations` filter. For a token that expires, `refresh()` returns a new one; the hourly maintenance calls it about once a week.

- **On the site** (default): `Connection_Store` saves each account as a private `jetpack_flow_conn` post. Fields marked `secret` are encrypted with a key derived from `AUTH_KEY`, so changing `AUTH_KEY` means entering them again.
- **On WordPress.com**: for services WordPress.com already connects to, such as Google Drive and the social networks in Jetpack Social. It holds the credentials and makes the API calls; the site never sees a token. The Connections screen lists these accounts: for social networks it renders Jetpack Social's own list from `@automattic/jetpack-publicize/connection-management`, and Google Drive goes through the External Connections package.

- **Added by description** (`Custom_Services`): any other API or webhook. An AI app sends a definition with `jetpack-flow/save-service`, or the site's AI writes one from a description, reading the first link in it as documentation. Links that look like private webhook addresses are refused before anything is sent. The Connections tab has instructions to paste into an AI app (`src/ui/components/agent-instructions.tsx`); keep the abilities they name in step with `Flow_Abilities`. `Service_Definition::GUIDE` is the format and `Custom_Service` runs it, so its actions, triggers and connections work like built-in ones.

A definition is data, never code. Requests need https, do not follow redirects, and only a connection's own values can choose their host. While a service has connections, its hosts and secret fields cannot change, its webhooks must stay signed with the same secret, and changing an address means entering the secrets again. Each service has one secret webhook URL, which only accepts POST; `when` tells events apart and `verify` checks an HMAC signature.

WordPress.com services need the paid Jetpack Social plan unless `Integration::plan_feature()` says an action is free. Sharing a published post, to all accounts or one, is free because it is free in Jetpack Social. Services stored on the site are never gated. The plan is checked again when a step runs, which fails with `plan_required` without it.

People enter their keys on the Connections tab or by chatting with an AI app (see below). Both use the same storage, and neither ever gets a secret back. A service can have several connections, each named after its account, such as the bot's name. In a chat, `Connection_Link` makes a one-time link to a page on the site for entering the keys, so they stay out of the conversation. Only a signed-in administrator can use the link. It works once and expires after 15 minutes. Over REST, manage connections at `/wp-json/jetpack-flow/v1/connections`, and list services at `/integrations`.

### Contacts in other services

`Contact_Service` holds the fields and requests of services whose actions are about one person with an email address. Mesh extends it directly, as its API sends no events. Its keys from before October 2026 are sent as `ApiKey` instead of `Bearer`.

### Events from mailing services

Mailchimp, ActiveCampaign and Campaign Monitor extend `Mailing_Service`, a `Contact_Service` with triggers. `Service_Events` keeps webhooks in each connected account while an enabled flow uses one of its triggers: one per list, or one per account for ActiveCampaign. It looks at them after a flow or connection is saved and every hour, so a new list is covered within an hour, and removes them when no flow needs them or the account is disconnected. Each connection has its own secret URL under `/wp-json/jetpack-flow/v1/connections/hook/`. The Connections tab shows why a webhook could not be added; a site that is not public cannot get any. Uninstalling Flow leaves webhooks behind, which then get a 404.

What a flow changes must not start flows again. Mailchimp and ActiveCampaign leave out changes made through their API. Campaign Monitor reports them all, so `Campaign_Monitor` remembers its own for an hour and skips those.

### Text from outside

Visitors, web pages and other services write much of what a flow handles, so none of it may act as an instruction:

- **AI requests** go through `AI`, which sends outside text only as JSON `$data`, apart from the instructions. In an AI step, `{{tokens}}` in the prompt become names that refer to that data.
- **AI answers** are outside text too, and so is what an added service returns. `{{ai_text}}` cannot fill a field marked `target` (a recipient, address or ID), and no token can fill a choice such as a role or an account. Mark such fields when adding an action. A run notes which values other services gave (`Runner::keep_outputs()`), and those never replace what the trigger is known to give, such as `email`.
- **AI apps** get a note with results that hold names, errors or documentation written by others.
- **Addresses** that a step sends to or downloads from go through `Form_Webhooks::guard()`, which refuses private and cloud metadata addresses, also when redirected to.
- **Abilities** of Flow itself cannot be run by a flow.

## Values

Every trigger offers `{{all_fields}}`: all its values, one per line with their names.

`{{first_name | fallback: 'there'}}` writes "there" when the value is empty. The fallback cannot hold braces. It is refused in fields marked `target`, where a missing recipient or ID must stop the step, and in the requests of added services. Values are filled in once, so a token or fallback that a visitor types stays text.

`Values` describes each value: its type, what it means, its options, and whether outsiders write it. Describe new ones there. `Flow_Check` refuses a condition that can never hold, such as `order_status` is "complete", and names the options. Values of added services, webhooks and forms are not checked, because they may hold anything.

`Preview` shows what a flow would do for recent real examples, in the editor and for AI apps (`jetpack-flow/preview-flow`). It must never send, save or ask AI anything. Seeing an example needs the same permission as seeing it elsewhere in WordPress, such as `edit_shop_orders`.

WooCommerce orders give what `Triggers\Orders::VALUES` lists. A guest's history (`customer_orders`, `customer_spent`, `last_order_date`, `later_orders`) is found by billing email, which anyone can type at checkout. Send it only to that `{{email}}` or to the shop, never to the `{{phone}}` of the order.

## Decisions

`Decisions\Decision_Service::ask( $state, $questions )` answers typed questions about a text, all in one request. The format is that of TypeSafe's Jev:

- `Question::noul()`: the probability, from 0 to 1, that a statement is true.
- `Question::choice()`: one option from a set, with the probability of each and a confidence.
- `Question::score()`: a position on an ordered scale, with the probability of each level and a confidence.

```php
$answers = Decision_Service::ask(
	array( 'message' => $text ),
	array( 'team' => Question::choice( 'Which team should answer?', array( 'billing' => 'Charges', 'sales' => 'Wants to buy', 'other' => '' ) ) )
);
if ( ! is_wp_error( $answers ) && $answers->is_confident( 'team' ) ) {
	route_to( $answers->choice( 'team' ) );
}
```

Jev answers when its connector plugin is active and has a key. Otherwise the site's AI provider estimates the probabilities, which are then less exact. `jetpack_flow_pre_decide` can answer instead. The same service is at `POST /jetpack-flow/v1/decide` and in the `jetpack-flow/decide` ability.

In a flow, the `decide` step asks the questions and later steps read the answers as `{{step_name.question_id}}` and `{{step_name.question_id_confidence}}`.

## Conditions

A step with `only_if` runs only when all its rules hold, and is otherwise skipped: `{"value":"triage.team","is":"is","to":"billing"}`. To route, give each destination its own step and rule. A `continue_if` step ends the flow when its rules do not hold. The run log says which rule it was.

Rules in any flow can also use the time in the site's timezone: `current_time`, `current_weekday`, `current_date` and `current_day_of_month` (`Clock`). `between` may wrap around, so `18:00, 09:00` is the night; the end of a time is not included, so that two periods can meet. They are not tokens for texts. A run keeps the time it started, or went on after a wait, for all its rules, so that steps for the day and for the night cannot both run. A preview says that such a step depends on the time.

## Complete flows

`Flow_Check` lists what a flow lacks: empty fields, a missing connection, plugin or AI provider, or a choice that no longer exists. A new flow that lacks something is saved switched off, with the list in `missing`. Switching it on, or breaking a flow that is on, is refused with `incomplete_flow`.

## AI apps

`Flow_Abilities` registers everything needed to run Flow from an AI app such as Claude, without WP Admin: find triggers and actions, turn any hook into a trigger, connect a service, try an action, save flows and see why a run failed. The abilities are marked public for MCP, need `manage_options`, and are on by default; return `false` from `jetpack_wp_abilities_enabled` to turn them off.

`turn-on-flow` and `run-action` are marked `destructive`, so that apps ask the person before messages can go out. The marking is only a hint to the app, so tools without it must never change what a flow that is on does: `save-flow` leaves flows off, and `save-connection` and `save-service` refuse to change what such a flow uses.

## Usage

Packages are built with `jp build packages/flow`; the plugin lives in `projects/plugins/flow`.
