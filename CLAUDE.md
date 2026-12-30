# JPKCom Harden & Trim – Developer Reference

## Plugin Overview

Bundles small hardening (security), privacy and trimming (performance) switches
behind one settings page. Every switch can also be set by a PHP constant in
`wp-config.php`; the constant wins and locks the field.

- **Text Domain:** `jpkcom-harden-trim` (header, `Domain Path: /languages`,
  loaded via `load_plugin_textdomain()` on `init` priority 1)
- **Min PHP:** 8.3 | **Min WP:** 7.1 | **Tested up to:** 7.2 (tested against 7.2-RC6;
  the core facts below were verified against 7.1.3 unless a bullet names 7.2)
- **Not network-only** (no `Network:` header); settings are per site
- **Harmless defaults:** activating with defaults must not visibly change a
  site. Everything with a break path ships OFF. **Two owner-decided exceptions:**
  `xmlrpc` ships ON (see Presets and "Parity with the standalone plugins"), so
  XML-RPC is refused right after activation, and right after an update from 1.0.x
  (the stored option has no `xmlrpc` key, so the default applies);
  `random_content` ships ON as well (owner decision 2026-12-14), so WordPress
  7.2's random content redirects are off right after activation and right after
  an update from 1.2.x. The five Authors keys (1.3.0) ship OFF and are never in a
  preset; activation and updates write no slug, create no user and flush nothing
  (see "Authors"). The four Crawlers keys (1.4.0) ship OFF and are never in a
  preset either.
- **No remote requests, no telemetry.** The only outbound call is the bundled
  updater's manifest fetch.

---

## Architecture

```
Main file (jpkcom-harden-trim.php)
├── declare(strict_types=1), WPINC guard, plugin header
├── JPKCOM_HARDEN_TRIM_VERSION / FILE / PATH / URL
├── JPKCOM_HARDEN_TRIM_CORE_CONSTANTS_AT_LOAD  (snapshot taken at file load)
├── require_once includes/authors.php + includes/authors-placeholders.php (function
│     definitions only) and jpkcom_harden_trim_register_placeholder_guards(), both at file
│     load: the placeholder login guards sit outside the kill switch and every setting
├── init @ 1: load_plugin_textdomain()
├── init @ 5: boot JPKComGitPluginUpdater
├── wp_loaded: jpkcom_harden_trim_sync_random_rules() (added at file load, so
│     the kill switch does not stop it)
├── activated_plugin / deactivated_plugin: ActivityPub detection update
│     (authors.php; file load, like wp_loaded)
├── plugins_loaded @ 5: require modules (schema, store, status, abilities,
│     features.php, authors-slugs.php, then features-*.php sorted; admin-page +
│     admin-authors + admin-profile + import-export in wp-admin; import-export + cli +
│     cli-authors under WP-CLI), honour the kill switch,
│     then jpkcom_harden_trim_register_features( settings )
├── register_activation_hook: add_option() with defaults (never overwrites)
└── register_deactivation_hook: jpkcom_harden_trim_random_rules_deactivate()
```

Modules load on `plugins_loaded` (priority 5) so the settings store exists
before any feature reads it. The feature hooks are attached at plugin load
time (not on `init`), because some must act before `init`: the constants
`AUTOSAVE_INTERVAL` and `DISALLOW_FILE_EDIT`, and the application-password
filters, which run when `$wp->init()` determines the current user just before
`init`. Role decisions are therefore made lazily inside each callback, never
at registration time: in REST the current user is only known inside
`serve_request` for application-password requests, and XML-RPC forces user 0.

The placeholder login guards are the one exception to "modules load on
`plugins_loaded`": `pluggable.php` loads before it and the first
`wp_get_current_user()` caches the user, so a guard added later would miss a
placeholder session read earlier. `authors.php` and `authors-placeholders.php`
are therefore required at file load, only define functions, and
`jpkcom_harden_trim_register_placeholder_guards()` hooks the guards there (it
also drops an already cached placeholder current user). Everything else in the
authors files is registered by `jpkcom_harden_trim_register_authors_features()`
through the normal registrar, i.e. after the kill switch.

---

## Data model

One array option `jpkcom_harden_trim_settings`, **autoload on** (read on every
front-end request), holding every key from the schema plus `schema` (int 1)
and `updated`. Reads always merge with defaults and pass through the single
sanitiser (`jpkcom_harden_trim_sanitize_settings()`), which never throws:
unknown keys are dropped and invalid values fall back to the default.

Effective value per key: constant (if defined and valid) → stored option →
default. The filter `jpkcom_harden_trim_settings` runs on the whole effective
array afterwards. **Reach:** the effective array is computed once per site and
request, when the main file first reads it on `plugins_loaded` priority 5, and
then cached (only a save resets it). A callback must therefore be added from a
plugin or mu-plugin file body (or on `plugins_loaded` below priority 5); one
added in a theme's `functions.php`, on `init` or later is ignored, also for
values that callbacks read lazily (`exempt_roles`, `heartbeat`). An invalid constant is ignored and the settings page names it.

Core constants (`WP_POST_REVISIONS`, `AUTOSAVE_INTERVAL`, `DISALLOW_FILE_EDIT`,
`WP_AI_SUPPORT`) defined before the plugin loaded win over everything: core
honours them and the feature code does nothing for that key. So
`jpkcom_harden_trim_locked_keys()` names the core constant whenever one exists,
the settings page shows its value (as text, and in the disabled control through
`jpkcom_harden_trim_core_control_value()`, which reads it the way core does:
`DISALLOW_FILE_EDIT` truthy → checked, `WP_AI_SUPPORT` falsy → "Disable core AI
features" checked, `WP_POST_REVISIONS` `true`/negative → "WordPress default",
`AUTOSAVE_INTERVAL` 60 → "WordPress default", any other value no option names →
an extra selected option), and a plugin constant for the same key is
shown as ignored. The effective-settings array itself is not rewritten to the
core value.

**Multisite.** Settings are per site. The effective-settings cache is keyed
by `get_current_blog_id()`, so after `switch_to_blog()` every reader sees the
switched site's values. Hooks, however, are registered once, from the settings
of the site the request boots on. Callbacks that store or delete data or decide
authentication therefore re-read the current site's value: the revision limit
(returns core's value when the current site sets none), `comment_ip` (IP and
user agent) and the application-password roles callback. Presentation hooks
(head cleanup, headers, `__return_false` filters) act for the booting site's
response.

`includes/settings-schema.php` is the only table of defaults, choices, groups,
role scoping, core constants and badge flags. Presets live there too.

### Presets

`harmless` = the defaults. `recommended` and `strict` list overrides only. The
**preset-managed** keys are every schema key except `block_library_css`,
`global_styles`, `header_hsts`, `head_feed_links`, `app_passwords`,
`app_password_roles`, `exempt_roles`, `comments`, the five Authors keys
(`author_archives`, `author_archive_roles`, `author_slugs`,
`author_slug_self_service`, `byline_placeholders`) and the four Crawlers keys
(`block_ai_training`, `block_ai_search`, `refuse_ai_agents`, `scanner_404`). Applying a preset assigns
every unlocked managed key (the preset value, or the default when unlisted); the
excluded keys are never touched.

`xmlrpc` is on in every preset: `harmless` gets it from the default,
`recommended` and `strict` list `'xmlrpc' => true`. No preset ever turns it off,
so applying one can never silently reopen XML-RPC. The accepted flip side is
that applying a preset turns it back **on** on a site that had it off (for
example for Jetpack); the preset confirm text and the field description say so,
and a `JPKCOM_HARDEN_TRIM_XMLRPC` constant keeps it off regardless.
`random_content` follows exactly the same rule (owner decision 2026-12-14),
with `JPKCOM_HARDEN_TRIM_RANDOM_CONTENT` as the constant that keeps it off. `comments`
is never in a preset because it hides existing content.

### Role exemption

`exempt_roles` (default empty = off). It applies only to `emoji`,
`asset_version`, `comment_reply`, `block_library_css`, `global_styles` and
`heartbeat` (`role_scoped` in the schema). Decision:
`jpkcom_harden_trim_is_exempt( $user )`, filterable through
`jpkcom_harden_trim_is_exempt`.

Roles come from `jpkcom_harden_trim_user_roles( $user )`: on multisite a super
admin counts as `administrator` on every site, also where they hold no role
(`WP_User::roles` lists only the current site's roles). The same helper feeds
the application-password roles check.

### Authors data (1.3.0)

Five schema keys, group `authors`, all `global`, all in the preset `$never`
list, all off: `author_archives` (enum `core`|`restricted`),
`author_archive_roles` (roles, empty), `author_slugs` (enum `core`|`protected`;
also flagged `irreversible`), `author_slug_self_service` (bool),
`byline_placeholders` (bool). `core` is the inactive value of both enums
(`jpkcom_harden_trim_is_active_value()`). Every key has the usual
`JPKCOM_HARDEN_TRIM_<KEY>` constant; per-user values and placeholder IDs have
none (not portable). Export carries only the five keys, never user data.

| Data | Where | Scope | Removed by |
|---|---|---|---|
| Archive override `jpkcom_harden_trim_author_archive` (`public`\|`hidden`, absent = by role) | user option, blog-prefixed (`$wpdb->get_blog_prefix()`) | per site | uninstall, `deleted_user`, `remove_user_from_blog` |
| Byline mapping `jpkcom_harden_trim_byline` (placeholder ID) | user option, blog-prefixed | per site | same |
| Author page flag `jpkcom_harden_trim_placeholder_page` (`'1'` on the placeholder) | user option, blog-prefixed | per site | same |
| Placeholder marker `jpkcom_harden_trim_placeholder` = `'1'` | user meta (global) | network | uninstall |
| ActivityPub detection `jpkcom_harden_trim_activitypub` (`{ found, checked }`, no expiry, rescanned after 1 h) and its scan lock `jpkcom_harden_trim_activitypub_lock` (30 s) | site transients | network | uninstall |
| Placeholder accounts | users table | network | uninstall only when they own no post |
| Rewritten slugs (`user_nicename`) | users table | network | never; irreversible |

`jpkcom_harden_trim_get_user_flag()` / `_set_user_flag()` wrap the options: a
user ID <= 0 reads `''` and writes nothing (`get_user_option()` maps an empty
user to the CURRENT user, which would leak the viewer's flag), and an empty
value deletes. A placeholder is whoever carries the marker; every guard decides
by that alone (`jpkcom_harden_trim_is_placeholder()`). The mapping counts only
while `byline_placeholders` is on, the target still carries the marker and the
mapped user exists (`jpkcom_harden_trim_byline_for()`); a stale one falls back
to the real author, and the settings page names stale mappings as a warning,
not as a status reason. The random-content record
(`jpkcom_harden_trim_random_rules`) and its sync are unaffected.

---

## Behaviour (hooks per feature)

Features are registered in `includes/features*.php`.

### Performance (`features-performance.php`)

| Feature | Hooks | Why |
|---|---|---|
| `emoji` | `init`, `admin_init`, `wp_print_footer_scripts` @1, `admin_print_footer_scripts` @1 → remove emoji hooks; `tiny_mce_plugins`; global `remove_filter` of `wp_staticize_emoji*` | Core hooks the detection script at `wp_head` 7 and styles at `wp_enqueue_scripts`; removing late and per request lets the role check run. Feed/mail part is global. |
| `self_pingbacks` | `pre_ping` | Runs in cron, so no role scope. A link is "self" when host (scheme, `www.`, case and IDN spelling ignored) **and** path prefix of `home_url()` or `site_url()` match at a segment boundary, and the path does not belong to another site of the network on that host (`jpkcom_harden_trim_sibling_site_paths()`: `get_sites()` by `domain__in` host/`www.`host, without the current site, no limit, any network and status; cached per request, site and host). Without that second rule the main site of a subdirectory network (home without a path) dropped every ping to its siblings. Single site: no query, unchanged. |
| `asset_version` | `script_loader_src`, `style_loader_src`, `script_module_loader_src` @20 | Must run after core's `wp_style_loader_src` (10). Only the `ver` arg is changed. |
| `post_embeds` | `is_post_embeddable` false, `wp_oembed_add_discovery_links` removed at 4 and 10, `template_redirect` @1 (404 on `/embed/`), `embed_oembed_discover` false, `rest_pre_dispatch` (no discovery in the editor proxy), `embed_oembed_html` @5 (strip WP-embed iframes) | `is_post_embeddable` hides discovery but `/embed/` still renders. A bare dequeue of `wp-embed.js` leaves a hidden iframe that still loads the remote page. The oEmbed REST route stays for the editor proxy. |
| `comment_reply`, `dashicons`, `block_library_css`, `global_styles` | dequeue on `wp_print_scripts` (comment reply) or `wp_print_styles` (the others), and again on `wp_print_footer_scripts` @1 | Classic themes enqueue after `wp_head`. Dashicons is dequeued only for logged-out visitors and never deregistered. |
| `heartbeat` | `heartbeat_settings` @99, `script_loader_src` @PHP_INT_MAX, `wp_auth_check_load` @PHP_INT_MAX | See pitfalls. |
| `post_revisions` | `wp_revisions_to_keep` | Site Editor types are exempt. |
| `autosave_interval` | `define( 'AUTOSAVE_INTERVAL' )` at plugin load if undefined | Runs before `wp_functionality_constants()`. |

### `<head>` (`features-head.php`, all global)

| Feature | Hooks |
|---|---|
| `head_shortlink` | remove `wp_shortlink_wp_head` (`wp_head` 10), `wp_shortlink_header` (`template_redirect` 11) |
| `head_rsd` | remove `rsd_link` (`wp_head` 10) |
| `head_rest_links` | remove `rest_output_link_wp_head` (`wp_head` 10), `rest_output_link_header` (`template_redirect` 11) |
| `head_feed_links` | remove `feed_links` (2), `feed_links_extra` (3) |
| `head_generator` | remove `wp_generator`; `the_generator` → empty string |

### Privacy (`features-privacy.php`)

| Feature | Hooks |
|---|---|
| `block_author_enum` | `template_redirect` @0 (404 + no-cache for logged-out `?author=N`, pretty permalinks only). Exempt **only when ActivityPub itself answers the request** (`jpkcom_harden_trim_activitypub_answers_author()`): `\Activitypub\is_activitypub_request()` (q-aware, ld+json only with the AS2 profile) and `should_negotiate_content()`, `author` the only argument after dropping `activitypub`/`stamp` in the query of core's `$requested_url` (`jpkcom_harden_trim_requested_url()`: scheme + raw Host header + REQUEST_URI, `canonical.php:69-73`; parsed with `wp_parse_url()`/`wp_parse_args()`, input and logic as in its `Router::redirect_canonical()`; any other argument, a Host header such as `example.com#` that turns REQUEST_URI into the fragment, or no Host header at all lets core's redirect through), the ID a plain number and `\Activitypub\user_can_activitypub()` true (a non-actor gets the theme's author archive). The request must also reach `template_include`, where ActivityPub renders: any `feed`, `tb`, `robots`, `favicon`, `sitemap` or `sitemap-stylesheet` query var (from path, query or POST body) refuses, because core answers those earlier (`template-loader.php:40-62`, sitemaps exit on `template_redirect`); `/feed/?author=N` has only `author` in its raw query, yet core would serve the author's feed (display name = login by default). Any of the three functions missing → not exempt. Not exempt is not always a 404 on an ActivityPub site: its `Query::get_queried_object()` falls back to `url_to_authorid()` (`functions-user.php:56`, `[?&]author=(\d+)` on the request URL) and renders the actor at `template_include` despite the emptied query, so an AS2 request with extra arguments still gets the actor document (measured live, 9.3.1; only actors, the same document as its REST `actors/N`; under Authorized Fetch 401 with the 404 template). An exempted request arms `template_include` @PHP_INT_MAX (`jpkcom_harden_trim_author_enum_guard_template`): a template outside `ACTIVITYPUB_PLUGIN_DIR` (unsigned request under Authorized Fetch: 401 + theme template, `class-router.php:211`) becomes the 404. Filter `jpkcom_harden_trim_author_enum_exempt` (bool, only `true` exempts; args `$exempt, $query, $accept, $request_uri, $requested_url`) has the final say on the exemption; the guard is armed only when ActivityPub's own decision was true. Tests stub ActivityPub's API in `tests/stubs-activitypub.php` (mirrors 9.3.1). **Rank Math's headless `getHead` route** runs no `template_redirect`, and `parse_request()` reads an `author` argument of the REST request from `$_GET`, so `getHead?url=<URL with a path>&author=N` mapped the ID to the name and canonical archive URL (review finding after the open items). While Rank Math's `\RankMath\Helper` exists, the registrar also adds `rest_dispatch_request` → `jpkcom_harden_trim_rank_math_head_gate()` (`features-privacy.php:41`, once: the archive part adds the same filter); inside that run `pre_handle_404` calls `jpkcom_harden_trim_block_author_enum_head()` (`:453`): same rule as `jpkcom_harden_trim_is_author_enum_request()`, same `force_404()`, **no exemption and no filter call** (ActivityPub answers at `template_include`, which the route never reaches). See "Rank Math headless" below |
| `hide_rest_users` | `rest_pre_dispatch` @99 (401 inside dispatch, so cookie+nonce and application passwords count). Returns a `WP_REST_Response`, also for an earlier `WP_Error`: in `/batch/v1` a `WP_Error` from this filter is a fatal in `rest_post_dispatch` callbacks (measured on 7.2: 500, now 207 with a 401 inside) |
| `oembed_author` | `oembed_response_data` @20 |
| `sitemap_users` | `wp_sitemaps_add_provider` |
| `browse_happy` | `pre_http_request` (short-circuits the api.wordpress.org browser check) |
| `dashboard_events` | `wp_dashboard_setup` |
| `local_avatars` | `pre_get_avatar_data` @99 |
| `comment_ip` | `pre_comment_user_ip`, `pre_comment_user_agent`; `wp_is_comment_flood` @11 repeats core's `wp_check_comment_flood()` with the shortened IP (stored rows never match the live IP, so guests changing their e-mail address were not throttled) |
| `embed_privacy` | `embed_oembed_html`, `render_block_core/cover`, `rest_post_dispatch` |
| `editor_remote` | remove `wp_enqueue_editor_block_directory_assets`; `should_load_remote_block_patterns`; `block_editor_settings_all`; `init` @11 unregisters the Google Fonts collection |
| `ai_features` | `wp_supports_ai` @PHP_INT_MAX false |

### Security (`features-security.php`)

| Feature | Hooks |
|---|---|
| `login_errors` | `wp_login_errors` (only codes `invalid_username`, `invalid_email`, `incorrect_password`; never `checkemail`) |
| `fingerprint_headers` | `send_headers` (remove `X-Powered-By`), `x_redirect_by` false |
| `header_*` | `send_headers`; skips any header already in `headers_list()` (PHP only: web server, proxy and CDN headers are invisible there, so the UI tells admins to set each header in one place); never on `is_embed()` for the frame header; HSTS only when `is_ssl()` |
| `rest_jsonp` | `rest_jsonp_enabled` false |
| `random_content` | `wp_enable_random_content_redirect` → `jpkcom_harden_trim_disable_random_content` (false) @PHP_INT_MAX, only when core's `wp_is_random_content_redirect_enabled()` exists (7.2+). Rewrite rules: see "Random content redirects (WP 7.2)" |
| `file_edit` | `define( 'DISALLOW_FILE_EDIT', true )` at plugin load if undefined |
| `app_passwords` | `wp_is_application_passwords_available` false, or `wp_is_application_passwords_available_for_user` against `app_password_roles` |

### Site-wide (`features-sitewide.php`, both global)

Registered by `jpkcom_harden_trim_register_sitewide_features()` at plugin load,
only for a switch that is on. Parity details in the next section.

| Feature | Hooks |
|---|---|
| `xmlrpc` | `xmlrpc_enabled` false and `xmlrpc_methods` empty array, both @PHP_INT_MAX; `pings_open` false @PHP_INT_MAX (2 args; stops `X-Pingback` and `<link rel="pingback">`, also refuses trackbacks); `init` @0 `jpkcom_harden_trim_xmlrpc_refuse` (when `XMLRPC_REQUEST` is defined: `nocache_headers()`, 403, `text/xml`, an XML-RPC fault, `exit`); `wp_xmlrpc_server_class` last-resort `wp_die( 403 )` |
| `comments` | `comments_open`, `pings_open` false and `comments_array` empty array, all @PHP_INT_MAX (2 args); `wp_count_comments` zeroed @PHP_INT_MAX; `comments_pre_query` short-circuit @PHP_INT_MAX (2 args; `[]`, or `0` for a count query, except queries whose types are all note types - `note`, from WordPress 7.2 on also `reaction` (`jpkcom_harden_trim_comments_note_types()`) - or all internal types - which run untouched: `jpkcom_harden_trim_comments_is_note_query()`, `jpkcom_harden_trim_comments_is_internal_query()` - and queries without a type for one post of a non-viewable type, which run without the public types: `jpkcom_harden_trim_comments_open_internal_post_query()`); `get_comments_number` `__return_zero` @PHP_INT_MAX; `wp_loaded` removes `comments` and `trackbacks` support from every post type (independently); `rest_api_init` attaches `rest_prepare_{post_type}` @PHP_INT_MAX that rewrites `comment_status` and `ping_status` to `closed`; `rest_pre_dispatch` @PHP_INT_MAX (3 args) `jpkcom_harden_trim_comments_rest_gate`: on `/wp/v2/comments` and everything below it (case-insensitive) a non-note request gets `rest_no_route` / 404 / core's message as a `WP_REST_Response`, overriding any earlier result, a note request (`jpkcom_harden_trim_comments_is_note_request()`) gets the incoming value back; `template_redirect` @0 404 for comment feeds; `feed_links_show_comments_feed` false; `admin_menu` removes the Comments page; `admin_bar_menu` @999 removes the node; `admin_init` redirects `edit-comments.php` to the dashboard |

### Authors (`authors.php`, `authors-slugs.php`, `features-authors.php`, `features-authors-seo.php`, `authors-placeholders.php`; all global)

`jpkcom_harden_trim_register_authors_features()` returns at once when none of
this site's Authors keys is active (`author_archives` `restricted`,
`byline_placeholders` on, `author_slugs` `protected`), **before** the pause is
read, so the defaults cost nothing per request (final fix wave FR-2). On
multisite this site's own `author_slugs` does not count for that early return
(`features-authors.php:43`, `$slugs = ! is_multisite() && …`): the main site's
policy decides, not the stored value of the site serving the request, so a site
whose only active Authors value is its own `protected` reads no pause per
request (open item 4; before, that value skipped the early return and cost a
`get_site_transient()` per request for nothing, because the slug callbacks are
added lazily anyway). On
multisite it first adds the three slug callbacks whatever this site's keys say
(the main site's policy governs them); they decide lazily through
`jpkcom_harden_trim_slug_protection_active()` (policy mode `protected` and not
paused), so the main site's settings are read (`switch_to_blog()`) only when a
user is saved, changed over REST or searched. Otherwise it returns while
`jpkcom_harden_trim_authors_paused()` (filter `jpkcom_harden_trim_authors_paused`,
default `jpkcom_harden_trim_activitypub_found()`): `\Activitypub\Activitypub`
exists or `ACTIVITYPUB_PLUGIN_VERSION` is defined; on multisite also any site
whose `active_plugins`, or the network's `active_sitewide_plugins`, holds a file
ending `/activitypub.php` (`jpkcom_harden_trim_activitypub_scan()`; users and
slugs are network-wide, so a slug change on one site renames actors on
another). The answer is kept in the site transient
`jpkcom_harden_trim_activitypub` as `{ found, checked }` without expiry and
rescanned once it is an hour old, under the 30-second site-transient lock
`jpkcom_harden_trim_activitypub_lock` (as the family updater's fetch lock): a
request that finds the lock serves the last answer; only with no answer at all
does it scan regardless. `activated_plugin` / `deactivated_plugin` (file load,
also for network (de)activation, `plugin.php:736`, `:846`) of a file ending
`/activitypub.php` store `found = true` at once, or mark the answer stale
(`checked = 0`) so the next request rescans. A paused
section registers no hook, writes no slug, refuses placeholder create/update/
delete and the user table (`authors_paused` notice), and status reports
`activitypub`. **Only the login guards stay.** Owner decision: ActivityPub
sites are not the target group; the section carries that note permanently.

**Part 1: archive visibility.** Registered when `author_archives` is
`restricted` **or** `byline_placeholders` is on (rules 1 and 2 are part of the
byline promise, not of the policy).

| Part | Hooks | Notes |
|---|---|---|
| Decision | `jpkcom_harden_trim_author_archive_public( WP_User, settings )`, filter `jpkcom_harden_trim_author_archive_public` has the final say | In order: (1) a placeholder is public only with its page flag, (2) a user mapped to a placeholder is hidden, (3) the per-site override `public`/`hidden`, (4) a role of `jpkcom_harden_trim_user_roles()` in `author_archive_roles`. Rules 1-2 apply in `restricted` mode or with placeholders on; 3-4 in `restricted` only. An EMPTY role list acts: every archive without override is hidden |
| Gate | `template_redirect` @0 → `jpkcom_harden_trim_author_archive_gate()` → `jpkcom_harden_trim_force_404()` + `status_header( 404 )` + `nocache_headers()` | Before `redirect_canonical()` @10 and the random redirect @100. Decides on the **resolved** author, never the URL: core applies the author constraint to singular queries too (`class-wp-query.php:2260`, `:2293`, `:2411-2461`) and `WP::handle_404()` keeps a 200 for an empty result (`class-wp.php:1041-1052`). Inputs: `author` query var read as core does (`jpkcom_harden_trim_author_ids()`: stripped to `[0-9,-]` at `:863`, split at `:2412-2414`; an empty/zero part or > 19 digits is `invalid` and blocks), non-empty `author_name` (last segment, `:2456`), or a `WP_User` queried object. Every referenced user must exist and be public or previewable. Previewable = the user themself or `manage_options` on this site (`edit_user` is super-admin only for others on multisite). A nonexistent and a hidden author answer alike. Site membership is not required (a super admin without a role counts as administrator) |
| Sitemaps | `wp_sitemaps_users_query_args` → `exclude` only | `include` and `exclude` exclude each other in `WP_User_Query` and `include` is ANDed with `has_published_posts`. Memoised per request and blog (`jpkcom_harden_trim_hidden_author_ids()`), judged without preview rights so a sitemap never differs by viewer |
| Links | `the_author_posts_link` (plain escaped name), `render_block_core/post-author`, `…/post-author-name`, `…/avatar` | The anchor is removed only when its `href` is exactly the author URL (real or placeholder); content and other links stay. A comment's avatar block reads the stored `comment_author_url` property (`blocks/avatar.php`), past `get_comment_author_url`: `jpkcom_harden_trim_byline_comment_avatar_link()` links the placeholder's website for a mapped commenter, or unwraps. `author_link` itself is unchanged (SEO plugins use it as identifier); a theme printing `get_author_posts_url()` links to a 404 |
| Lists | `wp_list_authors_args` @10 | Adds to `exclude`, or removes from `include` when the caller passed one (an emptied include becomes `array( 0 )`, an empty one would list everybody) |
| Rank Math / Yoast | `rank_math/sitemap/author/query`, `rank_math/sitemap/entry`, `rank_math/sitemap/index/entry` (the index comes from Rank Math's own SQL, `get_index_users()`, so pages beyond the public authors, counted with the sitemap's own query, are dropped), `wpseo_sitemap_exclude_author`, `wpseo_sitemap_entry` | Each only while that plugin's class exists. Rank Math lists authors without posts unless it asks for `has_published_posts`, so the hidden set is computed with the same scope. The SEO Framework has no author sitemap of its own |

**Part 2: slugs.** Single site: registered only while `author_slugs` is `protected` and the
section is not paused (and the kill switch is off: the registrar runs after it). Multisite: the
three callbacks (backstop, REST guard, search columns) are always added and each first checks
`jpkcom_harden_trim_slug_protection_active()`, i.e. the policy mode and the pause, lazily.

| Part | Hooks / function | Notes |
|---|---|---|
| Policy | `jpkcom_harden_trim_author_slug_policy()` → `{ mode, self_service, reason }`, memoised per request and site | Single site: effective settings (ignores the kill switch, so the profile field, bulk handler and CLI check it themselves). Multisite, in this order (`authors-slugs.php:353-400`): plugin not in `active_sitewide_plugins` → mode `core`, reason `network`; kill switch → mode `core`, self-service off, the main site is not read, reason `main_site` off the main site and null on it (`:369-371`): a sub-site never decides the slug settings, also under the kill switch (open item 1); else a valid constant, else the **main site's** settings after `switch_to_blog( main )` (the settings cache is keyed by blog id); reason `main_site` off the main site |
| Rules | `jpkcom_harden_trim_slug_violation( candidate, ?user )` → first broken rule | Codes in order: `format` (equals `sanitize_title( sanitize_user( v, true ) )` and `^[a-z0-9]+(?:-[a-z0-9]+)*$`), `length` (3-50), `digits`, `taken` (another user's nicename), `login` (equals any login: one case-insensitive indexed lookup, plus one with every hyphen read as a dot, so `john-doe` hits the login `john.doe`), `own_login` (contains the user's own `sanitize_title( login )` as a hyphen-segment run, login >= 3 chars), `reserved` (author base, `feed`, `page`, `embed`, `admin`, `random`, and `WP_Rewrite::get_random_base()` of the CURRENT site) |
| Rule limits | | `login` does **not** catch mixed separators (`john_doe.x`), e-mail-style logins or anything needing more than the hyphen→dot step; other users' logins are checked by equality only, so short logins rule nothing out. The random base is translated per site (`zufall`) while slugs are network-wide: a slug free on one site can be another site's reserved word |
| Backstop | `wp_pre_insert_user_data` @10 (4 args) → `jpkcom_harden_trim_enforce_slug_on_save()` | Validates the RAW `$userdata['user_nicename']` (`$data` already carries core's `-2`). A save that does not change the slug is untouched. Update: a rule break, or core deriving a slug from the login because none was sent and the result breaks a rule, puts the stored slug back. New user: an explicit rule-valid slug that does not reveal the login is kept, otherwise `jpkcom_harden_trim_random_slug()` (letter + 11 of `[a-z0-9]`, `random_int()`, at most 5 draws against slugs and logins, filter `jpkcom_harden_trim_random_slug_candidate` for tests; none drawn: core's slug stays). Never returns empty data (`empty_data`, a REST 500). Placeholders are skipped. **XML-RPC** (`XMLRPC_REQUEST`): `wp.editProfile` calls `wp_update_user()` without any right check on the slug, so there a change also needs `jpkcom_harden_trim_can_edit_slug()` (in `features-authors.php` since 1.4.2, loaded on every request). Not for other callers of `wp_update_user()`: WP-CLI, imports and plugins have no such user |
| REST | `rest_request_before_callbacks` → `jpkcom_harden_trim_rest_slug_guard()` | POST/PUT/PATCH of `/wp/v2/users`, `/<id>`, `/me` (case-insensitive, as core routes) with a `slug` (`rest_pre_insert_user` cannot do it: the controller ignores a `WP_Error`). Target = route ID or the overriding `id` param. **Core runs this filter before `permission_callback`, so the guard answers only a caller authorised for the operation** (create: `create_users`; update: logged in, target exists, `edit_user` on it); everybody else gets the response untouched (no rule message as login oracle). Then who may change a slug: multisite super admins only; single site own slug with self-service or `manage_options`, anyone else's or a new user's with `manage_options`; otherwise 403 `rest_cannot_edit_slug`. A rule break is 400 `rest_invalid_param` naming the rule in `params.slug`. A slug equal to the stored one is no change |
| R17 message | `jpkcom_harden_trim_slug_rule_message_for( code, caller )` | For a caller without `list_users` (multisite: not a super admin) the codes `login`, `own_login` and `taken` become ONE message, "This author URL is not available.", so a login guess looks like a slug in use. REST and the profile field use it; WP-CLI and the placeholder forms (admin) use the specific `jpkcom_harden_trim_slug_rule_message()`. **Residual, accepted (ruling R17):** with self-service on a user can try exact candidates; "not available" for a URL no author page uses is probably a login. Only the README documents it (ruling R24: no string change) |
| Search oracle | `user_search_columns` (3 args) → `jpkcom_harden_trim_filter_user_search_columns()` | Without `list_users`, `user_login` is replaced by `ID` (cannot match a non-numeric term; the list never becomes empty, an empty one builds `AND ()`, an SQL error). Under `WP_CLI` untouched. Pinned for `search_columns=username` |
| Profile field | `show_user_profile`, `edit_user_profile`, `personal_options_update`, `edit_user_profile_update`, `user_profile_update_errors` (`admin-profile.php`) | Radios keep/random/name/custom, nonce `jpkcom_harden_trim_slug_<id>`. Editable only when the mode is `protected`, the kill switch is off, not paused and `jpkcom_harden_trim_can_edit_slug()` (multisite: `is_super_admin`; single site as the REST guard plus `edit_user`). Rules are checked BEFORE `wp_update_user()` so the backstop never silently reverts. **The slug is written on `personal_options_update` / `edit_user_profile_update`, i.e. before core's `edit_user()` validates the rest of the form; a later core profile error does not roll the slug back.** Warns when display name or nickname equals the login |
| Bulk | `admin_post_jpkcom_harden_trim_protect_slugs` | `jpkcom_harden_trim_can_bulk_slugs()` (`is_super_admin` on multisite, `manage_options` single site) → nonce → kill switch / pause / mode checks. `jpkcom_harden_trim_revealing_slug_ids()` pages through `get_users( blog_id 0 )` (200 per page, three columns, nothing primed); placeholders skipped. Each user gets a random slug through `wp_update_user()` (keeps the `userslugs` cache correct), never `$wpdb`. The web action passes a budget (20 s, or half of `max_execution_time`) and the notice names the users left; WP-CLI passes none |

**Part 3: placeholders and byline.** Accounts: `jpkcom_harden_trim_create_placeholder()`
(random login `jht-byline-` + 12 of `[a-z0-9]`, a 64-char random password,
empty e-mail, `role => ''`, marker meta; then `user_pass` stored raw as `'*'`
through `$wpdb->update()` + `clean_user_cache()`: `'*'` never verifies, core's
md5 branch compares it with a 32-char hash, and an account that cannot be
stored safely is removed again). The slug goes in as `user_nicename` already
validated (the marker does not exist yet at insert, so the backstop treats the
account like any new user). `jpkcom_harden_trim_save_placeholder()` is the one
write path of the settings page and WP-CLI; setting the page flag joins the
placeholder to the site on multisite (`add_user_to_blog( blog, id, '' )`, needed
for the empty-archive 200 at `class-wp.php:1045`; direct call because core's
capability checks say `do_not_allow`). Management: single site `manage_options`;
multisite `manage_network_users` for create/edit/delete, `manage_options` for
the per-site page flag only. Delete (`wp_delete_user()` / `wpmu_delete_user()`)
is refused while ANY site maps a user to it (one `get_users()` per site). The settings page renders the "Placeholders" section only while `byline_placeholders` is on and not paused. `admin_post_jpkcom_harden_trim_placeholder_save` (create, edit and the per-site page flag; `admin-authors.php:660`) checks capability, nonce, the kill switch (`authors_disabled` notice, `:671-673`; open item 2), the pause (`authors_paused`), then the switch (`placeholders_off`), and writes nothing on any refusal, like WP-CLI `placeholder create`/`update`; `_placeholder_delete` (`:729`) checks neither the kill switch nor the switch (a clean-up, like WP-CLI `placeholder delete`; rulings R23/R25).

*Login guards* (`jpkcom_harden_trim_register_placeholder_guards()`, file load,
independent of the kill switch, the pause and every setting; each decides only
by the marker):

| Hook | Effect |
|---|---|
| `authenticate` @MAX (3), `wp_authenticate_user` @MAX (2) | Core's `invalid_username` error (same text as an unknown login, so no `incorrect_password` oracle); covers username, e-mail, cookie, XML-RPC |
| `determine_current_user` @MAX | `false` for a placeholder (auth cookies, application passwords over REST) |
| `set_current_user` @MAX | `wp_set_current_user( 0 )` when a placeholder became current |
| `wp_is_application_passwords_available_for_user` @MAX | `false` |
| `add_user_metadata` @MAX (4), `update_user_metadata` @MAX (4) | `jpkcom_harden_trim_guard_app_password_meta()` (`authors-placeholders.php:648`): `false` for a write of the meta `_application_passwords` of a placeholder **that adds a password**; the write is short-circuited (`meta.php:90`, `:250`), so WP-CLI `wp user application-password create`, which skips the availability check and stores through `update_user_meta()` (`class-wp-application-passwords.php:116`, `:464`), ends in core's `db_error` and nothing is stored. Adds a password: an `add_` of a non-empty list; an `update_` whose list is longer than the stored one, holds a UUID the stored list does not, or a stored UUID with another hash (`jpkcom_harden_trim_app_password_hashes()`, `:695`, compares `[ uuid, password ]` pairs strictly); a value that is not a list or an entry without a string UUID (fail closed). Shrinking and equal updates and `delete_` pass, so core can delete a password a placeholder already holds (`delete_application_password()` `:386`, `delete_all_application_passwords()` `:421`, e.g. one created before the guard existed) and record its use, instead of failing with `db_error` (open item 3). Other keys and other users: untouched |
| `allow_password_reset` @MAX (2), `lostpassword_user_data` @MAX (2) | No reset; the generic `invalidcombo` answer |
| `send_auth_cookies` @MAX (6, user ID is the fourth) | `false` (backstop) |
| `map_meta_cap` @MAX (4) | `do_not_allow` appended for `switch_to_user`, `edit_user`, `promote_user` on a placeholder; `delete_user` stays allowed |
| `wp_pre_insert_user_data` @MAX, `wp_set_password` @MAX | Updates keep `user_pass = '*'` and an empty e-mail; whatever sets a password ends at `'*'` |
| `wp_insert_post_data` @MAX (4) | `post_author` is never a placeholder: the stored author stays on update, the current user on insert |
| `delete_user` @1 (3), `remove_user_from_blog` @1 (3) | `wp_die( 403 )` when the reassign target is a placeholder, before anything moves (`wp-admin/includes/user.php:386`; the multisite flow reassigns in `remove_user_from_blog`, `ms-functions.php:258`, UPDATE at `:302`) |
| `wp_dropdown_users_args` | Placeholders left out (also from `include`, `ms.php:929-935`); UI only |
| `deleted_user`, `remove_user_from_blog` (2) → `jpkcom_harden_trim_cleanup_mappings()` | Drops mappings pointing at the user and the user's own per-site options; a deleted user on multisite whose row still exists is left alone (`wp_delete_user()` only leaves the site and still fires `deleted_user`) |

*Byline rewrite* (`jpkcom_harden_trim_register_byline_hooks()`, while
`byline_placeholders` is on; the pause and kill switch gate it). **Where it
applies** (`jpkcom_harden_trim_byline_applies()`, filter
`jpkcom_harden_trim_byline_applies`; not memoised, the current user may settle
late): never under WP-CLI or cron; on REST serving and `admin-ajax.php` unless
`current_user_can( 'edit_posts' )` (editors see real authors; the `edit` REST
context is never rewritten, which also covers custom post type editors without
`edit_posts`); otherwise every non-admin, non-REST request, **including an
internal `rest_do_request()` during a front-end render, for any visitor**.
Any other request (wp-admin screens) never.

| Output | Hook | Notes |
|---|---|---|
| Loop, feeds, template tags | `the_post` @MAX swaps `$authordata` for the placeholder | `class-wp-query.php:4918`, `:4936`. **After the swap `get_the_author_meta( 'user_email' \| 'login' )` without an ID returns the placeholder's `''` / internal login**: third-party "contact the author" features break for mapped authors |
| Explicit-ID tags, SEO plugins | `get_the_author_{field}` for `display_name`, `user_nicename`, `user_url`, `description`, `first_name`, `last_name`, `nickname`, `ID` and the legacy `user_description`, `user_firstname`, `user_lastname` (`author-template.php:200`) | Login and e-mail are not hooked |
| `the_author` | `$authordata->ID`, else the queried singular post's author | Classic themes print it in `wp_head`, before the loop (`class-wp.php:679-681`) |
| URLs | `author_link` (re-entrancy guarded), `author_feed_link` | Plain permalinks build the feed link without `author_link` and with the real ID (`link-template.php:884-905`): the `author=N` is parsed and rebuilt with `get_author_feed_link( placeholder )` |
| Blocks | the `post_author` display filter (every context but `raw`, `edit`, `db`; `post.php:3337-3375`, `:3403`) | |
| Avatars | `pre_get_avatar_data` @90 | Below `local_avatars` @99; a preset `url` of a mapped user is replaced |
| oEmbed | `oembed_response_data` @15 | Below `oembed_author` @20, which still wins |
| REST posts, comments, users | `rest_prepare_{type}` (`author`, `_links.author`; `class-wp-rest-posts-controller.php:2055`, `:2239`), `rest_{type}_query` (`author__in`/`author__not_in`: mapped real IDs leave, a placeholder expands to its mapped users, nothing left → `post__in = array( 0 )`, never `author__in = 0`), `rest_prepare_comment` (`author`, link, `author_url`, `author_avatar_urls`; `comment.php:4201`), `rest_user_query` (mapped users not listed), `get_usernumposts` (a mapped user counts 0, a placeholder its mapped users' sum) | Registered on `rest_api_init`; never in the `edit` context. Ruling R21 |
| Core abilities (7.2) | `wp_before_execute_ability` → `jpkcom_harden_trim_byline_ability_start()`, `wp_ability_execute_result` → `…_ability_result()` | `core/users-query` and `core/content-query` run `WP_User_Query` / `WP_Query` directly, past every `wp/v2` filter. For the one run, `pre_get_users` applies the include/exclude rule of the REST users list (an `exclude` alone would miss `where.ids`, `WP_User_Query` ignores it next to `include`), `pre_get_posts` turns `author` into the REST rule for `author__in` until the first `the_post`. Rows get the placeholder's `id`, `name`, `slug`, only for the keys requested; the real author is read from the post. Core fires the start action after its input and permission checks and the result filter also after a failed callback, so nothing stays hooked. A new core ability that names authors needs its own entry here |
| Modified author, comments | `the_modified_author` (name matched against mapped users' display names), `comment_class` drops `bypostauthor` and `comment-author-<nicename>` (and the ID fallback, `comment-template.php:538`), `get_comment_author_url` (3 args, `comment-template.php:381`) → the placeholder's `user_url` or `''`, as the REST `author_url` | |
| Lists | `wp_list_authors_args` @11 (mapped users out), `pre_wp_list_authors_post_counts_query` (placeholders with a page flag get their mapped users' sum; runs core's own counting SQL, `author-template.php:514-531`) | |
| Placeholder archive | `pre_get_posts` → `jpkcom_harden_trim_placeholder_archive_query()` | Main query only, **every** main query whose author constraint names a placeholder with the page flag (not only the archive template: `?author=<placeholder>&s=x` and its feeds would otherwise reveal the stored author). Sets `author_name` to `''`, keeps `author` (queried object, `:4088-4093`) and merges the mapped users into `author__in`; negative placeholder IDs add them to `author__not_in`. Nobody mapped → `post__in = array( 0 )`, an empty 200 because the placeholder is a site member |
| Sitemap | `init` → `jpkcom_harden_trim_register_placeholder_sitemap()` | Provider `jhtbylines` (`authors-sitemap-provider.php`, loaded lazily because it extends a core class) is registered **only while `sitemap_users` is off**: that default-on switch removes the users provider, and placeholder archives with it. Listed: page flag on and a mapped user with published posts |

*SEO integrations* (`features-authors-seo.php`, each only while the plugin's
class exists; rewrite only where the byline applies and the post's STORED
author is mapped):

| Plugin | Hooks |
|---|---|
| Rank Math | `rank_math/json_ld` @15 (below a theme's enrichment at 20), `rank_math/opengraph/facebook/article_author` and `…/twitter/twitter_creator` (blank), `rank_math/opengraph/slack_enhanced_data`, `rank_math/replacements` |
| Yoast SEO | `wpseo_schema_person_user_id`, `wpseo_schema_article`, `wpseo_schema_webpage`, `wpseo_meta_author`, `wpseo_enhanced_slack_data`, `wpseo_opengraph_author_facebook`, `wpseo_twitter_creator_account`, `get_the_author_twitter`, `get_the_author_facebook`, `wpseo_replacements` |
| The SEO Framework | `the_seo_framework_schema_graph_data`, `the_seo_framework_meta_render_data` |

The 404 of a hidden author (and every other forced 404) must not name the author
in the head either (final fix wave L-1/L-2, found live on 7.2 with Rank Math
1.0.285 and Yoast 29.1; sources read 1.0.284 and 28.8):
- **Rank Math** builds its `Paper` on `wp` (`class-frontend.php:94`), before
  `template_redirect`, and caches title, description, robots and canonical in
  it; og:title, og:url, twitter:title and the JSON-LD WebPage read them at
  `wp_head`. `jpkcom_harden_trim_force_404()` (`features.php`) therefore calls
  `\RankMath\Paper\Paper::reset()` (`class-paper.php:553`) when the class is
  loaded (`class_exists( …, autoload: false )`), so the rebuilt Paper is the
  `Error_404` one (`:135`) and the head equals a nonexistent URL's. One place,
  every caller (archive gate, `block_author_enum`, `/embed/`).
- **Rank Math headless** (open item 5a): the opt-in route
  `GET rankmath/v1/getHead?url=` (setting `general.headless_support`, public;
  `class-headless.php:47`, `:57`) sets `REQUEST_URI` to the URL's path, removes
  every `wp` / `parse_request` action, runs `wp()`, then fires `wp` (Paper) and
  `rank_math/head` (`:101-135`), never `template_redirect`. `rest_dispatch_request`
  @10 (4 args) → `jpkcom_harden_trim_rank_math_head_gate()`
  (`features-authors-seo.php:348`): for that route (registered pattern,
  case-insensitive; an earlier result arms nothing) it arms the author guards
  themselves for that one `wp()` run: `pre_handle_404` @PHP_INT_MAX →
  `jpkcom_harden_trim_rank_math_head_404()` (`:390`, removes itself first, runs
  `jpkcom_harden_trim_author_archive_gate()` and
  `jpkcom_harden_trim_block_author_enum_head()` (`features-privacy.php:453`),
  each only while its front-end callback is registered on `template_redirect`
  (`has_action()`), returns `$preempt` unchanged), and
  `rest_request_after_callbacks` @PHP_INT_MAX →
  `jpkcom_harden_trim_rank_math_head_disarm()` (`:417`) drops both after the
  callback whether or not it ran `wp()`. `WP::handle_404()` applies the filter
  after the main query (`class-wp.php:995`) and bails on an issued 404 (`:1000`),
  so `force_404()` resets the Paper to `Error_404`: the head is exactly Rank
  Math's answer for a nonexistent author URL. Because core parses the URL, every
  spelling core parses is covered (path, paging, trailing slash, `?author=N`,
  `?author_name=`), also an `author`/`author_name` argument of the REST request
  itself (`parse_request()` reads `$_GET`, `class-wp.php:331`). For the archive
  gate that is the hidden-author decision (audience: the author themself and
  `manage_options`); for `block_author_enum` it is `author=N` from a logged-out
  request with pretty permalinks, whoever the author is (no exemption; see the
  `block_author_enum` row). Registered while `\RankMath\Helper` exists and the
  archive part or `block_author_enum` is registered (added once, whichever
  comes first, `has_filter()`); with the route off the filter never matches. Tests:
  `tests/stubs-rankmath-headless.php` models the route and the part of
  `WP::main()` it runs (Rank Math 1.0.284, WordPress 7.2).
- **Yoast SEO** answers the public `GET yoast/v1/get_head?url=` from its
  indexables (`indexables-head-route.php:83-87`; `Meta_Surface::for_url()`,
  `meta-surface.php:309-343`: host check, `scheme://host/path`, exact
  `find_by_permalink()`). `rest_dispatch_request` @10 (4 args; after routing
  and permission, `class-wp-rest-server.php:1489`) →
  `jpkcom_harden_trim_yoast_head_gate()`: for that route (case-insensitive) a
  `url` whose indexable is a `user` the archive gate hides (same decision and
  audience: `jpkcom_harden_trim_author_archive_public()`, preview for the user
  themself and `manage_options`) gets Yoast's own `for_404()` answer as a
  `WP_REST_Response` with its status, exactly what a nonexistent URL gets.
  Services from `YoastSEO()->classes` (public in `src/generated/container.php`);
  any Throwable leaves the request alone. Registered with the other Yoast hooks
  while `WPSEO_Options` exists and the archive part is registered.
- **Yoast REST user fields** (open item 5b): with Yoast's headless REST
  endpoints on (`enable_headless_rest_endpoints`) Yoast registers `yoast_head`
  and `yoast_head_json` on `user` (`src/routes/yoast-head-rest-field.php:111`,
  `:194-199`): the author archive's head ("<name>, Author at <site>", canonical
  archive URL, Person/ProfilePage graph), also on the users collection and an
  `_embed`ded post author. Yoast has no filter for the fields, so
  `rest_prepare_user` @10 (3 args) → `jpkcom_harden_trim_yoast_user_head()`
  (`features-authors-seo.php:284`) sets each of the two fields that is present
  to `null` for a user the archive gate would 404 for this visitor
  (`jpkcom_harden_trim_author_archive_public()` false and no preview right:
  the user themself or `manage_options`), i.e. hidden by role or
  override in `restricted` mode, mapped to a placeholder, or a placeholder
  without its page. **Except for a visitor with `edit_posts`** (`:297`; live
  check after the open items, as the brief required): that is the REST
  audience the byline rewrite leaves untouched
  (`jpkcom_harden_trim_byline_applies()`), and core's own `name`, `slug` and
  `link` of the same response (`class-wp-rest-users-controller.php:1066`,
  `:1090`, `:1102`) already give them the author and the archive URL, so the
  `null` hid nothing from them. The `get_head` route and the archive gate keep
  the archive audience (an editor without `manage_options` gets the 404 there):
  they answer for the public page, the user fields for the REST user object.
  **Not covered, by design** (spec rule 11, `author_link` URLs stay): a post's
  own head. Yoast's schema of a post sets the `Person` url to
  `get_author_posts_url()` unless its author archives are off
  (`src/generators/schema/author.php:56-60`, `user-helper.php:55-57`), so the
  post's `yoast_head` / `yoast_head_json` and its front-end page name a hidden
  author and link the archive URL that answers 404 (live check after the open
  items, restricted mode: Person "QA Hiddenperson" with `/author/<slug>/` for
  every audience). In restricted mode the name is the public byline; for a
  mapped author the byline rewrite puts the placeholder there instead
  (measured anonymously: neither the real name nor the real slug).
  `null` is Yoast's own answer for a user it has no head for (`for_author()`
  falls back to `for_404()`, `render_object()` returns null on a 404,
  `yoast-head-rest-field.php:158-162`, `:209-212`). A field `_fields` left out
  is not added; every other field stays core's. Same registration as the
  `get_head` gate. Core's own user route exposes name and slug as before:
  `hide_rest_users` (401 for anonymous requests) and the byline's
  `rest_user_query` (mapped users not listed where the byline applies) are what
  keep a hidden author out of `/wp/v2/users`.

Known leaks and limits (documented, not defects):
- **Ruling R22:** the Yoast site-representation Person (`company_or_person` =
  `person`) is never rewritten; a mapped user who is also that Person stays
  visible as publisher and keeps the real `twitter:creator`/`article:author` on
  their own posts.
- Blanking the Open Graph / Twitter author for mapped posts also removes the
  site-default social author fallback (Rank Math `facebook_author_urls` /
  `twitter_author_names`, The SEO Framework `facebook_author`) for those posts.
- Rank Math caches sitemap XML as a file without expiry (or a 100-day transient;
  `modules/sitemap/class-cache.php`, 1.0.285). It is cleared when its settings are
  saved, and on `save_post` / `profile_update` only in wp-admin and cron requests
  (`class-sitemap.php:47` loads `Cache_Watcher` nowhere else), so not on a block
  editor save over REST, in WP-CLI or on the user options this plugin writes.
- Yoast caches sitemap XML only if the filter
  `wpseo_enable_xml_sitemap_transient_caching` (default false, 28.8) is on, for up
  to a day. The Yoast schema aggregator cache and `wpseo_dynamic_permalinks_enabled`
  (not forced) are leaks of the same kind.
- The stored comment author name (`comment_author`) of a mapped user, and the
  REST comment `author_name`; everything else of such a comment is rewritten.
  **Accepted:** in comment lists, the Latest Comments block and REST comments
  that stored name stands next to the placeholder's link and avatar, so the
  mapping is visible for every mapped user who comments.
- Third-party code reading `$post->post_author` + `get_userdata()`, themes
  printing `get_author_posts_url()` of the real user, `%author%` in the
  permalink structure (the settings page warns), the schema of a theme that
  enriches Rank Math's `ProfilePage` by matching `get_author_posts_url()` at
  priority 20 (it can re-add real profile data to the placeholder node).
- `wp_list_authors()` and sitemaps are judged by the effective settings, not by
  the viewer; the archive gate is the only place preview rights count.

---

### Crawlers and scanners (`features-crawlers.php`, since 1.4.0, all global)

Four bools, group `crawlers`, off, never in a preset. With all four off the
registrar adds no hook and no request pays anything. The robots.txt
and 403 callbacks read the current site's group switches when they run;
`refuse_ai_agents` and `scanner_404` count only at registration.

| Feature | Hooks |
|---|---|
| `block_ai_training`, `block_ai_search` | `robots_txt` @PHP_INT_MAX (2 args) `jpkcom_harden_trim_filter_robots_txt()` puts one `User-agent` group with `Disallow: /` per active switch IN FRONT of the text |
| `refuse_ai_agents` | `init` @0 `jpkcom_harden_trim_refuse_ai_agents()`, registered only while a group is on: 403 for a User-Agent token of an active group |
| `scanner_404` | `init` @0 `jpkcom_harden_trim_scanner_early()` (names that cannot be content), `template_redirect` @PHP_INT_MAX `jpkcom_harden_trim_scanner_late()` (`.sql`, only when `is_404()` and the status is still 404) |

**Agent table.** `jpkcom_harden_trim_ai_agents()` is the only list: group, `ua`
(false = the token exists only in robots.txt: `__usage_ai-training`,
`Google-Extended`, `Applebot-Extended`), the operator's page, date of the last
check. Never add a search engine, a link preview (`facebookexternalhit`) or a
browser an AI operates for a visitor. The README names the tokens; keep both in
step. The filter result is validated entry by entry, because the tokens go into
robots.txt and into a regular expression.

**robots.txt**
- The rules go in front, so that a bare `Disallow:` line another callback
  appends still belongs to the `*` group. They carry no comment and no plugin
  name. A crawler obeys the group that names it, wherever it stands.
- @PHP_INT_MAX, because SEO plugins replace the text or rewrite it as a whole.
  Measured on 7.2 (2026-12-16) with Rank Math 1.0.285, Yoast SEO 29.1, The SEO
  Framework 5.2.3 and All in One SEO 5.0.6.2: each time both groups arrive
  complete and first, and the other plugin's lines stay.
- The callback is pure (no header, no exit, no `is_robots()`): Rank Math and
  Defender apply the filter outside a robots.txt request. A value that is no
  string passes through.
- `jpkcom_harden_trim_robots_state()` says why the rules cannot act, first match
  wins: `home_path` (path in the `home` OPTION, not `home_url()`, which
  multilingual plugins change per request), `static_robots` (physical file;
  looked up through ABSPATH minus what the path of `siteurl` has beyond that of
  `home`, not `get_home_path()`, which fails over REST and WP-CLI; on a network
  from the main site's options, because core creates the `siteurl` of a sub-site
  without the directory of core), `plain_permalinks`. Only for the settings
  page, the status, the ability and WP-CLI. `null` means WordPress adds the
  rules, not that the server delivers them.

**403.** Only for requests index.php serves (`WP_USE_THEMES`), so wp-admin,
wp-login.php, xmlrpc.php, cron and WP-CLI are never touched. Never for
robots.txt in any spelling (RFC 9309 reads a 4xx there as "no rules") nor for
`/.well-known/`. The search group may use REST, because an MCP connection the
owner set up arrives as `Claude-User`; the training group may not, REST carries
the full content. Whole tokens only: `WordPress/7.2; https://claudebot.example.com`
is a WordPress site calling another and passes.

**Short 404.** Early are only names no WordPress URL can have (a dot in a slug
becomes a hyphen). `.sql` is late, so redirect plugins and downloads get their
turn and a configured 410 or 451 stays. REST routes, searches and
`/.well-known/` are exempt; a search rule is recognised by its query
(`s=$matches[`), because sites rename the search base in their own `init`
callback, after the early stage. The stored rules are read only after a first
match. `jpkcom_harden_trim_rest_prefix()` takes a `rest_url_prefix` filtered to a
non-string as '' (core only joins it, strict types would be fatal). Core matches a
rule against the path as sent and decoded; here only the decoded path is at hand,
so percent-encoded patterns and bases are decoded instead.

**The response** (`jpkcom_harden_trim_send_short_response()`): one English line,
`text/plain`, `nocache_headers()`, `X-Robots-Tag`, the active security headers,
no body on HEAD. The 403 also defines `DONOTCACHEPAGE` and sends
`X-Accel-Expires: 0`, because a stored 403 would reach visitors; the 404 does
not need it. Measured with WP Super Cache: the 403 is not stored, the next
browser gets the page.

**Multisite.** In a subdirectory network the sites under the main site's host
share its robots.txt: such a sub-site reports `home_path`, its switches still
choose the agents for its own 403, and the main site's settings page says that its
rules apply to them. A sub-site mapped to its own domain gets its own
generated file; a physical robots.txt in the shared web root is sent for all of them.

Measured on 7.2 (median of 40, DDEV): theme 404 155 ms, early 33 ms, late
101 ms, 403 34 ms.

## Parity with the standalone plugins

`xmlrpc` and `comments` mirror **JPKCom Disable XML-RPC 1.0.13** (hooks
unchanged since 1.0.10) and **JPKCom Disable Comments 1.0.15** (internal
comment types since 1.4.2; 1.0.14 with reactions to Notes since 1.2.1): same hooks, priorities, accepted arguments and return
values. Only the callback names (`jpkcom_harden_trim_…`, so both can be active
together without a redeclare) and the text domain differ, plus two documented
exceptions:

- **XML-RPC fault text is an English literal** (`XML-RPC is disabled.`): the
  guard runs at `init` priority 0, before this plugin loads its text domain at
  priority 1, and the body is machine-facing. The `wp_die()` last-resort path
  and the comment-feed refusal use translated strings (they run later).
- **The comment-feed 404 stays `wp_die( …, 404 )`** and deliberately does not go
  through `jpkcom_harden_trim_force_404()`. While `is_comment_feed()` is true
  core routes `wp_die()` to `_xml_wp_die_handler` (7.1.3 `functions.php:3866-3878`),
  so the answer is a 404 **XML** error document, not the theme's 404 template.
  This is the one forced 404 that is not an HTML page.

Carried-over facts (the standalone plugins measured them against WP 7.0.2,
except where a bullet says otherwise; the code comments cite the 7.1.3 lines):

- The 403 is written directly at `init` priority 0: with `XMLRPC_REQUEST`
  defined `wp_die()` dispatches to `_xmlrpc_wp_die_handler()`, which emits
  nothing unless `$wp_xmlrpc_server` exists, and it never calls
  `status_header()`; `xmlrpc.php` creates that object after `init`. The request
  is detected by the `XMLRPC_REQUEST` constant, not by `SCRIPT_FILENAME`.
- `pings_open` false stops `X-Pingback` and the themes' pingback link and, as a
  side effect, refuses trackbacks and incoming pingbacks, independent of
  `self_pingbacks` (which governs outgoing self-pings).
- Support removal runs on `wp_loaded`, not `admin_init`, so REST requests are
  covered. Removing support is not enough for `post`, `page`, `attachment`:
  `WP_REST_Posts_Controller` keeps `comments` in a hardcoded `$fixed_schemas`
  list, hence the `rest_prepare_{post_type}` rewrite to `closed` for every type.
- `comments_array` covers only the template path; the dashboard Activity widget
  needs the `comments_pre_query` short-circuit; the At a Glance line needs the
  zeroed `wp_count_comments`.
- Comment feeds are built by `WP_Query` through `$wpdb` and bypass both comment
  filters, hence the `template_redirect` @0 refusal. `/feed/` is unaffected.
- With `comments` on, `comment_ip` and its flood check act only on block editor Notes, which
  still pass `wp_filter_comment()` (`class-wp-rest-comments-controller.php:795`).
- **Block editor Notes keep working with `comments` on** (since Disable Comments
  1.0.11; up to 1.0.10 they broke, because `rest_endpoints` removed the routes
  and `comments_pre_query` emptied every note query). Notes (core since 6.9)
  are comments of type `note` created and read through `/wp/v2/comments` by
  logged-in users who can edit the post. Core lets them bypass `comments_open()` (7.1.3
  `class-wp-rest-comments-controller.php:595` returns before the `comments_open`
  check at `:633`) and gates them on the post type's `editor` support with
  `notes` (`check_post_type_supports_notes()`, `:2173`), not on `comments`
  support. So the routes stay registered and the `rest_pre_dispatch` gate lets
  only note requests through: the collection with `type` exactly `note` (core's
  own strict `'note' ===`, GET and POST), or the item route for an existing
  comment whose stored `comment_type` is `note` (any method; core refuses a type
  change on update, `:925`) and whose request carries no `id` parameter naming a
  different comment: an `id` in the query string, JSON body or form body must be
  numeric and equal to the route ID. Everything else — no `type`,
  `type=comment`/`all`, `NOTE`, `note,comment`, `type[]=note`, a regular,
  pingback or unknown ID, ID 0, a note's route with `?id=<other comment>` (or
  that `id` in the body), sub-routes, `OPTIONS` — gets the 404.
  `WP_Comment_Query` leaves notes out of every query that does not request
  `all` or `note` (`class-wp-comment-query.php:776-789`), so passing note-only
  queries through exposes nothing else.
- **WordPress 7.2 adds reactions to notes, and they broke with 1.2.0** (measured
  on 7.2-RC6, 2026-12-08, with the `comments` switch on; Disable Comments 1.0.13
  the same). A reaction is a comment of type `reaction` whose parent is a note:
  the editor adds one with POST `/wp/v2/comments` `type=reaction`, removes it
  with DELETE on its item route (core trashes it), and lists them only as the
  `reaction_summary` field of a note, computed by a direct SQL query. Core
  treats them like notes: excluded from every comment query that does not ask
  for them (7.2 `class-wp-comment-query.php:784-789`), from `comment_count` and
  from the feeds, writable only by users who can edit the post
  (`create_item_permissions_check()` treats `note` and `reaction` alike,
  `class-wp-rest-comments-controller.php:546`). With 1.2.0 the gate answered
  every reaction request with the 404, and `comments_pre_query` emptied core's
  own reaction queries: the duplicate check (`:855`), and the cascades in
  `wp_delete_comment()` (`comment.php:1612`) and `wp_trash_comment()` (`:1753`)
  that remove a note's reactions with it - measured: a trashed note's reaction
  stayed approved, a deleted note's reaction was reparented to the post
  (`comment_parent` 0). Since 1.2.1 `jpkcom_harden_trim_comments_note_types()`
  adds `reaction` from 7.2 on (`is_wp_version_compatible( '7.2' )`, which
  ignores the `-RC` suffix), for the gate (collection `type` exactly
  `reaction`, item route of a stored reaction) and for the query short-circuit
  (types all among `note`/`reaction`); before 7.2 core has no such type, and a
  `reaction` request or query is closed as before. Measured after the fix: add
  201, duplicate 409, summary, remove (trash), cascade on trash and delete,
  anonymous POST 401 from core, every non-note request still the 404. With
  Disable Comments 1.0.13 active next to the switch its own gate still answers
  reactions with the 404 - it needs 1.0.14.
- **Internal comment types stay readable** (since 1.4.2 and Disable Comments
  1.0.15; owner decision 2026-12-22: public comments and product reviews stay
  hidden, internal types and the customer's order notes stay visible, identical
  in both plugins). `jpkcom_harden_trim_comments_is_internal_query()` passes a
  query that names only types that are not public. Public: core's types always,
  `review`, `tutor_course_rating`, `ld_review`, `cr_qna`, `tutor_q_and_a`,
  `wpdiscuz_sticky` and the ActivityPub/webmention types (checked against the
  source of 22 popular plugins on 2026-12-22; an unknown type counts as internal
  and becomes visible, so a new public one belongs in here), filter
  `jpkcom_harden_trim_comments_public_types`. The comparison is in lower case and
  only `[A-Za-z0-9_-]+` qualifies, because the database collation ignores case,
  accents and trailing spaces (`Review`, `comment ` and an accented `comment`
  returned the real rows). `WC_Order::get_customer_order_notes()` names no type,
  only the order's `post_id`:
  `jpkcom_harden_trim_comments_open_internal_post_query()` lets an untyped (or
  `all`) query run when `post_id` is an existing post of a type that is not
  viewable (`shop_order`, `shop_order_placehold`), with the public types added to
  `type__not_in`. `post__in` alone, a public post, no post and every mix stay
  closed. The REST gate is unchanged: `/wp/v2/comments` never serves
  `order_note`. Measured 2026-12-22 on 7.2 with WooCommerce 11.4.1, order tables
  on and off: order screen, REST order notes v1 to v4, My account and order
  tracking (guest and customer) show the notes; product page, review screen,
  WooCommerce and Store API reviews, dashboard, feeds and `/wp/v2/comments` show
  no public comment. The same with the switch, the standalone plugin and both.
- **`rest_pre_dispatch` sees the request before routing.** `dispatch()` applies
  the filter (`class-wp-rest-server.php:1079`) and only then matches the route
  (`:1096`), so URL parameters such as `id` are not set yet; a batch sub-request
  is passed with them cleared (`:1860-1866`). The gate parses `get_route()`
  itself the way core matches it (`@^…$@i`, `:1172`): case-insensitive, and `$`
  also matches before a trailing newline. `get_comment()` of an empty ID falls
  back to the global `$comment`, hence the `id > 0` check. The route ID is not
  the ID the controller uses, though: it reads `$request['id']`
  (`class-wp-rest-comments-controller.php:435`, `:480`, `:873`, `:918`,
  `:1042`, `:1066`), and `WP_REST_Request::get_param()` takes the JSON body,
  then the form body (POST, PUT, PATCH, DELETE), then the query string, and the
  URL parameters only last (`class-wp-rest-request.php:362-384`, `:408-418`).
  `/wp/v2/comments/<note>?id=<comment>` — or `rest_route=` with that `id`, or
  `{"id":…}` as the body — would pass a route-only check and load the other
  comment, which an anonymous visitor may read when it is approved on a public
  post (`check_read_permission()`, `:1944-1951`), and which the post's author or
  an administrator may update or delete. The gate therefore also reads
  `get_param( 'id' )`: before routing the URL parameters are empty, so this is
  exactly the value core will prefer later. Absent, or numeric and equal to the
  route ID, it passes; anything else gets the 404. The 404 goes out
  through `rest_convert_error_to_response()`, not as a `WP_Error`: in a batch the
  pre-dispatch result reaches `rest_post_dispatch` unconverted (`:1894`), where
  `rest_send_allow_header()` calls `get_matched_route()` on it — a fatal on
  `WP_Error`. The message is core's string in the default text domain (no
  `jpkcom-harden-trim` domain, deliberately not in the `.pot`), so it is
  byte-identical to core's missing-route answer in every locale.
- **Comment counts reach the feeds through `get_comments_number()`.** `/feed/`
  prints `<comments>`, `<wfw:commentRss>` and `<slash:comments>` when
  `get_comments_number() || comments_open()` (`feed-rss2.php:91`, `:112-114`),
  Atom the `replies` links and `<thr:total>` (`feed-atom.php:98-102`). Filtering
  it to `0` removes them and the themes' "N comments". Notes are unaffected:
  core excludes them from `comment_count` (`comment.php:3138`).
- The three bullets above were read in the 7.1.3 source and then measured on a
  running WordPress 7.1.3 (2026-10-20, harden-trim.ddev.site) for the
  `comments` switch, for Disable Comments 1.0.11 and with both active: Notes
  over REST as admin and as an editor (create 201, list
  `?post=<id>&type=note&status=all&context=edit` 200, reply 201, get 200,
  resolve/update, delete) and in the block editor itself (headless Chromium:
  note added through the Notes UI, still listed after reload); anonymous note
  access refused by core (401); every non-note `/wp/v2/comments*` request
  answered with a 404 byte-identical to core's missing-route answer; `/feed/`
  and Atom without `<comments>`, `<wfw:commentRss>`, `<slash:comments>`,
  `rel=replies`, `<thr:total>`; `get_comments_number()` 0 while the stored
  `comment_count` is 1; `debug.log` empty. Attack check of the note-route `id`
  override (`?id=<regular comment>`, via `?rest_route=`, JSON body, form body):
  all 404 with each gate; without any gate the regular comment came back with 200.
- **Deliberate, documented:** the query-string comment feeds
  (`?feed=comments-rss2`, `?p=N&feed=rss2`) get the 404 from the
  `template_redirect` @0 guard before `redirect_canonical()` (priority 10) would
  301 them to a pretty URL that would 404 too (owner decision 2026-10-20: keep);
  the REST index at `/wp-json/` lists the comment routes again, inherent to
  keeping them for Notes; `OPTIONS` on them answers the 404, where the removed
  routes used to give core's empty 200 (`rest_handle_options_request()`,
  `rest-api.php:837`, priority 10).
- **JPKCom Disable Comments 1.0.10 or older next to the switch breaks Notes
  again**: its `rest_endpoints` removal and unconditional `comments_pre_query`
  short-circuit act regardless of this plugin. With 1.0.11 next to it both
  gates agree (same priority, same decision), so the answer is unchanged. Up to
  1.0.14 it hides order notes even with this switch.
- **Stored status (documented, deliberate):** with support removed
  `get_default_comment_status()` returns `closed` for a new post and Quick Edit
  stores `closed`; both survive switching the feature off. README and the switch's
  description say how to reopen the posts (decision 2026-12-22: not changed,
  because reopening everything would invite spam).

**Maintenance rule:** a behaviour fix in either standalone plugin must be carried
over here (the reverse is the owner's call). Keep the mirrored versions above
current and port the matching cases of their `tests/test-hooks.php` into
`tests/test-features-sitewide.php`. If a WordPress release changes a core fact
listed here, parity still wins: copy the standalone behaviour, record the
difference in this section and tell the owner.

**Multisite:** like every presentation hook, these hooks are registered once from
the settings of the site the request boots on and follow that site after
`switch_to_blog()`. The settings themselves are per site.

---

## Core facts and pitfalls (WP 7.1.3)

- `adjacent_posts_rel_link_wp_head` and `wlwmanifest_link` are not hooked in
  7.1 (`wp-includes/default-filters.php`), so there is deliberately no switch.
  `wp_oembed_add_host_js()` is an empty stub (`embed.php:387`).
- Emoji: detection script `default-filters.php:359`, styles `:378`, feed and
  mail staticize `:261`, `:268`, `:274`.
- RSD and REST link removal must stay **global**. Site Health's HTTPS check
  fetches the home page and compares it (`https-detection.php:153`,
  `bad_response_source`); a role- or front-end-scoped removal would make the
  fetched HTML differ.
- `wp_functionality_constants()` (`default-constants.php:376`, called from
  `wp-settings.php:633` right after `plugins_loaded`) defines
  `AUTOSAVE_INTERVAL` (`:380`) and `WP_POST_REVISIONS` (`:391`) only if
  undefined. A plugin may `define()` them at file load; wp-config wins.
- `AUTOSAVE_INTERVAL = 0` does not disable classic autosave (it saves on every
  heartbeat tick), so only positive values are offered.
- Revisions: limit 0 stops new revisions but deletes nothing; N > 0 prunes on
  the next changed save. `wp_revisions_to_keep` is applied at
  `revision.php:835`.
- Heartbeat: `heartbeat_settings` is applied once, when `wp_scripts()` is first
  built (`script-loader.php:876`). Core guards the call with
  `did_action( 'init' ) &&` (`:866`): if `wp_scripts()` is built before
  `init`, the filter is not applied early, it is skipped. Attaching the filter
  at plugin load is simply the earliest safe point; the callback checks roles
  when it runs. The block
  editor forces `interval(10)`; only `minimalInterval` overrides it
  (`heartbeat.js:72`, `:155`). 120 s is the documented safe maximum (longer
  breaks post locks). Deregistering `heartbeat` drops `autosave` and
  `wp-auth-check` with `_doing_it_wrong`; hence `disabled` neutralises the
  script source instead.
- `is_post_embeddable` (`embed.php:350`, `:573`) suppresses discovery and
  oEmbed data, but `/embed/` still renders: needs the `template_redirect` gate.
- `wp-embed.js` is only enqueued when content contains a WP post embed.
- `WP_Query::set_404()` (`class-wp-query.php:1843`) keeps `is_feed`, keeps
  `is_embed` (not in `init_query_flags()`, `:502`) and keeps the queried
  posts. `template-loader.php` runs `do_feed()` while `is_feed()` is true and
  checks `is_embed` before `is_404`; a theme without a 404 template falls back
  to the index loop. Every forced 404 (`/embed/`, `?author=N`, also
  `?author=N&feed=rss2`) therefore goes through `jpkcom_harden_trim_force_404()`
  in `features.php`, which also clears feed, embed, posts, queried object and
  the globals `$post` / `$authordata`. On a feed request `WP::send_headers()`
  (`class-wp.php:471-476`) has already set the feed Content-Type before
  `template_redirect`, so `force_404()` sets it back to core's HTML value
  (`html_type`; charset `blog_charset`, `:468`) unless headers are sent.
  Last, it rebuilds Rank Math's cached `Paper` when that class is loaded (see
  "SEO integrations" under Authors).
- Current user is reliable from `$wp->init()` (just before `init`).
- `wp_is_block_theme()` (`theme.php:4363`) is valid at and after
  `after_setup_theme`; block-theme gates evaluate lazily.
- `wp_login_errors` (`wp-login.php:1234`), `rest_jsonp_enabled`
  (`class-wp-rest-server.php:316`), `x_redirect_by` (`pluggable.php:1537`),
  `wp_sitemaps_add_provider` (`class-wp-sitemaps-registry.php:50`),
  `wp_supports_ai` (`ai-client.php:37`), `should_load_remote_block_patterns`
  (`block-patterns.php:299`).
- 7.1 news: outgoing pings are off outside `production`; same-site pingbacks
  may be auto-approved; the `wp-tooltip` style depends on dashicons.

---

## Random content redirects (WP 7.2)

Read in the 7.2 source and measured on 7.2-RC6 (harden-trim.ddev.site, single
site, pretty permalinks, no persistent object cache, 2026-12-14): switch on →
no random rules, `/random/` and `/random/category/uncategorized/` 404, `?random`
200 (ignored); switched off with `wp harden-trim set` → after the next request 5
random rules, all three 302 with `X-Robots-Tag: noindex, follow`; deactivation
→ rules dropped, regenerated with the random rules on the next request;
reactivation → record `'0'`, rules without them again; `?random&author=1` 404
with the switch off; no line of the plugin in `debug.log`.

- **Not a REST endpoint.** A front-end 302 to a random published post:
  `/random/` (base `WP_Rewrite::get_random_base()`, translated with the site
  locale: `zufall` in de_DE and de_DE_formal; the option `wp_random_base`
  overrides it), the base in front of author, taxonomy and post type archives
  (`class-wp-rewrite.php:1578-1650`), and the public query var `random` on any
  home or archive URL, also with plain permalinks (`class-wp.php:19`; `:755`
  `handle_random()`, called from `WP::main()` at `:1082`). The redirect runs on
  `template_redirect` @100 (`wp_random_content_redirect()`, `query.php:1826`)
  with `nocache_headers()` and `X-Robots-Tag: noindex, follow`. Eligible: post
  types with `randomable`, default `publicly_queryable && has_archive`
  (`class-wp-post-type.php:608`), plus `post`. No core block or link helper
  uses it.
- **Cost.** Normally 50 random IDs by primary key, up to three tries
  (`query.php:1451`, `:1720`). When they miss (a small archive of a large site)
  it reads every eligible post with `ORDER BY RAND() LIMIT 1000` (`:1771`) and
  caches that pool for 10 minutes in the object cache, with a lock; without a
  persistent object cache neither pool nor lock outlives the request. The pool
  key is the SQL, so every query-var combination is its own pool. Uncacheable
  by design. That, not a vulnerability, is the reason for the switch.
- **Off switch:** only the filter `wp_enable_random_content_redirect`
  (`query.php:1285`, default true), read by `handle_random()`,
  `wp_is_random_content_query()` and when the rewrite rules are generated.
- **Rewrite rules.** Changing the filter's answer needs a flush (core says so in
  the filter's docblock). Stale rules keep `/random/` → `index.php?random=1`,
  which then renders the blog home with 200. So
  `jpkcom_harden_trim_sync_random_rules()` runs on `wp_loaded` on every request:
  the request's state is "this plugin's named callback is registered on the
  filter" (`'0'`) or not (`'1'`); when that differs from the per-site option
  `jpkcom_harden_trim_random_rules` (autoload), `flush_rewrite_rules( false )`
  (soft, no .htaccess) runs and the option is updated. That one comparison
  covers the form, presets, import, CLI, constants, the settings filter, the
  kill switch and the update from 1.2.x (no record yet → one flush). **Only the
  plugin's own callback counts**, never the filter's whole answer: another
  plugin's filter is its business, and a filter that answers per request would
  otherwise cause a flush per request. Before 7.2
  (`wp_is_random_content_redirect_enabled()` missing) neither filter nor sync
  does anything; status reason `unsupported`.
- **Deactivation** cannot flush (the deactivating request still has the
  filter). Where the record is `'0'` it deletes `rewrite_rules` (core
  regenerates them lazily, without the plugin) and always deletes the record;
  network-wide on every site (`get_sites()` with `number` 0). Uninstall deletes
  the record on every site too.
- **Interplay with `block_author_enum`:** `?random&author=N` is refused by the
  author guard (`template_redirect` @0, `$wp->query_vars['author']`) before the
  redirect @100 runs: `force_404()` nulls `post`, and `set_404()` resets
  `is_random` (it is in `init_query_flags()`), so `wp_random_content_redirect()`
  returns early. `/random/author/<nicename>/` sets `author_name` and is not
  covered, like `/author/<nicename>/` itself.

---

## Constants

Per setting: `JPKCOM_HARDEN_TRIM_` + the schema key in upper case (for example
`emoji` → `JPKCOM_HARDEN_TRIM_EMOJI`). Bool via
`filter_var( ..., FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE )`; enums
exact strings; ints from the allowed list; role lists an array or comma string.

| Constant | Value | Purpose |
|----------|-------|---------|
| `JPKCOM_HARDEN_TRIM_VERSION` | matches header `Version:` | Plugin version |
| `JPKCOM_HARDEN_TRIM_FILE` | `__FILE__` of the main file | Plugin file |
| `JPKCOM_HARDEN_TRIM_PATH` | `plugin_dir_path( __FILE__ )` | Base path for modules and assets |
| `JPKCOM_HARDEN_TRIM_URL` | `plugin_dir_url( __FILE__ )` | Base URL for assets |
| `JPKCOM_HARDEN_TRIM_CORE_CONSTANTS_AT_LOAD` | array | Core constants already defined when the plugin file loads (`WP_POST_REVISIONS`, `AUTOSAVE_INTERVAL`, `DISALLOW_FILE_EDIT`, `WP_AI_SUPPORT`), so the UI can tell a site-set constant from one this plugin defined |
| `JPKCOM_HARDEN_TRIM_DISABLE_ALL` | undefined | Kill switch: a true boolean value registers no feature hooks; the settings page stays reachable. Parsed with `filter_var( FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE )` like every boolean constant, so `'false'`, `'off'`, `'no'` and `'0'` do not kill; an unparseable value is ignored and named in the invalid-constants notice (`jpkcom_harden_trim_kill_switch_state()`) |
| `JPKCOM_HARDEN_TRIM_IMPORT_MAX_BYTES` | `65536` | Upper bound checked before an import file is read |
| `JPKCOM_HARDEN_TRIM_ABILITIES` | undefined | `false` suppresses the ability registration. The feature kill switch does not |
| `JPKCOM_HARDEN_TRIM_ABILITY_CATEGORY` | `jpkcom-site` | Ability category, registered first-wins |
| `JPKCOM_HARDEN_TRIM_ABILITY_INPUT_KEYS` | map | Top-level input keys per ability, cross-checked against the registered schema by the tests |

---

## File structure

```
jpkcom-harden-trim/
├── jpkcom-harden-trim.php           ← Main: header, constants, textdomain, updater, module loading, activation
├── uninstall.php                    ← Deletes the option, notice and updater transients (every site on multisite)
├── includes/
│   ├── settings-schema.php          ← Schema, defaults, presets (single table)
│   ├── settings-store.php           ← Read/merge/sanitise/write, constant resolution, exemption
│   ├── features.php                 ← jpkcom_harden_trim_register_features() and shared helpers (loaded first)
│   ├── authors.php                  ← Authors: ActivityPub pause, per-user flags, marker, archive decision (required at file load)
│   ├── authors-placeholders.php     ← Authors: placeholder accounts, login guards (required at file load, guards hooked there)
│   ├── authors-slugs.php            ← Authors: slug rules, random slug, multisite policy resolver, bulk repair
│   ├── authors-sitemap-provider.php ← Authors: `jhtbylines` sitemap provider (loaded lazily on `init`)
│   ├── features-performance.php
│   ├── features-head.php
│   ├── features-privacy.php
│   ├── features-authors.php         ← Authors: archive gate, slug enforcement, byline rewrite
│   ├── features-authors-seo.php     ← Authors: Rank Math, Yoast SEO, The SEO Framework
│   ├── features-security.php
│   ├── features-crawlers.php        ← AI crawlers (robots.txt rules, 403) and short 404 for scanner paths
│   ├── features-sitewide.php        ← xmlrpc and comments switches (parity with the standalone plugins)
│   ├── admin-page.php               ← Settings screen, save and preset handlers
│   ├── admin-authors.php            ← Authors section: note, warnings, user table, bulk, placeholders (wp-admin)
│   ├── admin-profile.php            ← "Author URL" profile field (wp-admin)
│   ├── import-export.php            ← Export download, import
│   ├── status.php                   ← jpkcom_harden_trim_status(): effective value, source, lock, acts/reason per key
│   ├── cli.php                      ← `wp harden-trim` (loaded under WP-CLI only)
│   ├── cli-authors.php              ← `wp harden-trim placeholder|byline|archive|slug` (WP-CLI only)
│   ├── abilities.php                ← Abilities API: jpkcom-harden-trim/get-status
│   └── class-plugin-updater.php     ← GitHub updater (namespace JPKComHardenTrimGitUpdate)
├── assets/                          ← admin CSS/JS (settings screen only), banners
├── languages/                       ← .pot, .po/.mo/.l10n.php for de_DE and de_DE_formal
├── tests/                           ← Standalone test-*.php, no WordPress required
├── .github/workflows/               ← ci.yml, release.yml, dependabot-auto-merge.yml
├── .github/docs-page.{html,lua}     ← template and filter for the documentation page on gh-pages
├── phpdoc.xml, README.md, CLAUDE.md, LICENSE, .gitignore
```

---

## WP-CLI (`includes/cli.php`, since 1.2.0)

`wp harden-trim status|get|set|reset|presets|preset|export|import`. Loaded only when `WP_CLI` is
true, together with `import-export.php` (which is otherwise `is_admin()`-only). Every path is the
settings page's own: `jpkcom_harden_trim_sanitize_value()` for a value,
`jpkcom_harden_trim_save_settings()` for every write, `jpkcom_harden_trim_apply_preset()`,
`jpkcom_harden_trim_parse_import()` / `jpkcom_harden_trim_export_payload()`. Nothing is re-derived.

**Stricter than the form, deliberately.** The form stores what it can and reports the rest in a
notice; a shell command cannot be "corrected afterwards" by someone reading a notice, so the
command refuses instead and writes nothing:
- a value `jpkcom_harden_trim_sanitize_value()` rejects (the message names the accepted values);
- an empty string for a switch (`filter_var( '', FILTER_VALIDATE_BOOLEAN )` would quietly store
  `false`);
- a role slug that does not exist (the store would drop it and keep the rest);
- a key locked by a plugin or core constant (`set`; `reset` skips it with a warning);
- `block_library_css` / `global_styles` while the active theme is a block theme: the settings
  page disables those fields and keeps their stored value (`handle_save()`), so `set` refuses and
  `reset` skips them. `preset` never touches them anyway; `import` stores them, as the page's
  import does;
- `author_slugs` / `author_slug_self_service` on a multisite sub-site, i.e. while
  `jpkcom_harden_trim_author_slug_policy()['reason']` is `main_site` (also under the kill switch;
  `cli.php` reads the policy itself, because `admin-page.php`'s
  `jpkcom_harden_trim_slug_policy_reason()` is not loaded under WP-CLI): the settings page disables
  both fields and keeps their stored value (FR-1), so `set` refuses after the constant lock and
  the block-theme check, naming the reason and `--url=<main site URL>`, and `reset` (single keys
  and `--all`) skips them with a warning. Both keys are in the preset `$never` list, so `preset`
  never touches them; `import` stores them, as the page's import does, with a warning that the
  main site decides (after the locked-key warning, never both). `get` prints this site's own
  value and warns that the main site decides, naming the value in effect (the policy's: the main
  site's, or `core` / `false` under the kill switch), like its core-constant warning; for a key a
  valid `JPKCOM_HARDEN_TRIM_<KEY>` constant locks it does not warn: the policy reads the constant
  before the main site (`authors-slugs.php:373-395`), so the printed value is the constant's and
  is the one in effect (under the kill switch nothing acts and `get` prints the constant's value,
  as for every locked key); `status`
  already reports `main_site` with the main site's value. Reason `network`, the main site and a
  single site are unchanged. Pinned by `tests/fixture-cli-subsite.php` (one process per constant
  combination, run from `test-cli.php`).

Flags are read with `WP_CLI\Utils\get_flag_value()`, never `isset()`: WP-CLI stores `--no-force`
as `force => false`, so `isset()` would turn `--no-force` into an overwrite and `--no-all` into
`--all`.

`import` follows the settings page exactly instead (keys missing from the file keep their stored
value, rejected keys are warned and left, an unknown role is reported as dropped while the rest of
the list is applied, locked keys are stored with `$keep_locked = false` and a warning that the
constant still wins). After every write the command warns when a constant decides
(`jpkcom_harden_trim_unfiltered_settings()` differs from what was stored), when the
`jpkcom_harden_trim_settings` filter returns something else (evaluated after the write, so a
callback a theme adds late counts here but not on a normal request; the message says "as evaluated
now"), and when the kill switch is on. `get` warns when a core constant decides instead of the
setting. Nullable ints take the word `default`
for null. Output is English (WP-CLI itself is not localised); no gettext calls, so nothing in
`cli.php` enters the catalogue. Multisite: per site via the global `--url`.

### Authors commands (`includes/cli-authors.php`, since 1.3.0)

Four more command groups, loaded only under WP-CLI after `cli.php`:
`wp harden-trim placeholder list|create|update|delete`, `byline get|set`,
`archive get|set`, `slug get|set|audit|protect-all`. They call the settings
page's and profile field's own functions (`jpkcom_harden_trim_save_placeholder()`,
`_delete_placeholder()`, `_apply_byline()`, `_apply_archive_override()`,
`_slug_violation()`, `_random_slug()`, `_slug_from_name()`,
`_protect_all_slugs()`), re-derive nothing, are English without gettext, and
work per site through `--url`. The CLI has no current user, so capability
checks do not apply; the network-wide rules do.

| Command | Refused (writes nothing) |
|---|---|
| `placeholder create` / `update` | kill switch, ActivityPub pause, `byline_placeholders` off, no `--display-name` (create), nothing to update, `--author-page` not a bool, a slug rule (names the rule) |
| `placeholder delete` | ActivityPub pause or a non-placeholder, and while any site maps a user to it (names the sites). **Does not** check the kill switch or the switch: it is a clean-up |
| `byline set` | kill switch, pause, `byline_placeholders` off, target is a placeholder, user not a member of this site, target neither a placeholder ID nor `self` |
| `archive set` | kill switch, pause, `author_archives` not `restricted` (the admin user table stores overrides in any mode; the command names the governing key, ruling R23), a placeholder user (its archive is the page flag), non-member |
| `slug set` / `protect-all` | kill switch, pause, plugin not network-active (multisite), `author_slugs` not `protected` (on a sub-site the main site's mode; the message says `--url` of the main site), and for `slug set` **any sub-site on multisite** (slugs are network-wide, the main site decides; `protect-all` is a network-wide operation, a super-admin action on the settings page, and runs from any site: ruling of the final review), not exactly one of `<slug>`/`--random`/`--from-name`, a placeholder user (use `placeholder update`), a rule break (the specific rule message, not the generic R17 one), a result WordPress did not store. `protect-all` confirms with the count first (`--yes`), and ends in an error with the failed `user:<id>`s when any could not be changed |

Reads (`list`, `get`, `audit`) always work. `<user>` resolves as WP-CLI's own
fetcher: a numeric argument is an ID ONLY (never a login that looks like a
number), an e-mail address is tried as e-mail then as login, anything else as
login. A boolean flag goes through `jpkcom_harden_trim_cli_flag_bool()`
(`get_flag_value()`), a string flag that needs a value errors without one.
`byline get` marks a stale mapping and one that is inactive because the switch
is off. Under the kill switch only `placeholder delete` writes (ruling R23).

## Abilities API (`includes/abilities.php`, since 1.2.0)

One read-only ability, `jpkcom-harden-trim/get-status`, in the category `jpkcom-site` (first-wins
through `wp_has_ability_category()`). It returns `jpkcom_harden_trim_status()` (`includes/status.php`),
the same function `wp harden-trim status` prints, so the two cannot disagree.

**Why this ability and not a boolean per switch:** its value is the silent cases. A switch can be on
and do nothing, and a value can come from somewhere the settings page does not edit (`source`:
`constant`, `filter`, `core_constant`; the filter is checked before the constant, because it runs
after the constants and may replace their value).

**Every `reason` mirrors a gate in the feature code; a paraphrase that diverges is the defect class
to watch.** The external review of 1.2.0 found four such divergences before release, all fixed and
pinned by `tests/test-status.php`:
- `kill_switch`, `core_constant` (a core lock from the load-time snapshot, **or** a
  `DISALLOW_FILE_EDIT` / `AUTOSAVE_INTERVAL` that another plugin's file body defined after the
  snapshot: `features-security.php` / `features-performance.php` skip when the constant exists; only
  counted when the setting is active and the constant differs from it, because core defines
  `AUTOSAVE_INTERVAL` itself and the plugin's own definition equals the setting);
- `block_theme` for `block_library_css` / `global_styles`;
- `plain_permalinks` for `block_author_enum` (`jpkcom_harden_trim_is_author_enum_request()` needs a
  permalink structure);
- `unsupported` for `random_content` while core lacks `wp_is_random_content_redirect_enabled()`
  (before 7.2; `features-security.php` registers nothing then). After `off`, so a switched-off
  value still reports `off`;
- `unused` for `app_password_roles` outside `roles` mode, and for `exempt_roles` while no
  role-scoped feature acts. In `roles` mode an **empty** list acts: nobody may use application
  passwords, administrators included (the settings page warns about exactly that);
- Crawlers (1.4.0), all after `off`: `home_path`, `static_robots` and
  `plain_permalinks` (`jpkcom_harden_trim_robots_state()`) for `block_ai_training`
  and `block_ai_search`; before them `unused` for a group the agents filter left
  without tokens, and for `refuse_ai_agents` while no active group has a token sent
  in the User-Agent (without a group the registrar adds no hook). The robots state is evaluated once per
  status call and only while a group is on. The 403 acts whatever the robots state;
- Authors (1.3.0), in `match` order after `kill_switch`: `activitypub` for every
  key of group `authors` while `jpkcom_harden_trim_authors_paused()` (the registrar
  returns before any hook); `unused` for `author_archive_roles` outside
  `restricted` mode (inside it an EMPTY list acts, so the arm sits before `off`,
  like `app_password_roles`) and for `author_slug_self_service` unless the slug
  POLICY mode is `protected` (the main site's mode on a sub-site, not this
  site's `author_slugs`); `main_site` for BOTH slug keys on a multisite sub-site:
  `acts: false` there means "decided by the main site", and `value` shows the
  main site's value while `source` stays this site's own (under the kill switch
  the reason is `kill_switch`, the first arm, and `value` is the policy's `core`
  / `false`, matching the disabled fields of the settings page); `network` for both
  slug keys when the plugin is not network-active (slug protection is off on
  the whole network). The order inside the `match` is `kill_switch`,
  `activitypub`, `core_constant`, the two role-list arms, `main_site`, `network`,
  the self-service `unused` arm, `off`, then the rest. The abilities `group`
  enum gained `authors` and the `reason` enum the four new codes; `wp harden-trim
  status` documents them.
- `off` for an inactive value (`jpkcom_harden_trim_is_active_value()`). `source = filter` is
measured, not assumed: `jpkcom_harden_trim_unfiltered_settings()` repeats the store's two steps
before the filter and compares. A core-locked key keeps the plugin's value in `value` (core does not
change it either) and reports the core constant in `core_value`. Role exemption is per user and is
not folded into `acts`; `role_scoped` and `exempt_roles` say where it applies.

- **Capability `manage_options`** (filter `jpkcom_harden_trim_ability_capability`): the answer
  describes how the site is hardened. Listing abilities over REST is still `read`-gated by core, so
  any logged-in user can read the label, description and schemas, not the answer.
- **`required_capabilities` (WordPress 7.2, since 1.2.1).** The registration loop also declares the capability as `required_capabilities`: `jpkcom_harden_trim_ability_required_capabilities()` returns `[ jpkcom_harden_trim_ability_capability_name() ]`, the same filtered value the permission callback checks. Core checks each declared capability with `current_user_can()` before the permission callback, which stays; on a missing one `wp_ability_permission_result` receives `false`. The REST list and `wp_get_abilities()` accept `has_required_capabilities=true` and then return only what the current user may run, and every REST item carries a `required_capabilities` field.
  - **Read once, at registration.** The registry initialises at the earliest during `init`, so a filter callback added in a plugin file or a theme's `functions.php` counts. One added later still reaches the permission callback and can narrow the capability there, but it cannot loosen it below the declared one, because core checks both.
  - **Only on 7.2.** Gated on `method_exists( 'WP_Ability', 'get_required_capabilities' )`. On 7.1 `WP_Ability` reports the unknown property through `_doing_it_wrong()` (measured on 7.1.5 and 7.0.3: the notice comes, the ability still registers), so nothing is declared there.
  - **A blank capability declares nothing.** Core throws on a list that holds an empty or whitespace-only string, and the whole registration would fail; the permission callback still refuses everyone in that case.
  - Tests: `tests/test-required-capabilities.php` runs in three processes (no `WP_Ability`, the 7.1 shape, the 7.2 shape) and asserts, for every filter value, that the declared list is exactly the capability the permission check asks `current_user_can()` for. Red against 1.2.0. Measured on 7.2-RC6 with a subscriber, contributor, author and administrator: the `has_required_capabilities` list, the REST list and the set the plugin's own permission callback allows were identical for every role; on 7.1.5 (multisite) the plugin registers without `_doing_it_wrong()`.
- **Input schema:** no `properties` key, `additionalProperties => false`, top-level
  `default => (object) array()`. An empty `stdClass` for `properties` is an anonymous fatal in core
  and `[]` is invalid JSON Schema; this shape is the only one that refuses every key cleanly.
- **Annotations explicit** (`readonly` → GET-only run route), `show_in_rest`, `public`,
  `mcp.public`; filter `jpkcom_harden_trim_ability_meta`.
- **`JPKCOM_HARDEN_TRIM_ABILITIES = false`** suppresses registration. Read like every boolean
  constant (`filter_var( …, FILTER_NULL_ON_FAILURE )`): `'false'` and `'off'` work, a non-boolean
  value is ignored and listed by `jpkcom_harden_trim_invalid_constants()`. **`JPKCOM_HARDEN_TRIM_DISABLE_ALL`
  does not**: the ability is how to see that the kill switch is on, so the two registration hooks
  are added at file load whatever it says (`tests/fixture-kill-switch.php` excludes exactly those two
  from its "no feature hooks" count and reports them separately).
- **Throwable boundary:** a Throwable while reading becomes `WP_Error` with status 500 and a message
  saying repeating the call will not help. No log line, because the plugin promises no PHP notice in
  any mode.
- **Texts stay English** in every language, as in every JPKCom plugin's abilities: they are listed
  in the catalogue and deliberately untranslated. Do not read an empty `msgstr` on an
  `abilities.php` string as a backlog.

## Settings screen

**Settings → Harden & Trim** (`add_options_page`, `manage_options`) plus a
"Settings" link in the plugin row. Sections: Performance, Clean up `<head>`,
Privacy, Authors, Security, Crawlers and scanners, Roles, then (own forms below the main one) the
Authors user table, Placeholders, Presets, Import / Export. The Authors section
always shows the ActivityPub note, and warns for: paused, `restricted` with an
empty role list, `protected` without `hide_rest_users`, `%author%` in the
permalink structure while `restricted` or placeholders are set and the section
is not paused (posts of hidden authors answer 404, since 1.3.1; like its siblings
also shown under the kill switch, as a preview of what applies without it) and while placeholders are on
(the URL carries the real slug), and stale byline mappings. Core `form-table` markup;
admin CSS/JS load only on this screen. Per field: label, one-sentence
description linked with `aria-describedby`, and badges (*Changes appearance*,
*Affects editors*, *Locked by wp-config.php*, *Not available with block
themes*, *Global, role exemption does not apply*). Locked fields are disabled
and show the constant and its value; locked keys keep their stored value on
save.

Below the Crawlers table `jpkcom_harden_trim_render_crawlers_extras()` prints at
most one warning while a group is on (`home_path`, `static_robots`,
`plain_permalinks`, or permalinks containing `index.php`, where the plugin cannot
see whether the server passes /robots.txt on), the Bing note, the agents of both
groups and, while a group is on, the note on a subdirectory network's main site
(only where the rules act) and a readonly field without a `name` holding the rules
for copying.

Unlocked fields render the **stored** value, not the effective one, so a value
changed by the `jpkcom_harden_trim_settings` filter is never written into the
option by a plain Save. Such fields get the badge *Changed by a filter* and a
note naming the value in effect.

Write paths: `admin_post_jpkcom_harden_trim_save`, `_preset`, `_export`,
`_import`, and for Authors `_authors_users` (user table: archive override and
mapping per user, `manage_options`, a non-placeholder member of this site; refused with `authors_disabled` under the kill switch, like WP-CLI `archive set` / `byline set`, and ignored while paused),
`_protect_slugs` (bulk), `_placeholder_save` and `_placeholder_delete`. Each does the capability check → `wp_die( ..., 403 )`,
then `check_admin_referer()`, then the sanitiser, then `wp_safe_redirect()` with
a fixed message code. The capability is `manage_options`, except for the bulk
(`jpkcom_harden_trim_can_bulk_slugs()`: `is_super_admin()` on multisite) and the
placeholder handlers on multisite (`manage_network_users` for create, edit and
delete; `manage_options` only for the per-site page flag). Codes map to strings;
unknown codes are ignored.

**Multisite sub-site (FR-1).** `author_slugs` and `author_slug_self_service`
follow the main site (`jpkcom_harden_trim_slug_policy_reason()` = `main_site`):
the fields are disabled, show the policy value with the badge *Set by the main
site* and a note, never the *Changed by a filter* note, and `handle_save()` keeps
their stored value as it does for block-theme keys (a constant lock comes
first). WP-CLI follows the same rule: `set` refuses both keys there, `reset` skips them, `get`
and `import` warn (see "WP-CLI"). This holds under the kill switch too (open item 1): the policy keeps
reason `main_site` on a sub-site there, and the fields show the value in effect,
the core default (`core`, self-service off), because nothing acts and the main
site is not read; the kill-switch notice says so. The main site keeps both
fields editable under the kill switch. With reason `network` (plugin not network-active, also on the main
site) the fields stay editable and the Authors section warns that author URL
settings need network activation. The `hide_rest_users` warning reads the
policy mode, not this site's value. Import still stores both keys, as it stores
block-theme keys.

## Export and import

Export: `jpkcom-harden-trim-settings-YYYY-MM-DD.json` with
`{ "plugin", "schema": 1, "version", "settings" }`, stored values only, no site
URL, no user data. Import: file upload (≤ `JPKCOM_HARDEN_TRIM_IMPORT_MAX_BYTES`,
default 64 KB, named in the UI via `size_format()`; checked with
`is_uploaded_file()`) or pasted JSON; checks `plugin` and `schema`, known keys
only, every value through the sanitiser, roles validated against `wp_roles()`.
The notice reports "N applied, M rejected" with the rejected keys. Locked keys
are stored; the notice says the constant still wins.

## Uninstall

`uninstall.php` deletes the option, the random content rules record
(`jpkcom_harden_trim_random_rules`) and leftover notice transients on every site
on multisite, and the family updater's cache (`jpk_git_update_<md5 of the plugin
directory>` plus `_fail` and `_lock`): once as site transients, which is where
the updater keeps them since 1.0.1, and per site as transients, where 1.0.0 kept
them. Deactivation keeps the option; it only hands stripped rewrite rules back
to core (see "Random content redirects (WP 7.2)"). This is the first family plugin
that cleans up on uninstall.

Authors data (1.3.0), see "Authors data": per site (every site on multisite)
the blog-prefixed user options `jpkcom_harden_trim_author_archive`,
`jpkcom_harden_trim_byline` and `jpkcom_harden_trim_placeholder_page` of every
user (`delete_metadata( 'user', 0, <prefix><name>, '', true )`); once, the
placeholder accounts, then the marker meta of every user, then the site
transients `jpkcom_harden_trim_activitypub` and `jpkcom_harden_trim_activitypub_lock`. A placeholder is deleted only when
it owns **no post of any type or status on any site** (one direct `COUNT` per
site over `post_author`, drafts, trash, revisions and auto-drafts included,
counted for every placeholder before anything is deleted); single site
`wp_delete_user()`, multisite `wpmu_delete_user()` (the file loads
`wp-admin/includes/user.php` and `ms.php` itself). One that owns posts is kept
silently and **nothing is reassigned**; its marker goes with all the others
(it keeps `'*'`, no e-mail, no role). The plugin is not loaded at uninstall, so
none of its own guards can block the deletion. **Rewritten slugs
(`user_nicename`) are never touched**: irreversible by design.

---

## Localisation

Every user-facing string goes through `__()`/`esc_html__()`/`esc_attr__()`
under `jpkcom-harden-trim`. English source; `de_DE` (du) and `de_DE_formal`
(Sie) ship in `languages/`. `tests/test-i18n.php` fails when a single-line
gettext call is missing from the `.pot`, when the `.mo` or the `.l10n.php`
holds a different translation than the `.po` for any entry (core serves the
`.l10n.php` first, so a fix in the `.po` alone changes nothing on a site), and
when a `de_DE_formal` translation uses a du form (pronouns, possessives, and
du imperatives: a seed list plus every `<verb>en Sie` the formal catalogue
uses) or a `de_DE` translation a mid-sentence `Sie`/`Ihr…`/`Ihnen`. A new du
imperative outside that lexicon is not caught; add it to `$register_seed`.

```bash
# Sync into a DDEV instance with WP-CLI (excludes .git, .github, CLAUDE.md, docs):
rsync -a --exclude='.git' --exclude='.github' --exclude='CLAUDE.md' --exclude='docs' \
  jpkcom-harden-trim/ <ddev-docroot>/wp-content/plugins/jpkcom-harden-trim/

# From inside the DDEV project:
ddev wp i18n make-pot wp-content/plugins/jpkcom-harden-trim \
  wp-content/plugins/jpkcom-harden-trim/languages/jpkcom-harden-trim.pot \
  --slug=jpkcom-harden-trim --exclude=tests,docs --allow-root

# Update both .po files by hand (new/changed msgids only), then:
ddev wp i18n make-mo wp-content/plugins/jpkcom-harden-trim/languages --allow-root
```

**The `.l10n.php` trap.** Since WP 6.5 `.l10n.php` is the preferred catalogue
format and is loaded **before** the `.mo`. A stale `.l10n.php` therefore
silently shadows an updated `.po`/`.mo`. The two shipped files were generated
(header `x-generator: Claude Code`), so **never run `wp i18n make-php` blindly**:
run it only after the `.po` files are final, then diff the result
(`git diff --stat languages/`), check that `plural-forms` and `language` are
still present, and commit `.po`, `.mo` and `.l10n.php` together. Do not delete
the `.l10n.php` files to "refresh" them.

**Never merge `.po` files with `msgcat --use-first`**; it silently drops
`Plural-Forms`. Use `msgmerge --compendium` and verify afterwards:

```bash
command grep -E '^"(Plural-Forms|Language):' languages/jpkcom-harden-trim-de_DE.po
```

---

## Plugin Updater

**Family updates (updater 1.5.0).** WordPress only runs the code of active plugins, so the updater copy inside an inactive JPKCom plugin never runs and that plugin was never offered an update. Since 1.5.0 every copy registers in a shared registry (`$GLOBALS['jpkcom_git_updater_registry']`); the copy with the highest `UPDATER_VERSION` is elected leader (ties: the first registered) and serves every installed JPKCom plugin, active or inactive. A plugin counts as JPKCom when its Plugin URI is `https://github.com/JPKCom/<slug>` and it sits in the canonical `<slug>/<slug>.php` layout. The leader provides the update rows with icons, "View details" and the SHA-256 gate (`upgrader_pre_download` at priority `PHP_INT_MAX - 100`, which also hashes a package an earlier filter supplied instead of trusting it). All other 1.5+ copies stay passive; a plugin whose pre-1.5 copy is loaded keeps serving itself and the leader leaves it alone.
- Package URLs are removed before the update transient is stored (`pre_set_site_transient_update_plugins`) and re-injected on read. A request in which no 1.5+ copy is loaded therefore finds an empty package and core refuses the update ("Update package not available") instead of installing an unverified ZIP.
- Version-control checkouts (`.git`, `.svn`, `.hg`, `.bzr` as a directory **or a file** - in a Git worktree or submodule `.git` is a file; since updater 1.5.1, like WordPress 7.2's automatic updater; only the plugin's own directory, not its parents; core's `automatic_updates_is_vcs_checkout` filter applies) and renamed folders (e.g. `<slug>-main`) are told about a new release but never get a package (core shows "Automatic update is unavailable for this plugin", and the gate refuses an update through a stale row with core's `no_package` error): an update would wipe the working tree, or unpack into `<slug>/` and orphan the active plugin.
- Installs without a plugin name (`wp plugin install <url>`, the details modal) are claimed by the asset's file name `<slug>.zip`, as in 1.4, so every URL GitHub serves for a release asset (`releases/latest/download/`, any case, `www.`, `http`, a query string) must match the manifest checksum.
- Manifests are fetched while rendering update data only for users with `update_plugins`, in cron and in WP-CLI; an interactive request fetches at most 5 uncached manifests, and a host breaker (`jpk_git_update_host_fail`, 15 min) stops further reads after a transport error, a 429/5xx or a fetch slower than 3 s. Installs, updates and the details modal always may fetch: since 1.5.2 also within the hour after a failed fetch (`…_fail` holds back reads only), and an unreachable manifest is reported neutrally, not as a security problem. Core deletes the stored update data after a failed update, too, so a second click would find no row and answer "The plugin is at the latest version", and `wp plugin update <plugin>` "already updated"; for the plugin an update request or that command names (`is_update_requested()`; not `--all`, `--dry-run`, `--version`) the read may therefore ask like an action, and without an answer it adds a row without package for this request only. After an action got no answer from the host, the rest of that request does not ask again. The manifest cache (`jpk_git_update_<md5(slug)>`, shared with older copies) lives 24–30 h, spread per plugin.
- Multisite: at least one JPKCom plugin with updater 1.5+ must be network-active or active on the main site. A plugin that is active only on a subsite cannot serve updates (nothing is offered; nothing unverified is installed).
- **No DNS lookup outside a real request (1.5.2).** `wp_http_validate_url()` calls `gethostbyname()`, which PHP does not cache; the constructor used it in every request, so ten plugins cost ten lookups per page view and about 10 s each with a dead resolver, and then no copy registered - no checksum gate either. The constructor compares the manifest URL with `https://jpkcom.github.io/<slug>/plugin_<slug>.json` as text; package, banner and icon URLs are checked by pattern. The resolved address is still checked by `wp_safe_remote_get()` and `download_url()` at the moment of the request. Do not bring `wp_http_validate_url()` back into the class.
- **"Check again" (1.5.2)** (`load-update-core.php` with `force-check=1`, `update_plugins`, at most once a minute because the link has no nonce) lifts the failure markers and replaces every member's cached manifest in that request, starts no fetch after 12 s and stops at the host breaker. Slugs not reached stay in the site transient `jpk_git_update_recheck` (`at`, `due`); normal reads and cron fetch them under their usual limits, and the next click starts with them. A cached manifest is replaced, never deleted: a known update stays on offer when the host is down. A plugin whose loaded copy is older than 1.5 is not covered.
- Covered by `tests/test-updater-family.php`, identical in every JPKCom plugin (272 checks, red against 1.4.0; the three Git-worktree checks are red against 1.5.0, the sections marked 1.5.2 against 1.5.1; `UPDATER_OLD_FILE=<older updater>` also runs a real older copy beside it, in both load orders). Measured live on WordPress 7.1.3, single site and multisite.

- **Namespace:** `JPKComHardenTrimGitUpdate\JPKComGitPluginUpdater`
- **Manifest URL:** `https://jpkcom.github.io/jpkcom-harden-trim/plugin_jpkcom-harden-trim.json`
- Shared JPKCom updater (downstream copy; do not edit per plugin: it must stay identical to `jpkcom-allow-blocks/includes/class-plugin-updater.php` modulo namespace and slug, pinned by a normalised SHA256 in `tests/test-debug-gate.php`). With `WP_DEBUG` on it writes failures (bad manifest URL, fetch error, checksum result) to `error_log()`, as in the whole family. SHA256 verification, `wp_safe_remote_get()`, URL validation, race-condition lock, 24–30 h cache in site transients (one per multisite network), timing-safe `hash_equals()`. Checksum verification is **mandatory**: a missing or unfetchable `checksum_sha256` aborts the update instead of installing unverified code. The verified temp file is returned from `upgrader_pre_download`, so WordPress installs exactly the bytes that were hashed. Failed manifest fetches are negatively cached for 1 h.
- **When it fetches:** on reads of the `update_plugins` site transient (`wp_get_update_data()` for the toolbar counter, `_maybe_update_plugins` on `admin_init`, the `wp_update_plugins` cron; 7.1.3 `update.php:369`, `:1052`, `:1197-1198`), but since updater 1.5.0 only for users with `update_plugins`, in cron and in WP-CLI, at most 5 uncached manifests per interactive request. Anonymous front-end requests never fetch. Installs, updates and the details modal always may.
- **Before the first release** the manifest URL answers 404 (the release workflow creates `plugin_jpkcom-harden-trim.json` on `gh-pages`). Under `WP_DEBUG` the updater then writes one line per hour (the `_fail` site transient; one per network on multisite) to `debug.log`: `JPKCom Plugin Updater: Invalid response code 404 from https://jpkcom.github.io/jpkcom-harden-trim/plugin_jpkcom-harden-trim.json`. Expected until the first tag is pushed; it is the family updater's own log, not a plugin notice, and stays, because the updater must remain identical to the family copy.
- Hooks: `plugins_api`, `site_transient_update_plugins`, `pre_set_site_transient_update_plugins` (priority `PHP_INT_MAX`), `upgrader_process_complete`, `deleted_plugin`, `upgrader_pre_download` (priority `PHP_INT_MAX - 100`).
- **`Update URI: https://github.com/JPKCom/jpkcom-harden-trim`** (header and README key block, as in every JPKCom plugin). Why: `wp_update_plugins()` (7.1.3 `update.php`) sends every plugin's headers to api.wordpress.org and stores whatever comes back for a slug in `response`; the family updater rewrites the entries of the JPKCom plugins it serves only while it has their manifest at hand and otherwise leaves an entry it did not write in place, so a wordpress.org plugin squatting the slug `jpkcom-harden-trim` with a higher version would be offered as an update of this plugin. With a non-w.org `Update URI` the wordpress.org API returns nothing for the plugin (server-side behaviour introduced with WP 5.8; it cannot be read from core's source), and core then asks `update_plugins_github.com` (`update.php:514`, `:555`), which nothing hooks, so it skips the plugin. The updater is unaffected: it injects on every read through `site_transient_update_plugins` and never reads the header (`tests/test-bootstrap-main.php` asserts both). A plugin the site owner installs that hooks `update_plugins_github.com` could also answer for this plugin; that is trusted code by definition.

---

## Release Workflow

**Actions are pinned to commit SHAs.** Every `uses:` line in `.github/workflows/` references a 40-character commit SHA instead of a tag (`@v4`), with the version as a trailing comment. A tag is a movable pointer and can be repointed; a SHA cannot. Since the release workflow builds the plugin ZIP **and** the SHA256 checksum the auto-updater trusts, a compromised action would ship a tampered ZIP together with a matching checksum — the checksum secures the transport, the pinning secures the build. `.github/dependabot.yml` keeps the pins current weekly in one combined PR; when updating, always change the SHA *and* the version comment together.

**CI** (`.github/workflows/ci.yml`) runs on every pull request *and* on every push to `main` — a required status check only covers pull requests, so a direct push with bypass rights would otherwise skip the checks entirely. It runs `php -l` over all PHP files; flags invalid named arguments to internal PHP functions (catches `sprintf(format:, values:)` → `ArgumentCountError`, which `php -l` does not see); validates the YAML of every `.github` file; asserts every action is pinned to a 40-character commit SHA; and executes `tests/test-*.php` where present. It also checks that the version is the same everywhere (`.github/check-versions.sh`, identical in every JPKCom plugin). **A tag is built only after these checks:** `release.yml` calls this workflow first (`workflow_call`), and its build stops before anything is published unless the tag equals all version places and the changelog has no "unreleased" heading left. **Everything is built and checked before anything is published:** `.github/release-manifest.py` reads the metadata only above the first `## ` heading of `README.md`, writes all JSON with `json.dumps()` and compares the finished manifest with the tag and the ZIP; only the upload and the deployment follow. Until December 2026 the manifest was put together as text after the release was public, and one double quote in a `**Word:** text` line anywhere in the README would have left a public version that no site is ever offered. If the upload or the deployment fails, "Re-run failed jobs" on that run completes the release, no new version needed: the same commit gives the same ZIP and checksum. Do that only for the newest tag; the run of an older one would deploy the older manifest. Covered by `tests/test-release-checks.php`, identical in every JPKCom plugin.

**Dependabot auto-merge** (`.github/workflows/dependabot-auto-merge.yml`) merges only `semver-patch` and `semver-minor`, and only PRs from `dependabot[bot]` in this repo — never from forks. Major updates get a comment and stay manual. Two repo settings are prerequisites, otherwise this is useless or outright dangerous: "Allow auto-merge" must be enabled, and branch protection must list `CI / Lint & Guards` as a **required status check** — without it `gh pr merge --auto` merges *immediately*, since there is nothing left to wait for. Together with `cooldown: default-days: 7` no action release is adopted during its first week.

Triggered by **pushing a `v*` tag**; the workflow creates the GitHub release automatically. Pipeline: setup PHP/Python/Pandoc/GraphViz → README metadata → slug-named ZIP (excludes `tests`, `docs`, `CLAUDE.md`, `phpdoc.xml`, among others — `languages/` and `includes/` ship) → SHA256 → `plugin_<slug>.json` manifest → PHPDoc → check of the finished manifest against the tag and the ZIP → upload ZIP + `.sha256` → deploy to `gh-pages`. The documentation page (`index.html` there) is README.md through `.github/docs-page.html` and `.github/docs-page.lua`, styled by [JPKCSS](https://jpkcom.github.io/jpkcss/); both files are identical in every JPKCom plugin.

**phpDocumentor is pinned.** Step 10 downloads `phpDocumentor.phar` from a
fixed GitHub release (`PHPDOC_VERSION`) and runs `sha256sum -c` against the
hard-coded `PHPDOC_SHA256` before executing it; a mismatch fails the job before
anything is deployed. The family has been pinned the same way since
2026-10-19 (the old unpinned `https://phpdoc.org/phpDocumentor.phar` is gone). To bump: pick a release on
<https://github.com/phpDocumentor/phpDocumentor/releases>, download its
`phpDocumentor.phar`, check `sha256sum` against the digest the release page
lists, and change both values in the same commit (currently 3.10.0).

The release notes are cut from the README by `awk`, so the section names
`## Description`, `## Installation`, `## Changelog` and `## FAQ` must stay exact.

---

## Tests

`tests/test-*.php`, standalone, no WordPress. Each stubs what its module calls
(shared helpers in `tests/bootstrap.php`, `tests/stubs-admin.php`,
`tests/stubs-query.php`, a `WP_Query` stub with core's `set_404()` semantics, and
`tests/stubs-activitypub.php`, ActivityPub 9.3.1's request classifier and actor
check, loadable in stages with `require`; `tests/stubs-users.php`, users, user
meta and options, site transients, a network and capability maps for the
authors suites; `bootstrap.php` carries verbatim copies of
core's `wp_parse_url()`, `wp_parse_str()` and `wp_parse_args()`), requires
the module and asserts; a failure exits 1.

- `test-settings-store.php` — sanitiser edge cases, constant resolution, read/write round trip, exemption logic
- `test-presets.php` — preset-managed keys, locked keys untouched, never-in-preset keys
- `test-features-performance.php`, `test-features-head-security.php`, `test-features-privacy.php` — hook registration per setting, including "default settings register exactly the harmless set"; `test-features-head-security.php` also covers `random_content` in the 7.1 and the 7.2 shape (core's function is declared conditionally mid-file, so PHP does not hoist it), the rewrite sync (one soft flush per change, recorded per site, another plugin's filter ignored) and deactivation (single site, one site of a network, network-wide)
- `test-features-sitewide.php` — the `xmlrpc` and `comments` switches: registration only when on, every ported parity case of the standalone suites (including the Notes gate: note and non-note requests, an `id` parameter in the query string, JSON body or form body that overrides the route ID (the stubbed `get_param()` follows core's precedence), the 404's exact shape, case, trailing-slash and trailing-newline spellings; the note-only query pass-through; the comment count), the 404 message staying core's string under a translating gettext stub, the `init` @0 guard as a subprocess (`fixture-xmlrpc-refuse.php`)
- `test-features-crawlers.php` — hooks per switch, the agent table and its filter, the robots.txt rules and callback, every robots state (`fixture-robots-state.php`, one process per installation layout), User-Agent matching, every exemption of the 403, scanner stages and exemptions, and the real headers of both responses (`fixture-short-response.php`, a `php -S` router); stubs in `stubs-crawlers.php`
- `test-admin-page.php`, `test-import-export.php` — form application, import validation and rejection codes
- `test-bootstrap-main.php` — main file, `Update URI`, module load order, kill switch values, activation callback; the authors files are required at file load, before `plugins_loaded` (`fixture-load-order.php`), the guards are hooked exactly once at file load, and under the kill switch exactly the guards stay (`fixture-kill-switch.php` excludes them from its "no feature hooks" count and reports them as `guards`)
- `test-uninstall.php` (with `fixture-uninstall.php`), `test-i18n.php` — uninstall cleanup (also the authors user options, marker, placeholders without posts on any site, the ActivityPub transient, slugs untouched), catalogue guard (`.pot` coverage, `.po` = `.mo` = `.l10n.php` per entry, one form of address per locale)
- `test-release-workflow.php` — `release.yml` fetches phpDocumentor from a pinned GitHub release and runs `sha256sum -c` before executing it
- `test-updater-family.php` — the family updater 1.5.0 (identical file in every JPKCom plugin): leader election, discovery of inactive JPKCom plugins, update entries, package stripping before storage, the SHA-256 gate, `plugins_api`, fetch policy
- `test-status.php` — `jpkcom_harden_trim_status()`: one row per key in schema order, every source (default, stored, filter, constant, core constant) and every reason (kill switch, core constant, block theme before/after `after_setup_theme`, unused role list, off; for Authors `activitypub`, `unused`, `main_site`, `network`; for Crawlers `home_path`, `static_robots`, `plain_permalinks`, `unused`; also `plain_permalinks` for `block_author_enum` and `unsupported` for `random_content`)
- `test-cli.php` — `wp harden-trim` against a recording `WP_CLI` stub (`tests/stubs-cli.php`, `tests/stubs-cli-utils.php`): every subcommand, every refusal writes nothing, locked keys per process; the slug keys on a multisite sub-site (`fixture-cli-subsite.php`: `set` refused, `reset` skipped, `preset` untouched, `import` stored with a warning, `get` warned, `status` `main_site`; reason `network`, main site and single site unchanged; again under the kill switch and with a plugin constant)
- `test-required-capabilities.php` — `required_capabilities` only on 7.2 (three processes: no `WP_Ability`, the 7.1 shape, the 7.2 shape), and for every filter value exactly the capability the permission check asks for, or nothing for a blank one
- `test-abilities.php` — the input-schema shape, annotations, permission, the answer equal to the status and valid against the declared output schema (validator with self-tests), the Throwable boundary, the registration gate per process
- `test-authors-common.php` — `authors.php` (flags, marker, `byline_for`, the archive decision's four rules and the filter, user-table helpers) and `tests/stubs-users.php`; the multisite ActivityPub scan (hourly rescan, lock, stale answer, (de)activation callbacks); the ActivityPub cases run in `fixture-authors-activitypub.php` (constant and class, one process each: a constant cannot be undefined)
- `test-authors-archive.php` — the `template_redirect` @0 gate: every input (path, `author_name`, `author=N`, lists, negatives, invalid parts, singular, feeds, `/random/author/`), preview rights, plain permalinks, a missing user, no notice, Rank Math's `Paper` reset on every forced 404 (`tests/stubs-rankmath.php`)
- `test-authors-links.php` — hidden authors in the users sitemap, `wp_list_authors`, the author link and the three blocks (anchor regexp edge cases), Rank Math and Yoast sitemap hooks, Rank Math's index pages
- `test-authors-slugs.php` — the slug rules, the random slug (collisions via the draw filter), the name slug, the multisite policy resolver (also under the kill switch), the registrar's cost with every switch off and on multisite with only this site's own `author_slugs` protected (no pause read, no `switch_to_blog()`, lazy slug callbacks on multisite), the REST guard (authorisation gate before the rules, R17 message), the enforcement backstop, the search-column oracle; `fixture-authors-slugs-constant.php` (constant, kill switch) and `fixture-authors-search.php` (no `WP_CLI`) run as subprocesses
- `test-authors-placeholders.php` — accounts (create/update/delete/mapped sites/join site, the raw `'*'` password), every login guard (the application-password meta guard: add, longer, new UUID, changed hash and non-list values refused; delete one, delete all, record use and equal updates pass; real users untouched) and the mapping clean-up
- `test-authors-byline.php` — the byline rewrite: where it applies (front end, REST, AJAX, CLI, cron, editors), every output hook, REST posts/comments/users/queries, the two core abilities (runners that fire core's hooks in order), the comment avatar block, the placeholder archive query, counts, avatars, feeds
- `test-authors-seo.php` — Rank Math, Yoast SEO and The SEO Framework output (fixture arrays copy the plugins' shapes), the R22 site Person, blanked social tags, the Yoast `get_head` gate (a stubbed `YoastSEO()->classes` container), the Yoast `yoast_head` / `yoast_head_json` user fields (audiences incl. `edit_posts` kept and a subscriber nulled, `_fields`), the Rank Math `getHead` gate (`tests/stubs-rankmath-headless.php`: Rank Math's own answers as reference, every URL spelling, `author`/`author_name` REST arguments, nonexistent vs hidden, the preview audience, placeholders, an earlier result, another route, disarm after the request; `block_author_enum` alone and with the archive part: `author=N` with a path and with the home URL, no exemption even when the filter says so, logged in, plain permalinks, switched off)
- `test-admin-authors.php` — the Authors section (note, five fields, warnings, the multisite sub-site fields and save), the user table and its handler, the bulk action, placeholders section and handlers, the profile field; `fixture-authors-admin.php` (paused), `fixture-profile-kill.php` (kill switch with `protected`; the user table save and placeholder create/edit/page flag refused with `authors_disabled`, nothing written, delete allowed) and `fixture-subsite-kill.php` (kill switch on a network: sub-site slug fields disabled with the main-site note and the core default, save keeps the stored values, status agrees; main site editable) as subprocesses
- `test-cli-authors.php` — `wp harden-trim placeholder|byline|archive|slug` against the recording stubs; every refusal compares user meta, users, options and the membership log before and after
- `test-debug-gate.php` — the updater is the unmodified family copy (normalised SHA256), the plugin's own code never references `error_log()` in any spelling (`error_log`, `\error_log`, `namespace\error_log`, `A\error_log`, `use function`, callable string); the detector is itself checked against `fixture-error-log.php`

`tests/fixture-*.php` are **not** suites and are deliberately not named
`test-*.php`: they run as subprocesses of the suites (for example one process
per constant combination). `fixture-feed-404.php` is a router for the built-in
web server (`php -S`, started by `test-features-privacy.php` on a free port and
stopped again): the CLI SAPI keeps no header list, so real response headers
need a web SAPI. Anything added to `tests/` that is not itself a
suite must follow the same naming rule.

```bash
for t in tests/test-*.php; do php "$t" || echo "FAILED: $t"; done
```

Not covered: the `admin_post_*` handlers end to end (real nonces, `$_FILES`,
`wp_die()`) and the settings screen's JS. Those need a live WordPress.

---

## Security Checklist

- `declare(strict_types=1)` in every PHP file; `WPINC` guard in the main file,
  `ABSPATH` guard in every include
- Every state change: `current_user_can( 'manage_options' )` → `wp_die( ..., 403 )`,
  then `check_admin_referer()`, before anything is touched
- `jpkcom_harden_trim_sanitize_settings()` is the only path into the option;
  unknown keys dropped, invalid values fall back to defaults, roles validated
  against `wp_roles()`
- Import uploads: `is_uploaded_file()` and `JPKCOM_HARDEN_TRIM_IMPORT_MAX_BYTES`
  before reading
- All output escaped (`esc_html`, `esc_attr`, `esc_url`); `wp_kses_post` only
  where markup is intended
- No remote requests, no telemetry, no `error_log()` in the plugin's own
  code; the family updater logs failures under `WP_DEBUG`, exactly like every
  sibling plugin (`tests/test-debug-gate.php` guards both)
- No PHP notice, `_doing_it_wrong` or JS console error in any mode
- The `comments` REST gate fails closed: anything on `/wp/v2/comments*` that is
  not provably a note request gets the 404; the note decision uses core's own
  strict `'note' ===` comparison and the stored `comment_type` of the comment
  core will actually load: the controller reads `$request['id']`, which an `id`
  in the query string, JSON body or form body overrides, so an item request
  whose `id` parameter is not numeric and equal to the route ID gets the 404
- **Placeholder login guards are independent of everything**: hooked at plugin
  file load by `jpkcom_harden_trim_register_placeholder_guards()`, decided by the
  global marker alone, and therefore active with the kill switch on, with the
  Authors section paused for ActivityPub, with every Authors switch off and on
  every site where the plugin runs. A placeholder never authenticates (password,
  e-mail, cookie, application password, XML-RPC), never resets a password,
  never stays the current user, never gets an auth cookie, is never the target
  of `switch_to_user`/`edit_user`/`promote_user`, never keeps a password other
  than `'*'` or an e-mail address, never owns a post (`wp_insert_post_data`) and
  is never a reassign target (`delete_user` and `remove_user_from_blog` @1,
  `wp_die( 403 )` before anything moves). New guards must follow the same rule:
  no setting read, no kill switch check. `test-bootstrap-main.php` (through
  `fixture-kill-switch.php`) pins all 19 guard callbacks with the kill switch on
  and off, and counts them apart from the feature hooks.
- **Authors write paths**: every admin_post handler does the capability check →
  `wp_die( …, 403 )`, then `check_admin_referer()`, then the kill switch
  (`authors_disabled`; not for `_placeholder_delete`, the clean-up path), then
  the pause check (`authors_paused` redirect), then the validator. The REST slug guard runs on
  `rest_request_before_callbacks`, which core applies BEFORE `permission_callback`:
  it must answer only a caller authorised for the operation (create:
  `create_users`; update: logged in, existing target, `edit_user`) and return
  the response untouched for everybody else, otherwise its rule messages become
  a login oracle for anonymous requests. For callers without `list_users` the
  rule codes `login`, `own_login` and `taken` answer ONE generic message (R17);
  the residual (a user with self-service can probe exact candidates) is
  accepted and documented in the README.
- The slug backstop never returns empty user data and never writes through
  `$wpdb` (the `userslugs` cache); `user_pass = '*'` is the only password this
  plugin stores raw.
- Updater: SHA256 verification + URL validation

---

## Release Checklist

1. Bump version in: header `Version:` + `Stable tag:`, `JPKCOM_HARDEN_TRIM_VERSION`,
   `README.md` (`**Version:**`, `**Stable tag:**`), `phpdoc.xml`
2. Add a `### x.y.z` block to `## Changelog` in `README.md`
3. If any user-facing string changed, regenerate the `.pot` and update both
   `.po` files (see Localisation, including the `.l10n.php` trap) before tagging
4. If `jpkcom_harden_trim_ai_agents()` is touched, check the operators' pages it
   links, set `$checked`, and update the README's list of agents
5. Run the full test suite and `php -l` over every PHP file
6. Commit, tag `vx.y.z`, push the tag → the workflow builds and publishes everything
