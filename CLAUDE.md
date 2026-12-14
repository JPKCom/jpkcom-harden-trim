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
  an update from 1.2.x.
- **No remote requests, no telemetry.** The only outbound call is the bundled
  updater's manifest fetch.

---

## Architecture

```
Main file (jpkcom-harden-trim.php)
├── declare(strict_types=1), WPINC guard, plugin header
├── JPKCOM_HARDEN_TRIM_VERSION / FILE / PATH / URL
├── JPKCOM_HARDEN_TRIM_CORE_CONSTANTS_AT_LOAD  (snapshot taken at file load)
├── init @ 1: load_plugin_textdomain()
├── init @ 5: boot JPKComGitPluginUpdater
├── wp_loaded: jpkcom_harden_trim_sync_random_rules() (added at file load, so
│     the kill switch does not stop it)
├── plugins_loaded @ 5: require modules (schema, store, status, abilities,
│     features.php, then features-*.php sorted; admin-page + import-export in
│     wp-admin; import-export + cli under WP-CLI), honour the kill switch,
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
`app_password_roles`, `exempt_roles` and `comments`. Applying a preset assigns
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
| `block_author_enum` | `template_redirect` @0 (404 + no-cache for logged-out `?author=N`, pretty permalinks only). Exempt **only when ActivityPub itself answers the request** (`jpkcom_harden_trim_activitypub_answers_author()`): `\Activitypub\is_activitypub_request()` (q-aware, ld+json only with the AS2 profile) and `should_negotiate_content()`, `author` the only argument after dropping `activitypub`/`stamp` in the query of core's `$requested_url` (`jpkcom_harden_trim_requested_url()`: scheme + raw Host header + REQUEST_URI, `canonical.php:69-73`; parsed with `wp_parse_url()`/`wp_parse_args()`, input and logic as in its `Router::redirect_canonical()`; any other argument, a Host header such as `example.com#` that turns REQUEST_URI into the fragment, or no Host header at all lets core's redirect through), the ID a plain number and `\Activitypub\user_can_activitypub()` true (a non-actor gets the theme's author archive). The request must also reach `template_include`, where ActivityPub renders: any `feed`, `tb`, `robots`, `favicon`, `sitemap` or `sitemap-stylesheet` query var (from path, query or POST body) refuses, because core answers those earlier (`template-loader.php:40-62`, sitemaps exit on `template_redirect`); `/feed/?author=N` has only `author` in its raw query, yet core would serve the author's feed (display name = login by default). Any of the three functions missing → not exempt. Not exempt is not always a 404 on an ActivityPub site: its `Query::get_queried_object()` falls back to `url_to_authorid()` (`functions-user.php:56`, `[?&]author=(\d+)` on the request URL) and renders the actor at `template_include` despite the emptied query, so an AS2 request with extra arguments still gets the actor document (measured live, 9.3.1; only actors, the same document as its REST `actors/N`; under Authorized Fetch 401 with the 404 template). An exempted request arms `template_include` @PHP_INT_MAX (`jpkcom_harden_trim_author_enum_guard_template`): a template outside `ACTIVITYPUB_PLUGIN_DIR` (unsigned request under Authorized Fetch: 401 + theme template, `class-router.php:211`) becomes the 404. Filter `jpkcom_harden_trim_author_enum_exempt` (bool, only `true` exempts; args `$exempt, $query, $accept, $request_uri, $requested_url`) has the final say on the exemption; the guard is armed only when ActivityPub's own decision was true. Tests stub ActivityPub's API in `tests/stubs-activitypub.php` (mirrors 9.3.1) |
| `hide_rest_users` | `rest_pre_dispatch` @99 (401 inside dispatch, so cookie+nonce and application passwords count) |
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
| `comments` | `comments_open`, `pings_open` false and `comments_array` empty array, all @PHP_INT_MAX (2 args); `wp_count_comments` zeroed @PHP_INT_MAX; `comments_pre_query` short-circuit @PHP_INT_MAX (2 args; `[]`, or `0` for a count query, except queries whose types are all note types - `note`, from WordPress 7.2 on also `reaction` (`jpkcom_harden_trim_comments_note_types()`) - which run untouched: `jpkcom_harden_trim_comments_is_note_query()`); `get_comments_number` `__return_zero` @PHP_INT_MAX; `wp_loaded` removes `comments` and `trackbacks` support from every post type (independently); `rest_api_init` attaches `rest_prepare_{post_type}` @PHP_INT_MAX that rewrites `comment_status` and `ping_status` to `closed`; `rest_pre_dispatch` @PHP_INT_MAX (3 args) `jpkcom_harden_trim_comments_rest_gate`: on `/wp/v2/comments` and everything below it (case-insensitive) a non-note request gets `rest_no_route` / 404 / core's message as a `WP_REST_Response`, overriding any earlier result, a note request (`jpkcom_harden_trim_comments_is_note_request()`) gets the incoming value back; `template_redirect` @0 404 for comment feeds; `feed_links_show_comments_feed` false; `admin_menu` removes the Comments page; `admin_bar_menu` @999 removes the node; `admin_init` redirects `edit-comments.php` to the dashboard |

---

## Parity with the standalone plugins

`xmlrpc` and `comments` mirror **JPKCom Disable XML-RPC 1.0.10** and **JPKCom
Disable Comments 1.0.14** (reactions to Notes since 1.2.1; 1.0.11 before): same hooks, priorities, accepted arguments and return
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
  gates agree (same priority, same decision), so the answer is unchanged.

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
│   ├── features-performance.php
│   ├── features-head.php
│   ├── features-privacy.php
│   ├── features-security.php
│   ├── features-sitewide.php        ← xmlrpc and comments switches (parity with the standalone plugins)
│   ├── admin-page.php               ← Settings screen, save and preset handlers
│   ├── import-export.php            ← Export download, import
│   ├── status.php                   ← jpkcom_harden_trim_status(): effective value, source, lock, acts/reason per key
│   ├── cli.php                      ← `wp harden-trim` (loaded under WP-CLI only)
│   ├── abilities.php                ← Abilities API: jpkcom-harden-trim/get-status
│   └── class-plugin-updater.php     ← GitHub updater (namespace JPKComHardenTrimGitUpdate)
├── assets/                          ← admin CSS/JS (settings screen only), banners
├── languages/                       ← .pot, .po/.mo/.l10n.php for de_DE and de_DE_formal
├── tests/                           ← Standalone test-*.php, no WordPress required
├── .github/workflows/               ← ci.yml, release.yml, dependabot-auto-merge.yml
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
  import does.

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
Privacy, Security, Roles, Presets, Import / Export. Core `form-table` markup;
admin CSS/JS load only on this screen. Per field: label, one-sentence
description linked with `aria-describedby`, and badges (*Changes appearance*,
*Affects editors*, *Locked by wp-config.php*, *Not available with block
themes*, *Global, role exemption does not apply*). Locked fields are disabled
and show the constant and its value; locked keys keep their stored value on
save.

Unlocked fields render the **stored** value, not the effective one, so a value
changed by the `jpkcom_harden_trim_settings` filter is never written into the
option by a plain Save. Such fields get the badge *Changed by a filter* and a
note naming the value in effect.

Write paths: `admin_post_jpkcom_harden_trim_save`, `_preset`, `_export`,
`_import`. Each does `current_user_can( 'manage_options' )` → `wp_die( ..., 403 )`,
then `check_admin_referer()`, then the sanitiser, then `wp_safe_redirect()` with
a fixed message code. Codes map to strings; unknown codes are ignored.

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
- Manifests are fetched while rendering update data only for users with `update_plugins`, in cron and in WP-CLI; an interactive request fetches at most 5 uncached manifests, and a host breaker (`jpk_git_update_host_fail`, 15 min) stops further reads after a transport error, a 429/5xx or a fetch slower than 3 s. Installs, updates and the details modal always may fetch. The manifest cache (`jpk_git_update_<md5(slug)>`, shared with older copies) lives 24–30 h, spread per plugin.
- Multisite: at least one JPKCom plugin with updater 1.5+ must be network-active or active on the main site. A plugin that is active only on a subsite cannot serve updates (nothing is offered; nothing unverified is installed).
- Covered by `tests/test-updater-family.php`, identical in every JPKCom plugin (173 checks, red against 1.4.0; the three Git-worktree checks are red against 1.5.0). Measured live on WordPress 7.1.3, single site and multisite.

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

**CI** (`.github/workflows/ci.yml`) runs on every pull request *and* on every push to `main` — a required status check only covers pull requests, so a direct push with bypass rights would otherwise skip the checks entirely. It runs `php -l` over all PHP files; flags invalid named arguments to internal PHP functions (catches `sprintf(format:, values:)` → `ArgumentCountError`, which `php -l` does not see); validates the YAML of every `.github` file; asserts every action is pinned to a 40-character commit SHA; and executes `tests/test-*.php` where present.

**Dependabot auto-merge** (`.github/workflows/dependabot-auto-merge.yml`) merges only `semver-patch` and `semver-minor`, and only PRs from `dependabot[bot]` in this repo — never from forks. Major updates get a comment and stay manual. Two repo settings are prerequisites, otherwise this is useless or outright dangerous: "Allow auto-merge" must be enabled, and branch protection must list `CI / Lint & Guards` as a **required status check** — without it `gh pr merge --auto` merges *immediately*, since there is nothing left to wait for. Together with `cooldown: default-days: 7` no action release is adopted during its first week.

Triggered by **pushing a `v*` tag**; the workflow creates the GitHub release automatically. Pipeline: setup PHP/Python/Pandoc/GraphViz → README metadata → slug-named ZIP (excludes `tests`, `docs`, `CLAUDE.md`, `phpdoc.xml`, among others — `languages/` and `includes/` ship) → SHA256 → upload ZIP + `.sha256` → `plugin_<slug>.json` manifest → PHPDoc → deploy to `gh-pages`.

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
check, loadable in stages with `require`; `bootstrap.php` carries verbatim copies of
core's `wp_parse_url()`, `wp_parse_str()` and `wp_parse_args()`), requires
the module and asserts; a failure exits 1.

- `test-settings-store.php` — sanitiser edge cases, constant resolution, read/write round trip, exemption logic
- `test-presets.php` — preset-managed keys, locked keys untouched, never-in-preset keys
- `test-features-performance.php`, `test-features-head-security.php`, `test-features-privacy.php` — hook registration per setting, including "default settings register exactly the harmless set"; `test-features-head-security.php` also covers `random_content` in the 7.1 and the 7.2 shape (core's function is declared conditionally mid-file, so PHP does not hoist it), the rewrite sync (one soft flush per change, recorded per site, another plugin's filter ignored) and deactivation (single site, one site of a network, network-wide)
- `test-features-sitewide.php` — the `xmlrpc` and `comments` switches: registration only when on, every ported parity case of the standalone suites (including the Notes gate: note and non-note requests, an `id` parameter in the query string, JSON body or form body that overrides the route ID (the stubbed `get_param()` follows core's precedence), the 404's exact shape, case, trailing-slash and trailing-newline spellings; the note-only query pass-through; the comment count), the 404 message staying core's string under a translating gettext stub, the `init` @0 guard as a subprocess (`fixture-xmlrpc-refuse.php`)
- `test-admin-page.php`, `test-import-export.php` — form application, import validation and rejection codes
- `test-bootstrap-main.php` — main file, `Update URI`, module load order, kill switch values, activation callback
- `test-uninstall.php`, `test-i18n.php` — uninstall cleanup, catalogue guard (`.pot` coverage, `.po` = `.mo` = `.l10n.php` per entry, one form of address per locale)
- `test-release-workflow.php` — `release.yml` fetches phpDocumentor from a pinned GitHub release and runs `sha256sum -c` before executing it
- `test-updater-family.php` — the family updater 1.5.0 (identical file in every JPKCom plugin): leader election, discovery of inactive JPKCom plugins, update entries, package stripping before storage, the SHA-256 gate, `plugins_api`, fetch policy
- `test-status.php` — `jpkcom_harden_trim_status()`: one row per key in schema order, every source (default, stored, filter, constant, core constant) and every reason (kill switch, core constant, block theme before/after `after_setup_theme`, unused role list, off)
- `test-cli.php` — `wp harden-trim` against a recording `WP_CLI` stub (`tests/stubs-cli.php`, `tests/stubs-cli-utils.php`): every subcommand, every refusal writes nothing, locked keys per process
- `test-required-capabilities.php` — `required_capabilities` only on 7.2 (three processes: no `WP_Ability`, the 7.1 shape, the 7.2 shape), and for every filter value exactly the capability the permission check asks for, or nothing for a blank one
- `test-abilities.php` — the input-schema shape, annotations, permission, the answer equal to the status and valid against the declared output schema (validator with self-tests), the Throwable boundary, the registration gate per process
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
- Updater: SHA256 verification + URL validation

---

## Release Checklist

1. Bump version in: header `Version:` + `Stable tag:`, `JPKCOM_HARDEN_TRIM_VERSION`,
   `README.md` (`**Version:**`, `**Stable tag:**`), `phpdoc.xml`
2. Add a `### x.y.z` block to `## Changelog` in `README.md`
3. If any user-facing string changed, regenerate the `.pot` and update both
   `.po` files (see Localisation, including the `.l10n.php` trap) before tagging
4. Run the full test suite and `php -l` over every PHP file
5. Commit, tag `vx.y.z`, push the tag → the workflow builds and publishes everything
