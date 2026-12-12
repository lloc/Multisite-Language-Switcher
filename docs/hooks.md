# Hooks Reference

Multisite Language Switcher exposes a number of WordPress actions and filters
that let developers customize the plugin's behavior without modifying its
source. Almost every hook name is prefixed with `msls_`, so `grep -rn "msls_"
includes/` finds nearly all of them. The one extension point it misses is
`wp_admin_bar_show_site_icons`, which reuses a WordPress core name and is
documented under "Blogs and collection" below.

This reference lists every extension point the plugin emits, grouped by
subsystem. For the exact arguments a hook receives, grep for its name in
`includes/`: the `apply_filters()` / `do_action()` call site is the source of
truth.

## What add-ons can rely on

Everything an add-on needs is in place from the moment
`MultisiteLanguageSwitcher.php` is included, before `plugins_loaded` fires, and
therefore regardless of the order in which WordPress happens to load the two
plugins:

* the `msls_*()` functions of `includes/api.php` and the deprecated wrappers of
  `includes/deprecated.php`
* every class under `lloc\Msls\`, through Composer's PSR-4 autoloader
* every pre-3.0 flat class name (`lloc\Msls\MslsOptions`,
  `lloc\Msls\MslsAdmin`, `lloc\Msls\MslsLink`, `lloc\Msls\MslsOutput`, …).
  The 3.0 restructuring moved these into sub-namespaces; `lloc\Msls\Compat\Aliases`
  registers them as `class_alias()` entries, so `class_exists( 'lloc\Msls\MslsOptions' )`
  keeps working and the old names are equally valid in type declarations. Write
  new code against the namespaced names; the aliases exist for third-party
  consumers.

The hooks below, by contrast, fire during `plugins_loaded` and later.

## Frontend output and links

### msls_get_output

Filter that lets you replace the `Output` instance used by `msls_the_switcher()`
and `msls_get_switcher()`. By default it returns `null` and the global helper
falls back to `Output::create()`. Return your own object (implementing the
same `set_tags()` / `__toString()` contract) to substitute a fully custom
switcher renderer for the entire site or per template.

### msls_output_get

Filter that builds the markup for every individual language item before it
joins the output array. It receives the target URL (not the finished anchor),
the `LinkInterface` object, and whether the item points at the current blog,
so the return value has to be the complete HTML for that item. When no
callback is attached, MSLS renders its own default anchor instead. Use it to
wrap, decorate, or replace the per-language link, for example to add a CSS
class, swap in a button element, or append a flag image only on the current
language.

### msls_output_get_tags

Filter on the wrapper tags (`before_output`, `after_output`, `before_item`,
`after_item`) that surround the rendered switcher. These tags come from the
plugin settings, but the filter lets you override them programmatically, for
example to force a different list markup in certain templates.

### msls_output_no_translation_found

Filter on the empty string that `Output::__toString()` returns when there is
nothing to render (no translation found and the "show current language" option
is off). Use it to surface a notice such as "This article is not yet available
in your language" instead of an empty switcher.

### msls_output_get_alternate_links

Filter on the URL of each alternate-language entry that the plugin emits as
`<link rel="alternate" hreflang="…">` tags in `<head>`. Return an empty string
to drop a specific language from the alternate list, or rewrite the URL to
match a canonical form your SEO setup requires.

### msls_output_get_alternate_links_default

Filter on the `x-default` alternate `<link>` tag. With several languages the
tag is added after the language links; the setting "hreflang x-default" decides
where it points (automatically the main site of the network, else the first
language; a chosen blog; or none). Alternate links, and so this filter, only
apply when at least two languages are available. Return an empty string to
suppress the tag, or a different tag to replace it.

A callback on this filter short-circuits the setting: MSLS no longer reads it
and passes the automatic tag (main site, else first language), even when the
setting is "None". The settings page then says that the field has no effect.

### msls_output_get_alternate_links_arr

Filter on the full array of `<link rel="alternate">` strings before they are
joined and printed in `<head>`. Use it to reorder languages, drop entries
unconditionally, or inject additional `<link>` tags. With fewer than two
languages the array is empty; the filter still runs. Each hreflang code
appears once: when two blogs map to the same code, the first one wins. The
`x-default` entry, when present, is the last item. If a callback adds its
own `x-default` tag, MSLS drops its entry and keeps the one of the callback, so
a page never ends up with two.

### msls_head_hreflang

Filter on the `hreflang` attribute value (for example `en` or `en-US`) for a
given language. By default the plugin derives the value from the blog locale
and only widens it to a regional form when several blogs share the same base
language. Override the hook to enforce your own locale-to-hreflang policy.

### msls_filter_string

Filter on the "This post is also available in …" hint that the plugin can
inject above or below the post content. Return your own translated/branded
template string; the existing list of language links is passed alongside so
your replacement can still reference them.

### msls_widget_title

Filter on the default title ("Multisite Language Switcher") displayed for the
classic widget. Useful when you want every widget instance in your network to
inherit the same custom name without editing each widget area.

### msls_widget_alternative_content

Filter on the fallback text shown inside the widget when no translations are
available for the current page. The default is "No available translations
found"; override it to localize differently or render a custom call-to-action.

## Link rendering

### msls_link_create

Filter that fires inside the `Link` factory when a switcher item is turned
into one of the built-in link variants (text, image, image plus text, etc.).
Return a different object implementing `LinkInterface` to substitute a fully
custom link renderer, for example one that emits a button component or an
icon-only SVG.

## Permalinks and options

### msls_get_postlink

Filter on the resolved permalink for a translation. Triggered when the plugin
asks an `Options` object (post, term, or archive query) for the URL it should
point to in another language. Override it to rewrite translation URLs, for
example to route through a marketing redirector or to add tracking parameters.

Its predecessor `check_url` still fires immediately before it, through
`apply_filters_deprecated()`, and has done since 2.7.1. Callbacks on the old
name keep working and their return value is handed on to `msls_get_postlink`,
but every invocation raises a deprecation notice. Moving them over needs no
other change: both hooks receive the permalink and the `Options` object, in
that order.

### msls_options_get_permalink

Filter on the permalink produced for a specific language by the lower-level
`Options::get_permalink()` flow, and by `Options::get_translation_permalink()`,
which the alternate links use. An empty return value means there is no
translation to link to: `get_permalink()` then falls back to the home page of
the blog, the alternate links leave the language out. This fires before `msls_get_postlink` and is
the right hook when you need to influence the URL for query archives or
taxonomy pages in particular, rather than every kind of object.

### msls_options_get_flag_url

Filter on the directory URL where flag-icon images are loaded from. Override
this to serve flags from your own CDN, theme, or asset pipeline instead of
the bundled `flag-icon/` directory.

### msls_options_get_flag_icon

Filter on the filename used for a flag icon for a given language. Use
it when you need to swap individual icons, for example to map a custom
locale to a non-standard flag file.

### msls_options_get_available_languages

Filter on the array of language codes and human-readable names that the plugin
considers selectable in its admin UI. Useful when you want to extend the
WordPress core language list with custom locales or hide locales that should
never appear in the per-blog dropdown.

## Pagination

The switcher keeps the page of a paginated request in its links: a visitor on
`/dania-glowne/page/3/` is sent to `/en/main-dishes/page/3/` instead of the
first page of the archive. That applies to the pages of an archive (the `paged`
query var) as well as to the pages of a post which is split by `<!--nextpage-->`
(the `page` query var).

A page is only added when the other blog has it. When the page is out of range
the link points to the first page, as it did before 3.1. A blog without a
translation has no page either, so its link stays the home URL it was before.

`Options::get_max_pages()` decides that. Each options class answers it from the
cheapest source it has: the term count for a taxonomy archive, `wp_count_posts()`
for a post type archive, the count `has_value()` already fetched for a date or
author archive, and the number of `<!--nextpage-->` quicktags for a post or a
static front page. Two cases need a counting query instead: a hierarchical term,
whose own count leaves out the posts of its children, and a search, which has no
stored count at all. The counts are divided by the `posts_per_page` option, so a
blog which narrows or widens an archive in `pre_get_posts` has to correct the
result through `msls_pagination_max_pages`.

The quicktags are counted the way `WP_Query` splits the content, so a
`<!--nextpage-->` at the very beginning does not open a page of its own.

The page becomes a path segment only when the link is a pretty permalink. A
link which routes through its query string, such as the archive of a post type
registered with `'rewrite' => false`, gets `paged` or `page` as a query
argument instead.

The method runs while the blog it counts for is switched in, so the counts and
the permalink settings belong to the target blog while the conditional tags still
describe the request the visitor made. That includes the trailing slash, which
MSLS reads from the `permalink_structure` of the target blog rather than from
`$wp_rewrite`. The pagination base is the exception: `switch_to_blog()` does not
switch `WP_Rewrite`, so the base always comes from the blog which serves the
request. Use `msls_pagination_get` when a blog of the network translates it.

### msls_preserve_pagination

Filter on whether the page of the current request is kept at all. Return `false`
to restore the pre-3.1 behavior and always link to the first page.

```php
add_filter( 'msls_preserve_pagination', '__return_false' );
```

### msls_pagination_max_pages

Filter on the number of pages MSLS believes the blog has for the current
request. Receives the calculated number, the `Options` object, the language of
the blog, and the context (`paged` for an archive, `single_paged` for a post
split by `<!--nextpage-->`). Return a higher or lower number when your archives
do not use the `posts_per_page` option.

```php
add_filter(
    'msls_pagination_max_pages',
    function ( int $max, $options, string $language, string $context ): int {
        return 'paged' === $context && is_post_type_archive( 'recipe' )
            ? (int) ceil( wp_count_posts( 'recipe' )->publish / 24 )
            : $max;
    },
    10,
    4
);
```

### msls_pagination_get

Filter on the finished link after the page has been added. Receives the URL, the
page, the `Options` object, and the language of the blog. Use it when a blog of
the network translates the pagination base.

```php
add_filter(
    'msls_pagination_get',
    function ( string $url, int $page, $options, string $language ): string {
        return 'de_DE' === $language ? str_replace( '/page/', '/seite/', $url ) : $url;
    },
    10,
    4
);
```

## Blogs and collection

### msls_blog_collection_construct

Filter that fires while the blog `Collection` is being built. It receives the
array of blogs about to be tracked and lets you remove, reorder, or replace
entries before the collection is exposed to the rest of the plugin. Use this
to scope MSLS to a subset of network sites without changing per-blog settings.

### msls_blog_collection_description

Decides the description a blog is registered with inside the collection.
Override it to feed a custom label (for example pulled from blog meta) into
the language switcher instead of relying on the configured description.

Mind the argument order, which is the reverse of what the hook name suggests:
the **filtered value is the blog ID**, and the description MSLS resolved for
that blog arrives as the second argument. Whatever you return is used as the
description, and returning `false` drops the blog from the collection
entirely, which is the supported way to hide a site from every consumer at
construction time.

```php
add_filter(
	'msls_blog_collection_description',
	function ( $blog_id, $description ) {
		return 5 === (int) $blog_id ? false : $description;
	},
	10,
	2
);
```

### msls_blog_collection_get_blog

Filter on the `Blog` instance returned when callers look up a blog by its
language. Returning your own object, or a different blog than the one MSLS
would pick, lets you redirect language resolution, for example to implement a
fallback chain when an exact locale match is missing.

### msls_blog_collection_get_blog_id

Filter on the numeric blog ID returned when callers look up a blog by
language. Same intent as `msls_blog_collection_get_blog`, but for code paths
that only need the ID; override it to inject fallback IDs or override which
site serves a given locale.

### msls_blog_collection_get_objects

Filter on the full list of `Blog` objects in the collection. Use it to
globally reorder how blogs are surfaced (the order influences switcher output)
or to hide blogs from every consumer at once.

### msls_blog_collection_get

Filter on the list of blogs returned when the consumer asked for "all blogs
except the current one." This is the list typically iterated when rendering
the switcher on the frontend, so it's the right hook to filter for output
without affecting admin features that use the full collection.

### msls_get_users

Filter on the arguments passed to `get_users()` when MSLS builds its
"reference user" dropdown. Use it to restrict the candidate users by role,
by capability, or by custom meta, so editors only see the intended reference
accounts.

MSLS asks for one user more than it displays, because that extra row is how it
detects a truncated list without counting every user of the blog. Filtering
`number` here does not widen the dropdown: the result is still cut to
`msls_max_reference_users_count` entries. Lowering it shrinks the list and
also drops the "limited to n users" hint below it, because MSLS can then no
longer tell whether more users exist. Use `msls_max_reference_users_count` if
all you want is a different limit.

### msls_blog_get_permalink

Filter on the permalink resolved from a `Blog` object for the current
translatable context (post, term, or archive). Use it to override the
translation URL on a per-blog basis after MSLS has decided which translated
object to link to. It does not run for a linked translation that is not
published: that language gets no URL, so the alternate links leave it out.

### wp_admin_bar_show_site_icons

The one extension point that does not carry the `msls_` prefix.
`Blog::get_blavatar()` asks WordPress core's own toolbar filter whether it may
render a blog's site icon, and falls back to an empty `<div class="blavatar">`
when the answer is no. Reusing the core name is deliberate: a site that hides
site icons in the toolbar almost certainly wants them hidden in a blog list
too, so one filter covers both.

The consequence worth knowing is that this works in the other direction as
well. Filtering the core hook to `false` for the toolbar also empties the
blavatars MSLS renders, and there is no separate `msls_` switch that turns
them back on. Filter on the current screen if you only meant to change the
toolbar.

(MSLS also re-emits core's `widget_title` inside its widget. That one is the
ordinary widget convention rather than an MSLS extension point, and core
documents it.)

## Content types

### msls_supported_post_types

Filter on the list of post types that MSLS treats as translatable. By default
this includes public post types; override it to opt in additional custom
post types, or to remove a public post type from MSLS's purview.

### msls_supported_taxonomies

Filter on the list of taxonomies that MSLS treats as translatable. Override it
to expose custom taxonomies to the translation UI or to remove taxonomies you
do not want MSLS to manage.

## Admin – settings page

### msls_admin_register

Action that fires after the plugin registers its built-in settings sections.
Use it as the entry point to add your own settings section to the MSLS admin
page via `add_settings_section()`.

The callback receives the settings page slug as its only argument. **Always
pass that argument through to `add_settings_section()` / `add_settings_field()`
instead of hard-coding a slug.** That is the only supported way to land on
the page MSLS renders:

```php
add_action(
	'msls_admin_register',
	function ( $page ) {
		add_settings_section( 'my_section', 'My Settings', 'my_render', $page );
	}
);
```

### msls_admin_{section}

Dynamic action that fires after the plugin registers the fields belonging to a
specific settings section. The `{section}` suffix matches the section ID, for
example `msls_admin_main_section`, `msls_admin_language_section`,
`msls_admin_advanced_section`, or `msls_admin_rewrites_section`. Use it to
add custom fields to one specific section without touching the others. Like
`msls_admin_register`, it hands you the page slug as the first of its two
arguments; the second is the section ID.

### msls_admin_caps

Filter on the capability required to open and save the MSLS settings page.
The default is `manage_options`. Override it to delegate plugin configuration
to a different role or a custom capability.

### msls_max_reference_users_count

Filter on the upper bound (default 100) of users listed in the "reference
user" dropdown on the settings page. Increase the limit for networks with
many editors, or lower it to keep the dropdown light on big sites. A value
below `1` is ignored and falls back to the default.

When the blog holds more users than the limit, MSLS notes that below the
dropdown ("The user list has been limited to 100 users."). It does not raise
a PHP notice, so nothing lands in the error log.

### msls_reference_users

Filter on the array of reference users (keyed by user ID, valued by nicename)
used to populate the "reference user" dropdown. The array has already been cut
to `msls_max_reference_users_count` entries when it reaches you. Use the hook
to post-process the list, for example to relabel entries or remove specific
accounts.

### msls_admin_validate

Filter that runs over the form values submitted on the MSLS settings page
before they are saved. Use it to sanitize, normalize, or reject additional
fields you have added via `msls_admin_register` and `msls_admin_{section}`.

## Admin – post metabox

### msls_metabox_post_select_title

Filter on the title ("Multisite Language Switcher") of the main MSLS metabox
shown on post edit screens. Override it to localize or rebrand the section
heading.

### msls_metabox_post_import_title

Filter on the title ("Multisite Language Switcher – Import content") of the
content-import metabox shown alongside the main MSLS metabox. Override it to
rename that secondary box.

### msls_meta_box_suggest_args

Filter on the `WP_Query` arguments used by the metabox autocomplete to find
candidate posts on a target blog. Use it to add `meta_query` clauses, narrow
post statuses, or restrict the suggestion query in other ways.

### msls_meta_box_suggest_post

Filter on each `WP_Post` object before it becomes a suggestion entry. Use it
to enrich titles (for example with a status badge) or to skip individual
posts entirely by returning a value that won't be turned into a suggestion.

### msls_meta_box_suggest_results

Filter on the array of suggestions returned by the metabox autocomplete
endpoint before it is sent back as JSON. Use it to inject custom entries,
remove duplicates, or modify the label/value shape.

### msls_meta_box_render_select_hierarchical

Filter on the arguments passed to the hierarchical term selector used inside
the metabox. Override it to change ordering, depth, or other rendering
options for taxonomy pickers shown in the post translation UI.

## Admin – taxonomy screens

### msls_post_tag_add_input

Action that fires after the plugin renders its translation inputs on the
"add new term" screen of a taxonomy. Hook into it to append additional fields
or guidance text below the MSLS inputs.

### msls_post_tag_edit_input

Action that fires after the plugin renders its translation inputs on the
"edit term" screen of a taxonomy. The handler receives the `WP_Term` being
edited and the taxonomy slug, which is useful when your additions depend on
the specific term.

### msls_post_tag_classic_add_input

Same idea as `msls_post_tag_add_input`, but fires from the classic (no-
autocomplete) variant of the term translation UI. Use it when you want to
extend the legacy term-add screen, which renders a different markup wrapper.

### msls_post_tag_classic_edit_input

Same idea as `msls_post_tag_edit_input`, but for the classic variant of the
term edit screen.

### msls_post_tag_suggest_args

Filter on the `get_terms()` arguments used by the taxonomy autocomplete. Use
it to narrow the term query, for example to filter by language-specific
meta or to enforce a maximum result count.

### msls_post_tag_suggest_term

Filter on each `WP_Term` candidate before it becomes a term suggestion. Use
it to drop terms that should not be offered, or to relabel them on the fly.

### msls_post_tag_suggest_results

Filter on the array of term suggestions before the autocomplete endpoint
returns it as JSON. Use it to reorder, group, or augment the suggestions
shown in the term picker.

### msls_term_select_title

Filter on the heading ("Multisite Language Switcher") of the term-translation
section that the plugin adds to add/edit-term screens. Override it to rename
or localize that heading.

## Admin – misc

### msls_admin_icon_get_edit_new

Filter on the admin URL produced for the small MSLS edit/new icons shown in
list tables next to translatable rows. Override it to redirect the icon
target, for example to a custom translation workflow page instead of the
standard WordPress edit screen.

### msls_main_save

Action that, when registered, fully replaces the default save routine used by
the MSLS `Main` admin component. Register a callback to take over translation
persistence yourself: as soon as a handler is attached, MSLS skips its own
save logic and only fires the action with the object ID and the Options class
name. Use this to bridge MSLS into an external system of record.

### msls_input_select_name

Filter on the HTML `name` attribute generated for MSLS `<select>` form
elements (which default to the pattern `msls[<key>]`). Override it when you
need to integrate MSLS form fields into a different submit/parsing pipeline
that expects another name shape.

## Admin – translation picker

### msls_translation_picker_menu

Filter on whether the "Add from Translation" entry is added to a post type's
submenu, receiving the decision (`true` by default) and the post type slug.
Return `false` to drop the entry; the picker page itself stays reachable, so
the "Add from Translation" button on the list screen keeps working.

```php
add_filter( 'msls_translation_picker_menu', '__return_false' );
```

Restricting it to pages, for example, means returning `false` for everything
else:

```php
add_filter(
    'msls_translation_picker_menu',
    function ( bool $show, string $post_type ): bool {
        return 'page' === $post_type;
    },
    10,
    2
);
```

### msls_translation_picker_button

Filter on whether the "Add from Translation" button is injected next to "Add
New" on a post type's list screen, receiving the decision (`true` by default)
and the post type slug. Return `false` to suppress the button. Combine it with
`msls_translation_picker_menu` to remove both entry points at once.

```php
add_filter( 'msls_translation_picker_button', '__return_false' );
```

## REST API and Quick Create

### msls_quick_create_capability

Filter on the result of the Quick Create capability check. Alongside the
default decision you get the source post ID (`0` for list-style checks), the
source and target blog IDs, and a `$context` of either `read` (checking access
to the source post) or `create` (checking the right to insert on the target
blog). Use it to let a translator without an account on the source blog mirror
a post into the target blog, or to tighten the default checks.

### msls_quick_create_post_data

Filter on the post data array (title, content, status, post type, …) that
MSLS passes to `wp_insert_post()` when creating a translation on a target
blog via the REST Quick Create endpoint. Use it to prefix titles, set a
different post status, or inject taxonomy/meta defaults before insertion.
The built-in `lloc\Msls\RestApi\RestApi::prefix_source_language()` callback is
registered on this hook by default (priority 10, four arguments) and can be
removed with `remove_filter()`.

### msls_quick_create_after_insert

Action that fires after MSLS has inserted the new translation post on the
target blog (still inside the `switch_to_blog()` scope). Hook into it to copy
custom meta, run side effects (notifications, analytics), or seed additional
content for the freshly created translation.

### msls_quick_create_response

Filter on the REST response array (post ID, edit URL, title) returned by the
Quick Create endpoint. Use it to add fields your editorial UI expects, or to
strip information you do not want to leak to the client.

### msls_untranslated_posts

Filter on the list of untranslated posts returned by the REST endpoint that
powers the Quick Create "pick a post to translate" UI. Use it to reorder
items, hide drafts the editor should not see, or annotate each entry with
additional metadata.

### msls_quick_create_tax_input

Filter on the mapping of taxonomy slugs to translated term IDs prepared for
the new post on the target blog. Use it to inject default terms, drop
taxonomies you do not want carried over, or implement custom term-mapping
logic before terms are assigned.

## Content import

### msls_content_import_before_import

Action that fires immediately before the content-import pipeline runs. The
import coordinates (source blog, destination blog, post IDs, languages) are
passed in. Use it to log imports, prepare external resources, or short-
circuit by raising your own state.

### msls_content_import_after_import

Action that fires after the entire content-import pipeline has finished.
Alongside the coordinates you also get the `ImportLogger` and `Relations`
objects, which makes this the natural place to inspect what was imported,
post a notice, or trigger follow-up jobs.

### msls_content_import_data_before_import

Filter on the array of post fields that has been prepared for import, fired
just after the "before import" action and before any importer runs. Use it
to rewrite fields globally, for example to localize URLs in `post_content`
or set a translation-specific `post_status`.

### msls_content_import_data_after_import

Filter on the array of post fields after every importer has run. The hook
also receives the `ImportLogger` and `Relations` objects, so it is the
right place to do a last pass over the merged result, for example to undo
specific changes a particular importer made.

### msls_content_import_importers

Filter that can override the entire importers map for the current import.
Returning a non-null value short-circuits the default factory-based
construction and uses your map instead. Use this when you need a fully
custom import strategy for a specific scenario.

### msls_content_import_importers_map

Filter on the importers map after MSLS has built it from the factories.
Unlike `msls_content_import_importers`, this hook runs against the already-
constructed importers, so it is best for tweaking, adding, or removing
single importers without replacing the whole pipeline.

### msls_content_import_importers_factories_map

Filter on the map of importer factories before any importer is constructed.
Use it to inject your own factory (or remove an existing one) so the change
applies across every import, not just the current one.

### msls_content_import_{type}_importer

Dynamic filter, with `{type}` being the type of one of the five importer
factories: `post-fields`, `post-meta`, `terms`, `post-thumbnail`, or
`attachments`. Returning an `Importer` instance here forces the factory to use
that importer for the corresponding content type, bypassing the slug-based
selection.

### msls_content_import_{type}_importers_map

Dynamic filter, with `{type}` being one of the five factory types listed
above. It filters the map of available importer implementations
(slug ⇒ class) for that content type. Use it to register a new importer
flavor alongside the built-ins.

### msls_content_import_{type}_selected

Dynamic filter that picks which importer slug is "selected" for a given
factory; `{type}` is again one of the five factory types. The default is the
first entry of the factory's importers map. Use it to programmatically switch
between competing importer implementations, for example based on the post type
or destination blog.

### msls_content_import_log_writer

Filter on the log-writer object used to persist content-import logs. Return
your own implementation of `LogWriter` to route MSLS import logs into your
own log store instead of the bundled writer.

### msls_content_import_relation_local_to_source_create

Filter that lets you intercept the creation of a "local → source" relation
during import. Returning a non-null value tells MSLS that you have handled
relation creation yourself, so its built-in code path is skipped. Use this
to integrate translation relationships into a custom data model.

### msls_content_import_post_fields_whitelist

Filter on the list of post fields that the default duplicating importer
copies from the source post to the destination post. Use it to add fields
that should travel along (for example custom title/excerpt fields) or to
remove ones you never want copied across languages.

### msls_content_import_post_meta_blacklist

Filter on the list of post-meta keys that the default duplicating importer
refuses to copy. The default excludes keys like `_edit_last`, `_edit_lock`,
and `_thumbnail_id`; extend it to keep installation- or theme-specific keys
from being duplicated across translations.

### msls_content_import_term_meta_blacklist

Filter on the list of term-meta keys that the default shallow-duplicating
terms importer refuses to copy. Use it to keep specific term meta values
from leaking across translated taxonomies.
