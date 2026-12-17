# AGENTS.md

Guidance for AI coding agents working on the Sharing & Likes package.

## What this package is

Today it owns the wp-admin Settings > Sharing screen, under `src/settings/`: menu
registration, the three feature sections (Sharing buttons, Like buttons, Comment
Likes), the shared placement section, the extras section, and the form handling for all of
them. It also serves the same settings over REST, under `src/rest/`.
`Initializer::init()` wires both up on every request, not behind `is_admin()`:
REST requests are not admin requests, and Calypso's sidebar comes from
`wpcom/v2/admin-menu`, a REST request that fires `admin_menu` to collect the
menu. The Jetpack plugin calls it from `load-jetpack.php`, so the
screen and every section on it exist even with the Sharing, Likes and Comment
Likes modules off. The menu itself only registers where
`Environment::settings_screen_supported()` holds (Simple, a connected site, or
offline mode): anywhere else neither the modules nor their blocks load, so the
screen would have nothing to offer.

`Section_State` decides which of four variants a section renders. `Environment`
reads the site facts it needs. Everything else renders.

Every setting on the screen saves through one form and one Save button,
`Settings_Form`. The sections cannot share a `<form>` element, because the
services list nests the legacy forms its script submits over AJAX. So the form
renders empty at the end of the page, and `Settings_Form::render_fields()` points
each section's fields at it through the HTML `form` attribute, third-party fields
included. Each section also posts its name, and `Post_Handler` saves only the
sections named: a missing field reads as "off", so saving a section that was not
on screen would switch it off. The "Switch to…" and "Turn on…" buttons are actions
rather than settings, and keep their own single-button forms and nonces.

The two off variants are not symmetrical. `OFF` offers a form that turns the
module back on; `BLOCK_CALL_TO_ACTION` deliberately does not, because the
Jetpack dashboard drops its own module toggle on exactly those sites — see
`moduleAction()` in `_inc/client/sharing/share-buttons.jsx` and `likes.jsx`.
Adding a way back there reopens a door the dashboard closed on purpose.

`load-jetpack.php` does not run on WordPress.com Simple, so the call above does
not happen there. `sharing_admin_init()` in `modules/sharedaddy/sharing.php`,
the one Sharing file wpcom loads (public-api included), calls
`Initializer::init()` under an `is_wpcom_simple()` guard instead. That
bridge goes once wpcom calls `Initializer::init()` itself (CM-913), since it
registers the REST routes there as well as the screen.

The screen is plain wp-admin chrome. It deliberately does not render inside
`Jetpack_Admin_Page::wrap_ui()`, which is what keeps this package free of the
plugin.

The React screen is the exception: unless a site returns false from
`rsm_jetpack_ui_modernization_sharing_likes`, `Settings_App` swaps the menu
callback for the wp-build app. `src/settings-app/` holds it whole, the PHP loader
with the TS/TSX and SCSS (only `routes/` and `packages/init/` sit at the root,
where wp-build requires them); a later JS surface gets its own sibling directory.
The screen takes Newsletter's Jetpack chrome on purpose. It reads
`JetpackScriptData.sharing_likes` for its first render and saves through
`src/rest/`. Its data lives in one `@wordpress/data` store (`data/store.ts`), and
every write goes through the queue in `data/writes.ts`, so requests reach the
server one at a time, in order. Like Newsletter's settings, it uses neither
TanStack Query nor `@wordpress/core-data`, which would load the block editor's
scripts onto the page.

Its services manager, under `src/settings-app/services/`, saves the enabled lists
through `useSaveServices`, in the same write queue as every other save. Removing
the last service on a block theme hands the section to the block with no way
back, which is why that one removal asks first instead of offering Undo. Deleting
a custom service leaves its ID in `sharing-services`, so `useCustomService` saves
the lists again without it.

In `BLOCK_CALL_TO_ACTION`, `TemplatePlacements` replaces the Site Editor link with
one radio group per section, saving the template placements (see "Template
placements" below): "Don't add it automatically" first, then a card for each side
of the content. Picking a card saves a one-item list, and the first option an
empty one. It falls back to the Site Editor link only where `settings` does not
offer the key and no write is pending; while one is, the group shows disabled.
Once either template manages the block (see `managed_templates` under "REST
API"), the section shows only a notice, linking to both templates. Next to a
saved template, cards read as if they still moved its block. The stored choice
keeps applying to the templates the Site Editor hasn't taken over (`singular`,
`page-*`, custom ones), with no control for it here until the notice goes.

## Share destinations

`Share_Destination` turns an address a reader types into a sharing button's modal
(a Mastodon instance, their own site) into an endpoint URL on that host, and gives
the URL that reopens the modal when the address can't be used. The Jetpack
plugin's Mastodon handlers, in the Sharing module and the Sharing Button block,
call it behind `class_exists()` with their old handling as the fallback.

## Per-post switches

`Post_Likes_Switch` and `Post_Sharing_Switch` own the Likes and Sharing switches
the block editor shows on each post. `init()` hooks each on `rest_api_init` and
`restapi_theme_init`. Every public post type then gets a boolean REST field,
`jetpack_likes_enabled` or `jetpack_sharing_enabled`, and a post type support,
`jetpack-post-likes` or `jetpack-sharing-buttons`, which the editor checks before
offering the switch. The fields read and write the `switch_like_status` and
`sharing_disabled` post meta.

In the Jetpack plugin, `modules/likes.php` and `modules/comment-likes.php` both
call `Post_Likes_Switch::init()`, since Comment Likes follow the same per-post
switch, and `modules/sharedaddy/sharing.php` calls `Post_Sharing_Switch::init()`.
Simple loads that `sharing.php` too, but neither Likes module, so
`wp-content/mu-plugins/likes/jetpack-likes.php` calls `Post_Likes_Switch::init()`
there. The `jetpack_post_likes_*` and `jetpack_post_sharing_*` functions those
files still define are deprecated wrappers around these classes.

`Post_Likes_Switch::post_shows_like_button()` says whether a visitor to a post
sees a Like button at all, legacy or block, which WordPress.com's post API and
Reader read. Its legacy half copies `Jetpack_Likes_Settings::is_post_likeable()`
and the placement part of `is_likes_module_enabled()` for the page that shows
the post alone (`Likes_Options::likes_shown_on_post()`, where a static front page
follows the `index` setting), which this package cannot call, so change them
together. It leaves out that method's publish check, since callers ask about
published posts, and its `sharing_show` and `wpl_is_likes_visible` filters,
which read the front-end request. The answer is exact on Simple. On Jetpack and
Atomic, switching to the Like block turns the Likes module off, so the legacy
half reads it from `jetpack_active_modules` with
`Environment::likes_module_active_read_only()`, skipping
`Modules::get_available()`, which can rewrite its cache. That check only runs
when the helper is called on the site itself: on WordPress.com, `IS_WPCOM` makes
both `is_simple_site()` and `Modules::is_active()` true, so it never reads a
Jetpack site's modules there. It reads the option alone, so a module left listed
after a disconnect, in offline mode, or with the plugin removed still counts as
on; the Like block isn't registered on those sites either, so that is a limit of
the whole answer. Elsewhere, every filter comes from the calling request, not
from the site. Its hooked-block
half asks `Hooked_Blocks::adds_block_to_post()`, which applies the hook's own
gates but reads no template, so a template saved in the Site Editor can make it
wrong. It runs on Reader requests across many blogs, so it reads the sitewide
setting with `Likes_Options::likes_enabled_sitewide_read_only()`, never with
`likes_enabled_sitewide()`, which adds a missing option.

They are namespaced classes rather than a file both environments include because
WordPress.com Simple defines same-named global Likes functions in
`wp-content/mu-plugins/likes/jetpack-likes.php`; a shared file of functions would
redeclare them there.

## What the package may depend on

Composer dependencies only: `jetpack-assets` (for `jetpack_admin_js_script_data`),
`jetpack-connection` (which also supplies `Jetpack_Options`), `jetpack-status`
(which also supplies `Modules`) and `jetpack-wp-build-polyfills` (for the React
screen). Never
`require` a plugin file or call a plugin function unguarded.

Two plugin classes are still used opportunistically because the code that defines
them has not moved here yet: `Sharing_Service` (sharedaddy's services,
`Services_Config`) and `Jetpack_Likes_Settings` (the Likes placement default,
`Placement_Section`). The render paths guard both with `class_exists()` and fall
back; `Services_Config`'s save and AJAX handlers do not, because only
`modules/sharedaddy/sharing.php` wires them up and it requires
`sharing-service.php` first. Register those handlers from anywhere else and they
fatal. Both
are declared to Phan through `parse_file_list` in `.phan/config.php`; that entry
is for static analysis only and creates no runtime dependency. Move those classes
here and both the guard and the Phan entry go away.

## Environment differences

This is where the screen gets its complexity, and most of it is invisible from
the Jetpack side alone.

**WordPress.com Simple has no modules.** `Modules::is_active()` returns `true`
unconditionally under `IS_WPCOM`, and wpcom loads both features regardless:
sharedaddy from `wp-content/admin-plugins/post-flair.php` on `plugins_loaded:5`,
likes from `wp-content/mu-plugins/likes.php` on `plugins_loaded:9`. So `OFF` is
unreachable there, and any "module inactive" behaviour you add is Jetpack and
Atomic only.

The "Switch to the … block" buttons still work on Simple, through settings
rather than modules: `Feature_Actions` empties `sharing-services`, or sets
`disabled_likes` and `disabled_reblogs` (the legacy widget renders for either
button). It keeps a copy of the services it removes, which the template
placements read so the hooked block keeps the site's buttons (see
`Sharing_Buttons_Markup::remember_legacy_services()`). `Environment::legacy_sharing_switched_off()` and
`legacy_likes_switched_off()` read them back, and `Section_State` treats that as
off wherever the block is a route, so the section lands on `BLOCK_CALL_TO_ACTION`
with no way back, as a deactivated module does. The same holds on Jetpack for an
active Sharing module with every service removed. Like buttons have no such
settings route off Simple: wpcom's `wpr_can_reblog_post()` refuses every Jetpack
and Atomic site, so `disabled_reblogs` hides nothing there, and switching turns
the module off instead. Without a block route the options stay, since they are
then the only way back.

**Comment Likes are a section of their own, with no variants.** Comments have
no block to move to, and the module runs without the Likes module, so
`Comment_Likes_Section` always renders, and the Like buttons section describes
the Likes module alone. Where `Environment::likes_supported()` fails (offline
mode), it says a connection is needed rather than offering a switch the module
could not act on. The two platforms
disagree on what Comment Likes read:

- Simple stores the switch in `jetpack_comment_likes_enabled`, and wpcom's
  `comment-likes-capture.php` shows them on single posts and pages whatever the
  placement says.
- On Jetpack and Atomic, the switch is the `comment-likes` module, which never
  reads that option. It only renders where `Jetpack_Likes_Settings::is_likes_visible()`
  holds, so it follows the sitewide Likes default and the placement.

`Environment::comment_likes_follow_likes_settings()` is that split. Where it
holds, the section states where Comment Likes appear, placement stays on screen
with both button features off, and whenever the Like buttons section shows no
options, the section also carries the sitewide default (`Likes_Section::render_sitewide_default_row()`),
claiming `Settings_Form::SECTION_LIKES` so the Likes save handles it. That is
why Comment Likes do not hold back the Like block route.

**Simple reuses `Jetpack_Likes_Settings` without the Likes module.**
`wp-content/mu-plugins/likes/jetpack-likes-settings.php` is a shim that requires
the plugin's copy of that class. `modules/likes.php` never loads on Simple;
`wp-content/mu-plugins/likes/jetpack-likes.php` is its wpcom twin. Anything you
delete from `Jetpack_Likes_Settings` can therefore break Simple without a single
reference in this repo.

**`WP_SHARING_PLUGIN_URL` is not the same thing in both environments.** The
plugin defines it with `plugin_dir_url()`; wpcom hardcodes a sun/moon-aware path
in `post-flair.php`. Moving the admin assets out of `modules/sharedaddy/` is a
two-repo change, not a rename.

**Disconnected sites still report their modules active.**
`Modules::get_active()` intersects with `get_available()`, which is called with
no arguments, so nothing is filtered on connection. A site that cannot render a
Like button will still answer `true` to `is_active( 'likes' )`. That is what
`Environment::likes_supported()` is for. Offline mode catches connected sites
the same way: their tokens survive it, so `is_connected()` still holds, but
`Jetpack::load_modules()` skips every module that requires a connection, which
is why `likes_supported()` checks offline mode too. Sharing needs no connection, but
`Jetpack::load_modules()` includes nothing on a site that is neither connected
nor offline, so `Environment::legacy_sharing_supported()` applies the same guard
before `sharing_module_running()` reads the module: an active-but-unloaded module
has no `Sharing_Service` to configure.

## Hooks that must keep firing

Third parties extend this screen through these, so they fire from the new page
even though nothing here uses them to assemble it: `pre_admin_screen_sharing` at
the top of the page, `sharing_global_options` at the end of the services table,
`sharing_admin_update` on any save that rendered that action's fields, and
`sharing_show_buttons_on_row_start` / `_end` around the placement row. All four
are now documented here rather than in `modules/sharedaddy/sharing.php`, which no
longer fires any of them. Nothing in the monorepo hooks
`pre_admin_screen_sharing` either; it fires for third parties only. The React
screen fires none of them, so they only run on sites that opt back into the PHP
screen; CM-945 deprecates them and retires that screen.

`Services_Config::global_options()` is where that action fires. The rows it
returns close the services table: the screen's own two first, `Sharing_Resources`
("Disable CSS and JS") and `Twitter_Site_Tag`, then whatever third parties hang
off the action. `Post_Handler::save_global_options()` saves them the same way:
the screen's own fields under the screen's nonce, then `sharing_admin_update`.
Nothing in the monorepo hooks either action any more. A setting the screen shows
belongs in a class here with `is_available()`, `render()` and `save()`, not on a
hook.

Not every row depends on the Sharing module, which is what `Extras_Section` is
for: whenever the services list is hidden, it renders the same rows as a section
of its own. `Sharing_Resources` never reaches it, since it only affects legacy
buttons; `Twitter_Site_Tag` does. The Site Tag still drives output with both
Sharing and Publicize off. Open Graph is not the reason — `Jetpack::check_open_graph()`
only enables it for those two modules, so the `twitter:site` meta tag does go away.
The Sharing Buttons block is: `Sharing_Source_Block::sharing_x_via()` reads the same
`jetpack_twitter_cards_site_tag` filter for the X share URL's `via`, and that block is
registered on `init` whatever the modules are doing. Which is the route this screen
sends people down when it offers `BLOCK_CALL_TO_ACTION`. Simple shows the field
too, although its Twitter Cards read `twitter_via`: wpcom serves and saves
`jetpack-twitter-cards-site-tag` from `twitter_via` there, so the field manages
the value Simple uses. Do not give Simple a second field for `twitter_via`.

Each `save()` bails where its `render()` would have printed nothing: an unchecked
box posts nothing, so saving a field that was not on screen would switch it off.
That is also why `sharing_admin_update` only fires when one of its two hosts was
on screen. A `save()` alone is not enough for a field whose availability can move
between the two requests, though — a service added since the form was built flips
`Sharing_Resources::is_available()` on — so `Post_Handler` gates that one on the
services section having claimed the form too. Firing it under a nonce its consumers did not mint is not free, and the
rule is not "consumers verify their own nonces" — check before adding one. A
consumer that verifies the old screen's `sharing-options` nonce fails closed and
silently saves nothing. A consumer that
verifies nothing, relying on the caller having done it, writes whatever the
request carries.

## REST API

`src/rest/` serves the same settings under `wpcom/v2/sharing-likes/` for the
React screen: `settings`, `status`, `services`, the custom services, and
`<feature>/switch-to-block` and `<feature>/activate`. `Endpoints` explains the
namespace. `Initializer::init()` registers the routes whether or not the
Sharing, Likes and Comment Likes modules are active. Where the screen itself
does not exist (`Environment::settings_screen_supported()`), every route
answers 409.

The routes offer what the section variants show and nothing else. A setting
whose section variant does not show it is missing from reads, and a write that
includes it is refused before anything is saved. Each action is only accepted
from the section variant that offers it. This is what stops the API from
reopening the way back that `BLOCK_CALL_TO_ACTION` closes, so do not relax it
for convenience. `sharing_admin_update` does not fire from REST, because its
consumers read `$_POST`.

The template placements, `sharing_buttons_auto_add` and `likes_auto_add`, are
the one pair of settings only the React screen shows; the PHP screen keeps its
Site Editor link until it retires (CM-945). They are offered in
`BLOCK_CALL_TO_ACTION` alone, so they place the block where the legacy feature
is already off rather than reopening it, and `likes_auto_add` also needs
`Environment::likes_supported()`, since offline mode reaches that variant with
nothing to hook. Each holds one side of the content at most: a write with both
is refused, not trimmed by `Template_Placements::update()`. `status` links the
Site Editor to the single template (`site_editor_url`) and to the page template
(`page_template_editor_url`), each empty when the theme has no such template.
Each feature's `managed_templates` lists which of the two were saved in the
Site Editor in a state the placements no longer change
(`Hooked_Blocks::is_managed_by_template()`), and stays empty unless a section is
in `BLOCK_CALL_TO_ACTION`. Having been saved is not enough: a template saved
before the block was hooked still gets it.

Comment Likes are one boolean, `comment_likes_enabled`, whatever the platform
stores. They are offered wherever `Environment::likes_supported()` holds, like
their section. A save switches them before anything else, and if the host
keeps the module the other way, it answers 409 and writes nothing more. Saving
them can change `comment_likes.follows_likes_settings` and `placement` in
`status`, and with them whether `settings` offers `likes_enabled` and `show`,
so the screen reads `status` again afterwards, and sends a setting that only
then appears in a save of its own.

The routes and `Post_Handler` save through the same writers:
`Sharing_Options::update()`, `Placement_Section::update()`, the
`Likes_Options` setters, `Comment_Likes_Section::update()`,
`Twitter_Site_Tag::update()`, `Sharing_Resources::update()` and
`Feature_Actions`. Add a setting to the writer, not to one of its two callers,
and never call `Sharing_Service::set_global_options()` directly (see
`Sharing_Options::update()`).

## Template placements

`src/hooked-blocks/` adds the Sharing Buttons and Like blocks to block themes'
single post and page templates with the Block Hooks API, before or after
`core/post-content`. `Template_Placements` owns the two options,
`jetpack_sharing_buttons_auto_add` and `jetpack_likes_auto_add`, and is their
only writer. `Hooked_Blocks` registers the filters from `Initializer::init()` on
every request, and `Sharing_Buttons_Markup` builds the block with its buttons.
That markup has to match `sharing-buttons/save.jsx` exactly, or the Site Editor
flags the block as invalid.

The buttons come from the site's legacy services where the block offers them,
and otherwise from a default list, which differs on Simple. New Simple sites on a
block theme rely on that list: wpcom's `wpmu_new_blog` handler in
`mu-plugins/post-flair.php` starts them with no legacy services at all.

Simple only reaches `Initializer::init()` on admin and public-api requests (see
above), so on its front end the Sharing Buttons block's `register_block()` calls
`Hooked_Blocks::init()` instead; calling it twice is harmless.

**One side of the content per block.** Core builds templates and patterns with
`insert_hooked_blocks_and_set_ignored_hooked_blocks_metadata()`, which records
a type in the anchor's `metadata.ignoredHookedBlocks` as soon as its `before`
pass inserts it. The `after` pass then skips that type, so a block hooked on both
sides only ever shows before. That list is per block type and anchor, not per
position, and saving a template in the Site Editor writes it for good: a block
the owner removed stays removed, a saved block stays when its placement is
unset, and once the single template is saved with a block on one side, moving it
to the other side adds nothing there. Tests that call `apply_block_hooks_to_content()`
with plain `insert_hooked_blocks` miss all of this; go through `get_block_template()`.

**Which templates.** Posts and pages get the blocks; the
`jetpack_sharing_likes_template_placement_post_types` filter changes that list,
and with it which `single-{type}` templates, custom templates and singular
requests count. `single` and `singular` serve every post type without a template
of its own, so on the front end a singular request for a post type outside the
list gets nothing. That only holds while the template comes from the theme: once
the owner saves it in the Site Editor, the blocks are ordinary blocks in it and
show on every post type it serves. A custom template that declares no post
types, such as one made from the post editor, gets nothing, as with Newsletter's
Subscribe block: only the request could say whether it serves a listed post
type, and the Site Editor's never does, so the owner could not see or remove
what the front end added. A block the owner already placed by hand in the
template, the pattern or the post being viewed is not added again; one in a
template part or synced pattern is not seen. The post being viewed also keeps
out what it keeps out of the legacy buttons: its own Sharing or Likes switch, a
Like on a password-protected post, and on Simple a Like on a post that switched
Likes on, since the legacy button still shows there.

**Never resolve a template inside a callback** (see `Hooked_Blocks`):
`get_block_template()`, `Environment::single_template_editor_url()`,
`Environment::page_template_editor_url()`, `Environment::saved_template_content()`
and the sections' `state()` all recurse from there.

**Order after the content: Sharing Buttons, Like, then Newsletter's Subscribe**,
as the legacy buttons and Subscribe's classic-theme fallback have it. Filters on
one priority run in registration order, and Simple sets this package up on
`init:10`, after Subscribe's `init:9`, so `hooked_block_types` runs at 5.

**Patterns.** A pattern counts when its `templateTypes` include a post or page
template, as a template's slug would, unless a front-end request for anything
but those post types is rendering it. Otherwise it falls back to `is_singular()`
for the listed post types, which is never true in the Site Editor's REST
requests. So on a theme that puts `core/post-content` in an untyped pattern, the
blocks show on the front end but not in the Site Editor, and saving that
template there inlines the pattern and records both blocks as ignored for good.
The default themes don't do this.

## Placement defaults

`sharing-options['global']['show']` is frequently absent, and every renderer
applies its own default when it is: `Sharing_Service::get_global_options()` uses
posts and pages, `Jetpack_Likes_Settings::get_options()` adds public commentable
CPTs behind `jetpack_likes_default_post_types`. Read it raw and the checkboxes
render unchecked on a site where the buttons are live — and since the next save
posts those checkboxes back, a save the owner thinks is a no-op turns the feature
off. There are two ways in, and both map the older scalar form (`posts`,
`index`, `posts-index`, in `Placement_Section::LEGACY_SHOW`), which is still live
data rather than history. The settings screen reads
`Placement_Section::selected_post_types()`. `Likes_Options::likes_shown_on_post()`
copies `Jetpack_Likes_Settings::get_options()` exactly, filters and loose keyword
matching included, because `post_shows_like_button()` has to agree with what the
legacy button does on the site; don't use it for the screen.

## Testing

`composer phpunit` from the package directory. The suite runs on WorDBless, so
test classes extend `WorDBless\BaseTestCase`; create users with `wp_insert_user()`
rather than a factory.

**WP-CLI never fires `admin_menu`**, so `wp eval` will report the menu as absent
whatever the code does. Proving the wiring needs a real authenticated admin
request, or a `wpcom/v2/admin-menu` response.

**wp-admin over SSL needs two cookies**, `SECURE_AUTH_COOKIE` and
`LOGGED_IN_COOKIE`, generated from the same session token. The logged-in cookie
alone gets you a redirect with `reauth=1`.

**`src` is classmap-autoloaded**, so a new class needs `composer dump-autoload`
before it resolves. On a host without composer, the file to patch is
`vendor/composer/jetpack_autoload_classmap.php` — the Jetpack autoloader's map,
whose entries are `array( 'version' => …, 'path' => … )`. Composer's own
`autoload_classmap.php` sits next to it and is *not* what resolves these classes.

**Keep `Section_State` free of WordPress calls.** That is what lets every state
be asserted without a bootstrapped site. Environment lookups belong in
`Environment`.

**A block theme is available to tests.** `tests/php/fixtures/themes/block-theme`
ships `templates/single.html`, which is what makes `wp_is_block_theme()` true and
gives `Environment::single_template_editor_url()` a real target, and `templates/page.html`
for the template placements and `page_template_editor_url()`. The `Section_Environment`
trait registers the directory and pins the stylesheet to it; the suite's default
theme is neither a block theme nor resolvable, so nothing reaches the block
variants without that pin.

## Moving more code in here

Escape global class names for the namespace. `new X` and `X::` are the obvious
cases; `instanceof X` is the one that gets missed, and neither `php -l` nor
PHPCS will catch it — it fatals at runtime on whichever path happens to hit it.

Grep the moved file directly rather than stripping comments and strings first.
A scrubbing pass can silently swallow the match and report the file clean.

Translate strings against the `jetpack-sharing-likes` text domain, not `jetpack`.
