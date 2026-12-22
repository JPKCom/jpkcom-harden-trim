# JPKCom Harden & Trim

**Plugin Name:** JPKCom Harden & Trim  
**Plugin URI:** https://github.com/JPKCom/jpkcom-harden-trim  
**Description:** Secure, private & lean WordPress: hardening, privacy and performance tweaks with safe defaults.  
**Version:** 1.4.1  
**Author:** Jean Pierre Kolb <jpk@jpkc.com>  
**Author URI:** https://www.jpkc.com  
**Contributors:** JPKCom  
**Tags:** Security, Privacy, Performance, Hardening, Cleanup  
**Requires at least:** 7.1  
**Tested up to:** 7.2  
**Requires PHP:** 8.3  
**Stable tag:** 1.4.1  
**License:** GPL-2.0-or-later  
**License URI:** https://www.gnu.org/licenses/gpl-2.0.html  
**Text Domain:** jpkcom-harden-trim  
**Domain Path:** /languages  
**Update URI:** https://github.com/JPKCom/jpkcom-harden-trim

Secure, private & lean WordPress: hardening, privacy and performance tweaks with safe defaults.


## Description

A collection of small switches that make a WordPress site more secure, leak less
information and load less unnecessary code. Every switch lives on one settings
page under **Settings → Harden & Trim** and can also be set with a PHP constant
in `wp-config.php`. The constant always wins and locks the field on the
settings page.

### Harmless defaults

Activating the plugin and touching nothing must not visibly change your site:
no layout change, no broken editor workflow, no broken integration. Everything
that has a concrete way to break something ships **off**, with a warning next
to the switch. The defaults only remove things nobody sees (generator tags,
fingerprint headers, an emoji script, user enumeration paths) and add headers
that match what browsers already do.

**Two deliberate exceptions: XML-RPC and random content redirects.** The XML-RPC
switch is **on** by default and in every preset, so `xmlrpc.php` is refused on
every site that runs this plugin unless you switch it off. Jetpack, the WordPress
mobile apps and incoming pingbacks stop working while it is on; see the Security
table and the changelog of 1.1.0. The switch for the random content redirects
WordPress 7.2 added (`/random/`, `?random`) is on by default and in every preset
as well; nothing in WordPress itself links to them.

The five **Authors** switches (author archives, slugs, byline placeholders)
ship off, no preset ever turns them on, and neither activation nor an update
writes a slug, creates a user or changes any author page. They are not meant
for sites that federate their content; see "Authors" below.

The four **Crawlers and scanners** switches ship off and are in no preset
either.

Three presets on the settings page (Harmless, Recommended, Strict) apply a
whole set of switches at once. A preset only assigns the keys it manages, never
touches a locked key, and can never switch on the risky switches below.

### Performance

| Setting | Default | Constant | What it does |
|---|---|---|---|
| Emoji scripts | on | `JPKCOM_HARDEN_TRIM_EMOJI` | Removes the emoji detection script and styles (front end, embeds, admin), the TinyMCE emoji plugin and the feed/e-mail conversion to `s.w.org` images. Emoji stay as Unicode. The feed/e-mail part is global. |
| Self pingbacks | on | `JPKCOM_HARDEN_TRIM_SELF_PINGBACKS` | Stops WordPress from pinging your own posts. Links count as your own when host and path start with your site address, except a path that belongs to another site of the same multisite network, so on a subdirectory network every site, the main site included, still pings its sibling sites. |
| Asset versions | off (`off`, `hash`, `remove`) | `JPKCOM_HARDEN_TRIM_ASSET_VERSION` | Front end only. `hash` replaces the `ver` query value with a short keyed hash, so versions stay hidden and cache busting keeps working. `remove` drops it (stale assets after updates). |
| Post embeds | off | `JPKCOM_HARDEN_TRIM_POST_EMBEDS` | Own posts cannot be embedded, other WordPress sites' URLs are no longer turned into iframes, `wp-embed.js` is not loaded, `/embed/` answers 404. YouTube and other whitelisted providers keep working. The editor's oEmbed REST route stays. |
| Comment reply script | off | `JPKCOM_HARDEN_TRIM_COMMENT_REPLY` | Dequeues `comment-reply`. Replies fall back to a page reload. |
| Dashicons | off | `JPKCOM_HARDEN_TRIM_DASHICONS` | Dequeues dashicons for logged-out visitors. Themes and plugins that use dashicons on the front end lose their icons. |
| Block library CSS | off | `JPKCOM_HARDEN_TRIM_BLOCK_LIBRARY_CSS` | Dequeues the core block styles. Not available with block themes. Block content in posts loses its styling. |
| Global styles | off | `JPKCOM_HARDEN_TRIM_GLOBAL_STYLES` | Dequeues the global styles inline CSS and the block supports CSS (`core-block-supports`, duotone). Not available with block themes. Colours, font sizes and spacing from the block editor no longer show, and block layouts (columns, rows, groups) lose their arrangement. |
| Heartbeat | `enabled` (`enabled`, `optimized`, `disabled`) | `JPKCOM_HARDEN_TRIM_HEARTBEAT` | `optimized` sets the interval to 120 s, the documented safe maximum. `disabled` stops post locking, the session-expiry login modal, classic-editor autosave and nonce refresh. |
| Post revisions | WordPress default | `JPKCOM_HARDEN_TRIM_POST_REVISIONS` | Limits revisions per post (0 to 100). A positive limit prunes old revisions on the next save. Site Editor content types are exempt. Locked when `WP_POST_REVISIONS` is set in `wp-config.php`. |
| Autosave interval | WordPress default (60 s) | `JPKCOM_HARDEN_TRIM_AUTOSAVE_INTERVAL` | Longer autosave interval (2 to 60 minutes). Locked when `AUTOSAVE_INTERVAL` is set in `wp-config.php`. |

### Clean up `<head>`

All of these are global; the role exemption does not apply.

| Setting | Default | Constant | What it does |
|---|---|---|---|
| Shortlink | on | `JPKCOM_HARDEN_TRIM_HEAD_SHORTLINK` | Removes the shortlink tag and the `Link: ...shortlink` header. |
| RSD link | on | `JPKCOM_HARDEN_TRIM_HEAD_RSD` | Removes the Really Simple Discovery link. |
| REST API links | on | `JPKCOM_HARDEN_TRIM_HEAD_REST_LINKS` | Removes the REST discovery link and header. The REST API itself keeps working. |
| Feed links | off | `JPKCOM_HARDEN_TRIM_HEAD_FEED_LINKS` | Removes feed discovery links. Feed readers can no longer auto-discover your feeds. |
| Generator | on | `JPKCOM_HARDEN_TRIM_HEAD_GENERATOR` | Removes the WordPress version from head, feeds and exports. |

The RSD and REST link removal is deliberately global: a version that only hid
them from some requests would make Site Health's HTTPS check report a
mismatching response.

**Why there is no switch for next/previous links or the Windows Live Writer
manifest:** WordPress 7.1 no longer prints either of them. A switch for them
would pretend to do something.

### Privacy

| Setting | Default | Constant | What it does |
|---|---|---|---|
| Block author enumeration | on | `JPKCOM_HARDEN_TRIM_BLOCK_AUTHOR_ENUM` | Logged-out `?author=N` requests get a 404 instead of core's redirect to `/author/<nicename>/`. Only with pretty permalinks. A request passes only when the ActivityPub plugin itself answers it with the actor document: ActivityPub classifies it as an ActivityPub request (its own content negotiation, not a header match), `author` is the only query argument (of the URL WordPress rebuilds from the `Host` header, as ActivityPub reads it), the user is an ActivityPub actor and the request is no feed, trackback, robots.txt, favicon or sitemap request (ActivityPub never answers those; `/feed/?author=N` would otherwise serve the author's feed). So federation keeps resolving author actors, while every other probe, whatever its `Accept` header, gets the 404 from this plugin. One limit: ActivityPub reads `author=N` from the URL itself, so an ActivityStreams request with extra arguments (`?author=1&x=1`) still gets the actor document from ActivityPub, the same document it publishes over its REST API, and never for a user who is not an actor. If ActivityPub still falls back to the theme page (an unsigned request under Authorized Fetch), that page becomes the 404 too. Without ActivityPub, or with a version whose functions are missing, nothing passes. The filter `jpkcom_harden_trim_author_enum_exempt` can override the decision per request. Rank Math's headless REST route `rankmath/v1/getHead?url=` (when "Headless CMS Support" is switched on in Rank Math) builds a page's head without the theme request this check runs in, so the same rule is applied inside it: `author=N` passed to the route answers as for a nonexistent author URL. There is no ActivityPub exemption and no filter call on that route, because ActivityPub never answers it. |
| Hide REST users | on | `JPKCOM_HARDEN_TRIM_HIDE_REST_USERS` | `/wp/v2/users` answers 401 for unauthenticated requests. Cookie and application-password authentication still work. |
| oEmbed author | on | `JPKCOM_HARDEN_TRIM_OEMBED_AUTHOR` | oEmbed responses name the site instead of the author. |
| Sitemap users | on | `JPKCOM_HARDEN_TRIM_SITEMAP_USERS` | Removes the users provider from core sitemaps. |
| Browse Happy | on | `JPKCOM_HARDEN_TRIM_BROWSE_HAPPY` | Stops the dashboard call that sends the admin's browser and your site URL to api.wordpress.org. The PHP version check stays. |
| Dashboard events and news | off | `JPKCOM_HARDEN_TRIM_DASHBOARD_EVENTS` | Removes the widget that sends anonymised IP, locale and timezone. |
| Local avatars | off | `JPKCOM_HARDEN_TRIM_LOCAL_AVATARS` | Shows a local avatar instead of Gravatar, so no e-mail hash goes to a third party. |
| Anonymise comment IPs | off | `JPKCOM_HARDEN_TRIM_COMMENT_IP` | Stores commenter IPs truncated (IPv4 /24, IPv6 /48; an IPv4-mapped IPv6 address as its IPv4 /24, a proxy list as its first address) and no user agent. Irreversible for new comments. Spam plugins still see the real IP. The comment flood check also runs against the shortened address, so it works per network: guests sharing one may be slowed down together. |
| Embed privacy | off | `JPKCOM_HARDEN_TRIM_EMBED_PRIVACY` | YouTube embeds use `youtube-nocookie.com`, Vimeo gets `dnt=1`. |
| Editor without remote content | off | `JPKCOM_HARDEN_TRIM_EDITOR_REMOTE` | No block directory, no remote core patterns, no Openverse category, no Google Fonts collection. |
| Core AI features | off | `JPKCOM_HARDEN_TRIM_AI_FEATURES` | Disables the core AI client. Locked when `WP_AI_SUPPORT` is set in `wp-config.php`. |

**This is not GDPR compliance.** The privacy switches reduce the data your site
sends to third parties and exposes about its users. They do not replace a
privacy policy, a consent tool, a data processing agreement or legal advice.
The embed switch in particular is no consent solution.

### Authors

Out of the box WordPress publishes every author's **login** in the author URL
(`/author/<login>/`), and display name and nickname often equal it too. A login
is half of a credential. This section lets you decide who has a public author
page, which URL slug it uses, and optionally whose name appears on content at
all. Everything is **off by default**, global (the role exemption does not
apply), never part of a preset, and untouched by activation or an update.

**Not for sites that federate.** Sites that publish their content to the
Fediverse, for example with the ActivityPub plugin, are not the target group of
this section, and it must not have side effects on them. While ActivityPub is
active on the site (on multisite: on any site of the network) the whole section
is paused: none of the five switches registers a hook, no slug is written, no
placeholder can be created or edited. Only the login lock of existing
placeholder accounts stays. See the FAQ entry "Is this for ActivityPub sites?".

| Setting | Default | Constant | What it does |
|---|---|---|---|
| Author archives | `core` (`core`, `restricted`) | `JPKCOM_HARDEN_TRIM_AUTHOR_ARCHIVES` | `core` leaves WordPress alone. `restricted` makes an archive public only for users whose role is in the list below, or whose per-user override says *public*. Every other author archive answers 404, for anonymous and logged-in visitors alike; only the user themself and administrators (`manage_options` on this site) can still open it. The 404 covers `/author/<slug>/` (with paging, `/feed/` and `/embed/`), `?author_name=`, `?author=N`, `/random/author/<slug>/`, and any other request that is limited to a hidden author, under any permalink structure. The 404 page names nobody, also in the head an SEO plugin writes: Rank Math's title, Open Graph, Twitter and JSON-LD are those of a nonexistent URL. Yoast SEO's public REST route `yoast/v1/get_head?url=` answers a hidden author's archive URL with its own 404, as for a URL that does not exist, and so does Rank Math's headless route `rankmath/v1/getHead?url=` (when "Headless CMS Support" is switched on in Rank Math), for every spelling of the URL WordPress understands, also `?author=N` or `?author_name=` passed to the route itself. Yoast's REST fields `yoast_head` and `yoast_head_json` of a hidden author in `/wp/v2/users` (and in an embedded post author) are `null`, as Yoast answers for a user it has no head for; the rest of the user data is WordPress's. All of this uses the archive's audience: the author themself and administrators still get the real answer. Yoast's REST user fields also stay for logged-in users who can edit posts (editors, authors, contributors), the same audience the byline placeholders leave alone over REST: WordPress's own user data in the same response already shows them the name and the archive URL. Hidden authors also leave the core users sitemap, the Rank Math and Yoast author sitemaps and `wp_list_authors()`, and the "posts by" link of the author template tag and of the Post Author, Post Author Name and Avatar blocks loses its anchor (the name stays). The URL returned by `get_author_posts_url()` is not changed, so a theme that prints it itself links to a 404. SEO plugins print it too: Yoast SEO's schema of a post by a hidden author (the `Person` url, also in the post's own REST `yoast_head` and `yoast_head_json`) keeps the author's name and that URL, unless Yoast's author archives are switched off. Global. |
| Roles with a public archive | none | `JPKCOM_HARDEN_TRIM_AUTHOR_ARCHIVE_ROLES` | Read only in `restricted` mode. **An empty list acts**: every archive without a *public* override answers 404, and the settings page warns about it. On multisite a super admin counts as `administrator`. |
| Author URL slugs | `core` (`core`, `protected`) | `JPKCOM_HARDEN_TRIM_AUTHOR_SLUGS` | `protected` keeps the login out of author URLs and keeps it out when users are created, edited, imported or changed over REST, WP-CLI or by other plugins. See "Author URL slugs" below. **This rewrites stored data and switching it off does not restore the old slugs.** Old author URLs answer 404 afterwards. Global. |
| Let users change their own slug | off | `JPKCOM_HARDEN_TRIM_AUTHOR_SLUG_SELF_SERVICE` | Read only with protected slugs. Users may change their own slug on their profile within the same rules. Single site only; on multisite only super admins change slugs. Residual risk: see "Why was my author URL refused?" in the FAQ. Global. |
| Byline placeholders | off | `JPKCOM_HARDEN_TRIM_BYLINE_PLACEHOLDERS` | Placeholder accounts can be created and users can be shown on the public site as one of them. See "Byline placeholders" below. Global. |

**Per-user archive override.** In `restricted` mode every user of this site who
can edit posts gets an override in the user table below the Authors section:
*by role*, *public* or *hidden*. It is stored per site and is not part of the
export. Rules that are not a policy but part of the byline promise also apply
in `core` mode while byline placeholders are on: a user who is shown as a
placeholder has a hidden archive, and a placeholder has a public archive only
when its author page is switched on.

**`%author%` in the permalink structure.** With a structure such as
`/%author%/%postname%/` the author is part of every post request, so the posts
of an author with a hidden archive answer 404 as well, including the posts of
users shown as a placeholder. Administrators and the author still see them;
check while logged out. The settings page warns about it. Use a structure
without `%author%` if those posts must stay reachable.

#### Author URL slugs

In `protected` mode every write path is checked, not only the form: the REST
API (`/wp/v2/users`, `/wp/v2/users/<id>`, `/wp/v2/users/me`, answered with a
400 that names the rule), WP-CLI, `wp_update_user()` of other plugins and
imports. A save that does not change the slug is never touched.

A slug other than a random one must:

- be 3 to 50 characters of lower-case letters and digits with single hyphens
  between them, and not consist of digits only;
- not be another user's slug (core would append `-2`);
- not equal any user's login. The check compares the candidate with the logins
  case-insensitively and once more with every hyphen read as a dot, so
  `john-doe` is refused for the login `john.doe`. **It does not cover** a login
  that mixes separators (`john_doe.x`), an e-mail address used as login, or any
  other login that only becomes the slug after more than that normalisation;
- not contain the user's own login (once it has 3 characters) as a whole word
  or run of words between hyphens (`anna-schmidt` is refused for the login
  `anna`, `joanna` is not). Other users' logins are checked for equality only;
- not be the author base, `feed`, `page`, `embed`, `admin`, `random` or the
  site's `random` base. The random base is translated per site language
  (`zufall` in German), so on a multisite network a slug that is free on one
  site can be the reserved word of another site; slugs are network-wide, the
  reserved list is not.

A new user gets a random slug (a letter and 11 characters) at creation, unless
the creator supplied a slug that passes the rules. This is the only automatic
write, and it happens only after an administrator switched on `protected`.

The profile screen gets an **Author URL** field (keep, new random URL, build
from first and last name, custom) for users who may change it, and warns when
the display name or nickname still equals the login. The settings page shows
how many users have a slug that reveals the login and offers one confirmed
bulk action that gives each of them a random one. The bulk action stops after
about 20 seconds and says how many users are left; run it again to continue. On
a site with many users `wp harden-trim slug protect-all` does it in one go. Both
write through `wp_update_user()`. The profile field is saved when the profile form posts,
before WordPress validates the rest of the form; if WordPress then reports a
different profile error, the new slug stays saved.

XML-RPC: while you allow XML-RPC, a profile edit over it (`wp.editProfile`)
keeps the author URL of a user who may not change it, and saves the rest.

REST user search: callers without `list_users` can search `user_login` by
substring in core. With protected slugs that column is replaced by the user ID
for them, so the search cannot be used to find logins. Switch on **Hide REST
users** as well; without it the REST API still lists every author's slug and
display name, and the settings page warns about it.

**Consequences:** old author URLs answer 404 (no redirects, because a redirect
would link the old slug, which is often the login, to the new one);
`author-<old-slug>.php` templates and `is_author( 'old' )` stop matching; with
`%author%` in the permalink structure post URLs change (they keep working, core
rebuilds them from the new slug).

**Multisite.** Users and slugs are network-wide, so the **main site's** values
of the two slug switches (or a `wp-config.php` constant) decide for the whole
network, and only while the plugin is network-active; otherwise protection is
off, the status says `network` and the Authors section warns about it. On a
sub-site both switches are shown disabled with the main site's value (saving
there keeps the site's own stored value), and `wp harden-trim status` reports
the reason `main_site`, which means "decided by the main site". There
`wp harden-trim set` refuses both keys (use `--url` of the main site),
`reset` leaves them as they are, and `get` and `import` say that the main
site decides (for a key a constant sets, `get` prints the constant's value
without that note: the constant decides). Under the kill
switch a sub-site still cannot change them: they stay disabled and show the
WordPress default (`core`, self-service off), because nothing acts then. Changing a slug
needs a super admin there; self-service is not offered. A request on a site
whose Authors switches are all off costs nothing extra (a site's own stored
slug values do not count, because the main site's decide): the main site's values
are read only when a user is saved or searched, and the network-wide
ActivityPub check runs at most once an hour, in one request at a time
(activating or deactivating ActivityPub updates it at once).

#### Byline placeholders

A placeholder is a user account that exists only to appear as a byline: it has
a name, a slug, a bio and optionally a public author page, a random login
(`jht-byline-…`), no e-mail address, no role and a password that can never
match. **Display only**: `post_author` is never rewritten, and the editor,
wp-admin, permissions, e-mails and revisions keep seeing the real author. On
the public site, a user you map to a placeholder in the user table appears as
that placeholder: in the loop and feeds, the author template tags and blocks,
author links and feed links, avatars, oEmbed, `wp_list_authors()`, comment
classes, the REST API (post `author` and its link, comment `author`, link,
`author_url` and avatars, the users list and `?author=` queries), the WordPress
7.2 abilities `core/users-query` and `core/content-query` (see below) and in the
output of Rank Math, Yoast SEO and The SEO Framework (JSON-LD, `<meta
name="author">`, Open Graph and Twitter author tags, Slack data, replacement
variables). The mapping is one placeholder per real user. A placeholder with an
author page lists the posts of everyone mapped to it, is listed in
`wp_list_authors()` and, while "Sitemap users" is switched off, gets its own
`jhtbylines` sitemap in the core sitemap index.

Where the rewrite applies: front-end requests for every visitor, including
logged-in ones and an internal `rest_do_request()` during a page render; REST
and `admin-ajax.php` requests unless the current user can `edit_posts`, so
editors see the real authors in the block editor (the `edit` context is never
rewritten); never wp-admin screens, WP-CLI or cron. The filter
`jpkcom_harden_trim_byline_applies` has the final say.

The same rule holds for the two abilities, which WordPress 7.2 offers to every
logged-in user and to MCP clients: without `edit_posts`, `core/users-query` does
not find a mapped user (not by ID or slug either, and the totals do not count
them), and `core/content-query` names the placeholder as author. Filtering posts
by the real author finds nothing, filtering by the placeholder finds the posts of
everyone mapped to it. Like the REST users list, `core/users-query` does not list
a placeholder, because no post is stored under it.

**Placeholder accounts can never log in, by any path, at any time.** The login
lock is registered when the plugin file loads, decides by a marker on the
account alone, and stays active while every Authors switch is off, while the
section is paused and under the kill switch. It refuses password and e-mail
login (with the answer WordPress gives for an unknown name), cookies and
application passwords (creating one is refused too, also through WP-CLI;
deleting one the account already holds still works),
password reset, `wp_set_current_user()`, switching to
the account (User Switching, super admins), editing or promoting it, setting a
password or e-mail address on it, posts assigned to it (the stored author stays)
and reassigning posts to it when deleting a user. After deactivation or on a
network site where the plugin is not active the account still cannot log in by
itself, but a super admin could set a password through core screens there.

Who may manage placeholders: `manage_options` on a single site; on multisite
only super admins, because the accounts are network-wide. Site administrators
only map users and switch the per-site author page of a placeholder on or off.
Creating or editing a placeholder, or switching its author page, on the
settings page and in WP-CLI, needs "Byline placeholders" switched on and is
refused under the kill switch; deleting one also works with the switch off and
under the kill switch. A placeholder in use cannot be deleted. Saving the
per-user table (archive override and mapping) is refused under the kill switch
too, as `wp harden-trim archive set` and `byline set` are.

**Limits, stated plainly.** The rewrite changes what the site prints, not what
the database holds, so some leaks remain:

- Code that reads `$post->post_author` and calls `get_userdata()` itself, and
  theme templates that print `get_author_posts_url()` of the real author, are
  not reached. `%author%` in the permalink structure puts the real slug into
  post URLs, and those posts answer 404 (see
  "`%author%` in the permalink structure" above); the settings page warns about
  both.
- **On the front end `get_the_author_meta( 'user_email' )` and `…( 'login' )`
  without an ID return the placeholder's values** (an empty string and its
  internal login) after the loop has set up a mapped post. "Contact the
  author" features of themes and plugins therefore do not work for mapped
  authors.
- The stored comment author name of a mapped user stays as it was written, also
  in the REST `author_name` of comments. Everything else of the comment
  (author ID, the author's website link on the front end and in REST, avatars
  and the link of the avatar block, CSS classes) is rewritten. So where a comment list, the Latest Comments block
  or the REST comments show that stored name next to the placeholder's link and
  avatar, the mapping is visible for every mapped user who comments. Accepted:
  the name is what the commenter wrote.
- Rank Math caches the sitemap XML as a file without an expiry date (or for 100
  days in the database), and hiding an author here does not clear it, so a newly
  hidden author stays in the sitemap until something does: saving Rank Math's
  sitemap settings, or updating the user's profile in wp-admin. Saving a post in
  the block editor is not enough, because Rank Math listens for saves only in
  wp-admin and cron requests, not over REST.
- Yoast SEO caches the sitemap XML only where the filter
  `wpseo_enable_xml_sitemap_transient_caching` switches that on, then for up to a
  day. Its schema aggregator cache and the dynamic-permalinks option are
  documented leaks of the same kind.
- The Yoast "site represents a person" identity is a public identity you chose
  and is never rewritten: a mapped user who is also that person stays visible as
  publisher and keeps the real `article:author` and `twitter:creator` on their
  own posts.
- For a mapped post the Open Graph and Twitter author tags are blanked. That
  also removes the site-wide default author handle (Rank Math Facebook author
  URLs and Twitter author names, The SEO Framework's Facebook author) for those
  posts.
- A theme that enriches Rank Math's `ProfilePage` node itself, by matching
  `get_author_posts_url()`, can add real profile data back to the placeholder's
  node.

### Security

| Setting | Default | Constant | What it does |
|---|---|---|---|
| Neutral login errors | on | `JPKCOM_HARDEN_TRIM_LOGIN_ERRORS` | One neutral message for unknown user, unknown e-mail and wrong password. Messages from other plugins (2FA, captcha, lockouts) stay. |
| Fingerprint headers | on | `JPKCOM_HARDEN_TRIM_FINGERPRINT_HEADERS` | Removes `X-Powered-By` and `X-Redirect-By`. |
| `X-Content-Type-Options` | on | `JPKCOM_HARDEN_TRIM_HEADER_NOSNIFF` | Sends `nosniff`. |
| `Referrer-Policy` | on | `JPKCOM_HARDEN_TRIM_HEADER_REFERRER` | Sends `strict-origin-when-cross-origin`, the browser default. |
| `X-Frame-Options` | off | `JPKCOM_HARDEN_TRIM_HEADER_FRAME` | Sends `SAMEORIGIN`, never on embed responses. |
| `Permissions-Policy` | off | `JPKCOM_HARDEN_TRIM_HEADER_PERMISSIONS` | Sends `camera=(), microphone=(), geolocation=()`. |
| `Strict-Transport-Security` | off | `JPKCOM_HARDEN_TRIM_HEADER_HSTS` | Sends `max-age=31536000` over HTTPS only, no subdomains, no preload. Browsers remember it; only switch it on when HTTPS works everywhere. |
| REST JSONP | on | `JPKCOM_HARDEN_TRIM_REST_JSONP` | Turns off JSONP for the REST API. |
| Disable random content redirects | **on** | `JPKCOM_HARDEN_TRIM_RANDOM_CONTENT` | WordPress 7.2 redirects `/random/` to a random published post (the path follows the site language: `/zufall/` in German), also in front of author, category, tag and post type archives (`/random/category/news/`), and the same for the `?random` parameter on any home or archive URL. Every such request is sent uncacheable, so page caches and CDNs never absorb it, and when the archive is small compared with the whole site WordPress reads all its posts in random order; the pool it caches for that needs a persistent object cache. This switch turns the feature off through WordPress's own `wp_enable_random_content_redirect` filter: the paths answer like any unknown URL, the parameter is ignored. The rewrite rules are regenerated once whenever the switch changes, also through a constant, a preset, the kill switch or deactivation. No effect before WordPress 7.2. Global. |
| File editor | off | `JPKCOM_HARDEN_TRIM_FILE_EDIT` | Turns off the theme and plugin file editors. Locked when `DISALLOW_FILE_EDIT` is set in `wp-config.php`. |
| Application passwords | `unchanged` (`unchanged`, `disabled`, `roles`) | `JPKCOM_HARDEN_TRIM_APP_PASSWORDS` | `disabled` turns them off; `roles` limits them to the roles below. MCP and Abilities clients, the mobile app and other integrations stop working without them. |
| Application password roles | none | `JPKCOM_HARDEN_TRIM_APP_PASSWORD_ROLES` | Roles that may use application passwords when the setting above is `roles`. With no role selected nobody can use them, administrators included; the settings page warns about it. On multisite a super admin counts as `administrator` on every site. |
| Disable XML-RPC | **on** | `JPKCOM_HARDEN_TRIM_XMLRPC` | Refuses `xmlrpc.php` with a 403 and an XML-RPC fault, empties the method list, and stops advertising the endpoint (`X-Pingback` header, `<link rel="pingback">`). **Jetpack, the WordPress mobile apps and pingbacks stop working**, and trackbacks are refused too. Turn it off, or set the constant to `false`, when you need any of them. Global; the role exemption does not apply. |
| Disable comments | off | `JPKCOM_HARDEN_TRIM_COMMENTS` | Closes comments, pings and trackbacks on every post type and hides existing comments (nothing is deleted; switching it off brings them back). Removes the Comments screen, admin menu entry and admin-bar node and the comment counts on the dashboard. Every post reports zero comments, so `/feed/` and the Atom feed carry no comment links or counts and themes print no "N comments". The comment feeds answer 404 (`/feed/` stays); their query-string spellings (`?feed=comments-rss2`, `?p=123&feed=rss2`) get that 404 directly instead of WordPress' redirect to a pretty URL that would 404 as well, deliberately. The REST comment routes answer every request with the `rest_no_route` 404 a missing route gives (`OPTIONS` too, which a missing route answers with an empty 200), and REST post responses report `comment_status` and `ping_status` as `closed`. **Block editor Notes keep working**: they are comments of type `note` on the same REST routes, so the routes stay registered and a request for notes (the collection with `type=note`, or an existing note by its ID) reaches WordPress, whose own permission checks decide. From WordPress 7.2 on the same holds for reactions to notes (`type=reaction`, or an existing reaction by its ID). **Internal records other plugins store as comments stay readable**, above all WooCommerce order notes: on the order screen, in WooCommerce's REST API, in My account and in order tracking. Product reviews are public comments and are hidden. The filter `jpkcom_harden_trim_comments_public_types` adds further public comment types. **Posts created or saved with Quick Edit while the switch is on stay closed** for comments after you switch it off, so old posts do not start to collect comments and spam unnoticed; reopen them with Bulk actions → Edit → Comments: Allow. A note's route whose `id` parameter names a different comment (`/wp/v2/comments/<note ID>?id=<comment ID>`, or that `id` in the request body, which WordPress would load instead) gets the 404. Because the routes stay registered, the REST index at `/wp-json/` lists them. Global. Never part of a preset. |

**Page caches and headers:** headers are sent by PHP on front-end HTML
responses and skipped when PHP already set a header of that name (WordPress or
another plugin). Headers added by the web server (nginx `add_header`, Apache
`mod_headers`), a proxy or a CDN are invisible to PHP, so the same header would
be sent twice. Set each header in one place: either switch it on here, or set it
in the server configuration and switch it off here. Two `Strict-Transport-Security`
headers are the worst case, because browsers only use the first one and
hstspreload.org rejects such responses. A page served straight from a page
cache may not carry PHP headers at all; the server configuration is the more
reliable place for them.

### Crawlers and scanners

Off by default, in no preset, global.

| Setting | Default | Constant | What it does |
|---|---|---|---|
| Ask AI training crawlers to stay away | off | `JPKCOM_HARDEN_TRIM_BLOCK_AI_TRAINING` | Puts a group of rules in front of the `robots.txt` WordPress generates: `Disallow: /` for crawlers that collect training data. No effect on Google, Bing or Apple search results. |
| Ask AI search and assistants to stay away | off | `JPKCOM_HARDEN_TRIM_BLOCK_AI_SEARCH` | The same for the crawlers behind AI search and assistants. **Your site can disappear from the answers of ChatGPT, Claude, Perplexity and similar services, with the links to it.** |
| Also refuse these AI crawlers | off | `JPKCOM_HARDEN_TRIM_REFUSE_AI_AGENTS` | Additionally answers 403 to the crawlers of the groups switched on above when they name themselves in the User-Agent. Does nothing without a group. |
| Short 404 for scanner requests | off | `JPKCOM_HARDEN_TRIM_SCANNER_404` | Answers requests for paths such as `/.env`, `/.git/config`, `/wp-config.php.bak` or `/backup.sql` with one line of text instead of a complete 404 page. |

**Who is covered.** Training: `__usage_ai-training` (a shared signal, still a
draft), `GPTBot`, `ClaudeBot`, `Google-Extended`, `Applebot-Extended`,
`meta-externalagent`, `Amazonbot`, `CCBot`, `Bytespider`, `MistralAI-Training`,
`AI2Bot`, `KimiBot`. Search and assistants: `OAI-SearchBot`, `ChatGPT-User`,
`Claude-SearchBot`, `Claude-User`, `PerplexityBot`, `Perplexity-User`,
`meta-webindexer`, `meta-externalfetcher`, `Amzn-SearchBot`, `Amzn-User`,
`MistralAI-Index`, `MistralAI-User`, `DuckAssistBot`, `YouBot`,
`Kimi-SearchBot`, `Kimi-User`, `ExaSearchBot`, `ExaSearchBot-Images`, `ExaUser`,
`ShapBot`, `Shap-User`, `Google-GeminiNotebook`. Search engines (Googlebot,
bingbot, Applebot) and link previews (`facebookexternalhit`) are never covered,
nor are browsers an AI operates for a visitor (ChatGPT agent, Claude-Agent,
Google-Agent).

**What robots.txt can and cannot do**

- It is a request. Changes usually take about a day, with some operators several
  days or longer. Some assistants that fetch a page because a user asked for it
  do not follow it, and `Google-GeminiNotebook` ignores it: only the 403 acts there.
  For `AI2Bot` and `Shap-User` the operators do not document that they follow it, so
  rely on the 403 there too.
- `Google-Extended` also takes your content out of the answers of Google's AI
  products outside Search, such as the Gemini app. Meta and Amazon use their
  crawlers for other product features too, so your content may appear less there.
  AI Overviews and AI Mode in Google Search are controlled in Google Search
  Console, not here, and the use in Microsoft Copilot only page by page (see
  Bing): both use the crawlers of the search engines, which are never covered.
- **Bing:** from 1 February 2027 Microsoft reads the signal `__usage_ai-training`.
  It says that it will then ignore `noarchive` and `nocache` on a site where it
  detects the new AI preferences; its wording suggests that this signal in
  `robots.txt` is enough, but does not say so outright. After 1 March 2027 it
  ignores them on every site, with or without this switch. Pages may then be used in
  its AI answers again unless each page carries `ai-grounding:disallow` for Bingbot
  as a meta tag or `X-Robots-Tag` header. This plugin does not set that.
- Crawlers read only the file at the top of the host. The rules have no effect
  when the address of the site has a path (`example.com/blog`), when a physical
  `robots.txt` exists, or with plain permalinks. The settings page,
  `wp harden-trim status` and the ability name the reason, and the settings page
  shows the rules so you can copy them into a physical file. Yoast SEO can create
  such a file (Tools → File editor). It then contains the rules active at that
  moment, and the switches change nothing any more, neither on nor off, until you
  edit or delete the file.
- "Acts" means that WordPress adds the rules, not that the server delivers them.
  Open `/robots.txt` once and check that they are there: some nginx configurations
  answer this address themselves with a 404, with permalinks that contain
  `index.php` the request may not reach WordPress, and in rare setups the plugin
  cannot see a physical file.
- On a network with subdirectories the main site's rules apply to every site under
  the same host name, and the switches of such a sub-site only choose the agents for
  its own 403. A site with its own domain or subdomain gets its own generated
  `robots.txt`. A physical `robots.txt` in the shared web root is sent for all of
  them, and the rules then act on none.
- An `Allow:` for the same crawler elsewhere in the file wins over the rules:
  `Allow: /` reopens the whole site, `Allow: /blog/` that part of it.
- The SEO Framework, All in One SEO and Yoast SEO Premium have training opt-outs
  of their own; using both is harmless.

**What the 403 covers and what it leaves alone.** It covers only what WordPress
answers through `index.php`: pages, feeds, sitemaps and the REST API. It does
not cover `wp-login.php`, `wp-admin`, `admin-ajax.php`, `xmlrpc.php` or files
the web server sends itself, such as images and PDFs. `robots.txt` and
`/.well-known/` always stay readable, because a crawler that gets a 403 for
`robots.txt` may treat the site as free to read. Search and assistant agents may
use the REST API, so an MCP connection that runs over it keeps working; they can
therefore still read your public posts there. Training crawlers may not use it.
A User-Agent can be faked, and a page cache or CDN can answer before WordPress,
so strict blocking belongs on the web server or CDN. The 403 asks page caches
not to store it.

**What the short 404 does.** It saves server load and **protects no files**: an
existing `/.env` is sent by the web server without asking WordPress, and many
servers answer some of these paths themselves. Names that cannot be content
(`.env` and its copies, `.git`, `.svn`, `.hg`, `.bzr`, `.aws`, `.ssh`,
`.vscode`, `.idea`, `.htaccess`, `.htpasswd`, `.DS_Store`, `.npmrc`, Git's own
files, copies of `wp-config.php`, PHPUnit's `eval-stdin.php`) are answered
before WordPress looks for a page. `.sql` files, also compressed, are answered
only after WordPress found nothing, so a redirect you set up for one still works.
Addresses that can be pages (`/backup/`, `/phpmyadmin/`) and plain archives
(`/backup.zip`) are left alone, and so are searches, REST routes and
`/.well-known/`. The requests no longer appear in Rank Math's 404 monitor, and
those answered early do not count for the 404 limits of Wordfence and Defender.
With plain permalinks `.sql` files are not covered, and the other names only where
the web server passes unknown paths to WordPress: many nginx setups do, Apache
does not.

### Role exemption

| Setting | Default | Constant | What it does |
|---|---|---|---|
| Exempt roles | none (off) | `JPKCOM_HARDEN_TRIM_EXEMPT_ROLES` | Logged-in users with one of these roles get the untouched site for emoji, asset versions, comment reply script, block library CSS, global styles and heartbeat. |

On multisite a super admin counts as `administrator` on every site, also
where they hold no role there. The exemption covers only those six switches. Everything else is global by
nature (cron, anonymous requests, headers, constants, `<head>` output), and the
settings page marks each switch accordingly. The filter
`jpkcom_harden_trim_is_exempt` can change the decision per user.

### Presets

| Preset | Content |
|---|---|
| Harmless | The defaults above (including XML-RPC and random content redirects refused). |
| Recommended | Harmless plus optimized heartbeat, `X-Frame-Options`, no dashboard events widget, embed privacy, file editor off, 20 revisions. |
| Strict | Recommended plus hashed asset versions, no post embeds, no comment reply script, no dashicons, local avatars, anonymised comment IPs, no remote editor content, no core AI, `Permissions-Policy`, 5 revisions, 2 minute autosave. |

XML-RPC and the random content redirects are refused in every preset (Harmless,
Recommended and Strict all list both switches as on), so applying a preset never
reopens them. The flip side: applying a preset switches them **on** again, also
on a site where you had turned one off (for example XML-RPC for Jetpack). A
`wp-config.php` constant keeps a switch off regardless.

Never touched by any preset: disabling comments, block library CSS, global
styles, HSTS, feed link removal, application password settings, the role
lists, the five Authors switches and the four crawler switches. Every other switch gets the preset's value or its default, so a preset
never switches heartbeat off or removes asset versions, but it does reset a
disabled heartbeat or removed asset versions. Applying a preset asks for
confirmation and lists the keys that changed.

### Import and export

**Export** downloads the stored settings as a JSON file. It contains no site URL
and no user data. **Import** accepts a file (up to 64 KB; `JPKCOM_HARDEN_TRIM_IMPORT_MAX_BYTES` in
`wp-config.php` changes the limit) or pasted JSON,
accepts known keys only, runs every value through the same sanitiser as the
settings form and reports how many keys were applied and which were rejected.
A key locked by a constant is stored, but the constant still wins.

### Kill switch

`define( 'JPKCOM_HARDEN_TRIM_DISABLE_ALL', true );` registers no feature hooks
at all; only the login lock of placeholder accounts stays active. The settings page stays reachable and shows a notice. The value is read
like every boolean constant: `'false'`, `'off'` or `0` keep the features on, and
a value that is no boolean is ignored and named on the settings page.

### WP-CLI

`wp harden-trim` reads and changes the settings through the same validation as
the settings page. A value it cannot store as given (invalid, locked by a
constant, a role that does not exist on the site, a switch the settings page
does not offer with the active block theme, and on a multisite sub-site the
two author URL slug switches, which the main site decides) is an error, and
nothing is written. On multisite, pick the site with `--url`.

| Command | What it does |
|---|---|
| `wp harden-trim status` | Every setting: effective value, where it comes from (default, stored, constant, filter, core constant), the constant that locks it, and whether it acts. A switch can be on and still do nothing; the `reason` column says why. `--format=json` and `--fields=…` as usual |
| `wp harden-trim get <key>` | The effective value of one setting |
| `wp harden-trim set <key> <value>` | Change one setting. Switches take `true`/`false`, choices one of the listed words, revisions and autosave a listed number or `default`, role lists comma-separated slugs |
| `wp harden-trim reset <key>…` / `--all` | Back to the default; `--all` asks first unless `--yes` |
| `wp harden-trim presets` / `preset <name>` | What each preset would change here, and applying one |
| `wp harden-trim export` / `import <file>` | The same JSON document as the settings page; `import -` reads standard input |

`set`, `reset`, `preset` and `import` accept `--dry-run`.

The Authors data has four command groups of its own. They call the settings
page's and the profile field's own functions, resolve a `<user>` the way
WP-CLI's user commands do (a number is an ID only, otherwise e-mail or login),
and print English only.

| Command | What it does |
|---|---|
| `wp harden-trim placeholder list` / `create --display-name=<n> [--slug] [--bio] [--author-page]` / `update <id> …` / `delete <id> [--yes]` | List placeholders (ID, name, slug, author page of this site, mapped users), create, edit or delete one. A random slug is drawn when none is given; `delete` is refused while any site still maps a user to it |
| `wp harden-trim byline get <user>` / `set <user> <placeholder-id\|self>` | The per-site mapping of a user. `set` needs `byline_placeholders` on; on multisite the placeholder joins the site (empty role) |
| `wp harden-trim archive get <user>` / `set <user> <role\|public\|hidden>` | The per-site archive override and whether the archive is public now. `set` needs `author_archives` set to `restricted` |
| `wp harden-trim slug get <user>` / `set <user> (<slug>\|--random\|--from-name)` / `audit` / `protect-all [--yes]` | A user's slug and whether it reveals the login; change it under the slug rules; list or fix every user whose slug reveals the login. These need `author_slugs` set to `protected` |

A command that writes refuses and writes nothing while ActivityPub is found,
while the kill switch is on, and while the switch that governs it is off; the
message names the switch. Reads (`list`, `get`, `audit`) always work, and
`placeholder delete` is a clean-up that follows the ActivityPub pause only.
Slugs are network-wide, so on multisite `slug set` runs only on the main site
(`--url`), the slug commands need the plugin to be network-active, and
`placeholder delete` is refused while any site maps users to the placeholder.
`slug protect-all` is a network-wide operation and runs from any site. The CLI has no
current user, so capability checks do not apply. Where the settings page and
the profile field give a user without `list_users` one generic message for a
refused slug, the CLI names the exact rule.

### Abilities API (MCP and AI clients)

One read-only ability, `jpkcom-harden-trim/get-status`, answers what
`wp harden-trim status` prints: what every setting does on this site and why,
including the cases the settings page cannot show at a glance (the kill switch,
a constant or a core constant that wins, a block theme, the settings filter, a
constant ignored for an invalid value). Only administrators (`manage_options`)
may run it; it changes nothing. `define( 'JPKCOM_HARDEN_TRIM_ABILITIES', false );`
in `wp-config.php` removes it, and the filters
`jpkcom_harden_trim_ability_capability` and `jpkcom_harden_trim_ability_meta`
change who may run it and where it is exposed (REST, MCP). Its texts are English
in every language, as in every JPKCom plugin's abilities.

### Filters for developers

- `jpkcom_harden_trim_settings` (array) changes the effective settings; values
  are validated again. It runs once, on `plugins_loaded`, so add it in a plugin
  or mu-plugin, not in a theme's `functions.php`. The settings page marks fields
  it changes and keeps saving the stored values.
- `jpkcom_harden_trim_is_exempt` (bool, user) changes the role exemption.
- `jpkcom_harden_trim_author_enum_exempt` (bool, query vars, Accept header,
  REQUEST_URI, requested URL as core rebuilds it) lets
  an anonymous `?author=N` request through.
- `jpkcom_harden_trim_authors_paused` (bool) changes whether the Authors
  section is paused; the default is "ActivityPub found".
- `jpkcom_harden_trim_author_archive_public` (bool, `WP_User`) has the final say
  on whether an author archive is public.
- `jpkcom_harden_trim_byline_applies` (bool) has the final say on whether the
  byline rewrite applies to the current request.
- `jpkcom_harden_trim_comments_public_types` (array) changes the comment types
  "Disable comments" treats as public: `review`, `tutor_course_rating`,
  `ld_review`, `cr_qna`, `tutor_q_and_a`, `wpdiscuz_sticky`, `like`, `repost`, `quote`, `mention`, `webmention`, `bookmark` and `favorite`.
  WordPress' own types always count as public. A query for any other type, such
  as `order_note`, runs.
- `jpkcom_harden_trim_ai_agents` (array) changes the AI agents: token =>
  `array( 'group' => 'training' or 'search', 'ua' => bool )`; `ua` false means
  the token exists only in `robots.txt`. Entries in another shape, or with a
  token outside `A-Z a-z 0-9 _ -`, are dropped.
- `jpkcom_harden_trim_refuse_ai_agent` (bool, token, group) decides whether an
  agent gets the 403; anything but `true` lets it through.
- `jpkcom_harden_trim_scanner_path` (bool, path, stage `early` or `late`) decides
  whether a matched path gets the short 404; anything but `true` lets WordPress
  answer. All three can be added in a theme's `functions.php`.

### Privacy of the plugin itself

No remote requests, no telemetry, no tracking. The one exception is the plugin
updater, which fetches a manifest from GitHub Pages when WordPress reads its
list of plugin updates for a user who can update plugins (in wp-admin, and on
the front end for the toolbar's update counter), in WordPress's own update cron
and in WP-CLI. Anonymous visitors never trigger a fetch. When this plugin's
updater serves the other installed JPKCom plugins, including inactive ones, it
fetches their manifests from GitHub Pages in the same way. A manifest is cached
for a day (up to 30 hours), a failed fetch for an hour.

### Documentation

**API Documentation:** Complete PHPDoc-generated API documentation is available at:
[https://jpkcom.github.io/jpkcom-harden-trim/docs/](https://jpkcom.github.io/jpkcom-harden-trim/docs/)


## Installation

1. In your admin panel, go to 'Plugins' > and click the 'Add New' button.
2. Click Upload Plugin and 'Choose File', then select the Plugin's .zip file. Click 'Install Now'.
3. Click 'Activate' to use the plugin right away, then review **Settings → Harden & Trim**.


## FAQ

### How do I set options in wp-config.php?

Define the constant before the "That's all, stop editing" line. The constant
wins over the stored value and locks the field on the settings page:

```php
define( 'JPKCOM_HARDEN_TRIM_EMOJI', true );
define( 'JPKCOM_HARDEN_TRIM_HEARTBEAT', 'optimized' );
define( 'JPKCOM_HARDEN_TRIM_POST_REVISIONS', 20 );
define( 'JPKCOM_HARDEN_TRIM_EXEMPT_ROLES', 'editor,author' );
```

Booleans take `true`/`false`, enums an exact value from the table, integers a
value from the allowed list, role lists an array or a comma separated string.
An invalid value is ignored and the settings page names the constant.

`WP_POST_REVISIONS`, `AUTOSAVE_INTERVAL`, `DISALLOW_FILE_EDIT` and `WP_AI_SUPPORT`
in `wp-config.php` win over this plugin, including its constants: WordPress
follows them, the matching field is locked and its disabled control shows their
value the way WordPress reads it (`WP_POST_REVISIONS` `true` or `-1` as
"WordPress default", a number outside the list as an extra entry), and a
`JPKCOM_HARDEN_TRIM_*` constant for the same setting is marked as ignored.

### Something broke. How do I switch everything off?

Add `define( 'JPKCOM_HARDEN_TRIM_DISABLE_ALL', true );` to `wp-config.php`. No
feature runs while it is defined; only the login lock of placeholder accounts
stays active. Deactivating the plugin switches the features off too, but it
also ends that login lock: a placeholder account still cannot log in by itself,
but a super admin could then set a password for it (see "Can a placeholder
account log in?").

### Does it work with block themes?

Yes. Block library CSS and global styles are unavailable with block themes
(the switches are disabled and do nothing there), because a block theme
depends on those styles.

### Where are my WooCommerce order notes and product reviews?

With "Disable comments" on, version 1.4.1 and older hid order notes on the order
screen, in WooCommerce's REST API, in My account and in order tracking. They were
never deleted and are visible again since 1.4.2. Product reviews are public
comments and stay hidden while the switch is on.

### Does it overlap with Rank Math, caching plugins or Defender?

Possibly. SEO plugins may remove the same `<head>` links or replace the core
sitemaps (then the sitemap switch has nothing to do). Caching and optimisation
plugins may offer emoji, embed or heartbeat switches. Security plugins may send
the same headers; this plugin skips a header another plugin already set in PHP,
but cannot see headers from the web server or a CDN. Run each switch in one
place only.

### What about XML-RPC, comments and the login URL?

XML-RPC and comments are built in since 1.1.0 (the two switches in the Security
table) and behave like the standalone plugins JPKCom Disable XML-RPC and JPKCom
Disable Comments, hook for hook. Those plugins remain available and maintained,
and running one of them next to the matching switch is harmless: the same hooks
fire twice, and the settings page notes that the plugin is already active. One
exception: JPKCom Disable Comments up to 1.0.10 removes the REST comment routes,
which breaks block editor Notes even with this switch; update it to 1.0.11 or
later. On WordPress 7.2 the same goes for reactions to Notes: JPKCom Disable
Comments before 1.0.14 refuses them even with this switch; update it to 1.0.14.
And before 1.0.15 it hides WooCommerce order notes even with this switch; update
it to 1.0.15. Hiding the login URL stays with JPKCom Hide Login; this plugin does not
duplicate it.

### Is this for ActivityPub sites?

No. The Authors section is not meant for sites that federate their content,
for example with the ActivityPub plugin; those sites are not its target group,
and the feature must not affect the Fediverse or the people who run such a
site. So it steps aside by itself: while ActivityPub is active on the site (on
multisite: on any site of the network, because users and slugs are network-wide
and a slug change on one site would rename actors on another) none of the five
Authors switches registers a hook, no slug is written and no placeholder can
be created or edited. The settings page says that the section is paused, and
`wp harden-trim status` and the ability report the reason `activitypub`. Only
the login lock of placeholder accounts that already exist stays active, because
it only protects accounts. If you run such a site, do without this feature. The
other switches of this plugin keep working as before; "Block author
enumeration" still lets ActivityPub answer actor requests.

### Can a placeholder account log in?

No, by no path, while the plugin runs: not with a password or e-mail address,
not with a cookie or an application password, not by password reset, not
through User Switching, and not under the kill switch or with every Authors
switch off. After deactivation, or on a network site where the plugin is not
active, the account still cannot log in by itself, but a super admin could set
a password through core screens there. See "Byline placeholders" in the
description for the list and this limit.

### Why was my author URL refused?

The rules are listed under "Author URL slugs" in the description. A user who
can list users (on multisite: a super admin) sees the exact rule. Everybody
else, in the profile and over REST, gets one message, "This author URL is not
available.", for the three rules that would otherwise answer a question about
other accounts: the URL is another user's, it equals a login, or it contains
your own login. A login guess therefore looks like a public slug already in
use. The residual: with "Let users change their own slug" on, a user can still
try exact candidates, and one that is "not available" although no author page
uses it is probably a login (or the slug of a hidden author). Without the
switch only administrators change slugs, so this needs no precaution; switch
"Let users change their own slug" off if your users must not be able to probe
candidates at all.

### Does it make my site GDPR compliant?

No. See the note in the description.

### What happens when I uninstall it?

Deleting the plugin removes its settings option and its cached data (on
multisite, from every site), the per-user archive, byline and author-page
options of every site, the placeholder marker and the ActivityPub detection
cache. Placeholder accounts are deleted too, but only those that own no post of
any type or status on any site; a placeholder that does own one is kept and
nothing is reassigned. **Author slugs that were rewritten stay as they are**:
that change is irreversible. Deactivating keeps the settings; it only hands the
rewrite rules back to WordPress, so `/random/` works again on WordPress 7.2.


## Changelog

### 1.4.2 (unreleased)
* Fixed: with "Disable comments" on, WooCommerce order notes were missing on the order screen, in WooCommerce's REST API, in My account and in order tracking. They were never deleted and are back after the update, as are the internal records other plugins store as comments. Public comments and product reviews stay hidden
* Fixed: the WordPress 7.2 abilities `core/users-query` and `core/content-query` showed logged-in users without `edit_posts` the real author behind a byline placeholder. They now follow the same rules as the REST API; users who can edit posts still see the real authors
* Fixed: with byline placeholders on, the avatar block of a comment linked the real author's website. It now links the placeholder's website, or nothing when it has none
* Fixed: with XML-RPC allowed and author URLs protected, a user who may not change the own author URL could change it over XML-RPC
* Fixed: a batch request to the REST API that contained a blocked users request ended in a fatal error (500) instead of a 401 for that part
* Fixed: Rank Math's sitemap index listed an author sitemap that answered 404 when no author on it is public. Rank Math caches the index, so it changes once its sitemap cache is cleared
* Fixed: `wp harden-trim placeholder list` and `slug audit` print the IDs with `--format=ids`
* Changed: the button that gives users a random author URL stops after about 20 seconds and says how many users are left, instead of running into the server's time limit on sites with many users
* Changed: deleting a placeholder asks first, and screen readers hear the user or placeholder a field or button belongs to
* Added: filter `jpkcom_harden_trim_comments_public_types`
* Docs: posts created or saved with Quick Edit while comments are disabled stay closed afterwards, and how to reopen them
* Fixed: every JPKCom plugin looked up the address of the update server on every page view. That normally takes milliseconds, but while the name service (DNS) of the server did not answer, each plugin delayed every page by up to ten seconds. The lookup now only happens when updates are actually requested (updater 1.5.2)
* Fixed: after a failed request to the update server, "View details" and a clicked update of a JPKCom plugin were refused for up to an hour with a message about a failed security verification, and `wp plugin update <plugin>` answered "already updated". All three now ask the server again, and say that the update information is not available if that is the reason; `wp plugin update <plugin>` then ends with an error (exit code 1) instead of success. The checksum check of every package is unchanged
* Added: "Check again" on the Updates screen now also asks for new versions of the JPKCom plugins. Until now a new release could take up to 30 hours to appear there

### 1.4.1
* Fixed: on a network with WordPress in its own directory (such as `/wp`), sub-sites with their own domain or subdomain did not notice a physical `robots.txt` in the web root and reported that the crawler rules act. They now report the file, as the main site does
* Changed: the note on Bing no longer states as a fact that the signal `__usage_ai-training` alone makes Microsoft ignore `noarchive` and `nocache` before March 2027. Microsoft's wording suggests it, but does not say so outright
* Changed: the description of "Also refuse these AI crawlers" now says that the 403 covers only what WordPress answers through `index.php`, not files such as images and PDFs, and that assistants can still read public posts over the REST API
* Docs: what the 403 covers, physical `robots.txt` files on networks and from Yoast SEO, servers that answer `/robots.txt` themselves, and crawlers whose operators do not document that they follow `robots.txt`

### 1.4.0
* Added: **Crawlers and scanners** section with four switches, all off by default and in no preset, so nothing changes with this update
* Added: `robots.txt` rules that ask AI crawlers to stay away, separately for crawlers that collect training data and for AI search and assistants. They survive the SEO plugins that replace or rewrite `robots.txt` (measured with Rank Math, Yoast SEO, The SEO Framework and All in One SEO). The settings page, `wp harden-trim status` and the ability say when the rules cannot act (new reasons `home_path` and `static_robots`)
* Added: optionally a 403 for the same crawlers by User-Agent. `robots.txt` and `/.well-known/` stay readable, and assistants may still use the REST API
* Added: short 404 for scanner requests such as `/.env`, `/wp-config.php.bak` or `/backup.sql`. On a test site it took 33 ms instead of 155 ms for names that cannot be content, and 101 ms for `.sql` files, which are answered only after redirects had their turn
* Added: filters `jpkcom_harden_trim_ai_agents`, `jpkcom_harden_trim_refuse_ai_agent` and `jpkcom_harden_trim_scanner_path`

### 1.3.1
* Added: the Authors section warns when the permalink structure contains `%author%` while author archives are restricted or byline placeholders are on. The posts of an author with a hidden archive answer 404 for visitors then, which administrators do not notice because they still see them
* Docs: deactivating the plugin is not quite the same as the kill switch, because it also ends the login lock of placeholder accounts
* Docs: Rank Math caches its sitemap without an expiry date, so a newly hidden author stays in it until that cache is cleared; Yoast SEO caches its sitemap only where a filter switches that on

### 1.3.0
* Added: **Authors** section (Settings → Harden & Trim), entirely opt-in: nothing changes on activation or update, no preset touches it, and it is paused while the ActivityPub plugin is active (such sites are not its target group). Five new switches, each also settable by constant: `author_archives` and `author_archive_roles`, `author_slugs`, `author_slug_self_service` and `byline_placeholders`
* Added: author archive visibility. In `restricted` mode an archive is public only for the selected roles or a per-user override; every other author URL (`/author/<slug>/`, `?author_name=`, `?author=N`, `/random/author/<slug>/`, feeds, paging, embeds) answers 404, except for the user themself and administrators. Hidden authors leave the users sitemap, the Rank Math and Yoast author sitemaps, `wp_list_authors()` and the author links of the author template tag and blocks. The 404 names nobody, also in Rank Math's head, in Rank Math's headless `rankmath/v1/getHead` REST route and in Yoast SEO's public `yoast/v1/get_head` REST route; Yoast's `yoast_head` and `yoast_head_json` fields of a hidden author in the REST users route are `null` (not for users who can edit posts)
* Added: author URL slug protection. Slugs may not be, or contain, a login. The rules are enforced on the REST API, in WP-CLI and for every other code path that saves a user; new users get a random slug; the profile gets an "Author URL" field (self-service optional); a confirmed bulk action fixes existing users. Rewritten slugs are not restored when the switch is turned off. Closes the REST user search that found logins by substring. On multisite the main site's values decide, and only while the plugin is network-active; a sub-site shows them disabled, also under the kill switch, and its own stored values cost no extra work per request. There `wp harden-trim set` refuses both switches (use `--url` of the main site) and `reset` skips them, as the settings page keeps them; `get` and `import` warn that the main site decides (`get` not for a key a constant sets: the constant decides)
* Added: byline placeholders. Accounts that can never log in appear on the public site instead of mapped real authors: in the loop, feeds, author links, avatars, oEmbed, REST, `wp_list_authors()` and in Rank Math, Yoast SEO and The SEO Framework output. Display only; the stored author, wp-admin and the editor are untouched. Documented limits are listed in the description
* Fixed: Rank Math's headless `rankmath/v1/getHead` REST route no longer maps an author ID to the author's name and archive URL: "Block author enumeration" now also answers `author=N` passed to that route as for a nonexistent author, as on the front end
* Added: the login lock of placeholder accounts (no password, e-mail, cookie, application password, reset, user switching, post ownership or reassignment), always on, also with every switch off and under the kill switch. An application password a placeholder already holds can still be deleted. Under the kill switch the settings page and WP-CLI refuse to create or edit placeholders and to change the per-user archive override and mapping; deleting a placeholder stays possible
* Added: WP-CLI `wp harden-trim placeholder|byline|archive|slug` for the placeholder accounts, the per-site mapping and archive override, and slug audit and repair. `wp harden-trim status` and the ability report the new reasons `activitypub`, `unused`, `main_site` (the main site decides) and `network`, and the new group `authors`
* Added: uninstall removes the per-user options, the marker and placeholders that own no posts; rewritten slugs stay
* Added: German translations of the new texts (`de_DE`, `de_DE_formal`)
* Changed: **the random content redirects of WordPress 7.2 (`/random/`, in German `/zufall/`, and `?random`) are off on every site right after this update**, because the new "Disable random content redirects" switch is on by default and the stored settings of an earlier version do not contain it. To keep WordPress's feature, untick the switch in **Settings → Harden & Trim** or set `define( 'JPKCOM_HARDEN_TRIM_RANDOM_CONTENT', false );` in `wp-config.php`. Every preset keeps it on, so applying a preset also switches it on again
* Added: "Disable random content redirects" switch (Security). Each such request bypasses page caches, and on a small archive of a large site without a persistent object cache it makes the database read every post of that archive in random order. The rewrite rules are regenerated once whenever the switch changes, and deactivating the plugin hands them back to WordPress. No effect before WordPress 7.2; `wp harden-trim status` and the ability report the reason `unsupported` there

### 1.2.1
* Fixed: on WordPress 7.2, with *Disable comments* on, emoji reactions to block editor Notes did not work. WordPress 7.2 stores a reaction as a comment of type `reaction` on the same REST routes as notes; the switch answered every reaction request with its 404 and emptied WordPress's own reaction queries, so adding and removing a reaction failed, and when a note was trashed or deleted its reactions stayed behind (a deleted note's reaction was moved to the post). From WordPress 7.2 on reactions are treated like notes: requests for them reach WordPress, whose own permission checks decide. Every other request on the comment routes still gets the 404. JPKCom Disable Comments before 1.0.14 next to the switch still refuses them; update it to 1.0.14
* Added: on WordPress 7.2 the ability declares the capability it needs (`manage_options`, or what the `jpkcom_harden_trim_ability_capability` filter returns) as `required_capabilities`. WordPress checks it before the permission check of the ability, which stays as it is, and the abilities list over REST with `has_required_capabilities=true` shows each user only the abilities they may run. Nothing changes on WordPress 7.1
* Fixed: a JPKCom plugin installed as a Git worktree or submodule, where `.git` is a file rather than a folder, is now recognised as a version-control checkout and is no longer offered the release package, which would have replaced the working tree. WordPress 7.2's own automatic updater checks the same way (updater 1.5.1)
* Changed: `Tested up to` raised to WordPress 7.2 (tested against 7.2-RC6), and tested with WP-CLI 3.0.1

### 1.2.0
* Added: WP-CLI command `wp harden-trim` with `status`, `get`, `set`, `reset`, `presets`, `preset`, `export` and `import`. It uses the same validation, presets and import/export as the settings page, and refuses (writing nothing) a value it cannot store as given: an invalid value, a setting locked by a constant, a role that does not exist. `--dry-run` everywhere it writes
* Added: a read-only Abilities API ability, `jpkcom-harden-trim/get-status`, for MCP and AI clients: what every setting does on this site and why, including a switch that is on but does nothing (kill switch, a core constant, a block theme) and a value that comes from a constant or a filter instead of the settings page. Administrators only (`manage_options`); `JPKCOM_HARDEN_TRIM_ABILITIES` set to false removes it
* Changed: nothing for existing sites. No setting, default or feature behaves differently

### 1.1.3
* Added: updates for inactive JPKCom plugins. WordPress never runs the code of a deactivated plugin, so its own updater never ran and it was never offered an update. Every JPKCom plugin now ships updater 1.5.0; one copy answers for all installed JPKCom plugins, active or not, with the update row, the icon and "View details". The SHA-256 check applies to an inactive plugin exactly as to an active one. On multisite, at least one JPKCom plugin must be network-active or active on the main site
* Security: the stored list of plugin updates no longer contains JPKCom download URLs; they are added back only while a JPKCom updater is loaded, so a request without one cannot install an unverified package. The checksum check now also verifies a package another plugin supplied instead of accepting it, and recognises every GitHub address of a release file
* Changed: plugins installed as a Git (or other version-control) checkout or in a renamed folder are told about a new release but never updated automatically, because an update would delete the checkout or the renamed folder. Update information is fetched only for users who can update plugins, in WordPress's update cron and in WP-CLI, never for anonymous visitors

### 1.1.2
* Added: a plugin icon. The update manifest now points WordPress to the JPKCom logo, so the Updates screen (Dashboard → Updates) shows it next to this plugin instead of the generic pattern wordpress.org generates from the slug

### 1.1.1
* Changed: the German translations call the defaults "Standardwerte"; "Voreinstellungen" now only means the presets, so the settings page no longer uses one word for both

### 1.1.0
* Changed: **XML-RPC is blocked on every site right after this update**, because the new "Disable XML-RPC" switch is on by default and the stored settings of an earlier version do not contain it. Jetpack, the WordPress mobile apps and incoming pingbacks stop working until you untick the switch in **Settings → Harden & Trim** or set `define( 'JPKCOM_HARDEN_TRIM_XMLRPC', false );` in `wp-config.php`. Every preset keeps it on, so applying a preset also switches it on again
* Added: "Disable XML-RPC" switch, mirroring JPKCom Disable XML-RPC 1.0.10: `xmlrpc.php` answers 403 with an XML-RPC fault, the endpoint is no longer advertised, trackbacks are refused
* Added: "Disable comments" switch (off by default, never part of a preset), mirroring JPKCom Disable Comments 1.0.11: comments and pings closed on every post type, existing comments hidden, every post reports zero comments (no comment links or counts in `/feed/` and the Atom feed, no "N comments" in themes), comment screens and feeds removed. The REST comment routes answer every request that is not a block editor Notes request with the `rest_no_route` 404 a missing route gives (`OPTIONS` too, which a missing route answers with an empty 200); a note's route whose `id` parameter names a different comment is not a Notes request. Notes keep working, and WordPress' own permission checks decide who may read or write them. Because the routes stay registered for Notes, the REST index at `/wp-json/` lists them. The query-string comment feeds (`?feed=comments-rss2`, `?p=123&feed=rss2`) answer 404 directly instead of redirecting to a pretty URL that would 404 as well; this is deliberate
* Added: a hint on the settings page while the matching standalone plugin is active
* Added: German translations of the new texts (`de_DE`, `de_DE_formal`)

### 1.0.1
* Changed: the updater keeps its manifest cache, its failure marker and its fetch lock in site transients. On multisite the network now fetches the manifest once instead of once per site; on a single site nothing changes
* Changed: uninstalling also removes the updater's network-wide cache entries, and still the per-site ones 1.0.0 wrote

### 1.0.0
* Added: Initial release.
* Added: performance switches (emoji, self pingbacks, asset versions, post embeds, comment reply, dashicons, block library CSS, global styles, heartbeat, revisions, autosave interval)
* Added: `<head>` cleanup, privacy and security switches with harmless defaults
* Added: role exemption (off by default), presets, JSON import/export, `wp-config.php` constants and a kill switch
* Added: German translations (`de_DE`, `de_DE_formal`)
